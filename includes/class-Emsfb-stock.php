<?php
/**
 * F05-D/E: how many times each choice may be picked (spec §5.4).
 *
 * The count of one choice is one row of {prefix}emsfb_stock_ (form_id, field_id, option_id → used),
 * never the form JSON. Taking a place is one conditional UPDATE (used = used + 1 WHERE used < cap):
 * of two submissions after the last place at the same moment, exactly one changes the row — the
 * same atomic pattern as F11's Rate_Limit and F03's claims (MySQL, MariaDB and SQLite alike).
 *
 * Which choices count:
 *  - a field with inv_on = "1" (Pro): choices with inv_cap (a whole number; none = no limit);
 *  - an older booking form (row 0 booking = 1): choices with mlen (as before, any plan); their
 *    registered_count is where the count starts (read, never written again) and dateExp still closes them.
 *
 * Life of a place, the same as F11 places and F03 values:
 *  - taken in insert_message_db() (every endpoint: the submit, payments/create, the legacy gateway
 *    routes, the offline add-on's restore, AutoPilot) after the F11 places and the F03 claims, in a
 *    fixed order (sorted keys: no deadlock), all or nothing;
 *  - given back when the entry is not stored (any later refusal, a failed insert);
 *  - a pending payment keeps it; a failed / cancelled / expired payment gives it back (a hold), "Try
 *    again" takes it again or is refused when the choice filled up meanwhile; a payment paid after it
 *    was given back takes it again even above the cap (the money was taken; logged);
 *  - deleting an entry gives it back when the field has inv_release = "1" (spec open question 1);
 *    deleting the form removes its counts.
 * Without the table (an incomplete upgrade) a choice with a capacity is refused (efb_stock_unavailable,
 * 503): never the old unlocked path (open question 3).
 *
 * Phase 2, shared stock pools (Pro, the plan of capacities): a pool (option emsfb_stock_pools: id => name, cap)
 * is one row of the same table with form_id 0, field_id "@pool" and option_id = the pool id. A choice linked to
 * it (inv_pool, on a field with inv_on) takes one place of the pool too, with the same conditional UPDATE, so
 * the last place of a pool goes to exactly one submission of any form. The claim of a pool keeps the field and
 * choice of the answer (f, o: messages and field_id stay the same) and names its row with fid / tf / to. It is
 * given back exactly like a choice's own place (inv_release on a permanent delete, a failed payment).
 *
 * Review 2 (S17, S18): what an entry took from a pool is written down when it is stored (the pool ledger,
 * {prefix}emsfb_stkpl_: msg_id, pool, field, choice, inv_release at that time), and a delete or an edit gives back
 * exactly those places, never what today's links would say. So a choice linked to a pool after its entries were
 * made gives nothing back for them, a choice unlinked later (or a lapsed plan) still gives back what it took, and
 * deleting a whole form gives its entries' pool places back (the form row is gone by then: the ledger keeps the
 * inv_release of the field). The pool counts already stored are kept as they are (owner rule 23); an entry stored
 * before the ledger (no row) gives no pool place back, as nothing says it took one.
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Stock {

	const TABLE = 'emsfb_stock_';
	const HOLD_OPTION = 'efb_stkh_';
	const MIGRATED_OPTION = 'emsfb_stock_migrated';
	const POOLS_OPTION = 'emsfb_stock_pools';
	const POOL_FIELD = '@pool';
	const LEDGER = 'emsfb_stkpl_';

	private static $ready = null;

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/** CREATE TABLE in the dbDelta format of Install (spec §5.4). */
	public static function ddl($prefix, $charset_collate = '') {
		return "CREATE TABLE {$prefix}" . self::TABLE . " (
  `form_id` int(11) NOT NULL,
  `field_id` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `option_id` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `used` int(11) NOT NULL DEFAULT 0,
  `updated` datetime NOT NULL,
  PRIMARY KEY  (form_id,field_id,option_id)
) {$charset_collate};";
	}

	public static function ready() {
		if (self::$ready !== null) return self::$ready;
		global $wpdb;
		$t = self::table();
		self::$ready = is_object($wpdb) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
		return self::$ready;
	}

	public static function reset_ready() {
		self::$ready = null;
	}

	public static function register() {
		if (!function_exists('add_action')) return;
		add_action('efb_payment_status_changed', array(__CLASS__, 'on_payment_status'), 10, 4);
		// After F03 (9) and before F11 (10): a retry refused for a full choice takes nothing else.
		add_filter('efb_payment_retry_gate', array(__CLASS__, 'retry_gate'), 9, 2);
		add_action('efb_message_deleted', array(__CLASS__, 'on_message_deleted'), 10, 4);
		add_action('efb_form_deleted', array(__CLASS__, 'forget_form'), 10, 1);
	}

	private static function now_sql() {
		return function_exists('current_time') ? current_time('mysql', 1) : gmdate('Y-m-d H:i:s');
	}

	/* ------------------------------------------------------------ which choices count */

	/** Whether a field's choices have capacities (inv_on on a Pro plan, or an older booking form). */
	public static function tracked($f, $row0 = null) {
		if (!is_array($f) || !Choices::has($f, 'inventory')) return false;
		if (Choices::on($f, 'inv_on') && Choices::plan_ok('inventory')) return true;
		return isset($f['inv_mode']) && $f['inv_mode'] === 'booking';
	}

	/**
	 * The capacity of one choice: an integer, or null for "no limit". inv_cap on an inventory field,
	 * mlen on an older booking form ("" or not a number = no limit).
	 */
	public static function cap($f, $opt) {
		if (!is_array($opt)) return null;
		if (Choices::on($f, 'inv_on') && Choices::plan_ok('inventory')) {
			return isset($opt['inv_cap']) && is_scalar($opt['inv_cap']) && preg_match('/^\d{1,9}$/D', trim((string) $opt['inv_cap'])) ? (int) $opt['inv_cap'] : null;
		}
		if (isset($f['inv_mode']) && $f['inv_mode'] === 'booking') {
			return isset($opt['mlen']) && is_scalar($opt['mlen']) && preg_match('/^\d{1,9}$/D', trim((string) $opt['mlen'])) ? (int) $opt['mlen'] : null;
		}
		return null;
	}

	/** Where a new count starts: the count an older booking form kept in its JSON. */
	public static function seed($opt) {
		return is_array($opt) && isset($opt['registered_count']) && is_numeric($opt['registered_count']) ? max(0, (int) $opt['registered_count']) : 0;
	}

	/**
	 * The stored rows with booking marked on the fields of a booking form (row 0 booking = 1): the
	 * field rows get inv_mode = 'booking' (in memory only) so one rule reads both kinds.
	 */
	public static function mark_rows(array $rows) {
		$booking = isset($rows[0]) && is_array($rows[0]) && isset($rows[0]['booking']) && in_array($rows[0]['booking'], array(1, '1', true, 'true'), true);
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r)) continue;
			if (isset($r['inv_mode'])) unset($rows[$i]['inv_mode']);
			if ($booking && in_array($r['type'] ?? '', array('radio', 'checkbox', 'select', 'imgRadio'), true)) $rows[$i]['inv_mode'] = 'booking';
		}
		return $rows;
	}

	/**
	 * The claims of the rows being stored: one per chosen choice that has a capacity, sorted by key.
	 * [['f' => field id, 'o' => option id, 'cap' => int, 'seed' => int, 'label' => text], …]
	 */
	public static function claims(array $form_rows, array $items) {
		$rows = self::mark_rows($form_rows);
		$fields = array();
		$opts = array();
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || !isset($r['id_'])) continue;
			if (($r['type'] ?? '') === 'option') { $opts[(string) ($r['parent'] ?? '')][(string) $r['id_']] = $r; continue; }
			$fields[(string) $r['id_']] = $r;
		}
		$by_text = function ($pid, $text) use ($opts) {
			$t = html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8');
			foreach (isset($opts[$pid]) ? $opts[$pid] : array() as $o) {
				if (isset($o['value']) && is_scalar($o['value']) && html_entity_decode((string) $o['value'], ENT_QUOTES, 'UTF-8') === $t) return $o;
			}
			return null;
		};
		$out = array();
		foreach ($items as $it) {
			if (!is_array($it) || !isset($it['id_']) || !is_scalar($it['id_']) || !empty($it['other'])) continue;
			$pid = (string) $it['id_'];
			if (!isset($fields[$pid]) || !self::tracked($fields[$pid])) continue;
			$f = $fields[$pid];
			$picked = array();
			$ob = isset($it['id_ob']) && is_scalar($it['id_ob']) ? (string) $it['id_ob'] : '';
			if ($ob !== '' && isset($opts[$pid][$ob])) $picked[] = $opts[$pid][$ob];
			elseif (in_array($f['type'], array('multiselect', 'payMultiselect'), true)) {
				foreach (array_filter(explode('@efb!', (string) ($it['value'] ?? '')), 'strlen') as $p) { $o = $by_text($pid, $p); if ($o) $picked[] = $o; }
			} else {
				$o = $by_text($pid, isset($it['value']) ? $it['value'] : '');
				if ($o) $picked[] = $o;
			}
			foreach ($picked as $o) {
				$cap = self::cap($f, $o);
				$pool = self::pool_of($f, $o);
				if ($cap === null && $pool === null) continue;
				// F09: the same choice in several repeater rows takes one place per row (ri in the key).
				$key = $pid . "\x00" . (string) $o['id_'] . (isset($it['ri']) && is_scalar($it['ri']) ? "\x00" . (string) $it['ri'] : '');
				if ($cap !== null) $out[$key] = array('f' => $pid, 'o' => (string) $o['id_'], 'cap' => $cap, 'seed' => self::seed($o), 'label' => (string) ($o['value'] ?? ''));
				// Phase 2: one place of the shared pool as well (its own row: form 0, "@pool", the pool id).
				if ($pool !== null) $out[$key . "\x00@"] = array('f' => $pid, 'o' => (string) $o['id_'], 'cap' => $pool['cap'], 'seed' => 0, 'label' => (string) ($o['value'] ?? ''), 'fid' => 0, 'tf' => self::POOL_FIELD, 'to' => $pool['id']);
			}
		}
		ksort($out, SORT_STRING);
		return array_values($out);
	}

	/* ------------------------------------------------------------ take and give back */

	/**
	 * Takes one place of every claim, all or nothing. ['ok' => true, 'taken' => claims] or
	 * ['ok' => false, 'claim' => the full one] / ['ok' => false, 'error' => 'unavailable'] with nothing taken.
	 */
	public static function reserve($fid, array $claims) {
		global $wpdb;
		if (!$claims) return array('ok' => true, 'taken' => array());
		if (!self::ready()) return array('ok' => false, 'error' => 'unavailable', 'claim' => $claims[0]);
		$t = self::table();
		$taken = array();
		foreach ($claims as $c) {
			$now = self::now_sql();
			list($rf, $rfield, $ropt) = self::row_of($fid, $c);
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$ins = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO `{$t}` (form_id, field_id, option_id, used, updated) VALUES (%d, %s, %s, %d, %s)", $rf, $rfield, $ropt, (int) $c['seed'], $now));
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$ok = $ins === false ? false : $wpdb->query($wpdb->prepare("UPDATE `{$t}` SET used = used + 1, updated = %s WHERE form_id = %d AND field_id = %s AND option_id = %s AND used < %d", $now, $rf, $rfield, $ropt, (int) $c['cap']));
			if ($ok !== 1) {
				self::release($fid, $taken);
				return $ins === false || $ok === false ? array('ok' => false, 'error' => 'unavailable', 'claim' => $c) : array('ok' => false, 'claim' => $c);
			}
			$taken[] = $c;
		}
		return array('ok' => true, 'taken' => $taken);
	}

	/** Gives one place of each claim back (never below 0). */
	public static function release($fid, array $claims) {
		global $wpdb;
		if (!$claims || !self::ready()) return 0;
		$t = self::table();
		$n = 0;
		foreach ($claims as $c) {
			if (!is_array($c) || !isset($c['f'], $c['o'])) continue;
			list($rf, $rfield, $ropt) = self::row_of($fid, $c);
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$n += (int) $wpdb->query($wpdb->prepare("UPDATE `{$t}` SET used = used - 1, updated = %s WHERE form_id = %d AND field_id = %s AND option_id = %s AND used > 0", self::now_sql(), $rf, $rfield, $ropt));
		}
		return $n;
	}

	/** Counts one more without the cap (a payment that was paid after its place had been given back). */
	public static function force($fid, array $claims) {
		global $wpdb;
		if (!$claims || !self::ready()) return 0;
		$t = self::table();
		$n = 0;
		foreach ($claims as $c) {
			list($rf, $rfield, $ropt) = self::row_of($fid, $c);
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$wpdb->query($wpdb->prepare("INSERT IGNORE INTO `{$t}` (form_id, field_id, option_id, used, updated) VALUES (%d, %s, %s, %d, %s)", $rf, $rfield, $ropt, (int) $c['seed'], self::now_sql()));
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$n += (int) $wpdb->query($wpdb->prepare("UPDATE `{$t}` SET used = used + 1, updated = %s WHERE form_id = %d AND field_id = %s AND option_id = %s", self::now_sql(), $rf, $rfield, $ropt));
		}
		return $n;
	}

	/** option id => places left, for every choice with a capacity of the form (rows = the stored form). */
	public static function left($fid, array $form_rows) {
		global $wpdb;
		$rows = self::mark_rows($form_rows);
		$caps = array();
		$fields = array();
		foreach ($rows as $i => $r) if ($i > 0 && is_array($r) && isset($r['id_']) && ($r['type'] ?? '') !== 'option') $fields[(string) $r['id_']] = $r;
		foreach ($rows as $i => $r) {
			if ($i < 1 || !is_array($r) || ($r['type'] ?? '') !== 'option' || !isset($r['parent'], $fields[(string) $r['parent']])) continue;
			$f = $fields[(string) $r['parent']];
			if (!self::tracked($f)) continue;
			$cap = self::cap($f, $r);
			$pool = self::pool_of($f, $r);
			if ($cap === null && $pool === null) continue;
			$caps[(string) $r['parent'] . "\x00" . (string) $r['id_']] = array($cap, self::seed($r), (string) $r['id_'], $pool);
		}
		if (!$caps) return array();
		$used = array();
		$pool_used = array();
		if (self::ready()) {
			$t = self::table();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT field_id, option_id, used FROM `{$t}` WHERE form_id = %d", (int) $fid), ARRAY_A) as $r) {
				$used[(string) $r['field_id'] . "\x00" . (string) $r['option_id']] = (int) $r['used'];
			}
			if (array_filter(array_column($caps, 3))) $pool_used = self::pool_used();
		}
		$out = array();
		foreach ($caps as $k => $c) {
			$l = $c[0] === null ? null : max(0, $c[0] - (isset($used[$k]) ? $used[$k] : $c[1]));
			// Phase 2: a choice in a shared pool has at most what the pool has left.
			if ($c[3] !== null) { $pl = max(0, $c[3]['cap'] - (isset($pool_used[$c[3]['id']]) ? $pool_used[$c[3]['id']] : 0)); $l = $l === null ? $pl : min($l, $pl); }
			$out[$c[2]] = $l;
		}
		return $out;
	}

	/* ------------------------------------------------------------ shared pools (phase 2) */

	/** The row of a claim: [form_id, field_id, option_id] (a pool claim names its own row). */
	public static function row_of($fid, array $c) {
		if (isset($c['tf'], $c['to'])) return array(isset($c['fid']) ? (int) $c['fid'] : 0, (string) $c['tf'], (string) $c['to']);
		return array((int) $fid, (string) $c['f'], (string) $c['o']);
	}

	/** One key per counted row (form, field, choice), e.g. to compare the claims of an entry before and after an edit. */
	public static function row_key($fid, array $c) {
		return implode("\x00", self::row_of($fid, $c));
	}

	/** The pools: id => ['name' => text, 'cap' => places]. */
	public static function pools() {
		$p = function_exists('get_option') ? get_option(self::POOLS_OPTION, array()) : array();
		$out = array();
		foreach (is_array($p) ? $p : array() as $id => $v) {
			$id = Choices::sanitize_key('inv_pool', $id);
			if ($id === '' || !is_array($v)) continue;
			$out[$id] = array('name' => isset($v['name']) && is_scalar($v['name']) ? (string) $v['name'] : $id, 'cap' => isset($v['cap']) ? max(0, (int) $v['cap']) : 0);
		}
		return $out;
	}

	/** The pool a choice counts against: ['id', 'cap'] or null (no link, an unknown pool, no Pro plan, a field without capacities). */
	public static function pool_of($f, $opt) {
		if (!is_array($opt) || !isset($opt['inv_pool']) || !is_scalar($opt['inv_pool']) || (string) $opt['inv_pool'] === '') return null;
		if (!Choices::on($f, 'inv_on') || !Choices::plan_ok('inventory') || !Choices::plan_ok('pool')) return null;
		$all = self::pools();
		$id = Choices::sanitize_key('inv_pool', $opt['inv_pool']);
		return isset($all[$id]) ? array('id' => $id, 'cap' => $all[$id]['cap']) : null;
	}

	/** pool id => places taken. */
	public static function pool_used() {
		global $wpdb;
		if (!self::ready()) return array();
		$t = self::table();
		$out = array();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT option_id, used FROM `{$t}` WHERE form_id = 0 AND field_id = %s", self::POOL_FIELD), ARRAY_A) as $r) $out[(string) $r['option_id']] = (int) $r['used'];
		return $out;
	}

	/** Adds or changes a pool (a new one when $id is ''); returns its id, or '' when the name is empty. */
	public static function pool_save($id, $name, $cap) {
		$name = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags((string) $name)));
		if (function_exists('mb_substr')) $name = mb_substr($name, 0, 80, 'UTF-8');
		if ($name === '') return '';
		$all = self::pools();
		$id = Choices::sanitize_key('inv_pool', $id);
		if ($id === '' || !isset($all[$id])) { do { $id = 'p' . substr(md5(uniqid('', true) . wp_rand()), 0, 8); } while (isset($all[$id])); }
		$all[$id] = array('name' => $name, 'cap' => max(0, min(1000000, (int) $cap)));
		update_option(self::POOLS_OPTION, $all, false);
		return $id;
	}

	/** Deletes a pool and its count; the choices linked to it stop counting against it. */
	public static function pool_delete($id) {
		global $wpdb;
		$all = self::pools();
		$id = Choices::sanitize_key('inv_pool', $id);
		if ($id === '' || !isset($all[$id])) return false;
		unset($all[$id]);
		update_option(self::POOLS_OPTION, $all, false);
		if (self::ready()) $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE form_id = 0 AND field_id = %s AND option_id = %s', self::table(), self::POOL_FIELD, $id));
		return true;
	}

	/* ------------------------------------------------------------ payments */

	public static function hold_save($msg_id, $fid, array $claims) {
		if ((int) $msg_id <= 0 || !$claims || !function_exists('update_option')) return;
		update_option(self::HOLD_OPTION . (int) $msg_id, array('f' => (int) $fid, 'c' => array_values($claims), 'r' => 0), false);
	}

	public static function hold_get($msg_id) {
		$h = function_exists('get_option') ? get_option(self::HOLD_OPTION . (int) $msg_id, null) : null;
		return is_array($h) && isset($h['c']) && is_array($h['c']) ? $h : null;
	}

	public static function hold_delete($msg_id) {
		if (function_exists('delete_option')) delete_option(self::HOLD_OPTION . (int) $msg_id);
	}

	/** efb_payment_status_changed: the places go back on failure and are taken again on a late payment. */
	public static function on_payment_status($p, $from = '', $to = '', $source = '') {
		if (!is_array($p) || empty($p['msg_id'])) return;
		$msg = (int) $p['msg_id'];
		$h = self::hold_get($msg);
		if (!$h) return;
		if (in_array($to, array('failed', 'canceled', 'expired'), true)) {
			if (class_exists('\\Emsfb\\Form_Gate') && Form_Gate::live_attempts($msg, isset($p['id']) ? (int) $p['id'] : 0) > 0) return;
			if (empty($h['r'])) {
				self::release($h['f'], $h['c']);
				$h['r'] = 1;
				update_option(self::HOLD_OPTION . $msg, $h, false);
			}
			return;
		}
		if (in_array($to, array('paid', 'authorized'), true)) {
			if (!empty($h['r'])) {
				// The money was taken: the places are counted again, even over the capacity.
				self::force($h['f'], $h['c']);
				if (function_exists('error_log')) {
					foreach ($h['c'] as $c) {
						$l = self::left($h['f'], class_exists('\\Emsfb\\Payments\\Service') ? (array) Payments\Service::form_rows($h['f']) : array());
						if (isset($l[$c['o']]) && $l[$c['o']] <= 0) error_log('[EFB stock] entry ' . $msg . ': a choice given back after a failed payment was paid later; it may now be over its capacity.');
					}
				}
				$h['r'] = 0;
			}
			// Paid: the entry keeps its places (a later delete reads them from its rows).
			if ($to === 'paid') self::hold_delete($msg);
			else update_option(self::HOLD_OPTION . $msg, $h, false);
		}
	}

	/** efb_payment_retry_gate: "Try again" takes the places back, or is refused when a choice is full now. */
	public static function retry_gate($r, $prev) {
		if ($r !== null || !is_array($prev) || empty($prev['msg_id'])) return $r;
		$msg = (int) $prev['msg_id'];
		$h = self::hold_get($msg);
		if (!$h || empty($h['r'])) return $r;
		$res = self::reserve($h['f'], $h['c']);
		if (!$res['ok']) {
			$label = isset($res['claim']['label']) ? (string) $res['claim']['label'] : '';
			$m = !empty($res['error']) ? Choices::t('bkFlM_') : str_replace('%s', '<b><bdi>' . (function_exists('esc_html') ? esc_html($label) : $label) . '</bdi></b>', Choices::t('bkFlM_'));
			return array('code' => !empty($res['error']) ? Choices::CODES['stock'] : Choices::CODES['full'], 'm' => $m);
		}
		$h['r'] = 0;
		update_option(self::HOLD_OPTION . $msg, $h, false);
		return $r;
	}

	/* ------------------------------------------------------------ entries and forms */

	/**
	 * efb_message_deleted (every delete path of F13, one entry at a time): the places of a deleted entry
	 * go back when its field says so (inv_release = "1"). A payment whose places were already given back
	 * gives nothing twice. Review 2: the pool places are the ones the ledger says the entry took (S18), and
	 * they go back even when the whole form was deleted first (S17; the ledger keeps the field's inv_release).
	 */
	public static function on_message_deleted($msg_id, $form_id, $track = '', $rows = array()) {
		$h = self::hold_get($msg_id);
		self::hold_delete($msg_id);
		$took = self::ledger_take((int) $msg_id);
		if ($h && !empty($h['r'])) return;
		$form = class_exists('\\Emsfb\\Payments\\Service') ? Payments\Service::form_rows((int) $form_id) : null;
		$fields = array();
		if (is_array($form)) foreach ($form as $i => $f) if ($i > 0 && is_array($f) && isset($f['id_'])) $fields[(string) $f['id_']] = $f;
		// QA r9 A2: an answer held as spam took no place of its choices, and one "Not spam" found full holds none either
		// (Spam::placeless(), read before the delete removed its history): nothing goes back for it.
		$none = class_exists('\\Emsfb\\Spam') && (!empty(Spam::$placeless[(int) $msg_id]) || Spam::placeless(array((int) $msg_id)));
		if (class_exists('\\Emsfb\\Spam')) unset(Spam::$placeless[(int) $msg_id]);
		$own = array();
		if ($none) $own = array();
		elseif ($h) $own = self::own_claims($h['c']);
		elseif (is_array($form) && is_array($rows)) $own = self::own_claims(self::claims($form, $rows));
		$pool = $took !== null ? $took : ($h ? self::pool_claims($h['c']) : array());
		$give = array();
		foreach ($own as $c) if (isset($fields[$c['f']]) && Choices::on($fields[$c['f']], 'inv_release')) $give[] = $c;
		foreach ($pool as $c) {
			$rel = isset($fields[$c['f']]) ? Choices::on($fields[$c['f']], 'inv_release') : !empty($c['rel']);
			if ($rel) $give[] = $c;
		}
		if ($give) self::release((int) $form_id, $give);
	}

	/** The claims on a choice's own row (not a pool). */
	public static function own_claims(array $claims) {
		return array_values(array_filter($claims, function ($c) { return is_array($c) && !isset($c['tf']); }));
	}

	/** The claims on a shared pool. */
	public static function pool_claims(array $claims) {
		return array_values(array_filter($claims, function ($c) { return is_array($c) && isset($c['tf'], $c['to']) && $c['tf'] === self::POOL_FIELD; }));
	}

	/* ------------------------------------------------------------ pool ledger (review 2, S17 / S18) */

	public static function ledger_ddl($prefix, $collate = '') {
		return "CREATE TABLE {$prefix}" . self::LEDGER . " (\n\tid bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n\tmsg_id bigint(20) unsigned NOT NULL,\n\tpool varchar(40) NOT NULL,\n\tfield_id varchar(40) NOT NULL,\n\toption_id varchar(40) NOT NULL,\n\trel tinyint(1) NOT NULL DEFAULT 0,\n\tPRIMARY KEY  (id),\n\tKEY msg_id (msg_id)\n) {$collate};";
	}

	private static $ledger_ok = null;

	/** The ledger table, created the first time an entry takes a pool place (no database version step). */
	public static function ledger_ready($create = false) {
		global $wpdb;
		if (self::$ledger_ok === true || (self::$ledger_ok === false && !$create)) return self::$ledger_ok;
		if (!is_object($wpdb)) return false;
		$t = $wpdb->prefix . self::LEDGER;
		$ok = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t;
		if (!$ok && $create && class_exists('\\Emsfb\\Install')) $ok = (bool) Install::addon_table(self::ledger_ddl($wpdb->prefix, method_exists($wpdb, 'get_charset_collate') ? $wpdb->get_charset_collate() : ''));
		return self::$ledger_ok = (bool) $ok;
	}

	public static function reset_ledger_ready() {
		self::$ledger_ok = null;
	}

	/**
	 * After the entry is stored (or an edit took a new pool place): one row per pool place it took, with the field's
	 * inv_release at that time ($form_rows: the stored form; a missing field counts as "give back").
	 */
	public static function ledger_add($msg_id, array $claims, $form_rows = null) {
		global $wpdb;
		$pool = self::pool_claims($claims);
		if ((int) $msg_id <= 0 || !$pool || !self::ledger_ready(true)) return 0;
		$fields = array();
		if (is_array($form_rows)) foreach ($form_rows as $i => $f) if ($i > 0 && is_array($f) && isset($f['id_'])) $fields[(string) $f['id_']] = $f;
		$n = 0;
		foreach ($pool as $c) {
			$rel = isset($fields[(string) $c['f']]) ? (Choices::on($fields[(string) $c['f']], 'inv_release') ? 1 : 0) : 1;
			$n += (int) $wpdb->insert($wpdb->prefix . self::LEDGER, array('msg_id' => (int) $msg_id, 'pool' => substr((string) $c['to'], 0, 40), 'field_id' => substr((string) $c['f'], 0, 40), 'option_id' => substr((string) $c['o'], 0, 40), 'rel' => $rel), array('%d', '%s', '%s', '%s', '%d'));
		}
		return $n;
	}

	/** The pool places an entry took, as claims (with rel), or null when the ledger has nothing for it. */
	public static function ledger_of($msg_id) {
		global $wpdb;
		if ((int) $msg_id <= 0 || !self::ledger_ready()) return null;
		$rows = (array) $wpdb->get_results($wpdb->prepare('SELECT id, pool, field_id, option_id, rel FROM %i WHERE msg_id = %d ORDER BY id', $wpdb->prefix . self::LEDGER, (int) $msg_id), ARRAY_A);
		if (!$rows) return null;
		$out = array();
		foreach ($rows as $r) $out[] = array('f' => (string) $r['field_id'], 'o' => (string) $r['option_id'], 'cap' => 0, 'seed' => 0, 'label' => '', 'fid' => 0, 'tf' => self::POOL_FIELD, 'to' => (string) $r['pool'], 'rel' => (int) $r['rel'], 'lid' => (int) $r['id']);
		return $out;
	}

	/** ledger_of() and the rows removed (a delete), or null. */
	public static function ledger_take($msg_id) {
		global $wpdb;
		$took = self::ledger_of($msg_id);
		if ($took !== null) $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE msg_id = %d', $wpdb->prefix . self::LEDGER, (int) $msg_id));
		return $took;
	}

	/**
	 * An edit: of the pool claims an edit would give back ($give, worked out from today's links), only those the entry
	 * took (one ledger row each) stay; their rows are removed. The other claims of $give are returned as they are.
	 */
	public static function ledger_give($msg_id, array $give) {
		global $wpdb;
		$pool = self::pool_claims($give);
		if (!$pool) return $give;
		$took = self::ledger_of($msg_id);
		$out = self::own_claims($give);
		$drop = array();
		foreach ($pool as $c) {
			foreach ((array) $took as $k => $l) {
				if ($l['f'] === (string) $c['f'] && $l['o'] === (string) $c['o'] && $l['to'] === (string) $c['to']) { $out[] = $c; $drop[] = $l['lid']; unset($took[$k]); break; }
			}
		}
		foreach ($drop as $id) $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id = %d', $wpdb->prefix . self::LEDGER, (int) $id));
		return $out;
	}

	public static function forget_form($fid) {
		global $wpdb;
		$fid = (int) $fid;
		if ($fid <= 0 || !self::ready()) return 0;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		return (int) $wpdb->query($wpdb->prepare("DELETE FROM `{$t}` WHERE form_id = %d", $fid));
	}

	/**
	 * DB 1.9 migration: the counts older booking forms kept in their JSON (registered_count) become rows of
	 * the table (INSERT IGNORE: a second run, or a count the first submit already moved, changes nothing).
	 * Returns the number of rows written.
	 */
	public static function migrate_booking_counts() {
		global $wpdb;
		if (!self::ready()) return 0;
		$forms = $wpdb->prefix . 'emsfb_form';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$list = (array) $wpdb->get_results("SELECT form_id, form_structer FROM `{$forms}` WHERE form_structer LIKE '%registered_count%'", ARRAY_A);
		$t = self::table();
		$n = 0;
		foreach ($list as $row) {
			$rows = function_exists('emsfb_json_decode_efb') ? \emsfb_json_decode_efb(function_exists('emsfb_json_normalize_efb') ? \emsfb_json_normalize_efb($row['form_structer']) : $row['form_structer'], true) : json_decode(str_replace('\\"', '"', (string) $row['form_structer']), true);
			if (!is_array($rows)) continue;
			$rows = self::mark_rows($rows);
			$fields = array();
			foreach ($rows as $i => $r) if ($i > 0 && is_array($r) && isset($r['id_']) && ($r['type'] ?? '') !== 'option') $fields[(string) $r['id_']] = $r;
			foreach ($rows as $i => $r) {
				if ($i < 1 || !is_array($r) || ($r['type'] ?? '') !== 'option' || !isset($r['parent'], $fields[(string) $r['parent']])) continue;
				if (!isset($fields[(string) $r['parent']]['inv_mode']) || self::seed($r) <= 0) continue;
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
				$n += (int) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO `{$t}` (form_id, field_id, option_id, used, updated) VALUES (%d, %s, %s, %d, %s)", (int) $row['form_id'], (string) $r['parent'], (string) $r['id_'], self::seed($r), self::now_sql()));
			}
		}
		return $n;
	}
}
