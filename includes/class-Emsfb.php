<?php

if (!defined('ABSPATH')) {
    die("Direct access of plugin files is not allowed.");
}
// Loaded through the missing-file guard as well (see includes()), so an
// incomplete package leaves the plugin inert instead of fataling every request.
if (is_readable(__DIR__ . '/json-efb.php')) {
    require_once __DIR__ . '/json-efb.php';
}

class Emsfb {
    public $plugin_path = "";

    public $plugin_url = "";

    private $missing_core_files = [];

    private $core_files_ok = true;

    /** COMP-01 (owner decision 7): the oldest WordPress this release runs on, the "Requires at least" header. */
    const MIN_WP_VERSION_EFB = '6.3';

    /**
     * LOAD-01: what the plugin and its add-ons read on every request (admin_: every screen of wp-admin) and is not autoloaded
     * or was never saved: options and transients, all in one query (boot_options_efb()) instead of one each.
     */
    const BOOT_EFB = array(
        'o' => array('emsfb_weekly_email_report_enabled', 'emsfb_email_stats_enabled', 'emsfb_secrets_plaintext', 'emsfb_secrets_unreadable',
            'emsfb_human_shield_db_version', 'emsfb_version', 'emsfb_email_monitor_last_update_version',
            'emsfb_email_monitor_activation_marker', 'emsfb_pro', 'emsfb_addon_recovery_cron_cleanup', 'WPLANG', 'can_compress_scripts'),
        't' => array('emsfb_settings_transient', 'emsfb_tables_ok', 'efb_secrets_cp_scan', 'emsfb_human_shield_cleanup_lock', 'emsfb_ir_cdn_status'),
        'admin_o' => array('emsfb_sending_default_431', 'emsfb_human_shield_cap_added', 'emsfb_cache_scan_v2',
            'emsfb_split_scan', 'emsfb_install_date', 'emsfb_password_scrub', 'emsfb_request_health_v1', 'emsfb_email_monitor_last_status',
            'emsfb_cpv_alert_recaptcha_v2', 'emsfb_cpv_alert_recaptcha_v2i', 'emsfb_cpv_alert_recaptcha_v3'),
        'admin_t' => array('emsfb_lc_ok'),
    );

    public static function boot_options_efb(): void {
        $admin = is_admin();
        $names = $admin ? array_merge(self::BOOT_EFB['o'], self::BOOT_EFB['admin_o']) : self::BOOT_EFB['o'];
        $f = __DIR__ . '/class-Emsfb-addon-catalog.php';
        if (is_readable($f)) require_once $f;
        // The CAPTCHA add-ons' own options; an id is the first word of the add-on's folder.
        if (class_exists('\Emsfb\Addon_Catalog')) foreach (\Emsfb\Addon_Catalog::ADDONS as $e) {
            if ($e['contract'] !== 'captcha_provider') continue;
            $id = strtok($e['dir'], '-');
            $names[] = 'emsfb_cpv_' . $id;
            if ($admin) $names[] = 'emsfb_cpv_alert_' . $id;
        }
        if (!wp_using_ext_object_cache()) { // else a transient is not in the options table
            $t = $admin ? array_merge(self::BOOT_EFB['t'], self::BOOT_EFB['admin_t']) : self::BOOT_EFB['t'];
            foreach ($t as $n) array_push($names, '_transient_' . $n, '_transient_timeout_' . $n);
            if ($admin && !is_multisite()) array_push($names, '_site_transient_emsfb_language_packs_watched', '_site_transient_timeout_emsfb_language_packs_watched');
        }
        self::prime_options_efb($names);
    }

    /**
     * Loads options in one query (wp_prime_option_caches(), WordPress 6.4; the same by hand before), the absent ones
     * remembered as absent. What is autoloaded or in an object cache already is not asked for again.
     */
    public static function prime_options_efb(array $names): void {
        if (function_exists('wp_prime_option_caches')) { wp_prime_option_caches($names); return; }
        global $wpdb;
        $all = wp_load_alloptions();
        $not = wp_cache_get('notoptions', 'options');
        $not = is_array($not) ? $not : array();
        $names = array_values(array_filter($names, static function ($n) use ($all, $not) { return !isset($all[$n]) && !isset($not[$n]) && false === wp_cache_get($n, 'options'); }));
        if (!$names) return;
        $rows = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (" . implode(',', array_fill(0, count($names), '%s')) . ')', $names)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built for each name
        if (!is_array($rows) || $wpdb->last_error !== '') return; // nothing is noted as absent when the table could not be read
        $found = array();
        foreach ($rows as $r) { $found[$r->option_name] = true; wp_cache_add($r->option_name, $r->option_value, 'options'); }
        foreach ($names as $n) if (!isset($found[$n])) $not[$n] = true;
        wp_cache_set('notoptions', $not, 'options');
    }

    public function __construct() {
        $this->plugin_path = EMSFB_PLUGIN_DIRECTORY;
        $this->plugin_url  = EMSFB_PLUGIN_URL;

        if (!self::wp_version_supported_efb()) {
            // COMP-01: an update copied onto an older WordPress: load nothing, say why (the data stays).
            add_action('admin_notices', [$this, 'wp_version_notice_efb']);
            add_action('network_admin_notices', [$this, 'wp_version_notice_efb']);
            // QA4-006: visitors see nothing where a form was (never the raw shortcode), and the plugin's screens say
            // why they are closed instead of WordPress' "not allowed".
            add_action('init', [$this, 'paused_placeholders_efb']);
            add_action('admin_menu', [$this, 'paused_menu_efb']);
            return;
        }

        $this->includes();
        if (!$this->core_files_ok) {
            // Incomplete installation (e.g. a plugin update that did not copy
            // every file): stay inert instead of fataling the whole site. The
            // admin notice added by require_plugin_file_efb() asks for a reinstall.
            return;
        }
        $this->init_hooks();
        if(is_admin()==false){ $this->webhooks();
        }else{
            $this->init_elementor_compatibility();
        }

    }

    /**
     * Upgrade audit U7: the Persian and Arabic date picker add-ons each print their own copy of jQuery (1.10.1, 3.4.1),
     * which replaces the page's jQuery; with both on one page the second copy drops the first picker ("persianDatepicker
     * is not a function") and every other script loses WordPress's jQuery. Those copies are not printed: both pickers
     * attach to WordPress's jQuery (their scripts already depend on it). Works with the add-ons already installed.
     */
    public static function datepicker_jquery_tag_efb($tag, $handle) {
        return ($handle === 'persiandatapicker-jq-efb' || $handle === 'hijri-query3-4-1-jq-efb') ? '' : $tag;
    }

    /** Whether this WordPress (or $version) is at least MIN_WP_VERSION_EFB. */
    public static function wp_version_supported_efb($version = null): bool {
        if ($version === null) {
            $version = isset($GLOBALS['wp_version']) ? (string) $GLOBALS['wp_version'] : '';
        }
        // No version at all (a stripped bootstrap): do not stop the plugin on a guess.
        return $version === '' || version_compare($version, self::MIN_WP_VERSION_EFB, '>=');
    }

    /** QA4-006: the plugin's shortcodes (forms, the confirmation-code finder, the page builders' own). */
    const PAUSED_SHORTCODES_EFB = ['EMS_Form_Builder', 'ems_form_builder', 'Easy_Form_Builder_confirmation_code_finder', 'efb_wpbakery_form', 'efb_vc_form'];

    /** QA4-006: the plugin's admin screens besides the Panel (core's and the add-ons'), bookmarked by their owners. */
    const PAUSED_SCREENS_EFB = ['Emsfb_create', 'Emsfb_addon', 'Emsfb_payments', 'Emsfb_human_shield_efb', 'Emsfb_telegram_efb', 'Emsfb_googlesheet_efb', 'Emsfb_googlesheet_logs_efb', 'Emsfb_autofill_efb', 'Emsfb_autofill_api_efb', 'Emsfb_sms_efb', 'Emsfb_stripe_payment', 'Emsfb_paypal_payment'];

    /** QA4-006 (paused): every shortcode and the block render nothing, so a page never shows [EMS_Form_Builder id=1]. */
    public function paused_placeholders_efb(): void {
        foreach (self::PAUSED_SHORTCODES_EFB as $tag) {
            add_shortcode($tag, '__return_empty_string');
        }
        if (function_exists('register_block_type') && (!class_exists('WP_Block_Type_Registry') || !\WP_Block_Type_Registry::get_instance()->is_registered('easy-form-builder/form'))) {
            register_block_type('easy-form-builder/form', ['render_callback' => '__return_empty_string']);
        }
    }

    /** QA4-006 (paused): the plugin's menu and screens stay, and each says why it is closed. */
    public function paused_menu_efb(): void {
        $name = esc_html__('Easy Form Builder', 'easy-form-builder');
        // The plugin's capability, or manage_options for an administrator whose role never got it (activated by WP-CLI).
        $cap = current_user_can('Emsfb') ? 'Emsfb' : 'manage_options';
        add_menu_page($name, $name, $cap, 'Emsfb', [$this, 'paused_screen_efb'], EMSFB_PLUGIN_URL . 'includes/admin/assets/image/logo-gray.png');
        foreach (self::PAUSED_SCREENS_EFB as $slug) {
            add_submenu_page('', $name, $name, $cap, $slug, [$this, 'paused_screen_efb']);
        }
    }

    /** QA4-006 (paused): the body of every screen of the plugin: the pause message, to anyone who may open the screen. */
    public function paused_screen_efb(): void {
        echo '<div class="wrap efb-paused"><h1>' . esc_html__('Easy Form Builder', 'easy-form-builder') . '</h1>';
        $this->wp_version_message_efb();
        echo '</div>';
    }

    /** COMP-01: the notice of a WordPress older than MIN_WP_VERSION_EFB (the plugin stays inert). */
    public function wp_version_notice_efb(): void {
        if (!current_user_can('activate_plugins') && !current_user_can('update_core')) {
            return;
        }
        // QA4-006: the plugin's own screens show the message as their body (paused_screen_efb()), not twice.
        if (isset($GLOBALS['plugin_page']) && is_string($GLOBALS['plugin_page']) && ($GLOBALS['plugin_page'] === 'Emsfb' || in_array($GLOBALS['plugin_page'], self::PAUSED_SCREENS_EFB, true))) {
            return;
        }
        $this->wp_version_message_efb();
    }

    /** COMP-01: the pause message (an error notice) itself. */
    private function wp_version_message_efb(): void {
        $running = isset($GLOBALS['wp_version']) ? (string) $GLOBALS['wp_version'] : '';
        // dir="auto": a sentence not translated yet reads left to right on a right-to-left screen, a translation follows its script.
        echo '<div class="notice notice-error efb-notice" role="alert"><p dir="auto"><strong>'
            . esc_html__('Easy Form Builder is paused', 'easy-form-builder') . '</strong></p><p dir="auto">'
            . sprintf(
                /* translators: %1$s: the WordPress version the plugin needs (6.3), %2$s: the version this site runs (6.2.6). */
                esc_html__('This version of Easy Form Builder needs WordPress %1$s or later. This site runs WordPress %2$s, so your forms are not shown and the plugin\'s screens are closed until WordPress is updated. Your forms, entries and settings are kept.', 'easy-form-builder'),
                '<bdi dir="ltr">' . esc_html(self::MIN_WP_VERSION_EFB) . '</bdi>',
                '<bdi dir="ltr">' . esc_html($running) . '</bdi>'
            )
            . '</p>';
        if (current_user_can('update_core')) {
            echo '<p><a class="button button-primary" href="' . esc_url(network_admin_url('update-core.php')) . '">'
                . esc_html__('Update WordPress', 'easy-form-builder') . '</a></p>';
        }
        echo '</div>';
    }

    private function init_hooks(): void {
        register_activation_hook(
            EMSFB_PLUGIN_FILE,
            ['\Emsfb\Install', 'install']
        );

        register_deactivation_hook(
            EMSFB_PLUGIN_FILE,
            [$this, 'plugin_deactivation_cleanup_efb']
        );

        add_filter('script_loader_tag', [__CLASS__, 'datepicker_jquery_tag_efb'], 10, 2);
        add_action('activated_plugin', [$this, 'handle_new_plugin_activation_efb'], 10, 2);
        add_action('deactivated_plugin', [$this, 'handle_plugin_deactivation_efb'], 10, 1);
        /* deactivate_plugins() fires deactivated_plugin inside its loop and only
         * saves the shortened active_plugins list afterwards, so the rebuild
         * above still saw the plugin as active and the cache warning kept
         * naming a plugin that was off. Rebuild once the list is saved. */
        add_action('update_option_active_plugins', [$this, 'refresh_plugin_lists_efb'], 10, 0);
        add_action('update_site_option_active_sitewide_plugins', [$this, 'refresh_plugin_lists_efb'], 10, 0);

        add_action('emsfb_update_cache_plugins_list', [$this, 'update_cache_plugins_list']);
        add_action('emsfb_update_security_plugins_list', [$this, 'update_security_plugins_list']);

        add_filter('emsfb_get_server_host', [$this, 'get_cached_server_host_efb']);

        add_action('emsfb_file_access_check_after_activation', 'emsfb_check_file_access_efb');

        add_action('upgrader_process_complete', [$this, 'plugin_update_completed_efb'], 10, 2);

        // Register recovery before admin-ajax dispatch. efbFunction instances
        // are lazy, so registering this there can leave the Recover button with
        // WordPress's opaque "0" response on a fresh AJAX request.
        add_action('wp_ajax_emsfb_recover_addons', [$this, 'ajax_recover_addons_efb']);
        // QA r13 A1: "Continue without them for now" on the "Finish updating" screen.
        add_action('wp_ajax_emsfb_skip_addon_recovery', [$this, 'ajax_skip_addon_recovery_efb']);

        add_action('plugins_loaded', [$this, 'check_version_and_upgrade_efb']);
        add_action('plugins_loaded', [$this, 'maybe_upgrade_schema_efb'], 11);

        // Accounts from an EFB register form sign in only after the e-mail link.
        add_filter('wp_authenticate_user', [$this, 'block_unverified_login_efb'], 10, 2);

        // Must sit after rest_cookie_check_errors (priority 100) so it can see,
        // and selectively undo, the 403 that core raises for a stale nonce.
        add_filter('rest_authentication_errors', [$this, 'allow_anonymous_stale_nonce_efb'], 101);

        add_action('emsfb_daily_maintenance', [$this, 'run_daily_maintenance_efb']);
        add_action('emsfb_revalidate_license', [$this, 'run_license_revalidation_efb']);
        add_action('emsfb_refresh_ir_cdn_status', [$this, 'refresh_ir_cdn_status_efb']);
        // Bound here, not in efbFunction's constructor: efbFunction is created
        // lazily, and a wp-cron.php request never touches the admin or form code
        // that would create it. The listener has to exist before the event fires.
        add_action('emsfb_addon_recovery_event', [$this, 'run_addon_recovery_efb'], 10, 1);
        add_action('init', [$this, 'schedule_background_jobs_efb']);
        // A new site or profile language can need an add-on language file that was
        // pruned when the add-on was installed. Flag it; the next Add-ons, Create or
        // Panel screen downloads the add-on again.
        add_action('add_option_WPLANG', [$this, 'addon_site_locale_changed_efb'], 10, 0);
        add_action('update_option_WPLANG', [$this, 'addon_site_locale_changed_efb'], 10, 0);
        add_action('added_user_meta', [$this, 'addon_user_locale_changed_efb'], 10, 4);
        add_action('updated_user_meta', [$this, 'addon_user_locale_changed_efb'], 10, 4);
    }

    /**
     * add_option_WPLANG / update_option_WPLANG: queue add-on translations for the new site language.
     *
     * @return void
     */
    public function addon_site_locale_changed_efb() {
        $this->flag_addon_locale_efb((string) get_option('WPLANG', ''));
    }

    /**
     * added_user_meta / updated_user_meta: queue add-on translations for a new profile language.
     *
     * @param int    $meta_id    Meta row id.
     * @param int    $object_id  User id.
     * @param string $meta_key   Meta key.
     * @param mixed  $meta_value Meta value.
     * @return void
     */
    public function addon_user_locale_changed_efb($meta_id, $object_id, $meta_key, $meta_value) {
        if ('locale' !== $meta_key || !is_string($meta_value)) {
            return;
        }
        $this->flag_addon_locale_efb($meta_value);
    }

    /**
     * Load functions.php and hand the locale to the shared flagger.
     *
     * @param string $locale WordPress locale; '' means English.
     * @return void
     */
    private function flag_addon_locale_efb($locale) {
        if ('' === $locale || 'en_US' === $locale) {
            return;
        }
        try {
            self::get_efbFunction();
            if (function_exists('emsfb_flag_addon_i18n_refetch_efb')) {
                emsfb_flag_addon_i18n_refetch_efb(null, $locale);
            }
        } catch (\Throwable $e) {
            // A language change must never fail because of add-on translations.
        }
    }

    /**
     * Apply schema migrations whenever the stored DB version is behind.
     *
     * Deliberately independent of the plugin-version upgrade path: the tables
     * spent several releases unable to receive any change at all (dbDelta was
     * handed "CREATE TABLE IF NOT EXISTS" and so never emitted an ALTER), so a
     * site can be on the current plugin version and still be missing indexes.
     * The guard is a single cached option read, cheap enough for every request.
     *
     * @return void
     */
    /**
     * An account created by an EFB register form waits for its e-mail link
     * (register_() gives it the subscriber role and clears the mark). Until
     * then it has no role, yet wp_signon() let it in. A role the owner sets by
     * hand also counts as approval. Accounts made before 4.3.1 carry no mark.
     *
     * @param \WP_User|\WP_Error $user
     * @return \WP_User|\WP_Error
     */
    public function block_unverified_login_efb($user, $password = '') {
        if (!($user instanceof \WP_User) || empty($user->ID)) {
            return $user;
        }
        if (get_user_meta($user->ID, 'efb_pending_verification', true) && empty($user->roles)) {
            // This filter runs before core checks the password: only someone who
            // knows it learns that the account exists and is waiting.
            if (!wp_check_password($password, $user->user_pass, $user->ID)) {
                return $user;
            }
            return new \WP_Error('efb_pending_verification', esc_html__('Please confirm your email address with the link we sent you before logging in.', 'easy-form-builder'));
        }
        return $user;
    }

    public function maybe_upgrade_schema_efb(): void {
        // SPLIT-G: a site whose tables were removed while the plugin stays active (Easy Form Builder Data Tools'
        // "Remove", a manual DROP) gets them back the WordPress way (dbDelta through Install::install()), once, instead
        // of a "table doesn't exist" error on every request. Checked at most every 12 hours (one SHOW TABLES).
        self::ensure_tables_efb();

        $stored = get_option('Emsfb_db_version', '0');

        if (version_compare((string) $stored, (string) EMSFB_DB_VERSION, '>=')) {
            return;
        }

        if (!class_exists('\Emsfb\Install') || !method_exists('\Emsfb\Install', 'upgrade_schema')) {
            return;
        }

        // An ALTER on a large emsfb_msg_ can take from seconds to minutes, and this
        // runs on plugins_loaded: without a lock, every request that arrives
        // meanwhile would start the same ALTER again. The steps are idempotent, so a
        // request that finds the lock simply leaves the work to the one holding it.
        if (get_transient('emsfb_schema_lock')) {
            return;
        }
        set_transient('emsfb_schema_lock', time(), 60);
        try {
            \Emsfb\Install::upgrade_schema();
        } finally {
            delete_transient('emsfb_schema_lock');
        }
    }

    /** SPLIT-G: re-create the core tables when they are missing (never on every request: a 12-hour transient). */
    public static function ensure_tables_efb(): void {
        if (get_transient('emsfb_tables_ok') || !class_exists('\Emsfb\Install') || !method_exists('\Emsfb\Install', 'install')) {
            return;
        }
        global $wpdb;
        if (!is_object($wpdb)) {
            return;
        }
        $suppress = $wpdb->suppress_errors(true);
        $missing = array();
        foreach (array('emsfb_form', 'emsfb_msg_', 'emsfb_rsp_', 'emsfb_stts_', 'emsfb_setting') as $t) {
            $name = $wpdb->prefix . $t;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)) !== $name) $missing[] = $t;
        }
        if ($missing && !get_transient('emsfb_schema_lock')) {
            set_transient('emsfb_schema_lock', time(), 60);
            try {
                \Emsfb\Install::install();
                // install() creates what is missing; the upgrade steps run again on the next check.
                delete_option('Emsfb_db_version');
            } catch (\Throwable $e) {
                // Leave it to the next check; never break the request.
            } finally {
                delete_transient('emsfb_schema_lock');
            }
        }
        // PERF-02 (B5 → B6): with the tables, the two facts every form view asked the database for: the statistics
        // table (Entries::bump()) and the form's status column (Form_Status::column_ready()).
        // LOAD-01: and the entries' status column (Entries::has_status_column()).
        $facts = 1;
        if (!$missing) {
            $stats = $wpdb->prefix . 'emsfb_stats_';
            $facts = array('stats' => $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $stats)) === $stats, 'form_status' => (bool) $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $wpdb->prefix . 'emsfb_form', 'status')),
                'entry_status' => (bool) $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $wpdb->prefix . 'emsfb_msg_', 'entry_status')));
        }
        $wpdb->suppress_errors($suppress);
        set_transient('emsfb_tables_ok', $facts, $missing ? 5 * MINUTE_IN_SECONDS : 12 * HOUR_IN_SECONDS);
    }

    /** An entry (or a form) could not be stored: true when its table was gone and is there again (the caller tries once more). */
    public static function entries_table_back_efb(string $table = 'emsfb_msg_'): bool {
        global $wpdb;
        $name = $wpdb->prefix . $table;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)) === $name) return false;
        delete_transient('emsfb_tables_ok');
        self::ensure_tables_efb();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)) === $name;
    }

    /**
     * Keep a page-cached form submittable for anonymous visitors.
     *
     * A caching plugin freezes wp_create_nonce('wp_rest') into the stored HTML.
     * Once that copy outlives the 12-24h nonce window, core's
     * rest_cookie_check_errors() rejects every submission with
     * rest_cookie_invalid_nonce - and it does so on rest_authentication_errors,
     * which runs before any permission_callback, so the plugin's own sid
     * fallback and its nonce/refresh endpoint never get a chance to recover.
     * Reloading does not help either: the same cached HTML replays the same
     * dead nonce, so the form stays broken until someone purges the cache.
     *
     * For a logged-OUT visitor that nonce is not a CSRF token in any meaningful
     * sense: wp_create_nonce() derives it from user id 0 and an empty session
     * token, so every anonymous visitor shares the same value and anyone can
     * mint one by loading a page. Core already treats a request with no nonce
     * at all as simply unauthenticated (rest-api.php:1147-1151). A stale nonce
     * from such a visitor carries exactly as much authority as no nonce, so we
     * put the request back on that same unauthenticated path instead of
     * failing it.
     *
     * A logged-in user is left untouched: there the nonce is bound to their
     * session and is the real CSRF defence, so the 403 must stand.
     *
     * @param WP_Error|null|true $result Current authentication result.
     * @return WP_Error|null|true
     */
    public function allow_anonymous_stale_nonce_efb($result) {
        if (!is_wp_error($result) || 'rest_cookie_invalid_nonce' !== $result->get_error_code()) {
            return $result;
        }

        // Never relax this for someone carrying a valid auth cookie.
        if (is_user_logged_in()) {
            return $result;
        }

        if (!$this->is_efb_public_rest_request_efb()) {
            return $result;
        }

        // Same handling core gives a request that sent no nonce at all.
        wp_set_current_user(0);

        return true;
    }

    /**
     * Whether the current REST request targets one of the plugin's own public
     * routes. Scoped deliberately: the nonce relaxation above must not change
     * behaviour for core or for any other plugin's endpoints.
     *
     * @return bool
     */
    private function is_efb_public_rest_request_efb(): bool {
        $candidates = [];

        // Plain permalinks: ?rest_route=/Emsfb/v1/...
        if (isset($_GET['rest_route'])) {
            $candidates[] = sanitize_text_field(wp_unslash($_GET['rest_route']));
        }

        // Pretty permalinks: /wp-json/Emsfb/v1/...
        if (isset($_SERVER['REQUEST_URI'])) {
            $candidates[] = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
        }

        foreach ($candidates as $route) {
            if ('' === $route) {
                continue;
            }
            foreach (['Emsfb/v1/', 'EmsfbShield/v1/'] as $namespace) {
                if (false !== strpos($route, $namespace)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Register the background jobs that must not run inside a page render.
     *
     * @return void
     */
    public function schedule_background_jobs_efb(): void {
        $events = [
            'emsfb_daily_maintenance'    => 'daily',
            'emsfb_revalidate_license'   => 'daily',
        ];

        // Only Persian sites read the Iran CDN verdict (emsfb.php). Any other
        // site has no reason to contact cdn.easyformbuilder.ir every hour, and
        // to a server monitor such a call looks like a plugin phoning home.
        if ('fa_IR' === get_locale()) {
            $events['emsfb_refresh_ir_cdn_status'] = 'hourly';
        } elseif (wp_next_scheduled('emsfb_refresh_ir_cdn_status')) {
            wp_clear_scheduled_hook('emsfb_refresh_ir_cdn_status');
        }

        foreach ($events as $hook => $recurrence) {
            if (!wp_next_scheduled($hook)) {
                wp_schedule_event(time() + 300, $recurrence, $hook);
            }
        }
    }

    /**
     * Prune the session table for every site, licensed or not.
     *
     * Previously this ran only from weekly_check_pro_efb(), so a free site
     * never pruned emsfb_stts_ at all: one row per form page view, forever,
     * against a table whose only index was the primary key.
     *
     * @return void
     */
    public function run_daily_maintenance_efb(): void {
        $fn = self::get_efbFunction();
        if ($fn && method_exists($fn, 'delete_old_rows_emsfb_stts_')) {
            $fn->delete_old_rows_emsfb_stts_();
        }
        // What the Persia Pay add-on keeps for a day (it starts with the time), also while the add-on is off.
        global $wpdb;
        foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %s LIMIT 200", 'emsfb\_ppay\_%', (string) (time() - DAY_IN_SECONDS))) as $n) delete_option($n);
    }

    /**
     * Re-validate the Pro licence away from the request path.
     *
     * @return void
     */
    public function run_license_revalidation_efb(): void {
        $fn = self::get_efbFunction();
        if ($fn && method_exists($fn, 'cron_check_pro_efb')) {
            $fn->cron_check_pro_efb();
        }
    }

    /**
     * Reinstall missing add-on files away from a visitor's page load.
     *
     * @param array $context Diagnostic context handed over by the scheduler.
     * @return void
     */
    public function run_addon_recovery_efb($context = []): void {
        $fn = self::get_efbFunction();
        if ($fn && method_exists($fn, 'run_addon_recovery_event_efb')) {
            $fn->run_addon_recovery_event_efb(is_array($context) ? $context : []);
        }
    }

    /**
     * Refresh the Iran CDN reachability flag on a schedule instead of inside a
     * visitor's page load. See the notes in emsfb.php.
     *
     * @return void
     */
    public function refresh_ir_cdn_status_efb(): void {
        if (!function_exists('emsfb_probe_ir_cdn_status_efb') || 'fa_IR' !== get_locale()) {
            return;
        }
        emsfb_probe_ir_cdn_status_efb();
    }

    public function includes(): void {
        // The JSON helpers are used by settings, forms, uploads and add-ons alike.
        $json_ok = function_exists('emsfb_json_decode_efb') || $this->require_plugin_file_efb('includes/json-efb.php');
        // SEC-05 (phase 2): the settings' secrets are encrypted at rest; first, so the option filters are in place.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-setting-secrets.php')) \Emsfb\Setting_Secrets::register();
        $runtime_ok = $this->require_plugin_file_efb('includes/class-Emsfb-form-runtime.php');
        if ($runtime_ok) {
            \Emsfb\Form_Runtime::register();
            add_action('emsfb_daily_maintenance', array('\Emsfb\Form_Runtime', 'cleanup'));
        }
        $health_ok = $this->require_plugin_file_efb('includes/class-Emsfb-request-health.php');
        if ($health_ok) {
            \Emsfb\Request_Health::register();
        }
        $cache_ok = $this->require_plugin_file_efb('includes/class-Emsfb-cache-compat.php');
        if ($cache_ok) \Emsfb\Cache_Compat::register();
        $core_ok = $this->require_plugin_file_efb('includes/class-Emsfb-install.php') && $json_ok && $runtime_ok && $health_ok && $cache_ok;
        $core_ok = $this->require_plugin_file_efb('includes/class-Emsfb-email-monitor.php') && $core_ok;
        // F21: the Pro renewal reminder (the licence server's expiry date, the notice, one e-mail). Optional: every
        // caller checks class_exists('\Emsfb\Renewal_Reminder').
        if ($this->require_plugin_file_efb('includes/class-Emsfb-renewal-reminder.php')) {
            \Emsfb\Renewal_Reminder::register();
        }
        if ($this->require_plugin_file_efb('includes/class-Emsfb-licence-check.php')) \Emsfb\Licence_Check::register();
        $core_ok = $this->require_plugin_file_efb('includes/class-Emsfb-addon-compatibility.php') && $core_ok;

        // No-ops when class-Emsfb-addon-compatibility.php loaded above; keeps
        // the helper functions callable when that file is missing on disk.
        $this->define_compatibility_fallbacks_efb();

        // Loaded after the compatibility helpers it uses, and before anything
        // can send mail, so the wp_mail hooks are in place for every request.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-email-trace.php')) {
            \Emsfb\Email_Trace::register();
        }

        // Shared upload policy (size, type, per-visitor quota, orphan sweeper).
        // Must load before the public and admin classes below, which call it
        // from their upload handlers, and it uses the compatibility helpers
        // required above for the finfo availability check.
        $core_ok = $this->require_plugin_file_efb('includes/class-Emsfb-upload-guard.php') && $core_ok;
        if (class_exists('\\Emsfb\\Upload_Guard')) {
            \Emsfb\Upload_Guard::register();
        }
        // F07: several files per field, the camera, resizing, where files are kept (uploads folder,
        // Media Library, private folder with signed links). Optional: callers check class_exists().
        if ($this->require_plugin_file_efb('includes/class-Emsfb-uploads.php')) {
            \Emsfb\Uploads::register();
        }

        // Privacy and retention (F13): IP storage mode, per-form privacy keys, retention.
        // Optional for the request to work (callers check class_exists), but loaded on
        // every request: the daily job and the WordPress privacy tools need it outside wp-admin.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-privacy.php')) {
            \Emsfb\Privacy::register();
        }
        // Which private proxy in front of the site writes the visitor's address itself (Privacy::client_ip()).
        if ($this->require_plugin_file_efb('includes/class-Emsfb-proxy-check.php')) {
            \Emsfb\Proxy_Check::register();
        }
        // SEC-04 follow-up: the one-time scrub of password answers stored before 4.4.0 (WP-Cron, in slices).
        if ($this->require_plugin_file_efb('includes/class-Emsfb-password-scrub.php')) {
            \Emsfb\Password_Scrub::register();
        }

        // F11: atomic counters (shared with F02), the visitor's address for limits, the form
        // gate (schedule, caps, per-person limits, roles), per-form CSS and saved / partial
        // answers. Optional: every caller checks class_exists().
        $f11_ok = $this->require_plugin_file_efb('includes/class-Emsfb-rate-limit.php')
            && $this->require_plugin_file_efb('includes/class-Emsfb-client-ip.php')
            && $this->require_plugin_file_efb('includes/class-Emsfb-form-css.php')
            && $this->require_plugin_file_efb('includes/class-Emsfb-form-gate.php');
        if ($f11_ok) {
            \Emsfb\Form_Gate::register();
            // Phase 2 / F22: the access_gate contract (P24: password, age, an add-on's list), the start, end and time screens.
            if ($this->require_plugin_file_efb('includes/class-Emsfb-form-access.php')) \Emsfb\Form_Access::register();
        }
        if ($this->require_plugin_file_efb('includes/class-Emsfb-drafts.php') && method_exists('\Emsfb\Drafts', 'register')) {
            \Emsfb\Drafts::register();
        }

        // Input masks and format validators (F01). Optional: every caller checks
        // class_exists('\Emsfb\Masks'), so a missing file only disables masks.
        $this->require_plugin_file_efb('includes/class-Emsfb-masks.php');

        // Field rules (F03): unique values, words and counter, safe patterns, e-mail domains,
        // read-only, password confirm and strength. Optional: callers check class_exists().
        if ($this->require_plugin_file_efb('includes/class-Emsfb-field-rules.php') && method_exists('\Emsfb\Field_Rules', 'register')) {
            \Emsfb\Field_Rules::register();
            if ($this->require_plugin_file_efb('includes/class-Emsfb-unique.php')) {
                \Emsfb\Unique_Values::register();
            }
        }

        // Auto-Populate: the server's own look-up answers for fields the visitor cannot change.
        $this->require_plugin_file_efb('includes/class-Emsfb-look-up.php');

        // F02: one-time codes for mobile numbers and e-mail addresses (engine, e-mail channel, the
        // sender interface the SMS add-on implements with its WP SMS bridge). Always registered like
        // Form_Runtime; the routes answer "unavailable" until a channel can deliver.
        if ($this->require_plugin_file_efb('includes/verification/interface-provider.php')
            && $this->require_plugin_file_efb('includes/class-Emsfb-verification.php')) {
            \Emsfb\Verification::register();
        }

        // F06: calendar engines and date rules of the advanced date field (advdate), plus the global
        // efb_calendar_* / efb_date_* functions of the contract. Optional: callers check class_exists().
        if ($this->require_plugin_file_efb('includes/class-Emsfb-calendar.php')) {
            $this->require_plugin_file_efb('includes/calendar-functions-efb.php');
            // F06-F: calendar/availability, calendar/convert, calendar/check, forms/{id}/schema and the registry entries.
            if ($this->require_plugin_file_efb('includes/class-Emsfb-calendar-rest.php')) {
                \Emsfb\Calendar_Rest::register();
            }
        }

        // SPLIT §4: the add-on catalogue (one table of every add-on), the contracts core keeps for the features that
        // left it, the keys of absent add-ons kept on save, and the glue (notices, upgrade scan, registry entries).
        if ($this->require_plugin_file_efb('includes/class-Emsfb-addon-catalog.php')) {
            \Emsfb\Addon_Catalog::register();
        }
        $this->require_plugin_file_efb('includes/addon-contracts-functions-efb.php');
        $this->require_plugin_file_efb('includes/class-Emsfb-addon-keys.php');
        if ($this->require_plugin_file_efb('includes/class-Emsfb-split.php') && method_exists('\Emsfb\Split', 'register')) {
            \Emsfb\Split::register();
        }

        // L10N-1: Settings › Localization stores only the changed phrases (the move of a whole saved object, on init).
        if ($this->require_plugin_file_efb('includes/class-Emsfb-l10n-overrides.php')) \Emsfb\L10n_Overrides::register();

        // F08: smart tags, hidden fields, answer piping and URL prefill (one resolver, server twin of
        // smart-tags-efb.js). Optional: every caller checks class_exists('\Emsfb\Smart_Tags').
        if ($this->require_plugin_file_efb('includes/class-Emsfb-smart-tags.php')) {
            \Emsfb\Smart_Tags::register();
        }

        // Stored forms nobody could send are put right while they are read. Optional: callers check class_exists().
        $this->require_plugin_file_efb('includes/class-Emsfb-form-heal.php');

        // F05: choice fields (bulk lists, stored values, Other, limits, dynamic choices, ranking) and the
        // atomic per-choice capacity (emsfb_stock_). Optional: every caller checks class_exists().
        if ($this->require_plugin_file_efb('includes/class-Emsfb-choices.php')
            && $this->require_plugin_file_efb('includes/class-Emsfb-stock.php')) {
            \Emsfb\Choices::register();
            \Emsfb\Stock::register();
        }

        // F04 numbers and calculations: the Numbers & Calculations add-on (AdnCLC, SPLIT §6), loaded by
        // Addon_Catalog::load() from vendor/calc/routes-efb.php. Every caller checks class_exists('\Emsfb\Calc').

        // F09: the repeater group (the model, the save rules, the rows of a submission, display).
        // Optional: every caller checks class_exists('\Emsfb\Repeater').
        if ($this->require_plugin_file_efb('includes/class-Emsfb-repeater.php') && method_exists('\Emsfb\Repeater', 'register')) {
            \Emsfb\Repeater::register();
        }

        // F10: layout and special fields (review page, sections, rich text, visibility by role, typed signature).
        // Optional: every caller checks class_exists('\Emsfb\Layout').
        if ($this->require_plugin_file_efb('includes/class-Emsfb-layout.php') && method_exists('\Emsfb\Layout', 'register')) {
            \Emsfb\Layout::register();
        }

        // F16: accessibility and inline validation (form keys, autocomplete, registry); P21 its page contract (EFBInline).
        if ($this->require_plugin_file_efb('includes/class-Emsfb-a11y.php') && method_exists('\Emsfb\A11y', 'register')) {
            \Emsfb\A11y::register();
            $this->require_plugin_file_efb('includes/inline-validation-functions-efb.php');
        }

        // F17: localized name and address (formats, parts, checks, display); P22 its display contract (efb_address_display()).
        if ($this->require_plugin_file_efb('includes/class-Emsfb-address-schemes.php') && method_exists('\Emsfb\Address_Schemes', 'register')) {
            \Emsfb\Address_Schemes::register();
            $this->require_plugin_file_efb('includes/name-address-functions-efb.php');
        }

        // F20-core: the customer portal contract (the owner index, sign-in codes without a form, the owner's reads and
        // writes). Inert without the EFB Customer Portal plugin (every plan): docs/portal/portal-core-contract.en.md.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-owner-index.php') && $this->require_plugin_file_efb('includes/class-Emsfb-portal-core.php')) {
            \Emsfb\Owner_Index::register();
            \Emsfb\Portal_Core::register();
            $this->require_plugin_file_efb('includes/portal-core-functions-efb.php');
        }

        // F14: entries management (list on the server, status, notes and history, edit, resend, export,
        // statistics). Loaded on every request: its cron jobs, the view / submit counts and the entries API
        // run outside wp-admin. Optional: every caller checks class_exists('\Emsfb\Entries').
        if ($this->require_plugin_file_efb('includes/admin/class-Emsfb-entries.php') && method_exists('\Emsfb\Entries', 'register')) {
            \Emsfb\Entries::register();
            $this->require_plugin_file_efb('includes/admin/entries-api-functions.php');
        }

        // F12: anti-spam of the core (honeypot, minimum time, JS token, CAPTCHA services, Akismet, disallowed
        // words; spam answers in F14's spam status) and the public CAPTCHA check outside a form (P20).
        // Optional: every caller checks class_exists('\Emsfb\Spam') / ('\Emsfb\Captcha').
        if ($this->require_plugin_file_efb('includes/class-Emsfb-captcha.php') && $this->require_plugin_file_efb('includes/class-Emsfb-spam.php') && method_exists('\Emsfb\Spam', 'register')) {
            \Emsfb\Spam::register();
            // F12b: the provider registry (Google in core; add-ons on efb_register_captcha_providers), its REST and AJAX.
            if (class_exists('\Emsfb\Captcha\Registry')) \Emsfb\Captcha\Registry::register_hooks();
            // F12b-L: each CAPTCHA add-on's own settings screen (admin.php?page=Emsfb_captcha&provider=<id>) and its save.
            if (is_admin() && class_exists('\Emsfb\Captcha\Registry') && $this->require_plugin_file_efb('includes/captcha/class-Emsfb-captcha-screen.php')) \Emsfb\Captcha\Screen::register();
            // F12b-L: the add-ons' settings move once from their emsfb_cpv_<id> options into the settings row.
            add_action('init', static function () {
                if ((int) get_option('emsfb_cpv_moved', 0) < 1 && class_exists('\Emsfb\Captcha\Admin')) \Emsfb\Captcha\Admin::migrate();
            }, 4);
            // F12b D2 / §5: "turn on spam protection" for a site updated from 4.3.1, forms whose CAPTCHA add-on is gone.
            if (is_admin() && $this->require_plugin_file_efb('includes/class-Emsfb-spam-notice.php')) \Emsfb\Spam_Notice::register();
            $this->require_plugin_file_efb('includes/captcha-functions-efb.php');
        }

        // QA r12 S4: a form notification (e-mail, webhook) that failed is retried from a queue: never lost, never twice.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-notify-queue.php') && method_exists('\Emsfb\Notify_Queue', 'register')) {
            \Emsfb\Notify_Queue::register();
        }

        // F15: builder productivity (builder preferences, the undo / shortcuts registry entries). Optional:
        // every caller checks class_exists('\Emsfb\Builder_Tools').
        if ($this->require_plugin_file_efb('includes/class-Emsfb-builder-tools.php') && method_exists('\Emsfb\Builder_Tools', 'register')) {
            \Emsfb\Builder_Tools::register();
        }
        // F15-D: the form package (a versioned PHP contract to export / validate / import one form; no screen in core:
        // the plugin Easy Form Builder Data Tools uses it). Optional: callers check efb_form_package_api().
        if ($this->require_plugin_file_efb('includes/class-Emsfb-form-package.php') && method_exists('\Emsfb\Form_Package', 'register')) {
            \Emsfb\Form_Package::register();
            $this->require_plugin_file_efb('includes/form-package-functions-efb.php');
            // AI-2 / AI-4: form.update of a saved form (patches + base_hash) and the draft status. Optional: callers check
            // efb_form_package_api()['version'] >= 1.2 (or capabilities.form_update / form_status).
            if ($this->require_plugin_file_efb('includes/class-Emsfb-form-update.php')) \Emsfb\Form_Update::register();
            if ($this->require_plugin_file_efb('includes/class-Emsfb-form-status.php')) \Emsfb\Form_Status::register();
        }
        // F15-C: form versions (kept on every save through efb_form_saved / efb_form_created). Optional.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-revisions.php') && method_exists('\Emsfb\Revisions', 'register')) {
            \Emsfb\Revisions::register();
        }

        // Builder API for integrations such as AutoPilot (docs/autopilot-integration.md).
        // Optional: callers check class_exists('\Emsfb\Builder_Api').
        $this->require_plugin_file_efb('includes/class-Emsfb-builder-api.php');
        // QA g3: published forms that use a feature the plan or an add-on no longer gives (admin notice, admin-only hint).
        if ($this->require_plugin_file_efb('includes/class-Emsfb-unavailable-features.php')) \Emsfb\Unavailable_Features::register();

        // Payment framework (PAY00): gateway base class, registry, tables, REST routes, the
        // payment field. Optional: callers check class_exists('\Emsfb\Payments\Registry').
        $this->require_plugin_file_efb('includes/payments/payments-efb.php');

        if (!$core_ok) {
            $this->core_files_ok = false;
            return;
        }

        // Loaded on every request, not only in wp-admin: the deactivation
        // survey is an admin screen, but the domain-ownership answer it relies
        // on has to be reachable from the public side of the site.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-deactivation-feedback.php')) {
            new \Emsfb\Deactivation_Feedback();
        }

        // The five-star invitation. Not fatal if it is missing: a site that
        // cannot show the review modal is still a working form builder, so it
        // is loaded on its own rather than counted into $core_ok.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-review-request.php')) {
            new \Emsfb\Review_Request();
        }

        // Translations for every locale the site uses except the four shipped with the
        // plugin (exact locales: fa_AF, ary, en_GB, de_AT... are downloaded):
        // WhiteStudio first, wordpress.org second. Not counted into $core_ok - a site
        // without language packs is still a working form builder.
        // See docs/language-packs/README.md.
        if ($this->require_plugin_file_efb('includes/class-Emsfb-language-packs.php')) {
            \Emsfb\Language_Packs::boot([
                'product'           => 'easy-form-builder',
                'text_domain'       => 'easy-form-builder',
                'wporg_slug'        => 'easy-form-builder',
                'version'           => EMSFB_PLUGIN_VERSION,
                'plugin_file'       => EMSFB_PLUGIN_FILE,
                'plugin_name'       => 'Easy Form Builder',
                'prefix'            => 'emsfb_language_packs',
                'servers'           => [defined('EMSFB_LANGUAGE_PACKS_SERVER_URL') ? EMSFB_LANGUAGE_PACKS_SERVER_URL : EMSFB_SERVER_URL],
                'bundled_locales'   => ['fa_IR', 'ar', 'en_US', 'de_DE'],
                'bundled_dir'       => EMSFB_PLUGIN_DIRECTORY . 'languages/',
                'guide_url'         => 'https://github.com/hassantafreshi/easy-form-builder/blob/HEAD/docs/language-packs/manual-install.md',
                'extra_locales'     => 'emsfb_get_active_locales_efb',
                'enabled'           => !(defined('EMSFB_DISABLE_LANGUAGE_PACKS') && EMSFB_DISABLE_LANGUAGE_PACKS),
                'debug'             => defined('EFB_DEBUG') && EFB_DEBUG,
                // Without WP-Cron the first visit installs a missing pack: Panel and Create
                // block and reload (like add-on recovery), other screens only show a notice.
                'blocking_screens'     => ['Emsfb', 'Emsfb_create'],
                'front_script_handles' => ['efb-main-js'],
            ]);
            // text_efb() caches the built phrase array per locale; a new pack must not be hidden by it.
            add_action('emsfb_language_packs_installed', static function () {
                update_option('emsfb_text_version', time());
            });
        }

        if (is_admin()) {
            $admin_ok = $this->require_plugin_file_efb('includes/admin/class-Emsfb-admin.php');
            $admin_ok = $this->require_plugin_file_efb('includes/admin/class-Emsfb-create.php') && $admin_ok;
            $admin_ok = $this->require_plugin_file_efb('includes/admin/class-Emsfb-addon.php') && $admin_ok;
            $admin_ok = $this->require_plugin_file_efb('includes/admin/class-Emsfb-dashboard-widget.php') && $admin_ok;
            if (!$admin_ok) {
                $this->core_files_ok = false;
                return;
            }
            new \Emsfb\Dashboard_Widget();

            // SPLIT §8: importing from Contact Form 7 (and other form plugins) and form export / import are the free plugin
            // Easy Form Builder Data Tools; core keeps the form package contract (Form_Package) and shows its card (Split).

            $ac = self::get_setting_Emsfb('decoded');

            // PAY-OUT step 4: the Stripe and PayPal add-ons load their own payments pages and own the emsfb_pay_ table
            // (legacy_gateway 2.1; their routes-efb.php, loaded below while they are on). Core never drops that table.

            $sms_exists = isset($ac->AdnSS) ? (int) $ac->AdnSS : 0;
            if ($sms_exists === 1 && emsfb_is_addon_compatible_efb( 'AdnSS' )) {
                $sms_file_path = EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/class-Emsfb-sms.php';
                if (file_exists($sms_file_path)) {
                    require_once $sms_file_path;
                }
            }
            $auto_fill_exists = isset($ac->AdnATF) ? (int) $ac->AdnATF : 0;

            if ($auto_fill_exists === 1 && emsfb_is_addon_compatible_efb( 'AdnATF' )) {
                $auto_fill_file_path = EMSFB_PLUGIN_DIRECTORY . '/vendor/autofill/class-Emsfb-autofill.php';
                if (file_exists($auto_fill_file_path)) {
                    require_once $auto_fill_file_path;
                }
            }
            $google_sheet_exists = isset($ac->AdnGoS) ? (int) $ac->AdnGoS : 0;
            if ($google_sheet_exists >= 1 && emsfb_is_addon_compatible_efb( 'AdnGoS' )) {
                $google_sheet_file_path = EMSFB_PLUGIN_DIRECTORY . '/vendor/googlesheet/class-Emsfb-googlesheet.php';
                if (file_exists($google_sheet_file_path)) {
                    require_once $google_sheet_file_path;
                    if (class_exists('\\Emsfb\\GoogleSheetAddon')) {
                        new \Emsfb\GoogleSheetAddon();
                    }
                }
            }
            $telegram_exists = isset($ac->AdnTLG) ? (int) $ac->AdnTLG : 0;
              if ($telegram_exists >= 1 && emsfb_is_addon_compatible_efb( 'AdnTLG' )) {
                  $telegram_file_path = EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/class-Emsfb-telegram.php';
                  if (file_exists($telegram_file_path)) {
                      require_once $telegram_file_path;
                      new \Emsfb\telegramlistefb();
                  }


                  $telegram_send_path = EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/telegram-new-efb.php';
                  if (file_exists($telegram_send_path)) {
                      require_once $telegram_send_path;
                  }
              }

		}

		$ac_routes = self::get_setting_Emsfb( 'decoded' );

        if (is_object($ac_routes)) {

            /*
             * The external Auto-Populate route is used by a visitor's form,
             * not by wp-admin.  Loading the API handler only from the admin
             * add-on bootstrap meant the browser could enqueue its public JS
             * successfully but POST to a route which had never been
             * registered (404).  The handler is deliberately loaded on the
             * public runtime as well; it registers only its REST route here.
             */
            $autofill_api_public = isset($ac_routes->AdnATF) ? (int) $ac_routes->AdnATF : 0;
            if ($autofill_api_public >= 1 && emsfb_is_addon_compatible_efb('AdnATF')) {
                $autofill_api_handler = EMSFB_PLUGIN_DIRECTORY . '/vendor/autofill/class-Emsfb-autofill-api.php';
                if (file_exists($autofill_api_handler)) {
                    require_once $autofill_api_handler;
                }
            }

            $telegram_public = isset($ac_routes->AdnTLG) ? (int) $ac_routes->AdnTLG : 0;
            if ($telegram_public >= 1 && emsfb_is_addon_compatible_efb( 'AdnTLG' )) {

                $telegram_send_path_public = EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/telegram-new-efb.php';
                if (file_exists($telegram_send_path_public)) {
                    require_once $telegram_send_path_public;
                }
            }

            $sms_public = isset($ac_routes->AdnSS) ? (int) $ac_routes->AdnSS : 0;
            if ($sms_public === 1 && emsfb_is_addon_compatible_efb( 'AdnSS' )) {
                $sms_file_path = EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/class-Emsfb-sms.php';
                if (file_exists($sms_file_path)) {
                    require_once $sms_file_path;
                }
            }

            $google_sheet_public = isset($ac_routes->AdnGoS) ? (int) $ac_routes->AdnGoS : 0;
            if ($google_sheet_public >= 1 && emsfb_is_addon_compatible_efb( 'AdnGoS' )) {
                $google_sheet_file_path_public = EMSFB_PLUGIN_DIRECTORY . '/vendor/googlesheet/class-Emsfb-googlesheet.php';
                if (file_exists($google_sheet_file_path_public)) {
                    require_once $google_sheet_file_path_public;
                    if (class_exists('\\Emsfb\\GoogleSheetAddon')) {
                        new \Emsfb\GoogleSheetAddon();
                    }
                }
            }

			// AdnSMF — Conditional Logic addon: load validator and register filters
			$logic_public = isset( $ac_routes->AdnSMF ) ? (int) $ac_routes->AdnSMF : 0;
			if ( $logic_public >= 1 && emsfb_is_addon_compatible_efb( 'AdnSMF' ) ) {
				$logic_validator_file = EMSFB_PLUGIN_DIRECTORY . '/vendor/logic/logic/class-Emsfb-logic-validator.php';
				if ( ! file_exists( $logic_validator_file ) ) {
					$logic_validator_file = EMSFB_PLUGIN_DIRECTORY . '/vendor/logic/class-Emsfb-logic-validator.php';
				}
				if ( file_exists( $logic_validator_file ) ) {
					require_once $logic_validator_file;
				}
			}

			if ( ! empty( $ac_routes->AdnPAP ) && emsfb_is_addon_compatible_efb( 'AdnPAP' ) ) {
				$f = $this->plugin_path . 'vendor/paypal/routes-efb.php';
				if ( file_exists( $f ) ) {
					require_once $f;
				}
			}

			if ( ! empty( $ac_routes->AdnSPF ) && emsfb_is_addon_compatible_efb( 'AdnSPF' ) ) {
				$f = $this->plugin_path . 'vendor/stripe/routes-efb.php';
				if ( file_exists( $f ) ) {
					require_once $f;
				}
			}

			// PAY00 gateway add-ons (Registry::ADDONS, the add-on catalogue):
			// vendor/<dir>/routes-efb.php registers the gateway on efb_register_payment_gateways.
			if ( class_exists( '\\Emsfb\\Payments\\Registry' ) ) {
				\Emsfb\Payments\Registry::load_addons( $ac_routes, $this->plugin_path );
			}

			// SPLIT add-ons (Addon_Catalog loader "routes"): vendor/<dir>/routes-efb.php of every add-on that is on,
			// compatible and on the site's plan; the file checks its contract version and registers its hooks.
			if ( class_exists( '\\Emsfb\\Addon_Catalog' ) ) {
				\Emsfb\Addon_Catalog::load( $ac_routes, $this->plugin_path );
			}

			if ( ! empty( $ac_routes->AdnPPF ) && emsfb_is_addon_compatible_efb( 'AdnPPF' ) ) {
				// PAY-OUT step 4: the add-on loads its own script bootstrap from its routes-efb.php (bridge 2.1+).
				$f = $this->plugin_path . 'vendor/persiapay/routes-efb.php';
				if ( file_exists( $f ) ) {
					require_once $f;
				}
			}
        }

		$shield_file = $this->plugin_path . 'includes/integrations/class-Emsfb-shield-silentcaptcha.php';
		if (file_exists($shield_file)) {
			require_once $shield_file;
			new Emsfb_Shield_SilentCaptcha_Integration();
		}

		// Form Security & Spam Protection (Human Shield) is a downloaded add-on in
		// vendor/human-shield: a plugin update removes it and add-on recovery restores it.
		// The protection *runtime* only activates when the add-on is switched on
		// (AdnHSH >= 1); it stays off by default so form/submission behaviour does
		// not change until the user opts in. The *admin settings page* is always
		// registered in wp-admin (whenever the files exist) so it is reachable from
		// the menu even while protection is off — the add-on's constructor wires
		// the runtime and the admin page independently based on the constant below.
		$human_shield_runtime = is_object( $ac_routes )
			&& property_exists( $ac_routes, 'AdnHSH' )
			&& (int) $ac_routes->AdnHSH >= 1
			&& emsfb_is_addon_compatible_efb( 'AdnHSH' );

		// Load in admin so the settings page shows, or on the front-end only when
		// the runtime is active (no needless work on public requests when off).
		if ( $human_shield_runtime || ( is_admin() && emsfb_is_addon_compatible_efb( 'AdnHSH' ) ) ) {
			if ( ! defined( 'EFB_HUMAN_SHIELD_RUNTIME' ) ) {
				define( 'EFB_HUMAN_SHIELD_RUNTIME', $human_shield_runtime ? 1 : 0 );
			}
			$human_shield_file = $this->plugin_path . 'vendor/human-shield/human-shield-efb.php';
			if ( file_exists( $human_shield_file ) ) {
				require_once $human_shield_file;
			}
		}

		if (!$this->require_plugin_file_efb('includes/class-Emsfb-public.php')) {
			$this->core_files_ok = false;
			return;
		}

		// The toolbar control is loaded outside wp-admin as well, so authorized
		// users can see and change the current sandbox state wherever the
		// WordPress admin bar is displayed.
		if ($this->require_plugin_file_efb('includes/class-Emsfb-admin-bar.php')) {
			new \Emsfb\Admin_Bar_Development_Mode();
		}

       $this->load_page_builder_integrations();

    }

    /**
     * Require one of the plugin's own PHP files only when it exists on disk.
     *
     * A file can legitimately be absent after an incomplete update or deploy;
     * requiring it blindly turns that into a fatal error that takes the whole
     * site down. Missing files are collected and reported once through an
     * admin notice that asks for a plugin reinstall.
     *
     * @param string $relative_path Path relative to the plugin root.
     * @return bool True when the file was loaded.
     */
    private function require_plugin_file_efb(string $relative_path): bool {
        $absolute_path = $this->plugin_path . $relative_path;

        if (file_exists($absolute_path)) {
            require_once $absolute_path;
            return true;
        }

        if (empty($this->missing_core_files)) {
            add_action('admin_notices', [$this, 'missing_core_files_notice_efb']);
        }
        $this->missing_core_files[] = $relative_path;

        if (function_exists('error_log')) {
            error_log('Easy Form Builder: required plugin file is missing: ' . $absolute_path);
        }

        return false;
    }

    /**
     * Admin notice listing the plugin files that were missing on disk.
     *
     * @return void
     */
    public function missing_core_files_notice_efb(): void {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        echo '<div class="notice notice-error efb-notice"><p><b>Easy Form Builder:</b> '
            . esc_html__('Some plugin files are missing, so the plugin stopped loading to keep your site running. Please reinstall Easy Form Builder from the Plugins page — your forms, messages, and settings are kept.', 'easy-form-builder')
            . '</p><p>' . esc_html__('Missing files:', 'easy-form-builder') . ' <code>'
            . esc_html(implode(', ', array_unique($this->missing_core_files)))
            . '</code></p></div>';
    }

    /**
     * Minimal stand-ins for the class-Emsfb-addon-compatibility.php helpers.
     *
     * emsfb.php and scheduled hooks call these helpers even when includes()
     * bails out early, so they must exist in a degraded install too. Every
     * definition is skipped when the real implementation is already loaded.
     *
     * @return void
     */
    private function define_compatibility_fallbacks_efb(): void {
        if (!function_exists('emsfb_is_addon_compatible_efb')) {
            function emsfb_is_addon_compatible_efb($addon_key) {
                return true;
            }
        }
        if (!function_exists('emsfb_is_php_function_available_efb')) {
            function emsfb_is_php_function_available_efb($function_name) {
                return function_exists($function_name) && is_callable($function_name);
            }
        }
        if (!function_exists('emsfb_is_php_function_disabled_efb')) {
            function emsfb_is_php_function_disabled_efb($function_name) {
                return !emsfb_is_php_function_available_efb($function_name);
            }
        }
        if (!function_exists('emsfb_get_missing_addon_functions_efb')) {
            function emsfb_get_missing_addon_functions_efb($addon_key) {
                return [];
            }
        }
        if (!function_exists('emsfb_get_incompatible_addons_efb')) {
            function emsfb_get_incompatible_addons_efb($settings = null) {
                return [];
            }
        }
        if (!function_exists('emsfb_get_addon_unavailable_message_efb')) {
            function emsfb_get_addon_unavailable_message_efb($addon_key) {
                return '';
            }
        }
        if (!function_exists('emsfb_read_file_efb')) {
            function emsfb_read_file_efb($path) {
                if (!emsfb_is_php_function_available_efb('file_get_contents')) {
                    return false;
                }
                return @file_get_contents($path);
            }
        }
        if (!function_exists('emsfb_get_php_ini_value_efb')) {
            function emsfb_get_php_ini_value_efb($name, $default = '') {
                if (!emsfb_is_php_function_available_efb('ini_get')) {
                    return $default;
                }
                $value = @ini_get($name);
                return false === $value ? $default : $value;
            }
        }
        if (!function_exists('emsfb_generate_token_efb')) {
            function emsfb_generate_token_efb($length = 16) {
                if (function_exists('wp_generate_password')) {
                    return wp_generate_password($length, false, false);
                }
                return substr(md5(uniqid((string) wp_rand(), true)), 0, $length);
            }
        }
        if (!function_exists('emsfb_reset_php_compatibility_cache_efb')) {
            function emsfb_reset_php_compatibility_cache_efb() {
            }
        }
        // Degraded stand-in only: entities stay as written, which still reads
        // correctly everywhere the string reaches markup.
        if (!function_exists('emsfb_decode_typographic_entities_efb')) {
            function emsfb_decode_typographic_entities_efb($data) {
                return $data;
            }
        }
    }

    private function load_page_builder_integrations(): void {

        if (!$this->require_plugin_file_efb('includes/class-Emsfb-widgets-helper.php')) {
            return;
        }

        if (function_exists('register_block_type')) {
            $this->require_plugin_file_efb('includes/page-builders/gutenberg/class-Emsfb-gutenberg-block.php');
        }

        if (did_action('elementor/loaded') || class_exists('\Elementor\Plugin')) {
            $this->require_plugin_file_efb('includes/page-builders/elementor/class-Emsfb-elementor.php');
        } else {

            add_action('elementor/loaded', function() {
                if (!class_exists('Emsfb_Elementor_Integration')) {
                    $this->require_plugin_file_efb('includes/page-builders/elementor/class-Emsfb-elementor.php');
                }
            });
        }

        if (defined('WPB_VC_VERSION') || class_exists('Vc_Manager')) {
            $this->require_plugin_file_efb('includes/page-builders/wpbakery/class-Emsfb-wpbakery.php');
        } else {

            add_action('vc_before_init', function() {
                if (!class_exists('Emsfb_WPBakery_Integration')) {
                    $this->require_plugin_file_efb('includes/page-builders/wpbakery/class-Emsfb-wpbakery.php');
                }
            }, 5);
        }

        if (defined('VCV_VERSION')) {
            $this->require_plugin_file_efb('includes/page-builders/visual-composer/class-Emsfb-visual-composer.php');
        } else {
            add_action('vcv:api', function() {
                if (!class_exists('Emsfb_Visual_Composer_Integration')) {
                    $this->require_plugin_file_efb('includes/page-builders/visual-composer/class-Emsfb-visual-composer.php');
                }
            }, 5);
        }
    }

    public function webhooks(){

    }


    public function handle_new_plugin_activation_efb($plugin, $network_wide = false) {

        $cache_plugins_slug = array(
            'wp-optimize', 'hummingbird-performance', 'big-scoots-cache', 'wp-cloudflare-page-cache',
            'breeze', 'jetpack', 'w3-total-cache', 'wp-fastest-cache',
            'wp-rocket', 'comet-cache', 'hyper-cache', 'cache-enabler',
            'wp-super-cache', 'litespeed-cache', 'nitropack', 'jetpack-boost',
            'autoptimize', 'wp-rest-cache', 'speedycache', 'clear-cache-for-widgets',
            'wp-cache', 'wp-cache-system', 'atec-cache-info', 'atec-cache-apcu',
            'wpspeed', 'wp-speed', 'flying-press',
            'sg-optimizer', 'sg-cachepress', 'swift-performance', 'swift-performance-lite', 'powered-cache'
        );

        $security_plugins_slug = array(
            'wordfence', 'better-wp-security', 'all-in-one-wp-security-and-firewall',
            'disable-json-api', 'wp-rest-api-authentication', 'jwt-authentication-for-wp-rest-api',
            'limit-login-attempts-reloaded', 'loginizer', 'shield-security',
            'sucuri-scanner', 'bbq-firewall', 'wp-cerber', 'antispam-bee',
            'bulletproof-security'
        );

        $plugin_slug = dirname($plugin);

        if (in_array($plugin_slug, $cache_plugins_slug)) {
            do_action('emsfb_update_cache_plugins_list');
        }

        if (in_array($plugin_slug, $security_plugins_slug)) {
            do_action('emsfb_update_security_plugins_list');
        }
    }

    public function refresh_plugin_lists_efb() {
        // When Easy Form Builder itself was just deactivated, its cleanup has removed
        // these lists; rebuilding them here would leave them behind.
        if (defined('EMSFB_PLUGIN_FILE')) {
            $self = plugin_basename(EMSFB_PLUGIN_FILE);
            $active = in_array($self, (array) get_option('active_plugins', array()), true);
            if (!$active && is_multisite()) {
                $network = (array) get_site_option('active_sitewide_plugins', array());
                $active = isset($network[$self]);
            }
            if (!$active) return;
        }
        do_action('emsfb_update_cache_plugins_list');
        do_action('emsfb_update_security_plugins_list');
    }

    public function handle_plugin_deactivation_efb($plugin) {
        $this->clear_server_host_cache_efb();
        $security_plugins_slug = array(
            'wordfence', 'better-wp-security', 'all-in-one-wp-security-and-firewall',
            'disable-json-api', 'wp-rest-api-authentication', 'jwt-authentication-for-wp-rest-api',
            'limit-login-attempts-reloaded', 'loginizer', 'shield-security',
            'sucuri-scanner', 'bbq-firewall', 'wp-cerber', 'antispam-bee',
            'bulletproof-security'
        );
        $cache_plugins_slug = array(
            'wp-optimize', 'hummingbird-performance', 'big-scoots-cache', 'wp-cloudflare-page-cache',
            'breeze', 'jetpack', 'w3-total-cache', 'wp-fastest-cache',
            'wp-rocket', 'comet-cache', 'hyper-cache', 'cache-enabler',
            'wp-super-cache', 'litespeed-cache', 'nitropack', 'jetpack-boost',
            'autoptimize', 'wp-rest-cache', 'speedycache', 'clear-cache-for-widgets',
            'wp-cache', 'wp-cache-system', 'atec-cache-info', 'atec-cache-apcu',
            'wpspeed', 'wp-speed', 'flying-press',
            'sg-optimizer', 'sg-cachepress', 'swift-performance', 'swift-performance-lite', 'powered-cache'
        );
        $slug = dirname($plugin);
        if (in_array($slug, $cache_plugins_slug)) {
            do_action('emsfb_update_cache_plugins_list');
        }
        if (in_array($slug, $security_plugins_slug)) {
            do_action('emsfb_update_security_plugins_list');
        }
    }
    public function update_cache_plugins_list() {

        $cache_plugins_slug = array(
            'wp-optimize', 'hummingbird-performance', 'big-scoots-cache', 'wp-cloudflare-page-cache',
            'breeze', 'jetpack', 'w3-total-cache', 'wp-fastest-cache',
            'wp-rocket', 'comet-cache', 'hyper-cache', 'cache-enabler',
            'wp-super-cache', 'litespeed-cache', 'nitropack', 'jetpack-boost',
            'autoptimize', 'wp-rest-cache', 'speedycache', 'clear-cache-for-widgets',
            'wp-cache', 'wp-cache-system', 'atec-cache-info', 'atec-cache-apcu',
            'wpspeed', 'wp-speed', 'flying-press',
            'sg-optimizer', 'sg-cachepress', 'swift-performance', 'swift-performance-lite', 'powered-cache'
        );

        $cache_plugins_slug = apply_filters('emsfb_cache_plugins_slug', $cache_plugins_slug);

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = get_plugins();
        $active_plugins = get_option('active_plugins', array());
        if (!is_array($active_plugins)) $active_plugins = array();
        /* On multisite, cache plugins (LiteSpeed, WP Rocket...) are usually
         * network-activated and so are missing from the site's own list. */
        if (is_multisite()) {
            $network_plugins = get_site_option('active_sitewide_plugins', array());
            if (is_array($network_plugins)) $active_plugins = array_merge($active_plugins, array_keys($network_plugins));
        }
        $plugin_list = array();

        foreach ($plugins as $plugin_file => $plugin_data) {

            if (!in_array($plugin_file, $active_plugins)) {
                continue;
            }

            $slug = explode('/', $plugin_file)[0];
            $exists_cache = in_array($slug, $cache_plugins_slug);

            if ($exists_cache) {
                $plugin_list[] = array(
                    'name' => $plugin_data['Name'],
                    'version' => $plugin_data['Version'],
                    'slug' => $slug
                );
            }
        }

        $val = !empty($plugin_list) ? json_encode($plugin_list) : 0;
        $old_val = get_option('emsfb_cache_plugins', 0);

        // Compared as strings: on PHP 7 a stored "[...]" == 0 is true, so an
        // emptied list was never saved.
        if ((string) $val !== (string) $old_val) {
            update_option('emsfb_cache_plugins', $val);
        }

        return $plugin_list;
    }

    /**
     * Slugs in the stored caching list that never keep a saved copy of a page.
     *
     * The stored list is wider on purpose (the public cache cleaner and the
     * builder hints use it), but the email test report tells the administrator
     * that a cached page can break their forms, and saying that about Jetpack
     * or an asset optimizer is a false alarm on a very large number of sites.
     */
    const NOT_PAGE_CACHE_SLUGS = [
        // atec-cache-apcu is NOT listed: EFB's own public cache purger treats it
        // as a page cache (atec_wpca_delete_page with the '_p' suffix), so the
        // notice must fire for it too.
        'jetpack', 'autoptimize', 'clear-cache-for-widgets', 'atec-cache-info',
    ];

    /**
     * Comma separated names of the page caching plugins this site runs, or ''.
     *
     * Sent with the email delivery test so the report the administrator gets
     * after the first-run guide or a manual test can carry the cache exclusion
     * notice. The weekly report never carries it.
     *
     * The stored list is only rebuilt on plugin install/activation/update, so
     * the rebuild is triggered first: a caching plugin activated since then
     * would otherwise stay invisible here. The value is capped because the
     * tester service stores it in a fixed width column, and a site cannot run
     * enough caching plugins for the cap to ever shorten a real list.
     *
     * @return string
     */
    public static function cache_plugins_names() {
        if (has_action('emsfb_update_cache_plugins_list')) {
            do_action('emsfb_update_cache_plugins_list');
        }

        $raw = get_option('emsfb_cache_plugins', 0);
        if (!is_string($raw) || '' === $raw || '0' === $raw) {
            return '';
        }

        $plugins = json_decode($raw, true);
        if (!is_array($plugins) || empty($plugins)) {
            return '';
        }

        $names = [];
        foreach ($plugins as $plugin) {
            if (is_array($plugin) && isset($plugin['slug']) && in_array((string) $plugin['slug'], self::NOT_PAGE_CACHE_SLUGS, true)) {
                continue;
            }
            $name = is_array($plugin) && isset($plugin['name']) ? sanitize_text_field((string) $plugin['name']) : '';
            if ('' !== $name && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        // Cap to the width of the service column (500) in BYTES, on a whole-name
        // boundary. The service stores this in a fixed 500-char column and its
        // own sanitizer cuts by bytes, so a byte cut through the middle of a
        // multibyte name (a Persian or Cyrillic plugin name) would be invalid
        // UTF-8 and make the service reject or mangle the value. Dropping whole
        // names keeps it valid without mbstring. A real site never runs enough
        // caching plugins for the cap to shorten the list at all.
        $list = '';
        foreach ($names as $name) {
            $next = '' === $list ? $name : $list . ', ' . $name;
            if (strlen($next) > 500) {
                break;
            }
            $list = $next;
        }

        return $list;
    }


    public function update_security_plugins_list() {

        $security_plugins_slug = array(
            'wordfence', 'better-wp-security', 'all-in-one-wp-security-and-firewall',
            'disable-json-api', 'wp-rest-api-authentication', 'jwt-authentication-for-wp-rest-api',
            'limit-login-attempts-reloaded', 'loginizer', 'shield-security',
            'sucuri-scanner', 'bbq-firewall', 'wp-cerber', 'antispam-bee',
            'bulletproof-security'
        );

        $security_plugins_slug = apply_filters('emsfb_security_plugins_slug', $security_plugins_slug);

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins      = get_plugins();
        $active       = get_option('active_plugins', array());
        if (!is_array($active)) $active = array();
        if (is_multisite()) {
            $network_plugins = get_site_option('active_sitewide_plugins', array());
            if (is_array($network_plugins)) $active = array_merge($active, array_keys($network_plugins));
        }
        $plugin_list  = array();

        foreach ($plugins as $plugin_file => $plugin_data) {
            if (!in_array($plugin_file, $active)) {
                continue;
            }
            $slug = explode('/', $plugin_file)[0];
            if (in_array($slug, $security_plugins_slug)) {
                $plugin_list[] = array(
                    'name'    => $plugin_data['Name'],
                    'version' => $plugin_data['Version'],
                    'slug'    => $slug,
                );
            }
        }

        $val     = !empty($plugin_list) ? json_encode($plugin_list) : 0;
        $old_val = get_option('emsfb_security_plugins', 0);

        if ((string) $val !== (string) $old_val) {
            update_option('emsfb_security_plugins', $val);
        }

        return $plugin_list;
    }

    public function get_cached_server_host_efb() {

        $cached_host = get_option('emsfb_server_host_cache', false);

        if ($cached_host !== false) {
            return $cached_host;
        }

        $server_host = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'yourdomain.com';

        update_option('emsfb_server_host_cache', $server_host, false);

        return $server_host;
    }

    public function clear_server_host_cache_efb()
    {
        delete_option('emsfb_server_host_cache');
    }

    /** The settings JSON this request read first (see settings_base_efb()). */
    private static $settings_base_raw_efb = null;

    /**
     * The settings as this request read them, for efbFunction::set_setting_Emsfb(): a key the caller hands back
     * unchanged from this copy while another request has changed it in the row since is not written back (a whole
     * settings object read, one key changed and saved used to undo another request's save of another key).
     *
     * @param string|null $raw Set it (after a write: what was written); null reads it.
     * @return object|null The decoded copy, or null when this request has not read the settings.
     */
    /**
     * Q58 (P2 close-ux): whether the site holds an activation code: in the settings row (plain or encrypted), in the
     * option emsfb_pro_activeCode (plain or encrypted), or one stored but unreadable after a key change (R23).
     * Read without decrypting, so it is safe inside the settings read itself.
     */
    public static function has_activation_code_efb($row = null) {
        if (is_object($row) && isset($row->activeCode) && is_scalar($row->activeCode) && trim((string) $row->activeCode) !== '') return true;
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var')) return trim((string) get_option('emsfb_pro_activeCode', '')) !== '';
        $raw = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", 'emsfb_pro_activeCode'));
        return is_string($raw) && trim($raw) !== '';
    }

    /**
     * SEC-05: the copy of the settings row in the option emsfb_settings (older add-ons and the AI plugin read it) holds
     * no secret and is not autoloaded: each secret key of the row (Captcha\Admin::SECRET_SETTING_KEYS, the activation
     * code, the e-mail service key, the payment token) becomes "••••••" when set. The row itself is unchanged.
     */
    public static function settings_option_efb($json) {
        $d = is_string($json) ? json_decode($json, true) : null;
        if (is_array($d)) {
            $keys = array('secretKey', 'rciSecretKey', 'rc3SecretKey', 'hcSecretKey', 'tsSecretKey', 'stripeSKey', 'paypalSKey', 'activeCode', 'email_key', 'payToken');
            $keys = function_exists('apply_filters') ? (array) apply_filters('efb_secret_setting_keys', $keys) : $keys;
            $hit = false;
            if (class_exists('\Emsfb\Setting_Secrets') && \Emsfb\Setting_Secrets::plaintext_mode()) $keys = array(); // prepared to go back: an older version reads this copy
            foreach ($keys as $k) if (is_string($k) && isset($d[$k]) && is_scalar($d[$k]) && strlen(trim((string) $d[$k])) > 5) { $d[$k] = '••••••'; $hit = true; }
            if ($hit) $json = wp_json_encode($d, JSON_UNESCAPED_UNICODE);
        }
        if (update_option('emsfb_settings', $json, false)) return true;
        // Unchanged value: update_option() leaves its autoload as it was (an upgraded site had it on).
        if (function_exists('wp_set_option_autoload')) wp_set_option_autoload('emsfb_settings', false);
        return false;
    }

    public static function settings_base_efb($raw = null) {
        if ($raw !== null) {
            self::$settings_base_raw_efb = is_string($raw) && $raw !== '' ? $raw : null;
            return null;
        }
        if (self::$settings_base_raw_efb === null) return null;
        $d = function_exists('emsfb_json_decode_efb') ? emsfb_json_decode_efb(self::$settings_base_raw_efb) : json_decode(self::$settings_base_raw_efb);
        if (is_object($d) && class_exists('\Emsfb\Setting_Secrets')) $d = \Emsfb\Setting_Secrets::open($d); // SEC-05: compared with what callers hand back
        return is_object($d) ? $d : null;
    }

    public static function get_setting_Emsfb($mode = 'decoded')
    {

        static $staticCache = [];

        if ($mode === '_clear_cache') {
            $staticCache = [];
            return true;
        }

        if (isset($staticCache[$mode])) {
            return $staticCache[$mode];
        }

        $cacheKey = 'settings:' . $mode;
        $cached = wp_cache_get($cacheKey, 'emsfb');
        if ($cached !== false && !empty($cached)) {
            if (self::$settings_base_raw_efb === null && is_object($cached)) {
                self::$settings_base_raw_efb = wp_json_encode($cached, JSON_UNESCAPED_UNICODE);
            }
            // SEC-05: every cache holds the secrets encrypted; the caller gets them in plain text (memory only).
            $sk = class_exists('\Emsfb\Setting_Secrets');
            if ($sk) $cached = \Emsfb\Setting_Secrets::open($cached);
            if (!$sk || \Emsfb\Setting_Secrets::key_ready()) $staticCache[$mode] = $cached;
            return $cached;
        }

        $transient = get_transient('emsfb_settings_transient');

        if ($transient === false || empty($transient)) {
            global $wpdb;
            $table_name = $wpdb->prefix . "emsfb_setting";

            // WordPress loads this plugin through plugin_sandbox_scrape() while
            // activating it, which happens before the activation hook creates
            // the settings table. On a brand new install the read below
            // therefore runs against a table that does not exist yet - an
            // expected miss, not a failure, and the plugin already falls back
            // to empty settings for it. Left unsuppressed, wpdb reports it:
            // the SQLite integration used by WordPress Playground prints the
            // query and a full backtrace into the log for every call, so a
            // clean activation looked like a crash. Suppression is restored
            // immediately afterwards so genuine query errors are still reported.
            $suppress_errors = $wpdb->suppress_errors(true);
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is built from $wpdb->prefix
            $raw = $wpdb->get_var( "SELECT setting FROM `{$table_name}` ORDER BY id DESC LIMIT 1" );
            $wpdb->suppress_errors($suppress_errors);

            if (empty($raw)) {
                if ($mode === 'pub') return [0, []];
                if ($mode === 'raw') return '';
                return new \stdClass();
            }

            self::settings_option_efb($raw);
            set_transient('emsfb_settings_transient', $raw, 1800);
        } else {
            $raw = $transient;
        }

        if (self::$settings_base_raw_efb === null) {
            self::$settings_base_raw_efb = $raw;
        }
        $original_raw = $raw;
        $raw = self::clean_raw_json_efb($raw);
        if ($raw !== $original_raw && json_decode($raw) !== null) {
            $cleanJson = json_encode(json_decode($raw), JSON_UNESCAPED_UNICODE);
            if (!empty($cleanJson)) {
                self::settings_option_efb($cleanJson);
                set_transient('emsfb_settings_transient', $cleanJson, 1800);
                $raw = $cleanJson;

                global $wpdb;
                $table_name = $wpdb->prefix . "emsfb_setting";
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is built from $wpdb->prefix
                $latest_id = $wpdb->get_var( "SELECT id FROM `{$table_name}` ORDER BY id DESC LIMIT 1" );
                if ($latest_id) {
                    // Only over the very value it repaired: a save that landed meanwhile is never undone by a repair.
                    $wpdb->update($table_name, ['setting' => $cleanJson], ['id' => $latest_id, 'setting' => $original_raw], ['%s'], ['%d', '%s']);
                }
            }
        }

        $decoded = emsfb_json_decode_efb($raw);
        if ($decoded === null) {

            $clean = $raw;
            $max_attempts = 5;
            for ($i = 0; $i < $max_attempts; $i++) {
                $clean = stripslashes($clean);
                $decoded = json_decode($clean);
                if ($decoded !== null) {
                    break;
                }
            }

            if ($decoded !== null) {
                $cleanJson = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                self::settings_option_efb($cleanJson);
                set_transient('emsfb_settings_transient', $cleanJson, 1800);
                $raw = $cleanJson;

                global $wpdb;
                $table_name = $wpdb->prefix . "emsfb_setting";
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is built from $wpdb->prefix
                $latest_id = $wpdb->get_var( "SELECT id FROM `{$table_name}` ORDER BY id DESC LIMIT 1" );
                if ($latest_id) {
                    // Only over the very value it repaired: a save that landed meanwhile is never undone by a repair.
                    $wpdb->update($table_name, ['setting' => $cleanJson], ['id' => $latest_id, 'setting' => $original_raw], ['%s'], ['%d', '%s']);
                }
            }
        }
        if ($decoded === null) {

            $decoded = self::get_default_settings_efb();
        }

        $result = null;

        switch ($mode) {
            case 'pub':

                $pro = absint(get_option('emsfb_pro'));
                $pro = $pro == 1 || $pro == 3 ? true : false;
                $pubSettings = [
                    'pro' => $pro,
                    'trackingCode' => $decoded->trackingCode ?? '',
                    'siteKey' => $decoded->siteKey ?? '',
                    // F12: the CAPTCHA service and its site keys (public by design); never a secret key.
                    'captchaProvider' => (isset($decoded->captcha_provider) && is_string($decoded->captcha_provider) && preg_match('/^[a-z][a-z0-9_]{2,23}$/', $decoded->captcha_provider)) ? $decoded->captcha_provider : 'recaptcha_v2',
                    'rc3SiteKey' => $decoded->rc3SiteKey ?? '',
                    'rciSiteKey' => $decoded->rciSiteKey ?? '',
                    'mapKey' => $decoded->apiKeyMap ?? '',
                    'paymentKey' => $decoded->stripePKey ?? '',
                    'version' => $decoded->efb_version ?? '1.0.0',
                    'osLocationPicker' => $decoded->osLocationPicker ?? false,
                    'scaptcha' => $decoded->scaptcha ?? false,
                    'dsupfile' => $decoded->dsupfile ?? false,
                    'activeDlBtn' => $decoded->activeDlBtn ?? true,
                    'paypalPKey' => $decoded->paypalPKey ?? '',
                    'addons' => self::get_addons_list_efb($decoded),

                    'respPrimary' => $decoded->respPrimary ?? '#3644d2',
                    'respPrimaryDark' => $decoded->respPrimaryDark ?? '#202a8d',
                    'respAccent' => $decoded->respAccent ?? '#ffc107',
                    'respText' => $decoded->respText ?? '#1a1a2e',
                    'respTextMuted' => $decoded->respTextMuted ?? '#657096',
                    'respBgCard' => $decoded->respBgCard ?? '#ffffff',
                    'respBgMeta' => $decoded->respBgMeta ?? '#f6f7fb',
                    'respBgTrack' => $decoded->respBgTrack ?? '#ffffff',
                    'respBgResp' => $decoded->respBgResp ?? '#f8f9fd',
                    'respBgEditor' => $decoded->respBgEditor ?? '#ffffff',
                    'respEditorText' => $decoded->respEditorText ?? '#1a1a2e',
                    'respEditorPh' => $decoded->respEditorPh ?? '#a0aec0',
                    'respBtnText' => $decoded->respBtnText ?? '#ffffff',
                    'respFontFamily' => $decoded->respFontFamily ?? 'inherit',
                    'respFontSize' => $decoded->respFontSize ?? '0.9rem',
                    'respCustomFont' => $decoded->respCustomFont ?? '',
                ];
                $result = [json_encode($pubSettings, JSON_UNESCAPED_UNICODE), $pubSettings];
                break;

            case 'raw':

                $result = $raw;
                break;

            case 'decoded':
            default:

                $settings_changed = false;
                if (!isset($decoded->AdnGoS)) {
                    // Same rule as normalize_addon_settings_efb(): a site whose add-ons
                    // were put in place by the Add-ons Handler or an older release has
                    // emsfb_addon_AdnGoS=1 but no flag in the settings row yet. A plain 0
                    // here ran first and switched Google Sheets off on every such site.
                    $legacy_gos = get_option('emsfb_addon_AdnGoS', false);
                    $decoded->AdnGoS = $legacy_gos !== false && absint($legacy_gos) >= 1 ? 1 : 0;
                    $settings_changed = true;
                }
                if ($settings_changed) {
                    $updated_json = wp_json_encode($decoded, JSON_UNESCAPED_UNICODE);
                    if (!empty($updated_json)) {
                        self::settings_option_efb($updated_json);
                        set_transient('emsfb_settings_transient', $updated_json, 1800);
                    }
                }

                if (class_exists('\Emsfb\Email_Monitor')) {
                    $decoded->weeklyEmailReport = \Emsfb\Email_Monitor::is_enabled();
                    $decoded->emailStatsReport = \Emsfb\Email_Monitor::is_email_stats_enabled();
                }

                $package_type = get_option('emsfb_pro', 10);
                $stored_pt = isset($decoded->package_type) ? intval($decoded->package_type) : null;

                if (($package_type == 10 || $package_type == -1) && $stored_pt !== null && in_array($stored_pt, [0, 1, 2, 3], true)) {
                    // Q58 (P2 close-ux): the row's Pro becomes the plan only with an activation code (else Free Plus).
                    $package_type = $stored_pt === 1 && !self::has_activation_code_efb($decoded) ? 3 : $stored_pt;
                    update_option('emsfb_pro', $package_type);
                }

                $decoded->package_type = $package_type;
                $result = $decoded;
                break;
        }

        wp_cache_set($cacheKey, $result, 'emsfb', 3600);
        $sk = $mode !== 'pub' && class_exists('\Emsfb\Setting_Secrets');
        if ($sk) $result = \Emsfb\Setting_Secrets::open($result);
        if (!$sk || \Emsfb\Setting_Secrets::key_ready()) $staticCache[$mode] = $result; // a copy read before the key exists is not kept

        return $result;
    }

    /**
     * Whether the admin turned "This site can send emails" on
     * (hostSupportSmtp_emsFormBuilder in the UI, settings->smtp in storage).
     *
     * This single switch gates every notification email the plugin sends. The
     * settings row has held the value as a bool, an int and a string over the
     * years, so normalise here instead of relying on a plain (bool) cast:
     * (bool)"false" and (bool)"0" are both true in PHP and would silently send
     * mail from a site whose switch reads "off".
     *
     * Called through the emsfb_is_email_sending_enabled_efb() wrapper in
     * emsfb.php, next to get_setting_Emsfb() and get_efbFunction().
     *
     * @param object|array|null $settings Decoded settings object or array.
     * @return bool
     */
    public static function is_email_sending_enabled_efb($settings) {
        $value = null;
        if (is_array($settings) && array_key_exists('smtp', $settings)) {
            $value = $settings['smtp'];
        } elseif (is_object($settings) && isset($settings->smtp)) {
            $value = $settings->smtp;
        }

        if (null === $value) {
            return false;
        }
        if (is_string($value)) {
            $value = strtolower(trim($value));
        }

        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    public static function get_efbFunction(): efbFunction {

        static $instances = [];
        $cache_key = 'efb_function_' . (function_exists('get_current_blog_id') ? get_current_blog_id() : '1');

        if (isset($instances[$cache_key]) && $instances[$cache_key] instanceof efbFunction) {
            return $instances[$cache_key];
        }

        try {
            if (!class_exists('efbFunction', false)) {
                $functions_file = EMSFB_PLUGIN_DIRECTORY . 'includes/functions.php';
                if (!is_readable($functions_file)) {
                    throw new \Exception('Functions file not readable: ' . $functions_file);
                }
                require_once $functions_file;
            }

            if (!class_exists('efbFunction')) {
                throw new \Exception('efbFunction class not found after require');
            }

            $instances[$cache_key] = new efbFunction();
            return $instances[$cache_key];

        } catch (\Exception $e) {

            throw $e;
        }
    }

    private static function get_addons_list_efb($settings) {
        $addons = [];
        $addon_keys = [
            'AdnSS' => 'SMS',
            'AdnATF' => 'Auto-Populate',
            'AdnGoS' => 'Google Sheet',
            'AdnTLG' => 'Telegram',
            'AdnPAP' => 'PayPal',
            'AdnSPF' => 'Stripe',
            'AdnPPF' => 'Persia Payment',
            'AdnOF'  => 'Offline Forms',
            'AdnATC' => 'Advanced Tracking Code',
            'AdnCPF' => 'AdnCPF addons',
            'AdnESZ' => 'AdnESZ addons',
            'AdnSE'  => 'Search Entry',
            'AdnWHS' => 'Webhook',
            'AdnWSP' => 'WhatsApp',
            'AdnSMF' => 'Conditional Logic',
            'AdnPLF' => 'AdnPLF addons',
            'AdnMSF' => 'AdnMSF addons',
            'AdnBEF' => 'Booking',
            'AdnPDP' => 'Persian Date Picker',
            'AdnADP' => 'َArabic Date Picker',
            'AdnHSH' => 'Human Shield',
        ];

        foreach ( $addon_keys as $key => $name ) {
            $has_setting = is_object( $settings ) && property_exists( $settings, $key );
            $setting_value = $has_setting ? absint( $settings->{$key} ) : 0;
            $option_value = get_option( 'emsfb_addon_' . $key, false );
            $option_active = $option_value !== false && absint( $option_value ) >= 1;
            $is_active = 'AdnSMF' === $key
                ? ( $has_setting ? $setting_value >= 1 : $option_active )
                : $option_active;

            if ( $is_active ) {
                $addons[$key] = [
                    'name' => $name,
                    'active' => true,
                    'version' => $option_active ? $option_value : $setting_value,
                ];
            }
        }

        return $addons;
    }

    /** Deactivation. LIFE-01: every scheduled event goes (Lifecycle), on every site for a network deactivation, and
     * once more at shutdown (later code in the request can schedule again). Nothing else is deleted. */
    public static function plugin_deactivation_cleanup_efb($network_wide = false)
    {
        if (!class_exists('\Emsfb\Lifecycle') && is_readable(__DIR__ . '/class-Emsfb-lifecycle.php')) {
            require_once __DIR__ . '/class-Emsfb-lifecycle.php';
        }
        if (class_exists('\Emsfb\Lifecycle')) {
            \Emsfb\Lifecycle::deactivate((bool) $network_wide);
            add_action('shutdown', static function () use ($network_wide) {
                $self = plugin_basename(EMSFB_PLUGIN_FILE);
                $active = in_array($self, (array) get_option('active_plugins', array()), true)
                    || (is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', array()))[$self]));
                if (!$active) {
                    \Emsfb\Lifecycle::deactivate((bool) $network_wide);
                }
            }, PHP_INT_MAX);
        }
        if (class_exists('\Emsfb\Email_Monitor')) {
            \Emsfb\Email_Monitor::deactivate();
        }

        // Leave the pending-upload ledger in place: the files it points at are
        // still on disk, and a deactivate/reactivate cycle should not turn them
        // into permanently untracked orphans. Only the schedule is dropped.
        if (class_exists('\Emsfb\Upload_Guard')) {
            \Emsfb\Upload_Guard::unregister();
        }

        delete_option('emsfb_cache_plugins');
        delete_option('emsfb_server_host_cache');
        delete_option('emsfb_settings');

        delete_transient('emsfb_settings_transient');

        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_emsfb_%' OR option_name LIKE '_transient_timeout_emsfb_%'"
        );

        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }

        if (function_exists('wp_cache_flush_group') && (!function_exists('wp_cache_supports') || wp_cache_supports('flush_group'))) { // COMP-01: a cache without group flushes answers _doing_it_wrong()
            wp_cache_flush_group('emsfb');
        }
    }

    public function init_elementor_compatibility() {

        if (!$this->is_elementor_admin_active()) {
            return;
        }

        $page = isset($_GET['page']) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

        if ($page === 'Emsfb' ||
            $page === 'Emsfb_create' ||
            $page === 'Emsfb_addon' ||
            $page === 'Emsfb_sms_efb'
        ) {
            add_action('admin_enqueue_scripts', array($this, 'apply_elementor_admin_fixes'), 1);
        }
    }

    public function apply_elementor_admin_fixes() {

        add_action('admin_footer', array($this, 'elementor_admin_conflict_prevention'));
    }

    public function is_elementor_admin_active() {

        if (class_exists('\Elementor\Plugin') || defined('ELEMENTOR_VERSION')) {
            return true;
        }

        if (function_exists('is_plugin_active') && is_plugin_active('elementor/elementor.php')) {
            return true;
        }

        return false;
    }

    public function elementor_admin_conflict_prevention() {
        $current_page = isset($_GET['page']) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        ?>
        <script type="text/javascript">
        (function($) {
            'use strict';

            if (typeof window.efb_global_elementor_protection === 'undefined') {
                window.efb_global_elementor_protection = true;

                console.log('EFB Global: Initializing Elementor compatibility layer for <?php echo esc_js($current_page); ?>');

                if (typeof elementorFrontend !== 'undefined') {
                    try {
                        if (!elementorFrontend.tools) {
                            elementorFrontend.tools = {};
                            console.log('EFB Global: Initialized missing elementorFrontend.tools');
                        }
                    } catch (e) {
                        console.log('EFB Global: Prevented Elementor frontend error:', e.message);
                    }
                }

                $(document).ready(function() {
                    $(window).on('error', function(e) {
                        if (e.originalEvent && e.originalEvent.message) {
                            var errorMessage = e.originalEvent.message.toLowerCase();
                            if (errorMessage.includes('dispatchevent') ||
                                errorMessage.includes('elementor') ||
                                errorMessage.includes('tools') ||
                                errorMessage.includes('cannot read properties of undefined')) {
                                console.log('EFB Global: Suppressed Elementor admin error on <?php echo esc_js($current_page); ?>:', errorMessage);
                                e.preventDefault();
                                return false;
                            }
                        }
                    });

                    if (window.Event && Event.prototype.dispatchEvent) {
                        var originalDispatchEvent = Event.prototype.dispatchEvent;
                        Event.prototype.dispatchEvent = function(event) {
                            try {
                                if (typeof this.dispatchEvent === 'function') {
                                    return originalDispatchEvent.call(this, event);
                                }
                            } catch (e) {
                                console.log('EFB Global: Prevented dispatchEvent error on <?php echo esc_js($current_page); ?>:', e.message);
                                return false;
                            }
                        };
                    }
                });
            }
        })(jQuery);
        </script>
        <?php
    }

    public function check_version_and_upgrade_efb() {
        $installed_version = get_option('emsfb_version', '0.0.0');
        $current_version = EMSFB_PLUGIN_VERSION;
	    if (!is_admin()) {
            if (
                version_compare($installed_version, $current_version, '<')
                && class_exists('\Emsfb\Email_Monitor')
            ) {
                \Emsfb\Email_Monitor::plugin_updated();
            }
			return;
		}

        // Network activation runs the activation hook for the main site only, so a
        // sub-site (existing or created later) had no EFB tables and could not save a
        // form. Install once per site the first time its dashboard loads.
        if (is_multisite() && !get_option('emsfb_site_installed_efb')) {
            $this->ensure_site_tables_efb();
        }

        if (version_compare($installed_version, $current_version, '<')) {
            $this->run_upgrade_tasks_efb($installed_version, $current_version);
            update_option('emsfb_version', $current_version);
            if (class_exists('\Emsfb\Email_Monitor')) {
                \Emsfb\Email_Monitor::plugin_updated();
            }
        } elseif (get_option('emsfb_sending_default_431', '') === 'pending') {
            // The 4.3.1 upgrade could not read the settings at the time.
            $this->enable_email_sending_after_upgrade_efb();
        }

    }

    private function ensure_site_tables_efb() {
        global $wpdb;
        $table = $wpdb->prefix . 'emsfb_form';
        $exists = static function () use ($wpdb, $table) {
            return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        };
        if (!$exists() && class_exists('\Emsfb\Install')) {
            try {
                \Emsfb\Install::install();
            } catch (\Throwable $e) {
                return; // Retried on the next dashboard load.
            }
        }
        if ($exists()) {
            update_option('emsfb_site_installed_efb', 1);
        }
    }

    /**
     * Turn form emails on once for a site that updates to 4.3.1 with them off.
     *
     * Before 4.3.1 new installs started with "This site can send emails" off
     * and an email check that did not pass switched it off. Nobody chose that,
     * and the result was forms whose owners never heard of a submission.
     * Runs once per site (an option records it); an owner who turns sending
     * off afterwards keeps it off. The filter lets a site or a host opt out.
     *
     * @return void
     */
    private function enable_email_sending_after_upgrade_efb() {
        $state = (string) get_option('emsfb_sending_default_431', '');
        if ($state !== '' && $state !== 'pending') {
            return;
        }
        /* Recorded once the question is settled (opted out, already on, or
         * switched on). Recording it before reading the settings meant a
         * moment with no readable settings row skipped the switch for good;
         * such a run now leaves 'pending' and check_version_and_upgrade_efb()
         * retries it on a later dashboard load. */
        $done = function () {
            update_option('emsfb_sending_default_431', (string) time(), false);
        };

        /**
         * Filter whether the 4.3.1 update may switch form emails on.
         *
         * @param bool $enable Default true.
         */
        if (!apply_filters('emsfb_upgrade_enable_email_sending', true)) {
            $done();
            return;
        }

        try {
            self::get_setting_Emsfb('_clear_cache');
            $settings = self::get_setting_Emsfb('decoded');
            if (!is_object($settings)) {
                update_option('emsfb_sending_default_431', 'pending', false);
                return; // Nothing readable yet: try again on a later load.
            }
            if (self::is_email_sending_enabled_efb($settings)) {
                $done();
                return;
            }
            $settings->smtp = true;
            $supporter = (isset($settings->emailSupporter) && is_string($settings->emailSupporter) && is_email($settings->emailSupporter))
                ? $settings->emailSupporter
                : '';
            $efb_function = self::get_efbFunction();
            if (is_object($efb_function) && method_exists($efb_function, 'set_setting_Emsfb')) {
                $efb_function->set_setting_Emsfb($settings, $supporter);
                delete_transient('emsfb_settings_transient');
                $done();
            }
        } catch (\Throwable $e) {
            // An upgrade must never fail because of this.
        }
    }

    private function run_upgrade_tasks_efb($old_version, $new_version) {
        global $wpdb;
        $table_setting = $wpdb->prefix . 'emsfb_setting';

        // A plugin update can wipe downloaded add-on files. Flag that add-ons may
        // need reinstalling; Create and Panel block on this until a local health
        // check confirms every enabled add-on is present again (the flag clears
        // itself at that point via addon_recovery_state_efb()).
        update_option('emsfb_addons_reinstall_required', time());
        // QA4-009: the rating invitation keeps quiet for a few days after an update (Review_Request::busy_with_update_efb()).
        update_option('emsfb_updated_at', time(), false);
        // A new release is a new situation: let the first page load retry at once
        // instead of waiting out a backoff left by a failure on the old version.
        delete_transient('emsfb_addons_dl_backoff');
        delete_transient('emsfb_addon_recovery_running');
        delete_option('emsfb_addons_dl_failures');
        // QA1-023: the stored e-mail template names this site's plugin address (once, for every host it had). An absolute
        // address, not the {efb_plugin_url} placeholder: 4.3.1 cannot resolve the placeholder, so after a rollback the
        // template's logo was a broken image (final regression, e2e payout-mixed); the sender still resolves both.
        $tpl_efb = self::get_setting_Emsfb('decoded');
        if (is_object($tpl_efb) && isset($tpl_efb->emailTemp) && is_string($tpl_efb->emailTemp)) {
            $new_efb = self::email_template_absolute_efb($tpl_efb->emailTemp);
            if ($new_efb !== $tpl_efb->emailTemp) { $tpl_efb->emailTemp = $new_efb; self::get_efbFunction()->set_setting_Emsfb($tpl_efb, isset($tpl_efb->emailSupporter) ? $tpl_efb->emailSupporter : ''); }
        }
        // FR (4.4.0): an update is not a first run: the first-run e-mail check of an earlier version is over.
        if ($old_version !== '0.0.0' && version_compare($old_version, '4.4.0', '<')) update_option('emsfb_onboarding_pending', 0, false);

        // Keep only the add-on language files of locales this site uses. A no-op on
        // local sites and git checkouts; never throws, never affects the upgrade.
        try {
            self::get_efbFunction();
            if (function_exists('emsfb_prune_addon_languages_efb')) {
                emsfb_prune_addon_languages_efb();
            }
        } catch (\Throwable $e) {
            // Translations must never break an upgrade.
        }

        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        if (function_exists('wp_cache_flush_group') && (!function_exists('wp_cache_supports') || wp_cache_supports('flush_group'))) { // COMP-01: a cache without group flushes answers _doing_it_wrong()
            wp_cache_flush_group('emsfb');
        }
        $wpdb->query(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_efb_%' OR option_name LIKE '_transient_timeout_efb_%'"
        );

        $wpdb->query("ALTER TABLE `{$table_setting}` MODIFY `setting` LONGTEXT COLLATE utf8mb4_unicode_ci NOT NULL");
        // Pages with a form that a page cache keeps are made again by the new version.
        if (class_exists('\Emsfb\Cache_Compat')) \Emsfb\Cache_Compat::purge_marked_pages();

        // Indexes and any other schema change dbDelta could never deliver to an
        // existing install. See Install::upgrade_schema().
        if (class_exists('\Emsfb\Install') && method_exists('\Emsfb\Install', 'upgrade_schema')) {
            \Emsfb\Install::upgrade_schema();
        }

        $this->migrate_fix_double_escaped_settings_efb($wpdb);

        // 4.4.0 (SEC-04, owner decision 6): password answers stored before this version are replaced by the mask,
        // in the background (Password_Scrub). Idempotent: started once per site.
        if (version_compare((string) $old_version, '4.4.0', '<') && class_exists('\Emsfb\Password_Scrub')) {
            \Emsfb\Password_Scrub::start();
        }

        // 4.3.1: form emails are on by default. Sites set up on an older
        // version start with them off, and a failed check used to switch them
        // off too, so most owners never received a single submission by email.
        if (version_compare((string) $old_version, '4.3.1', '<')) {
            $this->enable_email_sending_after_upgrade_efb();
        }

        if (version_compare($old_version, '4', '<')) {
            do_action('emsfb_update_cache_plugins_list');
            do_action('emsfb_update_security_plugins_list');

            $activeCode = get_option('emsfb_pro_activeCode', '');

            if (empty($activeCode)) {
                self::get_setting_Emsfb('_clear_cache');
                delete_transient('emsfb_settings_transient');

                $settings = self::get_setting_Emsfb('decoded');
                if (isset($settings->activeCode)) {
                    $activeCode = $settings->activeCode;
                }
            }

            if (!empty($activeCode) && strlen($activeCode) > 5) {
                update_option('emsfb_pro', 1);
            }
        }
    }

    private function migrate_fix_double_escaped_settings_efb($wpdb) {
        $table_name = $wpdb->prefix . "emsfb_setting";

        $table_exists = $wpdb->get_var(
            $wpdb->prepare("SHOW TABLES LIKE %s", $table_name)
        );
        if (!$table_exists) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table_name is built from $wpdb->prefix
        $rows = $wpdb->get_results( "SELECT id, setting FROM `{$table_name}`" );
        if (empty($rows)) {
            return 0;
        }

        $repaired = 0;
        foreach ($rows as $row) {
            $raw = $row->setting;

            $cleaned = self::clean_raw_json_efb($raw);

            if (json_decode($cleaned) !== null) {

                if ($cleaned !== $raw) {
                    $cleanJson = json_encode(json_decode($cleaned), JSON_UNESCAPED_UNICODE);
                    $wpdb->update($table_name, ['setting' => $cleanJson], ['id' => $row->id, 'setting' => $raw], ['%s'], ['%d', '%s']);
                    $repaired++;
                }
                continue;
            }

            $clean = $cleaned;
            $max_attempts = 5;
            for ($i = 0; $i < $max_attempts; $i++) {
                $clean = stripslashes($clean);
                if (json_decode($clean) !== null) {
                    break;
                }
            }

            $decoded = json_decode($clean);
            if ($decoded === null) {
                continue;
            }

            $cleanJson = json_encode($decoded, JSON_UNESCAPED_UNICODE);

            $wpdb->update(
                $table_name,
                ['setting' => $cleanJson],
                ['id' => $row->id, 'setting' => $row->setting],
                ['%s'],
                ['%d', '%s']
            );
            $repaired++;
        }

        if ($repaired > 0) {
            delete_option('emsfb_settings');
            delete_transient('emsfb_settings_transient');
            wp_cache_delete('settings:decoded', 'emsfb');
            wp_cache_delete('settings:pub', 'emsfb');
            wp_cache_delete('settings:raw', 'emsfb');
            wp_cache_delete('emsfb_settings', 'emsfb');
            self::get_setting_Emsfb('_clear_cache');
        }

        return $repaired;
    }

    private static function clean_raw_json_efb($raw) {
        if (empty($raw) || !is_string($raw)) {
            return '';
        }

        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
            $raw = substr($raw, 3);
        }

        $raw = trim($raw);
        $raw = emsfb_json_normalize_efb($raw);
        // Invisible characters and HTML entities inside valid JSON values are
        // data (including Persian joining characters), not broken encoding.
        if (json_decode($raw) === null && json_last_error() !== JSON_ERROR_NONE) {
            $raw = str_replace("\0", '', $raw);
            $raw = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}\x{2060}]/u', '', $raw);
            if (function_exists('mb_convert_encoding')) {
                $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-8');
            }
        }

        if (json_decode($raw) === null && (strpos($raw, '&quot;') !== false || strpos($raw, '&#34;') !== false)) {
            $candidate = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (json_decode($candidate) !== null) {
                $raw = $candidate;
            }
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded[0]) && in_array($decoded[0], ['{', '['], true) && count($decoded) > 20) {
            $keys = array_keys($decoded);
            $is_char_map = true;
            $expected = 0;
            foreach ($keys as $key) {
                if (!is_int($key) || $key !== $expected || !is_string($decoded[$key]) || strlen($decoded[$key]) > 8) {
                    $is_char_map = false;
                    break;
                }
                $expected++;
            }
            if ($is_char_map) {
                $candidate = implode('', $decoded);
                $candidate_decoded = json_decode($candidate);
                if (is_object($candidate_decoded) || is_array($candidate_decoded)) {
                    $raw = $candidate;
                }
            }
        }

        $raw = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $raw);

        return $raw;
    }

    /**
     * Return the sample template used for a brand-new installation.
     *
     * The email builder can generate this template in the browser, but a
     * settings save must also be valid before an administrator opens that tab.
     * Keep the builder data with the HTML fallback so both the editor and the
     * server-side email renderer use the same Professional template.
     *
     * @return string
     */
    /**
     * Rewrite double-quoted HTML attributes as single-quoted ones (apostrophes inside
     * become &#39;) and turn any remaining double quote into an apostrophe.
     *
     * The settings row is JSON, and readers shipped before 4.3.1 (add-ons, and 4.3.0
     * itself after a rollback) decode it with json_decode(str_replace('\\', '', $raw)),
     * which fails as soon as a value contains an escaped double quote.
     *
     * @param string $html Email template HTML.
     * @return string
     */
    public static function normalize_email_template_quotes_efb($html) {
        if (!is_string($html) || $html === '' || strpos($html, '"') === false) {
            return $html;
        }
        $normalized = preg_replace_callback('/(\s[\w:.-]+)\s*=\s*"([^"]*)"/', static function ($m) {
            return $m[1] . "='" . str_replace("'", '&#39;', $m[2]) . "'";
        }, $html);
        if (!is_string($normalized)) {
            $normalized = $html;
        }
        return str_replace('"', "'", $normalized);
    }

    /**
     * QA1-023: this plugin's address in a template (plain, @efb@-encoded or URL-encoded, any host) → {efb_plugin_url}.
     * QA g1-4: also the JSON-escaped forms of the designer's data (http:\/\/… and, URL-encoded, http%3A%5C%2F%5C%2F…), which
     * kept the old host after a domain change. An encoded address never runs past its own quote (%22 / %27).
     */
    public static function email_template_placeholder_efb($t) {
        $enc = '(?:(?!%22|%27)[^"\'\s<>])*?';
        return preg_replace(array('#https?:(?:@efb@)+[^"\'\s<>]*?@efb@plugins@efb@easy-form-builder@efb@#', '#https?://[^"\'\s<>]*?/plugins/easy-form-builder/#', '#https?:\\\\/\\\\/[^"\'\s<>]*?\\\\/plugins\\\\/easy-form-builder\\\\/#', '#https?%3A%2F%2F' . $enc . '%2Fplugins%2Feasy-form-builder%2F#i', '#https?%3A%5C%2F%5C%2F' . $enc . '%5C%2Fplugins%5C%2Feasy-form-builder%5C%2F#i'), array('{efb_plugin_url}', '{efb_plugin_url}', '{efb_plugin_url}', '%7Befb_plugin_url%7D', '%7Befb_plugin_url%7D'), (string) $t);
    }

    /**
     * QA1-023, rollback-safe: this plugin's address of any host, and the {efb_plugin_url} placeholder, become this site's
     * address in the same encoding (the settings' @efb@ form, plain, URL-encoded). What 4.3.1 reads works after a rollback.
     */
    public static function email_template_absolute_efb($t) {
        if (!defined('EMSFB_PLUGIN_URL')) return self::email_template_placeholder_efb($t);
        $u = (string) EMSFB_PLUGIN_URL;
        $enc = str_replace('/', '@efb@', $u);
        $t = self::email_template_placeholder_efb($t);
        return str_replace(array('%7Befb_plugin_url%7D', '{efb_plugin_url}'), array(rawurlencode($u), strpos($t, '@efb@') !== false ? $enc : $u), $t);
    }

    public static function get_default_email_template_efb() {
        $direction = function_exists('is_rtl') && is_rtl() ? 'rtl' : 'ltr';
        $message_align = $direction === 'rtl' ? 'right' : 'left'; // the plain HTML copy; the designer data says "start" (QA g1-5)
        // QA1-023: the plugin's address as a placeholder, resolved when the e-mail is sent or the template drawn (a stored
        // absolute address kept the old host after a site move).
        // Stored as this site's address (4.3.1 reads it after a rollback); the sender maps an old host to this one.
        $logo_url = (defined('EMSFB_PLUGIN_URL') ? EMSFB_PLUGIN_URL : '{efb_plugin_url}') . 'public/assets/images/email_template1.png';
        $disclaimer = function_exists('__')
            ? __('This email was sent automatically. Please do not reply directly.', 'easy-form-builder')
            : 'This email was sent automatically. Please do not reply directly.';

        $builder_data = [
            'blocks' => [
                [
                    'id' => 'efb-default-header',
                    'type' => 'header',
                    'data' => [
                        'bgColor' => '#667eea',
                        'padding' => '40px 30px 30px 30px',
                        'align' => 'center',
                    ],
                    'children' => [
                        [
                            'id' => 'efb-default-logo',
                            'type' => 'logo',
                            'data' => [
                                'src' => $logo_url,
                                'alt' => 'Easy Form Builder',
                                'width' => '120',
                                'align' => 'center',
                            ],
                        ],
                        [
                            'id' => 'efb-default-title',
                            'type' => 'title',
                            'data' => [
                                'text' => 'shortcode_title',
                                'color' => '#ffffff',
                                'fontSize' => '28',
                                'fontWeight' => '600',
                                'align' => 'center',
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'efb-default-message',
                    'type' => 'message',
                    'data' => [
                        'padding' => '40px 30px',
                        'bgColor' => '#ffffff',
                        'color' => '#333333',
                        'fontSize' => '16',
                        'align' => 'start', // QA g1-5: the start side of the e-mail's own direction
                    ],
                ],
                [
                    'id' => 'efb-default-spacer',
                    'type' => 'spacer',
                    'data' => [
                        'height' => '20',
                        'bgColor' => '#ffffff',
                    ],
                ],
                [
                    'id' => 'efb-default-footer',
                    'type' => 'footer',
                    'data' => [
                        'text' => 'shortcode_website_name | shortcode_admin_email',
                        'color' => '#6b7280',
                        'fontSize' => '14',
                        'align' => 'center',
                        'bgColor' => '#f8f9fa',
                        'padding' => '30px',
                    ],
                ],
                [
                    'id' => 'efb-default-disclaimer',
                    'type' => 'text',
                    'data' => [
                        'text' => $disclaimer,
                        'color' => '#64748b',
                        'fontSize' => '12',
                        'align' => 'center',
                        'padding' => '15px 25px',
                    ],
                ],
            ],
            'globalSettings' => [
                'bgColor' => '#f8f9fa',
                'contentBgColor' => '#ffffff',
                'contentWidth' => '600',
                'borderRadius' => '8',
                'fontFamily' => "'Segoe UI', Tahoma, Geneva, Verdana, Arial, sans-serif",
                'direction' => 'auto', // QA g1-5: the e-mail's language decides (a stored ltr made fa_IR mails left-to-right)
                'btnBgColor' => '#202a8d',
                'btnTextColor' => '#ffffff',
            ],
        ];

        $builder_json = function_exists('wp_json_encode')
            ? wp_json_encode($builder_data, JSON_UNESCAPED_UNICODE)
            : json_encode($builder_data, JSON_UNESCAPED_UNICODE);
        if (!is_string($builder_json) || $builder_json === '') {
            $builder_json = '{"blocks":[{"type":"message","data":{}}]}';
        }

        $safe_logo_url = $logo_url;
        $safe_disclaimer = function_exists('esc_html')
            ? esc_html($disclaimer)
            : htmlspecialchars($disclaimer, ENT_QUOTES, 'UTF-8');

        $html = '<!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml" dir="' . $direction . '"><head>'
            . '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />'
            . '<meta name="viewport" content="width=device-width, initial-scale=1.0" />'
            . '</head><body style="margin:0;padding:0;background-color:#f8f9fa;">'
            . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td align="center" style="padding:20px 0;">'
            . '<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="max-width:600px;background:#ffffff;border-radius:8px;overflow:hidden;">'
            . '<tr><td align="center" style="padding:40px 30px 30px;background:#667eea;">'
            . '<img src="' . $safe_logo_url . '" alt="Easy Form Builder" width="120" style="display:block;width:120px;height:auto;margin:0 auto 20px;border:0;" />'
            . '<h1 style="margin:0;color:#ffffff;font:600 28px/1.3 Arial,sans-serif;text-align:center;">shortcode_title</h1>'
            . '</td></tr><tr><td style="padding:40px 30px;color:#333333;font:16px/1.6 Arial,sans-serif;text-align:' . $message_align . ';">shortcode_message</td></tr>'
            . '<tr><td style="padding:30px;background:#f8f9fa;color:#6b7280;font:14px/1.5 Arial,sans-serif;text-align:center;">shortcode_website_name | shortcode_admin_email</td></tr>'
            . '<tr><td style="padding:15px 25px;color:#64748b;font:12px/1.6 Arial,sans-serif;text-align:center;">' . $safe_disclaimer . '</td></tr>'
            . '</table></td></tr></table></body></html>';

        return self::normalize_email_template_quotes_efb($html . "\n<!-- EFBDATA:" . rawurlencode($builder_json) . ' -->');
    }

    public static function get_default_settings_efb() {
        $defaults = new \stdClass();
        $defaults->activeCode        = '';
        $defaults->siteKey           = '';
        $defaults->secretKey         = '';
        $defaults->emailSupporter    = get_option('admin_email', '');
        $defaults->apiKeyMap         = '';
        $defaults->smtp              = true;
        $defaults->weeklyEmailReport = true;
        $defaults->emailStatsReport  = true;
        $defaults->text              = '';
        $defaults->bootstrap         = '';
        $defaults->emailTemp         = self::get_default_email_template_efb();
        $defaults->emailBtnBgColor   = '#202a8d';
        $defaults->emailBtnTextColor = '#ffffff';
        $defaults->paypalPKey        = '';
        $defaults->paypalSKey        = '';
        $defaults->stripePKey        = '';
        $defaults->stripeSKey        = '';
        $defaults->payToken          = '';
        $defaults->act_local_efb     = '';
        $defaults->scaptcha          = '';
        $defaults->shield_silent_captcha = '';
        // F12: a fresh install has the hidden trap field and a 3-second minimum (both "save as spam"); a site
        // updated from 4.3.1 has none of these keys and keeps its behaviour until the owner turns them on.
        $defaults->spam_honeypot       = '1';
        $defaults->spam_min_time       = '3';
        $defaults->spam_require_js     = '';
        $defaults->spam_action         = 'spam';
        $defaults->spam_akismet        = '';
        $defaults->spam_disallowed_keys = '';
        $defaults->spam_retention_days = '30';
        $defaults->captcha_provider    = 'recaptcha_v2';
        $defaults->rc3Threshold        = '0.5';
        $defaults->rc3_low_action      = 'spam';
        $defaults->activeDlBtn       = true;
        $defaults->dsupfile          = true;
        $defaults->sms_config        = 'null';
        $defaults->AdnSPF            = '0';
        $defaults->AdnOF             = '0';
        $defaults->AdnPPF            = '0';
        $defaults->AdnATC            = '0';
        $defaults->AdnSS             = '0';
        $defaults->AdnCPF            = '0';
        $defaults->AdnESZ            = '0';
        $defaults->AdnSE             = '0';
        $defaults->AdnWHS            = '0';
        $defaults->AdnPAP            = '0';
        $defaults->AdnWSP            = '0';
        $defaults->AdnSMF            = '0';
        $defaults->AdnPLF            = '0';
        $defaults->AdnMSF            = '0';
        $defaults->AdnBEF            = '0';
        $defaults->AdnPDP            = '0';
        $defaults->AdnADP            = '0';
        $defaults->AdnGoS            = '0';
        $defaults->AdnTLG            = '0';
        $defaults->AdnATF            = '0';
        $defaults->AdnHSH            = '0';
        $defaults->phnNo             = '';
        $defaults->femail            = '';
        $defaults->email_key         = '';
        // F13: privacy and retention. Defaults keep today's behaviour (IP stored, nothing deleted).
        $defaults->prv_ip_mode           = 'store';
        $defaults->prv_days              = '0';
        $defaults->prv_action            = 'delete';
        $defaults->prv_files             = '1';
        $defaults->prv_erase_mode        = 'delete';
        $defaults->prv_nostore_file_days = '30';
        // LIFE-01 (owner decision 5): deleting the plugin keeps the data unless this is '1' (uninstall.php).
        $defaults->prv_delete_on_uninstall = '';
        $defaults->adminSN           = '1';
        $defaults->osLocationPicker  = '';
        $defaults->sessionDuration   = '5';
        $defaults->trackCodeStyle    = 'date_en_mix';
        $defaults->respPrimary       = '#3644d2';
        $defaults->respPrimaryDark   = '#202a8d';
        $defaults->respAccent        = '#ffc107';
        $defaults->respText          = '#1a1a2e';
        $defaults->respTextMuted     = '#657096';
        $defaults->respBgCard        = '#ffffff';
        $defaults->respBgMeta        = '#f6f7fb';
        $defaults->respBgTrack       = '#ffffff';
        $defaults->respBgResp        = '#f8f9fd';
        $defaults->respBgEditor      = '#ffffff';
        $defaults->respEditorText    = '#1a1a2e';
        $defaults->respEditorPh      = '#a0aec0';
        $defaults->respBtnText       = '#ffffff';
        $defaults->respFontFamily    = 'inherit';
        $defaults->respFontSize      = '0.9rem';
        $defaults->respCustomFont    = '';
        /* Admin-side bookkeeping for the Colors & Fonts dialog: which preset
           the stored palette came from, and the single colour the Brand
           preset derives its primary and primary-dark from. Deliberately
           absent from the 'pub' payload - the public response box reads the
           thirteen colours, never how they were chosen. */
        $defaults->respPreset        = 'light';
        $defaults->respBrandColor    = '#0f766e';
        $defaults->efb_version       = defined('EMSFB_PLUGIN_VERSION') ? EMSFB_PLUGIN_VERSION : '4.0.0';
        return $defaults;
    }

    public static function get_locale_script_chars_efb() {
        static $by_locale = array(); // per language: a switch_to_locale() (L10N-1) gets its own
        $loc_key = get_locale();
        if (array_key_exists($loc_key, $by_locale)) return $by_locale[$loc_key];

        $lang_full  = strtok(get_locale(), '_');
        $lang_short = substr($lang_full, 0, 2);

        $map = [
            // ── Arabic script ──
            'ar'  => [[[0x0627,0x063A],[0x0641,0x064A]], 0x0660],
            'fa'  => [[[0x0622,0x0622],[0x0627,0x0628],[0x067E,0x067E],[0x062A,0x062C],[0x0686,0x0686],[0x062D,0x0632],[0x0698,0x0698],[0x0633,0x063A],[0x0641,0x0642],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x0644,0x0648],[0x06CC,0x06CC]], 0x06F0],
            'ur'  => [[[0x0627,0x063A],[0x0641,0x064A],[0x067E,0x067E],[0x0686,0x0686],[0x0698,0x0698],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x06CC,0x06CC]], 0x0660],
            'ps'  => [[[0x0627,0x063A],[0x0641,0x064A],[0x067E,0x067E],[0x0686,0x0686],[0x0693,0x0693],[0x0698,0x0698],[0x069A,0x069A],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x06BC,0x06BC],[0x06CC,0x06CC],[0x06D0,0x06D0]], 0x06F0],
            'sd'  => [[[0x0627,0x063A],[0x0641,0x064A],[0x067E,0x067E],[0x0686,0x0686],[0x0698,0x0698],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x06CC,0x06CC]], 0x0660],
            'ug'  => [[[0x0627,0x0628],[0x067E,0x067E],[0x062A,0x062C],[0x0686,0x0686],[0x062E,0x0632],[0x0698,0x0698],[0x0633,0x063A],[0x0641,0x0642],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x0644,0x0648],[0x06CB,0x06CC],[0x06D0,0x06D0],[0x06D5,0x06D5]], 0x0660],
            'ckb' => [[[0x0627,0x063A],[0x0641,0x064A],[0x067E,0x067E],[0x0686,0x0686],[0x0698,0x0698],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x06CC,0x06CC]], 0x0660],
            'azb' => [[[0x0627,0x063A],[0x0641,0x064A],[0x067E,0x067E],[0x0686,0x0686],[0x0698,0x0698],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x06CC,0x06CC]], 0x06F0],
            'haz' => [[[0x0622,0x0622],[0x0627,0x0628],[0x067E,0x067E],[0x062A,0x062C],[0x0686,0x0686],[0x062D,0x0632],[0x0698,0x0698],[0x0633,0x063A],[0x0641,0x0642],[0x06A9,0x06A9],[0x06AF,0x06AF],[0x0644,0x0648],[0x06CC,0x06CC]], 0x06F0],

            // ── Devanagari script ──
            'hi'  => [[[0x0915,0x0939]], 0x0966],
            'mr'  => [[[0x0915,0x0939]], 0x0966],
            'ne'  => [[[0x0915,0x0939]], 0x0966],
            'sa'  => [[[0x0915,0x0939]], 0x0966],
            'bho' => [[[0x0915,0x0939]], 0x0966],
            'mai' => [[[0x0915,0x0939]], 0x0966],
            'doi' => [[[0x0915,0x0939]], 0x0966],

            // ── Bengali script ──
            'bn'  => [[[0x0995,0x09B9]], 0x09E6],
            'as'  => [[[0x0995,0x09B9]], 0x09E6],

            // ── Gurmukhi ──
            'pa'  => [[[0x0A15,0x0A39]], 0x0A66],

            // ── Gujarati ──
            'gu'  => [[[0x0A95,0x0AB9]], 0x0AE6],

            // ── Odia (Oriya) ──
            'or'  => [[[0x0B15,0x0B39]], 0x0B66],
            'ory' => [[[0x0B15,0x0B39]], 0x0B66],

            // ── Tamil ──
            'ta'  => [[[0x0B95,0x0BB9]], 0x0BE6],

            // ── Telugu ──
            'te'  => [[[0x0C15,0x0C39]], 0x0C66],

            // ── Kannada ──
            'kn'  => [[[0x0C95,0x0CB9]], 0x0CE6],

            // ── Malayalam ──
            'ml'  => [[[0x0D15,0x0D39]], 0x0D66],

            // ── Sinhala ──
            'si'  => [[[0x0D9A,0x0DC6]], 0x0DE6],

            // ── Thai ──
            'th'  => [[[0x0E01,0x0E2E]], 0x0E50],

            // ── Lao ──
            'lo'  => [[[0x0E81,0x0EAE]], 0x0ED0],

            // ── Myanmar (Burmese) ──
            'my'  => [[[0x1000,0x1021]], 0x1040],

            // ── Khmer ──
            'km'  => [[[0x1780,0x17A2]], 0x17E0],

            // ── Tibetan ──
            'bo'  => [[[0x0F40,0x0F69]], 0x0F20],

            // ── Georgian ──
            'ka'  => [[[0x10D0,0x10F0]], null],

            // ── Armenian ──
            'hy'  => [[[0x0531,0x0556]], null],

            // ── Greek ──
            'el'  => [[[0x0391,0x03A9],[0x03B1,0x03C9]], null],

            // ── Cyrillic ──
            'ru'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'uk'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'bg'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'sr'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'be'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'mk'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'kk'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'ky'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'mn'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'tg'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'tt'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'ba'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'ce'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'cv'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],
            'os'  => [[[0x0410,0x042F],[0x0430,0x044F]], null],

            // ── Hebrew ──
            'he'  => [[[0x05D0,0x05EA]], null],
            'yi'  => [[[0x05D0,0x05EA]], null],

            // ── CJK ──
            'ja'  => [[[0x30A2,0x30F3]], null],
            'ko'  => [[[0x3131,0x314E]], null],
            'zh'  => [[[0x4E00,0x4E4F]], null],

            // ── Ethiopic ──
            'am'  => [[[0x1200,0x1248]], null],
            'ti'  => [[[0x1200,0x1248]], null],

            // ── Thaana (Dhivehi) ──
            'dv'  => [[[0x0780,0x07A5]], null],

            // ── Cherokee ──
            'chr' => [[[0x13A0,0x13F4]], null],
        ];

        $lang = isset($map[$lang_full]) ? $lang_full : (isset($map[$lang_short]) ? $lang_short : null);
        if ($lang === null) {
            $by_locale[$loc_key] = false;
            return false;
        }

        $info = $map[$lang];
        $alpha = [];
        foreach ($info[0] as $range) {
            for ($i = $range[0]; $i <= $range[1]; $i++) {
                $ch = self::utf8_chr_efb($i);
                if ($ch !== '') $alpha[] = $ch;
            }
        }

        $digits = null;
        if ($info[1] !== null) {
            $digits = [];
            for ($i = 0; $i <= 9; $i++) {
                $digits[$i] = self::utf8_chr_efb($info[1] + $i);
            }
        }

        $by_locale[$loc_key] = ['alpha' => $alpha, 'digits' => $digits];
        return $by_locale[$loc_key];
    }

    /** UTF-8 bytes of a code point ('' if none). COMP-01: mb_chr() needs mbstring, polyfilled only from WP 7.1. */
    public static function utf8_chr_efb($cp): string {
        $cp = (int) $cp;
        if ($cp < 0 || $cp > 0x10FFFF || ($cp >= 0xD800 && $cp <= 0xDFFF)) return '';
        if ($cp < 0x80) return chr($cp);
        if ($cp < 0x800) return chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F));
        if ($cp < 0x10000) return chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
        return chr(0xF0 | ($cp >> 18)) . chr(0x80 | (($cp >> 12) & 0x3F)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
    }

    public function plugin_update_completed_efb($upgrader_object, $options) {

        if ($options['action'] !== 'update' || $options['type'] !== 'plugin') {
            return;
        }

        $our_plugin = plugin_basename(EMSFB_PLUGIN_FILE);

        if (isset($options['plugins'])) {
            foreach ($options['plugins'] as $plugin) {
                if ($plugin === $our_plugin) {

                    $this->run_upgrade_tasks_efb(
                        get_option('emsfb_version', '0.0.0'),
                        EMSFB_PLUGIN_VERSION
                    );
                    break;
                }
            }
        }
    }

    /**
     * Stable AJAX entry point for the add-on recovery card.
     *
     * @return void
     */
    public function ajax_recover_addons_efb(): void {
        self::get_efbFunction()->ajax_recover_addons_efb();
    }

    /** QA r13 A1: AJAX entry point of "Continue without them for now" (efbFunction::ajax_skip_addon_recovery_efb()). */
    public function ajax_skip_addon_recovery_efb(): void {
        self::get_efbFunction()->ajax_skip_addon_recovery_efb();
    }

}
