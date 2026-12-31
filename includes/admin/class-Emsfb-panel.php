<?php
namespace Emsfb;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class Panel_edit  {
	public $nounce;
	protected $db;
	public function __construct() {
		global $wpdb;
		$this->db = $wpdb;
		if ( is_admin() ) {
			$rtl = is_rtl();
			$plugins =['wpsms' => 0,'wpbaker' => 0,'elemntor'=> 0 , 'cache'=>0];
			$plugins_get = get_plugins();
			if (is_plugin_active('wp-sms/wp-sms.php')) {
				$plugins['wpsms']=1;
			}
			$plugins_get =null;
			// SEC-02: the response charts draw with the plugin's own copy of Chart.js (bundled by the release build).
			if (is_readable(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/vendor/chart.umd.min.js')) wp_enqueue_script('efb-chartjs', EMSFB_PLUGIN_URL . 'public/assets/js/vendor/chart.umd.min.js', array(), '4.4.1', true);
			$img = ["logo" => ''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/logo-easy-form-builder.svg',
			"head"=> ''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/header.png',
			"title"=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/title.svg',
			"recaptcha"=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/reCaptcha.png',
			"emailTemplate1"=>''.EMSFB_PLUGIN_URL . 'public/assets/images/email_template1.png',
			"movebtn"=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/move-button.gif',
			'utilsJs'=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/js/utils-efb.js',
			'logoGif'=>''.EMSFB_PLUGIN_URL . 'includes/admin/assets/image/efb-256.gif',
			'plugin_url'=>EMSFB_PLUGIN_URL,
			];
			$efbFunction = get_efbFunction();
			$pro =$efbFunction->is_efb_pro(1);;

			$ac = get_setting_Emsfb('decoded');

			$lang = $efbFunction->text_efb(2);
			$smtp =false;
			$captcha =false;
			$maps=false;
			$mdtest = "15f57cc603c2ea64721ae0d0b5983136";
			$addons = $efbFunction->fun_get_addons_list_efb($ac);
			if(is_object($ac) && isset($ac->osLocationPicker) && $ac->osLocationPicker==1){
				$efbFunction->openstreet_map_required_efb(0);
		    }
			if(is_object($ac) ){
				$server_name = str_replace("www.", "", isset($_SERVER['HTTP_HOST']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '');

				if(isset($ac->siteKey)){$captcha="true";}
				if(emsfb_is_email_sending_enabled_efb($ac)){$smtp=1;}else{$smtp_m =$lang['sMTPNotWork'];}

				$lng = get_locale();
			$k ="";
			$noti_pro = intval(get_option('emsfb_pro' ,-1));
			if ($noti_pro === 0  ){
				// F21 E: a JSON string (an apostrophe in a translation used to end the JS string).
			$noti_pro = 'const noti_exp_efb=' . wp_json_encode($efbFunction->noti_expire_efb(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';';

			}else{
				$noti_pro = 'const noti_exp_efb="";';
			}
			$is_rtl = is_rtl();
			if(is_object($ac) && isset($ac->siteKey))$k= $ac->siteKey;
			if ( strlen( $lng ) > 0 ) {
				$lng = explode( '_', $lng )[0];
				}
			/* QA r14 A2: no download while the page loads (a slow add-on server held it for 22 s): the recovery card below
			 * restores missing add-ons from the browser, one at a time, with its progress on screen. */
			// Scope 'admin': a package from before the add-on shipped its own translations
			// counts as missing here (and only here and on Create), so recovery replaces it.
			$addon_health = $efbFunction->get_addon_local_health_efb( $ac, 'admin' );
			$download_addons = ! empty( $addon_health['missing'] );

			// After a plugin update, block the panel until missing add-on files are
			// reinstalled; show the recovery screen instead of the panel contents.
			$addon_recovery_state = $efbFunction->addon_recovery_state_efb( $ac, 'admin' );
			if ( 'block' === $addon_recovery_state ) {
				echo $efbFunction->render_addon_recovery_ui_efb( 'block', 'admin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				return;
			}
			// A locale now in use may lack an add-on language file pruned at install.
			$efbFunction->process_addon_i18n_refetch_efb();

			if(isset($ac->AdnPAP) && $ac->AdnPAP==1){
					if(!file_exists(EMSFB_PLUGIN_DIRECTORY."/vendor/paypal/paypalefb.php")) {
						$download_addons = true;
					}else{
						require_once(EMSFB_PLUGIN_DIRECTORY."/vendor/paypal/paypalefb.php");
						$paypalefb = new paypalefb() ;
					}
			}
			if(isset($ac->AdnPDP) && $ac->AdnPDP==1){
					if(!file_exists(EMSFB_PLUGIN_DIRECTORY."/vendor/persiadatepicker/persiandate.php")) {
						$download_addons = true;
					}else{
						require_once(EMSFB_PLUGIN_DIRECTORY."/vendor/persiadatepicker/persiandate.php");
						$persianDatePicker = new persianDatePickerEFB() ;
					}
			}
			if(isset($ac->AdnADP) && $ac->AdnADP==1){
					if(!file_exists(EMSFB_PLUGIN_DIRECTORY."/vendor/arabicdatepicker/arabicdate.php")) {
						$download_addons = true;
					}else{
						require_once(EMSFB_PLUGIN_DIRECTORY."/vendor/arabicdatepicker/arabicdate.php");
						$arabicDatePicker = new arabicDatePickerEfb() ;
					}
			}
			if(isset($ac->AdnOF) && $ac->AdnOF==1){
					if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/offline") || !file_exists(EMSFB_PLUGIN_DIRECTORY."/vendor/offline/json/countries.js")) {
						$download_addons = true;
					}
			}
			if(isset($ac->AdnSPF) && $ac->AdnSPF==1){
					if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/stripe")) {
						$download_addons = true;
					}
			}
			if(isset($ac->AdnTLG) && $ac->AdnTLG==1){
					if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/telegram")) {
						$download_addons = true;
					}
			}
			if(isset($ac->AdnSS) && $ac->AdnSS==1){
					if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/smssended")) {
						$download_addons = true;
					}
			}
			if(isset($ac->AdnATF) && $ac->AdnATF==1){
					if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/autofill")) {
						$download_addons = true;
					}
			}
			if(isset($ac->AdnGoS) && $ac->AdnGoS==1){
					if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/googlesheet")) {
						$download_addons = true;
					}
			}
			if(isset($ac->AdnPPF) && $ac->AdnPPF==1){
					if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/persiapay")) {
						$download_addons = true;
					}
			}

				$is_persian_locale = get_locale() === 'fa_IR';
				$renew_required = !$is_persian_locale && (int) get_option('emsfb_addons_renew_required', 0) !== 0;
				$download_backoff = !$is_persian_locale && (int) get_option('emsfb_addons_dl_failures', 0) >= 3;
				// Missing files were already recovered before any panel content was
				// rendered. A failed recovery is explained by the inline/block UI.

				?>
				<style>
					.efb {font-family: 'Roboto', sans-serif!important;}
				</style>

				<!--sideMenu--> <div class="efb sideMenuFEfb efbDW-0" id="sideMenuFEfb">
				<div class="efb side-menu-efb bg-light bg-gradient border text-dark fade efbDW-0 "  id="sideBoxEfb">
					<div class="efb head sidemenu bg-light bg-gradient py-2 my-1">
					<span> </span>
						<a class="efb BtnSideEfb efb close sidemenu  text-danger ec-efb"  data-eventform='sideMenuEfb' onclick="sideMenuEfb(0)" title="<?php echo esc_html__('Close', 'easy-form-builder' )?>"><i class="efb bi-x-lg" ></i></a>
						<a class="efb BtnSideEfb efb close sidemenu px-1  text-success ec-efb"  data-eventform='sideMenuEfbSave' onclick="sideMenuEfb(2)" title="<?php echo esc_html__('Save', 'easy-form-builder' )?>"><i class="bi bi-check2" ></i></a>
					</div>
					<div class="efb mb-5 mx-2 sideMenu" id="sideMenuConEfb"></div>
					</div></div>
				<div id="body_emsFormBuilder" class="efb my-2 <?php echo $is_rtl ? 'ms-3' : 'me-3' ?>">
					<div id="msg_emsFormBuilder" class="efb mx-2">
				</div>
				<div class="efb top_circle-efb-1"></div>
				<script>let sitekye_emsFormBuilder="<?php echo esc_js($k); ?>";</script>
						<?php wp_print_inline_script_tag($noti_pro); ?>
					<nav class="efb navbar navbar-expand-lg navbar-light efb" id="navbar">
						<div class="efb container">
							<a class="efb navbar-brand efb" href="admin.php?page=Emsfb_create" >
								<img src="<?php echo esc_url(EMSFB_PLUGIN_URL.'includes/admin/assets/image/logo-easy-form-builder.svg') ?>" class="efb logo efb" alt="">
								<?php echo esc_html__('Easy Form Builder','easy-form-builder') ?></a>
							<button class="efb navbar-toggler efb" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false" aria-label="Toggle navigation">
								<span class="efb navbar-toggler-icon efb"></span>
							</button>
							<div class="efb collapse navbar-collapse" id="navbarSupportedContent">
								<ul class="efb navbar-nav me-auto mb-2 mb-lg-0">
									<li class="efb nav-item"><a class="efb nav-link efb active ec-efb" data-eventform='forms' id="efb-nav-panel" aria-current="page"  role="button"><?php echo esc_html($lang["forms"]) ?></a></li>
									<li class="efb nav-item<?php echo current_user_can('manage_options') ? '' : ' d-none'; // the settings are an administrator's; kept in the markup, the bar's entries are counted ?>">
										<a class="efb nav-link efb ec-efb" id="efb-nav-setting" data-eventform='setting'  role="button"><?php echo esc_html($lang["settings"]) ?></a>
									</li>
									<li class="efb nav-item">
										<a class="efb nav-link efb ec-efb" href="admin.php?page=Emsfb_create" role="button"><?php echo esc_html($lang["create"]) ?></a>
									</li>
									<li class="efb nav-item">
										<a class="efb nav-link efb ec-efb" id="efb-nav-help" data-eventform='help' role="button"><?php echo esc_html($lang["help"]) ?></a>
									</li>
								</ul>
								<div class="efb d-flex">
									<form class="efb d-flex">
									<?php echo !$is_rtl ? '<i class="efb  bi-search search-icon"></i>' : '' ?>
									<input class="efb form-control efb search-form-control efb-rounded efb mx-2" type="search" id="track_code_emsFormBuilder" placeholder="<?php echo esc_attr($lang["search"]) ?> &hellip;"  aria-label="<?php echo esc_attr($lang["search"]) ?>">
										<a class="efb btn efb btn-outline-pink mx-2 ec-efb" type="submit" id="track_code_btn_emsFormBuilder" data-eventform='searchCC'><?php echo esc_html($lang["search"]) ?></a>
									</form>
									<div class="efb nav-icon efb mx-2">
										<a class="efb nav-link efb" href="https://whitestudio.team/login" target="_blank" rel="noopener" aria-label="<?php /* translators: A11Y-01: the name of the header's account icon link; it opens a new tab */ echo esc_attr__('Your WhiteStudio account (opens in a new tab)', 'easy-form-builder') ?>"><i class="efb  bi-person" aria-hidden="true"></i></a>
									</div>
									<div class="efb nav-icon efb">
										<a class="efb nav-link efb ec-efb" href="https://whitestudio.team/documents" target="_blank" rel="noopener" aria-label="<?php /* translators: A11Y-01: the name of the header's documentation icon link; it opens a new tab */ echo esc_attr__('Easy Form Builder documentation (opens in a new tab)', 'easy-form-builder') ?>"><i class="efb  bi-file-earmark-richtext" aria-hidden="true"></i></a>
									</div>
								</div>
							</div>
						</div>
					</nav>
					<div id="alert_efb" class="efb mx-5"></div>
					<?php if ( 'inline' === $addon_recovery_state ) : ?>
						<?php echo $efbFunction->render_addon_recovery_ui_efb( 'inline', 'admin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
					<!-- end  new nav  -->
						<div class="efb modal fade " id="settingModalEfb" aria-hidden="true" aria-labelledby="settingModalEfb"  role="dialog" tabindex="-1" data-backdrop="static" >
							<div class="efb modal-dialog modal-dialog-centered " id="settingModalEfb_" >
								<div class="efb modal-content efb " id="settingModalEfb-sections">
										<div class="efb modal-header efb">
											<h5 class="efb modal-title efb" ><i class="efb bi-ui-checks mx-2" id="settingModalEfb-icon"></i><span id="settingModalEfb-title"></span></h5>
										<a class="mt-3 mx-3 efb  text-danger position-absolute top-0 <?php echo  is_rtl() ? 'start-0' : 'end-0' ?>" id="settingModalEfb-close" onclick="state_modal_show_efb(0)" role="button" tabindex="0" aria-label="<?php echo esc_attr__('Close', 'easy-form-builder') ?>"><i class="efb bi-x-lg" aria-hidden="true"></i></a>
										</div>
										<div class="efb modal-body" id="settingModalEfb-body">
											<div class="efb card-body text-center">
											<?php  do_action('efb_loading_card'); ?>
										</div></div><!-- settingModalEfb-body-->
						</div></div></div>
						<div class="efb row mb-2">
						<button type="button" class="efb btn btn-secondary" id="back_emsFormBuilder" onClick="fun_emsFormBuilder_back()" style="display:none;" aria-label="<?php echo esc_attr__('Back', 'easy-form-builder') ?>"><i class="efb fa fa-home" aria-hidden="true"></i></button>
						</div>

						<div class="efb row m-0 p-0" id ="content-efb">
						<div class="efb card-body text-center my-5">
							<?php  do_action('efb_loading_card'); ?>
						</div>
						</div>
						<div class="efb mt-3 d-flex justify-content-center align-items-center ">
						<button type="button" id="more_emsFormBuilder" class="efb  btn btn-delete btn-sm" onClick="fun_emsFormBuilder_more()" style="display:none;" aria-label="<?php /* translators: A11Y-01: the name of the icon button under the forms list that shows more forms */ echo esc_attr__('Show more', 'easy-form-builder') ?>"><i class="efb bi-chevron-double-down" aria-hidden="true"></i></button>
						</div></div>
						<datalist id="color_list_efb">
							<option value="#0d6efd"><option value="#198754"><option value="#6c757d"><option value="#ff455f"> <option value="#e9c31a"> <option value="#31d2f2"><option value="#FBFBFB"> <option value="#202a8d"> <option value="#898aa9"> <option value="#ff4b93"><option value="#ffff"><option value="#212529"> <option value="#777777">
						</datalist>
				<?php
				if(is_object($ac) && (!isset($ac->efb_version) || version_compare(EMSFB_PLUGIN_VERSION,$ac->efb_version)!=0)){
					$efbFunction->setting_version_efb_update($ac ,$pro);
				}


			}else{$smtp_m =$lang['goToEFBAddEmailM'];}

			$colors =[];
			$location ='';

			$current_locale = get_locale();
			if (strpos($current_locale, 'de_') === 0) {
				$wsteam_domain = 'de.whitestudio.team';
			} elseif (strpos($current_locale, 'ar') === 0) {
				$wsteam_domain = 'ar.whitestudio.team';
			} elseif (strpos($current_locale, 'fa_') === 0) {
				$wsteam_domain = 'whitestudio.team';
			} else {
				$wsteam_domain = 'whitestudio.team';
			}

			$sid = $efbFunction->efb_code_validate_create(0, 1, 'admin' , 0);
			$plugins['cache'] = $efbFunction->check_for_active_plugins_cache();
			wp_register_script('efb-recorder-js', EMSFB_PLUGIN_URL . 'public/assets/js/recorder-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION, true);
			wp_enqueue_script('efb-recorder-js');
			wp_register_style('efb-recorder-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/recorder-efb.css', array(), EMSFB_PLUGIN_VERSION);
			wp_enqueue_style('efb-recorder-css');
			wp_enqueue_script( 'Emsfb-admin-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/admin-efb.js', array('jquery','efb-recorder-js'), EMSFB_PLUGIN_VERSION);
			// The builder reads typed numbers with window.EFBInline here too (a stored form opened for editing), as on the Create screen.
			if (function_exists('efb_inline_enqueue')) efb_inline_enqueue(true);
			$email_health = $this->get_email_health_status_for_builder();
			$efb_var_data = apply_filters('efb_admin_localize_vars', array(
				'ajax_url' => admin_url('admin-ajax.php'),
				'nonce'=> wp_create_nonce("wp_rest"),
				'pro' => $pro ? 1 : 0,
				'legacy_btn' => function_exists('efb_legacy_link_buttons_efb') && efb_legacy_link_buttons_efb() ? 1 : 0, // F16 phase 2: the preview draws the same buttons as the site
				'admin_hc' => function_exists('efb_admin_hc_on_efb') && efb_admin_hc_on_efb() ? 1 : 0, // F16 phase 2 (J)
				'admin_hc_css' => EMSFB_PLUGIN_URL . 'includes/admin/assets/css/admin-hc-efb.css?ver=' . EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/admin-hc-efb.css'),
				'check' => 0,
				'rtl' => $rtl,
				'text' => $lang,
				'plural' => \efbFunction::plural_efb(), // r7 B4
				// L10N-1: Settings › Localization: the defaults of the phrases this site changed (to mark and reset them).
				'l10n' => class_exists('\\Emsfb\\L10n_Overrides') ? \Emsfb\L10n_Overrides::panel_data() : array('o' => (object) array()),
				'siteName' => get_bloginfo('name'),
				'siteUrl' => home_url(),
				'adminEmail' => get_option('admin_email'),
				'images' => $img,
				'captcha'=>$captcha,
				'smtp'=>$smtp,
				'maps'=> $maps,
				'bootstrap' =>$this->check_temp_is_bootstrap(),
				"language"=> get_locale(),
				"addons"=>$addons,
				'wp_lan'=>get_locale(),
				'location'=>$location,
				// F12b D4: secrets are write-only: never in a page (set / last four only).
				'setting'=>class_exists('\\Emsfb\\Setting_Secrets') ? \Emsfb\Setting_Secrets::page_copy($ac) : (class_exists('\\Emsfb\\Captcha\\Registry') ? \Emsfb\Captcha\Admin::redact_settings($ac) : $ac),
				'v_efb'=>EMSFB_PLUGIN_VERSION,
				'colors'=>$colors,
				'sid'=>$sid,
				'rest_url'=>get_rest_url(null),
				'plugins'=>$plugins,
				'wsteam'=> $wsteam_domain,
				'emailHealth'=>$email_health,
				'emailMonitor' => class_exists('\Emsfb\Email_Monitor') ? \Emsfb\Email_Monitor::get_public_status() : array(),
				'emailDelivery' => class_exists('\Emsfb\Email_Monitor') ? \Emsfb\Email_Monitor::get_delivery_state() : array(),
				'onboarding_pending' => current_user_can('manage_options') && emsfb_onboarding_pending_efb(), // its e-mail check is the administrator's
				'upload_max'=>(int) floor(wp_max_upload_size() / MB_IN_BYTES),
			'post_max'=>(int) wp_convert_hr_to_bytes((string) ini_get('post_max_size')) /* a larger save reaches PHP empty */,
			), 'panel');
			wp_localize_script('Emsfb-admin-js','efb_var',$efb_var_data);
			// F18: plan gate, upgrade dialog and in-page plan change (reads efb_var.capabilities).
			wp_enqueue_script('efb-plan-gate-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/plan-gate-efb.js', array('Emsfb-admin-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/plan-gate-efb.js'));
			$efb_val_js_path = EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/val-efb.js';
			$efb_val_js_version = is_readable($efb_val_js_path) ? (string) filemtime($efb_val_js_path) : EMSFB_PLUGIN_VERSION;
			wp_enqueue_script('efb-val-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/val-efb.js', array('jquery', 'efb-email-test-ui'), $efb_val_js_version);
			// F11: the form settings' "Access and limits" section and the per-form CSS cleaner (twin of Form_Css).
			wp_enqueue_script('efb-form-access-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/form-access-builder-efb.js', array('efb-val-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/form-access-builder-efb.js'));
			wp_enqueue_script('efb-form-limits-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/form-limits-efb.js', array('efb-val-js', 'efb-form-access-builder-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/form-limits-efb.js'));
			// F03: the field-rule engine (twin of Field_Rules) and its settings-panel controls.
			wp_enqueue_script('efb-field-rules-js', EMSFB_PLUGIN_URL . 'public/assets/js/field-rules-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/field-rules-efb.js'));
			wp_enqueue_script('efb-field-rules-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/field-rules-builder-efb.js', array('efb-val-js', 'efb-field-rules-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/field-rules-builder-efb.js'));
			wp_enqueue_style('efb-field-rules-css', EMSFB_PLUGIN_URL . 'public/assets/css/field-rules-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/field-rules-efb.css'));
			// F02: the one-time code rules, the field controls and Settings > Verification.
			wp_enqueue_script('efb-verify-js', EMSFB_PLUGIN_URL . 'public/assets/js/verify-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/verify-efb.js'));
			wp_enqueue_script('efb-verify-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/verify-builder-efb.js', array('efb-val-js', 'efb-verify-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/verify-builder-efb.js'));
			// F07: the upload rules (twin of Uploads::sanitize_key) and the file / dadfile controls (several files, camera, resizing, storage).
			wp_enqueue_script('efb-upload-js', EMSFB_PLUGIN_URL . 'public/assets/js/upload-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/upload-efb.js'));
			wp_enqueue_script('efb-a11y-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/a11y-builder-efb.js', array('efb-val-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/a11y-builder-efb.js')); // F16
			// F17: localized name and address (the chooser, a part's group settings) and EFBNameAddr (the entries' full line).
			wp_enqueue_script('efb-name-address-js', EMSFB_PLUGIN_URL . 'public/assets/js/name-address-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/name-address-efb.js'));
			wp_enqueue_script('efb-name-address-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/name-address-builder-efb.js', array('efb-val-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/name-address-builder-efb.js'));
			wp_enqueue_script('efb-upload-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/upload-builder-efb.js', array('efb-val-js', 'efb-upload-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/upload-builder-efb.js'));
			// F05: the choice rules and runtime (twin of Choices::sanitize_key), "Add in bulk", the choice-field controls and the ranking.
			wp_enqueue_script('efb-choices-js', EMSFB_PLUGIN_URL . 'public/assets/js/choices-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/choices-efb.js'));
			wp_enqueue_script('efb-choices-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/choices-builder-efb.js', array('efb-val-js', 'efb-choices-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/choices-builder-efb.js'));
			wp_enqueue_script('efb-form-check-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/form-check-efb.js', array('efb-val-js', 'efb-field-rules-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/form-check-efb.js'));
			wp_enqueue_style('efb-choices-css', EMSFB_PLUGIN_URL . 'public/assets/css/choices-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/choices-efb.css'));
			// F08: smart tags (the resolver twin), the hidden field's panel, prefill controls and the insert list.
			wp_enqueue_script('efb-smart-tags-js', EMSFB_PLUGIN_URL . 'public/assets/js/smart-tags-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/smart-tags-efb.js'));
			wp_enqueue_script('efb-smart-tags-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/smart-tags-builder-efb.js', array('efb-val-js', 'efb-smart-tags-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/smart-tags-builder-efb.js'));
			wp_enqueue_style('efb-upload-css', EMSFB_PLUGIN_URL . 'public/assets/css/upload-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/upload-efb.css'));
			// F04: the formula and number engine (also formats numbers in the response viewer) and the builder controls.
			// F04 (the Numbers & Calculations add-on, SPLIT §6): its scripts and style from efb_calc_api()['assets'].
			$calc_api_efb = function_exists('efb_calc_api') ? efb_calc_api() : null;
			if ($calc_api_efb && !empty($calc_api_efb['assets']['js'])) {
				$calc_ver_efb = isset($calc_api_efb['assets']['ver']) ? (string) $calc_api_efb['assets']['ver'] : EMSFB_PLUGIN_VERSION;
				wp_enqueue_script('efb-calc-js', $calc_api_efb['assets']['js'], array(), $calc_ver_efb);
				if (!empty($calc_api_efb['assets']['builder_js'])) wp_enqueue_script('efb-calc-builder-js', $calc_api_efb['assets']['builder_js'], array('efb-val-js', 'efb-calc-js'), $calc_ver_efb, true);
				if (!empty($calc_api_efb['assets']['css'])) wp_enqueue_style('efb-calc-css', $calc_api_efb['assets']['css'], array(), $calc_ver_efb);
			}
			// F09: the repeater group (EFBRepeaterCore, the twin of Repeater; the page runtime for the preview) and its builder controls.
			wp_enqueue_script('efb-repeater-js', EMSFB_PLUGIN_URL . 'public/assets/js/repeater-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/repeater-efb.js'));
			wp_enqueue_script('efb-repeater-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/repeater-builder-efb.js', array('efb-val-js', 'efb-repeater-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/repeater-builder-efb.js'));
			// F10: the review page, sections, rich text, visibility by role and the typed signature (rules twin of Layout, builder controls, the preview).
			wp_enqueue_script('efb-layout-js', EMSFB_PLUGIN_URL . 'public/assets/js/layout-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/layout-efb.js'));
			wp_enqueue_script('efb-layout-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/layout-builder-efb.js', array('efb-val-js', 'efb-layout-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/layout-builder-efb.js'));
			wp_enqueue_style('efb-layout-css', EMSFB_PLUGIN_URL . 'public/assets/css/layout-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/layout-efb.css'));
			// F10 phase 2: the PDF viewer's "Choose from the media library" (wp.media, PDFs only).
			if (function_exists('wp_enqueue_media')) wp_enqueue_media();
			// SPLIT: a SPLIT add-on (Typed Signature, Address & Postal, Booking, …) enqueues its builder scripts here.
			do_action('efb_admin_enqueue_builder', 'panel');
			// F12: the form's CAPTCHA service and spam settings in the builder; Settings › Captchas (spam-settings-efb.js below).
			wp_enqueue_script('efb-spam-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/spam-builder-efb.js', array('efb-val-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/spam-builder-efb.js'));
			// F10-C: the rich text editor (the preview, the entry editor) and its allow-list (the viewer shows rich answers with it).
			wp_enqueue_script('efb-rich-text-js', EMSFB_PLUGIN_URL . 'public/assets/js/rich-text-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/rich-text-efb.js'));
			wp_enqueue_style('efb-rich-text-css', EMSFB_PLUGIN_URL . 'public/assets/css/rich-text-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/rich-text-efb.css'));
			wp_enqueue_style('efb-repeater-css', EMSFB_PLUGIN_URL . 'public/assets/css/repeater-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/repeater-efb.css'));
			wp_enqueue_script('efb-verify-settings-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/verify-settings-efb.js', array('efb-verify-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/verify-settings-efb.js'));
			wp_enqueue_style('efb-verify-css', EMSFB_PLUGIN_URL . 'public/assets/css/verify-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/verify-efb.css'));
			wp_enqueue_script('efb-pro-els', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/pro_els-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION);
			$lng_ = get_locale();
			if ( strlen( $lng_ ) > 0 ) {
			$lng_ = explode( '_', $lng_ )[0];
			}
			if("fa_IR"==get_locale()){

				do_action('efb_enqueue_persia');
			}
			// SPLIT §5: the Stripe page script lives in the Stripe add-on (vendor/stripe), loaded only while it can take payments.
			if (function_exists('efb_legacy_gateway_ready') && efb_legacy_gateway_ready('stripe') && is_readable(EMSFB_PLUGIN_DIRECTORY . 'vendor/stripe/assets/js/stripe_pay-efb.js')) {
				wp_register_script('stripe_js', EMSFB_PLUGIN_URL . 'vendor/stripe/assets/js/stripe_pay-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'vendor/stripe/assets/js/stripe_pay-efb.js'), true);
				wp_enqueue_script('stripe_js');
			}
			 wp_enqueue_script( 'Emsfb-core-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/core-efb.js', array('jquery','efb-recorder-js'), EMSFB_PLUGIN_VERSION );
			 wp_localize_script('Emsfb-core-js','ajax_object_efm_core',array(
					'nonce'=> wp_create_nonce("wp_rest"),
					'check' => 0
					));
			wp_enqueue_script('efb-bootstrap-select-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/bootstrap-select.min-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION);
			wp_enqueue_script('efb-main-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/new-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION);
			// window.efbBuilderApi: the builder also opens inside the panel (edit form).
			wp_enqueue_script('efb-builder-api-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/builder-api-efb.js', array('Emsfb-admin-js', 'efb-val-js', 'efb-pro-els', 'efb-main-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/builder-api-efb.js'));
			// F15: undo / redo (EfbHistory), the palette search, the keyboard shortcuts, form versions and export / import.
			wp_enqueue_script('efb-history-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/history-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/history-efb.js'));
			wp_enqueue_script('efb-productivity-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/productivity-efb.js', array('efb-history-js', 'Emsfb-admin-js', 'efb-val-js', 'efb-main-js', 'efb-builder-api-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/productivity-efb.js'));
			wp_enqueue_style('efb-productivity-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/productivity-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/productivity-efb.css'));
			// F15 phase 2: version note, selecting several fields, compact view (builder-bulk-efb.js).
			wp_enqueue_script('efb-builder-bulk-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/builder-bulk-efb.js', array('efb-productivity-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/builder-bulk-efb.js'));
			wp_enqueue_style('efb-builder-bulk-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/builder-bulk-efb.css', array('efb-productivity-css'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/builder-bulk-efb.css'));
			// F16 phase 2 (I): the accessibility check of the builder (a11y-check-efb.js; its styles are in builder-bulk-efb.css).
			wp_enqueue_script('efb-a11y-check-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/a11y-check-efb.js', array('efb-builder-bulk-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/a11y-check-efb.js'));

			if ( isset( $addons['AdnSMF'] ) && (int) $addons['AdnSMF'] >= 1 ) {
				wp_enqueue_style('efb-conditional-logic-css', EMSFB_PLUGIN_URL . 'vendor/logic/logic/assets/admin/css/conditional-logic-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'vendor/logic/logic/assets/admin/css/conditional-logic-efb.css'));
				wp_enqueue_script('efb-conditional-logic-js', EMSFB_PLUGIN_URL . 'vendor/logic/logic/assets/admin/js/conditional-logic-efb.js', array('Emsfb-admin-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'vendor/logic/logic/assets/admin/js/conditional-logic-efb.js'), true);
				wp_enqueue_script('efb-conditional-logic-preview-js', EMSFB_PLUGIN_URL . 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js', array('Emsfb-core-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js'), true);
			}

				wp_register_script('jquery-ui-efb', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/jquery-ui-efb.js', array('jquery'),  true,EMSFB_PLUGIN_VERSION);
				wp_enqueue_script('jquery-ui-efb');
				wp_register_script('jquery-dd-efb', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/jquery-dd-efb.js', array('jquery'),  true,EMSFB_PLUGIN_VERSION);
				wp_enqueue_script('jquery-dd-efb');

			$url = _Public::geo_base_url_efb() . 'js/wp/countries.js'; // SEC-02: the bundled list in a release
			if(isset($ac->AdnOF) && $ac->AdnOF==1){
				$url = EMSFB_PLUGIN_URL . 'vendor/offline/json/countries.js';
			}
			wp_register_script('countries-js', $url, array(), EMSFB_PLUGIN_VERSION, array('in_footer' => true, 'strategy' => 'async'));
			wp_enqueue_script('countries-js');
			wp_register_script('intlTelInput-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/intlTelInput.min-efb.js', array(), EMSFB_PLUGIN_VERSION, true);
			wp_enqueue_script('intlTelInput-js');
			wp_register_style('intlTelInput-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/intlTelInput.min-efb.css',true,EMSFB_PLUGIN_VERSION);
			wp_enqueue_style('intlTelInput-css');
			$value = $efbFunction->efb_list_form();
			$table_name = $this->db->prefix . "emsfb_setting";
			$stng = $this->db->get_results( "SELECT * FROM `$table_name`  ORDER BY id DESC LIMIT 1" );

			if (!empty($stng) && isset($stng[0]->setting)) {
				$decoded = \emsfb_json_decode_efb($stng[0]->setting);
				if ($decoded !== null) {
					// F12b D4: the settings screen gets every secret as {"set":true,"last4":…}, never its value (SEC-05: read in plain text first).
					if (class_exists('\\Emsfb\\Setting_Secrets')) { $decoded = \Emsfb\Setting_Secrets::open($decoded); unset($decoded->email_key); } // the server keeps the e-mail link key
					// Settings opens for an administrator only: anyone else gets the activation code masked, as in efb_var.setting.
					if (class_exists('\\Emsfb\\Setting_Secrets') && !current_user_can('manage_options')) $decoded = \Emsfb\Setting_Secrets::page_copy($decoded);
					elseif (class_exists('\\Emsfb\\Captcha\\Registry')) $decoded = \Emsfb\Captcha\Admin::redact_settings($decoded);
					$stng[0]->setting = json_encode($decoded, JSON_UNESCAPED_UNICODE);
				} elseif (class_exists('\\Emsfb\\Captcha\\Registry')) {
					$stng[0]->setting = '{}';
				}
			}
			$lng = get_locale();
			// The same resolver as everywhere else: forwarding headers only from a trusted proxy.
			if (!class_exists('\\Emsfb\\Privacy')) require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-privacy.php';
			$ip = \Emsfb\Privacy::client_ip();
			// F06: the calendar engines for advanced date answers in the response viewer and CSV.
			if (class_exists('\\Emsfb\\Calendar')) \Emsfb\Calendar::enqueue_admin(false);
			// F12: Settings › Captchas (the CAPTCHA services and spam protection without a CAPTCHA), before list_form-efb.js draws the tab.
			wp_enqueue_script('efb-spam-settings-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/spam-settings-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/spam-settings-efb.js'), true);
			// L10N-1: Settings › Localization (search, changed marks, reset), before list_form-efb.js draws the tab.
			wp_enqueue_script('efb-l10n-settings-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/l10n-settings-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/l10n-settings-efb.js'), true);
			wp_enqueue_style('efb-l10n-settings-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/l10n-settings-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/l10n-settings-efb.css'));
			wp_register_script('Emsfb-list_form-efb-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/list_form-efb.js', array('efb-main-js', 'efb-email-test-ui'),EMSFB_PLUGIN_VERSION, true);
			wp_enqueue_script('Emsfb-list_form-efb-js');
			// F05 phase 2: "Ranking results" on the entries screen of a form with a ranking question.
			wp_enqueue_script('efb-rank-results-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/ranking-results-efb.js', array('Emsfb-list_form-efb-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/ranking-results-efb.js'), true);

			// F14: the entries screen (list on the server, filters, star / spam / trash, notes, edit, resend, export, print, statistics).
			wp_register_script('efb-entries-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/entries-efb.js', array('Emsfb-list_form-efb-js'), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/js/entries-efb.js'), true);
			wp_enqueue_script('efb-entries-js');
			wp_enqueue_style('efb-entries-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/entries-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/entries-efb.css'));

			wp_register_script('Emsfb-email-template-builder-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/email-template-builder-efb.js', array('Emsfb-list_form-efb-js'), EMSFB_PLUGIN_VERSION, true);
			wp_enqueue_script('Emsfb-email-template-builder-js');
			wp_localize_script( 'Emsfb-list_form-efb-js', 'ajax_object_efm',
				array( 'ajax_url' => admin_url( 'admin-ajax.php' ),
					'ajax_value' => $value,
					'language' => $lng_,
					'text' => $lang,
					'nonce'=>wp_create_nonce("wp_rest"),
					'user_name'=> wp_get_current_user()->display_name,
					'user_ip'=> $ip,
					'setting'=>$stng,
					// PAY00 readiness: the forms with a payment field that visitors cannot pay with now (badge in the list).
					'pay_not_ready' => class_exists('\\Emsfb\\Payments\\Readiness') ? (object) \Emsfb\Payments\Readiness::not_ready_forms() : (object) array(),
					'pay_badge' => array('label' => __('Payment setup incomplete', 'easy-form-builder'), 'hint' => __('Visitors cannot pay with this form yet. Open it to see what is missing.', 'easy-form-builder')),
					// SPLIT: the forms that use a feature whose add-on is not usable now (badge "Needs the X add-on").
					'split_forms' => class_exists('\\Emsfb\\Split') ? (object) \Emsfb\Split::forms_needing() : (object) array(),
					'split_badge' => class_exists('\\Emsfb\\Split') ? \Emsfb\Split::badge_texts() : array(),
					'messages_state' =>$this->get_not_read_message(),
					'response_state' =>$this->get_not_read_response(),
					'poster'=> EMSFB_PLUGIN_URL . 'public/assets/images/efb-poster.svg',
					'zone_area'=>_Public::geo_base_url_efb(),
					'bootstrap'=>$this->check_temp_is_bootstrap(),
					'pro'=>$pro ? 1 : 0,
					'devMode'=> get_option('emsfb_dev_mode', '0') === '1' ? 1 : 0,
					/* The response viewer is drawn by the same script here and on
					   the site. The palette an administrator picks in Colors &
					   Fonts belongs to the public box only - this panel is part of
					   wp-admin and keeps the shipped colours - so the script is
					   told which side it is running on. */
					'admin_screen'=> 1,
				));

		}else{
			echo "Easy Form Builder: You don't access this section";
		}
	}
	public function get_not_read_message(){
		if(empty($this->db)){
			global $wpdb;
			$this->db = $wpdb;
		}
		$table_name = $this->db->prefix . "emsfb_msg_";
		// F14: spam and trash are not "new" (Entries::active_sql() is '' before the DB 1.10 upgrade).
		$active = class_exists('\\Emsfb\\Entries') ? \Emsfb\Entries::active_sql() : '';
		$value = $this->db->get_results( "SELECT msg_id,form_id FROM `$table_name` WHERE (read_=0 OR read_=3){$active}" );
		return $value;
	}
	/* Same rule as the Create page: the score of the check the owner ran,
	   against Email_Monitor::HEALTHY_SCORE, instead of a recursive search that
	   could pick a SpamAssassin figure and a threshold nothing else uses. */
	private function get_email_health_status_for_builder() {
		$score = null;
		$threshold = 70;
		if (class_exists('\Emsfb\Email_Monitor')) {
			$delivery = \Emsfb\Email_Monitor::get_delivery_state();
			$score = ('tested' === $delivery['state'] && isset($delivery['score'])) ? $delivery['score'] : null;
			$threshold = \Emsfb\Email_Monitor::HEALTHY_SCORE;
		}

		return array(
			'score' => $score,
			'threshold' => $threshold,
		);
	}
	private function extract_email_score_from_status($value) {
		if (!is_array($value)) {
			return null;
		}

		foreach (array('score', 'spam_score', 'spamScore') as $key) {
			if (isset($value[$key]) && is_numeric($value[$key])) {
				return (float) $value[$key];
			}
		}

		foreach ($value as $item) {
			if (is_array($item)) {
				$score = $this->extract_email_score_from_status($item);
				if ($score !== null) {
					return $score;
				}
			}
		}

		return null;
	}
	public function get_not_read_response(){
		if(empty($this->db)){
			global $wpdb;
			$this->db = $wpdb;
		}
		$table_name_msg = $this->db->prefix . "emsfb_msg_";
		$table_name_rsp = $this->db->prefix . "emsfb_rsp_";

		$value = $this->db->get_results( "SELECT t.msg_id, t.form_id
		FROM `$table_name_msg` AS t
		 INNER JOIN `$table_name_rsp` AS tr
		 ON t.msg_id = tr.msg_id AND tr.read_ = 0" . (class_exists('\\Emsfb\\Entries') ? ' WHERE 1=1' . \Emsfb\Entries::active_sql('t') : '') );
		return $value;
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
