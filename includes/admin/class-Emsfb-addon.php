<?php
namespace Emsfb;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Addon {
	public $setting_name;
	public $options = array();
	public $id_;
	public $name;
	public $email;
	public $value;
	public $userId;
	public $formtype;
	protected $db;
	/**
	 * QA1-014: the address of the add-on catalogue script: <domain>/wp-json/wl/v1/addons.js<host>, where host is this
	 * site's name as the add-on server knows it (efbFunction::addon_request_host_efb(): lower case, no "www.", no port),
	 * URL-encoded.
	 *
	 * @param string $domain    The catalogue server.
	 * @param string $http_host The request's Host header.
	 * @return string
	 */
	public static function catalogue_src_efb($domain, $http_host) {
		$host = strtolower(trim((string) $http_host));
		$host = preg_replace('/:\d+$/', '', $host);
		$host = preg_replace('/^www\./', '', (string) $host);
		if ($host === '' && function_exists('home_url') && function_exists('wp_parse_url')) {
			$host = strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST));
		}
		return untrailingslashit((string) $domain) . '/wp-json/wl/v1/addons.js' . rawurlencode($host === '' ? 'localhost' : $host);
	}

	public function __construct() {
		$this->setting_name = 'Emsfb_addon';
		global $wpdb;
		$this->db = $wpdb;
		$this->get_settings();
		$this->options = get_option( $this->setting_name );
		if ( empty( $this->options ) ) {
			update_option( $this->setting_name, array() );
		}
		add_action( 'admin_menu', array( $this, 'add_addon_menu' ), 11 );
	}
	public function add_addon_menu() {
		add_submenu_page( 'Emsfb', esc_html__('Add-ons', 'easy-form-builder' ),'<span style="color:#ff8fc0">'. esc_html__('Add-ons', 'easy-form-builder' ) .'</span>', 'Emsfb_addon', 'Emsfb_addon', array(
			$this,
			'render_settings'
		) );
	}
	public function get_settings() {
		$settings = get_option( $this->setting_name );
		if ( ! $settings ) {
			update_option( $this->setting_name, array(
				'rest_api_status' => 1,
			) );
		}
		return apply_filters( 'Emsfb_get_settings', $settings );
	}
	public function register_create() {
		if ( false == get_option( $this->setting_name ) ) {
			add_option( $this->setting_name );
		}
	}
	public function render_settings() {
		// Check all bundled add-ons before rendering their remote catalogue. The
		// result is informational for inactive add-ons; enabled incompatible
		// add-ons are also prevented from loading by the shared compatibility
		// guard in the plugin bootstrap.
		$ac = get_setting_Emsfb('decoded');
		$php_addon_issues = emsfb_get_incompatible_addons_efb( $ac );

		// Missing add-on files never lock this page, not even right after a plugin
		// update: it is where an add-on that cannot be restored is reinstalled or
		// switched off. The recovery card is shown above the catalogue instead.
		$efb_recovery_fn = get_efbFunction();
		/* QA r14 A2: no download while the page loads (a slow add-on server held it for 22 s): the recovery card below
		 * restores missing add-ons from the browser, one at a time, with its progress on screen. */
		$addon_recovery_state = $efb_recovery_fn->addon_recovery_state_efb();
		// A locale now in use may lack an add-on language file pruned at install.
		// Runtime scope above: translations never lock or banner this page.
		$efb_recovery_fn->process_addon_i18n_refetch_efb();
		$http_host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		/*
		 * The shared helper is the single source of truth for catalogue requests.
		 * Persian sites retain Whitestudio as the primary legacy source. When it
		 * does not answer, only then is the same catalogue path loaded from
		 * easyformbuilder.ir.
		 */
		$addon_endpoints = $efb_recovery_fn->addon_api_domains_efb();
		$catalogue_domains = isset( $addon_endpoints['endpoints'] )
			? array_values( (array) $addon_endpoints['endpoints'] )
			: array_filter( array( $addon_endpoints['primary'], $addon_endpoints['fallback'] ) );
		$domain = untrailingslashit( (string) $catalogue_domains[0] );

		/*
		 * The catalogue is loaded as a <script src>, so a dead host here is a
		 * blank Add-ons page with no way to recover in-page. QA r18 U3: the
		 * page no longer asks the servers itself (a HEAD of up to 3 s each kept
		 * a Persian owner on a white page for ~6 s when they did not answer).
		 * It uses the last choice, or the first server, and the same check runs
		 * in the background (efbFunction::addon_catalogue_probe_efb(), WP-Cron);
		 * the browser asks the next server's catalogue when one fails
		 * (efb_addons_wait_catalogue_efb(), window.efb_addons_next_src).
		 */
		$next_srcs = array();
		if ( count( $catalogue_domains ) > 1 ) {
			$allowed_domains = array_map( 'untrailingslashit', $catalogue_domains );
			$cached_domain = get_transient( 'emsfb_addons_fa_catalogue_domain' );
			if ( false !== $cached_domain && in_array( untrailingslashit( (string) $cached_domain ), $allowed_domains, true ) ) {
				$domain = untrailingslashit( (string) $cached_domain );
			} elseif ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( \efbFunction::ADDON_CATALOGUE_PROBE_HOOK ) ) {
				wp_schedule_single_event( time(), \efbFunction::ADDON_CATALOGUE_PROBE_HOOK );
			}
			foreach ( $allowed_domains as $candidate ) {
				if ( $candidate !== $domain ) {
					$next_srcs[] = self::catalogue_src_efb( $candidate, $http_host );
				}
			}
		}
		// QA1-014 / QA3-007: the host without its port (":8091" made the address answer 404, which Chrome blocks), and
		// loaded async so a catalogue server that does not answer never holds the page: admin-efb.js shows the
		// catalogue built from Addon_Catalog as soon as the script fails, or after a few seconds.
		wp_register_script('whiteStudioAddone', self::catalogue_src_efb($domain, $http_host), array(), null, array('in_footer' => true, 'strategy' => 'async'));
		wp_add_inline_script('whiteStudioAddone', 'window.efb_addons_next_src=' . wp_json_encode( $next_srcs, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . ';', 'before');

        wp_enqueue_script('whiteStudioAddone');

		$efbFunction = get_efbFunction();
		$noti_pro = intval(get_option('emsfb_pro' ,-1));
		$addon_status = null;
		if ($noti_pro === 0  ){
			// F21 E: a JSON string (an apostrophe in a translation used to end the JS string).
			$noti_pro = 'const noti_exp_efb=' . wp_json_encode($efbFunction->noti_expire_efb(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';

		}else{
			$noti_pro = 'const noti_exp_efb="";';
			$addon_status = emsfb_get_file_access_status_efb();
		}

	?>
	<!-- new code ddd -->
	<?php wp_print_inline_script_tag($noti_pro); ?>

	<!-- Addon Directory Status Check - Only for Pro version -->
	<?php if ($noti_pro !== 0 && $addon_status): ?>
		<?php if (!$addon_status['status']): ?>
			<div class="notice notice-error efb" style="margin: 20px 0;">
				<p><strong><?php echo esc_html__('Addon Installation Issue', 'easy-form-builder'); ?>:</strong></p>
				<p><?php echo esc_html($addon_status['current_message']); ?></p>
				<?php if (!empty($addon_status['error_codes'])): ?>
					<details style="margin-top: 10px;">
						<summary><?php echo esc_html__('Technical Details', 'easy-form-builder'); ?></summary>
						<ul style="margin: 10px 0;">
							<?php foreach ($addon_status['error_codes'] as $error_code): ?>
								<li><code><?php echo esc_html($error_code); ?></code></li>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
				<p><em><?php echo esc_html(sprintf(/* translators: %s: how long ago the add-on folder was checked, such as "5 mins" */ __('Checked %s ago', 'easy-form-builder'), human_time_diff(strtotime($addon_status['checked_at']), current_time('timestamp')))); ?></em></p>
			</div>
		<?php else: ?>
			<div class="notice notice-success efb" style="margin: 20px 0;">
				<p><strong><?php echo esc_html__('System Ready', 'easy-form-builder'); ?>:</strong> <?php echo esc_html($addon_status['current_message']); ?></p>
				<p><em><?php echo esc_html(sprintf(/* translators: %s: how long ago the add-on folder was checked, such as "5 mins" */ __('Checked %s ago', 'easy-form-builder'), human_time_diff(strtotime($addon_status['checked_at']), current_time('timestamp')))); ?></em></p>
			</div>
		<?php endif; ?>
	<?php elseif ($noti_pro !== 0 && !$addon_status): ?>
		<div class="notice notice-info efb" style="margin: 20px 0;">
			<p><?php echo esc_html__('Checking add-on installation capabilities&hellip;', 'easy-form-builder'); ?></p>
			<p><em><?php echo esc_html__('This check runs once after plugin activation. Please refresh the page in a few moments.', 'easy-form-builder'); ?></em></p>
		</div>
	<?php endif; ?>
	<!-- End Addon Directory Status Check -->

	<?php if ( ! empty( $php_addon_issues ) ) : ?>
		<div class="notice notice-error efb" style="margin: 20px 0;">
			<p><strong><?php echo esc_html__( 'Some add-ons need a PHP server change', 'easy-form-builder' ); ?></strong></p>
			<p><?php echo esc_html__( 'Easy Form Builder has safely paused each affected active add-on, so the rest of the plugin can continue working.', 'easy-form-builder' ); ?></p>
			<ul style="list-style: disc; margin: 0 0 0 22px;">
				<?php foreach ( $php_addon_issues as $php_addon_issue ) : ?>
					<li style="margin-bottom: 8px;">
						<strong><?php echo esc_html( $php_addon_issue['name'] ); ?></strong>
						<?php if ( ! empty( $php_addon_issue['enabled'] ) ) : ?>
							<?php echo esc_html__( '(currently enabled and paused)', 'easy-form-builder' ); ?>
						<?php else : ?>
							<?php echo esc_html__( '(not enabled)', 'easy-form-builder' ); ?>
						<?php endif; ?>
						<?php if ( ! empty( $php_addon_issue['disabled_functions'] ) ) : ?>
							&mdash; <?php echo esc_html__( 'disabled in php.ini:', 'easy-form-builder' ); ?>
							<code><?php echo esc_html( implode( ', ', $php_addon_issue['disabled_functions'] ) ); ?></code>.
						<?php endif; ?>
						<?php if ( ! empty( $php_addon_issue['missing_extension_functions'] ) ) : ?>
							&mdash; <?php echo esc_html__( 'not provided by PHP or its required extension:', 'easy-form-builder' ); ?>
							<code><?php echo esc_html( implode( ', ', $php_addon_issue['missing_extension_functions'] ) ); ?></code>.
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><?php echo esc_html__( 'This usually means the needed PHP extension is not installed, or the function is listed in disable_functions in php.ini. Please ask your hosting provider to enable it, then refresh this page.', 'easy-form-builder' ); ?></p>
		</div>
	<?php endif; ?>

	<div id="alert_efb" class="efb mx-5"></div>

	<?php if ( 'none' !== $addon_recovery_state ) : ?>
		<?php echo $efb_recovery_fn->render_addon_recovery_ui_efb( 'inline' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>

	<div class="efb modal fade " id="settingModalEfb" aria-hidden="true" aria-labelledby="settingModalEfb"  role="dialog" tabindex="-1" data-backdrop="static" >
						<div class="efb modal-dialog modal-dialog-centered " id="settingModalEfb_" >
							<div class="efb modal-content efb " id="settingModalEfb-sections">
									<div class="efb modal-header efb">
										<h5 class="efb modal-title efb" ><i class="efb bi-ui-checks mx-2" id="settingModalEfb-icon"></i><span id="settingModalEfb-title"></span></h5>
										<a class="mt-3 mx-3 efb  text-danger position-absolute top-0 <?php echo is_rtl() ? 'start-0' : 'end-0' ?>" id="settingModalEfb-close" onclick="state_modal_show_efb(0)" role="button" role="button"><i class="efb bi-x-lg"></i></a>
									</div>
									<div class="efb modal-body row" id="settingModalEfb-body">
										<?php do_action('efb_loading_card'); ?>
									</div>
	</div></div></div>
	<?php /* QA r19 U4: screen readers hear when the add-on list is there (the waiting line below goes with the page's content). */ ?>
	<p id="efb-addons-live" class="screen-reader-text" role="status" aria-live="polite"></p>
	<div id="tab_container_efb">
			<div class="efb card-body text-center efb">
				<?php do_action('efb_loading_card'); ?>
				<?php /* QA r18 U3: a quiet line while the add-on list is on its way; cleared with the cards. QA r19 U4: it is
				 * empty when the page arrives and its words are put in by the script, so screen readers hear them (a live
				 * region's first content is not read). */ ?>
				<p id="efb-addons-wait-status" class="efb small text-dark mt-2" role="status" aria-live="polite" data-efb-wait="<?php echo esc_attr( html_entity_decode( __( 'Loading&hellip;', 'easy-form-builder' ), ENT_QUOTES, 'UTF-8' ) ); ?>"></p>
			</div>
    </div>
	<!-- end new code dd -->
		<?php
		$pro = intval(get_option('emsfb_pro' ,-1));
		$pro = $pro == 1 ? true : false;
		$maps =false;

		if(is_object($ac) && (!isset($ac->efb_version) || version_compare(EMSFB_PLUGIN_VERSION,$ac->efb_version)!=0)){
			$efbFunction->setting_version_efb_update($ac ,$pro);
		}
		$lang = $efbFunction->text_efb(2);
			wp_register_script('jquery-ui-efb', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/jquery-ui-efb.js', array('jquery'),EMSFB_PLUGIN_VERSION, true);
			wp_enqueue_script('jquery-ui-efb');
			wp_register_script('jquery-dd-efb', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/jquery-dd-efb.js', array('jquery'),EMSFB_PLUGIN_VERSION , true);
			wp_enqueue_script('jquery-dd-efb');
		$img = ["logo" => ''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/logo-easy-form-builder.svg',
		"head"=> ''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/header.png',
		"title"=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/title.svg',
		"recaptcha"=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/reCaptcha.png',
		"movebtn"=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/move-button.gif',
		'logoGif'=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/efb-256.gif',
		];
		$smtp =-1;
		$captcha =false;
		$smtp_m = "";
		$addons = $efbFunction->fun_get_addons_list_efb($ac);
		if(is_object($ac)){
			if( isset($ac->siteKey)&& strlen($ac->siteKey)>5){$captcha="true";}
			/* String compare against "true"/"false" missed the bool and int shapes
			 * the settings row also stores, leaving $smtp at -1. */
			if(emsfb_is_email_sending_enabled_efb($ac)){$smtp=1;}else{$smtp=0;$smtp_m =$lang['sMTPNotWork'];}
		}else{$smtp_m =$lang['goToEFBAddEmailM'];}
		wp_register_script('efb-recorder-js', EMSFB_PLUGIN_URL . 'public/assets/js/recorder-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION, true);
		wp_enqueue_script('efb-recorder-js');
		wp_register_style('efb-recorder-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/recorder-efb.css', array(), EMSFB_PLUGIN_VERSION);
		wp_enqueue_style('efb-recorder-css');
		wp_enqueue_script( 'Emsfb-admin-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/admin-efb.js', array('jquery','efb-recorder-js'), EMSFB_PLUGIN_VERSION, true);
		$efb_var_data = apply_filters('efb_admin_localize_vars', array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce'=> wp_create_nonce("wp_rest"),
			'check' => 2,
			'pro' => $pro ? 1 : 0,
			'rtl' => is_rtl() ,
			'text' => $lang	,
			'plural' => \efbFunction::plural_efb(), // QA r7 B4
			'images' => $img,
			'captcha'=>$captcha,
			'smtp'=>$smtp,
			"smtp_message"=>$smtp,
			'maps'=> $maps,
			'bootstrap' =>$this->check_temp_is_bootstrap(),
			"language"=> get_locale(),
			"addson"=>$addons,
			'wp_lan'=>get_locale(),
			'v_efb'=>EMSFB_PLUGIN_VERSION,
			'setting'=>class_exists('\\Emsfb\\Setting_Secrets') ? \Emsfb\Setting_Secrets::page_copy($ac) : (class_exists('\\Emsfb\\Captcha\\Registry') ? \Emsfb\Captcha\Admin::redact_settings($ac) : $ac),
			'upload_max'=>(int) floor(wp_max_upload_size() / MB_IN_BYTES),
		), 'addon');
		wp_localize_script('Emsfb-admin-js','efb_var',$efb_var_data);
		// F18: plan gate, upgrade dialog and in-page plan change (reads efb_var.capabilities).
		wp_enqueue_script('efb-plan-gate-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/plan-gate-efb.js', array('Emsfb-admin-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/plan-gate-efb.js'), true);
		$efb_val_js_path = EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/val-efb.js';
		$efb_val_js_version = is_readable($efb_val_js_path) ? (string) filemtime($efb_val_js_path) : EMSFB_PLUGIN_VERSION;
		wp_enqueue_script('efb-val-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/val-efb.js', array('jquery', 'efb-email-test-ui'), $efb_val_js_version, true);
		 wp_enqueue_script( 'Emsfb-core-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/core-efb.js', array('jquery','efb-recorder-js'), EMSFB_PLUGIN_VERSION, true);
		 wp_localize_script('Emsfb-core-js','ajax_object_efm_core',array(
			'nonce'=> wp_create_nonce("wp_rest"),
			'check' => 1		));
		wp_enqueue_script('efb-main-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/new-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION, true);
	}
	public function fun_Emsfb_creator()
	{
	}

	public function isScript( $str ) { return preg_match( "/<script.*type=\"(?!text\/x-template).*>(.*)<\/script>/im", $str ) != 0; }
	public function insert_db(){
		if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
		$table_name = $this->db->prefix . "emsfb_form";
		$r =$this->db->insert($table_name, array(
			'form_name' => $this->name,
			'form_structer' => $this->value,
			'form_email' => $this->email,
			'form_created_by' => $this->userId,
			'form_type'=>$this->formtype,
		));
		// A refused insert keeps whatever id an earlier insert in this request
		// left behind; only a real insert may report an id.
		$this->id_  = (false === $r) ? 0 : $this->db->insert_id;
	}
	public function check_temp_is_bootstrap (){

		$cached = get_transient('emsfb_theme_has_bootstrap');
		if ($cached !== false) {
			return $cached === 'yes';
		}

        $it = list_files(get_template_directory());
        $s = false;
        foreach($it as $path) {
            if (preg_match("/\bbootstrap+.+.css+/i", $path))
            {
				$f = emsfb_read_file_efb($path);
                if(preg_match("/col-md-12/i", $f)){
                    $s= true;
                    break;
                }
            }
        }

		set_transient('emsfb_theme_has_bootstrap', $s ? 'yes' : 'no', DAY_IN_SECONDS);
        return  $s;
    }
}
new Addon();
