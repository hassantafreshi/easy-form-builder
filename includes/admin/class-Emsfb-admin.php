<?php
namespace Emsfb;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Admin {

    public $ip;
    public $plugin_version;
    public $id_;
    protected $db;
    private $form_cache = [];

    public function __construct() {
        $this->init_hooks();
        global $wpdb;
        $this->db = $wpdb;
    }

    private function init_hooks() {
        if (!function_exists('wp_get_current_user')) {
            include(ABSPATH . "wp-includes/pluggable.php");
        }
        if (is_admin()) {
            // A network-activated plugin loads before WordPress defines its cookie
            // constants, so is_super_admin() here was a fatal error (AUTH_COOKIE) on
            // every multisite admin request. Grant the capabilities once the user exists.
            if (did_action('init')) {
                $this->maybe_add_cap_efb();
            } else {
                add_action('init', [$this, 'maybe_add_cap_efb'], 1);
            }
        }
        add_action('admin_enqueue_scripts', [$this, 'admin_assets']);
        add_action('admin_menu', [$this, 'admin_menu']);
        $this->ip = $this->get_ip_address();
        if (is_admin()) {
            if (!function_exists('get_plugin_data')) {
                require_once(ABSPATH . 'wp-admin/includes/plugin.php');
            }
            add_action('wp_ajax_remove_id_Emsfb', [$this, 'delete_form_id_public']);
            add_action('wp_ajax_remove_message_id_Emsfb', [$this, 'delete_message_id_public']);
            add_action('wp_ajax_get_form_id_Emsfb', [$this, 'get_form_id_Emsfb']);
            add_action('wp_ajax_get_messages_id_Emsfb', [$this, 'get_messages_id_Emsfb']);
            add_action('wp_ajax_efb_esign_image', [$this, 'esign_image_efb']);
            add_action('wp_ajax_get_all_response_id_Emsfb', [$this, 'get_all_response_id_Emsfb']);
            add_action('wp_ajax_update_form_Emsfb', [$this, 'update_form_id_Emsfb']);
            add_action('wp_ajax_update_message_state_Emsfb', [$this, 'update_message_state_Emsfb']);
            add_action('wp_ajax_set_replyMessage_id_Emsfb', [$this, 'set_replyMessage_id_Emsfb']);
            add_action('wp_ajax_set_settings_Emsfb', [$this, 'set_settings_Emsfb']);
            add_action('wp_ajax_get_track_id_Emsfb', [$this, 'get_ajax_track_admin']);
            add_action('wp_ajax_clear_garbeg_Emsfb', [$this, 'clear_garbeg_admin']);
            add_action('wp_ajax_check_email_server_efb', [$this, 'check_email_server_admin']);
            add_action('wp_ajax_efb_save_onboarding_email', [$this, 'efb_save_onboarding_email']);
            add_action('wp_ajax_efb_complete_onboarding', [$this, 'efb_complete_onboarding']);
            add_action('wp_ajax_efb_dismiss_onboarding', [$this, 'efb_dismiss_onboarding']);
            add_action('wp_ajax_efb_confirm_email_sending', [$this, 'efb_confirm_email_sending']);
            add_action('wp_ajax_add_addons_Emsfb', [$this, 'add_addons_Emsfb']);
            add_action('wp_ajax_remove_addons_Emsfb', [$this, 'remove_addons_Emsfb']);
            add_action('wp_ajax_update_file_Emsfb', array( $this,'file_upload_public'));
            add_action('wp_ajax_send_sms_pnl_efb', [$this, 'send_sms_admin_Emsfb']);
            add_action('wp_ajax_dup_efb', [$this, 'fun_duplicate_Emsfb']);
            add_action('efb_loading_card', [$this, 'loading_card_efb']);
            add_action('wp_ajax_remove_messages_Emsfb', [$this, 'delete_messages_Emsfb']);
            add_action('wp_ajax_read_list_Emsfb', [$this, 'read_list_Emsfb']);
            add_action('wp_ajax_heartbeat_Emsfb' , [$this, 'heartbeat_Emsfb'] );
            add_action('wp_ajax_report_problem_Emsfb' , [$this, 'report_problem_Emsfb'] );
            add_action('wp_ajax_efb_save_plan_selection', [$this, 'efb_save_plan_selection']);
            add_action('wp_ajax_efb_masks_catalog_Emsfb', [$this, 'masks_catalog_Emsfb']);

            add_action('create_temporary_links_table_Emsfb' , [$this , 'create_temporary_links_table_Emsfb']);

            add_action('admin_notices', [$this, 'admin_notices_efb']);

        }
    }
    /**
     * Capabilities granted to the built-in Administrator role.
     *
     * @return array
     */
    public static function get_administrator_capabilities_efb() {
        return array(
            'Emsfb',
            'Emsfb_create',
            'Emsfb_panel',
            'Emsfb_addon',
            'Emsfb_autofill_efb',
            'Emsfb_autofill_api_efb',
            'Emsfb_human_shield_efb',
        );
    }

    public function maybe_add_cap_efb() {
        // On Multisite the Administrator role is stored per site. Waiting for a
        // super admin left every sub-site administrator with "Sorry, you are not
        // allowed to access this page" on all Easy Form Builder screens until a
        // super admin happened to open that site's dashboard, so a site's own
        // administrator may grant it too.
        if (is_super_admin() || (is_multisite() && current_user_can('manage_options'))) {
            $this->add_cap();
        }
    }

    public function add_cap() {
        $role = get_role('administrator');
        if (!$role) {
            return;
        }
        $capabilities = self::get_administrator_capabilities_efb();
        if(is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/smssended")) {
            $capabilities[] = 'Emsfb_sms_efb';
        }
        // WP_Role::add_cap() rewrites the roles option on every call, and this
        // runs on every admin request: only write what is actually missing.
        foreach ($capabilities as $capability) {
            if (!$role->has_cap($capability)) {
                $role->add_cap($capability);
            }
        }
    }

    public function admin_assets($hook) {
        global $current_screen;
        $hook = $hook ? $hook : http_build_query($_GET);
        $package_type_efb = (int) get_option('emsfb_pro' ,2);
        if (strpos($hook, 'Emsfb') !== false && is_admin()) {

                    wp_register_style('Emsfb-admin', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/admin-efb.css', true,EMSFB_PLUGIN_VERSION );
                    wp_enqueue_style('Emsfb-admin');
                    // The plugin's own screens use Roboto, in every language. The
                    // front end has no such rule: a form takes the theme's font.
                    wp_add_inline_style('Emsfb-admin', ".efb {font-family: 'Roboto', sans-serif !important;}");

            if (is_rtl()) {
                wp_register_style('Emsfb-css-rtl', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/admin-rtl-efb.css', true,EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/admin-rtl-efb.css') );
                wp_enqueue_style('Emsfb-css-rtl');
            }
            wp_register_style('Emsfb-style-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/style-efb.css',true,EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('Emsfb-style-css');
            /* The steps and progress styles, whole. The builder has to be able to
             * draw any of them, so unlike the front end - which inlines only the
             * chunks a form actually uses - wp-admin takes the file as it is.
             * After style-efb.css, because it overrides the classic step rules
             * that live there. */
            wp_register_style('efb-steps-progress-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/steps-progress-efb.css', array('Emsfb-style-css'), EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('efb-steps-progress-css');
            wp_register_style('Emsfb-responsive-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/min-1200-style.css',true,EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('Emsfb-responsive-css');
            wp_register_style('Emsfb-bootstrap', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap.min-efb.css',true, EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/bootstrap.min-efb.css'));
            wp_enqueue_style('Emsfb-bootstrap');
            wp_register_style('Emsfb-bootstrap-icons-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap-icons-efb.css',true,EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('Emsfb-bootstrap-icons-css');
            wp_register_style('Emsfb-bootstrap-select-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap-select-efb.css',true,EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('Emsfb-bootstrap-select-css');
            wp_register_style('Emsfb-response-viewer-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/response-viewer-efb.css',true,EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('Emsfb-response-viewer-css');
            // The dialog design system, last of the stylesheets on purpose.
            // admin-rtl-efb.css is registered before bootstrap.min-efb.css, so
            // anything enqueued earlier than this loses to bootstrap's own
            // .modal rules; registering it here is what lets it restyle
            // #settingModalEfb without an !important on every declaration.
            wp_register_style('efb-modal-system', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/modal-system-efb.css', true, EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('efb-modal-system');
            // The Colors & Fonts dialog reshapes the shared shell into a wide
            // two-pane editor, so it has to win against the shell's own rules
            // in modal-system-efb.css - hence after it, not before.
            wp_register_style('efb-response-colors-modal', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/response-colors-modal-efb.css', array('efb-modal-system'), EMSFB_PLUGIN_VERSION);
            wp_enqueue_style('efb-response-colors-modal');
            // The email server test draws the same panel in two places - the
            // settings modal and the setup wizard - so its look and its markup
            // both live in one pair of files, loaded wherever either can run.
            // Versioned by file time, like core-efb.js: the view model in
            // list_form-efb.js (file-time versioned) and this renderer must
            // always be from the same build, or a cached renderer silently
            // drops the blocks a newer view model adds.
            $email_test_asset_version = function ($relative_path) {
                $path = EMSFB_PLUGIN_DIRECTORY . ltrim($relative_path, '/');
                return is_readable($path) ? (string) filemtime($path) : EMSFB_PLUGIN_VERSION;
            };
            wp_register_style('efb-email-test', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/email-test-efb.css', array('efb-modal-system'), $email_test_asset_version('includes/admin/assets/css/email-test-efb.css'));
            wp_enqueue_style('efb-email-test');
            wp_enqueue_script('efb-email-test-ui', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/email-test-ui-efb.js', array(), $email_test_asset_version('includes/admin/assets/js/email-test-ui-efb.js'), true);
            $this->check_and_enqueue_font_roboto_Emsfb();
            wp_enqueue_style('wp-pointer');
            wp_enqueue_script('wp-pointer');
            $lang = get_locale();
            if (strlen($lang) > 0) {$lang = explode('_', $lang)[0];}
                wp_enqueue_script('efb-bootstrap-min-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/bootstrap.min-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION);
                 wp_enqueue_script('efb-bootstrap-bundle-min-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/bootstrap.bundle.min-efb.js', array( 'jquery' ), EMSFB_PLUGIN_VERSION);
                wp_enqueue_script('efb-bootstrap-icon-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/bootstrap-icon-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION);
                $efb_main_js_path = EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/new-efb.js';
                $efb_main_js_version = is_readable($efb_main_js_path) ? (string) filemtime($efb_main_js_path) : EMSFB_PLUGIN_VERSION;
                $efb_response_viewer_js_path = EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/response-viewer-efb.js';
                $efb_response_viewer_js_version = is_readable($efb_response_viewer_js_path) ? (string) filemtime($efb_response_viewer_js_path) : EMSFB_PLUGIN_VERSION;
                wp_enqueue_script('efb-main-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/new-efb.js', array('jquery'), $efb_main_js_version);
                /* The steps runtime and its markup builders. The builders are
                 * wp-admin only - on the front end the markup arrives from PHP -
                 * and the runtime is the same file the front end inlines, loaded
                 * here as a file because the builder needs it on every screen. */
                wp_enqueue_script('efb-steps-progress-runtime', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/steps-progress-runtime-efb.js', array('efb-main-js'), EMSFB_PLUGIN_VERSION);
                wp_enqueue_script('efb-steps-progress-builder', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/steps-progress-builder-efb.js', array('efb-steps-progress-runtime'), EMSFB_PLUGIN_VERSION);
                /* F19: step backgrounds - the panel, the canvas paint and the preview CSS (the
                 * front end needs no script: its CSS comes from PHP). */
                $efb_step_bg_js_path = EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/step-bg-efb.js';
                wp_enqueue_script('efb-step-bg', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/step-bg-efb.js', array('efb-main-js'), is_readable($efb_step_bg_js_path) ? EMSFB_PLUGIN_VERSION . '.' . filemtime($efb_step_bg_js_path) : EMSFB_PLUGIN_VERSION);
                /* PAY00: the payment field (core twin, canvas, settings panel) and its style. */
                if (class_exists('\\Emsfb\\Payments\\Registry') && \Emsfb\Payments\Registry::all()) {
                    $efb_pay_ver = function ($rel) { $p = EMSFB_PLUGIN_DIRECTORY . $rel; return EMSFB_PLUGIN_VERSION . '.' . (is_readable($p) ? filemtime($p) : '0'); };
                    wp_enqueue_style('efb-payment-field', EMSFB_PLUGIN_URL . 'public/assets/css/payment-field-efb.css', array(), $efb_pay_ver('public/assets/css/payment-field-efb.css'));
                    wp_enqueue_script('efb-payment-core', EMSFB_PLUGIN_URL . 'public/assets/js/payment-core-efb.js', array(), $efb_pay_ver('public/assets/js/payment-core-efb.js'));
                    wp_enqueue_script('efb-payment-field-builder', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/payment-field-efb.js', array('efb-payment-core', 'efb-main-js'), $efb_pay_ver('includes/admin/assets/js/payment-field-efb.js'));
                }
                wp_enqueue_script('efb-response-viewer-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/response-viewer-efb.js', array('efb-main-js', 'jquery'), $efb_response_viewer_js_version);
        }
    }

    public function admin_menu() {
        $noti_count = current_user_can('Emsfb') ? $this->get_not_read_message(true) : 0;
        $icon       = EMSFB_PLUGIN_URL . '/includes/admin/assets/image/logo-gray.png';
        add_menu_page(
            esc_html__('Panel', 'easy-form-builder'),
            $noti_count ? sprintf(esc_html__('Easy Form Builder', 'easy-form-builder') . ' <span id="efbCountM" class="efb awaiting-mod">%d</span>', $noti_count) : esc_html__('Easy Form Builder', 'easy-form-builder'),
            'Emsfb',
            'Emsfb',
            '',
            '' . $icon . ''
        );
        add_submenu_page('Emsfb', esc_html__('Panel', 'easy-form-builder'), esc_html__('Panel', 'easy-form-builder'), 'Emsfb', 'Emsfb', [$this, 'panel_callback']);
    }

    public function panel_callback() {
        include_once EMSFB_PLUGIN_DIRECTORY . "/includes/admin/class-Emsfb-panel.php";
        $list_table = new Panel_edit();
    }
    public function delete_form_id_public() {
        $efbFunction = get_efbFunction();
        $text = ["error403","somethingWentWrongPleaseRefresh"];
        $lang= $efbFunction->text_efb($text);
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
         if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m = $lang['error403'];
            $response = ['success' => false, 'm' =>$m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        if (empty($_POST['id'])) {
            $m = $lang['somethingWentWrongPleaseRefresh'];
            $response = ['success' => false, "m" => $m];
            wp_send_json_success($response, 200);
            die();
        }
        $id =  ( int ) sanitize_text_field(wp_unslash( $_POST['id']) );
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_form";
        $r          = $this->db->delete(
            $table_name,
            ['form_id' => $id],
            ['%d']
        );

        if ($r !== false) {
            $this->clear_form_cache_efb($id);
        }

        // F13: one purge for every delete path - the entries, their replies (they were
        // left behind) and their uploads unless something else still points at them.
        if (class_exists('\Emsfb\Privacy')) {
            \Emsfb\Privacy::delete_form_entries($id);
        } else {
            $this->db->delete($this->db->prefix . "emsfb_msg_", ['form_id' => $id], ['%d']);
        }
        do_action('efb_form_deleted', $id);
        $response = ['success' => true, 'r' => $r];
        wp_send_json_success($response, 200);
    }
    /**
     * Grouped, translated input-mask presets for the builder's "Format / mask" select (F01).
     * Fetched once, when the settings panel of a text-like field first opens.
     */
    public function masks_catalog_Emsfb() {
        $efbFunction = get_efbFunction();
        $lang = $efbFunction->text_efb(["error403","somethingWentWrongPleaseRefresh"]);
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$efbFunction->user_permission_efb_admin_dashboard()) {
            wp_send_json_success(['success' => false, 'm' => $lang['error403']], 200);
            die();
        }
        if (!class_exists('\Emsfb\Masks')) {
            wp_send_json_success(['success' => false, 'm' => $lang['somethingWentWrongPleaseRefresh']], 200);
            die();
        }
        $user_locale = function_exists('get_user_locale') ? get_user_locale() : get_locale();
        $site_locale = get_locale();
        $key = 'efb_masks_cat_' . $user_locale . '_' . $site_locale . '_' . EMSFB_PLUGIN_VERSION;
        $data = wp_cache_get($key, 'emsfb');
        if (!is_array($data)) {
            $data = \Emsfb\Masks::builder_catalog($user_locale, $site_locale);
            wp_cache_set($key, $data, 'emsfb', DAY_IN_SECONDS);
        }
        wp_send_json_success($data, 200);
        die();
    }

    public function delete_message_id_public() {
        $efbFunction = get_efbFunction();
        $text = ["error403","somethingWentWrongPleaseRefresh"];
        $lang= $efbFunction->text_efb($text);
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m = $lang['error403'];
            $response = ['success' => false, 'm' =>$m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        if (empty($_POST['id'])) {
            $m = $lang['somethingWentWrongPleaseRefresh'];
            $response = ['success' => false, "m" => $m];
            wp_send_json_success($response, 200);
            die();
        }
        $id =  ( int ) sanitize_text_field( wp_unslash( $_POST['id']) );
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        // F13: the replies of the entry used to stay behind; the shared purge removes
        // them and the entry's uploads (unless another entry points at them).
        if (class_exists('\Emsfb\Privacy')) {
            $purged = \Emsfb\Privacy::delete_entries([$id]);
            $r = $purged['deleted'];
        } else {
            $r = $this->db->delete($this->db->prefix . "emsfb_msg_", ['msg_id' => $id], ['%d']);
        }
        $response = ['success' => true, 'r' => $r];
        wp_send_json_success($response, 200);
    }
    /** QA1-010: [key, min, max] of the first number of a settings save that is not a whole number in its range, or null.
     *  A value equal to the stored one is not checked again (a save of another tab never fails on an old value). */
    public static function invalid_setting_number_efb(array $m, $ac = null) {
        $r = array('form_rev_keep' => array(0, 50), 'spam_min_time' => array(0, 60), 'spam_retention_days' => array(0, 3650), 'reply_pass_min' => array(5, 1440), 'reply_rl_track' => array(1, 100), 'reply_rl_ip' => array(0, 1000), 'prv_days' => array(0, 3650), 'prv_file_link_days' => array(1, 90), 'prv_nostore_file_days' => array(1, 365), 'trash_days' => array(0, 3650));
        foreach ($r as $k => $mm) {
            if (!array_key_exists($k, $m) || (is_object($ac) && isset($ac->$k) && is_scalar($m[$k]) && (string) $ac->$k === (string) $m[$k])) continue;
            $v = is_int($m[$k]) ? (string) $m[$k] : (is_string($m[$k]) ? trim(strtr($m[$k], array('۰' => 0, '۱' => 1, '۲' => 2, '۳' => 3, '۴' => 4, '۵' => 5, '۶' => 6, '۷' => 7, '۸' => 8, '۹' => 9))) : '');
            if (!preg_match('/^[0-9]{1,6}$/', $v) || (int) $v < $mm[0] || (int) $v > $mm[1]) return array($k, $mm[0], $mm[1]);
        }
        return null;
    }

    public function update_form_id_Emsfb() {
        $efbFunction = get_efbFunction();
        $text = ["sms_noti","msg_adons","error403","invalidRequire","nAllowedUseHtml","updated","upDMsg" ,"newMessageReceived","trackNo","url","newResponse","WeRecivedUrM","somethingWentWrongPleaseRefresh","smsOffAddonMissing","telegramOffAddonMissing","authFieldsMissing","login","register","smsAdminPhoneInvalid","smsFieldWithoutForm"];
        $lang= $efbFunction->text_efb($text);
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        $post_value = isset($_POST['value']) ? wp_unslash( $_POST['value'] ) : '';
        $id =  isset($_POST['id']) ? ( int ) sanitize_text_field( wp_unslash( $_POST['id']) ) : 0;
        $name = isset($_POST['name']) ? \efb_text_field( wp_unslash( $_POST['name']) ) : '';
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can)  {
            $m = $lang['error403'];
            $response = ['success' => false, 'm' => $m, 'code' => 'session_expired']; // the builder fetches a new key and sends the form again
            wp_send_json_success($response, 200);
        }
        if (empty( $post_value) || empty($id)) { // an emptied name is no reason to lose the work: the stored one stays (below)
            $m = $lang['invalidRequire'];
            $response = ['success' => false, "m" => $m];
            wp_send_json_success($response, 200);
        }
        // BUG-04 c: no isScript() check here (it ran on json_encode() of the text and never matched); the sanitizer of
        // save_existing_form_efb() (sanitize_obj_msg_efb) keeps scripts out (tests/test-bug04-save-script-http.php).
        $valp =\emsfb_json_normalize_efb($post_value);
		$valp = json_decode($valp,true);
        // QA5-002: the builder sends the hash of the form it opened (base_hash); a save made elsewhere since (the assistant,
        // another tab) is not overwritten without asking (stale_hash; overwrite=1 is the owner's answer).
        $ctx = array('lang' => $lang);
        $base = isset($_POST['base_hash']) ? sanitize_key(wp_unslash($_POST['base_hash'])) : '';
        $st = class_exists('\Emsfb\Form_Update') && ($base !== '' || Form_Update::posted_try() !== '') ? Form_Update::stored($id) : null;
        if ($st) {
            if (!Form_Update::is_own_state($st, $base)) {
                if (empty($_POST['overwrite'])) wp_send_json_success(Form_Update::stale_answer($id), 200);
                /* translators: the note of the version kept when the owner chose "Overwrite" for a form that was changed elsewhere (Versions list) */
                if (class_exists('\Emsfb\Revisions')) \Emsfb\Revisions::keep_state($id, $st['rows'], __('Before it was overwritten', 'easy-form-builder'));
            }
            $ctx['expected_raw'] = $st['raw'];
        }
        // AI-2: the save itself is save_existing_form_efb(); form.update of the form package (Form_Package::update()) runs it too.
        $res = $this->save_existing_form_efb($id, $name, $valp, $ctx);
        if (!empty($res['success']) && class_exists('\Emsfb\Form_Update') && ($hash = Form_Update::remember_save($id)) !== '') $res['base_hash'] = $hash;
        wp_send_json_success($res, 200);
    }

    /**
     * The save of an existing form (the builder's Save, and form.update of the form package): the checks, the sanitizer,
     * the normalizers, the write, the add-ons' tables, the hooks. Returns the answer the builder reads (never sends it).
     * $ctx: lang (text_efb phrases), source (efb_form_saved context, default "builder"), rev (rev_source / rev_note of
     * the version; default the request's), expected_raw (form.update: the stored text the change was made on; another
     * save in between answers stale_hash and writes nothing).
     */
    public function save_existing_form_efb($id, $name, $valp, array $ctx = array()) {
        $efbFunction = get_efbFunction();
        $lang = isset($ctx['lang']) && is_array($ctx['lang']) ? $ctx['lang'] : $efbFunction->text_efb(["sms_noti","msg_adons","error403","invalidRequire","nAllowedUseHtml","updated","upDMsg" ,"newMessageReceived","trackNo","url","newResponse","WeRecivedUrM","somethingWentWrongPleaseRefresh","smsOffAddonMissing","telegramOffAddonMissing","authFieldsMissing","login","register","smsAdminPhoneInvalid","smsFieldWithoutForm"]);
        $id = (int) $id;
        // A name of nothing keeps the stored one, a longer one than the column holds is cut: the owner's work is saved either way.
        if (class_exists('\Emsfb\Form_Heal')) $name = \Emsfb\Form_Heal::name($name);
        if ($name === '') {
            if (empty($this->db)) { global $wpdb; $this->db = $wpdb; }
            $name = (string) $this->db->get_var($this->db->prepare("SELECT form_name FROM `{$this->db->prefix}emsfb_form` WHERE form_id = %d", $id));
        }
        // QA round 3 (C-1): rows without a usable "type" (an older form's empty or broken rows) can never be drawn; they
        // are dropped here instead of refusing every Save of that form. The owner is told below (form_rows_removed).
        $rows_dropped_efb = 0;
        if (class_exists('\\Emsfb\\Form_Status')) list($valp, $rows_dropped_efb) = \Emsfb\Form_Status::drop_broken_rows($valp);
        // QA g1-6: never overwrite a stored form with a structure that cannot be read (a tampered request decoded to null
        // was stored as "null", and the form's page died with count(): null).
        if (!(class_exists('\\Emsfb\\Form_Status') ? \Emsfb\Form_Status::rows_ok($valp) : (is_array($valp) && isset($valp[0]) && is_array($valp[0])))) { // g1-C (round 2): [[]], [{}] and rows without a type too
            /* translators: the builder's message when a form sent to the server cannot be read; nothing was saved. "Versions" is the builder's button of the form's earlier versions */
            return array('success' => false, 'r' => 'not_saved', 'code' => 'form_structure_invalid', 'm' => esc_html__('This form could not be saved: the server could not read its fields. Nothing was changed. You can bring back an earlier version with Versions.', 'easy-form-builder'));
        }
		$sms_msg_new_noti="";
		$sms_msg_responsed_noti="";
		$sms_msg_recived_user="";
		$sms_admins_phoneno="";

        $telegram_msg_new_noti = "";
        $telegram_msg_responsed_noti = "";
        $telegram_msg_recived_user = "";
        $telegram_bot_token = "";
        $telegram_admin_chat_ids = "";
        $settings = get_setting_Emsfb('decoded', []);

        /* A5: SMS or Telegram switched on while that add-on is not active used to
         * refuse the whole save (after writing it). The form is saved with the
         * notification off and the answer says why. */
        $save_warnings_efb = array();
        if (is_array($valp) && class_exists('\Emsfb\Builder_Api')) {
            list($valp, $save_warnings_efb) = Builder_Api::disable_unavailable_notifiers($valp, $settings, $lang);
            // PAY00: what the form's payment gateways need (currency, mapped fields, the gateway's own checks); never refuses the save.
            if (class_exists('\\Emsfb\\Payments\\Registry')) $save_warnings_efb = array_merge($save_warnings_efb, \Emsfb\Payments\Registry::form_warnings($valp));
            // F02: a field asking for a code this site cannot send now (plan, SMS add-on, provider, e-mail off), on a
            // registration / login form, or a custom e-mail text without [otp_code]; never refuses the save.
            if (class_exists('\\Emsfb\\Verification')) $save_warnings_efb = array_merge($save_warnings_efb, \Emsfb\Verification::form_warnings($valp));
            if (Builder_Api::sms_field_without_form($valp)) {
                $save_warnings_efb[] = array('code' => 'sms_field_without_form', 'm' => $lang['smsFieldWithoutForm']);
            }
            // B4: a login / registration form must keep the fields its handler reads.
            $auth_missing_efb = Builder_Api::auth_fields_missing($valp);
            if (!empty($auth_missing_efb)) {
                $type_label_efb = isset($lang[$valp[0]['type']]) ? $lang[$valp[0]['type']] : $valp[0]['type'];
                $m = str_replace(array('%1$s', '%2$s'), array($type_label_efb, implode(', ', $auth_missing_efb)), isset($lang['authFieldsMissing']) ? $lang['authFieldsMissing'] : 'A %1$s form needs these fields: %2$s.');
                return ['success' => false, 'm' => $m, 'code' => 'auth_fields_missing', 'missing' => $auth_missing_efb];
            }
        }

        if (!class_exists('\Emsfb\Form_Package')) require_once dirname(__DIR__) . '/class-Emsfb-form-package.php';
        $sms_sent_efb = isset($valp[0]['sms_admins_phone_no']);
        if (is_array($valp)) $valp = \Emsfb\Form_Package::fill_contacts($valp, $id);
        if(isset($valp[0]['smsnoti']) && intval($valp[0]['smsnoti'])==1){
			// B5: an empty text gets the default too, not only a missing one.
			$sms_msg_new_noti = !empty($valp[0]['sms_msg_new_noti']) ?$valp[0]['sms_msg_new_noti'] :$lang['newMessageReceived'] ."\n". $lang['trackNo'] .": [confirmation_code]\n". $lang['url'] .": [link_response]";
			$sms_msg_responsed_noti = !empty($valp[0]['sms_msg_responsed_noti']) ? $valp[0]['sms_msg_responsed_noti'] :  $lang['newResponse']."\n". $lang['trackNo'] .": [confirmation_code]\n". $lang['url'] .": [link_response]";
			$sms_msg_recived_user = !empty($valp[0]['sms_msg_recived_usr']) ? $valp[0]['sms_msg_recived_usr'] : $lang['WeRecivedUrM'] ."\n". $lang['trackNo'] .": [confirmation_code]\n". $lang['url'] .": [link_response]";
			$sms_admins_phoneno = isset($valp[0]['sms_admins_phone_no']) ? $valp[0]['sms_admins_phone_no'] : "";
			// B5: the admin numbers are checked here too, not only in the builder (numbers a save does not name stay as stored).
			if ($sms_sent_efb && class_exists('\Emsfb\Builder_Api')) {
				list($sms_ok_efb, $sms_bad_efb) = Builder_Api::sms_admin_numbers($sms_admins_phoneno, function_exists('get_locale') ? get_locale() : '');
				$sms_admins_phoneno = implode(',', $sms_ok_efb);
				if (!empty($sms_bad_efb)) {
					$save_warnings_efb[] = array('code' => 'sms_admin_phone_invalid', 'm' => str_replace('%s', implode(', ', array_map('sanitize_text_field', $sms_bad_efb)), $lang['smsAdminPhoneInvalid']), 'numbers' => array_map('sanitize_text_field', $sms_bad_efb));
				}
			}
			unset($valp[0]['sms_msg_new_noti']);
			unset($valp[0]['sms_msg_responsed_noti']);
			unset($valp[0]['sms_msg_recived_user']);
			unset($valp[0]['sms_msg_recived_usr']);
			if(isset($valp[0]['sms_admins_phone_no'])){unset($valp[0]['sms_admins_phone_no']);}
		}

        if(isset($valp[0]['telegramnoti']) && intval($valp[0]['telegramnoti'])==1){
            $telegram_msg_new_noti = isset($valp[0]['telegram_msg_new_noti']) ? $valp[0]['telegram_msg_new_noti'] : $lang['newMessageReceived'] ."\n". $lang['trackNo'] .": [confirmation_code]\n". $lang['url'] .": [link_response]";
            $telegram_msg_responsed_noti = isset($valp[0]['telegram_msg_responsed_noti']) ? $valp[0]['telegram_msg_responsed_noti'] : $lang['newResponse']."\n". $lang['trackNo'] .": [confirmation_code]\n". $lang['url'] .": [link_response]";
            $telegram_msg_recived_user = isset($valp[0]['telegram_msg_recived_usr']) ? $valp[0]['telegram_msg_recived_usr'] : $lang['WeRecivedUrM'] ."\n". $lang['trackNo'] .": [confirmation_code]\n". $lang['url'] .": [link_response]";
            // '' = as stored for this form, or the site's own (Form_Package::save_tlg()).
            $telegram_bot_token = !empty($valp[0]['telegram_bot_token']) && is_scalar($valp[0]['telegram_bot_token']) ? sanitize_text_field((string) $valp[0]['telegram_bot_token']) : '';
            $telegram_admin_chat_ids = !empty($valp[0]['telegram_admin_chat_ids']) && is_scalar($valp[0]['telegram_admin_chat_ids']) ? sanitize_text_field((string) $valp[0]['telegram_admin_chat_ids']) : '';

            unset($valp[0]['telegram_msg_new_noti']);
            unset($valp[0]['telegram_msg_responsed_noti']);
            unset($valp[0]['telegram_msg_recived_user']);
            unset($valp[0]['telegram_msg_recived_usr']);
        }
        list($valp, $keep_numbers_efb) = \Emsfb\Form_Package::lift_contacts($valp);
        // F03: a pattern the sanitizer would silently empty is refused with its path (API clients, AutoPilot).
        if (is_array($valp) && class_exists('\Emsfb\Field_Rules')) {
            $rules_err_efb = \Emsfb\Field_Rules::validate_rows($valp);
            if ($rules_err_efb) return ['success' => false, 'm' => sprintf(/* translators: %s: why the pattern is refused */ __('This pattern cannot be used: %s', 'easy-form-builder'), $rules_err_efb[0]['reason']), 'code' => 'pattern_invalid', 'path' => $rules_err_efb[0]['path'], 'errors' => $rules_err_efb];
        }
        // F06: advanced date limits that contradict each other refuse the save (builder, AutoPilot, API clients).
        $date_chk_efb = class_exists('\\Emsfb\\Calendar') && is_array($valp) ? \Emsfb\Calendar::validate_rows($valp) : array('errors' => array(), 'warnings' => array());
        if ($date_chk_efb['errors']) return ['success' => false, 'm' => $date_chk_efb['errors'][0]['m'], 'code' => $date_chk_efb['errors'][0]['code'], 'path' => $date_chk_efb['errors'][0]['path'], 'errors' => $date_chk_efb['errors']];
        if (!empty($date_chk_efb['warnings'])) $save_warnings_efb = array_merge(isset($save_warnings_efb) ? $save_warnings_efb : array(), $date_chk_efb['warnings']);
        if (class_exists('\Emsfb\Form_Heal') && \Emsfb\Form_Heal::nameless($valp[0]['formName'] ?? '')) $valp[0]['formName'] = \Emsfb\Form_Heal::nameless($name) ? \Emsfb\Form_Heal::no_name() : $name; // a form without a name could not be sent
        $valp = $efbFunction->sanitize_obj_msg_efb($valp);
        // F13: privacy keys follow the server rules (allow-lists, form type, existing email field).
        if (is_array($valp) && class_exists('\Emsfb\Privacy')) {
            $valp = \Emsfb\Privacy::normalize_form_settings($valp);
        }
        // F11: lim_email_field must name an email field; custom_css changes only for users who may
        // write unfiltered HTML (the stored value stays otherwise); closing before opening refuses
        // the save; the rest are warnings in the answer.
        if (is_array($valp) && class_exists('\Emsfb\Form_Gate')) {
            if(empty($this->db)){
                global $wpdb;
                $this->db = $wpdb;
            }
            $old_structer_efb = $this->db->get_var($this->db->prepare("SELECT form_structer FROM `{$this->db->prefix}emsfb_form` WHERE form_id = %d", $id));
            $old_rows_efb = is_string($old_structer_efb) ? json_decode(\emsfb_json_normalize_efb($old_structer_efb), true) : null;
            $valp = \Emsfb\Form_Gate::normalize_form_settings($valp, $old_rows_efb);
            $gate_checks_efb = \Emsfb\Form_Gate::save_checks($valp, $id);
            if (!empty($gate_checks_efb['errors'])) {
                return ['success' => false, 'm' => $gate_checks_efb['errors'][0]['m'], 'code' => $gate_checks_efb['errors'][0]['code']];
            }
            $save_warnings_efb = array_merge($save_warnings_efb, $gate_checks_efb['warnings']);
        }
        // F07: upload keys checked against each other; a change of file_store / max_files is reported
        // (security_changes of the SitePilot preview); never refuses.
        if (is_array($valp) && class_exists('\Emsfb\Uploads')) {
            if (!isset($old_rows_efb)) {
                if(empty($this->db)){ global $wpdb; $this->db = $wpdb; }
                $old_structer_up_efb = $this->db->get_var($this->db->prepare("SELECT form_structer FROM `{$this->db->prefix}emsfb_form` WHERE form_id = %d", $id));
                $old_rows_efb = is_string($old_structer_up_efb) ? json_decode(\emsfb_json_normalize_efb($old_structer_up_efb), true) : null;
            }
            list($valp, $upload_warn_efb) = \Emsfb\Uploads::normalize_rows($valp, $old_rows_efb);
            $save_warnings_efb = array_merge($save_warnings_efb, $upload_warn_efb);
        }
        // F10: the layout keys only where they mean something; who sees a field / a rich editor changed (security_changes); never refuses.
        if (is_array($valp) && class_exists('\\Emsfb\\Layout')) {
        	list($valp, $layout_warn_efb) = \Emsfb\Layout::normalize_rows($valp, isset($old_rows_efb) ? $old_rows_efb : null);
        	$save_warnings_efb = array_merge(isset($save_warnings_efb) ? $save_warnings_efb : array(), $layout_warn_efb);
        }
        // F12: the CAPTCHA switched off or the spam checks switched off on this form (security_changes, risk high); never refuses.
        if (is_array($valp) && class_exists('\\Emsfb\\Spam') && isset($old_rows_efb) && is_array($old_rows_efb)) {
        	$save_warnings_efb = array_merge(isset($save_warnings_efb) ? $save_warnings_efb : array(), \Emsfb\Spam::save_warnings($valp, $old_rows_efb));
        }
        // F04 and any add-on: what the owner should know about the form as it is saved (a formula without a result …); never refuses.
        if (is_array($valp)) $save_warnings_efb = (array) apply_filters('efb_form_save_warnings', isset($save_warnings_efb) ? $save_warnings_efb : array(), $valp);
        // F08: a tag in the redirect host, an answer from a later step, a hidden value that stores personal data; never refuses.
        if (is_array($valp) && class_exists('\\Emsfb\\Smart_Tags')) {
        	$save_warnings_efb = array_merge(isset($save_warnings_efb) ? $save_warnings_efb : array(), \Emsfb\Smart_Tags::form_warnings_text($valp, isset($lang) && is_array($lang) ? $lang : array()));
        }
        // SPLIT §4.2: the keys of an add-on that is not active keep their stored values (addon_keys_kept); never emptied by a save.
        if (is_array($valp) && class_exists('\\Emsfb\\Addon_Keys')) {
        	if (!isset($old_rows_efb)) {
        		if(empty($this->db)){ global $wpdb; $this->db = $wpdb; }
        		$old_structer_ak_efb = $this->db->get_var($this->db->prepare("SELECT form_structer FROM `{$this->db->prefix}emsfb_form` WHERE form_id = %d", $id));
        		$old_rows_efb = is_string($old_structer_ak_efb) ? json_decode(\emsfb_json_normalize_efb($old_structer_ak_efb), true) : null;
        	}
        	list($valp, $addon_keys_warn_efb) = \Emsfb\Addon_Keys::keep($valp, is_array($old_rows_efb) ? $old_rows_efb : null);
        	$save_warnings_efb = array_merge(isset($save_warnings_efb) ? $save_warnings_efb : array(), $addon_keys_warn_efb);
        }
        $form_type = $valp[0]['type'];
		$value =json_encode($valp,JSON_UNESCAPED_UNICODE);
        $value_ =str_replace('"', '\"', $value);
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_form";
        // C-1: the form as it was before rows were dropped is kept in Versions first (decision 23), and the owner is told.
        if ($rows_dropped_efb > 0) {
            $pre_raw_efb = $this->db->get_var($this->db->prepare("SELECT form_structer FROM `{$table_name}` WHERE form_id = %d", $id));
            $pre_rows_efb = is_string($pre_raw_efb) ? json_decode(\emsfb_json_normalize_efb($pre_raw_efb), true) : null;
            /* translators: the note of the version kept before a Save removed a form's empty or broken rows (Versions list) */
            $kept_efb = class_exists('\\Emsfb\\Revisions') && \Emsfb\Revisions::keep_state($id, $pre_rows_efb, __('Before the empty or broken rows were removed', 'easy-form-builder'));
            $save_warnings_efb[] = array('code' => 'form_rows_removed', 'count' => $rows_dropped_efb, 'versions' => $kept_efb, 'm' => \Emsfb\Form_Status::rows_removed_text($rows_dropped_efb, $kept_efb));
        }
        // AI-2 form.update: written only when the stored form is still the one the change was made on (optimistic concurrency).
        $where_efb = ['form_id' => $id];
        if (isset($ctx['expected_raw']) && is_string($ctx['expected_raw'])) $where_efb['form_structer'] = $ctx['expected_raw'];
        $value_ = \emsfb_text_for_table_efb('emsfb_form', $value_, 'form_structer');
        $r = $this->db->update($table_name, ['form_structer' => $value_, 'form_name' => \emsfb_text_for_table_efb('emsfb_form', $name, 'form_name', 250), 'form_type'=>$form_type ], $where_efb);
        if (false !== $r && 0 === (int) $r && isset($where_efb['form_structer'])) {
            $now_efb = $this->db->get_var($this->db->prepare("SELECT form_structer FROM `{$table_name}` WHERE form_id = %d", $id));
            if (is_string($now_efb) && $now_efb !== $value_ && $now_efb !== $ctx['expected_raw']) {
                return ['success' => false, 'r' => 'not_saved', 'code' => 'stale_hash', 'm' => __('The form was saved by someone else in the meantime. Read it again and repeat the change.', 'easy-form-builder')];
            }
        }

        // The database refused the change (a value the column cannot hold, a
        // lost connection), or the form no longer exists. This used to answer
        // "updated" anyway, and the builder then deleted the local draft: the
        // owner was told "saved" and lost the work. 0 rows is fine when the
        // row exists - MySQL reports 0 when nothing changed.
        $form_exists = (false !== $r && 0 === (int) $r)
            ? (int) $this->db->get_var($this->db->prepare("SELECT COUNT(*) FROM `{$table_name}` WHERE form_id = %d", $id)) > 0
            : (false !== $r);
        if (false === $r || !$form_exists) {
            $m = isset($lang['somethingWentWrongPleaseRefresh']) ? $lang['somethingWentWrongPleaseRefresh'] : '';
            $response = ['success' => false, 'm' => $m, 'r' => 'not_saved'];
            if (false !== $r) $response['code'] = 'form_missing'; // deleted: the builder saves the owner's work as a new form
            return $response;
        }

        if ($r !== false) {
            if (class_exists('\Emsfb\Form_Update') && Form_Update::posted_try() !== '') Form_Update::remember_save($id); // before the rest, which may take long or fail
            $cache_data = (object) array(
                'form_structer' => $value_,
                'form_name' => $name,
                'form_type' => $form_type
            );
            $this->update_form_cache_efb($id, $cache_data, array('form_structer', 'form_type'));
            /* F07 / playbook §2.8: the upload route and the quota read the ['form_structer'] key and the
             * slot count; both were left stale for up to an hour after a save on a persistent cache. */
            $this->update_form_cache_efb($id, (object) array('form_structer' => $value_), array('form_structer'));
            if (function_exists('wp_cache_delete')) wp_cache_delete('upload_fields:' . $id, 'emsfb');
        }

        $value_="";
        $value="";
        if(isset($valp[0]['smsnoti']) && intval($valp[0]['smsnoti'])==1 ){
            $sms_exists = isset($settings->AdnSS) ? intval($settings->AdnSS) : false;
            $smf_file_exist = file_exists( EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php' );
            if(!$sms_exists || !$smf_file_exist) {
               $m = str_replace('NN', '<b>' . $lang['sms_noti'] . '</b>', $lang['msg_adons']);
                $response = ['success' => false, 'm' => $m];
                return $response;
            }

			require_once( EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php' );
			$smsefb = new smssendefb();
			$smsefb->add_sms_contact_efb(
                $id,
				$sms_admins_phoneno,
				$sms_msg_recived_user,
				$sms_msg_new_noti,
				$sms_msg_new_noti,
				$sms_msg_responsed_noti);
		}

        if(isset($valp[0]['telegramnoti']) && intval($valp[0]['telegramnoti'])==1 ){
            $telegram_exists = isset($settings->AdnTLG) ? intval($settings->AdnTLG) : false;
            $telegram_file_exist = file_exists( EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/telegram-new-efb.php' );

            if(!$telegram_exists || !$telegram_file_exist) {
                $m = str_replace('NN', '<b>Telegram Notification</b>', $lang['msg_adons']);
                $response = ['success' => false, 'm' => $m];
                return $response;
            }

            require_once( EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/telegram-new-efb.php' );
            $telegramsendefb = $GLOBALS['emsfb_telegram_sender'] ?? new telegramsendefb();
            \Emsfb\Form_Package::save_tlg($telegramsendefb, $id, $telegram_bot_token, $telegram_admin_chat_ids, array($telegram_msg_recived_user, $telegram_msg_new_noti, $telegram_msg_responsed_noti));
		}
        if ($keep_numbers_efb) $keep_numbers_efb($id);
        // B4: a form changed to login / register needs the temporary-links table, as a new one does.
        if ($form_type === 'login' || $form_type === 'register') {
            do_action('create_temporary_links_table_Emsfb');
        }
        // Side effects of a save (F13 emsfb_prv_forms map; SitePilot contract §5.8).
        // F15: rev_source / rev_note of the builder (a restored version, AutoPilot) and the state this save replaced
        // (kept as the "initial" version when the form has none yet) for Revisions::on_saved().
        $rev_ctx_efb = isset($ctx['rev']) && is_array($ctx['rev']) ? $ctx['rev'] : (class_exists('\Emsfb\Revisions') ? \Emsfb\Revisions::request_meta() : array());
        if (isset($old_rows_efb) && is_array($old_rows_efb)) $rev_ctx_efb['old_rows'] = $old_rows_efb;
        // F15-D / P23: a restored version brings back the add-ons' settings it kept (before the new version is written).
        if (!empty($rev_ctx_efb['rev_extras'])) \Emsfb\Revisions::apply_extras($id, $rev_ctx_efb['rev_extras']);
        // AI-1: the save warnings (the codes and messages of the answer) go with the hook, as with efb:form-saved in the builder.
        do_action('efb_form_saved', $id, $valp, array('form_id' => $id, 'source' => isset($ctx['source']) ? (string) $ctx['source'] : 'builder', 'user_id' => get_current_user_id(), 'warnings' => $save_warnings_efb) + $rev_ctx_efb);
        $m = $lang['updated'];
        $response = ['success' => true, 'r' =>"updated", 'value' => "[EMS_Form_Builder id=$id]"];
        if (!empty($save_warnings_efb)) $response['warnings'] = $save_warnings_efb;
        // PAY00 readiness (computed, never stored): whether visitors can pay with this form as saved, and why not.
        if (is_array($valp) && class_exists('\\Emsfb\\Payments\\Readiness')) $response = \Emsfb\Payments\Readiness::save_answer($response, $valp, (int) $id);
        return $response;
    }
    /**
     * Write verbose add-on install diagnostics to the PHP error log.
     *
     * These logs are intentionally detailed because we are debugging install
     * issues that appear on some Persian-language sites and hosts.
     *
     * @param string $event   Short event label.
     * @param array  $context Structured context that helps trace the failing step.
     * @return void
     */
    private function addon_install_log_efb($event, $context = []) {
        /*
         * Off by default - this runs on a customer-facing admin action, so it
         * must not write on every click. Turn it on with
         * define('EMSFB_ADDON_DEBUG', true) (WP_DEBUG also enables it) when an
         * install has to be diagnosed.
         *
         * Without this the whole instrumentation below add_addons_Emsfb() was a
         * no-op, which is why "a Pro site was refused by the licensing server"
         * left no trace anywhere.
         */
        $enabled = (defined('EMSFB_ADDON_DEBUG') && EMSFB_ADDON_DEBUG)
            || (defined('WP_DEBUG') && WP_DEBUG);
        if (!$enabled) {
            return;
        }

        $available = function_exists('emsfb_is_php_function_available_efb')
            ? emsfb_is_php_function_available_efb('error_log')
            : function_exists('error_log');
        if (!$available) {
            return;
        }

        $safe_context = $this->addon_install_sanitize_log_context_efb($context);
        error_log('[EFB Addon Install] ' . $event . ' ' . wp_json_encode($safe_context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Whether this site can already prove, from local state alone, that it is
     * entitled to an add-on the licensing server says needs a higher plan.
     *
     * fa_IR licences are validated offline on purpose (see
     * make_post_request_efb(): the Iran network restrictions make a negative
     * remote answer untrustworthy), so the remote has no record to confirm and
     * answers "plan_required" for paying Pro customers. The plan gate must not
     * contradict the licence check the rest of the plugin trusts.
     *
     * @param int $required_package Package the remote says the add-on needs.
     * @return array{entitled:bool,local_package:int}
     */
    private function addon_local_entitlement_efb($required_package) {
        $local_package = (int) get_option('emsfb_pro', 2);
        if (!in_array($local_package, [0, 1, 2, 3], true)) {
            $local_package = 2;
        }

        // is_efb_pro() re-checks that the stored activation code was minted for
        // this domain, and does so without a network round-trip.
        $licence_ok = (bool) get_efbFunction()->is_efb_pro();

        // Pro covers every add-on; Free Plus covers the ones marked as package 3.
        $entitled = $licence_ok
            && (1 === $local_package || (3 === (int) $required_package && 3 === $local_package));

        return ['entitled' => $entitled, 'local_package' => $local_package];
    }

    /**
     * Keep add-on install logs readable and avoid dumping unsafe values.
     *
     * @param mixed $value Raw value that is about to be logged.
     * @return mixed
     */
    private function addon_install_sanitize_log_context_efb($value) {
        if (is_array($value)) {
            $safe = [];
            foreach ($value as $key => $item) {
                $safe_key = is_string($key) ? $key : (string) $key;
                if (in_array($safe_key, ['license_key', 'password', 'secret', 'nonce'], true)) {
                    $safe[$safe_key] = '[redacted]';
                    continue;
                }
                $safe[$safe_key] = $this->addon_install_sanitize_log_context_efb($item);
            }
            return $safe;
        }
        if (is_object($value)) {
            if ($value instanceof \WP_Error) {
                return [
                    'code' => $value->get_error_code(),
                    'message' => $value->get_error_message(),
                    'data' => $this->addon_install_sanitize_log_context_efb($value->get_error_data()),
                ];
            }
            return $this->addon_install_sanitize_log_context_efb((array) $value);
        }
        if (is_string($value)) {
            return strlen($value) > 2000 ? substr($value, 0, 2000) . '…[truncated]' : $value;
        }
        return $value;
    }

    public function add_addons_Emsfb() {
        $efbFunction = get_efbFunction();
        $text = ["error403","done","invalidRequire","upDMsg","proUnlockMsg","thisFeatureAvailableFreePlusPro"];
        $lang = $efbFunction->text_efb($text);
        $ac = get_setting_Emsfb('decoded');

        // Collect request and environment details up front so we can compare
        // successful installs with failures on fa_IR / RTL websites.
        $post_value = isset($_POST['value']) ? sanitize_text_field(wp_unslash($_POST['value'])) : '';
        $allw = $efbFunction->get_all_addon_keys_efb();
        $addon_index = array_search($post_value, $allw, true);
        $dd = gettype($addon_index);
        // QA4-002: installing an add-on puts code on the site: the administrator's alone.
        $currrent_user_can = $efbFunction->user_permission_efb_site_settings();
        $nonce_valid = check_ajax_referer('wp_rest', 'nonce', false);
        $locale = get_locale();
        $is_persian_locale = 'fa_IR' === $locale;
        $iran_cdn_available = defined('EFB_Path_IR') ? (bool) EFB_Path_IR : false;

        $this->addon_install_log_efb('request_received', [
            'requested_addon' => $post_value,
            'allowed_addon_match' => $addon_index,
            'allowed_addon_match_type' => $dd,
            'current_user_can' => (bool) $currrent_user_can,
            'nonce_valid' => (bool) $nonce_valid,
            'locale' => $locale,
            'is_rtl' => is_rtl(),
            'persian_addon_endpoint' => $is_persian_locale,
            'iran_cdn_available' => $iran_cdn_available,
            'http_host' => isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : 'localhost',
            'settings_type' => gettype($ac),
        ]);

        // Reject invalid/forged requests early and log the exact reason instead
        // of treating every failure as a remote server problem.
        if (!$nonce_valid || !$currrent_user_can || $dd != 'integer') {
            $this->addon_install_log_efb('request_rejected', [
                'requested_addon' => $post_value,
                'current_user_can' => (bool) $currrent_user_can,
                'nonce_valid' => (bool) $nonce_valid,
                'allowed_addon_match_type' => $dd,
            ]);
            $m = $lang['error403'];
            $response = ['success' => false, 'm' => $m];
            wp_send_json_success($response, 200);
        }

        /*
         * The plan gate, decided here rather than by the licensing server.
         * That server only refuses add-ons it actually sells, so it approves
         * Conditional Logic for every site and approves everything for
         * localhost - the Add-ons page drew a lock that the install never
         * honoured, and clicking it installed the add-on anyway.
         */
        if (!$efbFunction->addon_plan_allows_install_efb($post_value)) {
            $required_package = $efbFunction->addon_required_package_efb($post_value);
            $this->addon_install_log_efb('request_blocked_local_plan', [
                'requested_addon' => $post_value,
                'required_package' => $required_package,
                'local_package' => (int) get_option('emsfb_pro', 2),
            ]);
            wp_send_json_error([
                'success' => false,
                'm' => 3 === $required_package ? $lang['thisFeatureAvailableFreePlusPro'] : $lang['proUnlockMsg'],
                'code' => 'addon_plan_required',
                'required_package' => $required_package,
            ], 200);
            return;
        }

        // Block script injection attempts and make it visible in the logs.
        if ($this->isScript($post_value)) {
            $this->addon_install_log_efb('request_blocked_script_value', [
                'requested_addon' => $post_value,
            ]);
            $m = $lang["nAllowedUseHtml"];
            $response = ['success' => false, "m" => $m];
            wp_send_json_error($response, 200);
            return;
        }

        // File access problems are common on shared hosts, so log the full
        // preflight status before any network requests are attempted.
        $status = emsfb_get_file_access_status_efb();
        $install_ready = emsfb_is_addon_install_ready_efb();
        $this->addon_install_log_efb('file_access_checked', [
            'requested_addon' => $post_value,
            'install_ready' => $install_ready,
            'status' => $status,
        ]);

        /* The files are WordPress' to guard (Addon_Installer::files_refusal()). An add-on whose files are here already can
         * still be switched on for this site; nothing is downloaded then. */
        if (!class_exists('\\Emsfb\\Addon_Installer')) {
            require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-addon-installer.php';
        }
        $refused = Addon_Installer::files_refusal();
        $entry = Addon_Catalog::get($post_value);
        $switch_only = $refused !== '' && $entry && $entry['dir'] !== '' && Addon_Catalog::files_present($post_value) && !Addon_Catalog::flag_on($post_value, $ac);
        if ($refused !== '' && !$switch_only) {
            wp_send_json_error(['success' => false, 'm' => Addon_Installer::refusal_text($refused, $post_value), 'code' => 'addon_files_' . $refused], 200);
            return;
        }

        if (!$install_ready && !$switch_only) {
            $m = $status ? ($status['error_message'] ?? $status['current_message']) : esc_html__('File access status not checked yet. Please wait.', 'easy-form-builder');
            $this->addon_install_log_efb('file_access_blocked_install', [
                'requested_addon' => $post_value,
                'message' => $m,
            ]);
            $response = ['success' => false, 'm' => $m];
            wp_send_json_error($response, 200);
            return;
        }

        $name_space = 'emsfb_addon_' . $post_value;
        // QA r15 A1: an Update replaces an add-on that is on the site (its version file is there). A fresh Install, or a
        // missing add-on put back, is not an Update: it never gets the "the update server still offers..." sentence.
        $was_installed = class_exists('\Emsfb\Addon_Catalog') && \Emsfb\Addon_Catalog::installed_version($post_value) !== '';

        // Build the remote endpoint carefully and record whether the fa_IR
        // branch selected the Iranian mirror or the default global domain.
        $_server_name = get_efbFunction()->site_host_efb();
        /*
         * Lowercased, and only the leading "www." label is dropped: the remote
         * looks this domain up verbatim, while the licence check compares
         * against lowercased candidates (license_domain_candidates_efb()). A
         * host that differs from those candidates is exactly how a licensed
         * site gets answered "plan_required", so both spellings are logged.
         */
        $server_name = rawurlencode(get_efbFunction()->addon_request_host_efb($_server_name));
        $license_hosts = get_efbFunction()->license_domain_candidates_efb();
        // QA r13 A2: an installed add-on stays on while it is updated (downloaded again); a failed update never switches
        // it off (decision 23). Only a value that is not "on" is cleared, as before.
        $was_on = (int) get_option($name_space, 0) >= 1;
        if (!$was_on) {
            delete_option($name_space);
        }
        $vwp = get_bloginfo('version');
        $vwp = substr($vwp, 0, 3);
        $vefb = EMSFB_PLUGIN_VERSION;
        $build_addon_url = function($base_domain) use ($server_name, $post_value, $vwp, $vefb) {
            return untrailingslashit($base_domain) . '/wp-json/wl/v1/addons-link/' . $server_name . '/' . $post_value . '/' . $vwp . '/' . $vefb . '/';
        };
        /*
         * One source of truth for endpoint selection. Persian sites keep the
         * historic Whitestudio request first, then use the identical endpoint
         * on easyformbuilder.ir only after that request cannot complete.
         */
        $addon_endpoints = get_efbFunction()->addon_api_domains_efb();
        /*
         * Interactive path: an admin is watching a spinner, so the per-request
         * budget is capped well below the 15s the background recovery uses.
         * A silently dropping add-on host would otherwise burn the full timeout
         * twice before the UI can show a useful error.
         */
        $addon_request_timeout = 8;
        $remaining_endpoints = isset($addon_endpoints['endpoints'])
            ? array_values((array) $addon_endpoints['endpoints'])
            : array_filter([$addon_endpoints['primary'], $addon_endpoints['fallback']]);
        $domain = (string) array_shift($remaining_endpoints);
        $u = $build_addon_url($domain);
        $using_iran_url = untrailingslashit($domain) === untrailingslashit(\efbFunction::EMSFB_ADDON_IR_DOMAIN);

        $this->addon_install_log_efb('remote_request_prepared', [
            'requested_addon' => $post_value,
            'http_host' => $_server_name,
            'normalized_host' => $server_name,
            'license_hosts' => $license_hosts,
            'host_matches_license' => in_array($server_name, $license_hosts, true),
            'wordpress_version' => $vwp,
            'plugin_version' => $vefb,
            'base_domain' => $domain,
            'request_url' => $u,
            'locale' => $locale,
            'using_iran_url' => $using_iran_url,
        ]);

        // Give the primary endpoint two short tries before moving Persian sites
        // to the Easy Form Builder fallback.
        $max_attempts = 2;
        $fallback_max_attempts = 2;
        $attempt = 0;
        $success = $switch_only;
        $error_message = get_efbFunction()->server_error_efb($domain, 'not_success');
        $switch_to_fallback = function($reason, $context = []) use (&$domain, &$u, &$attempt, &$max_attempts, &$remaining_endpoints, &$using_iran_url, $fallback_max_attempts, $build_addon_url, $post_value) {
            while (!empty($remaining_endpoints)) {
                $next = untrailingslashit((string) array_shift($remaining_endpoints));
                if ('' === $next || untrailingslashit($domain) === $next) {
                    continue;
                }

                $previous_domain = $domain;
                // Remember that this endpoint did not answer so the next install
                // click does not repeat the same dead wait.
                get_efbFunction()->addon_api_mark_down_efb($previous_domain);
                $domain = $next;
                $u = $build_addon_url($domain);
                $attempt = 0;
                $max_attempts = $fallback_max_attempts;
                $using_iran_url = untrailingslashit($domain) === untrailingslashit(\efbFunction::EMSFB_ADDON_IR_DOMAIN);

                $this->addon_install_log_efb('switching_to_fallback_endpoint', array_merge([
                    'requested_addon' => $post_value,
                    'reason' => $reason,
                    'previous_domain' => $previous_domain,
                    'fallback_domain' => $domain,
                    'next_request_url' => $u,
                    'endpoints_left' => count($remaining_endpoints),
                ], $context));

                return true;
            }

            return false;
        };

        while ($attempt < $max_attempts && !$success) {
            $current_attempt = $attempt + 1;
            $request_started_at = microtime(true);

            $this->addon_install_log_efb('remote_request_started', [
                'requested_addon' => $post_value,
                'attempt' => $current_attempt,
                'max_attempts' => $max_attempts,
                'request_url' => $u,
            ]);

            // Explicit timeout: the default of 5s was implicit here while the
            // recovery path already passed one, so the two disagreed.
            $request = wp_remote_get($u, ['timeout' => $addon_request_timeout]);
            $request_duration = round(microtime(true) - $request_started_at, 3);

            // A WP_Error here usually points to DNS, cURL, firewall, SSL, or
            // host-level blocking, so we log the full error object.
            if (is_wp_error($request)) {
                $attempt++;
                $error_message = sprintf(
                    /* translators: %s: the add-on server's host name */ esc_html__('Cannot install add-ons of Easy Form Builder because the plugin is not able to connect to the %s server', 'easy-form-builder'),
                    wp_parse_url($domain, PHP_URL_HOST)
                );
                $this->addon_install_log_efb('remote_request_wp_error', [
                    'requested_addon' => $post_value,
                    'attempt' => $current_attempt,
                    'duration_seconds' => $request_duration,
                    'request_url' => $u,
                    'error' => $request,
                ]);
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_request_wp_error', [
                        'last_attempt' => $current_attempt,
                        'last_error' => $request,
                    ])) {
                        continue;
                    }
                    $this->addon_install_log_efb('remote_request_failed_final', [
                        'requested_addon' => $post_value,
                        'attempt' => $current_attempt,
                        'message' => $error_message,
                    ]);
                    $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                    wp_send_json_error($response, 200);
                    return;
                }
                continue;
            }

            $response_code = wp_remote_retrieve_response_code($request);
            $body = wp_remote_retrieve_body($request);
            $body_preview = strlen($body) > 1000 ? substr($body, 0, 1000) . '…[truncated]' : $body;

            $this->addon_install_log_efb('remote_response_received', [
                'requested_addon' => $post_value,
                'attempt' => $current_attempt,
                'duration_seconds' => $request_duration,
                'response_code' => $response_code,
                'body_length' => strlen($body),
                'body_preview' => $body_preview,
            ]);

            // Non-200 responses often expose edge caches, WAFs, or region-based
            // blocking, which is exactly what we want to catch on Persian hosts.
            if ($response_code != 200) {
                $attempt++;
                $error_message = get_efbFunction()->server_error_efb($domain, $response_code);
                $this->addon_install_log_efb('remote_response_invalid_code', [
                    'requested_addon' => $post_value,
                    'attempt' => $current_attempt,
                    'response_code' => $response_code,
                    'request_url' => $u,
                ]);
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_response_invalid_code', [
                        'last_attempt' => $current_attempt,
                        'response_code' => $response_code,
                    ])) {
                        continue;
                    }
                    $this->addon_install_log_efb('remote_response_invalid_code_final', [
                        'requested_addon' => $post_value,
                        'attempt' => $current_attempt,
                        'message' => $error_message,
                    ]);
                    /* A refusal (not an outage) from a server that is plainly
                     * up is almost always the host's IP-reputation firewall,
                     * which the site owner cannot see or appeal. Show the
                     * offline route rather than a status code they cannot act
                     * on. */
                    if (in_array((int) $response_code, [401, 403, 406, 429], true)) {
                        get_efbFunction()->notify_admin_addon_blocked_efb(wp_parse_url($domain, PHP_URL_HOST), $post_value);
                        wp_send_json_error([
                            'success' => false,
                            'm' => get_efbFunction()->addon_offline_hint_efb(wp_parse_url($domain, PHP_URL_HOST)),
                            'code' => 'addon_download_blocked',
                        ], 200);
                        return;
                    }
                    $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                    wp_send_json_error($response, 200);
                    return;
                }
                continue;
            }

            // Decode the JSON payload and log enough of the raw body to spot
            // HTML error pages, BOM issues, or bad encoding from remote servers.
            $data = json_decode($body);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $attempt++;
                $error_message = get_efbFunction()->server_error_efb($domain, 'invalid_json');
                $this->addon_install_log_efb('remote_response_invalid_json', [
                    'requested_addon' => $post_value,
                    'attempt' => $current_attempt,
                    'json_error' => json_last_error_msg(),
                    'body_preview' => $body_preview,
                ]);
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_response_invalid_json', [
                        'last_attempt' => $current_attempt,
                        'json_error' => json_last_error_msg(),
                    ])) {
                        continue;
                    }
                    $this->addon_install_log_efb('remote_response_invalid_json_final', [
                        'requested_addon' => $post_value,
                        'attempt' => $current_attempt,
                        'message' => $error_message,
                    ]);
                    $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                    wp_send_json_error($response, 200);
                    return;
                }
                continue;
            }

            if ($data == null) {
                $attempt++;
                $error_message = get_efbFunction()->server_error_efb($domain, 'invalid_data');
                $this->addon_install_log_efb('remote_response_empty_data', [
                    'requested_addon' => $post_value,
                    'attempt' => $current_attempt,
                    'body_preview' => $body_preview,
                ]);
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_response_empty_data', [
                        'last_attempt' => $current_attempt,
                    ])) {
                        continue;
                    }
                    $this->addon_install_log_efb('remote_response_empty_data_final', [
                        'requested_addon' => $post_value,
                        'attempt' => $current_attempt,
                        'message' => $error_message,
                    ]);
                    $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                    wp_send_json_error($response, 200);
                    return;
                }
                continue;
            }

            $data = $efbFunction->addon_answer_efb($data);

            // If the licensing server rejects the request, keep the full payload
            // in logs so we can separate expiry, plan, and endpoint issues.
            if ($data->status == false) {
                $this->addon_install_log_efb('remote_response_status_false', [
                    'requested_addon' => $post_value,
                    'attempt' => $current_attempt,
                    'response_data' => $data,
                ]);
                $remote_reason = isset($data->reason) ? sanitize_key($data->reason) : '';
                /*
                 * The server states a refusal as {"status":false,"error":"You do
                 * not have permission"} - no `reason` at all. Read only as a
                 * reason, that is an unrecognised failure, so a site on the
                 * wrong plan was told "the server responded with an invalid
                 * request" instead of being offered the upgrade.
                 */
                $remote_error = isset($data->error) && is_scalar($data->error) ? trim((string) $data->error) : '';
                if ('' === $remote_reason && '' !== $remote_error && false !== stripos($remote_error, 'permission')) {
                    $remote_reason = 'plan_required';
                }
                if (in_array($remote_reason, ['plan_required', 'package_required', 'premium_required'], true)) {
                    $required_package = isset($data->required_package)
                        ? (int) $data->required_package
                        : $efbFunction->addon_required_package_efb($post_value);
                    $entitlement = $this->addon_local_entitlement_efb($required_package);

                    $this->addon_install_log_efb('remote_response_plan_required', [
                        'requested_addon' => $post_value,
                        'required_package' => $required_package,
                        'current_package' => isset($data->current_package) ? $data->current_package : '',
                        'local_package' => $entitlement['local_package'],
                        'locally_entitled' => $entitlement['entitled'],
                        'license_hosts' => $license_hosts,
                        'sent_domain' => $server_name,
                    ]);

                    /*
                     * Only show the upgrade modal when this site really is on a
                     * lower plan. A licensed Pro site that gets "plan_required"
                     * is being told something its own licence contradicts - on
                     * fa_IR that is the normal answer, because those licences
                     * are validated offline and the mirror has no record of
                     * them. Showing the Free Plus / Pro upsell there bills a
                     * paying customer's click as an upsell.
                     */
                    if (!$entitlement['entitled']) {
                        $m = $required_package === 3
                            ? $lang['thisFeatureAvailableFreePlusPro']
                            : $lang['proUnlockMsg'];
                        $response = [
                            'success' => false,
                            'm' => $m,
                            'code' => 'addon_plan_required',
                            'required_package' => $required_package,
                        ];
                        wp_send_json_error($response, 200);
                        return;
                    }

                    // Entitled locally: treat the verdict as an endpoint problem
                    // and give the other server a turn before giving up.
                    $error_message = get_efbFunction()->server_error_efb($domain, 'plan_mismatch');
                    $attempt++;
                    if ($attempt >= $max_attempts) {
                        if ($switch_to_fallback('remote_response_plan_required_mismatch', [
                            'last_attempt' => $current_attempt,
                            'required_package' => $required_package,
                            'local_package' => $entitlement['local_package'],
                        ])) {
                            continue;
                        }
                        $this->addon_install_log_efb('remote_response_plan_required_final', [
                            'requested_addon' => $post_value,
                            'attempt' => $current_attempt,
                            'message' => $error_message,
                        ]);
                        $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                        wp_send_json_error($response, 200);
                        return;
                    }
                    continue;
                }
                if (!$is_persian_locale && isset($data->reason) && $data->reason == 'expired') {
                    update_option('emsfb_addons_renew_required', time());
                    set_transient('emsfb_addons_renew_backoff', 1, DAY_IN_SECONDS);
                    // F21 (Bug 2): the server's link, else a link without the activation code.
                    $renew_url = esc_url(class_exists('\Emsfb\Renewal_Reminder') ? \Emsfb\Renewal_Reminder::answer_renew_url(isset($data->renew) ? $data->renew : '', $domain) : $domain . '/checkout');
                    $this->addon_install_log_efb('remote_response_subscription_expired', [
                        'requested_addon' => $post_value,
                        'renew_url' => $renew_url,
                    ]);
                    $m = esc_html__('Your Easy Form Builder Pro subscription has expired, so this add-on cannot be downloaded.', 'easy-form-builder')
                        . ' <a href="' . $renew_url . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Renew Subscription', 'easy-form-builder') . '</a>';
                    $response = ['success' => false, 'm' => $m];
                    wp_send_json_error($response, 200);
                    return;
                }
                $error_message = get_efbFunction()->server_error_efb($domain, 'invalid_status');
                if ($is_persian_locale) {
                    $attempt++;
                    if ($attempt >= $max_attempts && $switch_to_fallback('remote_response_status_false', [
                        'last_attempt' => $current_attempt,
                        'response_data' => $data,
                    ])) {
                        continue;
                    }
                    if ($attempt < $max_attempts) {
                        continue;
                    }
                }
                $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                wp_send_json_error($response, 200);
                return;
            }

            // Remote metadata includes the minimum compatible plugin version.
            // Guarded with isset(): a payload without "v" used to raise a PHP 8
            // warning inside version_compare().
            $remote_required_version = isset($data->v) ? (string) $data->v : '';
            if ('' !== $remote_required_version && version_compare(EMSFB_PLUGIN_VERSION, $remote_required_version) == -1) {
                $this->addon_install_log_efb('remote_response_version_mismatch', [
                    'requested_addon' => $post_value,
                    'attempt' => $current_attempt,
                    'local_plugin_version' => EMSFB_PLUGIN_VERSION,
                    'remote_required_version' => $remote_required_version,
                ]);

                // A mirror serving stale add-on metadata used to pin a site on
                // "update the plugin" with no way out, because this branch
                // returned before the fallback endpoint was ever tried. Let the
                // other server answer before telling an up-to-date site to update.
                $error_message = $lang['upDMsg'];
                $attempt++;
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('remote_response_version_mismatch', [
                        'last_attempt' => $current_attempt,
                        'remote_required_version' => $remote_required_version,
                    ])) {
                        continue;
                    }
                    $this->addon_install_log_efb('remote_response_version_mismatch_final', [
                        'requested_addon' => $post_value,
                        'attempt' => $current_attempt,
                        'message' => $error_message,
                    ]);
                    $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                    wp_send_json_error($response, 200);
                    return;
                }
                continue;
            }

            // Download/install the add-on package only when the remote payload
            // explicitly marks it as downloadable.
            if ($data->download == true) {
                $url = $efbFunction->normalize_addon_download_url_efb( isset( $data->link ) ? $data->link : '' );
                if ( is_wp_error( $url ) ) {
                    $attempt++;
                    $this->addon_install_log_efb('download_url_rejected', [
                        'requested_addon' => $post_value,
                        'attempt' => $current_attempt,
                        'error' => $url,
                    ]);
                    if ( $attempt >= $max_attempts && $switch_to_fallback('download_url_not_allowed', [
                        'last_attempt' => $current_attempt,
                        'error' => $url,
                    ]) ) {
                        continue;
                    }
                    if ( $attempt < $max_attempts ) {
                        continue;
                    }
                    // QA r14 A4: the friendly sentence with Try again; the error itself in "Technical details".
                    $response = get_efbFunction()->addon_fail_efb($url->get_error_message(), $post_value);
                    wp_send_json_error($response, 200);
                    return;
                }
                $directory_name = $entry ? $entry['dir'] : '';
                $directory = EMSFB_PLUGIN_DIRECTORY . 'vendor/' . $directory_name;
                $directory_exists = file_exists($directory);

                $this->addon_install_log_efb('download_payload_ready', [
                    'requested_addon' => $post_value,
                    'download_url' => $url,
                    'directory_name' => $directory_name,
                    'target_directory' => $directory,
                    'target_exists_before_install' => $directory_exists,
                ]);

                // QA3-002: an add-on that is already there is downloaded again and replaced (an outdated one got
                // "success" with nothing changed). Only a linked folder (a development checkout) is left alone.
                if (!$directory_exists || !is_link(rtrim($directory, '/'))) {
                    $this->addon_install_log_efb($directory_exists ? 'download_replacing_existing_directory' : 'download_helper_started', [
                        'requested_addon' => $post_value,
                        'download_url' => $url,
                        'target_directory' => $directory,
                    ]);
                    $result = $this->fun_addon_new($url, $post_value, isset($data->sha256) ? $data->sha256 : '');
                    if (is_wp_error($result)) {
                        $attempt++;
                        $this->addon_install_log_efb('download_helper_failed', [
                            'requested_addon' => $post_value,
                            'attempt' => $current_attempt,
                            'download_url' => $url,
                            'target_directory' => $directory,
                            'error' => $result,
                        ]);
                        if ($attempt >= $max_attempts) {
                            if ($switch_to_fallback('download_helper_failed', [
                                'last_attempt' => $current_attempt,
                                'download_url' => $url,
                                'error' => $result,
                            ])) {
                                continue;
                            }
                        } else {
                            continue;
                        }
                        // QA r14 A4: a 500 or a broken zip ("Incompatible Archive"): the friendly sentence with Try again,
                        // the error itself in "Technical details".
                        $response = get_efbFunction()->addon_fail_efb($result->get_error_message(), $post_value);
                        wp_send_json_error($response, 200);
                        return;
                    }
                    $this->addon_install_log_efb('download_helper_completed', [
                        'requested_addon' => $post_value,
                        'download_url' => $url,
                        'target_directory' => $directory,
                    ]);
                } else {
                    $this->addon_install_log_efb('download_skipped_linked_directory', [
                        'requested_addon' => $post_value,
                        'target_directory' => $directory,
                    ]);
                }
                update_option($name_space, 1);
                $success = true;
                $this->addon_install_log_efb('download_marked_success', [
                    'requested_addon' => $post_value,
                    'option_name' => $name_space,
                ]);
            } else {
                $attempt++;
                $error_message = get_efbFunction()->server_error_efb($domain, 'download_unavailable');
                $this->addon_install_log_efb('download_flag_false', [
                    'requested_addon' => $post_value,
                    'attempt' => $current_attempt,
                    'response_data' => $data,
                ]);
                if ($attempt >= $max_attempts) {
                    if ($switch_to_fallback('download_flag_false', [
                        'last_attempt' => $current_attempt,
                        'response_data' => $data,
                    ])) {
                        continue;
                    }
                    $this->addon_install_log_efb('download_flag_false_final', [
                        'requested_addon' => $post_value,
                        'attempt' => $current_attempt,
                        'message' => $error_message,
                    ]);
                    $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
                    wp_send_json_error($response, 200);
                    return;
                }
            }
        }

        // Guard against the loop finishing without a successful install marker.
        if (!$success) {
            $this->addon_install_log_efb('install_failed_after_loop', [
                'requested_addon' => $post_value,
                'message' => $error_message,
            ]);
            $response = get_efbFunction()->addon_fail_efb($error_message, $post_value, $body ?? '');
            wp_send_json_error($response, 200);
            return;
        }

        // Normalise the saved add-on flags so the admin UI can immediately show
        // the freshly installed add-on as active.
        if (isset($ac->AdnSPF) == false) {
            $ac->AdnSPF = 0;
            $ac->AdnOF = 0;
            $ac->AdnPPF = 0;
            $ac->AdnATC = 0;
            $ac->AdnSS = 0;
            $ac->AdnCPF = 0;
            $ac->AdnESZ = 0;
            $ac->AdnSE = 0;
            $ac->AdnWHS = 0;
            $ac->AdnPAP = 0;
            $ac->AdnWSP = 0;
            $ac->AdnSMF = 0;
            $ac->AdnPLF = 0;
            $ac->AdnMSF = 0;
            $ac->AdnBEF = 0;
            $ac->AdnGoS = 0;
        }
        $ac->{$post_value} = 1;
        $ac->efb_version = EMSFB_PLUGIN_VERSION;
        if (empty($this->db)) {
            global $wpdb;
            $this->db = $wpdb;
        }

        $this->addon_install_log_efb('settings_update_started', [
            'requested_addon' => $post_value,
            'has_email_supporter' => is_object($ac) && isset($ac->emailSupporter) && !empty($ac->emailSupporter),
        ]);

        $efbFunction->set_setting_Emsfb($ac, $ac->emailSupporter);
        $newAc = json_encode(class_exists('\Emsfb\Captcha\Registry') ? \Emsfb\Captcha\Admin::redact_settings($ac) : $ac, JSON_UNESCAPED_UNICODE);
        update_option($name_space, 1);
        $no_newer = '';
        // QA r13 A2: what the server gave. Still older than the version this core knows: the Add-ons page does not offer
        // Update again for it (no loop) until a newer core knows a newer version (Addon_Catalog::update_available()).
        if (!$switch_only && class_exists('\Emsfb\Addon_Catalog') && \Emsfb\Addon_Catalog::latest_version($post_value) !== '') {
            $tried = get_option('emsfb_addon_update_tried', array());
            $tried = is_array($tried) ? $tried : array();
            $latest = \Emsfb\Addon_Catalog::latest_version($post_value);
            $got = \Emsfb\Addon_Catalog::installed_version($post_value);
            if ($got !== '' && version_compare($got, $latest, '<')) {
                $tried[$post_value] = array('latest' => $latest, 'got' => $got);
                if ($was_installed) {
                    // QA r14 A1: the page says so instead of "successfully completed".
                    $no_newer = $got;
                } else {
                    // QA r15 A1: a fresh Install shows as installed at once (no Update sentence, now or after a reload);
                    // Update stays hidden for this version, as after an Update (no loop).
                    $tried[$post_value]['fresh'] = 1;
                }
            } else {
                unset($tried[$post_value]);
            }
            if ($tried) {
                update_option('emsfb_addon_update_tried', $tried, false);
            } else {
                delete_option('emsfb_addon_update_tried');
            }
        }

        $this->addon_install_log_efb('request_completed', [
            'requested_addon' => $post_value,
            'option_name' => $name_space,
            'saved_settings_length' => strlen((string) $newAc),
        ]);

        $response = ['success' => true, 'r' => "done", 'value' => "add_addons_Emsfb", 'new' => $newAc];
        // B8: fresh add-on flags and registry for the page; no secrets in `new` any more.
        if (class_exists('\Emsfb\Builder_Api')) {
            $response = Builder_Api::addon_install_response($post_value, $ac, $efbFunction);
        }
        if ($no_newer !== '') {
            // QA r14 A1: the server still serves this version; nothing to reload.
            $response['no_newer'] = $no_newer;
            $response['requires_reload'] = false;
        }
        wp_send_json_success($response, 200);
    }
    public function remove_addons_Emsfb() {
        $efbFunction = get_efbFunction();
        $text = ["error403","done","invalidRequire"];
        $lang= $efbFunction->text_efb($text);
        $ac= get_setting_Emsfb('decoded');

        // QA4-002: removing an add-on is a site-wide change (manage_options), and the value is an add-on code of the
        // catalogue: it used to set ANY settings key to 0 (emailSupporter, siteKey, activeCode...).
        $currrent_user_can = $efbFunction->user_permission_efb_site_settings();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m = $lang['error403'];
            $response = ['success' => false, 'm' => $m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        $post_value = isset($_POST['value']) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
        if (!in_array($post_value, $efbFunction->get_all_addon_keys_efb(), true)) {
            $response = ['success' => false, 'm' => $lang['invalidRequire'], 'code' => 'addon_unknown'];
            wp_send_json_success($response, 200);
            die();
        }
        $name_space ='emsfb_addon_'.$post_value;

        if(isset($ac->AdnSPF)==false){
            $ac->AdnSPF=0;
            $ac->AdnOF=0;
            $ac->AdnPPF=0;
            $ac->AdnATC=0;
            $ac->AdnSS=0;
            $ac->AdnCPF=0;
            $ac->AdnESZ=0;
            $ac->AdnSE=0;
            $ac->AdnWHS=0;
            $ac->AdnPAP=0;
            $ac->AdnWSP=0;
            $ac->AdnSMF=0;
            $ac->AdnPLF=0;
            $ac->AdnMSF=0;
            $ac->AdnBEF=0;
            $ac->AdnGoS=0;
        }
        // QA3-002: "Remove" (confirmed with "Are you sure you want to delete this?") deletes the add-on's files as well, so
        // a later Install downloads the current version; its settings and data stay for that reinstall.
        // QA round 2 (g1-A): the folder first leaves vendor/ in ONE step (a rename into the plugin's temp/): when that
        // move fails nothing was changed (flag, option, files, scheduled tasks) and the owner is told so. Deleting the
        // files in place could stop half way, leave the add-on on with half its files, and the next admin view then
        // downloaded the released add-on over the owner's folder. The moved copy is deleted only once the add-on is off;
        // a copy that cannot be deleted stays in temp/ and the owner is told (it is never put back or downloaded again).
        // The files stay, and the add-on is only switched off for this site, where they are not this user's to change or
        // where other sites of the network use them too (vendor/ is shared).
        $entry = class_exists('\\Emsfb\\Addon_Catalog') ? Addon_Catalog::get($post_value) : null;
        $moved_out = '';
        if (!class_exists('\\Emsfb\\Addon_Installer')) {
            require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-addon-installer.php';
        }
        if ($entry && $entry['dir'] !== '' && !is_multisite() && Addon_Installer::files_refusal() === '') {
            try {
                $move = Addon_Installer::move_out(EMSFB_PLUGIN_DIRECTORY . 'vendor/', $entry['dir'], EMSFB_PLUGIN_DIRECTORY . 'temp/');
            } catch (\Throwable $e) {
                $move = array('state' => 'failed', 'moved' => '');
            }
            // A linked folder (a development checkout) is left in place on purpose: the add-on is still switched off.
            if ($move['state'] === 'failed' || $move['state'] === 'invalid') {
                /* translators: shown on the Add-ons page when Remove cannot move the add-on's folder out of the plugin; nothing was changed */
                $m = esc_html__('The add-on could not be removed: its folder could not be moved. Nothing was changed and the add-on is still installed. Check that the web server may write to the plugin\'s vendor and temp folders, then try again.', 'easy-form-builder');
                wp_send_json_success(['success' => false, 'm' => $m, 'code' => 'addon_remove_failed'], 200);
                die();
            }
            $moved_out = $move['state'] === 'moved' ? $move['moved'] : '';
        }
        $ac->{$post_value}=0;
        // F12b: an add-on that leaves may tidy up (a CAPTCHA add-on drops its public values from the page map).
        do_action('efb_addon_removed', $post_value);
        // SPLIT §5.2: an add-on's background tasks stop with it (its files are gone, so it cannot clear them itself).
        // wp_unschedule_hook() also clears the events scheduled with arguments (Access List's refresh of one form).
        $crons = apply_filters('efb_addon_removed_cron_hooks', [
            'AdnSPF' => array('emsfb_stripe_reconcile_efb'),
            'AdnACL' => array('efb_acl_refresh', 'efb_acl_cleanup'),
        ], $post_value);
        foreach (isset($crons[$post_value]) ? (array) $crons[$post_value] : [] as $hook) {
            if (function_exists('wp_unschedule_hook')) {
                wp_unschedule_hook((string) $hook);
            } elseif (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook((string) $hook);
            }
        }
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }

        delete_option($name_space);
        $efbFunction->set_setting_Emsfb( $ac, $ac->emailSupporter );
        // F12b D4: the screen gets the settings without their secrets.
        $newAc = json_encode( class_exists('\Emsfb\Captcha\Registry') ? \Emsfb\Captcha\Admin::redact_settings($ac) : $ac, JSON_UNESCAPED_UNICODE );
        $response = ['success' => true, 'r' =>"done", 'value' => "add_addons_Emsfb",'new'=>$newAc];
        // g1-A: the add-on is off now; only then its moved copy is deleted.
        if ($moved_out !== '' && !Addon_Installer::purge_moved($moved_out)) {
            $rel = wp_normalize_path($moved_out);
            $base = wp_normalize_path(WP_CONTENT_DIR);
            if (strpos($rel, $base) === 0) {
                $rel = 'wp-content' . substr($rel, strlen($base));
            }
            /* translators: shown on the Add-ons page after Remove; the folder's path is shown after this sentence */
            $response['m'] = esc_html__('The add-on was removed and switched off, but a leftover copy of its files could not be deleted. It is not used and will not be installed again. You can delete this folder yourself:', 'easy-form-builder');
            $response['code'] = 'addon_remove_leftover';
            $response['leftover'] = esc_html($rel);
        }
        wp_send_json_success($response, 200);
    }
    public function update_message_state_Emsfb() {
        $efbFunction = get_efbFunction();
        $text = ["error403","somethingWentWrongPleaseRefresh","updated"];
        $lang= $efbFunction->text_efb($text);
         $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m =   $lang['error403'];
            $response = ['success' => false, 'm' => $m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        // F14 §18: refuse a missing id OR a value with HTML (the flag belonged to json_encode, and && let both through).
        if (empty($_POST['id']) || $this->isHTML(json_encode(wp_unslash($_POST['value'] ?? ''), JSON_UNESCAPED_UNICODE))) {
            $m =   $lang['somethingWentWrongPleaseRefresh'];
            $response = ['success' => false, "m" => esc_html__("Something went wrong, please refresh the page." ,'easy-form-builder')];
            wp_send_json_success($response, 200);
            die();
        }
        $id =  isset($_POST['id']) ? ( int ) sanitize_text_field(wp_unslash( $_POST['id'])) : 0;
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_msg_";
        // Opening takes only a new entry or a new visitor reply (0, 3) to read: never a pending payment (2) or a closed ticket (4).
        $r          = $this->db->query($this->db->prepare("UPDATE `$table_name` SET read_ = 1, read_date = %s WHERE msg_id = %d AND read_ IN (0,3)", wp_date('Y-m-d H:i:s'), $id));
        $m =   $lang['updated'];
        $response = ['success' => true, 'r' =>"updated"];
        wp_send_json_success($response, 200);
    }
    public function get_form_id_Emsfb() {
        $efbFunction = get_efbFunction();
        $text = ["error403","somethingWentWrongPleaseRefresh"];
        $lang= $efbFunction->text_efb($text);
         $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m =   $lang['error403'];
            $response = ['success' => false, 'm' => $m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        if (empty($_POST['id'])) {
            $m =   $lang['somethingWentWrongPleaseRefresh'];
            $response = ['success' => false, "m" =>$m];
            wp_send_json_success($response, 200);
            die();
        }
        $id =  isset($_POST['id']) ? ( int ) sanitize_text_field(wp_unslash( $_POST['id'])) : 0;
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_form";
        $value      = \emsfb_codes_to_text_efb( $this->db->get_var( $this->db->prepare( "SELECT form_structer FROM `$table_name` WHERE form_id = %d", $id ) ) );
        // g1-C (round 2): a form whose stored fields cannot be read opens in the builder as an empty form with a banner and,
        // when one is kept, "Restore the last saved version" (Form_Status::unreadable_edit()); nothing is written.
        if (class_exists('\\Emsfb\\Form_Status') && !Form_Status::readable((string) $value) && ($u = Form_Status::unreadable_edit($id))) {
            wp_send_json_success(array('success' => true, 'id' => $id) + $u, 200);
            die();
        }

        /*
         * Previously this endpoint always answered success=true even when no
         * row existed for $id (deleted form, stale link, etc.) — ajax_value
         * was sent back as null. The builder's JS then crashed trying to
         * read .length off that null (silently swallowed by an empty catch),
         * never reaching the call that hides the loading spinner — the edit
         * screen stayed stuck loading forever, with no console error and no
         * feedback to the user. Failing fast here with success=false lets
         * the client show an actual error instead.
         */
        if ( $value === null || $value === '' ) {
            $response = [ 'success' => false, 'm' => $lang['somethingWentWrongPleaseRefresh'] ];
            wp_send_json_success( $response, 200 );
            die();
        }

        $decoded_form = \emsfb_json_decode_efb($value);
        if ( $decoded_form === null ) {

            $decoded_form = json_decode( $value );
        }
        $decoded_form = \emsfb_row_attrs_efb($decoded_form);
        $use_decoded = ( $decoded_form !== null && is_array( $decoded_form ) && ! empty( $decoded_form ) );

        // The Telegram bot and chats stay on the server (Form_Package::save_tlg() keeps the stored ones on save).
        if ( $use_decoded && is_object( $decoded_form[0] ) ) unset( $decoded_form[0]->telegram_bot_token, $decoded_form[0]->telegram_admin_chat_ids );

        $sms_on_efb = $use_decoded && ! empty( $decoded_form[0]->smsnoti ) && (int) $decoded_form[0]->smsnoti === 1;
        // With SMS off only the admins' numbers come from the add-on's table (not kept in the form), so switching on shows them.
        if ( $use_decoded && ( $sms_on_efb || ( isset( $decoded_form[0]->smsnoti ) && ! isset( $decoded_form[0]->sms_admins_phone_no ) ) ) ) {
            $sms_exists      = get_option( 'emsfb_addon_AdnSS', false );
            $smf_file_exist  = file_exists( EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php' );
            if ( $sms_exists !== false && $smf_file_exist ) {
                require_once( EMSFB_PLUGIN_DIRECTORY . '/vendor/smssended/smsefb.php' );
                $smsefb = new smssendefb();
                $sms    = $smsefb->get_sms_contact_efb( $id );
                if ( $sms && ! $sms_on_efb ) {
                    if ( ! empty( $sms->admin_numbers ) ) $decoded_form[0]->sms_admins_phone_no = $sms->admin_numbers;
                } elseif ( $sms ) {
                    $decoded_form[0]->sms_msg_new_noti      = isset( $sms->new_message_noti_user )   ? $sms->new_message_noti_user   : '';
                    $decoded_form[0]->sms_msg_responsed_noti = isset( $sms->new_response_noti )       ? $sms->new_response_noti       : '';
                    $decoded_form[0]->sms_msg_recived_usr   = isset( $sms->recived_message_noti_user ) ? $sms->recived_message_noti_user : '';
                    $decoded_form[0]->sms_admins_phone_no   = isset( $sms->admin_numbers )            ? $sms->admin_numbers            : '';
                }
            }
        }

        if ( $use_decoded && ! empty( $decoded_form[0]->telegramnoti ) && (int) $decoded_form[0]->telegramnoti === 1 ) {
            $telegram_exists     = get_option( 'emsfb_addon_AdnTLG', false );
            $telegram_file_exist = file_exists( EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/telegram-new-efb.php' );
            if ( $telegram_exists !== false && $telegram_file_exist ) {
                require_once( EMSFB_PLUGIN_DIRECTORY . '/vendor/telegram/telegram-new-efb.php' );
                $telegramsendefb = $GLOBALS['emsfb_telegram_sender'] ?? new telegramsendefb();
                $telegram        = $telegramsendefb->get_telegram_contact_efb( $id );
                if ( $telegram ) {
                    $decoded_form[0]->telegram_msg_new_noti      = isset( $telegram->new_message_noti_user )    ? $telegram->new_message_noti_user    : '';
                    $decoded_form[0]->telegram_msg_responsed_noti = isset( $telegram->new_response_noti )        ? $telegram->new_response_noti        : '';
                    $decoded_form[0]->telegram_msg_recived_usr   = isset( $telegram->received_message_noti_user ) ? $telegram->received_message_noti_user : '';
                }
            }
        }

        if ( $use_decoded ) {
            $value = wp_json_encode( $decoded_form, JSON_UNESCAPED_UNICODE );
        }
        $st = class_exists('\Emsfb\Form_Update') ? Form_Update::stored((int) $id) : null;
        $response = ['success' => true, 'ajax_value' => $value, 'id' => $id, 'base_hash' => $st ? Form_Update::hash_of($st['rows'], $st['form_name']) : ''];
        wp_send_json_success($response, 200);
    }
    public function get_messages_id_Emsfb() {
        $efbFunction = get_efbFunction();
        $text = ["error403","somethingWentWrongPleaseRefresh"];
        $lang= $efbFunction->text_efb($text);
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m =   $lang['error403'];
            $response = ['success' => false, 'm' => $m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        if (empty($_POST['id'])) {
            $m =   $lang['somethingWentWrongPleaseRefresh'];
            $response = ['success' => false, "m" => $m];
            wp_send_json_success($response, 200);
            die(); // F14 §18
        }
        $id = sanitize_text_field(wp_unslash( $_POST['id']));
        $code = 'efb'. $id;
        $code =wp_create_nonce($code);
        $id =  ( int ) sanitize_text_field($id);
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_msg_";
        // F14: kept for add-ons and cached bundles (same answer format), prepared, and without spam / trash
        // (the new list is efb_entries_query_Emsfb). Before the DB 1.10 upgrade every entry is active.
        $active = class_exists('\\Emsfb\\Entries') ? \Emsfb\Entries::active_sql() : '';
        $value      = $this->db->get_results($this->db->prepare("SELECT * FROM `$table_name` WHERE form_id = %d{$active} ORDER BY `date` DESC, msg_id DESC", $id));
        $date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        foreach ( $value as $row ) {
            if ( ! empty( $row->date ) ) {
                // F14: the stored date is site time (wp_date() at insert); read it in the site's zone, not as UTC.
                $row->date = class_exists('\\Emsfb\\Entries') ? \Emsfb\Entries::display_date( $row->date ) : $row->date;
            }
        }
        $response   = ['success' => true, 'ajax_value' => $value, 'id' => $id,'nonce_msg'=> $code];
        wp_send_json_success($response, 200);
    }
    /**
     * The image of a Signature answer, for the link in the CSV export.
     *
     * Logged-in users who may read responses only (the same check as the
     * response list; wp_ajax_ alone, never nopriv). A read-only GET with no
     * nonce on purpose: the link sits in a spreadsheet and is opened days
     * later, and it changes nothing. The signature itself stays where it was
     * stored, inside the entry, so it is never a public file.
     */
    public function esign_image_efb() {
        $efbFunction = get_efbFunction();
        if (!is_object($efbFunction) || !$efbFunction->user_permission_efb_admin_dashboard()) {
            status_header(403);
            exit;
        }
        $msg_id = isset($_GET['msg']) ? absint(wp_unslash($_GET['msg'])) : 0;
        $field  = isset($_GET['field']) && is_string($_GET['field']) ? sanitize_text_field(wp_unslash($_GET['field'])) : '';
        if ($msg_id < 1 || $field === '') {
            status_header(400);
            exit;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'emsfb_msg_';
        $row = $wpdb->get_row($wpdb->prepare("SELECT content, track FROM `$table` WHERE msg_id = %d LIMIT 1", $msg_id));
        $rows = ($row && is_string($row->content)) ? \emsfb_json_decode_efb($row->content, true) : null;
        $bin = '';
        if (is_array($rows)) {
            foreach ($rows as $item) {
                if (!is_array($item) || !isset($item['id_'], $item['type'], $item['value']) || (string) $item['id_'] !== $field || $item['type'] !== 'esign' || !is_string($item['value'])) continue;
                $prefix = 'data:image/png;base64,';
                if (strpos($item['value'], $prefix) !== 0) break;
                $b64 = substr($item['value'], strlen($prefix));
                $decoded = preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $b64) === 1 ? base64_decode($b64, true) : false;
                if (is_string($decoded) && strncmp($decoded, "\x89PNG\r\n\x1a\n", 8) === 0) $bin = $decoded;
                break;
            }
        }
        if ($bin === '') {
            status_header(404);
            exit;
        }
        $track = $row && is_string($row->track) ? preg_replace('/[^A-Za-z0-9_-]/', '', $row->track) : '';
        nocache_headers();
        header('Content-Type: image/png');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");
        header('Content-Disposition: inline; filename="signature-' . ($track !== '' ? $track : $msg_id) . '.png"');
        header('Content-Length: ' . strlen($bin));
        echo $bin; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- verified PNG bytes.
        exit;
    }

    public function get_all_response_id_Emsfb() {
        $efbFunction = get_efbFunction();
        $text = ["spprt","error403","somethingWentWrongPleaseRefresh" ,"guest"];
        $lang= $efbFunction->text_efb($text);
         $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false)) {
            wp_send_json_error(array('code' => 'efb_nonce_expired'), 403);
        }
        if (!$currrent_user_can) {
            $m =   $lang['error403'];
            $response = ['success' => false, 'm' => $m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        if (empty($_POST['id'])) {
            $m =   $lang['somethingWentWrongPleaseRefresh'];
            $response = ['success' => false, "m" => $m];
            wp_send_json_success($response, 200);
        }
        $id =  ( int ) sanitize_text_field(wp_unslash( $_POST['id'])) ;
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_rsp_";
        $value      = $this->db->get_results("SELECT * FROM `$table_name` WHERE msg_id = '$id'");
        $this->db->update($table_name, ['read_' => 1], ['msg_id' => $id, 'read_' => 0]);
        foreach ($value as $key => $val) {
            $val->content = \emsfb_codes_to_text_efb($val->content);
            $r = (int)$val->rsp_by;
            if ($r > 0) {
                $usr         = get_user_by('id', $r);
                // A replier whose account was deleted: get_user_by() is false (BUGS-FOUND).
                $val->rsp_by = $usr ? $usr->display_name : $lang['spprt'];
            }else if ($r==-1){
                $val->rsp_by= $lang['spprt'];
            }
            else {
                $m =   $lang['guest'];
                $val->rsp_by =$m;
            }
        }
        $response = ['success' => true, 'ajax_value' => $value, 'id' => $id];
        wp_send_json_success($response, 200);
    }
    /**
     * Dashboard replies use the same reservation that protects public
     * Response Boxes. The dashboard capability authorises the upload; this
     * check keeps an uploaded URL bound to the ticket currently being replied
     * to instead of accepting an arbitrary URL from the browser.
     *
     * @return string[]|false Attachment URLs, or false when not authorised.
     */
    private function dashboard_response_attachments_are_reserved_efb($message, $message_id) {
        if (!class_exists('\\Emsfb\\Upload_Guard')) return array();

        $table_name = $this->db->prefix . 'emsfb_msg_';
        $track = (string) $this->db->get_var(
            $this->db->prepare("SELECT track FROM `$table_name` WHERE msg_id = %d LIMIT 1", absint($message_id))
        );
        if ($track === '') return false;

        $urls = \Emsfb\Upload_Guard::response_attachment_urls($message);
        if ($urls === false) return false;
        foreach ($urls as $url) {
            if (!\Emsfb\Upload_Guard::response_attachment_is_reserved($url, $message_id, $track)) {
                return false;
            }
        }

        return $urls;
    }

    public function set_replyMessage_id_Emsfb() {
        $text = ["error405","error403","somethingWentWrongPleaseRefresh","nAllowedUseHtml","messageSent","spprt"];
        $efbFunction = get_efbFunction();
        $lang= $efbFunction->text_efb($text);
         $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false)) {
            wp_send_json_error(array('code' => 'efb_nonce_expired'), 403);
        }
        if (!$currrent_user_can) {
            $response = ['success' => false, 'm' => $lang['error403']];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        $post_message = isset($_POST['message']) ? \efb_text_field( wp_unslash( $_POST['message'] ) ) : '';
        $operation_data=wp_unslash($_POST);
        $replay=\Emsfb\Form_Runtime::replay('admin_reply',0,$operation_data);
        if (is_wp_error($replay)) wp_send_json_error(array('code'=>$replay->get_error_code(),'m'=>$replay->get_error_message()),$replay->get_error_data()['status']);
        if ($replay instanceof \WP_REST_Response) wp_send_json($replay->get_data(),$replay->get_status());
        $post_id = isset($_POST['id']) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        if (empty($post_message) || empty($post_id)) {
            $response = ['success' => false, "m" => $lang['somethingWentWrongPleaseRefresh']];
            wp_send_json_success($response, 200);
        }
        if ($this->isHTML(json_encode($post_message))) {
            $response = ['success' => false, "m" => $lang['nAllowedUseHtml']];
            wp_send_json_success($response, 200);
        }
        $id =  ( int ) $post_id ;
        $id = preg_replace('/[,]+/','',$id);

        $m = \emsfb_json_normalize_efb($post_message);
        $message =json_decode($m);
				$valobj=[];
				$stated=1;
				foreach ($message as $k =>$f){
					$in_loop=true;
					if($stated==0){break;}
						switch ($f->type) {
							case 'allformat':
								$d = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
								$stated=1;
								if(isset($f->url) && strlen($f->url)>5 ){
									$stated=0;
									$ar = ['http://wwww.'.$d , 'https://wwww.'.$d ,'http://'.$d, 'https://'.$d ];
									$s = 0 ;
									foreach ($ar as  $r) {
										$c=strpos($f->url,$r);
										if(gettype($c)!='boolean' && $c==0) $s=1;
									}
										if($s==1 ){
											$stated=1;
											$f->url = sanitize_url($f->url);
										}else{
											$f->url="";
											$stated=0;
										}
								}
									$in_loop=false;
							break;
							default:
								$stated=0;
								if(isset($f->value) && $f->id_=="message"){
									$stated=1;
									$f->value = \efb_text_field($f->value);
								}
								$in_loop=false;
							break;
						}
						if($stated==0){
							$response = array( 'success' => false  , 'm'=>$lang['error405']);
							wp_send_json_success($response, 200);
						}
				}
				$response_attachment_urls = $this->dashboard_response_attachments_are_reserved_efb($message, $id);
				if ($response_attachment_urls === false) {
					wp_send_json_success(array(
						'success' => false,
						'm' => esc_html__('The response attachment could not be verified. Please attach the file again.', 'easy-form-builder'),
					), 200);
				}
                $m = json_encode($message,JSON_UNESCAPED_UNICODE);
				$m = str_replace('"', '\\"', $m);
                if(empty($this->db)){
                    global $wpdb;
                    $this->db = $wpdb;
                }
        $table_name = $this->db->prefix . "emsfb_msg_";
        $ticket_msg = strpos($m , '"type\":\"closed\"') ? 4 : (strpos($m , '"type\":\"opened\"') ? 1 : 0);
        if($ticket_msg){
            $r = $this->db->update($table_name, ['read_' => $ticket_msg], ['msg_id' => $id]);
        }
        $table_name = $this->db->prefix . "emsfb_rsp_";
        // F13: the replying administrator's address follows the entry's form setting too.
        $form_id_efb = (int) $this->db->get_var($this->db->prepare("SELECT form_id FROM `{$this->db->prefix}emsfb_msg_` WHERE msg_id = %d", $id));
        $ip = class_exists('\Emsfb\Privacy') ? \Emsfb\Privacy::store_ip($this->ip, $form_id_efb) : $this->ip;
        $guard=\Emsfb\Form_Runtime::begin('admin_reply',0,$operation_data);
        if (is_wp_error($guard)) wp_send_json_error(array('code'=>$guard->get_error_code(),'m'=>$guard->get_error_message()),$guard->get_error_data()['status']);
        if ($guard instanceof \WP_REST_Response) wp_send_json($guard->get_data(),$guard->get_status());
        $reply_key=$guard;
        $reply_inserted = $this->db->insert(
            $table_name,
            [
                'ip'      => $ip,
                'content' => \emsfb_text_for_table_efb('emsfb_rsp_', $m),
                'msg_id'  => $id,
                'rsp_by'  => get_current_user_id(),
                'read_'   => 1,
                'read_by' => '', 'reader_ip' => '',
                'date'    => wp_date('Y-m-d H:i:s')
            ]
        );
        if ($reply_inserted === false) {
            \Emsfb\Form_Runtime::abort($reply_key);
            \Emsfb\Request_Health::record('admin_reply',500,'server','storage_failed');
            wp_send_json_success(['success' => false, 'm' => $lang['somethingWentWrongPleaseRefresh']], 200);
        }
        \Emsfb\Request_Health::mark_saved();
        \Emsfb\Form_Runtime::finish($reply_key,array('success'=>true,'m'=>$lang['messageSent'],'by'=>wp_get_current_user()->display_name));
        if (!empty($response_attachment_urls)) {
            \Emsfb\Upload_Guard::release_pending_uploads($response_attachment_urls);
            \Emsfb\Upload_Guard::release_response_attachment_reservations($response_attachment_urls);
        }
        // A reply reads the entry (0, 3 → 1); it does not reopen a closed ticket or end a pending payment. Close / Reopen were written above.
        if (!$ticket_msg) {
            $this->db->query($this->db->prepare("UPDATE `{$this->db->prefix}emsfb_msg_` SET read_ = 1 WHERE msg_id = %d AND read_ IN (0,3)", $id));
        }
        $m        = $lang['messageSent'];
        /*
         * The viewer appends the new reply straight away instead of reloading,
         * so it needs the same name get_all_response_id_Emsfb() resolves from
         * rsp_by. Sending it back keeps that card identical to the one the
         * next reload renders, and stops the browser from having to guess the
         * author out of a payload where the typed row is not always first.
         */
        $current_user = wp_get_current_user();
        $response = [
            'success' => true,
            "m"       => $m,
            'by'      => $current_user && $current_user->exists() ? $current_user->display_name : $lang['spprt'],
            'date'    => class_exists('\\Emsfb\\Entries') ? \Emsfb\Entries::display_date(wp_date('Y-m-d H:i:s')) : '',
        ];
        $pro =$efbFunction->is_efb_pro(1);

        $efbFunction->response_to_user_by_msd_id($id ,$pro);
        wp_send_json_success($response, 200);
    }
    /** The global e-mail template's HTML as it is stored: no script, handler, script address or active element. */
    private static function clean_template_html_efb($v) {
        // Outlook-only comments: the cleaning below would leave their markup as text (WordPress 7.2).
        $v = preg_replace('/<!--\[if[^\]!]*\]>.*?(?:<|&lt;)!\[endif\]-->/is', '', $v);
        $v = preg_replace('/<\s*script[^>]*>.*?<\s*\/\s*script\s*>/is', '', $v);
        $v = preg_replace('/<\s*script[^>]*>/i', '', $v);
        $v = preg_replace('/\bon\w+\s*=\s*(["\'][^"]*["\']|[^\s>]+)/i', '', $v);
        $v = preg_replace('/javascript\s*:/i', '', $v);
        $v = preg_replace('/vbscript\s*:/i', '', $v);
        $v = preg_replace('/data\s*:\s*text\/html/i', '', $v);
        $v = preg_replace('/data\s*:\s*text\/javascript/i', '', $v);
        $v = preg_replace('/data\s*:\s*application\//i', '', $v);
        $v = preg_replace('/expression\s*\(/i', '', $v);
        $v = preg_replace('/-moz-binding\s*:/i', '', $v);
        $v = preg_replace('/behavior\s*:/i', '', $v);
        $v = preg_replace('/<\s*\/?(iframe|object|embed|form|input|textarea|button|select|svg|path|math|base|link|applet)[^>]*>/i', '', $v);
        return get_efbFunction()->sanitize_full_html_efb($v);
    }
    /**
     * The designer's data (URL-encoded JSON) as it is stored. Someone who may not post unfiltered HTML (a multisite's site
     * administrator) stores its markup cleaned like the rest of the template, and no data that cannot be read here ('');
     * data that is stored already stays as it is.
     */
    private static function designer_data_efb($data, $stored) {
        if (current_user_can('unfiltered_html') || strpos(str_replace('@efb@', '/', (string) $stored), 'EFBDATA:' . $data . ' ') !== false) return $data;
        $json = json_decode(urldecode($data));
        if (!is_object($json)) return '';
        $changed = strpos($data, '+') !== false; // the designer writes %20: PHP and the browser read the same
        $clean = static function (&$v, $k) use (&$clean, &$changed) {
            if (is_array($v) || is_object($v)) { foreach ($v as $key => &$x) $clean($x, $key); return; }
            if (!is_string($v) || !preg_match('#<[a-z/!?]#i', $v)) return;
            $c = $k === 'customSvg'
                ? str_replace('viewbox=', 'viewBox=', wp_kses($v, array_fill_keys(array('svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon'), array_fill_keys(array('xmlns', 'viewbox', 'width', 'height', 'fill', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'transform', 'opacity', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'points'), true))))
                : self::clean_template_html_efb($v);
            if ($c !== $v) { $v = $c; $changed = true; }
        };
        $clean($json, '');
        return $changed ? rawurlencode(wp_json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : $data;
    }
    public function set_settings_Emsfb() {
        $efbFunction = get_efbFunction();
        $ac= get_setting_Emsfb('decoded');
        $stored_active_code = is_object($ac) && isset($ac->activeCode) ? trim((string) $ac->activeCode) : '';
        $text = ["pleaseDoNotAddJsCode","emailTemplate","addSCEmailM","messageSent","activationNcorrect","error403","compatAdminOnly","somethingWentWrongPleaseRefresh","nAllowedUseHtml","PEnterMessage","licUnchecked","licKeptOther","licNotConfirmed","licGoneOther"];
        $lang= $efbFunction->text_efb($text);
        // The settings are the administrator's (QA4-002); the Emsfb capability keeps forms and entries.
        $currrent_user_can = $efbFunction->user_permission_efb_site_settings();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m = $lang[is_user_logged_in() && !$currrent_user_can ? 'compatAdminOnly' : 'error403'];
            $response = ['success' => false, 'm' => $m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        $post_message = isset($_POST['message']) ? wp_unslash( $_POST['message'] ) : '';
        if (empty($post_message)) {
            $m = $lang['PEnterMessage'];
            $response = ['success' => false, "m" => $m];
            wp_send_json_success($response, 200);
            die();
        }
        $m = \emsfb_json_decode_efb($post_message, true);
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $setting    = $post_message;
        $table_name = $this->db->prefix . "emsfb_setting";
        $email="";
        $em_st=false;
        if($m==null || gettype($m)!='array'){
            $m = $lang['somethingWentWrongPleaseRefresh'];
            $response = ['success' => false, "m" =>$m];
            wp_send_json_success($response, 200);
        }
        $active_code_is_valid = false;
        $active_code_was_removed = false;
        /* r8 A2, A3 (decision 23): the code the screen was loaded with comes back (activeCodeWas, never stored) only when
         * the owner cleared it and confirmed; an empty field without it (a stale tab) or an unconfirmed stored code keeps
         * the stored code and plan, and the rest is saved. */
        $code_was_sent = isset($m['activeCodeWas']) && is_scalar($m['activeCodeWas']);
        $code_was = $code_was_sent ? trim((string) $m['activeCodeWas']) : '';
        unset($m['activeCodeWas']);
        $code_kept = '';
        $code_gone_already = false;
        // P2 close-ux (decisions 22, 23): no verdict from the licence server (unreachable): the rest is saved, the stored
        // code and plan stay as they are (never dropped, never granted), and the screen says so.
        $licence_unchecked = false;
        $stored_package = is_object($ac) && isset($ac->package_type) && is_numeric($ac->package_type) ? (int) $ac->package_type : null;
        /* "NotFoundEl" is what the settings screen reports for a field it could
         * not read. Stored as a key it silently replaced a working Stripe or
         * PayPal secret (the payment then failed with HTTP 401), so keep the
         * saved value for any key field that arrives as that marker. */
        if (is_array($m) && class_exists('\Emsfb\Builder_Api')) {
            // A7: every key, not only the secrets; the stored value stays, a new key is dropped.
            $m = Builder_Api::drop_unread_setting_markers($m, $ac);
        } elseif (is_array($m)) {
            foreach (array('stripeSKey', 'stripePKey', 'paypalSKey', 'paypalPKey', 'secretKey', 'siteKey', 'apiKeyMap', 'activeCode') as $secret_key_efb) {
                if (isset($m[$secret_key_efb]) && $m[$secret_key_efb] === 'NotFoundEl') {
                    $m[$secret_key_efb] = (is_object($ac) && isset($ac->$secret_key_efb) && $ac->$secret_key_efb !== 'NotFoundEl') ? $ac->$secret_key_efb : '';
                }
            }
        }
        /* F12b D4: secrets are write-only. The screen never receives them (Admin::redact_settings()), so an empty
         * box, a mask ("••••", {"set":true}) or a missing key keeps the stored secret; "__clear__" removes it; any
         * other text replaces it. Gateway secrets (Stripe, PayPal) follow the same rule (they live in this row). */
        if (is_array($m) && class_exists('\Emsfb\Captcha\Registry')) {
            foreach (\Emsfb\Captcha\Admin::secret_keys() as $secret_key_efb) {
                $stored_secret_efb = is_object($ac) && isset($ac->$secret_key_efb) && is_scalar($ac->$secret_key_efb) ? (string) $ac->$secret_key_efb : '';
                if (array_key_exists($secret_key_efb, $m)) $m[$secret_key_efb] = \Emsfb\Captcha\Admin::secret_on_save($m[$secret_key_efb], $stored_secret_efb);
                elseif ($stored_secret_efb !== '') $m[$secret_key_efb] = $stored_secret_efb;
            }
        }
        // R6 G2-4: a Google mode with a new site or secret key loses its "keys refused" alert (the next check tells).
        if (is_array($m) && class_exists('\Emsfb\Captcha\Alert')) \Emsfb\Captcha\Alert::on_settings_save($m, $ac);
        /* SEC-05: the e-mail link key is the server's; the screen no longer gets it, so a stored key is kept. */
        if (is_array($m) && is_object($ac) && isset($ac->email_key) && is_string($ac->email_key) && strlen($ac->email_key) > 5) $m['email_key'] = $ac->email_key;
        elseif (is_array($m) && isset($m['email_key']) && class_exists('\Emsfb\Setting_Secrets')) $m['email_key'] = \Emsfb\Setting_Secrets::new_mail_key();
        /* F12b-L: a CAPTCHA add-on's settings (captcha_<id>) are saved by its own screen only. This window never
         * receives them (redact_settings()); anything posted under such a key is dropped here, so set_setting_Emsfb()'s
         * wipe guard keeps the stored value instead of a stale or empty copy. */
        if (is_array($m) && class_exists('\Emsfb\Captcha\Admin')) {
            $m = \Emsfb\Captcha\Admin::without_addon_keys($m);
        }
        // QA1-010: a number out of its range is refused (invalid_<key>, nothing saved), never clamped into it.
        $bad_efb = is_array($m) ? self::invalid_setting_number_efb($m, $ac) : null;
        if ($bad_efb) wp_send_json_success(array('success' => false, 'code' => 'invalid_' . $bad_efb[0], 'key' => $bad_efb[0], 'm' => sprintf(/* translators: %1$s, %2$s: the smallest and the largest number allowed */ __('Enter a whole number from %1$s to %2$s.', 'easy-form-builder'), number_format_i18n($bad_efb[1]), number_format_i18n($bad_efb[2]))), 200);
        foreach ($m as $key => $value) {
             if (in_array($key ,['emailSupporter','femail'])) {
                $value = sanitize_text_field($value);
                $m[$key] = sanitize_email($value);
                $email =  $value;
            }else if ($key == "activeCode" ) {
                if(strlen($value)<1){
                    /*
                     * A deliberately cleared field is a licence removal, but
                     * an already-empty Free/Free Plus field is not.  The
                     * distinction prevents an ordinary Free Plus settings save
                     * from being changed to Free while still removing every
                     * copy of a Pro key when an administrator explicitly
                     * clears it.
                     */
                    if ($stored_active_code !== '' && $code_was !== $stored_active_code) {
                        $m['activeCode'] = $stored_active_code;
                        $code_kept = 'licKeptOther';
                    } elseif ($stored_active_code !== '') {
                        $active_code_was_removed = true;
                        $m['activeCode'] = '';
                        $m['package_type'] = 2;
                        update_option('emsfb_pro', 2);
                        delete_option('emsfb_pro_activeCode');
                        delete_option('emsfb_pro_ac_date');
                        delete_option('emsfb_license_failed_since');
                        delete_option('emsfb_license_fail_reason');
                        delete_option('emsfb_license_suspend_notified');
                        // F21: no code, no expiry date, no reminder.
                        if (class_exists('\Emsfb\Renewal_Reminder')) \Emsfb\Renewal_Reminder::forget();
                    } elseif ($code_was_sent && $code_was !== '') {
                        // r10 B3: this page's code was already removed in another window and the owner removes it here
                        // too: the same result as one removal, so the stored plan stays (the page's own plan is stale).
                        $code_gone_already = true;
                    }
                    continue;
                }
                $m['activeCode'] = sanitize_text_field($value);
                /* r9 B2 (decision 23): the page sent back the code it was loaded with, unchanged, but the stored code was
                 * removed or changed in another window since: that other action stays (code, plan), the rest is saved and
                 * the answer says so. Never re-activated (or replaced) silently by a stale page. */
                if ($code_was_sent && $code_was !== '' && $m['activeCode'] === $code_was && $code_was !== $stored_active_code) {
                    $m['activeCode'] = $stored_active_code;
                    $code_kept = $stored_active_code === '' ? 'licGoneOther' : 'licKeptOther';
                    continue;
                }
                $state = $efbFunction->is_efb_pro($m['activeCode']);
                if ($state==true) {
                    $active_code_is_valid = true;
                    $m['package_type'] = 1;
                    $package_type = 1;
                    update_option('emsfb_pro', 1);
                } else if (!empty($efbFunction->license_no_verdict_efb)) {
                    $licence_unchecked = true;
                    $m['activeCode'] = $stored_active_code;
                    if ($stored_package !== null) $m['package_type'] = $stored_package; else unset($m['package_type']);
                } else if ($m['activeCode'] === $stored_active_code) {
                    $code_kept = 'licNotConfirmed'; // r8 A3: the stored code, not confirmed (paused, expired): kept, the rest saved
                } else {
                    $active_code_is_valid = false;
                    $m['package_type'] = 2;
                    $response = ['success' => false, "m" =>$lang['activationNcorrect']];
                    if(strlen($value) > 1){ wp_send_json_success($response, 200);}
                }
            }else if($key == 'package_type'){
                // Keep the validated Pro package even if payload contains stale package_type.
                if ($active_code_is_valid) {
                    $m[$key] = 1;
                    continue;
                }
                if ($active_code_was_removed) {
                    $m[$key] = 2;
                    continue;
                }
                if ($licence_unchecked || $code_kept || $code_gone_already) {
                    if ($stored_package !== null) $m[$key] = $stored_package; else unset($m[$key]);
                    continue;
                }
                $package_type = intval(sanitize_text_field($value));
                $m[$key] = in_array($package_type, [0, 1, 2, 3], true) ? $package_type : 2;
            }else if($key == "emailTemp"){
                if( strlen($value)>5  && strpos($value ,'shortcode_message')===false){
                    $response = ['success' => false, "m" =>$lang['addSCEmailM']];
                    wp_send_json_success($response, 200);
                }else if(strlen($value)<6 && strlen($value)>0 ){
                    $response = ['success' => false, "m" =>$lang['emailTemplate']];
                    wp_send_json_success($response, 200);
                }else if(strlen($value)>50001){
                    $response = ['success' => false, "m" =>$lang['addSCEmailM']];
                    wp_send_json_success($response, 200);
                }
                  $v = str_replace('@efb@' , '/', $value);
                  $stored = is_object($ac) && isset($ac->emailTemp) && is_string($ac->emailTemp) ? $ac->emailTemp : '';
                  $flat = static function ($t) { return preg_replace('/[\r\n\t]+/', '', str_replace('@efb@', '/', $t)); };
                  if ($v !== '' && $flat($v) === $flat($stored)) { // not edited (decision 23): kept as it is stored
                      $m[$key] = \Emsfb::normalize_email_template_quotes_efb($stored);
                      continue;
                  }

                  $efbdata_comment = '';
                  // The designer's data: URL-encoded JSON, so never white space, a quote or an angle bracket.
                  if (preg_match('/<!--\s*EFBDATA:([^\s<>"]+)\s*-->/', $v, $efb_match)) {
                      $v = rtrim(str_replace($efb_match[0], '', $v));
                      $efbdata_comment = self::designer_data_efb($efb_match[1], $stored);
                      if ($efbdata_comment !== '') $efbdata_comment = '<!-- EFBDATA:' . $efbdata_comment . ' -->';
                  }

                  $v = self::clean_template_html_efb($v);
                  // Store the template without double quotes, as 4.3.0 did: older add-ons and
                  // older cores (after a rollback) read the raw settings JSON by stripping every
                  // backslash, which breaks on \". Attribute values keep their apostrophes.
                  $v = \Emsfb::normalize_email_template_quotes_efb($v);
                  // Without unfiltered_html the designer's data is the comment added below, nothing else.
                  while (!current_user_can('unfiltered_html') && strpos($v, 'EFBDATA:') !== false) $v = preg_replace('/<!--\s*EFBDATA:.*?-->|EFBDATA:/s', '', $v);

                  if ($efbdata_comment) {
                      $v .= "\n" . $efbdata_comment;
                  }

                  $m[$key] = str_replace('/' , '@efb@', $v);
            }else if($key == 'weeklyEmailReport'){
                if (class_exists('\Emsfb\Email_Monitor') && \Emsfb\Email_Monitor::can_manage_setting()) {
                    \Emsfb\Email_Monitor::update_enabled($value);
                }
                $m[$key] = class_exists('\Emsfb\Email_Monitor')
                    ? \Emsfb\Email_Monitor::is_enabled()
                    : true;
            }else if($key == 'emailStatsReport'){
                if (class_exists('\Emsfb\Email_Monitor') && \Emsfb\Email_Monitor::can_manage_email_stats()) {
                    \Emsfb\Email_Monitor::update_email_stats_enabled($value);
                }
                $m[$key] = class_exists('\Emsfb\Email_Monitor')
                    ? \Emsfb\Email_Monitor::is_email_stats_enabled()
                    : true;
            }else if($key == 'smtp'){
                // Turning the switch on by hand is the owner's confirmation:
                // record it as theirs, dated, unless a check already proved
                // sending works (that record is better evidence than a click).
                // Only a real off -> on change is one: saving another setting
                // with the switch already on confirms nothing, and must not
                // re-date an old confirmation over a newer failed probe.
                $was_on = function_exists('emsfb_is_email_sending_enabled_efb') && emsfb_is_email_sending_enabled_efb($ac);
                if(isset($value) && in_array($value,[1,true,'true','1']) && !$was_on){
                    // Decided on the record the state rests on (the last
                    // verdict when the one on file only started or broke). A
                    // passing measured check or an earlier owner confirmation
                    // stays; anything else - including the automated probe's
                    // pass, which is not the owner's - gets the owner's record.
                    $owner = class_exists('\Emsfb\Email_Monitor') ? \Emsfb\Email_Monitor::owner_status_record() : get_option('emsfb_email_status', []);
                    $keeps = is_array($owner) && isset($owner['status']) && 'ok_set_smtp' === $owner['status']
                        && class_exists('\Emsfb\Email_Monitor') && \Emsfb\Email_Monitor::is_owner_verdict_record($owner);
                    if (!$keeps) {
                        update_option('emsfb_email_status', $this->build_email_ready_status_efb(true));
                    }
                }

            }else if(class_exists('\Emsfb\Privacy') && \Emsfb\Privacy::is_setting_key($key)){
                // F13: allow-listed values; only an administrator (manage_options) may
                // change them - automatic deletion is destructive. Others keep what is stored.
                $m[$key] = current_user_can('manage_options')
                    ? \Emsfb\Privacy::sanitize_setting($key, $value)
                    : \Emsfb\Privacy::setting($key, $ac);
            }else if(class_exists('\Emsfb\Revisions') && \Emsfb\Revisions::is_setting_key($key)){
                // F15: how many earlier versions of each form are kept (0 … 50; the plan's cap applies when read).
                $m[$key] = current_user_can('manage_options')
                    ? \Emsfb\Revisions::sanitize_setting($key, $value)
                    : (is_object($ac) && isset($ac->$key) ? \Emsfb\Revisions::sanitize_setting($key, $ac->$key) : (string) \Emsfb\Revisions::DEFAULT_KEEP);
            }else if($key == 'legacy_link_buttons'){
                // F16 phase 2: '1' keeps Next / Previous / Send as the old links (a theme that cannot live with <button>);
                // an administrator's choice (manage_options). Anything else is the default, '0'.
                if (current_user_can('manage_options') && $value !== null && $value !== '') $m[$key] = in_array($value, array(1, '1', true, 'true'), true) ? '1' : '0';
                elseif (is_object($ac) && isset($ac->$key)) $m[$key] = in_array($ac->$key, array(1, '1', true, 'true'), true) ? '1' : '0';
                else unset($m[$key]); // never saved: stays unsaved, so the theme's default still applies (P2 review builder)
            }else if(class_exists('\Emsfb\Entries') && \Emsfb\Entries::is_setting_key($key)){
                // F14: trash_days and ai_entries_access (assistants reading entries) are an administrator's choice.
                $m[$key] = current_user_can('manage_options')
                    ? \Emsfb\Entries::sanitize_setting($key, $value)
                    : \Emsfb\Entries::setting($key, $ac);
            }else if(class_exists('\Emsfb\Spam') && \Emsfb\Spam::is_setting_key($key)){
                // F12: anti-spam and CAPTCHA settings, allow-listed values; a key of the wrong shape keeps what is
                // stored. An administrator's choice (manage_options).
                $spam_val_efb = current_user_can('manage_options') ? \Emsfb\Spam::sanitize_setting($key, $value) : null;
                if ($spam_val_efb === null) {
                    if (is_object($ac) && isset($ac->$key)) $m[$key] = $ac->$key; else unset($m[$key]);
                } else {
                    $m[$key] = $spam_val_efb;
                }
            }else if($key == 'renewMail'){
                // F21: the renewal e-mail switch, '1' / '0'; an administrator's choice (manage_options).
                $m[$key] = class_exists('\Emsfb\Renewal_Reminder')
                    ? \Emsfb\Renewal_Reminder::sanitize_setting($value, is_object($ac) && isset($ac->renewMail) ? $ac->renewMail : null)
                    : (in_array($value, [0, '0', false, 'false'], true) ? '0' : '1');
            }else if($key == 'text' && is_array($value)){
                // Localization tab: phrase key => custom text. sanitize_text_field()
                // on the whole array stored "", so no custom text was ever kept.
                // Keys are camelCase phrase ids, so not sanitize_key().
                $m[$key] = array();
                foreach ($value as $text_key => $text_value) {
                    $text_key = preg_replace('/[^A-Za-z0-9_]/', '', (string) $text_key);
                    if ($text_key === '' || !is_scalar($text_value)) continue;
                    $m[$key][$text_key] = \efb_text_field((string) $text_value);
                }
                // L10N-1: only the phrases that differ from the defaults are stored (an update's new wording reaches the
                // others), with the stored phrases of an add-on that is not active.
                if (class_exists('\Emsfb\L10n_Overrides')) $m[$key] = \Emsfb\L10n_Overrides::for_save($m[$key], is_object($ac) && isset($ac->text) ? $ac->text : null);
            }else{
                $m[$key] = sanitize_text_field($value);
            }
        }

        if(isset($m['efb_version'])==false){
           $m['efb_version'] = EMSFB_PLUGIN_VERSION;
        }

        // F13: a settings page that does not send the privacy keys (an older cached
        // screen) must not reset them to the defaults.
        if (class_exists('\Emsfb\Privacy') && is_object($ac)) {
            foreach (array_keys(\Emsfb\Privacy::setting_defaults()) as $prv_key_efb) {
                if (!array_key_exists($prv_key_efb, $m) && isset($ac->$prv_key_efb)) {
                    $m[$prv_key_efb] = \Emsfb\Privacy::setting($prv_key_efb, $ac);
                }
            }
        }

        // F12: a settings page that does not send these keys keeps what is stored.
        if (class_exists('\Emsfb\Spam') && is_object($ac)) {
            foreach (array_keys(\Emsfb\Spam::SETTING_DEFAULTS) as $spam_key_efb) {
                if (!array_key_exists($spam_key_efb, $m) && isset($ac->$spam_key_efb)) $m[$spam_key_efb] = $ac->$spam_key_efb;
            }
        }

        // F21: a settings page that does not send renewMail (Free, an older cached screen) keeps what is stored.
        if (!array_key_exists('renewMail', $m) && is_object($ac) && isset($ac->renewMail)) {
            $m['renewMail'] = in_array($ac->renewMail, [0, '0', false, 'false'], true) ? '0' : '1';
        }

        // F14: a settings page that does not send these keys keeps what is stored.
        if (class_exists('\Emsfb\Entries') && is_object($ac)) {
            foreach (array_keys(\Emsfb\Entries::setting_defaults()) as $ent_key_efb) {
                if (!array_key_exists($ent_key_efb, $m) && isset($ac->$ent_key_efb)) {
                    $m[$ent_key_efb] = \Emsfb\Entries::setting($ent_key_efb, $ac);
                }
            }
        }

        // Add-ons are switched on and off on the Add-ons page only: the settings screen's copy of their flags may be old.
        foreach (class_exists('\Emsfb\Addon_Catalog') ? \Emsfb\Addon_Catalog::keys() : array() as $addon_key_efb) {
            if (is_object($ac) && isset($ac->$addon_key_efb)) $m[$addon_key_efb] = $ac->$addon_key_efb;
            elseif (!empty($m[$addon_key_efb])) unset($m[$addon_key_efb]);
        }

        if(isset($m['devMode'])){
            $dev_mode_value = in_array($m['devMode'], [true, 'true', 1, '1'], true) ? '1' : '0';
            update_option('emsfb_dev_mode', $dev_mode_value);
            unset($m['devMode']);
        }

        if ($active_code_is_valid) {
            $m['package_type'] = 1;
        } elseif ($active_code_was_removed) {
            $m['package_type'] = 2;
        } elseif ($licence_unchecked || $code_kept || $code_gone_already) {
            if ($stored_package !== null) $m['package_type'] = $stored_package; else unset($m['package_type']);
        }

        $setting = json_encode($m, JSON_UNESCAPED_UNICODE);
        $email = isset($m['emailSupporter']) ? $m['emailSupporter'] : wp_get_current_user()->user_email;
        $efbFunction->set_setting_Emsfb( $setting, $email );
        $m = $lang['messageSent'];
        $response = ['success' => true, "m" => $m];
        if ($licence_unchecked) { $response['licence_unchecked'] = true; $response['notice'] = $lang['licUnchecked']; }
        elseif ($code_kept) { $response['code_kept'] = 'licKeptOther' === $code_kept ? 'other' : ('licGoneOther' === $code_kept ? 'gone' : 'unconfirmed'); $response['notice'] = $lang[$code_kept]; }
        wp_send_json_success($response, 200);
    }

    public function get_ajax_track_admin() {

        $efbFunction = get_efbFunction();
        $ac= get_setting_Emsfb('decoded');

        $text = ["notFound","error403"];
        $lang= $efbFunction->text_efb($text);
         $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m = $lang['error403'];
            $response = ['success' => false, 'm' =>$m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_msg_";
        $table_name_rsp = $this->db->prefix . "emsfb_rsp_";
        $id = isset($_POST['value']) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';

        $value = $this->db->get_results($this->db->prepare("SELECT * FROM `$table_name` WHERE track = %s", $id));
        // BUG-03 (BUGS-FOUND 389): the list shows the date the way the entries screen does (Entries::display_date(),
        // the site's date and time format); `date` stays as stored (sorting, the CSV).
        $date_display_efb = static function ($rows) {
            if (!class_exists('\Emsfb\Entries')) return $rows;
            foreach ((array) $rows as $row) {
                if (is_object($row) && isset($row->date)) $row->date_display = \Emsfb\Entries::display_date((string) $row->date);
            }
            return $rows;
        };
        $value = $date_display_efb($value);

        if (count($value) > 0) {
            $code = 'efb'. $value[0]->msg_id;
			$code = wp_create_nonce($code);
            $response = ['success' => true, "ajax_value" => $value,'nonce_msg'=> $code , 'id'=>$value[0]->msg_id];
        }
        else {
            // F14 §18: the visitor's % and _ are literal (esc_like).
            $search_term = '%' . $this->db->esc_like($id) . '%';

            $sql_msg = $this->db->prepare(
                "SELECT DISTINCT m.* FROM {$table_name} m
                 WHERE m.track LIKE %s OR m.content LIKE %s",
                $search_term, $search_term
            );

            $sql_rsp = $this->db->prepare(
                "SELECT DISTINCT m.* FROM {$table_name} m
                 INNER JOIN {$table_name_rsp} r ON m.msg_id = r.msg_id
                 WHERE r.content LIKE %s",
                $search_term
            );

            // No parentheses around the two SELECTs: the same query for MySQL, and the SQLite integration (WordPress
            // Playground) refused the parenthesized form, so a partial search answered "Not found" there.
            $combined_sql = "$sql_msg UNION $sql_rsp ORDER BY date DESC";

            $value = $date_display_efb($this->db->get_results($combined_sql));

            if(count($value) > 0){
                $code = 'efb'. $value[0]->msg_id;
                $code = wp_create_nonce($code);
                $response = ['success' => true, "ajax_value" => $value,'nonce_msg'=> $code , 'id'=>$value[0]->msg_id];
            } else {
                $m = $lang['notFound'];
                $response = ['success' => false, "m" => $m];
            }
        }
        wp_send_json_success($response, 200);
    }
    public function clear_garbeg_admin() {
        $efbFunction = get_efbFunction();
        $ac= get_setting_Emsfb('decoded');
        $text = ["fileDeleted","error403"];
        $lang= $efbFunction->text_efb($text);
        // QA4-002: deleting files of the whole uploads folder is the administrator's.
        $currrent_user_can = $efbFunction->user_permission_efb_site_settings();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $m = $lang['error403'];
            $response = ['success' => false, 'm' =>$m];
            wp_send_json_success($response, 200);
            die("secure!");
        }
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        $table_name = $this->db->prefix . "emsfb_msg_";
        $value      = $this->db->get_results("SELECT content FROM `$table_name`");
        $urlsDB     = [];
        foreach ($value as $v) {
            if (strpos($v->content, 'url') !== false) {
                $jsn  = $v->content;
                $jsn  = \emsfb_json_normalize_efb($jsn);
                $json = json_decode($jsn);
                foreach ($json as $keyR => $row) {
                    foreach ($row as $key => $val) {
                        if ($key == "url" && $val != "" && gettype($val) == 'string') {
                            array_push($urlsDB, $val);
                        }
                    }
                }
            }
        }
        $upload_dir = wp_upload_dir();
        $files    = list_files($upload_dir['basedir']);
        $urlDBStr = json_encode($urlsDB);
        foreach ($files as &$file) {
            if (strpos($file, 'emsfb-PLG-') !== false) {
                $namfile = strrchr($file, '/');
                if (strpos($urlDBStr, $namfile) === false) {
                    wp_delete_file($file);
                }
            }
        }
        $m = $lang['fileDeleted'];
        $response = ['success' => true, "m" => $m];
        wp_send_json_success($response, 200);
    }
    public function check_email_server_admin() {
        $efbFunction = get_efbFunction();
        $ac= get_setting_Emsfb('decoded');
        $text = ["error403","emailServer"];
        $lang= $efbFunction->text_efb($text);
        $m = $lang['error403'];
        // QA4-002: the e-mail check writes the site's e-mail settings (recipient, sending switch).
        $currrent_user_can = $efbFunction->user_permission_efb_site_settings();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $response = ['success' => false, 'm' => $m];
            $this->email_tester_log_efb('ajax_forbidden', [
                'mode' => isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'start',
                'user_id' => get_current_user_id(),
            ]);
            wp_send_json_success($response, 200);
            die("secure!");
        }
        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'start';
        $this->email_tester_log_efb('ajax_request', [
            'mode' => $mode,
            'user_id' => get_current_user_id(),
            'site_url' => home_url(),
            'posted_email' => isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '',
            'posted_sender_email' => isset($_POST['sender_email']) ? sanitize_email(wp_unslash($_POST['sender_email'])) : '',
            'test_hash' => isset($_POST['test_hash']) ? sanitize_text_field(wp_unslash($_POST['test_hash'])) : '',
            'run_id' => isset($_POST['run_id']) ? sanitize_text_field(wp_unslash($_POST['run_id'])) : '',
        ]);
        if ($mode === 'result') {
            $test_hash = isset($_POST['test_hash']) ? sanitize_text_field(wp_unslash($_POST['test_hash'])) : '';
            $admin_email = isset($_POST['admin_email']) ? sanitize_email(wp_unslash($_POST['admin_email'])) : '';
            $response = $this->get_email_tester_result_efb($test_hash, $efbFunction, $ac, $admin_email);
            wp_send_json_success($response, 200);
        }

        $response = $this->start_email_tester_efb($efbFunction, $ac);
        wp_send_json_success($response, 200);
    }

    /**
     * Persist the recipient selected during the first-run setup before the
     * delivery test starts.  The email test must not be the only way to save
     * this value: a failed host check should never discard the admin's choice.
     */
    public function efb_save_onboarding_email() {
        $efbFunction = get_efbFunction();
        // QA4-002: the site's notification recipient is the administrator's.
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$efbFunction->user_permission_efb_site_settings()) {
            wp_send_json_error(array('message' => esc_html__('You do not have permission to update these settings.', 'easy-form-builder')), 403);
        }

        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        if (!is_email($email)) {
            wp_send_json_error(array('message' => esc_html__('Please enter a valid admin email address.', 'easy-form-builder')), 422);
        }

        $settings = get_setting_Emsfb('decoded');
        if (!is_object($settings)) {
            $settings = new \stdClass();
        }
        $settings->emailSupporter = $email;
        $efbFunction->set_setting_Emsfb($settings, $email);

        wp_send_json_success(array('email' => $email));
    }

    /** Mark the guided setup as seen without changing any plan or mail state. */
    public function efb_complete_onboarding() {
        $efbFunction = get_efbFunction();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$efbFunction->user_permission_efb_admin_dashboard()) {
            wp_send_json_error(array('message' => esc_html__('You do not have permission to complete setup.', 'easy-form-builder')), 403);
        }

        emsfb_complete_onboarding_efb();
        wp_send_json_success(array('completed' => true));
    }

    /**
     * The admin closed the email step (x or Escape) without running the
     * delivery test. That is a deliberate "not now", and the step used to
     * reopen on every Panel and Create load until a test was run. The test
     * stays available in General Settings, and the builder keeps warning while
     * email sending is off.
     *
     * Kept apart from completion: emsfb_onboarding_completed_at still means a
     * test actually ran. A plan that was never saved is not affected - the
     * plan chooser keeps coming back on its own until one is.
     */
    public function efb_dismiss_onboarding() {
        $efbFunction = get_efbFunction();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$efbFunction->user_permission_efb_admin_dashboard()) {
            wp_send_json_error(array('message' => esc_html__('You do not have permission to complete setup.', 'easy-form-builder')), 403);
        }

        $dismissed = false;
        if ((bool) get_option('emsfb_onboarding_pending', false)) {
            update_option('emsfb_onboarding_pending', 0, false);
            update_option('emsfb_onboarding_dismissed_at', current_time('mysql'), false);
            $dismissed = true;
            // Activation held the automated probe back so it would not spend
            // the free daily check before the owner's click. The owner chose
            // not to check: run it now, so the builder can say what it found.
            if (class_exists('\Emsfb\Email_Monitor')) {
                \Emsfb\Email_Monitor::schedule_probe_after_skip();
            }
        }
        wp_send_json_success(array('dismissed' => $dismissed));
    }

    /**
     * The owner answered "my host can send email" in the form builder.
     *
     * That is the "This site can send emails" switch turned on by the person
     * who owns the hosting, so it goes through the same setting - stored as a
     * real boolean, never the number 1 that marks a pre-4.1.2 site - and
     * leaves a dated record of its own kind. No measurement is claimed: the
     * record says who answered and when, so the builder, the wizard and the
     * admin notice can tell it from a check that was actually run.
     *
     * Only an administrator may do this: a form editor with the Emsfb
     * capability can build forms, but switching every notification of the
     * site on is not theirs to decide.
     */
    public function efb_confirm_email_sending() {
        $efbFunction = get_efbFunction();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('You do not have permission to update these settings.', 'easy-form-builder')), 403);
        }

        $ac = get_setting_Emsfb('decoded');
        if (!is_object($ac)) {
            $ac = new \stdClass();
        }
        $ac->smtp = true;
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        if (is_email($email)) {
            $ac->emailSupporter = $email;
        }
        $efbFunction->set_setting_Emsfb($ac, is_email($email) ? $email : '');
        update_option('emsfb_email_status', $this->build_email_ready_status_efb(true));

        wp_send_json_success(array(
            'confirmed' => true,
            'delivery'  => class_exists('\Emsfb\Email_Monitor') ? \Emsfb\Email_Monitor::get_delivery_state() : array(),
        ));
    }

    private function start_email_tester_efb($efbFunction, $ac) {
        $admin_email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        if (!is_email($admin_email)) {
            $validation_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Invalid email address', 'easy-form-builder'),
                    'description' => esc_html__('Please enter a valid email address.', 'easy-form-builder'),
                    'id' => 'invalid_admin_email'
                ],
                'details' => [
                    'stage' => 'validation',
                    'test_timestamp' => current_time('mysql', true),
                    'reason' => 'invalid_admin_email',
                ]
            ];
            $this->email_tester_log_efb('start_validation_failed', [
                'reason' => 'invalid_admin_email',
                'admin_email' => $admin_email,
            ]);
            update_option('emsfb_email_status', $validation_error);
            return [
                'success' => false,
                'm' => esc_html__('Please enter a valid email address.', 'easy-form-builder'),
                'stage' => 'validation',
                'reason' => 'invalid_input'
            ];
        }

        // The owner is running the check themselves now; the probe activation
        // queued for the same minute would only spend the site's free daily
        // quota ahead of them.
        if (class_exists('\Emsfb\Email_Monitor')) {
            \Emsfb\Email_Monitor::cancel_pending_lifecycle_test();
        }

        $sender_email = isset($_POST['sender_email']) ? sanitize_email(wp_unslash($_POST['sender_email'])) : '';
        if (!is_email($sender_email)) {
            $sender_email = $this->get_default_sender_email_efb($ac);
        }
        if (!is_email($sender_email)) {
            $validation_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Invalid sender email', 'easy-form-builder'),
                    'description' => esc_html__('The sender email address is not valid.', 'easy-form-builder'),
                    'id' => 'invalid_sender_email'
                ],
                'details' => [
                    'stage' => 'validation',
                    'test_timestamp' => current_time('mysql', true),
                    'reason' => 'invalid_sender_email',
                ]
            ];
            $this->email_tester_log_efb('start_validation_failed', [
                'reason' => 'invalid_sender_email',
                'admin_email' => $admin_email,
                'sender_email' => $sender_email,
            ]);
            update_option('emsfb_email_status', $validation_error);
            return [
                'success' => false,
                'm' => esc_html__('The sender email address is not valid.', 'easy-form-builder'),
                'stage' => 'validation',
                'reason' => 'invalid_input'
            ];
        }

        $start = $this->request_email_tester_start_efb($sender_email, $admin_email, $efbFunction);
        if (empty($start['success'])) {
            $api_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Email tester service error', 'easy-form-builder'),
                    'description' => isset($start['m']) ? sanitize_text_field($start['m']) : esc_html__('Could not start email test.', 'easy-form-builder'),
                    'id' => 'service_start_error'
                ],
                'details' => [
                    'stage' => isset($start['stage']) ? $start['stage'] : '',
                    'test_timestamp' => current_time('mysql', true),
                    'code' => isset($start['code']) ? $start['code'] : null,
                ]
            ];
            $this->email_tester_log_efb('start_failed_before_mail', [
                'run_id' => $this->email_tester_current_run_id_efb(),
                'stage' => isset($start['stage']) ? $start['stage'] : '',
                'message' => isset($start['m']) ? $start['m'] : '',
                'code' => isset($start['code']) ? $start['code'] : null,
                'test' => isset($start['test']) ? $start['test'] : null,
            ]);
            update_option('emsfb_email_status', $api_error);
            return $start;
        }

        $test = isset($start['test']) && is_array($start['test']) ? $start['test'] : [];
        $recipient_email = isset($test['recipient_email']) ? sanitize_email($test['recipient_email']) : '';
        $email_subject = isset($test['email_subject']) ? str_replace(["\r", "\n"], '', (string) $test['email_subject']) : '';
        $test_hash = isset($test['test_hash']) ? sanitize_text_field($test['test_hash']) : '';

        if (!is_email($recipient_email) || empty($email_subject) || !$this->is_valid_email_test_hash_efb($test_hash)) {
            $payload_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Invalid service response', 'easy-form-builder'),
                    'description' => esc_html__('The email tester service returned an invalid response.', 'easy-form-builder'),
                    'id' => 'invalid_service_payload'
                ],
                'details' => [
                    'stage' => 'start',
                    'test_timestamp' => current_time('mysql', true),
                ]
            ];
            $this->email_tester_log_efb('start_invalid_service_payload', [
                'recipient_email' => $recipient_email,
                'email_subject' => $email_subject,
                'test_hash' => $test_hash,
                'test' => $test,
            ]);
            update_option('emsfb_email_status', $payload_error);
            return [
                'success' => false,
                'm' => esc_html__('The email tester service returned an invalid response.', 'easy-form-builder'),
                'stage' => 'start',
                'reason' => 'invalid_response',
                'test' => $test
            ];
        }

        set_transient('emsfb_email_test_to_' . md5($test_hash), $admin_email, DAY_IN_SECONDS);
        $headers = [
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $sender_email,
            'X-EFB-Test-Hash: ' . $test_hash,
        ];
        $message = sprintf(
            '<p>Easy Form Builder email delivery test.</p><p>Site: %s</p><p>Test hash: %s</p><p>Short hash: %s</p>',
            esc_html(home_url()),
            esc_html($test_hash),
            esc_html(isset($test['short_hash']) ? $test['short_hash'] : '')
        );

        $this->email_tester_log_efb('wp_mail_before_send', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'expected_to' => $recipient_email,
            'expected_from' => $sender_email,
            'admin_email' => $admin_email,
            'expected_subject' => $email_subject,
            'test_hash' => $test_hash,
            'short_hash' => isset($test['short_hash']) ? $test['short_hash'] : '',
            'headers' => $headers,
        ]);

        $last_mail_error = null;
        $actual_mail = null;
        $mail_error_listener = function($wp_error) use (&$last_mail_error) {
            if ($wp_error instanceof \WP_Error) {
                $last_mail_error = [
                    'code' => $wp_error->get_error_code(),
                    'message' => $wp_error->get_error_message(),
                    'data' => $wp_error->get_error_data(),
                ];
            }
        };
        // The check goes out exactly like a form email: the From header above,
        // and whatever an SMTP plugin forces on top of it. It used to force its
        // own From and envelope sender at the highest priority, which beat the
        // SMTP plugin's "force From" - so on Microsoft 365 (which refuses to
        // send as another address) the check failed while form emails arrived.
        $phpmailer_listener = function($phpmailer) use (&$actual_mail, $test_hash) {
            if (is_object($phpmailer)) {
                $actual_mail = $this->email_tester_collect_phpmailer_state_efb($phpmailer, $test_hash);
            }
        };
        add_action('wp_mail_failed', $mail_error_listener);
        add_action('phpmailer_init', $phpmailer_listener, PHP_INT_MAX);
        $sent = wp_mail($recipient_email, $email_subject, $message, $headers);
        remove_action('phpmailer_init', $phpmailer_listener, PHP_INT_MAX);
        remove_action('wp_mail_failed', $mail_error_listener);

        $this->email_tester_log_efb('wp_mail_after_send', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'sent' => $sent ? true : false,
            'expected_to' => $recipient_email,
            'expected_from' => $sender_email,
            'expected_subject' => $email_subject,
            'test_hash' => $test_hash,
            'mail_error' => $last_mail_error,
            'actual_phpmailer' => $actual_mail,
            'actual_matches_expected' => [
                'to' => is_array($actual_mail) && isset($actual_mail['to']) ? in_array($recipient_email, (array) $actual_mail['to'], true) : false,
                'from' => is_array($actual_mail) && isset($actual_mail['from']) ? hash_equals((string) $sender_email, (string) $actual_mail['from']) : false,
                'subject' => is_array($actual_mail) && isset($actual_mail['subject']) ? hash_equals((string) $email_subject, (string) $actual_mail['subject']) : false,
                'hash_header' => is_array($actual_mail) && !empty($actual_mail['has_expected_hash_header']),
            ],
        ]);
        // Tell the service what wp_mail() did, before anything else happens. It
        // is the one fact that separates "this site cannot send email" from
        // "this site sent the email and something afterwards lost it", and
        // without it the service has to describe both the same vague way.
        $handoff = $this->report_email_tester_handoff_efb($test_hash, (bool) $sent, $last_mail_error, $actual_mail);

        /*
         * A delivery test has now actually run on this site, which is the whole
         * job of the first-run guide - so the guide is over, whatever wp_mail()
         * decided. Recording it here rather than on a "Finish setup" click is
         * what makes it stick: the admin can read the report and walk away, or
         * close the tab while the result is still being polled, and the wizard
         * will not reopen on their next admin page. A failed send is a result
         * too; it is retried from General Settings, not from the wizard.
         */
        emsfb_complete_onboarding_efb();

        if (!$sent) {
            $failure_status = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('WordPress could not send the email', 'easy-form-builder'),
                    'description' => esc_html__('The message never left your website: WordPress reported an error while trying to send it. This is the one case where the fix really is on the WordPress or hosting side - usually an SMTP plugin, or PHP mail disabled by the host.', 'easy-form-builder'),
                    'id' => 'mail_function_failed'
                ],
                'details' => [
                    'stage' => 'send',
                    'send_stage' => 'wp_mail_failed',
                    'test_timestamp' => current_time('mysql', true),
                    'error' => $last_mail_error,
                    'handoff_reported' => is_array($handoff) && !empty($handoff['success']),
                ]
            ];
            $this->email_tester_log_efb('wp_mail_failed_save_status', $failure_status);
            update_option('emsfb_email_status', $failure_status);
            // A check measures delivery; it never switches sending off. The
            // result says what to fix, and the switch stays where the owner left it.
            $sending_turned_off = false;

            return [
                'success' => false,
                'm' => esc_html__('WordPress could not send the test email. The message never left your website, so nothing was delivered.', 'easy-form-builder'),
                'stage' => 'send',
                'send_stage' => 'wp_mail_failed',
                'reason' => 'wp_mail_failed',
                'sending_turned_off' => $sending_turned_off,
                'mail_error' => is_array($last_mail_error) && !empty($last_mail_error['message'])
                    ? sanitize_text_field((string) $last_mail_error['message'])
                    : '',
                'test' => $test
            ];
        }

        $this->email_tester_log_efb('start_completed_test_ready_to_poll', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'test_hash' => $test_hash,
            'recipient_email' => $recipient_email,
            'sender_email' => $sender_email,
            'email_subject' => $email_subject,
            'check_after_seconds' => isset($test['check_after_seconds']) ? $test['check_after_seconds'] : null,
            'expires_in_seconds' => isset($test['expires_in_seconds']) ? $test['expires_in_seconds'] : null,
        ]);

        $pending_status = [
            'status' => 'warning',
            'message' => [
                'title' => esc_html__('Email test is waiting for delivery confirmation', 'easy-form-builder'),
                'description' => esc_html__('WordPress sent the test email. Easy Form Builder is waiting for the delivery result before marking email as ready.', 'easy-form-builder'),
                'id' => 'email_test_pending'
            ],
            'details' => [
                'stage' => 'sent',
                'send_stage' => 'handed_off',
                'test_timestamp' => current_time('mysql', true),
                'test_hash' => $test_hash,
                'recipient_email' => $recipient_email,
                'sender_email' => $sender_email,
                'handoff_reported' => is_array($handoff) && !empty($handoff['success']),
            ]
        ];
        update_option('emsfb_email_status', $pending_status);

        return [
            'success' => true,
            'm' => isset($start['m']) ? $start['m'] : esc_html__('WordPress accepted and sent the test email. Waiting for it to arrive.', 'easy-form-builder'),
            'stage' => 'sent',
            'send_stage' => 'handed_off',
            'test' => $test
        ];
    }

    /**
     * Active page caching plugin names, for the tester service to decide
     * whether the administrator report needs the cache exclusion notice.
     *
     * Only this test (the first-run guide and the manual test in settings)
     * sends it; the weekly report never warns about caching. Returns '' when
     * the site runs no known page caching plugin, capped to the width of the
     * column the service stores the value in.
     *
     * @return string
     */
    private function active_cache_plugins_names_efb() {
        return \Emsfb::cache_plugins_names();
    }

    /**
     * Post a /start request and decode the response.
     *
     * @param array $body Request body.
     * @return array{request:array|WP_Error,code:int,raw:string,data:array|null}
     */
    private function email_tester_post_start_efb($body) {
        $this->email_tester_log_efb('start_request_before_remote', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'endpoint' => $this->email_tester_endpoint_efb('/start'),
            'body' => $body,
        ]);

        $request = $this->email_tester_remote_request_efb('POST', '/start', [
            'timeout' => 20,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($request)) {
            $this->email_tester_log_efb('start_request_wp_error', [
                'run_id' => $this->email_tester_current_run_id_efb(),
                'message' => $request->get_error_message(),
                'code' => $request->get_error_code(),
            ]);

            return ['request' => $request, 'code' => 0, 'raw' => '', 'data' => null];
        }

        $code = (int) wp_remote_retrieve_response_code($request);
        $raw_body = wp_remote_retrieve_body($request);
        $data = json_decode($raw_body, true);
        $this->email_tester_log_efb('start_response', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'http_code' => $code,
            'body' => $data,
            'raw_body' => is_array($data) ? null : $raw_body,
        ]);

        return [
            'request' => $request,
            'code' => $code,
            'raw' => $raw_body,
            'data' => is_array($data) ? $data : null,
        ];
    }

    /**
     * Whether the service refused the request because of an argument it does
     * not know yet, which is what an older service does with caching_plugins.
     *
     * @param int        $code HTTP status.
     * @param array|null $data Decoded response.
     * @return bool
     */
    private function email_tester_start_rejected_unknown_field_efb($code, $data) {
        if ((400 !== $code && 413 !== $code) || !is_array($data)) {
            return false;
        }

        $error_code = isset($data['code']) ? (string) $data['code'] : '';

        return in_array($error_code, [
            'api_guard_unknown_body_arg',
            'api_guard_too_many_body_args',
            'api_guard_body_arg_too_large',
        ], true);
    }

    private function request_email_tester_start_efb($sender_email, $admin_email, $efbFunction) {
        $body = [
            'site_url' => home_url(),
            'sender_email' => $sender_email,
            'admin_email' => $admin_email,
            'plugin' => 'easy-form-builder',
            'plugin_version' => defined('EMSFB_PLUGIN_VERSION') ? EMSFB_PLUGIN_VERSION : '',
            'wp_version' => get_bloginfo('version'),
            // PHP_VERSION, not phpversion(): the latter is on the list a host
            // can disable through disable_functions, and calling it there is a
            // fatal that would kill the whole test before it starts.
            'php_version' => PHP_VERSION,
            'language' => get_locale(),
            'license_type' => $efbFunction->is_efb_pro(1) ? 'pro' : 'free',
            'license_key' => '',
        ];

        // Only sent on a site that actually runs a caching plugin: an empty
        // value would carry no information and would still be an argument an
        // older service does not accept.
        $caching_plugins = $this->active_cache_plugins_names_efb();
        if ('' !== $caching_plugins) {
            $body['caching_plugins'] = $caching_plugins;
        }

        $response = $this->email_tester_post_start_efb($body);

        if (is_wp_error($response['request'])) {
            return [
                'success' => false,
                'm' => $response['request']->get_error_message(),
                'stage' => 'start',
                'reason' => 'tester_unreachable'
            ];
        }

        $code = $response['code'];
        $data = $response['data'];

        if (null === $data) {
            return [
                'success' => false,
                'm' => esc_html__('The email tester service returned an invalid JSON response.', 'easy-form-builder'),
                'stage' => 'start',
                'reason' => 'invalid_response',
                'code' => $code
            ];
        }

        if ($code < 200 || $code >= 300 || empty($data['success'])) {
            // A service that predates the caching notice rejects caching_plugins
            // as an unknown argument. Losing the notice is acceptable, losing
            // the test is not, so the request is repeated without the field.
            if (isset($body['caching_plugins']) && $this->email_tester_start_rejected_unknown_field_efb($code, $data)) {
                $retry_body = $body;
                unset($retry_body['caching_plugins']);

                $this->email_tester_log_efb('start_retry_without_cache_plugins', [
                    'run_id' => $this->email_tester_current_run_id_efb(),
                    'http_code' => $code,
                ]);
                $retry = $this->email_tester_post_start_efb($retry_body);

                if (!is_wp_error($retry['request'])
                    && is_array($retry['data'])
                    && $retry['code'] >= 200 && $retry['code'] < 300
                    && !empty($retry['data']['success'])) {
                    return [
                        'success' => true,
                        'm' => isset($retry['data']['message']) ? sanitize_text_field($retry['data']['message']) : '',
                        'stage' => 'start',
                        'test' => $retry['data'],
                    ];
                }

                // The retry is the real attempt once caching_plugins is gone,
                // so its outcome - a network error, a timeout, a rate limit -
                // is what the administrator must see. Reporting the first
                // "unknown field" refusal instead would hide the actual reason.
                if (is_wp_error($retry['request'])) {
                    return [
                        'success' => false,
                        'm' => $retry['request']->get_error_message(),
                        'stage' => 'start',
                        'reason' => 'tester_unreachable',
                    ];
                }
                $code = $retry['code'];
                $data = is_array($retry['data']) ? $retry['data'] : $data;
            }

            return [
                'success' => false,
                'm' => isset($data['message']) ? sanitize_text_field($data['message']) : esc_html__('The email tester service could not start the test.', 'easy-form-builder'),
                // The card shows the service's own sentence to the owner only
                // when the service wrote one; the plugin's fallback is jargon.
                'service_message' => isset($data['message']) && '' !== trim((string) $data['message']),
                'stage' => 'start',
                'reason' => 'service_refused',
                'code' => $code,
                'test' => $data
            ];
        }

        return [
            'success' => true,
            'm' => isset($data['message']) ? sanitize_text_field($data['message']) : '',
            'stage' => 'start',
            'test' => $data,
        ];
    }

    private function get_email_tester_result_efb($test_hash, $efbFunction, $ac, $admin_email = '') {
        if (!$this->is_valid_email_test_hash_efb($test_hash)) {
            $validation_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Invalid test hash', 'easy-form-builder'),
                    'description' => esc_html__('The email test hash is not valid.', 'easy-form-builder'),
                    'id' => 'invalid_test_hash'
                ],
                'details' => [
                    'stage' => 'result',
                    'test_timestamp' => current_time('mysql', true),
                    'reason' => 'invalid_test_hash',
                ]
            ];
            $this->email_tester_log_efb('result_validation_failed', [
                'reason' => 'invalid_test_hash',
                'test_hash' => $test_hash,
            ]);
            update_option('emsfb_email_status', $validation_error);
            return [
                'success' => false,
                'm' => esc_html__('The email test hash is not valid.', 'easy-form-builder'),
                'stage' => 'result',
                'reason' => 'invalid_input'
            ];
        }

        $this->email_tester_log_efb('result_request_before_remote', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'endpoint' => $this->email_tester_endpoint_efb('/result/' . rawurlencode($test_hash)),
            'test_hash' => $test_hash,
        ]);

        $request = $this->email_tester_remote_request_efb('GET', '/result/' . rawurlencode($test_hash), [
            'timeout' => 20,
            'headers' => [
                'Accept' => 'application/json',
            ],
        ]);

        if (is_wp_error($request)) {
            /* No HTTP conversation happened at all, so this says nothing about
             * whether the mail-testing service is up. Printing the raw cURL
             * error under a title that names our service sent people to check
             * a status page when the thing to check was their own host's
             * outbound access. The technical string is kept in details, where
             * it belongs. */
            $request_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Your site could not connect', 'easy-form-builder'),
                    'description' => esc_html__('No connection could be opened from your site to our mail testing service. This is usually outbound traffic blocked by your server or its network - some hosts block connections to other countries - rather than a problem with the service. Your hosting provider can confirm it.', 'easy-form-builder'),
                    'id' => 'service_request_error'
                ],
                'details' => [
                    'stage' => 'result',
                    'test_timestamp' => current_time('mysql', true),
                    'code' => $request->get_error_code(),
                    'transport_error' => $request->get_error_message(),
                ]
            ];
            $this->email_tester_log_efb('result_request_wp_error', [
                'run_id' => $this->email_tester_current_run_id_efb(),
                'test_hash' => $test_hash,
                'message' => $request->get_error_message(),
                'code' => $request->get_error_code(),
            ]);
            update_option('emsfb_email_status', $request_error);
            return [
                'success' => false,
                'm' => $request->get_error_message(),
                'stage' => 'result',
                'reason' => 'tester_unreachable'
            ];
        }

        $code = (int) wp_remote_retrieve_response_code($request);
        $raw_body = wp_remote_retrieve_body($request);
        $data = json_decode($raw_body, true);
        $this->email_tester_log_efb('result_response', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'http_code' => $code,
            'test_hash' => $test_hash,
            'body' => $data,
            'raw_body' => is_array($data) ? null : $raw_body,
        ]);
        if (!is_array($data)) {
            $parse_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Invalid service response', 'easy-form-builder'),
                    'description' => esc_html__('The email tester service returned an invalid JSON response.', 'easy-form-builder'),
                    'id' => 'invalid_json_response'
                ],
                'details' => [
                    'stage' => 'result',
                    'test_timestamp' => current_time('mysql', true),
                    'http_code' => $code,
                ]
            ];
            update_option('emsfb_email_status', $parse_error);
            return [
                'success' => false,
                'm' => esc_html__('The email tester service returned an invalid JSON response.', 'easy-form-builder'),
                'stage' => 'result',
                'reason' => 'invalid_response',
                'code' => $code
            ];
        }

        $this->email_tester_log_efb('result_status_interpreted', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'http_code' => $code,
            'test_hash' => $test_hash,
            'status' => isset($data['status']) ? $data['status'] : '',
            'analysis_stage' => isset($data['analysis_stage']) ? $data['analysis_stage'] : '',
            'success' => !empty($data['success']),
            'can_send_email' => !empty($data['can_send_email']),
            'failure_reason' => isset($data['delivery']['failure_reason']) ? $data['delivery']['failure_reason'] : '',
        ]);

        if ($code < 200 || $code >= 300) {
            $http_error = [
                'status' => 'error',
                'message' => [
                    'title' => esc_html__('Service error', 'easy-form-builder'),
                    'description' => isset($data['message']) ? sanitize_text_field($data['message']) : esc_html__('The email tester service could not return the result.', 'easy-form-builder'),
                    'id' => 'service_http_error'
                ],
                'details' => [
                    'stage' => 'result',
                    'test_timestamp' => current_time('mysql', true),
                    'http_code' => $code,
                ]
            ];
            update_option('emsfb_email_status', $http_error);
            return [
                'success' => false,
                'm' => isset($data['message']) ? sanitize_text_field($data['message']) : esc_html__('The email tester service could not return the result.', 'easy-form-builder'),
                'stage' => 'result',
                'reason' => 'service_http_error',
                'code' => $code,
                'result' => $data
            ];
        }

        // Save test result to emsfb_email_status for all scenarios
        $this->save_email_tester_result_to_status_efb($data, $efbFunction, $ac, $test_hash);

        // A check measures delivery; it never switches sending off. A failed or
        // spam-scored check leaves the switch where the owner left it, and the
        // result card says what to fix. (Kept in the reply for older clients.)
        $data['sending_turned_off'] = false;

        $email_report = $this->maybe_request_email_tester_no_delivery_report_efb($test_hash, $data, $admin_email);
        if (is_array($email_report)) {
            $data['email_report'] = $email_report;
        }

        if ($this->is_email_delivery_confirmed_efb($data)) {
            // Once per test: the full-report polls that follow the quick-stage
            // verdict must not turn the switch back on after the owner turned
            // it off in the meantime.
            $marked_key = 'emsfb_email_ready_marked_' . md5((string) $test_hash);
            if (!get_transient($marked_key)) {
                // The recipient is the address this site started the check with, never one from the answer.
                $this->mark_email_server_as_ready_efb($efbFunction, $ac, (string) get_transient('emsfb_email_test_to_' . md5((string) $test_hash)), false);
                set_transient($marked_key, 1, HOUR_IN_SECONDS);
            }
        }

        return [
            'success' => !empty($data['success']),
            'm' => isset($data['message']) ? sanitize_text_field($data['message']) : '',
            'stage' => 'result',
            'result' => $data
        ];
    }

    private function save_email_tester_result_to_status_efb($test_result, $efbFunction, $ac, $test_hash = '') {
        if (!is_array($test_result)) {
            return;
        }

        // A delivered probe with a very low deliverability score is not a
        // working mail setup: the message arrived at the tester mailbox, but
        // real form emails would be filtered as spam. Email_Monitor owns that
        // threshold so the panel, the dashboard notice and the weekly report
        // never disagree about what "can send email" means.
        $delivery_confirmed = $this->is_email_delivery_confirmed_efb($test_result);
        $score_too_low = !$delivery_confirmed
            && class_exists('\Emsfb\Email_Monitor')
            && \Emsfb\Email_Monitor::is_delivery_score_too_low($test_result);

        // What the service concluded about the send itself. "Nothing arrived" is
        // not one situation but three, and only this tells them apart, so the
        // saved status - which the dashboard notice reads back - carries it.
        $send_stage = isset($test_result['send_stage']) ? sanitize_key($test_result['send_stage']) : 'unknown';

        if ('wp_mail_failed' === $send_stage) {
            $failure_title = esc_html__('WordPress could not send the email', 'easy-form-builder');
            $failure_description = esc_html__('The message never left your website. WordPress reported an error while sending, so nothing could be delivered.', 'easy-form-builder');
        } else if ('handed_off' === $send_stage) {
            $failure_title = esc_html__('The email was sent, but it never arrived', 'easy-form-builder');
            $failure_description = esc_html__('WordPress sent the message successfully, so your site and this plugin did their part. It was lost, delayed or rejected after leaving WordPress - usually the receiving side treated it as spam, or your host never delivered it from the outbound queue.', 'easy-form-builder');
        } else {
            $failure_title = esc_html__('Email test failed', 'easy-form-builder');
            $failure_description = esc_html__('The email server test could not verify email capability.', 'easy-form-builder');
        }

        $status_data = [
            'status' => 'error',
            'message' => [
                'title' => $failure_title,
                'description' => $failure_description,
                'id' => 'email_test_failed'
            ],
            'details' => [
                'test_timestamp' => current_time('mysql', true),
                'can_send_email' => $delivery_confirmed,
                'send_stage' => $send_stage,
                'success' => !empty($test_result['success']),
                // The raw arrival flag and the report's own top-level score,
                // kept apart from the judged can_send_email above. The
                // dashboard notice reads these to tell "went to spam" from
                // "never arrived", and the neighbouring "score" key below comes
                // from a recursive search that can return a figure on another
                // scale entirely.
                'delivered' => !empty($test_result['can_send_email']),
                'delivery_score' => class_exists('\Emsfb\Email_Monitor')
                    ? \Emsfb\Email_Monitor::get_report_score($test_result)
                    : null,
            ]
        ];

        if ($delivery_confirmed) {
            $status_data['status'] = 'ok_set_smtp';
            $status_data['message'] = [
                'title' => esc_html__('Email capability verified', 'easy-form-builder'),
                'description' => esc_html__('Server confirmed ability to send emails.', 'easy-form-builder'),
                'id' => 'email_settings_configured'
            ];
        } else if ($score_too_low) {
            $status_data['message'] = [
                'title' => esc_html__('Your emails are being delivered to spam', 'easy-form-builder'),
                'description' => \Emsfb\Email_Monitor::get_low_score_message(\Emsfb\Email_Monitor::get_report_score($test_result)),
                'id' => 'email_test_low_score'
            ];
        } else if (isset($test_result['status']) && in_array($test_result['status'], ['pending', 'delayed'], true)) {
            $status_data['status'] = 'warning';
            $status_data['message'] = [
                'title' => esc_html__('Email test is waiting for delivery confirmation', 'easy-form-builder'),
                'description' => esc_html__('WordPress sent the test email, but delivery has not been confirmed yet.', 'easy-form-builder'),
                'id' => 'email_test_pending'
            ];
        }

        // If there's a delivery failure reason. A 'delayed' report carries one
        // too ("not delivered yet") while the test is still open, so only a
        // closed test may be described as a failed delivery.
        if (!empty($test_result['delivery']['failure_reason'])) {
            $failure_reason = sanitize_text_field($test_result['delivery']['failure_reason']);
            $still_open = isset($test_result['status']) && in_array($test_result['status'], ['pending', 'delayed'], true);
            if (!$still_open && !$delivery_confirmed) {
                $status_data['message']['description'] = sprintf(
                    /* translators: %s: the error the mail server gave */ esc_html__('Email delivery failed: %s', 'easy-form-builder'),
                    $failure_reason
                );
            }
            $status_data['details']['failure_reason'] = $failure_reason;
        }

        // Add analysis stage if available
        if (!empty($test_result['analysis_stage'])) {
            $status_data['details']['analysis_stage'] = sanitize_text_field($test_result['analysis_stage']);
        }

        // Add API response status if available
        if (!empty($test_result['status'])) {
            $status_data['details']['api_status'] = sanitize_text_field($test_result['status']);
        }

        $spam_score = $this->extract_email_test_score_efb($test_result);
        if ($spam_score !== null) {
            $status_data['details']['score'] = $spam_score;
        }

        $this->email_tester_log_efb('saving_status_to_option', [
            'status_data' => $status_data,
            'test_result' => [
                'can_send_email' => !empty($test_result['can_send_email']),
                'success' => !empty($test_result['success']),
                'status' => isset($test_result['status']) ? $test_result['status'] : '',
                'analysis_stage' => isset($test_result['analysis_stage']) ? $test_result['analysis_stage'] : '',
            ]
        ]);

        // A still-open test keeps the time it started: every poll used to
        // restamp it, so "a check started on ..." showed the last poll, and
        // each poll restarted the window in which the owner is told about it.
        if (isset($status_data['message']['id']) && 'email_test_pending' === $status_data['message']['id']) {
            $existing = get_option('emsfb_email_status', []);
            if (is_array($existing) && isset($existing['message']['id']) && 'email_test_pending' === $existing['message']['id']
                && !empty($existing['details']['test_timestamp'])) {
                $status_data['details']['test_timestamp'] = (string) $existing['details']['test_timestamp'];
                if (!empty($existing['details']['test_hash'])) {
                    $status_data['details']['test_hash'] = (string) $existing['details']['test_hash'];
                }
            }
        }

        update_option('emsfb_email_status', $status_data);

        // Once per test (see get_email_tester_result_efb): a later full-report
        // poll does not turn back on a switch the owner turned off since.
        $already_marked = '' !== (string) $test_hash && get_transient('emsfb_email_ready_marked_' . md5((string) $test_hash));
        if ($delivery_confirmed && !$already_marked && is_object($ac) && isset($ac->smtp) && $ac->smtp != true) {
            $ac->smtp = true;
            $efbFunction->set_setting_Emsfb($ac);
        }
    }

    /**
     * Whether a tester report proves this site can actually deliver email.
     *
     * Falls back to the service's own flag if the monitor class is unavailable,
     * so a partial installation still behaves as it did before.
     *
     * @param array $test_result Report payload from the tester service.
     * @return bool
     */
    private function is_email_delivery_confirmed_efb($test_result) {
        if (!is_array($test_result) || empty($test_result['can_send_email'])) {
            return false;
        }
        if (class_exists('\Emsfb\Email_Monitor')) {
            return \Emsfb\Email_Monitor::is_delivery_score_acceptable($test_result);
        }

        return true;
    }

    private function extract_email_test_score_efb($value) {
        if (!is_array($value)) {
            return null;
        }

        foreach (['score', 'spam_score', 'spamScore'] as $key) {
            if (isset($value[$key]) && is_numeric($value[$key])) {
                return (float) $value[$key];
            }
        }

        foreach ($value as $item) {
            if (is_array($item)) {
                $score = $this->extract_email_test_score_efb($item);
                if ($score !== null) {
                    return $score;
                }
            }
        }

        return null;
    }

    /**
     * Tell the tester service what wp_mail() did with the probe.
     *
     * The service can see that a test was started and, if the probe arrives,
     * the message itself - but nothing in between. That gap is why a site whose
     * WordPress sent the email perfectly used to be told "your server may not
     * be able to send emails" when the message was lost further down the line.
     *
     * Reported for both outcomes. A failure also lets the service close the
     * test immediately instead of holding it pending for the full expiry
     * window, since no message exists to wait for.
     *
     * @param string     $test_hash   Test hash from /start.
     * @param bool       $sent        What wp_mail() returned.
     * @param array|null $mail_error  Error captured from the wp_mail_failed hook.
     * @param array|null $actual_mail PHPMailer state captured during the send.
     * @return array|null Decoded service response, or null when nothing was sent.
     */
    private function report_email_tester_handoff_efb($test_hash, $sent, $mail_error = null, $actual_mail = null) {
        if (!$this->is_valid_email_test_hash_efb($test_hash)) {
            return null;
        }

        $body = [
            'sent' => (bool) $sent,
            'language' => get_locale(),
        ];

        if (is_array($actual_mail)) {
            if (!empty($actual_mail['mailer'])) {
                $body['mailer'] = sanitize_text_field((string) $actual_mail['mailer']);
            }
            if (!empty($actual_mail['smtp_host'])) {
                $body['smtp_host'] = sanitize_text_field((string) $actual_mail['smtp_host']);
            }
        }

        if (is_array($mail_error)) {
            if (!empty($mail_error['code'])) {
                $body['error_code'] = substr(sanitize_text_field((string) $mail_error['code']), 0, 100);
            }
            if (!empty($mail_error['message'])) {
                $body['error_message'] = substr(sanitize_text_field((string) $mail_error['message']), 0, 500);
            }
        }

        $this->email_tester_log_efb('handoff_request_before_remote', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'test_hash' => $test_hash,
            'sent' => (bool) $sent,
        ]);

        $request = $this->email_tester_remote_request_efb('POST', '/handoff/' . rawurlencode($test_hash), [
            // Short: the administrator is waiting on this request, and a
            // handoff that never lands only costs the sharper wording.
            'timeout' => 10,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($request)) {
            $this->email_tester_log_efb('handoff_request_wp_error', [
                'run_id' => $this->email_tester_current_run_id_efb(),
                'message' => $request->get_error_message(),
                'code' => $request->get_error_code(),
            ]);
            return null;
        }

        $data = json_decode(wp_remote_retrieve_body($request), true);
        $this->email_tester_log_efb('handoff_response', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'http_code' => (int) wp_remote_retrieve_response_code($request),
            'body' => is_array($data) ? $data : null,
        ]);

        return is_array($data) ? $data : null;
    }

    private function maybe_request_email_tester_no_delivery_report_efb($test_hash, $test_result, $admin_email = '') {
        if (!$this->is_valid_email_test_hash_efb($test_hash) || !is_array($test_result)) {
            return null;
        }

        $status = isset($test_result['status']) ? sanitize_key($test_result['status']) : '';
        $success = !empty($test_result['success']);
        $can_send_email = !empty($test_result['can_send_email']);
        $email_received = isset($test_result['delivery']['email_received']) ? (bool) $test_result['delivery']['email_received'] : false;

        // Only a test that has expired without the message is a non-delivery.
        // "delayed" (not there after 45 seconds) is ordinary for hosts that
        // queue outgoing mail, and emailing the owner "it never arrived" then
        // was the false alarm people reported.
        if ($success || $can_send_email || $email_received || 'expired' !== $status) {
            return null;
        }

        $body = [
            'trigger_status' => $status,
            'language' => get_locale(),
            'reason' => 'client_displayed_' . $status . '_result',
        ];
        if (is_email($admin_email)) {
            $body['admin_email'] = $admin_email;
        } else if (!empty($test_result['admin_email']) && is_email($test_result['admin_email'])) {
            $body['admin_email'] = sanitize_email($test_result['admin_email']);
        }

        $this->email_tester_log_efb('email_report_request_before_remote', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'test_hash' => $test_hash,
            'trigger_status' => $status,
            'has_admin_email' => !empty($body['admin_email']),
        ]);

        $request = $this->email_tester_remote_request_efb('POST', '/result/' . rawurlencode($test_hash) . '/email-report', [
            'timeout' => 20,
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode($body),
        ]);

        if (is_wp_error($request)) {
            $report_result = [
                'success' => false,
                'code' => $request->get_error_code(),
                'message' => $request->get_error_message(),
            ];
            $this->email_tester_log_efb('email_report_request_wp_error', $report_result);
            return $report_result;
        }

        $code = (int) wp_remote_retrieve_response_code($request);
        $raw_body = wp_remote_retrieve_body($request);
        $data = json_decode($raw_body, true);
        if (!is_array($data)) {
            $data = [
                'success' => false,
                'code' => 'invalid_json_response',
                'message' => esc_html__('The email tester service returned an invalid JSON response.', 'easy-form-builder'),
            ];
        }

        $data['http_code'] = $code;
        $this->email_tester_log_efb('email_report_response', [
            'run_id' => $this->email_tester_current_run_id_efb(),
            'test_hash' => $test_hash,
            'http_code' => $code,
            'body' => $data,
        ]);

        return $data;
    }

    private function mark_email_server_as_ready_efb($efbFunction, $ac, $admin_email = '', $update_status = true) {
        if (!is_object($ac)) {
            return;
        }
        $ac->smtp = true;
        if (is_email($admin_email)) {
            $ac->emailSupporter = $admin_email;
        }
        if ($update_status) {
            update_option('emsfb_email_status', $this->build_email_ready_status_efb());
        }
        $setting_email = is_email($admin_email) ? $admin_email : '';
        if (empty($setting_email) && isset($ac->emailSupporter) && is_email($ac->emailSupporter)) {
            $setting_email = $ac->emailSupporter;
        }
        $efbFunction->set_setting_Emsfb($ac, $setting_email);
    }

    /**
     * The status record for a switch the owner turned on without a check.
     *
     * The owner's own answer - from the form builder's prompt or the switch in
     * Email Settings - is written with its own id and the time it was given,
     * so Email_Monitor::get_delivery_state() can tell "confirmed by the
     * owner" from "verified by a check" (which writes email_settings_configured
     * together with what it measured). The undated legacy shape is kept for
     * the one caller that only needs "something says it works".
     *
     * @param bool $by_owner Record the owner's confirmation with a date.
     */
    private function build_email_ready_status_efb($by_owner = false) {
        if ($by_owner) {
            return [
                'status' => 'ok_set_smtp',
                'message' => [
                    'title' => esc_html__('Email sending confirmed by the site owner', 'easy-form-builder'),
                    'description' => esc_html__('The site owner confirmed that this host can send email. No delivery check was run.', 'easy-form-builder'),
                    'id' => 'email_sending_confirmed_by_owner'
                ],
                'details' => [
                    'source' => 'owner',
                    'test_timestamp' => current_time('mysql', true),
                ]
            ];
        }
        return [
            'status' => 'ok_set_smtp',
            'message' => [
                'title' => 'configured',
                'description' => 'user configured email settings',
                'id' => 'email_settings_configured'
            ]
        ];
    }

    private function get_default_sender_email_efb($ac) {
        if (is_object($ac) && isset($ac->femail) && is_email($ac->femail)) {
            return sanitize_email($ac->femail);
        }
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        if (empty($host)) {
            $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : 'yourdomain.com';
        }
        $server_name = strtolower(str_replace("www.", "", preg_replace('/:\d+$/', '', $host)));
        return sanitize_email('no-reply@' . $server_name);
    }

	private function email_tester_remote_request_efb($method, $path, $args) {
		$primary_endpoint = $this->email_tester_endpoint_efb($path);
		$this->email_tester_log_efb('remote_request_attempt', [
			'run_id' => $this->email_tester_current_run_id_efb(),
			'method' => strtoupper($method),
            'endpoint' => $primary_endpoint,
        ]);
		$request = $this->email_tester_remote_request_once_efb($method, $primary_endpoint, $args);
		if (is_wp_error($request)) {
			$this->email_tester_log_efb('remote_request_attempt_failed', [
				'run_id' => $this->email_tester_current_run_id_efb(),
				'method' => strtoupper($method),
                'endpoint' => $primary_endpoint,
				'message' => $request->get_error_message(),
				'code' => $request->get_error_code(),
			]);
			$fallback_endpoint = $this->email_tester_endpoint_efb($path, true);
			if ($fallback_endpoint !== $primary_endpoint) {
				$this->email_tester_log_efb('remote_request_fallback_attempt', [
					'run_id' => $this->email_tester_current_run_id_efb(),
					'method' => strtoupper($method),
					'endpoint' => $fallback_endpoint,
				]);
				$request = $this->email_tester_remote_request_once_efb($method, $fallback_endpoint, $args);
			}
		}
        if (is_wp_error($request)) {
            $this->email_tester_log_efb('remote_request_final_error', [
                'run_id' => $this->email_tester_current_run_id_efb(),
                'method' => strtoupper($method),
                'path' => $path,
                'message' => $request->get_error_message(),
                'code' => $request->get_error_code(),
            ]);
        } else {
            $this->email_tester_log_efb('remote_request_final_response', [
                'run_id' => $this->email_tester_current_run_id_efb(),
                'method' => strtoupper($method),
                'path' => $path,
                'http_code' => (int) wp_remote_retrieve_response_code($request),
            ]);
        }
        return $request;
    }

    private function email_tester_remote_request_once_efb($method, $endpoint, $args) {
        return strtoupper($method) === 'POST' ? wp_remote_post($endpoint, $args) : wp_remote_get($endpoint, $args);
    }

    private function email_tester_collect_phpmailer_state_efb($phpmailer, $test_hash) {
        $to = [];
        if (method_exists($phpmailer, 'getToAddresses')) {
            foreach ((array) $phpmailer->getToAddresses() as $address) {
                $to[] = isset($address[0]) ? $address[0] : '';
            }
        }

        $custom_headers = [];
        if (method_exists($phpmailer, 'getCustomHeaders')) {
            foreach ((array) $phpmailer->getCustomHeaders() as $header) {
                if (is_array($header)) {
                    $name = isset($header[0]) ? (string) $header[0] : '';
                    $value = isset($header[1]) ? (string) $header[1] : '';
                    $custom_headers[$name] = $value;
                }
            }
        }

        return [
            // Which transport actually carried the message, and where to. The
            // tester service is told this so a support answer can start from
            // the real mailer instead of guessing at one.
            'mailer' => isset($phpmailer->Mailer) ? (string) $phpmailer->Mailer : '',
            'smtp_host' => isset($phpmailer->Host) ? (string) $phpmailer->Host : '',
            'from' => isset($phpmailer->From) ? $phpmailer->From : '',
            'from_name' => isset($phpmailer->FromName) ? $phpmailer->FromName : '',
            'sender' => isset($phpmailer->Sender) ? $phpmailer->Sender : '',
            'to' => array_values(array_filter($to)),
            'subject' => isset($phpmailer->Subject) ? $phpmailer->Subject : '',
            'has_expected_hash_header' => isset($custom_headers['X-EFB-Test-Hash']) && hash_equals((string) $test_hash, (string) $custom_headers['X-EFB-Test-Hash']),
            'custom_headers' => $custom_headers,
        ];
    }

	private function email_tester_endpoint_efb($path, $use_www = false) {
		return \Emsfb\Email_Monitor::service_base_url($use_www) . '/wp-json/ws-email-tester/v1' . $path;
	}

    private function email_tester_current_run_id_efb() {
        return isset($_POST['run_id']) ? sanitize_text_field(wp_unslash($_POST['run_id'])) : '';
    }

    private function is_valid_email_test_hash_efb($test_hash) {
        return is_string($test_hash) && preg_match('/^[a-f0-9]{64}$/i', $test_hash);
    }

    private function email_tester_log_efb($event, $context = []) {
        $debug_enabled = defined('EFB_DEBUG') ? EFB_DEBUG : ((defined('WP_DEBUG') && WP_DEBUG) || (defined('WP_DEBUG_LOG') && WP_DEBUG_LOG));
        if (!$debug_enabled) {
            return;
        }
        $safe_context = $this->email_tester_sanitize_log_context_efb($context);
    }

    private function email_tester_sanitize_log_context_efb($value) {
        if (is_array($value)) {
            $safe = [];
            foreach ($value as $key => $item) {
                $safe_key = is_string($key) ? $key : (string) $key;
                if (in_array($safe_key, ['license_key', 'password', 'secret', 'nonce'], true)) {
                    $safe[$safe_key] = '[redacted]';
                    continue;
                }
                $safe[$safe_key] = $this->email_tester_sanitize_log_context_efb($item);
            }
            return $safe;
        }
        if (is_object($value)) {
            if ($value instanceof \WP_Error) {
                return [
                    'code' => $value->get_error_code(),
                    'message' => $value->get_error_message(),
                ];
            }
            return $this->email_tester_sanitize_log_context_efb((array) $value);
        }
        if (is_string($value)) {
            if (is_email($value)) {
                return $this->email_tester_mask_email_efb($value);
            }
            if (preg_match('/^[a-f0-9]{64}$/i', $value)) {
                return substr($value, 0, 12) . '…' . substr($value, -8);
            }
            return strlen($value) > 2000 ? substr($value, 0, 2000) . '…[truncated]' : $value;
        }
        return $value;
    }

    private function email_tester_mask_email_efb($email) {
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return $email;
        }
        $name = $parts[0];
        $domain = $parts[1];
        $visible = substr($name, 0, 2);
        return $visible . '***@' . $domain;
    }

    public function isHTML($str) {
        return preg_match("/\/[a-z]*>/i", $str) != 0;
    }
    public function get_ip_address() {
        // Trusted-proxy aware (F13; BUGS-FOUND "spoofable IP"): see \Emsfb\Privacy::client_ip().
        if (!class_exists('\\Emsfb\\Privacy')) require_once dirname(__DIR__) . '/class-Emsfb-privacy.php';
        return \Emsfb\Privacy::client_ip();
    }
    /** The new messages (spam and trash are not: F14), or how many ($count: the menu, on every screen of wp-admin). */
    public function get_not_read_message($count = false) {
        global $wpdb;
        if (empty($this->db)) $this->db = $wpdb;
        $table_name = $this->db->prefix . "emsfb_msg_";
        $ok = get_transient('emsfb_tables_ok'); // LOAD-01: an array when the tables are there (Emsfb::ensure_tables_efb())
        if (!is_array($ok) && !$this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $table_name))) return $count ? 0 : [];
        $where = '`' . $table_name . '` WHERE read_ IN (0,3)' . (class_exists('\\Emsfb\\Entries') ? \Emsfb\Entries::active_sql() : ''); // 3: a new visitor reply
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- the table's name is built from $wpdb->prefix, no input
        return $count ? (int) $this->db->get_var('SELECT COUNT(*) FROM ' . $where) : $this->db->get_results('SELECT msg_id,form_id FROM ' . $where);
    }
        public function isScript( $str ) { return preg_match( "/<script.*type=\"(?!text\/x-template).*>(.*)<\/script>/im", $str ) != 0; }
        public function fun_addon_new($url, $addon = '', $sha256 = ''){
            // QA3-002: downloaded, unzipped into a staging folder and moved into vendor/ in one step (an outdated
            // add-on's folder is replaced and put back when that fails); the opcode cache forgets the old files.
            if (!class_exists('\\Emsfb\\Addon_Installer')) {
                require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-addon-installer.php';
            }
            return Addon_Installer::download_and_install($url, $addon, $sha256);
        }
    public function file_upload_public(){

        $_POST['id'] = isset($_POST['id']) ? intval($_POST['id']) : 0;
        $_POST['pl'] = isset($_POST['pl']) ? sanitize_text_field( wp_unslash($_POST['pl'])) : '';
        $_POST['nonce_msg'] = isset($_POST['nonce_msg']) ? sanitize_text_field( wp_unslash($_POST['nonce_msg'])) : '';
        $vl=null;

        $post_pl = isset($_POST['pl']) ? sanitize_text_field( wp_unslash( $_POST['pl'] ) ) : '';
        if($post_pl != "msg"){
            $post_id = isset($_POST['id']) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
            $vl ='efb'. $post_id;
        }else{
            $id = isset($_POST['id']) ? intval( wp_unslash( $_POST['id'] ) ) : 0;
            $table_name = $this->db->prefix . "emsfb_form";
            $vl  = $this->db->get_var($this->db->prepare("SELECT form_structer FROM `{$table_name}` WHERE form_id = %d", $id));
            if($vl!=null){
                if(strpos($vl , '\"type\":\"dadfile\"') !== false || strpos($vl , '\"type\":\"file\"') !== false || strpos($vl , '"type":"dadfile"') !== false || strpos($vl , '"type":"file"') !== false){
                    $vl ='efb'.$id;

                }

            }

        }

		if (check_ajax_referer('public-nonce','nonce')!=1 && check_ajax_referer($vl,"nonce_msg")!=1){

			$response = array( 'success' => false  , 'm'=>"403 Forbidden Error");
			wp_send_json_success($response,200);
			die();
		}

		/* Legacy endpoint: nothing in the shipped JavaScript calls it any more,
		 * but it stays registered for older cached bundles and third-party
		 * integrations. It shares the same policy as the REST handler so the
		 * two cannot drift apart the way they had before. */
		if (isset($_FILES['file']['name'])) {
			$_FILES['file']['name'] = sanitize_file_name($_FILES['file']['name']);
		}

		if (!isset($_FILES['file'])) {
			$response = array( 'success' => false, 'error' => esc_html__('No file was received. Please choose a file and try again.','easy-form-builder') );
			wp_send_json_success($response, 200);
		}

		$upload_context = array(
			'source'  => 'admin',
			'form_id' => isset($_POST['id']) ? absint( wp_unslash( $_POST['id'] ) ) : 0,
			'nonce'   => isset($_POST['nonce']) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '',
			'sid'     => '',
			'ip'      => '',
		);

		$validation = \Emsfb\Upload_Guard::validate_file($_FILES['file'], $upload_context);
		if ($validation !== true) {
			$response = array( 'success' => false, 'error' => $validation, 'efb_user_message' => true );
			wp_send_json_success($response, 200);
		}

		$file_name = isset($_FILES['file']['name']) ? sanitize_file_name( wp_unslash( $_FILES['file']['name'] ) ) : '';
		$file_tmp  = isset($_FILES['file']['tmp_name']) ? $_FILES['file']['tmp_name'] : '';
		$file_type = isset($_FILES['file']['type']) ? sanitize_text_field( wp_unslash( $_FILES['file']['type'] ) ) : '';

		$name = 'efb-PLG-'. wp_date("ymd"). '-'.wp_generate_password(12, false, false).'.'.pathinfo($file_name, PATHINFO_EXTENSION) ;

		if (\Emsfb\Upload_Guard::is_blocked_extension(\Emsfb\Upload_Guard::extension_of($name))) {
			$response = array( 'success' => false, 'error' => \Emsfb\Upload_Guard::type_message(), 'efb_user_message' => true );
			wp_send_json_success($response, 200);
		}

		$file_contents = emsfb_read_file_efb($file_tmp);
		if ($file_contents === false) {
			$response = array( 'success' => false, 'error' => esc_html__('The file could not be read. Please try attaching it again.','easy-form-builder') );
			wp_send_json_success($response, 200);
		}

		$upload = wp_upload_bits($name, null, $file_contents);
		if (!is_array($upload) || !empty($upload['error']) || empty($upload['url'])) {
			$response = array( 'success' => false, 'error' => \Emsfb\Upload_Guard::type_message(), 'efb_user_message' => true );
			wp_send_json_success($response, 200);
		}
		if(is_ssl()==true){
			$upload['url'] = str_replace('http://', 'https://', $upload['url']);
		}
		if (!empty($upload['file'])) {
			\Emsfb\Upload_Guard::track_pending_upload($upload['file']);
		}
		$response = array( 'success' => true  ,'ID'=>"id" , "file"=>$upload ,"name"=>$name ,'type'=> $file_type);
		wp_send_json_success($response,200);

	}
    public function send_sms_admin_Emsfb(){

        $efbFunction = get_efbFunction();
        // Who may open the SMS screen (its own capability, class-Emsfb-sms.php) may send from it.
        $currrent_user_can = $efbFunction->user_permission_efb_site_settings() || current_user_can('Emsfb_sms_efb');
        $sms_lang = $efbFunction->text_efb(['error403','msg_adons','sms_noti']);
       if(!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {

            $response = ['success' => false, 'm' => isset($sms_lang['error403']) ? $sms_lang['error403'] : esc_html__('Security Error', 'easy-form-builder')];
            wp_send_json_success($response, 200);
        }
        $path = EMSFB_PLUGIN_DIRECTORY."/vendor/smssended/smsefb.php";
        if(!file_exists($path)){
            $not_installed = (isset($sms_lang['msg_adons'], $sms_lang['sms_noti']))
                ? str_replace('NN', '<b>' . esc_html($sms_lang['sms_noti']) . '</b>', $sms_lang['msg_adons'])
                : esc_html__('SMS Add-on Not Installed', 'easy-form-builder');
            $response = ['success' => false, 'm' => $not_installed];
            wp_send_json_success($response, 200);
        }

        require_once(EMSFB_PLUGIN_DIRECTORY."/vendor/smssended/smsefb.php");
        $smssendefb = new smssendefb();
        $smssendefb->send_sms_Emsfb($_POST);

    }
    public function fun_duplicate_Emsfb(){
        $efbFunction = get_efbFunction();
        $ac= get_setting_Emsfb('decoded');

        $text = ["error403","somethingWentWrongPleaseRefresh","copy"];
        $lang= $efbFunction->text_efb($text);
         $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can){
            $response = ['success' => false, 'm' =>$lang['error403']];
            wp_send_json_success($response, 200);
        }
        $post_id = isset($_POST['id']) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
        $post_type = isset($_POST['type']) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';
        if (empty($post_id) || empty($post_type)) {
            $response = ['success' => false, "m" =>$lang['somethingWentWrongPleaseRefresh']];
            wp_send_json_success($response,200);
        }
        $id =  ( int ) $post_id ;
        $type = $post_type ;
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        if($type =='form'){
            $table_name = $this->db->prefix . "emsfb_form";
            $value      = $this->db->get_results("SELECT * FROM `$table_name` WHERE form_id = '$id'");
            if(count($value)<1){
                $response = ['success' => false, "m" =>$lang['somethingWentWrongPleaseRefresh']];
                wp_send_json_success($response,200);
            }
            $val = $value[0];
            $form_name = \Emsfb\Form_Heal::name(\emsfb_codes_to_text_efb($val->form_name), " - " . $lang['copy']);
            $date = wp_date('Y-m-d H:i:s');
            $r =$this->db->insert($table_name, array(
                'form_name' => \emsfb_text_for_table_efb('emsfb_form', $form_name, 'form_name', 250),
                'form_structer' => $val->form_structer,
                'form_email' => $val->form_email,
                'form_created_by' => get_current_user_id(),
                'form_type'=>$val->form_type,
                'form_access_by' => '',
                'form_create_date' =>  $date,
            ));
            $this->id_  = $this->db->insert_id;
            if ($r !== false && $this->id_ > 0) {
                // F15-D / P23: the add-ons' settings of the form (SMS / Telegram texts and numbers, a sheet mapping …)
                // go with the copy; the save hooks run as for a new form (versions "duplicate", privacy map, unique values).
                if (class_exists('\Emsfb\Form_Package')) \Emsfb\Form_Package::duplicate_extras($id, $this->id_);
                if (class_exists('\Emsfb\Form_Access')) \Emsfb\Form_Access::copy_secret($id, $this->id_); // R11: the copy keeps its password
                $dup_rows_efb = json_decode(\emsfb_json_normalize_efb($val->form_structer), true);
                if (is_array($dup_rows_efb)) do_action('efb_form_created', (int) $this->id_, $dup_rows_efb, array('form_id' => (int) $this->id_, 'source' => 'duplicate', 'user_id' => get_current_user_id()));
            }
            else {
                wp_send_json_success(['success' => false, "m" => $lang['somethingWentWrongPleaseRefresh'], 'code' => 'not_copied'], 200); // no copy was made
            }
            $response = ['success' => true, "m" =>$lang['copy'] , 'form_id'=>$this->id_ , 'form_name'=>$form_name ,
            'date'=>$date , 'form_type'=>$val->form_type];
            wp_send_json_success($response, 200);
        }
    }
    public function loading_card_efb(){
        echo "<div class='efb row justify-content-center card-body text-center efb mt-5 pt-3'>
                    <div class='efb col-md-3 col-sm-3 mx-0 my-1 d-flex flex-column align-items-center'>
                        <img class='efb w-50' src='". esc_url(EMSFB_PLUGIN_URL . 'includes/admin/assets/image/efb-256.gif') . "' alt=''>
                        <h3 class='efb fs-3 text-darkb'>".  esc_html__('Easy Form Builder','easy-form-builder') ."</h3>
                        <h3 class='efb fs-2 text-dark'>".  esc_html__('Please Wait','easy-form-builder') ."</h3>
                    </div>
                </div> ";
    }
    public function delete_messages_Emsfb(){
        $efbFunction = get_efbFunction();
        $ac= get_setting_Emsfb('decoded');


        $text = ["error403","somethingWentWrongPleaseRefresh","delete"];
        $lang= $efbFunction->text_efb($text);
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $response = ['success' => false, 'm' =>$lang['error403']];
            wp_send_json_success($response, 200);
        }
        if (empty($_POST['val'])) {
            $response = ['success' => false, "m" =>$lang['somethingWentWrongPleaseRefresh']];
            wp_send_json_success($response,200);
        }
        $state = sanitize_text_field(wp_unslash( $_POST['state'] ) ) ;
        $val =   sanitize_text_field(wp_unslash( $_POST['val'] ) ) ;
        $val_  = \emsfb_json_normalize_efb($val);
        $val = json_decode($val_ ,true);
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        if($state =='msg'){
            $table_name = $this->db->prefix . "emsfb_msg_";
            $msg_id_list = [];
            foreach ($val as $key => $value) {
                if(isset($value['msg_id'])){
                    $clean_id = intval($value['msg_id']);
                    if ($clean_id > 0) {
                        $msg_id_list[] = $clean_id;
                    }
                }
            }
            $response = ['success' => false, "m" =>$lang['somethingWentWrongPleaseRefresh']];
            if(!empty($msg_id_list)){
                if (class_exists('\Emsfb\Privacy')) {
                    // F13: the shared purge (entries, replies, uploads).
                    \Emsfb\Privacy::delete_entries($msg_id_list);
                } else {
                    $placeholders = implode(',', array_fill(0, count($msg_id_list), '%d'));
                    $this->db->query($this->db->prepare("DELETE FROM `$table_name` WHERE msg_id IN ($placeholders)", ...$msg_id_list));
                    $table_name = $this->db->prefix . "emsfb_rsp_";
                    $this->db->query($this->db->prepare("DELETE FROM `$table_name` WHERE msg_id IN ($placeholders)", ...$msg_id_list));
                }
                $response = ['success' => true, "m" =>$lang['delete']];
            }
            wp_send_json_success($response, 200);
        }
    }
    public function read_list_Emsfb(){
        $efbFunction = get_efbFunction();
        $ac= get_setting_Emsfb('decoded');
        $text = ["error403","somethingWentWrongPleaseRefresh","done"];
        $lang= $efbFunction->text_efb($text);
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();
        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {
            $response = ['success' => false, 'm' =>$lang['error403']];
            wp_send_json_success($response, 200);
        }
        if (empty($_POST['val'])) {
            $response = ['success' => false, "m" =>$lang['somethingWentWrongPleaseRefresh']];
            wp_send_json_success($response,200);
        }
        $state = sanitize_text_field(wp_unslash( $_POST['state'] ) ) ;
        $val =  sanitize_text_field(wp_unslash( $_POST['val'] ) ) ;
        $val_  = \emsfb_json_normalize_efb($val);
        $val = json_decode($val_ ,true);
        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
        if($state =='msg'){
            $table_name = $this->db->prefix . "emsfb_msg_";
            $msg_id_list = [];
            foreach ($val as $key => $value) {
                if(isset($value['msg_id'])){
                    $clean_id = intval($value['msg_id']);
                    if ($clean_id > 0) {
                        $msg_id_list[] = $clean_id;
                    }
                }
            }
            $response = ['success' => false, "m" =>$lang['somethingWentWrongPleaseRefresh']];
            $user_id = get_current_user_id();
            if(!empty($msg_id_list)){
                $placeholders = implode(',', array_fill(0, count($msg_id_list), '%d'));
                // Mark as read: 0 / 3 → 1 only (a pending payment and a closed ticket keep their state, as in Entries::apply_op()).
                $sql = $this->db->prepare("UPDATE `$table_name` SET read_ = 1 WHERE msg_id IN ($placeholders) AND read_ IN (0,3)", ...$msg_id_list);
                $r = $this->db->query($sql);
                $table_name = $this->db->prefix . "emsfb_rsp_";
                $sql = $this->db->prepare("UPDATE `$table_name` SET read_ = 1 WHERE msg_id IN ($placeholders)", ...$msg_id_list);
                $r = $this->db->query($sql);

        }
        wp_send_json_success($response, 200);
    }
    }
    public function check_and_enqueue_font_roboto_Emsfb() {
        $font_url = 'https://fonts.googleapis.com/css2?family=Roboto:wght@100;300;400;500;700;900&display=swap';
        // Do not block an admin response on a server-side Google Fonts probe.
        // The browser fetches this stylesheet independently and gracefully
        // falls back to the local font stack if it is unavailable.
        //
        // The <link> it prints must not block rendering either: where
        // fonts.googleapis.com hangs instead of failing (common on Iranian
        // connections) every Easy Form Builder screen stayed white. RTL
        // screens use their own fonts and skip it; elsewhere it loads with
        // media="print" and switches itself on once it has arrived.
        if (function_exists('is_rtl') && is_rtl()) {
            return;
        }
        wp_register_style('Font_Roboto', $font_url, [], null);
        wp_enqueue_style('Font_Roboto');
        if (!has_filter('style_loader_tag', [$this, 'non_blocking_roboto_tag_efb'])) {
            add_filter('style_loader_tag', [$this, 'non_blocking_roboto_tag_efb'], 10, 2);
        }
    }

    /**
     * Print the Roboto stylesheet so it never holds up the page.
     *
     * @param string $tag    The <link> tag.
     * @param string $handle Style handle.
     * @return string
     */
    public function non_blocking_roboto_tag_efb($tag, $handle) {
        if ('Font_Roboto' !== $handle || false !== strpos($tag, 'onload=')) {
            return $tag;
        }
        $tag = preg_replace('/\smedia=([\'"])[^\'"]*\1/', '', $tag);
        return str_replace('<link ', "<link media='print' onload=\"this.media='all'\" ", $tag);
    }
    public function heartbeat_Emsfb(){
        $efbFunction = get_efbFunction();
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();

        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {

            $response = ['success' => false, 'm' => esc_html__('Security Error', 'easy-form-builder')]; // PUB-03
            wp_send_json_success($response, 200);
        }
        $new_nonce = wp_create_nonce('wp_rest');
        $response = ['success' => true, "m" =>'heartBeat' , 'newNonce'=>$new_nonce];
        wp_send_json_success($response, 200);
    }
    public function report_problem_Emsfb(){
        $efbFunction = get_efbFunction();
        $currrent_user_can = $efbFunction->user_permission_efb_admin_dashboard();

        if (!check_ajax_referer('wp_rest', 'nonce', false) || !$currrent_user_can) {

            $response = ['success' => false, 'm' => esc_html__('Security Error', 'easy-form-builder')]; // PUB-03
            wp_send_json_success($response, 200);
        }

        $state = isset($_POST['state']) ? sanitize_text_field( wp_unslash($_POST['state'])) : '';
        $value = isset($_POST['value']) ? sanitize_text_field( wp_unslash($_POST['value'])) : '';
        $efbFunction->report_problem_efb($state , $value);
        $response = ['success' => true, "m" =>'report_problem_done'];
        wp_send_json_success($response, 200);
    }
    function create_temporary_links_table_Emsfb() {

		global $wpdb;

		$table_name = $wpdb->prefix . 'emsfb_temp_links';
		$table_exists = get_option('emsfb_temp_links_table_exists', false);
		// QA r13 A4: the option can say "yes" for a table that is gone (a restored database): the database decides.
		if ($table_exists && function_exists('get_efbFunction')) {
			get_efbFunction()->ensure_temp_links_table_efb();
			return;
		}
		if ($table_exists===false) {
			$charset_collate = $wpdb->get_charset_collate();

			$sql = "CREATE TABLE $table_name (
				id INT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				username VARCHAR(60) NOT NULL,
				created_at DATETIME NOT NULL,
				code VARCHAR(60) NOT NULL,
				ip_address VARCHAR(45) NOT NULL,
				status_ TINYINT(1) NOT NULL,
				PRIMARY KEY (id)
			) $charset_collate;";

			require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
			dbDelta($sql);
            update_option('emsfb_temp_links_table_exists', true);
		}

	}

    /**
     * The e-mail status notice. Every branch returned before the notice markup (the notices moved to the
     * e-mail monitor and the Settings screen), so only the one real step stays: a site from before the
     * status record existed, whose switch is on, gets an undated "configured" record (get_delivery_state()
     * reports "confirmed" without a date; the dated owner record is only written by the owner's own answer).
     */
    public function admin_notices_efb() {
        $check = get_option('emsfb_email_status', false);
        get_efbFunction();
        $settings = get_setting_Emsfb('decoded');
        if (!is_array($check) && isset($settings->smtp) && in_array($settings->smtp, ['1', 'true', true, 1], true)) {
            update_option('emsfb_email_status', $this->build_email_ready_status_efb());
        }
    }

    public function efb_save_plan_selection() {
        $efbFunction = get_efbFunction();
        $text = ["error403","somethingWentWrongPleaseRefresh"];
        $lang= $efbFunction->text_efb($text);
        // F18 §8: the plan is a site-wide choice (Free Plus adds a public credit). Same permission as
        // the plugin's admin screens, filter efb_can_change_plan; never from cron or REST.
        $currrent_user_can = function_exists('efb_can_change_plan_efb') ? efb_can_change_plan_efb() : $efbFunction->user_permission_efb_admin_dashboard();

        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'wp_rest') || !$currrent_user_can) {
            $response = ['success' => false, 'm' => $lang['error403']];
            wp_send_json_error($response, 403);
            die("secure!");
        }

        if (!isset($_POST['plan_data'])) {
            wp_send_json_error(array(
                'message' => __('Plan data is missing.', 'easy-form-builder')
            ), 400);
            return;
        }

        $plan_data_raw = sanitize_textarea_field(wp_unslash($_POST['plan_data']));
        $plan_data = \emsfb_json_decode_efb($plan_data_raw, true);

        if (!is_array($plan_data)) {
            wp_send_json_error(array(
                'message' => __('Invalid plan data format.', 'easy-form-builder')
            ), 400);
            return;
        }

        $selected_plan = isset($plan_data['selected_plan']) ? sanitize_text_field(wp_unslash($plan_data['selected_plan'])) : '';
        $timestamp = isset($plan_data['timestamp']) ? intval($plan_data['timestamp']) : time();
        if (!in_array($selected_plan, array('free', 'free_plus', 'pro'))) {
            wp_send_json_error(array(
                'message' => __('Invalid plan type.', 'easy-form-builder')
            ), 400);
            return;
        }

        /*
         * F18 §8: where the request comes from. From the upgrade dialog, Free Plus is only accepted
         * with credit_ack: the dialog shows the public-credit disclosure next to the button, and
         * credit_ack says the request came from that button (a person's click).
         */
        $source = isset($plan_data['source']) && in_array($plan_data['source'], array('upgrade_prompt', 'setup', 'settings'), true) ? $plan_data['source'] : 'setup';
        $feature = isset($plan_data['feature']) && is_string($plan_data['feature']) ? substr(preg_replace('/[^a-zA-Z0-9_:\-]/', '', $plan_data['feature']), 0, 64) : '';
        $credit_ack = isset($plan_data['credit_ack']) && in_array($plan_data['credit_ack'], array(true, 1, '1', 'true'), true);
        if ($selected_plan === 'free_plus' && $source === 'upgrade_prompt' && !$credit_ack) {
            wp_send_json_error(array(
                'code' => 'credit_ack_required',
                'message' => __('Free Plus shows a credit link on your pages. Please activate it from the button that explains this.', 'easy-form-builder'),
            ), 400);
            return;
        }

        $redirect_url = null;
        $action_performed = null;
        $plan_changed = true;
        $package_type_efb = 2;

        $settings = get_setting_Emsfb('decoded');
        if (!is_object($settings)) {
            $settings = new \stdClass();
        }

        /*
         * The licence key historically lived in two places.  A plan change must
         * treat either copy as a real licence, otherwise the screen can say
         * "Free Plus" while the Pro key is still retained in wp_options.
         */
        $settings_active_code = isset($settings->activeCode) ? trim((string) $settings->activeCode) : '';
        $option_active_code = trim((string) get_option('emsfb_pro_activeCode', ''));
        $has_active_code = $settings_active_code !== '' || $option_active_code !== '';
        $current_package_type = (int) get_option('emsfb_pro', 2);
        // QA1-027: a fresh install had no plan before (the answer said previous_package_type 2).
        $had_plan_efb = in_array($current_package_type, [0, 1, 2, 3], true);
        if (!$had_plan_efb) {
            $current_package_type = 2;
        }
        /*
         * Until a plan is chosen, emsfb_pro holds -1 (a fresh install), the
         * legacy 10, or nothing at all. The coercion above reads those as Free
         * for the downgrade checks, but they are not a saved choice: letting
         * them short-cut as "unchanged" meant "Start with Free" never wrote
         * anything, and the plan chooser reopened on every Panel and Create
         * load. Only a stored 1, 2 or 3 - the values getSelectedPlan_efb()
         * recognises - can be unchanged.
         */
        $stored_package_type = get_option('emsfb_pro', null);
        $has_saved_plan = is_numeric($stored_package_type)
            && in_array((int) $stored_package_type, [1, 2, 3], true);
        $onboarding_pending = emsfb_onboarding_pending_efb();
        $target_package_type = $selected_plan === 'free_plus' ? 3 : ($selected_plan === 'free' ? 2 : 1);
        if ($has_saved_plan && $target_package_type === $current_package_type) {
            wp_send_json_success(array(
                'success' => true,
                'plan' => $selected_plan,
                'package_type' => $current_package_type,
                'plan_changed' => false,
                'unchanged' => true,
                'previous_package_type' => $had_plan_efb ? $current_package_type : null,
                'onboarding_pending' => $onboarding_pending,
            ));
        }
        $is_downgrade = ($current_package_type === 1 && in_array($target_package_type, [2, 3], true))
            || ($current_package_type === 3 && $target_package_type === 2);
        $removes_activation_code = $has_active_code && in_array($target_package_type, [2, 3], true);
        $downgrade_confirmed = isset($plan_data['downgrade_confirmed'])
            && in_array($plan_data['downgrade_confirmed'], [true, 1, '1', 'true'], true);

        // Never allow an AJAX caller to silently revoke a plan or discard a key.
        if (($is_downgrade || $removes_activation_code) && !$downgrade_confirmed) {
            wp_send_json_error(array(
                'code' => 'downgrade_confirmation_required',
                'message' => __('Please confirm this plan downgrade before continuing.', 'easy-form-builder'),
                'activation_code_present' => $has_active_code,
            ), 409);
            return;
        }

        switch($selected_plan) {
            case 'free':
                update_option('emsfb_pro', 2);
                $package_type_efb = 2;
                $action_performed = __('Free plan activated - no additional features.', 'easy-form-builder');
                break;

            case 'free_plus':
                update_option('emsfb_pro', 3);
                $package_type_efb = 3;
                $action_performed = __('Free Plus plan activated with enhanced features.', 'easy-form-builder');
                break;

            case 'pro':
                if ($has_active_code) {
                    $package_type_efb = 1;
                    update_option('emsfb_pro', 1);
                    if ($settings_active_code === '' && $option_active_code !== '') {
                        $settings->activeCode = $option_active_code;
                    }
                    $action_performed = __('Pro plan activated with existing activation code.', 'easy-form-builder');
                } else {
                    // Opening the purchase page is not a plan change.  In
                    // particular, a Free Plus user must remain Free Plus until
                    // a valid Pro code is actually activated.
                    $package_type_efb = $current_package_type;
                    $plan_changed = false;
                    $redirect_url = 'https://whitestudio.team/#pricing';
                    if (get_locale() == 'fa_IR') {
                        $redirect_url = 'https://easyformbuilder.ir/#pricing';
                    }
                    $action_performed = __('Redirecting to Pro plan purchase page.', 'easy-form-builder');
                }
                break;
        }

        if ($removes_activation_code) {
            $settings->activeCode = '';
            delete_option('emsfb_pro_activeCode');
            delete_option('emsfb_pro_ac_date');
            delete_option('emsfb_license_failed_since');
            delete_option('emsfb_license_fail_reason');
            delete_option('emsfb_license_suspend_notified');
            // F21: no code, no expiry date, no reminder.
            if (class_exists('\Emsfb\Renewal_Reminder')) \Emsfb\Renewal_Reminder::forget();
        }

        /*
         * Downgrading must disable the runtime flags as well as changing the
         * package badge.  Keeping a Pro add-on marked active meant that some
         * of its public hooks could still load after the user had downgraded.
         * Files and their configuration are kept, so upgrading later does not
         * require a reinstall or re-entry of credentials.
         */
        $disabled_addons = array();
        // emsfb_pro 0 is a Pro licence that lapsed: choosing Free or Free Plus
        // from there must switch its Pro add-ons off too (no confirmation is
        // asked for, since nothing paid is given up any more).
        if ($is_downgrade || ($current_package_type === 0 && in_array($target_package_type, [2, 3], true))) {
            // Which add-ons the new plan keeps is the same question the install
            // gate answers, so both read one table (addon_required_package_efb).
            $addon_keys = array_diff(
                $efbFunction->get_all_addon_keys_efb(),
                $efbFunction->addon_keys_allowed_by_package_efb($package_type_efb)
            );
            foreach ($addon_keys as $addon_key) {
                if (isset($settings->{$addon_key}) && (int) $settings->{$addon_key} !== 0) {
                    $disabled_addons[] = $addon_key;
                }
                $settings->{$addon_key} = 0;
                update_option('emsfb_addon_' . $addon_key, 0);
            }
        }

        if ($plan_changed) {
            $settings->package_type = $package_type_efb;
            $email = isset($settings->emailSupporter) ? $settings->emailSupporter : '';
            $efbFunction->set_setting_Emsfb($settings, $email);

            // F18 §7: forms render from the plan on every request; cached copies are refreshed.
            $this->clear_form_cache_efb();
            if (class_exists('\Emsfb\Cache_Compat') && method_exists('\Emsfb\Cache_Compat', 'purge_marked_pages')) {
                \Emsfb\Cache_Compat::purge_marked_pages();
            }
            /**
             * F18 / SitePilot: the plan changed (after the option and settings were written).
             * @param int   $old     0|1|2|3 before (-1/10 read as 2)
             * @param int   $new     0|1|2|3 now
             * @param array $context source (upgrade_prompt|setup|settings), feature, user_id
             */
            if ($package_type_efb !== $current_package_type || !$has_saved_plan) {
                do_action('efb_plan_changed', $current_package_type, $package_type_efb, array(
                    'source' => $source,
                    'feature' => $feature,
                    'user_id' => function_exists('get_current_user_id') ? get_current_user_id() : 0,
                ));
            }
        }

        // The email card is shown immediately in the existing first-run
        // overlay. Clear the automatic-launch flag once a plan is selected so
        // a refresh cannot reopen onboarding on every admin page load.
        if ($onboarding_pending && $current_package_type === 0) {
            update_option('emsfb_onboarding_pending', 0, false);
            $onboarding_pending = false;
        }

        $response_data = array(
            'success' => true,
            'message' => sprintf(/* translators: %s: the plan chosen */ __('Plan "%s" has been successfully processed.', 'easy-form-builder'), $selected_plan),
            'plan' => $selected_plan,
            'action' => $action_performed,
            'redirect_url' => $redirect_url,
            'timestamp' => $timestamp,
            'saved_at' => current_time('mysql'),
            'package_type' => $package_type_efb,
            'previous_package_type' => $had_plan_efb ? $current_package_type : null,
            'source' => $source,
            'plan_changed' => $plan_changed,
            'activation_code_removed' => $removes_activation_code,
            'disabled_addons' => $disabled_addons,
            'onboarding_pending' => $onboarding_pending,
        );

        wp_send_json_success($response_data);
    }

    public function update_form_cache_efb($form_id, $form_data, $fields = array('form_structer', 'form_type')) {
        $form_id = intval($form_id);

        if ($form_id <= 0 || empty($form_data)) {
            return false;
        }

        if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }

        $cache_key = $form_id . '_' . md5(implode('_', $fields));

        $cache_data = is_array($form_data) ? (object) $form_data : $form_data;

        $this->form_cache[$cache_key] = $cache_data;

        wp_cache_set('efb_form_' . $cache_key, $cache_data, 'emsfb', 3600);

        return true;
    }

    public function clear_form_cache_efb($form_id = null, $fields = array()) {
        if ($form_id === null) {
            $this->form_cache = array();

            if (function_exists('wp_cache_flush_group') && (!function_exists('wp_cache_supports') || wp_cache_supports('flush_group'))) { // COMP-01: a cache without group flushes answers _doing_it_wrong()
                wp_cache_flush_group('emsfb');
            }

            return true;
        }

        $form_id = intval($form_id);

        if (empty($fields)) {
            $fields_to_clear = array(
                array('form_structer', 'form_type'),
                array('form_structer'),
                array('form_type'),
                array('form_name'),
                array('form_name', 'form_structer')
            );
        } else {
            $fields_to_clear = array($fields);
        }

        foreach ($fields_to_clear as $field_set) {
            $cache_key = $form_id . '_' . md5(implode('_', $field_set));

            unset($this->form_cache[$cache_key]);

            wp_cache_delete('efb_form_' . $cache_key, 'emsfb');
        }

        return true;
    }

}
new Admin();
