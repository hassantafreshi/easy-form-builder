<?php

namespace Emsfb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Install {

	/**
	 * Create a table only when it does not exist yet.
	 *
	 * The statements below are deliberately kept away from dbDelta's column
	 * synchronisation on tables that already exist. Historically they were
	 * written as "CREATE TABLE IF NOT EXISTS", which dbDelta could not parse
	 * (core's |CREATE TABLE ([^ ]*)| captured the word "IF"), so it never
	 * emitted an ALTER for anything - that is the bug that kept indexes off
	 * existing sites. Simply removing "IF NOT EXISTS" would swing to the other
	 * extreme: dbDelta would suddenly start rewriting every column on schemas
	 * this plugin has not controlled for years, including any a site owner
	 * widened by hand, and a dry run showed it already wanted to rewrite
	 * emsfb_form.status on every single call (tinyint(4) vs the declared
	 * TINYINT) - a table rebuild each time, for nothing.
	 *
	 * So: creation happens here, and every change to an existing table goes
	 * through upgrade_schema() below, where each statement is explicit and
	 * reviewable.
	 *
	 * @param string $sql A full CREATE TABLE statement.
	 * @return void
	 */
	private static function create_table_if_absent( $sql ) {
		global $wpdb;

		if ( ! preg_match( '/CREATE TABLE\s+`?([^\s`(]+)`?/i', $sql, $m ) ) {
			return;
		}

		$table = $m[1];
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			return;
		}

		dbDelta( $sql );
	}

	/**
	 * F20-core P3: an add-on's own table, the way core makes its tables: created only when missing (a dbDelta CREATE
	 * TABLE), never altered here — an add-on keeps a version of its tables and makes each later change itself.
	 *
	 * @param string $sql A full CREATE TABLE statement in dbDelta's format.
	 * @return bool Whether the table exists afterwards.
	 */
	public static function addon_table( $sql ) {
		global $wpdb;
		if ( ! is_string( $sql ) || ! preg_match( '/^\s*CREATE TABLE\s+`?(' . preg_quote( $wpdb->prefix, '/' ) . '[A-Za-z0-9_]+)`?\s*\(/i', $sql, $m ) ) {
			return false;
		}
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( function_exists( 'dbDelta' ) ) self::create_table_if_absent( $sql );
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $m[1] ) ) === $m[1];
	}

	/**
	 * F20-core, DB version 1.12: the owner index (emsfb_msg_own_), and on emsfb_msg_ the key uid and the columns
	 * owner_state (0 none, 1 cancelled by its owner) / owner_state_at — one ALTER, each part checked first; DB 1.13
	 * (portal contract 1.4): emsfb_draft_.page_url. Placed before the emsfb_stts_ early return.
	 */
	public static function upgrade_f20_schema() {
		global $wpdb;
		$applied = array();
		$msg = $wpdb->prefix . 'emsfb_msg_';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $msg ) ) !== $msg ) {
			return $applied;
		}
		$clauses = array();
		foreach ( array( 'owner_state' => 'TINYINT NOT NULL DEFAULT 0', 'owner_state_at' => 'DATETIME NULL DEFAULT NULL' ) as $col => $def ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			if ( ! $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM `{$msg}` LIKE %s", $col ) ) ) $clauses[ "ADD COLUMN {$col}" ] = "ADD COLUMN `{$col}` {$def}";
		}
		$keys = array();
		foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM `{$msg}`", ARRAY_A ) as $row ) $keys[ $row['Key_name'] ] = true; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! isset( $keys['uid'] ) && $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM `{$msg}` LIKE %s", 'uid' ) ) ) $clauses['ADD KEY uid'] = 'ADD KEY `uid` (`uid`)'; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $clauses ) {
			// phpcs:ignore WordPress.DB.PreparedSQL -- DDL: table from $wpdb->prefix, clauses from the literal maps above
			if ( count( $clauses ) > 1 && false !== $wpdb->query( "ALTER TABLE `{$msg}` " . implode( ', ', $clauses ) ) ) {
				foreach ( array_keys( $clauses ) as $c ) $applied[] = "emsfb_msg_: {$c}";
			} else {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as above
				foreach ( $clauses as $label => $c ) if ( false !== $wpdb->query( "ALTER TABLE `{$msg}` {$c}" ) ) $applied[] = "emsfb_msg_: {$label}";
			}
		}
		if ( ! class_exists( '\\Emsfb\\Owner_Index' ) && is_readable( __DIR__ . '/class-Emsfb-owner-index.php' ) ) {
			require_once __DIR__ . '/class-Emsfb-owner-index.php';
		}
		// DB 1.13 (portal contract 1.4): the page a draft was saved on (emsfb_draft_.page_url), checked first.
		$draft = $wpdb->prefix . 'emsfb_draft_';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $draft ) ) === $draft && ! $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM `{$draft}` LIKE %s", 'page_url' ) ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, literal clause
			if ( false !== $wpdb->query( "ALTER TABLE `{$draft}` ADD COLUMN `page_url` varchar(255) NOT NULL DEFAULT ''" ) ) $applied[] = 'emsfb_draft_: ADD COLUMN page_url';
		}
		if ( class_exists( '\\Emsfb\\Owner_Index' ) && ! \Emsfb\Owner_Index::ready() ) {
			$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
			\Emsfb\Owner_Index::reset_ready();
			if ( self::addon_table( \Emsfb\Owner_Index::ddl( $wpdb->prefix, $collate ) ) ) $applied[] = 'emsfb_msg_own_: CREATE TABLE';
			\Emsfb\Owner_Index::reset_ready();
		}
		return $applied;
	}

	static function install() {
		global $wpdb;
		$state="gi";
		$table_name_stng = $wpdb->prefix . "emsfb_setting";
		$table_name = $wpdb->prefix . "emsfb_form";
		$table_name_msg = $wpdb->prefix . "emsfb_msg_";
		$table_name_rsp = $wpdb->prefix . "emsfb_rsp_";
		$table_name_status = $wpdb->prefix . "emsfb_stts_";

		$charset_collate = $wpdb->get_charset_collate();

						require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

						$sql = "CREATE TABLE {$table_name_stng} (
							`id` int(1) NOT NULL AUTO_INCREMENT,
							`setting` LONGTEXT COLLATE utf8mb4_unicode_ci NOT NULL,
							`date` datetime  DEFAULT CURRENT_TIMESTAMP NOT NULL,
							`edit_by` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
							`email` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
							PRIMARY KEY  (id)

						) {$charset_collate};";

						self::create_table_if_absent( $sql );

						$sql = "CREATE TABLE {$table_name} (
							`form_id` int(11) NOT NULL AUTO_INCREMENT,
							`form_name` varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL,
							`form_structer` MEDIUMTEXT COLLATE utf8mb4_unicode_ci NOT NULL,
							`form_email` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL,
							`form_type` varchar(15) COLLATE utf8mb4_unicode_ci NULL DEFAULT  'form',
							`form_created_by` varchar(8) COLLATE utf8mb4_unicode_ci NOT NULL,
							`form_access_by` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
							`form_create_date` datetime  DEFAULT CURRENT_TIMESTAMP NOT NULL,
							`status` TINYINT COLLATE utf8mb4_unicode_ci NULL DEFAULT  1,
							PRIMARY KEY  (form_id)
						) {$charset_collate};";

						self::create_table_if_absent( $sql );

						$sql = "CREATE TABLE {$table_name_msg} (
							`msg_id` int(11) NOT NULL AUTO_INCREMENT,
							`form_id` int(11) COLLATE utf8mb4_unicode_ci NOT NULL,
							`track` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
							`ip` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
							`form_title_x` varchar(250) COLLATE utf8mb4_unicode_ci NOT NULL,
							`content` MEDIUMTEXT COLLATE utf8mb4_unicode_ci NOT NULL,
							`date` datetime  DEFAULT CURRENT_TIMESTAMP NOT NULL,
							`read_date` datetime  DEFAULT CURRENT_TIMESTAMP,
							`read_` int(10) COLLATE utf8mb4_unicode_ci NOT NULL,
							`read_by` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
							`uid` BIGINT UNSIGNED NOT NULL DEFAULT 0,
							`prv_state` TINYINT NOT NULL DEFAULT 0,
							`entry_status` TINYINT NOT NULL DEFAULT 0,
							`starred` TINYINT NOT NULL DEFAULT 0,
							`trashed_at` datetime NULL DEFAULT NULL,
							`edited_at` datetime NULL DEFAULT NULL,
							PRIMARY KEY  (msg_id),
							KEY form_date (form_id,`date`),
							KEY form_status_date (form_id,entry_status,`date`),
							KEY read_ (read_),
							KEY track (track),
							KEY date (`date`)
						) {$charset_collate};";

						self::create_table_if_absent( $sql );

						$sql = "CREATE TABLE {$table_name_rsp} (
							`rsp_id` int(20) NOT NULL AUTO_INCREMENT,
							`msg_id` int(11) COLLATE utf8mb4_unicode_ci NOT NULL,
							`ip` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
							`content` text COLLATE utf8mb4_unicode_ci NOT NULL,
							`date` datetime  DEFAULT CURRENT_TIMESTAMP NOT NULL,
							`read_by` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
							`read_date` datetime  DEFAULT CURRENT_TIMESTAMP,
							`read_` int(10) COLLATE utf8mb4_unicode_ci NOT NULL,
							`reader_ip` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
							`rsp_by` int(1) COLLATE utf8mb4_unicode_ci NOT NULL,
							PRIMARY KEY  (rsp_id),
							KEY msg_id (msg_id)
						) {$charset_collate};";

						self::create_table_if_absent( $sql );

						$sql = "CREATE TABLE {$table_name_status} (
							`id` int(11) NOT NULL AUTO_INCREMENT,
							`sid` varchar(21) COLLATE utf8mb4_unicode_ci NOT NULL,
							`fid` int(11)   NOT NULL,
							`type_` int(8)  NOT NULL,
							`date` datetime  DEFAULT CURRENT_TIMESTAMP NOT NULL,
							`status` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
							`ip` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
							`os` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
							`browser` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
							`read_date` datetime  DEFAULT CURRENT_TIMESTAMP,
							`uid` int(10)  NOT NULL,
							`tc` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
							`active` int(1)   NOT NULL,
							PRIMARY KEY  (id),
							KEY sid (sid),
							KEY lookup (fid,uid,active),
							KEY date (date)
						) {$charset_collate};";

						self::create_table_if_absent( $sql );

						// F11 (DB 1.6): the atomic counters (shared with F02) and the saved / partial answers.
						foreach ( self::f11_ddl( $wpdb->prefix, $charset_collate ) as $sql ) {
							self::create_table_if_absent( $sql );
						}
						// F03 (DB 1.7): the claims of unique values.
						foreach ( self::f03_ddl( $wpdb->prefix, $charset_collate ) as $sql ) {
							self::create_table_if_absent( $sql );
						}
						// F02 (DB 1.8): the verification challenges (codes only as HMACs).
						foreach ( self::f02_ddl( $wpdb->prefix, $charset_collate ) as $sql ) {
							self::create_table_if_absent( $sql );
						}
						// F05 (DB 1.9): the per-choice capacity counts.
						foreach ( self::f05_ddl( $wpdb->prefix, $charset_collate ) as $sql ) {
							self::create_table_if_absent( $sql );
						}
						// F14 (DB 1.10): entry notes, the history of changes and the per-form daily counts.
						foreach ( self::f14_ddl( $wpdb->prefix, $charset_collate ) as $sql ) {
							self::create_table_if_absent( $sql );
						}
						// F15 (DB 1.11): the versions of each form.
						foreach ( self::f15_ddl( $wpdb->prefix, $charset_collate ) as $sql ) {
							self::create_table_if_absent( $sql );
						}

				$user_id = get_current_user_id();
				$usr =get_user_by('id',$user_id);
				// Activation may run without a current user (ID 0). Do not read a
				// property from false here: PHP emits that warning as plugin output,
				// which makes WordPress report an "unexpected output" activation error.
				$eml = $usr ? $usr->user_email : '';
				if($eml==NULL || $eml=='') {
					$usr =get_user_by('id',1);
					$eml = $usr ? $usr->user_email :'';
				}

			$s = false;

			// COMP-01: %i (identifier placeholder, WordPress 6.2) now that the minimum is 6.3.
			$v = $wpdb->get_var( $wpdb->prepare( 'SELECT setting FROM %i ORDER BY id DESC LIMIT 1', $table_name_stng ) );
			$rand = Setting_Secrets::new_mail_key();
			// smtp (the "This site can send emails" switch) starts ON: the owner's
			// first form must email them, or the plugin looks broken. The email
			// check measures how well that mail is delivered; it never switches
			// sending off. The owner can still turn it off in Email Settings.
			if ($v === NULL) {
				$settings = (object) array(
					'activeCode' => '',
					'siteKey' => '',
					'secretKey' => '',
					'emailSupporter' => $eml,
					'apiKeyMap' => '',
					'smtp' => true,
					'bootstrap' => false,
					'emailTemp' => \Emsfb::get_default_email_template_efb(),
					'email_key' => $rand,
					// Both response-box switches ship ON: the panel writes real JSON
					// booleans for these toggles, so seed them the same way instead of
					// leaving the keys absent and relying on each reader's fallback.
					'activeDlBtn' => true,
					'dsupfile' => true,
					'adminSN'=> true,
					// F12: a new site starts with the hidden trap field and a 3-second minimum, both "save as
					// spam", and spam kept 30 days. A site updated from 4.3.1 has none of these keys: unchanged.
					'spam_honeypot' => '1',
					'spam_min_time' => '3',
					'spam_action' => 'spam',
					'spam_retention_days' => '30',
				);
				$setting = wp_json_encode($settings, JSON_UNESCAPED_UNICODE);

				$s = $wpdb->insert( $table_name_stng, array( 'setting' => $setting, 'edit_by' => get_current_user_id()
				, 'date'=>current_time('mysql') , 'email'=>'' ));

				if ($s) {
					// The database row is canonical, but the option/transient are read
					// by the admin page and public handlers before their next DB lookup.
					// Seed all three stores together on a first installation.
					if (method_exists('Emsfb', 'settings_option_efb')) \Emsfb::settings_option_efb($setting); else update_option('emsfb_settings', $setting); // SEC-05
					set_transient('emsfb_settings_transient', $setting, 1800);
					wp_cache_delete('settings:decoded', 'emsfb');
					wp_cache_delete('settings:pub', 'emsfb');
					wp_cache_delete('settings:raw', 'emsfb');
					wp_cache_delete('emsfb_settings', 'emsfb');
					\Emsfb::get_setting_Emsfb('_clear_cache');
				}
			}

			// Only a genuinely new settings row should start the first-run guide.
			// Updates and existing installations never set this flag again.
			if ($v === NULL && $s) {
				/*
				 * This option can survive a plugin reset while the plugin tables are
				 * removed. add_option() silently leaves a previous completed value (0)
				 * untouched, which made a new settings row look like an existing site
				 * and skipped the email step. A newly-created settings row is the one
				 * authoritative first-run signal, so explicitly reset the guide here.
				 */
				update_option('emsfb_onboarding_pending', 1, false);
				update_option('emsfb_onboarding_initial_install', 1, false);
				delete_option('emsfb_onboarding_completed_at');
				delete_option('emsfb_onboarding_dismissed_at');
			}

		// Activation runs on every activate, not only the first one, and
		// create_table_if_absent() above skips a table that already exists - so a
		// site that was activated again (staging clone, host migration, WP-CLI)
		// reaches here with the old schema still in place. Writing the version
		// without migrating would mark the migration as done and make
		// maybe_upgrade_schema_efb() skip it forever, which is exactly the
		// situation the stored version is supposed to protect against.
		self::upgrade_schema();

		// upgrade_schema() records the version itself, but it returns early when
		// the table is absent, so this stays as the unconditional writer.
		// update_option(), not add_option(): add_option() leaves an existing value
		// untouched, so the stored schema version could never move past whatever
		// an old install first wrote, making every version-guarded migration a
		// no-op on exactly the sites that needed it.
		update_option( 'Emsfb_db_version', EMSFB_DB_VERSION );

		do_action('emsfb_update_cache_plugins_list');
		do_action('emsfb_update_security_plugins_list');
		if (class_exists('\Emsfb\Email_Monitor')) {
			\Emsfb\Email_Monitor::activate();
		}

		return $state;
	}

	/**
	 * Bring an existing installation's schema up to date.
	 *
	 * dbDelta() only ever emitted CREATE statements here, never ALTER: the
	 * queries were written as "CREATE TABLE IF NOT EXISTS", and core parses the
	 * table name with |CREATE TABLE ([^ ]*)| (wp-admin/includes/upgrade.php),
	 * which captured the literal word "IF". dbDelta therefore compared against a
	 * table called "IF", found nothing, and ran the query verbatim - which does
	 * nothing at all when the real table already exists. Every schema change
	 * since has silently reached new installs only.
	 *
	 * The CREATE statements are fixed, and this adds the indexes explicitly so
	 * sites that already have the tables actually receive them.
	 *
	 * @return array<int, string> Applied migration descriptions.
	 */
	static function upgrade_schema() {
		global $wpdb;

		$applied = array();

		// 4.4.0 (B10 hand-off, UPG-01): everything 1.4, 1.10 and 1.12 add to emsfb_msg_ at once (see
		// upgrade_msg_table()). The per-version steps below then find their part present and skip it.
		$applied = array_merge( $applied, self::upgrade_msg_table() );

		// 4.4.0, DB version 1.15: room for the longer confirmation codes (Track_Code).
		$applied = array_merge( $applied, self::upgrade_code_columns() );

		// emsfb_form.status came after 3.9.x and create_table_if_absent() never
		// alters an existing table, so sites updated from 3.9 had no column for
		// the "active forms" count (weekly report query error). DB version 1.3.
		$form_table = $wpdb->prefix . 'emsfb_form';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $form_table ) ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$has_status = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM `{$form_table}` LIKE %s", 'status' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, literal clause
			if ( empty( $has_status ) && false !== $wpdb->query( "ALTER TABLE `{$form_table}` ADD COLUMN `status` TINYINT NULL DEFAULT 1" ) ) {
				$applied[] = 'emsfb_form: ADD COLUMN status';
			}
		}

		// F13 (privacy and retention), DB version 1.4. emsfb_msg_.uid is the
		// logged-in sender (0 for guests) so WordPress' personal-data tools can
		// find a member's entries; prv_state = 1 marks an anonymized entry. The
		// keys serve the retention cron (form_id + date, date), tracking-code
		// lookups and every reply query (emsfb_rsp_.msg_id). Each step checks
		// first, so a second run issues no ALTER. They sit before the
		// emsfb_stts_ early return below: a site without the session table
		// still needs them.
		$applied = array_merge( $applied, self::upgrade_privacy_schema() );

		// PAY00 (payment framework), DB version 1.5: the four payment tables. Only missing
		// tables are created (create_table_if_absent), so a second run does nothing; placed
		// before the emsfb_stts_ early return for the same reason as the F13 steps.
		$applied = array_merge( $applied, self::upgrade_payments_schema() );

		// F11 (form limits, save and resume), DB version 1.6: the counter table (F02's design,
		// created by whichever of F02 / F11 comes first), the draft table and a form_id index on
		// the entries. Idempotent, and before the emsfb_stts_ early return like the steps above.
		$applied = array_merge( $applied, self::upgrade_f11_schema() );
		// F03 (text field rules), DB version 1.7: the unique-value claims. emsfb_msg_ already has an
		// index starting with form_id (F13 form_date), which the backfill and the fallback scan use.
		$applied = array_merge( $applied, self::upgrade_f03_schema() );
		// F02 (one-time codes), DB version 1.8: the challenge table. Idempotent, before the early return.
		$applied = array_merge( $applied, self::upgrade_f02_schema() );
		// F05 (choices), DB version 1.9: the per-choice capacity table and the counts of older booking
		// forms copied into it. Idempotent, before the early return.
		$applied = array_merge( $applied, self::upgrade_f05_schema() );
		// F14 (entries management), DB version 1.10: entry_status / starred / trashed_at / edited_at and the keys
		// form_status_date / read_ on emsfb_msg_ (one ALTER), the notes, history and statistics tables, and the
		// one-off backfill of the statistics (a cron event, never inside the upgrade). Before the early return.
		$applied = array_merge( $applied, self::upgrade_f14_schema() );
		// F15 (builder productivity), DB version 1.11: the form versions table. Idempotent, before the early return.
		$applied = array_merge( $applied, self::upgrade_f15_schema() );
		// F20-core (customer portal contract), DB version 1.12: the owner index, emsfb_msg_.uid's key, owner_state;
		// 1.13 (portal contract 1.4): emsfb_draft_.page_url.
		$applied = array_merge( $applied, self::upgrade_f20_schema() );

		$table   = $wpdb->prefix . 'emsfb_stts_';

		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( ! $exists ) {
			return $applied;
		}

		// The session table is read on every form page view and on every submit,
		// but shipped with only PRIMARY(id) - so both hot lookups were full table
		// scans that got slower as the table grew.
		$wanted = array(
			'sid'    => "ADD KEY sid (sid)",
			'lookup' => "ADD KEY lookup (fid,uid,active)",
			'date'   => "ADD KEY date (`date`)",
		);

		$present = array();
		$rows    = $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A );
		foreach ( (array) $rows as $row ) {
			if ( isset( $row['Key_name'] ) ) {
				$present[ $row['Key_name'] ] = true;
			}
		}

		foreach ( $wanted as $key_name => $clause ) {
			if ( isset( $present[ $key_name ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, clause from the literal map above
			$ok = $wpdb->query( "ALTER TABLE `{$table}` {$clause}" );
			if ( false !== $ok ) {
				$applied[] = "emsfb_stts_: {$clause}";
			}
		}

		update_option( 'Emsfb_db_version', EMSFB_DB_VERSION );

		return $applied;
	}

	/** Columns emsfb_msg_ gets from DB 1.4 (F13), 1.10 (F14) and 1.12 (F20-core), in that order. */
	const MSG_COLUMNS = array(
		'uid'            => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
		'prv_state'      => 'TINYINT NOT NULL DEFAULT 0',
		'entry_status'   => 'TINYINT NOT NULL DEFAULT 0',
		'starred'        => 'TINYINT NOT NULL DEFAULT 0',
		'trashed_at'     => 'DATETIME NULL DEFAULT NULL',
		'edited_at'      => 'DATETIME NULL DEFAULT NULL',
		'owner_state'    => 'TINYINT NOT NULL DEFAULT 0',
		'owner_state_at' => 'DATETIME NULL DEFAULT NULL',
	);

	/** Keys emsfb_msg_ gets from DB 1.4, 1.10 and 1.12. */
	const MSG_KEYS = array(
		'form_date'        => '(`form_id`,`date`)',
		'track'            => '(`track`)',
		'date'             => '(`date`)',
		'form_status_date' => '(`form_id`,`entry_status`,`date`)',
		'read_'            => '(`read_`)',
		'uid'              => '(`uid`)',
	);

	/**
	 * emsfb_msg_ in as few table rebuilds as the server allows (UPG-01: on 1,000,000 entries on MySQL 8.4 the steps
	 * of 1.4, 1.10 and 1.12 took five ALTERs and 28 s, two of them rebuilding the table, 12.5 s and 10.5 s):
	 *  1. the missing columns with ALGORITHM=INSTANT (MySQL 8.0.12+, MariaDB 10.3+: no copy, no rebuild);
	 *  2. the missing keys in one ALTER (built in place, the table is read once);
	 *  where the server refuses INSTANT (MySQL 5.7, older MariaDB, SQLite), the columns and the keys in ONE ALTER
	 *  (one rebuild); where it refuses that too, the per-version steps after this one add each part on its own.
	 * Every part is looked up first: a second run, or a site that has them, issues nothing.
	 *
	 * @return array<int, string> Applied steps.
	 */
	public static function upgrade_msg_table() {
		global $wpdb;
		$applied = array();
		$table = $wpdb->prefix . 'emsfb_msg_';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return $applied;
		}
		$cols = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		foreach ( (array) $wpdb->get_results( "SHOW COLUMNS FROM `{$table}`", ARRAY_A ) as $row ) {
			if ( isset( $row['Field'] ) ) $cols[ strtolower( $row['Field'] ) ] = true;
		}
		$keys = array();
		$first = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ) as $row ) {
			if ( ! isset( $row['Key_name'] ) ) continue;
			$keys[ $row['Key_name'] ] = true;
			if ( isset( $row['Seq_in_index'], $row['Column_name'] ) && (int) $row['Seq_in_index'] === 1 ) $first[ $row['Column_name'] ] = true;
		}
		if ( ! $cols ) {
			return $applied; // The server could not describe the table: leave it to the per-version steps.
		}
		$add_cols = array();
		foreach ( self::MSG_COLUMNS as $col => $def ) {
			if ( ! isset( $cols[ $col ] ) ) $add_cols[ "ADD COLUMN {$col}" ] = "ADD COLUMN `{$col}` {$def}";
		}
		$add_keys = array();
		foreach ( self::MSG_KEYS as $key => $def ) {
			if ( ! isset( $keys[ $key ] ) ) $add_keys[ "ADD KEY {$key}" ] = "ADD KEY `{$key}` {$def}";
		}
		$done = function ( $clauses ) use ( &$applied ) {
			foreach ( array_keys( $clauses ) as $c ) $applied[] = "emsfb_msg_: {$c}";
		};
		// A server without INSTANT answers an error here: expected, not reported (the combined ALTER below follows).
		$suppress = method_exists( $wpdb, 'suppress_errors' ) ? $wpdb->suppress_errors( true ) : null;
		if ( $add_cols ) {
			// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL: table from $wpdb->prefix, clauses from the literal maps above
			if ( false !== $wpdb->query( "ALTER TABLE `{$table}` " . implode( ', ', $add_cols ) . ', ALGORITHM=INSTANT' ) ) {
				$done( $add_cols );
				$add_cols = array();
			}
		}
		if ( $suppress !== null ) $wpdb->suppress_errors( $suppress );
		$all = $add_cols + $add_keys;
		if ( $all ) {
			// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery.SchemaChange -- as above
			if ( false !== $wpdb->query( "ALTER TABLE `{$table}` " . implode( ', ', $all ) ) ) {
				$done( $all );
			}
		}
		if ( class_exists( '\\Emsfb\\Entries' ) ) \Emsfb\Entries::reset_ready();
		return $applied;
	}

	/**
	 * DB 1.15: emsfb_stts_.tc, then emsfb_msg_.track to varchar(20), when shorter (longer VARCHARs need no table copy on
	 * MySQL 5.7+ and MariaDB 10.2+). The column keeps its collation. Track_Code makes codes as long as track takes, so
	 * track waits for tc, and a refused ALTER loses nothing. Idempotent.
	 *
	 * @return array<int, string> Applied steps.
	 */
	public static function upgrade_code_columns() {
		global $wpdb;
		$applied = array();
		foreach ( array( 'emsfb_stts_' => 'tc', 'emsfb_msg_' => 'track' ) as $short => $col ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) continue;
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$c = $wpdb->get_results( $wpdb->prepare( "SHOW FULL COLUMNS FROM `{$table}` LIKE %s", $col ), ARRAY_A );
			$c = isset( $c[0] ) ? (array) $c[0] : array();
			if ( ! isset( $c['Type'] ) || ! preg_match( '/^varchar\((\d+)\)/i', $c['Type'], $m ) || (int) $m[1] >= 20 ) continue;
			$collate = ! empty( $c['Collation'] ) && preg_match( '/^\w+$/', $c['Collation'] ) ? ' COLLATE ' . $c['Collation'] : '';
			// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL: table from $wpdb->prefix, names from the literal map above
			if ( false === $wpdb->query( "ALTER TABLE `{$table}` MODIFY `{$col}` varchar(20){$collate} NOT NULL" ) ) break;
			$applied[] = "{$short}: MODIFY {$col}";
		}
		return $applied;
	}

	/**
	 * PAY00: emsfb_pmt_, emsfb_pmt_evt_, emsfb_pmt_rfd_, emsfb_coupon_ (DB version 1.5).
	 * Idempotent: a table that exists is never touched. Without dbDelta (a stripped
	 * environment) nothing is attempted; the next request retries.
	 *
	 * @return array<int, string> Applied steps.
	 */
	public static function upgrade_payments_schema() {
		global $wpdb;
		$applied = array();
		if ( ! class_exists( '\\Emsfb\\Payments\\Store' ) ) {
			$f = __DIR__ . '/payments/class-Emsfb-payment-store.php';
			if ( ! is_readable( $f ) ) {
				return $applied;
			}
			require_once $f;
		}
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return $applied;
		}
		$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		foreach ( \Emsfb\Payments\Store::ddl( $wpdb->prefix, $collate ) as $short => $sql ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				continue;
			}
			self::create_table_if_absent( $sql );
			$applied[] = "{$short}: CREATE TABLE";
		}
		$applied = array_merge( $applied, self::upgrade_coupon_columns() );
		// The Payments screen and its AJAX actions check this capability (administrators only).
		if ( function_exists( 'get_role' ) ) {
			$role = get_role( 'administrator' );
			if ( $role && ! $role->has_cap( 'Emsfb_payments' ) ) {
				$role->add_cap( 'Emsfb_payments' );
			}
		}
		return $applied;
	}

	/**
	 * PAY00 phase 2 (DB 1.14): the coupon columns of an emsfb_coupon_ made before (amounts and minimums per
	 * currency, uses held by open payments, note, updated_at). One ALTER with only the missing columns; idempotent.
	 *
	 * @return array<int, string> Applied steps.
	 */
	public static function upgrade_coupon_columns() {
		global $wpdb;
		$table = $wpdb->prefix . 'emsfb_coupon_';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) return array();
		$want = array(
			'amounts'     => "ADD COLUMN amounts varchar(500) NOT NULL DEFAULT ''",
			'min_amounts' => "ADD COLUMN min_amounts varchar(500) NOT NULL DEFAULT ''",
			'held'        => 'ADD COLUMN held int(11) unsigned NOT NULL DEFAULT 0',
			'note'        => "ADD COLUMN note varchar(190) NOT NULL DEFAULT ''",
			'updated_at'  => 'ADD COLUMN updated_at datetime NULL',
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- table from $wpdb->prefix
		$have = $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
		$add = array();
		foreach ( $want as $col => $sql ) {
			if ( ! in_array( $col, (array) $have, true ) ) $add[] = $sql;
		}
		if ( ! $add ) return array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL cannot be prepared: table from $wpdb->prefix, columns fixed above
		return false !== $wpdb->query( "ALTER TABLE `{$table}` " . implode( ', ', $add ) ) ? array( 'emsfb_coupon_: ' . implode( ', ', $add ) ) : array();
	}

	/** F03: CREATE TABLE statement of emsfb_uniq_ (dbDelta format). */
	public static function f03_ddl( $prefix, $charset_collate = '' ) {
		if ( ! class_exists( '\\Emsfb\\Unique_Values' ) && is_readable( __DIR__ . '/class-Emsfb-unique.php' ) ) {
			require_once __DIR__ . '/class-Emsfb-unique.php';
		}
		return class_exists( '\\Emsfb\\Unique_Values' ) ? array( 'emsfb_uniq_' => \Emsfb\Unique_Values::ddl( $prefix, $charset_collate ) ) : array();
	}

	/** F03, DB version 1.7: emsfb_uniq_ when missing (idempotent). */
	public static function upgrade_f03_schema() {
		global $wpdb;
		$applied = array();
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return $applied;
		}
		$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		foreach ( self::f03_ddl( $wpdb->prefix, $collate ) as $short => $sql ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				continue;
			}
			self::create_table_if_absent( $sql );
			$applied[] = "{$short}: CREATE TABLE";
		}
		if ( class_exists( '\\Emsfb\\Unique_Values' ) ) {
			\Emsfb\Unique_Values::reset_ready();
		}
		return $applied;
	}

	/** F02: CREATE TABLE statement of emsfb_vrfy_ (dbDelta format). */
	public static function f02_ddl( $prefix, $charset_collate = '' ) {
		if ( ! class_exists( '\\Emsfb\\Verification' ) && is_readable( __DIR__ . '/class-Emsfb-verification.php' ) ) {
			if ( ! interface_exists( '\\Emsfb\\Verification\\Provider' ) && is_readable( __DIR__ . '/verification/interface-provider.php' ) ) {
				require_once __DIR__ . '/verification/interface-provider.php';
			}
			require_once __DIR__ . '/class-Emsfb-verification.php';
		}
		return class_exists( '\\Emsfb\\Verification' ) ? array( 'emsfb_vrfy_' => \Emsfb\Verification::ddl( $prefix, $charset_collate ) ) : array();
	}

	/** F02, DB version 1.8: emsfb_vrfy_ when missing (idempotent; emsfb_vrfy_rl_ is F11's). */
	public static function upgrade_f02_schema() {
		global $wpdb;
		$applied = array();
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return $applied;
		}
		$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		foreach ( self::f02_ddl( $wpdb->prefix, $collate ) as $short => $sql ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				continue;
			}
			self::create_table_if_absent( $sql );
			$applied[] = "{$short}: CREATE TABLE";
		}
		if ( class_exists( '\\Emsfb\\Verification' ) ) {
			\Emsfb\Verification::reset_ready();
		}
		return $applied;
	}

	/** F05: CREATE TABLE statement of emsfb_stock_ (dbDelta format). */
	public static function f05_ddl( $prefix, $charset_collate = '' ) {
		foreach ( array( 'Choices' => 'class-Emsfb-choices.php', 'Stock' => 'class-Emsfb-stock.php' ) as $class => $file ) {
			if ( ! class_exists( '\\Emsfb\\' . $class ) && is_readable( __DIR__ . '/' . $file ) ) {
				require_once __DIR__ . '/' . $file;
			}
		}
		return class_exists( '\\Emsfb\\Stock' ) ? array( 'emsfb_stock_' => \Emsfb\Stock::ddl( $prefix, $charset_collate ) ) : array();
	}

	/**
	 * F05, DB version 1.9: emsfb_stock_ when missing, then the registered_count of older booking forms
	 * copied into it (INSERT IGNORE: a second run, or a count a submit already moved, is not touched).
	 */
	public static function upgrade_f05_schema() {
		global $wpdb;
		$applied = array();
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return $applied;
		}
		$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		foreach ( self::f05_ddl( $wpdb->prefix, $collate ) as $short => $sql ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				continue;
			}
			self::create_table_if_absent( $sql );
			$applied[] = "{$short}: CREATE TABLE";
		}
		if ( class_exists( '\\Emsfb\\Stock' ) ) {
			\Emsfb\Stock::reset_ready();
			if ( ! get_option( \Emsfb\Stock::MIGRATED_OPTION ) && \Emsfb\Stock::ready() ) {
				$n = \Emsfb\Stock::migrate_booking_counts();
				update_option( \Emsfb\Stock::MIGRATED_OPTION, 1, false );
				$applied[] = "emsfb_stock_: booking counts ({$n})";
			}
		}
		return $applied;
	}

	/** F14: CREATE TABLE statements of emsfb_msg_notes_, emsfb_msg_log_ and emsfb_stats_ (dbDelta format). */
	public static function f14_ddl( $prefix, $charset_collate = '' ) {
		if ( ! class_exists( '\\Emsfb\\Entries' ) && is_readable( __DIR__ . '/admin/class-Emsfb-entries.php' ) ) {
			require_once __DIR__ . '/admin/class-Emsfb-entries.php';
		}
		return class_exists( '\\Emsfb\\Entries' ) ? \Emsfb\Entries::ddl( $prefix, $charset_collate ) : array();
	}

	/**
	 * F14, DB version 1.10. Each step looks first, so a second run changes nothing:
	 *  - emsfb_msg_: the missing columns and keys in one ALTER TABLE (Entries::upgrade_msg_table());
	 *  - the three tables when missing;
	 *  - the statistics backfill scheduled once (option emsfb_stats_bf).
	 *
	 * @return array<int, string> Applied steps.
	 */
	public static function upgrade_f14_schema() {
		global $wpdb;
		$applied = array();
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		$ddl = self::f14_ddl( $wpdb->prefix, $collate );
		if ( ! $ddl ) {
			return $applied;
		}
		$applied = array_merge( $applied, \Emsfb\Entries::upgrade_msg_table() );
		if ( function_exists( 'dbDelta' ) ) {
			foreach ( $ddl as $short => $sql ) {
				$table = $wpdb->prefix . $short;
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
					continue;
				}
				self::create_table_if_absent( $sql );
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
					$applied[] = "{$short}: CREATE TABLE";
				}
			}
		}
		\Emsfb\Entries::reset_ready();
		if ( \Emsfb\Entries::ready() && \Emsfb\Entries::schedule_backfill() ) {
			$applied[] = 'emsfb_stats_: backfill scheduled';
		}
		return $applied;
	}

	/** F15: CREATE TABLE statement of emsfb_form_rev_ (dbDelta format). */
	public static function f15_ddl( $prefix, $charset_collate = '' ) {
		if ( ! class_exists( '\\Emsfb\\Revisions' ) && is_readable( __DIR__ . '/class-Emsfb-revisions.php' ) ) {
			require_once __DIR__ . '/class-Emsfb-revisions.php';
		}
		return class_exists( '\\Emsfb\\Revisions' ) ? \Emsfb\Revisions::ddl( $prefix, $charset_collate ) : array();
	}

	/**
	 * F15, DB version 1.11: emsfb_form_rev_ when it is missing (a second run changes nothing). Placed before the
	 * emsfb_stts_ early return of upgrade_schema(): a site without the session table gets it too.
	 *
	 * @return array<int, string> Applied steps.
	 */
	public static function upgrade_f15_schema() {
		global $wpdb;
		$applied = array();
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		if ( ! function_exists( 'dbDelta' ) ) {
			return $applied;
		}
		foreach ( self::f15_ddl( $wpdb->prefix, $collate ) as $short => $sql ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				// A table made by an early build of 1.11 has no extras column (F15-D): added once, looked up first.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
				if ( 'emsfb_form_rev_' === $short && ! $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", 'extras' ) )
					&& false !== $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `extras` MEDIUMTEXT NULL" ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$applied[] = 'emsfb_form_rev_: ADD COLUMN extras';
				}
				continue;
			}
			self::create_table_if_absent( $sql );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				$applied[] = "{$short}: CREATE TABLE";
			}
		}
		if ( class_exists( '\\Emsfb\\Revisions' ) ) \Emsfb\Revisions::reset_ready();
		return $applied;
	}

	/** F11: CREATE TABLE statements of emsfb_vrfy_rl_ and emsfb_draft_ (dbDelta format). */
	public static function f11_ddl( $prefix, $charset_collate = '' ) {
		foreach ( array( 'Rate_Limit' => 'class-Emsfb-rate-limit.php', 'Drafts' => 'class-Emsfb-drafts.php' ) as $class => $file ) {
			if ( ! class_exists( '\\Emsfb\\' . $class ) && is_readable( __DIR__ . '/' . $file ) ) {
				require_once __DIR__ . '/' . $file;
			}
		}
		$out = array();
		if ( class_exists( '\\Emsfb\\Rate_Limit' ) ) $out['emsfb_vrfy_rl_'] = \Emsfb\Rate_Limit::ddl( $prefix, $charset_collate );
		if ( class_exists( '\\Emsfb\\Drafts' ) ) $out['emsfb_draft_'] = \Emsfb\Drafts::ddl( $prefix, $charset_collate );
		return $out;
	}

	/**
	 * F11, DB version 1.6. Each step looks first, so a second run changes nothing:
	 *  - emsfb_vrfy_rl_ and emsfb_draft_ are created when missing;
	 *  - emsfb_vrfy_rl_ gets KEY scope when an earlier copy (F02's DDL) lacks it;
	 *  - emsfb_msg_ gets KEY form_id only when no index starts with form_id (F13's
	 *    form_date (form_id, date) already serves every per-form count and list).
	 *
	 * @return array<int, string> Applied steps.
	 */
	public static function upgrade_f11_schema() {
		global $wpdb;
		$applied = array();
		if ( ! function_exists( 'dbDelta' ) && defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		foreach ( self::f11_ddl( $wpdb->prefix, $collate ) as $short => $sql ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				continue;
			}
			if ( ! function_exists( 'dbDelta' ) ) {
				continue;
			}
			self::create_table_if_absent( $sql );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
				$applied[] = "{$short}: CREATE TABLE";
			}
		}
		if ( class_exists( '\\Emsfb\\Rate_Limit' ) ) {
			\Emsfb\Rate_Limit::reset_ready();
		}
		$keys = array(
			'emsfb_vrfy_rl_' => array( 'scope' => array( 'scope', '(`scope`)' ) ),
			// form_date is F13's (form_id, date): it serves the same lookups.
			'emsfb_msg_'     => array( 'form_id' => array( 'form_id', '(`form_id`)', 'form_date' ) ),
		);
		foreach ( $keys as $short => $wanted ) {
			$table = $wpdb->prefix . $short;
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
				continue;
			}
			$present = array();
			$first   = array();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ) as $row ) {
				if ( ! isset( $row['Key_name'] ) ) continue;
				$present[ $row['Key_name'] ] = true;
				if ( isset( $row['Seq_in_index'], $row['Column_name'] ) && (int) $row['Seq_in_index'] === 1 ) {
					$first[ $row['Column_name'] ] = true;
				}
			}
			foreach ( $wanted as $key_name => $def ) {
				// Any index whose first column is the wanted one already serves the lookup.
				if ( isset( $present[ $key_name ] ) || isset( $first[ $def[0] ] ) || ( isset( $def[2] ) && isset( $present[ $def[2] ] ) ) ) continue;
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, key from the literal map above
				if ( false !== $wpdb->query( "ALTER TABLE `{$table}` ADD KEY `{$key_name}` {$def[1]}" ) ) {
					$applied[] = "{$short}: ADD KEY {$key_name}";
				}
			}
		}
		return $applied;
	}

	/**
	 * F13: columns and keys on emsfb_msg_ / emsfb_rsp_ (DB version 1.4).
	 * Idempotent: SHOW COLUMNS / SHOW INDEX first, ALTER only what is missing.
	 *
	 * @return array<int, string> Applied steps.
	 */
	private static function upgrade_privacy_schema() {
		global $wpdb;

		$applied = array();
		$steps   = array(
			'emsfb_msg_' => array(
				'columns' => array(
					'uid'       => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
					'prv_state' => 'TINYINT NOT NULL DEFAULT 0',
				),
				'keys'    => array(
					'form_date' => '(`form_id`,`date`)',
					'track'     => '(`track`)',
					'date'      => '(`date`)',
				),
			),
			'emsfb_rsp_' => array(
				'columns' => array(),
				'keys'    => array(
					'msg_id' => '(`msg_id`)',
				),
			),
		);

		foreach ( $steps as $short => $step ) {
			$table = $wpdb->prefix . $short;
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
				continue;
			}
			foreach ( $step['columns'] as $column => $definition ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
				$has = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $column ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, column and definition from the literal map above
				if ( empty( $has ) && false !== $wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}" ) ) {
					$applied[] = "{$short}: ADD COLUMN {$column}";
				}
			}
			if ( empty( $step['keys'] ) ) {
				continue;
			}
			$present = array();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			foreach ( (array) $wpdb->get_results( "SHOW INDEX FROM `{$table}`", ARRAY_A ) as $row ) {
				if ( isset( $row['Key_name'] ) ) {
					$present[ $row['Key_name'] ] = true;
				}
			}
			foreach ( $step['keys'] as $key_name => $columns ) {
				if ( isset( $present[ $key_name ] ) ) {
					continue;
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix, key from the literal map above
				if ( false !== $wpdb->query( "ALTER TABLE `{$table}` ADD KEY `{$key_name}` {$columns}" ) ) {
					$applied[] = "{$short}: ADD KEY {$key_name}";
				}
			}
		}

		return $applied;
	}

}
