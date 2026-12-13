<?php
namespace Emsfb;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once('functions.php');
// The trait below (payments-efb.php loads it with the payment framework; a bare include of this class gets it here).
if (!trait_exists('\\Emsfb\\Payments\\Legacy_Gateway_Shim', false)) require_once __DIR__ . '/payments/legacy-gateway-shim-efb.php';
class _Public {
	// PAY-OUT step 3: the deprecated legacy_gateway members (one more release): includes/payments/legacy-gateway-shim-efb.php.
	use \Emsfb\Payments\Legacy_Gateway_Shim;
	/** SEC-04: what is stored, e-mailed and exported for a password field's answer: never the password (owner decision 6). */
	const PASSWORD_MASK_EFB = "\u{2022}\u{2022}\u{2022}\u{2022}";
	public $value;
	public $id;
	public $ip;
	public $name;
	public $setting;
	public $db; // SPLIT §5: read by the gateway add-ons on the legacy bridge
	public $efbFunction;
	/** The visitor's address for the owner's Reply-To, set by email_status_efb() for this submission. */
	private $owner_reply_to_efb = '';
	public $lanText;
	public $text_;
	public $pro_efb;
	public $pub_stting;
	public $location;
	public $url;
	public $efb_uid  ;
	public $value_forms =[];
	private $form_cache = [];
	private $addon_recovery_transition_rendered = false;
	private $deferred_form_markup = [];
	private $deferred_form_key = '';
	private $operation_key = '';
	private $operation_data = array();
	/* F01: catalog ids of the masked fields rendered on this page (sent as ajax_object_efm.masks). */
	private $mask_ids_efb = array();
	/* PAY00: set by payment_create_api_efb() for the one request it serves (payments/create). */
	private $pay_create_efb = null;
	/** F10-A: payments/quote (the review page's amount): the submit's checks, then the quote, nothing stored. */
	private $pay_quote_efb = null;
	/* F11: the form gate of the submission this request serves (Form_Gate). */
	private $gate_s0 = null;
	private $gate_fid = 0;
	private $gate_ctx = array();
	private $gate_items = array();
	private $gate_claims = array();
	private $gate_cookie = '';
	private $gate_reserved = false;
	/* F03: unique-value claims of this submission (Field_Rules), taken in insert_message_db(). */
	private $unique_pending_efb = array();
	/* F05: the stable code of a choice refusal, and what insert_message_db() reserves (\Emsfb\Stock). */
	private $choices_code_efb = '';
	/* F04: the stable code of a number refusal (efb_num_nan, _dec, _step, _min, _max, _order) and of a calc field. */
	private $num_code_efb = '';
	private $stock_rows_efb = null;
	private $stock_form_efb = null;
	private $stock_fid_efb = 0;
	private $stock_taken_efb = array();
	private $unique_claimed_efb = array();
	/* F03: code of the field rule that refused the submission (answered with field_id). */
	private $field_rules_code_efb = '';
	/** F14-E: validate_rows_efb() runs for an administrator's edit of an entry (Entries::update), not a visitor's submit. */
	public $validate_admin_edit_efb = false;
	/* F03: field-rule assets on this page (field-rules-efb.js) and the context of one submit. */
	private $field_rules_page_efb = false;
	private $field_rules_ctx_cache_efb = null;
	/* F11-E/F: the runtime owner of the tab that submits (its partial entry is completed). */
	private $runtime_owner_efb = '';
	/* F12: the anti-spam rules of the submission this request serves (Spam::cfg()), null when none apply. */
	private $spam_cfg_efb = null;
	/* F02: verified destinations of this submission (Verification::validate_submission()), consumed in insert_message_db(). */
	private $verification_claims = array();
	/* F02: one-time code assets on this page (verify-efb.js). */
	private $verify_page_efb = false;
	/* F07: files accepted in this submission ([path, url, field_id, store, fnm, size]) and the upload refusal code. */
	private $upload_files_efb = array();
	private $upload_form_row_efb = array();
	private $efb_conditional_upload_ids = array();
	private $upload_code_efb = '';
	/* F06: advdate context of one submission, its refusal code and the rows the commit filters see. */
	private $advdate_ctx_efb = array();
	private $advdate_code_efb = '';
	private $advdate_rows_efb = array();
	private $advdate_committed_efb = false;
	/** PAY00: the instance (webhooks, cron and the return URL run actions through it). */
	public static $instance_efb = null;

	/* Head hoisting - see open_head_hoist_buffer_efb(). */
	private $head_chunks_efb      = [];
	private $head_slot_efb        = '';
	private $head_hoist_ready_efb = false;

	public function __construct() {
		global $wpdb;
		$this->db = $wpdb;
		$this->id =-1;
		$this->pro_efb =false;
		self::$instance_efb = $this;
		// PAY00: notifications of a payment form, when the payment is created and when it is paid.
		add_action('efb_payment_run_actions', array($this, 'run_payment_actions_efb'), 10, 4);
		add_action('rest_api_init',  function(){
			$this->efb_uid  = get_current_user_id();
			$this->efbFunction = get_efbFunction();
			$settings = get_setting_Emsfb('raw');
			register_rest_route('Emsfb/v1','forms/message/add', [
				'methods' => 'POST',
				'callback'=>  [$this,'get_form_public_efb'],
				'permission_callback' => [$this, 'check_nonce_permission_efb']
			]);

			do_action( 'efb_register_payment_rest_routes', $this );
			// PAY00: payments/create, webhook/<gateway>, return/<gateway>, status, poll (only with a gateway).
			if ( class_exists( '\\Emsfb\\Payments\\Routes' ) ) {
				\Emsfb\Payments\Routes::register( $this );
			}

			register_rest_route('Emsfb/v1','forms/response/get', [
				'methods' => 'POST',
				'callback'=>  [$this,'get_track_public_api'],
				'permission_callback' => [$this, 'check_nonce_permission_efb']
			]);
			register_rest_route('Emsfb/v1','forms/response/add', [
				'methods' => 'POST',
				'callback'=>  [$this,'set_rMessage_id_Emsfb_api'],
				'permission_callback' => [$this, 'check_nonce_permission_efb']
			]);
			register_rest_route('Emsfb/v1','autofill/get', [
				'methods' => 'POST',
				'callback'=>  [$this,'get_autofilled_list_efb'],
				'permission_callback' => [$this, 'check_nonce_permission_efb']
			]);
			register_rest_route('Emsfb/v1','forms/file/upload', [
				'methods' => 'POST',
				'callback'=>  [$this,'file_upload_api'],
				'permission_callback' => [$this, 'check_nonce_permission_efb']
			]);

			register_rest_route('Emsfb/v1','forms/recovery/efb_set_password', [
				'methods' => 'POST',
				'callback'=>  [$this,'set_password_efb_api'],
				'permission_callback' => [$this, 'check_nonce_permission_efb']
			]);

			register_rest_route('Emsfb/v1','nonce/refresh', [
				'methods' => 'GET',
				'callback' => [$this, 'efb_nonce_refresh_api'],
				'permission_callback' => '__return_true',
			]);
			register_rest_route('Emsfb/v1','forms/session/prepare', array(
				'methods'=>'POST', 'callback'=>array($this,'prepare_form_session_api'), 'permission_callback'=>'__return_true',
			));
			register_rest_route('Emsfb/v1','forms/operation/status', array(
				'methods'=>'POST','callback'=>array($this,'operation_status_api'),'permission_callback'=>'__return_true',
			));
			register_rest_route('Emsfb/v1','forms/response/session', array(
				'methods'=>'POST','callback'=>array($this,'response_session_api'),'permission_callback'=>array($this,'check_nonce_permission_efb'),
			));

		});

		add_shortcode( 'Easy_Form_Builder_confirmation_code_finder',  array( $this, 'render_form_shortcode_efb' ) );

		add_shortcode( 'EMS_Form_Builder',  array( $this, 'render_form_shortcode_efb' ) );
		add_shortcode( 'ems_form_builder',  array( $this, 'render_form_shortcode_efb' ) );

		/* Priority 10, but registered after core put wpautop there: the
		 * shortcode has to be lifted out of the paragraph wpautop wrapped it in
		 * while it is still a shortcode, which leaves exactly one window - after
		 * priority 10, before do_shortcode at 11. */
		add_filter( 'the_content', array( $this, 'unwrap_shortcode_from_paragraph_efb' ), 10 );
		add_filter( 'widget_text', array( $this, 'unwrap_shortcode_from_paragraph_efb' ), 10 );

		/* Last word on the content, so every filter in between - wpautop
		 * included, wherever a theme has moved it - works on the placeholder
		 * and never on the form markup itself. */
		foreach ( array( 'the_content', 'widget_text_content', 'widget_block_content' ) as $content_filter ) {
			add_filter( $content_filter, array( $this, 'restore_deferred_form_markup_efb' ), PHP_INT_MAX );
		}
		add_action('init',  array($this, 'hide_toolmenu'));
		add_action('wp_ajax_form_preview_efb', [$this, 'form_preview_efb']);
		add_action('delete_preview_page_efb', [$this,'delete_preview_page_efb'], 10, 1);
		// SPLIT §5: the background re-check of pending Stripe payments is registered by the Stripe add-on.

		if (!is_admin()) {
			add_action('wp_enqueue_scripts', [$this, 'init_elementor_compatibility'], 1);
		}

		/* The whole page is buffered so the form's <style>/<script> blocks can be
		 * moved into <head>, which has already been rendered by the time a
		 * shortcode runs. Both hooks are front-end page renders only; a preview,
		 * a REST render or an admin screen never reaches them and keeps the
		 * inline output it has always had. */
		add_action( 'template_redirect', array( $this, 'open_head_hoist_buffer_efb' ), PHP_INT_MAX );
		/* PHP_INT_MAX, not an early priority: the block used to sit inside the
		 * post content, after every stylesheet the theme prints in <head>, and it
		 * won ties on source order. Printed at the very end of wp_head it keeps
		 * exactly that position in the cascade. */
		add_action( 'wp_head', array( $this, 'print_head_hoist_slot_efb' ), PHP_INT_MAX );
	}

public function check_nonce_permission_efb($request) {

	$allowed_origins = apply_filters('efb_allowed_cors_origins', array(
		home_url(),
		site_url()
	));

	$origin = isset($_SERVER['HTTP_ORIGIN']) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) : '';

	if ($origin && in_array($origin, $allowed_origins)) {
		header('Access-Control-Allow-Origin: ' . $origin);
	} else {

		$parsed_origin = wp_parse_url($origin);
		$parsed_home = wp_parse_url(home_url());

		if (isset($parsed_origin['host']) && isset($parsed_home['host']) &&
		    $parsed_origin['host'] === $parsed_home['host']) {
			header('Access-Control-Allow-Origin: ' . $origin);
		}
	}

	header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
	header('Access-Control-Allow-Credentials: true');
		header('Access-Control-Allow-Headers: Content-Type, X-WP-Nonce, Authorization, sid, X-EFB-Form-Id, form_id');
	header('Access-Control-Max-Age: 86400');

	if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
		status_header(200);
		exit();
	}

	if (!isset($_SERVER['HTTP_X_WP_NONCE'])) {
		return new \WP_Error('efb_nonce_missing', __('X-WP-Nonce header is missing', 'easy-form-builder'), array('status' => 403));
	}

	$verify = wp_verify_nonce( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ), 'wp_rest');

	if (!$verify) {

		$sid = sanitize_text_field( wp_unslash($_SERVER['HTTP_SID'] ?? ''));
			$fid = sanitize_text_field( wp_unslash($_SERVER['HTTP_X_EFB_FORM_ID'] ?? $_SERVER['HTTP_FORM_ID'] ?? ''));

		/* A Response Box attachment belongs to a ticket, not to a form, so it
		 * legitimately carries no form id. efb_code_validate_select() already
		 * has a branch for that (fid 0), but demanding a non-empty $fid here
		 * meant this fallback could never run for those uploads: one stale
		 * nonce and the attachment died on a bare 403 with no way to recover.
		 * A live session is proof enough on its own - the response box still
		 * has to clear its own ticket check in resolve_response_upload_scope_efb. */
		if (!empty($sid)) {
			if (!$this->efbFunction) {
				$this->efbFunction = get_efbFunction();
			}

			$sid_valid = $this->efbFunction->efb_code_validate_select($sid, $fid === '' ? 0 : $fid);
			if ($sid_valid) {
					return true;
			}
		}

		return new \WP_Error('efb_nonce_expired', __('Invalid or expired nonce', 'easy-form-builder'), array('status' => 403));
	}

	return true;
}

	/**
	 * REST callback for Emsfb/v1/forms/session/prepare: a live nonce, sid and
	 * signed runtime token for one open form.
	 *
	 * It does not spend the nonce/refresh quota. Every visitor calls it, and on a
	 * shared IP (school, office, mobile carrier) that quota ran out and blocked
	 * submissions. Only a call that creates a new session row is counted, under
	 * its own filterable limit; refreshing a verified context never is. The
	 * browser falls back to the page nonce and sid when this route fails.
	 */
	public function prepare_form_session_api($request) {
		$nonce = $this->efb_issue_rest_nonce_efb();
		if (is_wp_error($nonce)) return $nonce;
		$fid = $request->get_param('form_id');
		if (!is_scalar($fid) || !preg_match('/^[0-9]{1,10}$/D',(string)$fid)) return new \WP_Error('efb_form_invalid','Invalid form.',array('status'=>400));
		$fid = (int)$fid;
		$gate_s0 = null;
		if ($fid > 0) {
			$form = $this->get_form_data_efb($fid);
			if (!$form || (class_exists('\\Emsfb\\Form_Status') && \Emsfb\Form_Status::hidden_for_viewer($fid))) return new \WP_Error('efb_form_missing',__('Form not found.', 'easy-form-builder'),array('status'=>404)); // AI-4: a draft
			$structure = \emsfb_json_decode_efb($form->form_structer,true);
			if (in_array($structure[0]['stateForm'] ?? false,array(true,1,'1'),true) && !is_user_logged_in()) return new \WP_Error('efb_login_required',__('Please log in to use this form.', 'easy-form-builder'),array('status'=>403));
			if (is_array($structure) && isset($structure[0]) && is_array($structure[0])) $gate_s0 = $structure[0];
		}
		if (!class_exists('\\Emsfb\\Form_Runtime')) return new \WP_Error('efb_runtime_unavailable','Form runtime unavailable.',array('status'=>503));
		$previous = $request->get_param('runtime_token');
		$proof = $previous ? \Emsfb\Form_Runtime::verify($previous,$fid) : false;
		if (is_wp_error($proof)) return $proof;
		if ($previous && !$proof) return new \WP_Error('efb_context_expired',__('This form has expired. Please refresh the page and send it again.', 'easy-form-builder'),array('status'=>409));
		/* F11: role, schedule, total cap and per-person limits, for a cached widget or popup too.
		 * 403 with a stable code (efb_role_denied, efb_form_pending, efb_form_closed, efb_form_full,
		 * efb_limit_reached), the visitor's sentence and data.reopen_at when it is known. */
		$gate_block = null;
		if ($gate_s0 !== null && class_exists('\\Emsfb\\Form_Gate') && ($gate_s0['type'] ?? '') !== 'login') {
			$gate_ctx = \Emsfb\Form_Gate::context($fid, array('t0' => $proof && isset($proof['t0']) ? (int) $proof['t0'] : null));
			$gate_err = \Emsfb\Form_Gate::check($gate_s0, $gate_ctx);
			if ($gate_err) return $gate_err;
			if (\Emsfb\Form_Gate::has_rules(\Emsfb\Form_Gate::cfg($gate_s0))) $gate_block = \Emsfb\Form_Gate::public_status($gate_s0, $gate_ctx);
		}
		$this->efbFunction = get_efbFunction();
		$sid = $proof ? $proof['sid'] : '';
		if (!$sid || !$this->efbFunction->efb_code_validate_check($sid,$fid)) {
			// Each new session inserts an emsfb_stts_ row, so creation stays bounded.
			if (!is_user_logged_in() && !$this->efb_ip_rate_allowed_efb('efb_spl_', (int) apply_filters('efb_session_prepare_per_minute', 120))) {
				return new \WP_Error('rest_too_many_requests', __('Too many requests. Please try again shortly.', 'easy-form-builder'), array('status' => 429));
			}
			$sid = $this->efbFunction->efb_code_validate_create($fid,0,'visit',0);
			// F14: one view per new session of a form page. Not a new view: a page that already had a session of
			// its own here (a runtime token: it ended with a submission or expired), or the live session the page
			// was rendered with (page_sid; the render counted it). A cached page's first session is counted here.
			if ($sid && $fid > 0 && !$proof && class_exists('\\Emsfb\\Entries')) {
				$page_sid_efb = $request->get_param('page_sid');
				$page_live_efb = is_string($page_sid_efb) && preg_match('/^[A-Za-z0-9_\-]{6,40}$/', $page_sid_efb) && $this->efbFunction->efb_code_validate_check($page_sid_efb, $fid);
				if (!$page_live_efb) \Emsfb\Entries::bump($fid, 'views');
			}
		} else $this->efbFunction->efb_code_touch_session($sid,$fid);
		if (!$sid) return new \WP_Error('efb_session_storage_failed',__('The form session could not be saved.', 'easy-form-builder'),array('status'=>503));
		$answer = array('nonce'=>$nonce->get_data()['nonce'],'sid'=>$sid,'runtime_token'=>\Emsfb\Form_Runtime::token($fid,$sid,$proof ? $proof['owner'] : '',$proof && isset($proof['t0']) ? (int) $proof['t0'] : null),'refresh_after'=>240);
		if ($gate_block !== null) $answer['gate'] = $gate_block;
		/* F05: places left of each choice with a capacity ({option id: left}), only numbers: a cached page shows
		 * older ones until this fresh (no-store) answer arrives. The submit takes the place atomically anyway. */
		if ($fid > 0 && isset($structure) && is_array($structure) && class_exists('\\Emsfb\\Stock')) {
			$stock_efb = \Emsfb\Stock::left($fid, $structure);
			if ($stock_efb) $answer['stock'] = $stock_efb;
		}
		/* F08: the user tags of this form ({user:display_name}, …) reach the browser only here: an answer that is
		 * no-store and same-origin (efb_issue_rest_nonce_efb), never the cached page. The e-mail only when the
		 * form itself uses {user:email}; nothing for a guest or a form without user tags. */
		if (is_user_logged_in()) $answer['user_name'] = (string) wp_get_current_user()->user_login; // F08 §12.1: not in the cached page
		if ($gate_s0 !== null && class_exists('\\Emsfb\\Smart_Tags') && is_user_logged_in()) {
			$st_uses_efb = \Emsfb\Smart_Tags::uses($gate_s0);
			if (isset($st_uses_efb['user'])) {
				$st_user_efb = \Emsfb\Smart_Tags::current_user(isset($st_uses_efb['user:email']));
				if ($st_user_efb) $answer['smart'] = array('user' => $st_user_efb);
			}
		}
		return new \WP_REST_Response($answer,200);
	}

	public function operation_status_api($request) {
		// The recovery path after an uncertain submit: same-origin and identity only, no quota.
		$nonce=$this->efb_issue_rest_nonce_efb();
		if (is_wp_error($nonce)) return $nonce;
		$data=$request->get_json_params();
		if (!is_array($data) || !is_scalar($data['form_id'] ?? null) || !is_string($data['kind'] ?? null)) return new \WP_Error('efb_operation_invalid','Invalid operation.',array('status'=>400));
		return \Emsfb\Form_Runtime::status($data['kind'],(int)$data['form_id'],$data);
	}

	public function response_session_api($request) {
		nocache_headers();
		if (!\Emsfb\Request_Health::same_origin()) return new \WP_Error('efb_origin_denied','Same origin required.',array('status'=>403));
		$data=$request->get_json_params();
		if (!is_array($data) || !is_scalar($data['id'] ?? null)) return new \WP_Error('efb_ticket_invalid','Invalid ticket.',array('status'=>400));
		$id=absint($data['id']); $track=$this->response_ticket_track_efb($id);
		$proof=\Emsfb\Form_Runtime::verify($data['response_access_token'] ?? '',0);
		if (is_wp_error($proof)) return $proof;
		if (!$track || !$proof || !hash_equals($id.':'.hash('sha256',$track),(string)$proof['sid'])) return new \WP_Error('efb_ticket_denied',__('Reopen the conversation to verify access.', 'easy-form-builder'),array('status'=>403));
		$token=$this->issue_response_upload_token_efb($id,$track);
		if (!$token) return new \WP_Error('efb_ticket_token_storage_failed',__('The attachment session could not be saved.', 'easy-form-builder'),array('status'=>503));
		return new \WP_REST_Response(array('response_upload_token'=>$token,'nonce_msg'=>wp_create_nonce($track)),200);
	}

	/**
	 * Same-origin check, identity restore and a fresh wp_rest nonce, with no
	 * throttle. Shared by nonce/refresh, forms/session/prepare and
	 * forms/operation/status; only nonce/refresh adds the per-IP limit.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function efb_issue_rest_nonce_efb() {
		nocache_headers();
		// This route can restore a logged-in identity and issue its CSRF nonce.
		// Never expose that token to another origin, even with permissive REST CORS.
		if (!class_exists('\\Emsfb\\Request_Health') || !\Emsfb\Request_Health::same_origin()) {
			return new \WP_Error('efb_refresh_origin_denied', __('Token refresh requires a same-origin request.', 'easy-form-builder'), array('status' => 403));
		}

		/* Core's rest_cookie_check_errors() drops the current user to 0 for any
		 * REST request that carries no nonce - which is precisely how this
		 * endpoint is called. Minting the replacement in that state handed a
		 * logged-in browser a logged-out nonce, so the retry that followed
		 * failed the cookie check just like the request it was meant to rescue
		 * and the caller stayed stuck on 403. Restore the identity the auth
		 * cookie already proves (it is HMAC-verified, so this asserts nothing
		 * the cookie does not) before creating the token. */
		if ( ! is_user_logged_in() && defined( 'LOGGED_IN_COOKIE' ) && ! empty( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
			$cookie_user_id = wp_validate_auth_cookie( wp_unslash( $_COOKIE[ LOGGED_IN_COOKIE ] ), 'logged_in' );
			if ( $cookie_user_id ) {
				wp_set_current_user( $cookie_user_id );
			}
		}

		return new \WP_REST_Response( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ), 200 );
	}

	/**
	 * REST callback for Emsfb/v1/nonce/refresh (GET): a fresh wp_rest nonce for
	 * a form left open past the nonce lifetime. Guests are limited per IP
	 * (filter efb_nonce_refresh_per_minute, default 30); logged-in users are not.
	 */
	public function efb_nonce_refresh_api() {
		$nonce = $this->efb_issue_rest_nonce_efb();
		if ( is_wp_error( $nonce ) || is_user_logged_in() ) {
			return $nonce;
		}

		$sid = isset( $_SERVER['HTTP_SID'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SID'] ) ) : '';
		$fid = isset( $_SERVER['HTTP_X_EFB_FORM_ID'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_EFB_FORM_ID'] ) ) : (isset( $_SERVER['HTTP_FORM_ID'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_FORM_ID'] ) ) : '');

		if ( ! $this->efbFunction ) {
			$this->efbFunction = get_efbFunction();
		}

		// Requiring a live sid here is what made this endpoint useless in the one
		// situation it exists for. On a page-cached site the sid is frozen into
		// the stored HTML alongside the nonce, so by the time a visitor needs a
		// refresh that sid has expired too and the refresh 403s - leaving the
		// form permanently unsubmittable until someone purges the cache.
		//
		// Withholding the token protects nothing: for a logged-out visitor
		// wp_create_nonce('wp_rest') is computed from user id 0 and an empty
		// session token, so every anonymous visitor shares the same value and
		// anyone can obtain one by loading any page containing a form. We
		// therefore issue it, and rate-limit per IP so this cannot be used to
		// hammer the site.
		if ( ! $this->efb_nonce_refresh_allowed_efb() ) {
			return new \WP_Error(
				'rest_too_many_requests',
				__( 'Too many requests. Please try again shortly.', 'easy-form-builder' ),
				array( 'status' => 429 )
			);
		}

		// A still-valid session is extended so a genuinely open form keeps
		// working; an expired or absent one no longer blocks the refresh.
		if ( '' !== $sid && method_exists( $this->efbFunction, 'efb_code_touch_session' ) ) {
			$this->efbFunction->efb_code_touch_session( $sid, $fid );
		}

		return $nonce;
	}

	/**
	 * Per-IP throttle for the anonymous nonce refresh above.
	 *
	 * @return bool True when the caller may receive a fresh nonce.
	 */
	private function efb_nonce_refresh_allowed_efb() {
		return $this->efb_ip_rate_allowed_efb( 'efb_nrl_', (int) apply_filters( 'efb_nonce_refresh_per_minute', 30 ) );
	}

	/**
	 * Fixed one-minute window per client IP under its own key prefix.
	 *
	 * @param string $prefix Transient prefix, one per limit.
	 * @param int    $limit  Requests per minute; 0 or less disables the limit.
	 * @return bool True when the caller may proceed.
	 */
	private function efb_ip_rate_allowed_efb( $prefix, $limit ) {
		if ( $limit <= 0 ) {
			return true;
		}

		if ( ! $this->efbFunction ) {
			$this->efbFunction = get_efbFunction();
		}

		$ip = method_exists( $this->efbFunction, 'get_ip_address' ) ? $this->efbFunction->get_ip_address() : '';
		if ( '' === $ip ) {
			return true;
		}

		$key   = $prefix . md5( $ip . '|' . gmdate( 'YmdHi' ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, 2 * MINUTE_IN_SECONDS );

		return true;
	}

	public function init_elementor_compatibility() {

		if (is_admin()) {
			return;
		}

		$elementor_active = $this->is_elementor_active();

		if ($elementor_active) {

			add_action('wp_head', [$this, 'simple_elementor_fix'], 1);
			add_action('wp_footer', [$this, 'simple_elementor_fix_footer'], 1);

		}
	}

	private function safe_wp_script_is($handle, $list = 'enqueued') {

		if (!did_action('wp_enqueue_scripts') && !did_action('admin_enqueue_scripts') && !did_action('login_enqueue_scripts')) {
			return false;
		}

		if (function_exists('wp_script_is')) {
			return wp_script_is($handle, $list);
		}

		return false;
	}

	public function is_elementor_active() {

		if (is_admin()) {
			return false;
		}

		if (class_exists('\Elementor\Plugin') || defined('ELEMENTOR_VERSION')) {
			return true;
		}

		if (function_exists('is_plugin_active') && is_plugin_active('elementor/elementor.php')) {
			return true;
		}

		global $post;
		if (is_object($post) && isset($post->post_content)) {
			if (strpos($post->post_content, 'elementor') !== false ||
			    strpos($post->post_content, 'data-elementor-type') !== false) {
				return true;
			}
		}

		if ($this->safe_wp_script_is('elementor-frontend', 'enqueued') ||
		    $this->safe_wp_script_is('elementor-frontend', 'registered')) {
			return true;
		}

		return false;
	}

	public function enqueue_jquery(){

		if (is_admin()) {
			return;
		}

		$elementor_active = false;

		if (class_exists('\Elementor\Plugin') || defined('ELEMENTOR_VERSION')) {
			$elementor_active = true;
		}

		if (function_exists('is_plugin_active') && is_plugin_active('elementor/elementor.php')) {
			$elementor_active = true;
		}

		if ($this->safe_wp_script_is('elementor-frontend', 'enqueued') ||
		    $this->safe_wp_script_is('elementor-frontend', 'registered') ||
		    $this->safe_wp_script_is('elementor-frontend', 'to_do')) {
		$elementor_active = true;
	}

	if (isset($_SERVER['REQUEST_URI']) && strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 'elementor') !== false) {
		$elementor_active = true;
	}
		global $post;
		if (is_object($post) && method_exists($post, 'get_content')) {
			if (strpos($post->post_content, 'elementor') !== false) {
				$elementor_active = true;
			}
		}

		global $post;
		$has_elementor_content = false;
		if (is_object($post) && isset($post->post_content)) {
			$has_elementor_content = strpos($post->post_content, 'elementor') !== false;
		}

		if ($elementor_active || $has_elementor_content) {

			return;
		}

		if ( ! wp_script_is( 'jquery', 'enqueued' ) ) {
			wp_enqueue_script('jquery');
		}
	}

	public function hide_toolmenu(){

		if(is_user_logged_in()){
			$user = wp_get_current_user();
			if ( in_array( 'subscriber', (array) $user->roles ) ) {

					show_admin_bar( false );
			}
		}
	}

	public function simple_elementor_fix() {

		if (!is_admin() && !current_user_can('edit_posts') && $this->is_elementor_active()) {
			?>
			<script>

			window.elementorFrontendConfig = window.elementorFrontendConfig || {};
			window.elementorFrontendConfig.tools = window.elementorFrontendConfig.tools || {};
			window.elementorFrontendConfig.settings = window.elementorFrontendConfig.settings || {};
			</script>
			<?php
		}
	}

	public function simple_elementor_fix_footer() {

		if (!is_admin() && !current_user_can('edit_posts') && $this->is_elementor_active()) {
			?>
			<script>

			(function() {

				var safeConfig = {
					tools: {
						hash: {},
						ajax: {},
						request: {},
						utils: {}
					},
					settings: {
						page: {},
						general: {},
						editorPreferences: {}
					}
				};

				window.elementorFrontendConfig = window.elementorFrontendConfig || safeConfig;
				window.elementorFrontendConfig.tools = window.elementorFrontendConfig.tools || safeConfig.tools;
				window.elementorFrontendConfig.settings = window.elementorFrontendConfig.settings || safeConfig.settings;

				var attempts = 0;
				var checkElementor = setInterval(function() {
					attempts++;

					if (window.elementorFrontend && typeof window.elementorFrontend === 'object') {

						Object.defineProperty(window.elementorFrontend, 'config', {
							get: function() {
								return window.elementorFrontendConfig || safeConfig;
							},
							set: function(value) {
								if (value && typeof value === 'object') {
									window.elementorFrontendConfig = value;
									window.elementorFrontendConfig.tools = window.elementorFrontendConfig.tools || safeConfig.tools;
									window.elementorFrontendConfig.settings = window.elementorFrontendConfig.settings || safeConfig.settings;
								}
							},
							configurable: true,
							enumerable: true
						});

						if (window.elementorFrontend.initOnReadyComponents) {
							var originalInitOnReadyComponents = window.elementorFrontend.initOnReadyComponents;
							window.elementorFrontend.initOnReadyComponents = function() {
								try {

									this.config = window.elementorFrontendConfig || safeConfig;

									this.config.tools = safeConfig.tools;
									this.config.settings = safeConfig.settings;

									try {

										var result = originalInitOnReadyComponents.call(this);

										return result;
									} catch (innerError) {
										console.warn('EFB: Inner method error, using safe fallback:', innerError);

										return {};
									}
								} catch (e) {
									console.warn('EFB: Caught initOnReadyComponents error:', e);

									return {};
								}
							};
						}

						if (window.elementorFrontend.init) {
							var originalInit = window.elementorFrontend.init;
							window.elementorFrontend.init = function() {
								try {
									this.config = this.config || safeConfig;
									this.config.tools = this.config.tools || safeConfig.tools;
									this.config.settings = this.config.settings || safeConfig.settings;

									return originalInit.apply(this, arguments);
								} catch (e) {
									console.warn('EFB: Caught init error:', e);
									return {};
								}
							};
						}

						clearInterval(checkElementor);
					}

					if (attempts > 500) {
						clearInterval(checkElementor);
					}
				}, 10);
			})();
			</script>
			<?php
		}
	}
	/**
	 * Shortcode entry point for every form.
	 *
	 * The rendering itself stays in EFB_Form_Builder(). What this adds is the
	 * guarantee that no content filter gets to rewrite the result.
	 *
	 * wpautop() is the one that does the damage. It splits content after every
	 * closing block tag and wraps each piece that does not begin with a block
	 * tag in a paragraph, so a marker comment or a bare input between two
	 * fields comes back as <p><!--startTag file--><div ...>, an opening <p> the
	 * browser has to close on its own - the stray empty paragraphs users see
	 * between the fields. Core runs wpautop before do_shortcode and block
	 * content skips it entirely, which is why the same form is intact on most
	 * sites and torn apart on a theme that moved the filter.
	 *
	 * Chasing filter order theme by theme is not winnable, so the markup simply
	 * is not there while the filters run: the shortcode leaves a placeholder
	 * comment behind, and restore_deferred_form_markup_efb() puts the real
	 * markup back once every other filter has had its turn. Outside a content
	 * filter - a theme template calling do_shortcode(), or a page builder
	 * widget - nothing would swap the placeholder back, so the markup is
	 * returned directly and the wpautop-proofing on it has to stand on its own.
	 */
	/**
	 * F11-H: the form id of [EMS_Form_Builder id=5], [EMS_Form_Builder 5] or [EMS_Form_Builder id=5 popup=1].
	 * end($atts) took the last attribute, so any extra attribute picked the wrong form. Order: the
	 * id attribute, then the first bare positional number, then (old behaviour) the last value.
	 */
	public static function form_id_from_atts_efb( $atts ) {
		if ( ! is_array( $atts ) ) return $atts;
		if ( isset( $atts['id'] ) && is_scalar( $atts['id'] ) && '' !== (string) $atts['id'] ) return $atts['id'];
		foreach ( $atts as $k => $v ) {
			if ( is_int( $k ) && is_scalar( $v ) && preg_match( '/^\d+$/', (string) $v ) ) return $v;
		}
		return empty( $atts ) ? '' : end( $atts );
	}

	/** F11-H: the popup attributes of the shortcode (popup, popup_label, popup_style, popup_delay), or null. */
	public static function popup_atts_efb( $atts ) {
		if ( ! is_array( $atts ) || ! isset( $atts['popup'] ) || ! in_array( strtolower( (string) $atts['popup'] ), array( '1', 'true', 'yes', 'on' ), true ) ) return null;
		$style = isset( $atts['popup_style'] ) && 'link' === strtolower( (string) $atts['popup_style'] ) ? 'link' : 'button';
		$delay = isset( $atts['popup_delay'] ) && preg_match( '/^\d{1,4}$/', (string) $atts['popup_delay'] ) ? min( 3600, (int) $atts['popup_delay'] ) : 0;
		$label = isset( $atts['popup_label'] ) && is_scalar( $atts['popup_label'] ) ? trim( wp_strip_all_tags( (string) $atts['popup_label'] ) ) : '';
		return array( 'style' => $style, 'delay' => $delay, 'label' => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 80 ) : substr( $label, 0, 80 ) );
	}

	/**
	 * F11-H: the form inside a native <dialog> (showModal: focus kept inside, Esc closes, focus goes
	 * back to the button). aria-labelledby points at the form's name. Logical properties only (RTL);
	 * full screen under 576 px (public/assets/css/form-popup-efb.css). One form once per page, as before.
	 */
	public static function popup_markup_efb( $inner, $form_id, array $p, $form_name, $close_label, $open_label ) {
		$id = (int) $form_id;
		$label = '' !== $p['label'] ? $p['label'] : $open_label;
		$cls = 'link' === $p['style'] ? 'efb efb-popup-open btn btn-link p-0' : 'efb efb-popup-open btn btn-primary';
		return '<div class="efb efb-popup-wrap" data-formid="' . $id . '">'
			. '<button type="button" class="' . $cls . '" id="efb-dlg-open-' . $id . '" aria-haspopup="dialog" aria-controls="efb-dlg-' . $id . '" data-efb-popup="' . $id . '" data-efb-popup-delay="' . (int) $p['delay'] . '">' . esc_html( $label ) . '</button>'
			. '<dialog id="efb-dlg-' . $id . '" class="efb efb-popup" aria-labelledby="efb-dlg-title-' . $id . '">'
			. '<div class="efb efb-popup-head"><h2 class="efb efb-popup-title" id="efb-dlg-title-' . $id . '">' . esc_html( $form_name ) . '</h2>'
			. '<button type="button" class="efb efb-popup-close" aria-label="' . esc_attr( $close_label ) . '" data-efb-popup-close="' . $id . '"><span aria-hidden="true">&times;</span></button></div>'
			. '<div class="efb efb-popup-body">' . $inner . '</div>'
			. '</dialog></div>';
	}

	/** F11: the styles of the popup, the save-and-continue dialog and the consent box. */
	public static function enqueue_access_css_efb() {
		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'efb-form-access', EMSFB_PLUGIN_URL . 'public/assets/css/form-access-efb.css', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime( EMSFB_PLUGIN_DIRECTORY . 'public/assets/css/form-access-efb.css' ) );
		}
	}

	/** PERF-02: the add-on codes whose emsfb_addon_<code> option get_setting_Emsfb('pub') reads (Emsfb::get_addons_list_efb()). */
	const PUB_ADDON_CODES_EFB = array('AdnSS', 'AdnATF', 'AdnGoS', 'AdnTLG', 'AdnPAP', 'AdnSPF', 'AdnPPF', 'AdnOF', 'AdnATC', 'AdnCPF', 'AdnESZ', 'AdnSE', 'AdnWHS', 'AdnWSP', 'AdnSMF', 'AdnPLF', 'AdnMSF', 'AdnBEF', 'AdnPDP', 'AdnADP', 'AdnHSH');

	/**
	 * PERF-02: a form page read about twenty options that are not autoloaded, most of them absent (an add-on that is not
	 * installed has no emsfb_addon_<code>): one query each on a site without an object cache. They are loaded in one
	 * query (wp_prime_option_caches(), WordPress 6.4; the same by hand before), the absent ones remembered as absent.
	 * Once per request; the readers keep calling get_option() as before.
	 */
	public static function prime_page_options_efb() {
		static $done = false;
		if ($done || !function_exists('get_option')) return;
		$done = true;
		$names = array('emsfb_addon_recovery_cron_cleanup', 'emsfb_prv_forms', 'emsfb_sms_db');
		foreach (self::PUB_ADDON_CODES_EFB as $code) $names[] = 'emsfb_addon_' . $code;
		if (function_exists('wp_prime_option_caches')) { wp_prime_option_caches($names); return; }
		global $wpdb;
		$alloptions = wp_load_alloptions();
		$names = array_values(array_filter($names, function ($n) use ($alloptions) { return !isset($alloptions[$n]) && false === wp_cache_get($n, 'options'); }));
		if (!$names) return;
		$rows = $wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (" . implode(',', array_fill(0, count($names), '%s')) . ')', $names)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built for each name
		$found = array();
		foreach ((array) $rows as $r) { $found[$r->option_name] = true; wp_cache_add($r->option_name, $r->option_value, 'options'); }
		$not = wp_cache_get('notoptions', 'options');
		$not = is_array($not) ? $not : array();
		foreach ($names as $n) if (!isset($found[$n])) $not[$n] = true;
		wp_cache_set('notoptions', $not, 'options');
	}

	public function render_form_shortcode_efb( $atts = array(), $content = null, $tag = '' ) {
		self::prime_page_options_efb();
		// AI-4: a draft form shows nothing to visitors; the plugin's admins see it with a notice (Form_Status::render_note()).
		$draft_note = class_exists( '\\Emsfb\\Form_Status' ) ? \Emsfb\Form_Status::render_note( (int) self::form_id_from_atts_efb( $atts ) ) : null;
		if ( '' === $draft_note ) return '';
		$markup = $this->EFB_Form_Builder( $atts );
		// QA2-008: a second copy of a form on one page is removed by the browser (core-efb.js); an administrator reads why.
		static $efb_seen = array();
		$fid_seen = (int) self::form_id_from_atts_efb( $atts );
		if ( $fid_seen > 0 && is_string( $markup ) && '' !== $markup && isset( $efb_seen[ $fid_seen ] ) && current_user_can( 'manage_options' ) ) {
			$markup = '<p class="efb efb-dup-note small" role="note">' . esc_html__( 'This form is already on this page: visitors see only its first copy.', 'easy-form-builder' ) . '</p>' . $markup;
		}
		if ( $fid_seen > 0 && is_string( $markup ) && '' !== $markup ) $efb_seen[ $fid_seen ] = true;
		// F11-H: [EMS_Form_Builder id=5 popup="1" popup_label="…" popup_style="button|link" popup_delay="0"] (Free Plus).
		$popup = self::popup_atts_efb( $atts );
		if ( $popup && is_string( $markup ) && '' !== $markup && ( ! class_exists( '\\Emsfb\\Form_Gate' ) || \Emsfb\Form_Gate::plan_ok( 'popup' ) ) ) {
			$fid = (int) self::form_id_from_atts_efb( $atts );
			$name = '';
			$row = $fid > 0 ? $this->get_form_data_efb( $fid, array( 'form_structer', 'form_type' ) ) : null;
			if ( $row && isset( $row->form_structer ) ) {
				$rows = \emsfb_json_decode_efb( \emsfb_json_normalize_efb( $row->form_structer ), true );
				if ( is_array( $rows ) && isset( $rows[0]['formName'] ) && is_string( $rows[0]['formName'] ) ) $name = str_replace( '@efb@dq#', '"', $rows[0]['formName'] );
			}
			$l = $this->efbFunction ? $this->efbFunction->text_efb( array( 'popupClose', 'popupOpen' ) ) : array();
			$markup = self::popup_markup_efb( $markup, $fid, $popup, $name, isset( $l['popupClose'] ) ? $l['popupClose'] : 'Close', '' !== $name ? $name : ( isset( $l['popupOpen'] ) ? $l['popupOpen'] : 'Open the form' ) );
			self::enqueue_access_css_efb();
		}
		if ( is_string( $draft_note ) && is_string( $markup ) ) $markup = $draft_note . $markup;
		$markup = emsfb_autop_safe_markup_efb( $markup );

		if ( ! is_string( $markup ) || '' === $markup || ! $this->content_filter_is_running_efb() ) {
			return $markup;
		}

		if ( '' === $this->deferred_form_key ) {
			// New every request, so nothing saved in a post can pose as a placeholder.
			$this->deferred_form_key = strtolower( wp_generate_password( 12, false, false ) );
		}

		$placeholder = '<!--emsfb-form-' . count( $this->deferred_form_markup ) . '-' . $this->deferred_form_key . '-->';

		$this->deferred_form_markup[ $placeholder ] = $markup;

		return $placeholder;
	}

	/**
	 * Whether a content filter that ends in restore_deferred_form_markup_efb()
	 * is currently running - the one condition under which handing back a
	 * placeholder instead of the form is safe.
	 */
	private function content_filter_is_running_efb() {
		foreach ( array( 'the_content', 'widget_text_content', 'widget_block_content' ) as $content_filter ) {
			if ( doing_filter( $content_filter ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Put the form markup back in place of its placeholder.
	 */
	public function restore_deferred_form_markup_efb( $content ) {
		if ( ! is_string( $content ) || empty( $this->deferred_form_markup ) || false === strpos( $content, '<!--emsfb-form-' ) ) {
			return $content;
		}

		/* The markup stays in the registry after it is used: a theme that runs
		 * the content filters twice over the same post has to get a form both
		 * times, and a consumed placeholder would leave the second pass with an
		 * invisible comment where the form should be. */
		foreach ( $this->deferred_form_markup as $placeholder => $markup ) {
			if ( false === strpos( $content, $placeholder ) ) {
				continue;
			}

			// wpautop may have wrapped the placeholder while it stood in for the form.
			$content = $this->lift_out_of_paragraph_efb( $content, '#(' . preg_quote( $placeholder, '#' ) . ')#' );
			$content = str_replace( $placeholder, $markup, $content );
		}

		return $content;
	}

	/**
	 * Start buffering the page so that <head> can still be written to.
	 *
	 * A shortcode runs inside the_content, long after wp_head() has produced
	 * its markup - but not after it has been *sent*: the whole page is still a
	 * PHP buffer at that point. Holding a buffer of our own across the render
	 * lets a form's stylesheet and its globals be dropped into the slot printed
	 * in <head>, instead of in the middle of the post content, where a
	 * <link rel="stylesheet"> blocks rendering at the worst possible moment and
	 * the icon rules arrive after the icons they style.
	 *
	 * Front-end page renders only. A preview, a REST render, an admin screen or
	 * a theme that never calls wp_head() reaches no slot, and every hoisted
	 * block falls back to the inline output the plugin has always produced.
	 */
	public function open_head_hoist_buffer_efb() {
		if ( '' !== $this->head_slot_efb ) {
			return;
		}
		if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		if ( ! apply_filters( 'emsfb_hoist_form_assets_to_head', true ) ) {
			return;
		}

		// New every request, so nothing saved in a post can pose as the slot.
		$this->head_slot_efb = '<!--emsfb-head-' . strtolower( wp_generate_password( 12, false, false ) ) . '-->';

		ob_start( array( $this, 'fill_head_hoist_slot_efb' ) );
	}

	/**
	 * Print the slot the collected blocks are moved into.
	 */
	public function print_head_hoist_slot_efb() {
		if ( '' === $this->head_slot_efb ) {
			return;
		}

		/* Only now is hoisting safe to promise the renderer: the slot is in the
		 * buffer, so a block handed over from here on has somewhere to land. */
		$this->head_hoist_ready_efb = true;

		echo $this->head_slot_efb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated marker comment.
	}

	/**
	 * Take a head-safe block off the renderer's hands.
	 *
	 * Returns '' once the block is claimed for <head>, and the block itself
	 * when there is nowhere to put it. Every caller prints what comes back, so
	 * the fallback is byte for byte the output there was before.
	 *
	 * Head-safe means: stylesheets, and script that only defines things. The
	 * per-field script block is not head-safe - it reads the elements it is
	 * about the moment it runs - and stays below the form where it was.
	 */
	private function hoist_to_head_efb( $chunk ) {
		if ( ! is_string( $chunk ) || '' === trim( $chunk ) ) {
			return '';
		}
		if ( ! $this->head_hoist_ready_efb ) {
			return $chunk;
		}

		/* Two forms on a page ask for the same icon rules and the same reset,
		 * and a second copy is kilobytes that change nothing. Only an identical
		 * block is dropped; anything form-specific differs and is kept. */
		if ( ! in_array( $chunk, $this->head_chunks_efb, true ) ) {
			$this->head_chunks_efb[] = $chunk;
		}

		return '';
	}

	/**
	 * Put the collected blocks into <head> and hand the page on.
	 */
	public function fill_head_hoist_slot_efb( $html ) {
		if ( ! is_string( $html ) || '' === $this->head_slot_efb ) {
			return $html;
		}

		$payload = implode( '', $this->head_chunks_efb );

		if ( false !== strpos( $html, $this->head_slot_efb ) ) {
			return str_replace( $this->head_slot_efb, $payload, $html );
		}

		if ( '' === $payload ) {
			return $html;
		}

		/* The slot is gone, so an optimiser that strips HTML comments ran on a
		 * buffer of its own nested inside this one. The blocks still have to
		 * reach the page: before </head>, or before </body> on a document with
		 * no head to speak of. */
		foreach ( array( '</head>', '</body>' ) as $tag ) {
			$at = stripos( $html, $tag );
			if ( false !== $at ) {
				return substr( $html, 0, $at ) . $payload . substr( $html, $at );
			}
		}

		return $html . $payload;
	}

	/**
	 * Lift the form shortcode out of a paragraph wpautop wrapped it in.
	 *
	 * Core's shortcode_unautop() only rescues a shortcode that sits alone in
	 * its paragraph. Written next to other text - "Contact us: [EMS_Form_Builder
	 * id=1]" - the shortcode stays inside the <p>, and once it expands to a
	 * <div> the browser closes that paragraph early and leaves the orphaned
	 * </p> behind as an empty paragraph beside the form.
	 */
	public function unwrap_shortcode_from_paragraph_efb( $content ) {
		if ( ! is_string( $content ) || false === strpos( $content, '[' ) || false === stripos( $content, '<p' ) ) {
			return $content;
		}

		return $this->lift_out_of_paragraph_efb(
			$content,
			'#(\[(?:EMS_Form_Builder|ems_form_builder|Easy_Form_Builder_confirmation_code_finder)(?![\w-])[^\]]*\])#i'
		);
	}

	/**
	 * Split every paragraph that contains $needle so the match ends up beside
	 * the paragraph instead of inside it. Text around it keeps its paragraph;
	 * a paragraph left holding nothing else is dropped.
	 *
	 * $needle must hold exactly one capturing group - the part to lift out.
	 */
	private function lift_out_of_paragraph_efb( $content, $needle ) {
		if ( ! preg_match( $needle, $content ) ) {
			return $content;
		}

		$unwrapped = preg_replace_callback(
			'#<p(\s[^>]*)?>(.*?)</p>#is',
			static function ( $paragraph ) use ( $needle ) {
				if ( ! preg_match( $needle, $paragraph[2] ) ) {
					return $paragraph[0];
				}

				$pieces = preg_split( $needle, $paragraph[2], -1, PREG_SPLIT_DELIM_CAPTURE );

				if ( ! is_array( $pieces ) ) {
					return $paragraph[0];
				}

				$attributes = isset( $paragraph[1] ) ? $paragraph[1] : '';
				$rebuilt    = '';

				foreach ( $pieces as $index => $piece ) {
					if ( $index % 2 ) {
						// The match itself, now a sibling of the paragraph rather than its child.
						$rebuilt .= $piece;
					} elseif ( '' !== trim( $piece ) ) {
						$rebuilt .= '<p' . $attributes . '>' . $piece . '</p>';
					}
				}

				return $rebuilt;
			},
			$content
		);

		return ( null === $unwrapped ) ? $content : $unwrapped;
	}

	public function EFB_Form_Builder($id){
			$page_builder="";
			$action_post = isset($_GET['action']) ? sanitize_key( wp_unslash( $_GET['action'] ) ) :'';

			$is_beaver_active = false;
			if (class_exists('\FLBuilderModel') && method_exists('\FLBuilderModel', 'is_builder_active')) {
				try {
					$is_beaver_active = \FLBuilderModel::is_builder_active();
				} catch (\Exception $e) {
					$is_beaver_active = false;
				} catch (\Error $e) {
					$is_beaver_active = false;
				}
			}

			$is_divi_enabled = false;
			if (defined('ET_FB_ENABLED')) {
				try {
					$is_divi_enabled = ET_FB_ENABLED;
				} catch (\Exception $e) {
					$is_divi_enabled = false;
				} catch (\Error $e) {
					$is_divi_enabled = false;
				}
			}

			$is_oxygen_enabled = false;
			if (defined('SHOW_CT_BUILDER')) {
				try {
					$is_oxygen_enabled = SHOW_CT_BUILDER;
				} catch (\Exception $e) {
					$is_oxygen_enabled = false;
				} catch (\Error $e) {
					$is_oxygen_enabled = false;
				}
			}

			$is_editor_mode = (
				is_admin() ||
				isset($_GET['vc_editable']) ||
				isset($_GET['vcv-ajax']) ||
				isset($_GET['vcv-action']) ||
				$action_post == 'elementor' ||
				isset($_GET['elementor-preview']) ||

				isset($_GET['et_fb']) ||
				isset($_GET['et_bfb']) ||
				$is_divi_enabled ||

				isset($_GET['fl_builder']) ||
				$is_beaver_active ||

				isset($_GET['brizy-edit']) ||
				isset($_GET['brizy-edit-iframe']) ||

				isset($_GET['ct_builder']) ||
				isset($_GET['oxygen_iframe']) ||
				$is_oxygen_enabled
			);

			if($is_editor_mode){

				if(isset($_GET['vc_editable']) || isset($_GET['vcv-ajax']) || isset($_GET['vcv-action'])) {
					$page_builder = 'Visual Composer';
				} else if ($action_post == 'elementor' || isset($_GET['elementor-preview'])) {
					$page_builder = 'Elementor';
				} else if (isset($_GET['et_fb']) || isset($_GET['et_bfb']) || $is_divi_enabled) {
					$page_builder = 'Divi Builder';
				} else if (isset($_GET['fl_builder']) || $is_beaver_active) {
					$page_builder = 'Beaver Builder';
				} else if (isset($_GET['brizy-edit']) || isset($_GET['brizy-edit-iframe'])) {
					$page_builder = 'Brizy';
				} else if (isset($_GET['ct_builder']) || isset($_GET['oxygen_iframe']) || $is_oxygen_enabled) {
					$page_builder = 'Oxygen';
				} else {
					$page_builder = 'Editor';
				}

				$form_id = self::form_id_from_atts_efb($id); // F11-H: not end($id)
				$form_info = '';
				if (!empty($form_id)) {
					$form_info = '<div style="margin-top: 15px; padding: 10px 20px; background: rgba(255,255,255,0.2); border-radius: 6px; display: inline-block; font-size: 13px;">
						<span style="opacity: 0.8;">'.esc_html__('Form ID:', 'easy-form-builder').'</span>
						<strong>' . esc_html($form_id) . '</strong>
					</div>';
				}

				$content = '
				<div style="
					padding: 40px 30px;
					background: linear-gradient(135deg, #202a8d 0%, #ff4b93 100%);
					border-radius: 12px;
					text-align: center;
					color: #fff;
					margin: 10px 0;
				">
					<div style="margin-bottom: 15px;">
						<img src="'. esc_url(EMSFB_PLUGIN_URL . 'includes/admin/assets/image/logo-easy-form-builder.svg') .'" alt="Easy Form Builder" style="width: 60px; height: 60px; border-radius: 10px;" onerror="this.style.display=\'none\'">
					</div>
					<div style="font-size: 20px; font-weight: 700; margin-bottom: 10px;">Easy Form Builder</div>
					<div style="font-size: 14px; opacity: 0.9;">'.esc_html__('The form will be displayed on the frontend.', 'easy-form-builder').'</div>
					'.$form_info.'
					<div style="margin-top: 15px; font-size: 12px; opacity: 0.7;">
						<span style="background: rgba(255,255,255,0.15); padding: 4px 10px; border-radius: 4px;">' . esc_html($page_builder) . '</span>
					</div>
				</div>
				';

				return $content;
			}
			$this->enqueue_jquery();
			$state_form = 'not';
			$admin_form = false;
			$admin_sc = null;
			$admin_verified = false;
			$is_track = null;
			$state="form";
			$rgister_captcha_url = false;
			$this->efbFunction = get_efbFunction();
			/* A response view or password recovery link is per visitor: never page-cache it. */
			if ( ( isset( $_GET['track'] ) || isset( $_GET['state'] ) ) && class_exists( '\\Emsfb\\Cache_Compat' ) ) {
				\Emsfb\Cache_Compat::render_bypass( 0, isset( $_GET['track'] ) ? 'track' : 'state' );
			}
			if(isset($_GET['track'])){
				$state_form =  sanitize_text_field(wp_unslash($_GET['track']) );
				$state="track";

				if(isset($_GET['user'])  && sanitize_text_field( wp_unslash( $_GET['user'] ) ) == "admin" ) $admin_form = true;
				if(isset($_GET['sc'])) $admin_sc = sanitize_text_field(wp_unslash($_GET['sc']));
			}elseif (isset($_GET['state'])){
				$admin_sc = isset($_GET['sc']) ? sanitize_text_field(wp_unslash($_GET['sc'])) : null;
				$username =isset($_GET['username']) ?  sanitize_text_field(wp_unslash($_GET['username'])) : 'null';
				$state = sanitize_text_field(wp_unslash($_GET['state']));
				$fid = sanitize_text_field(wp_unslash($_GET['fid']));

				$val = $this->fun_present_others_action_efb( $state, $username, $admin_sc, $fid);
				return $val;
			}

			// Verify admin sc (secure code from email link)
			if ($admin_sc !== null && $state === 'track' && strlen($state_form) > 5) {
				$sc_setting = get_setting_Emsfb('decoded');
				if (isset($sc_setting->email_key) && strlen($sc_setting->email_key) > 3) {
					$expected_sc = md5($state_form . $sc_setting->email_key);
					if (hash_equals($expected_sc, $admin_sc)) {
						$admin_verified = true;
						$admin_form = true;
					}
				}
			}

			// Determine admin access
			$adminSN_enabled = false;
			if (!isset($sc_setting)) $sc_setting = get_setting_Emsfb('decoded');
			if (isset($sc_setting->adminSN)) $adminSN_enabled = (bool) $sc_setting->adminSN;


			// Admin access control (single unified block covering ALL link types and adminSN states)
			$is_legacy_admin_link = ($admin_form && ($admin_sc === null || !$admin_verified));
			if ($admin_form) {
				if (is_user_logged_in() && current_user_can('administrator')) {
					// Logged-in WP admin: always grant access regardless of adminSN setting
					$admin_verified = true;
				} else if (!is_user_logged_in()) {
					if ($adminSN_enabled) {
						// adminSN=true: login required — block ALL link types (email sc AND SMS legacy)
						$admin_verified = false;
						$admin_form    = false;

						$overrides = $this->efb_build_inline_style_overrides();
						$pl_warn = get_setting_Emsfb('pub');
						$ps_warn = $pl_warn[1] ?? [];

						$warn_text_color  = !empty($ps_warn['respText'])       ? $ps_warn['respText']       : '#1a1a2e';
						$warn_bg_color    = !empty($ps_warn['respBgCard'])     ? $ps_warn['respBgCard']     : '#ffffff';
						$warn_primary     = !empty($ps_warn['respPrimary'])    ? $ps_warn['respPrimary']    : '#3644d2';
						$warn_muted       = !empty($ps_warn['respTextMuted'])  ? $ps_warn['respTextMuted']  : '#657096';
						$warn_font_family = !empty($ps_warn['respFontFamily']) ? $ps_warn['respFontFamily'] : 'inherit';
						$warn_font_size   = !empty($ps_warn['respFontSize'])  ? $ps_warn['respFontSize']   : '0.9rem';

						$legacy_notice = '';
						if ($is_legacy_admin_link) {
							$legacy_notice = "
							<div style='margin-top:16px; padding:10px 18px; border-radius:8px;
							            background-color: rgba(54,68,210,0.07);
							            display:inline-flex; align-items:center; gap:8px;'>
								<svg xmlns='http://www.w3.org/2000/svg' width='14' height='14' fill='" . esc_attr($warn_muted) . "' viewBox='0 0 16 16' style='flex-shrink:0;'>
									<path d='M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zm.93-9.412-1 4.705c-.07.34.029.533.304.533.194 0 .487-.07.686-.246l-.088.416c-.287.346-.92.598-1.465.598-.703 0-1.002-.422-.808-1.319l.738-3.468c.064-.293.006-.399-.287-.399l-.502 0 .07-.332C7.005 6.584 7.912 6.196 8.454 6h.37l-.82 4.588zM8 5.5a1 1 0 1 1 0-2 1 1 0 0 1 0 2z'/>
								</svg>
								<span style='color:" . esc_attr($warn_muted) . "; font-family:" . esc_attr($warn_font_family) . ";
								             font-size: calc(" . esc_attr($warn_font_size) . " * 0.93);'>"
								. esc_html__('This link uses an older format. For improved security, new email notifications include updated links.', 'easy-form-builder') .
								"</span>
							</div>";
						}

						return $overrides['font_link'] . $overrides['inline_style'] . "
						<div id='body_efb' class='efb card-public efb'
						     style='display:flex; flex-direction:column; align-items:center; justify-content:center;
						            color:" . esc_attr($warn_text_color) . "; background-color:" . esc_attr($warn_bg_color) . ";
						            font-family:" . esc_attr($warn_font_family) . "; font-size:" . esc_attr($warn_font_size) . ";
						            padding: 40px 20px; border-radius: 12px;
						            box-shadow: 0 2px 16px rgba(0,0,0,0.07); text-align:center;'>
							<div style='margin-bottom:18px; text-align:center;'>
								<svg xmlns='http://www.w3.org/2000/svg' width='48' height='48' fill='" . esc_attr($warn_primary) . "' viewBox='0 0 16 16' style='display:inline-block;'>
									<path d='M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zM8 4a.905.905 0 0 1 .9.995l-.35 3.507a.553.553 0 0 1-1.1 0L7.1 4.995A.905.905 0 0 1 8 4zm.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2z'/>
								</svg>
							</div>
							<h3 style='color:" . esc_attr($warn_text_color) . "; font-family:" . esc_attr($warn_font_family) . ";
							           font-size: calc(" . esc_attr($warn_font_size) . " * 1.35); font-weight:600;
							           margin:0 0 10px 0; text-align:center;'>"
							    . esc_html__('It seems that you are the admin of this form. Please log in and try again.', 'easy-form-builder') .
							"</h3>" . $legacy_notice . "
						</div>";
					} else {
						// adminSN=false: allow without login (SMS link or email sc link)
						$admin_verified = true;
					}
				} else {
					// Logged in but not a WP administrator
					$admin_form    = false;
					$admin_verified = false;
				}
			}

			if(empty($this->db)){
				global $wpdb;
				$this->db = $wpdb;
			}

			// WordPress < 6.5 passes '' (not an array) for a shortcode without attributes.
			// F11-H: the id attribute (or the bare number), not the last attribute: [EMS_Form_Builder id=5 popup=1] is form 5.
			$this->id = self::form_id_from_atts_efb($id);
			$this->id = intval($this->id);
			$sid = $this->efbFunction->efb_code_validate_create( $this->id , 0, 'visit' , 0);
			// F14: one view per new session of a form page (the page's own session).
			if ($sid && $this->id > 0 && class_exists('\\Emsfb\\Entries')) \Emsfb\Entries::bump($this->id, 'views');
			$value_form_data = $this->get_form_data_efb($this->id, array('form_structer', 'form_type'));
			if($value_form_data != null){
				$typeOfForm = $value_form_data->form_type;
				if($state_form!='not' && strlen($state_form)>7
				&& ($typeOfForm!="register" || $typeOfForm!="login")){
					$this->id =-1;

					$is_track= $this->EMS_Form_Builder_track();

				}
			}else if($this->id <= 0){
				// [Easy_Form_Builder_confirmation_code_finder] carries no id.
				$is_track= $this->EMS_Form_Builder_track();

			}else{
				/* The shortcode names a form that was deleted: visitors used to get
				 * an unrelated confirmation-code finder. They now see nothing; the
				 * people who manage forms see why. */
				if (!current_user_can('Emsfb')) return '';
				return "<div id='body_efb' class='efb card-public row pb-3 efb px-2'> <div class='efb text-center my-5'><div class='efb text-danger efb text-center display-1 my-2'>
					<svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='currentColor' class='bi bi-exclamation-triangle-fill' viewBox='0 0 16 16'>
					<path d='M8.982 1.566a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767zM8 5c.535 0 .954.462.9.995l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995A.905.905 0 0 1 8 5m.002 6a1 1 0 1 1 0 2 1 1 0 0 1 0-2'/>
					</svg>
				</div>
				<h3 style='color:#202a8d;text-align: center;'>".esc_html__('Form does not exist !!','easy-form-builder')."</h3>
				<h4 style='color:#ff4b93;text-align: center;'>".esc_html__('Easy Form Builder', 'easy-form-builder')."</h4></div></div>";
			}
			if(null===$is_track&&null!==$value_form_data&&class_exists('\\Emsfb\\Form_Status')&&!\Emsfb\Form_Status::readable($value_form_data->form_structer))return \Emsfb\Form_Status::unreadable_note($this->id);// g1-C
			/* Health check only — the repair runs in the background. A form waits
			 * only for the add-ons it uses; any other missing add-on is repaired in
			 * the background while this form keeps working. */
			$required_addons = array();
			if ( null === $is_track && null !== $value_form_data ) {
				$required_addons = $this->efbFunction->get_form_required_addons_efb( $value_form_data->form_structer );
				$addon_recovery = $this->efbFunction->check_addons_for_public_request_efb(
					null,
					$required_addons
				);
				if ( ( ! empty( $addon_recovery['recovered'] ) || empty( $addon_recovery['success'] ) ) && class_exists( '\\Emsfb\\Cache_Compat' ) ) {
					// The repair screen is temporary; a cached copy would outlive the repair.
					\Emsfb\Cache_Compat::render_bypass( $this->id, 'recovery' );
				}
				if ( ! empty( $addon_recovery['recovered'] ) ) {
					if ( $this->addon_recovery_transition_rendered ) {
						return '';
					}
					$this->addon_recovery_transition_rendered = true;
					return $this->efbFunction->render_addon_recovery_reload_ui_efb( true );
				}
				if ( empty( $addon_recovery['success'] ) ) {
					// Do not render a partly functional form. The administrator gets the
					// precise diagnostics in the recovery UI; visitors get a safe message.
					if ( $this->addon_recovery_transition_rendered ) {
						return '';
					}
					$this->addon_recovery_transition_rendered = true;
					/* Reload only when this request queued the repair. Every later
					 * visitor meets the queue lock or the backoff instead, and keying
					 * the reload on anything else refreshed them every 25 seconds. */
					$retry_after = ! empty( $addon_recovery['queued'] ) ? 25 : 0;
					return $this->efbFunction->render_addon_recovery_public_error_ui_efb( $retry_after );
				}
			}
			$this->text_ = ["addrInvalidX","addrPlaceCharsX","addrPlaceLongX","addrPostalX","addrSaShortOrFull","nmInvalidX","addrPickStateFirst","addrCityManual","somethingWentWrongPleaseRefresh","hdnBadge","stUnavailable","prvRedacted","prvAnonBadge","atcfle","cpnnc","tfnapca","thisFeatureAvailableFreePlusPro","upgAdminFieldNote","upgAdminFieldLink", "icc","cpnts","cpntl","mcplen","mmxplen","mxcplen","clcdetls","vmgs","required","mmplen","offlineSend","amount","allformat","videoDownloadLink","downloadViedo","removeTheFile","pWRedirect","eJQ500","error400","errorCode","remove","minSelect","search","MMessageNSendEr","formNExist",
			"settingsNfound","formPrivateM","pleaseWaiting","youRecivedNewMessage","WeRecivedUrM","thankFillForm","trackNo","thankRegistering","welcome","thankSubscribing","thankDonePoll","error403","errorSiteKeyM","errorCaptcha","pleaseEnterVaildValue","createAcountDoneM","incorrectUP","sentBy","newPassM","done","surveyComplatedM","error405","errorSettingNFound","errorMRobot",
			"enterVValue","guest","cCodeNFound","errorFilePer","errorSomthingWrong","nAllowedUseHtml","messageSent","offlineMSend","uploadedFile","interval","dayly","weekly","monthly","yearly","nextBillingD","onetime","proVersion","payment","emptyCartM","transctionId","successPayment","cardNumber","cardExpiry","cardCVC","payNow","payAmount","selectOption","copy","or","document",
			"error","somethingWentWrongTryAgain","define","loading","trackingCode","enterThePhone","please","pleaseMakeSureAllFields","enterTheEmail","formNotFound","errorV01","enterValidURL","password8Chars","registered","yourInformationRegistered","preview","selectOpetionDisabled","youNotPermissionUploadFile","pleaseUploadA","fileSizeIsTooLarge","documents","image","media",
			"zip","trackingForm","trackingCodeIsNotValid","checkedBoxIANotRobot","messages","pleaseEnterTheTracking","alert","pleaseFillInRequiredFields","enterThePhones","pleaseWatchTutorial","formIsNotShown","errorVerifyingRecaptcha","orClickHere","enterThePassword","PleaseFillForm","selected","selectedAllOption","field","sentSuccessfully","thanksFillingOutform","sync",
			"enterTheValueThisField","thankYou","login","logout","YouSubscribed","send","subscribe","contactUs","support","register","passwordRecovery","info","areYouSureYouWantDeleteItem","noComment","waitingLoadingRecaptcha","itAppearedStepsEmpty","youUseProElements","fieldAvailableInProversion","thisEmailNotificationReceive","activeTrackingCode","default","defaultValue",
			"name","latitude","longitude","previous","next","submit","invalidEmail","howToAddGoogleMap","deletemarkers","updateUrbrowser","stars","nothingSelected","availableProVersion","finish","select","up","red","Red","sending","enterYourMessage","add","code","star","form","black","pleaseReporProblem","reportProblem","ddate","serverEmailAble","sMTPNotWork",
			"aPIkeyGoogleMapsFeild","download","copyTrackingcode","copiedClipboard","browseFile","dragAndDropA","fileIsNotRight","on","off","lastName","firstName","contactusForm","registerForm","entrTrkngNo","response","reply","by","youCantUseHTMLTagOrBlank","easyFormBuilder","createdBy","rnfn","fil",'stf','total','fetf','search','jqinl','eln' ,'servpss','slocation',
			'snotfound','sfmcfop','notFound','file','copied','nonceExpired','fileUploadNetworkError','id','updated','methodPayment','ttlprc','fillrequiredfields',
			'audio_recorder','video_recorder','screen_recorder','recStart','recStop','recPause','recResume','recRedo','recPlay','recReady','recRecording','recPaused','recReadyToSubmit','recUpload','recUploading','recUploaded','recUploadFailed','recUploadOffline','recUploadUnavailable','recNoFile','recFileTooLarge','recInvalidFile','recDurationExceeded',
			'recQuality','recDuration','recQualityLow','recQualityStandard','recQualityHigh','recQuality480','recQuality720','recQuality1080','recPermissionDenied','recNotSupported','recMaxDurationReached','recWatermark','recTapToStart',
			'recDownload','recNeedsHttps','recScreenNotSupported',
			/* F12b follow-up: the reply box's wait after too many replies. */
			'replyWaitFor','replyReady','replyTooMany',
			/* text_efb() returns only the keys asked for, so a phrase left out
			 * here is not missing text - it is text that quietly falls back to
			 * English on every translated site. These two are the step counter
			 * and the completion caption on the progress indicator. */
			'stepXofY','percentComplete',
			/* Conditional Logic messages (block_submit / end_form) and the date pickers. */
			'submitBlocked','formEnded','enterValidDate','selectMonth','selectYear','selectDecade',
			/* Submit failures: the cause in plain words (core-efb.js efb_visitor_text_efb). */
			'requestBlocked','formsClosed','formTooLarge','formNotSentCode','formExpiredSendAgain','loginChangedSendAgain','noAnswerCheckFirst','requestFailedCode','noAnswerRetry','tooManyRequests','paymentNotCompleted','paymentNotStartedNoCharge',
			/* F01 input masks: messages of masked fields (core-efb.js efb_mask_error_efb). */
			'mskFormat_','mskChecksum_','mskRule_','mskIncomplete_','mskRange_',
			/* F11: the form gate's sentences, save and continue, partial answers, popup. */
			'limFullM','limLeft','limReachedM','limReachedUntilM','schedPendingM','schedClosedM','roleDeniedM',
			'draftSave','draftSaved','draftCopy','draftEmail','draftSendLink','draftLinkSent','draftExpires','draftNotSaved','draftKeepSafe','draftRestored','draftRestoredSome','draftStartOver','draftInvalid','draftFailed',
			'partialConsent','partialNotice','popupClose',
			/* F03 field rules: messages, counter, password strength and toggle, help button. */
			'tvUnique_','tvUniqueEm_','tvDidYouMean','tvUseThis','tvMinLen_','tvMaxLen_','tvMinWords_','tvMaxWords_','tvPattern_','tvDomAllow_','tvDomDeny_','tvPwMismatch_','tvPwWeak_',
			'tvCharsLeft','tvWordsLeft','tvCharsUsed','tvWordsUsed','tvLimitHint','tvLimitWordsHint',
			'tvPwShow','tvPwHide','tvPwStrength','tvPwWeak','tvPwFair','tvPwGood','tvPwStrong','tvPwConfirmLbl','tvHelpBtn',
			/* F02 one-time codes (Verification::public_keys()), and 'verify', the code box's placeholder. */
			'vrfSend','vrfSending','vrfSentSms','vrfSentEmail','vrfCodeLabel','vrfVerify','vrfVerified','vrfResendIn','vrfResend','vrfEdit',
			'vrfWrong','vrfExpired','vrfLocked','vrfCountry','vrfLimit','vrfFailed','vrfRequired','vrfUnavailable','vrfEmailRetype','vrfEmailMismatch',
			'vrfDestination','vrfBlocked','vrfRefresh','vrfNoCode','vrfNoCodeTips','vrfCodeSentA11y','verify',
			/* F06 advanced date field: picker words and its error sentences (efb-calendar-ui.js, EFBCalendar.rules.message). */
			'cal_choose_date','cal_choose_range','cal_today','cal_clear','cal_ok','cal_prev_month','cal_next_month','cal_prev_year','cal_next_year','cal_month_year_view','cal_from','cal_to','cal_nights_n','cal_days_n','cal_time','cal_selected_dates','cal_remove_date','cal_format_hint','cal_closed','cal_holiday','cal_full','cal_remaining_n','cal_tz_note','cal_approx_note','cal_switch_label','cal_add_date','cal_year','cal_selected','cal_range_sum','cal_dialog','cal_back','cal_err_invalid_format','cal_err_invalid_date','cal_err_calendar_not_allowed','cal_err_before_min','cal_err_after_max','cal_err_weekday_disabled','cal_err_date_disabled','cal_err_not_enabled','cal_err_holiday','cal_err_unavailable','cal_err_full','cal_err_range_order','cal_err_range_too_short','cal_err_range_too_long','cal_err_range_contains_disabled','cal_err_too_many_dates','cal_err_time_required','cal_err_time_out_of_range','cal_err_time_step','cal_err_time_closed_weekday','cal_err_age_too_young','cal_err_age_too_old','cal_err_depends_on_empty','cal_err_required',
			/* F07 upload fields: the file list, its states and counts, and the messages (upload-efb.js). */
			'dragAndDropMany','releaseToUpload','filesCountOf','fileSizeMB','fileSizeKB','fileQueued','fileUploading','fileUploaded','fileFailed','retryUpload','removeFileNamed','maxFilesReached',
			'maxFilesMsg','minFilesMsg','maxTotalMsg','fileNotOwned','fileTooBigMB','fileTypeRefused','fileTotalOver','fileWaitUploads','filesAddMore','fileRemovedA11y','fileResizing',
			/* F05 choices: Other, Select all, limits, capacity, ranking, the booking messages of the page. */
			'otherOpt','otherReq','selectAll','minSelM_','maxSelM_','soldOut','invLeftN','rnkUp','rnkDown','rnkMoved','rnkConfirm','rnkReq','rnkHelp','bkXpM_','bkFlM_',
			/* F04 numbers and calculations: number messages, the calc error, the slider handles. */
			'numStepM_','numDecM_','numNanM_','numRange','calcErr','rngLo','rngHi','rngOrder',
			/* F09 repeater group: rows, buttons, announcements and messages (repeater-efb.js). */
			'repeater','rowN','addRow','removeRow','removeRowConfirm','rptRemoveBtn','rptKeepBtn','rowAdded','rowRemoved','expandRow','collapseRow',
			'rptMaxReached','rptMinRowsMsg','rptMaxRowsMsg','rptCountMismatch','rptRowRequired','rptChildLabel',
			/* F10: the review page before sending (layout-efb.js). */
			'rvwTtl','rvwEdit','rvwEditStep','rvwEditField','rvwBackToReview','rvwConfirm','rvwNoAnswer','rvwAmount','rvwAmountLoading','rvwAmountLater','rvwSigned','rvwFilesN','rvwHelp',
			/* F10: the rich text editor (rich-text-efb.js). */
			'rteToolbar','rteBold','rteItalic','rteUnderline','rteBullets','rteNumbers','rteLink','rteQuote','rteHeading','rteClear','rteLinkPrompt','rteLinkBad','sigDraw','sigType','sigTypeLbl','sigTyped',
			/* F12: the CAPTCHA widgets (captcha-efb.js) and Google's notice under a reCAPTCHA v3 form. */
			'captchaLabel','captchaExpired','captchaFailed','captchaLoading','captchaNoLoad','fileTypeNotAllowed','emailTryAgain','rc3Notice',
			/* F16: the error summary, the steps and the redirect (inline-efb.js, core-efb.js). */
			'a11yErrPrefix','a11yErrSumOne','a11yErrSumN','a11yStepOf','a11yStepNow','a11yStay'];

			/* Only now is a form or response box really printed. A form in a widget,
			 * footer or popup keeps the page cacheable (EFBRuntime.prepare() fetches a
			 * fresh nonce and session); see Cache_Compat::render_bypass(). Stripe, PayPal,
			 * PersiaPay and Autofill scripts still read the page-embedded session. */
			if ( class_exists( '\\Emsfb\\Cache_Compat' ) ) {
				$page_session = ( null !== $value_form_data && isset( $value_form_data->form_type ) && 'payment' === $value_form_data->form_type )
					|| array_intersect( (array) $required_addons, array( 'AdnSPF', 'AdnPAP', 'AdnPPF', 'AdnATF' ) );
				\Emsfb\Cache_Compat::render_bypass( $this->id, $page_session ? 'session' : 'render' );
			}

			// PERF-01: 'track' (the code finder, or a form page opened with ?track=…) is the only page that opens a response.
			$this->public_scripts_and_css_head($is_track !== null ? 'track' : '', isset($value_form_data->form_structer) ? $value_form_data->form_structer : null);

			$state="";

			$pro = $this->efbFunction->is_efb_pro(1);
			$this->pro_efb = $pro ;
			$lanText= $this->efbFunction->text_efb($this->text_);

			$ar_core = array( 'sid'=>$sid);

			$icons=[[
				'bi-clipboard-check',
				"bi-shield-lock-fill",
				'bi-exclamation-triangle-fill',
				"bi-exclamation-diamond-fill",
				"bi-check2-square",
				"bi-hourglass-split",
				"bi-chat-square-text",
				"bi-download",
				"bi-star-fill",
				"bi-hand-thumbs-up",
				"bi-envelope",
				"bi-arrow-right",
				"bi-arrow-left",
				"bi-upload",
				"bi-x-lg",
				"bi-file-earmark-richtext",
				"bi-check-square",
				"bi-square",
				"bi-chevron-down",
				"bi-chevron-up",
				"bi-check-lg",
				"bi-crosshair",
				"bi-search",
				"bi-trash",
				'bi-shield-check',
				'bi-chat-square-text',
				'bi-paperclip',
				'bi-type-bold',
				'bi-type-italic',
				'bi-type-underline',
				'bi-eraser',
				'bi-person',
				'bi-reply',
				'bi-hash',
				'bi-calendar3',
				'bi-globe2',
				'bi-credit-card',
				'bi-calculator',
				'bi-palette',
				'bi-pen',
				'bi-star',
				'bi-reply',
				'bi-x',
				/* F11: the form gate's cards and the save-and-continue dialog. */
				'bi-hourglass-split',
				'bi-calendar-x',
				'bi-people-fill',
				'bi-person-check',
				'bi-check2-circle',
				'bi-bookmark',
				'bi-clipboard',
				'bi-envelope',
				'bi-lock-fill',
				'bi-person-x',
				'bi-clock-history',
				'bi-stopwatch',
				'bi-hourglass-bottom'
			]];
			$bootstrap_icons ='';
			 $iconst_html_preload ='<div style="display:none;">';
			if($is_track==null){
				$value = $value_form_data->form_structer;
				$pattern = '/bi-[a-zA-Z0-9-]+/';

				preg_match_all($pattern, $value, $icons_ );
				// F05: the icons of the ranking field's buttons and handle (they are in the markup, not in the form JSON).
				if (strpos((string) $value, 'ranking') !== false) { $icons_[0][] = 'bi-arrow-up'; $icons_[0][] = 'bi-arrow-down'; $icons_[0][] = 'bi-grip-vertical'; }
				// F10-C: the rich text editor's toolbar icons (drawn by rich-text-efb.js, not in the form JSON).
				if (class_exists('\\Emsfb\\Layout') && \Emsfb\Layout::json_has_rich((string) $value)) { foreach (array('bi-type-bold', 'bi-type-italic', 'bi-type-underline', 'bi-list-ul', 'bi-list-ol', 'bi-link-45deg', 'bi-quote', 'bi-type-h3', 'bi-eraser') as $rte_icon_efb) $icons_[0][] = $rte_icon_efb; }

				// F10 phase 2: icons drawn outside the form JSON: the PDF viewer's, and an add-on's (efb_public_icons: the drawing board's tools).
				if (strpos((string) $value, 'pdfview') !== false) $icons_[0][] = 'bi-file-earmark-pdf';
				$icons_[0] = (array) apply_filters('efb_public_icons', $icons_[0], (string) $value);
				$iconsd = array_merge($icons_[0] , $icons[0]);

				$icons_ = array_unique($iconsd);

					foreach($iconsd as $icon){
						$iconst_html_preload .= "<i class='bi $icon'></i>";
					}

				$bootstrap_icons = $this->bootstrap_icon_efb($icons_);
			}else{

				$bootstrap_icons = $this->bootstrap_icon_efb( $icons[0]);
				foreach($icons[0] as $icon){
						$iconst_html_preload .= "<i class='bi $icon'></i>";
				}

				$is_track['content'] = $this->hoist_to_head_efb($bootstrap_icons) . $is_track['content'];
			}
			$iconst_html_preload .='</div>';

			$poster =  EMSFB_PLUGIN_URL . 'public/assets/images/efb-poster.svg';

			$lang = get_locale();
			$lang =strpos($lang,'_') !== false ? explode( '_', $lang )[0]:$lang;

			$typeOfForm =$value_form_data->form_type ?? 'track';
			$value = $value_form_data->form_structer ?? 'track';
			$state="form";
			$multi_exist = strpos($value , '"type\":\"multiselect\"');
			if($multi_exist !== false || strpos($value , '"type":"multiselect"') !== false || strpos($value , '"type\":\"payMultiselect\"') !== false || strpos($value , '"type":"payMultiselect"') !== false){
				wp_enqueue_script('efb-bootstrap-select-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/bootstrap-select.min-efb.js', array('jquery'), EMSFB_PLUGIN_VERSION, true );
				wp_register_style('Emsfb-bootstrap-select-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap-select-efb.css', true,EMSFB_PLUGIN_VERSION );
				wp_enqueue_style('Emsfb-bootstrap-select-css');
			}
			$rp= get_setting_Emsfb('pub');
			$efb_m = "<p class='efb fs-7 text-center my-1'>".esc_html__('Easy Form Builder', 'easy-form-builder')."</p> ";
			if(gettype($rp)=="integer" && $rp==0){
				$stng=$lanText['settingsNfound'];
				$state="form";
				return "<div id='body_efb' class='efb card-public row pb-3 efb px-2'> <div class='efb text-center my-5'><h2 style='text-align: center;'></h2><h3 class='efb warning text-center text-darkb fs-4'>".esc_html__('Easy Form Builder couldn\'t locate the form settings. Please check your settings or contact support for assistance.','easy-form-builder')."</h3>".$efb_m;
			}

			$stng= $rp[0];

			$this->comper_version_efb($rp[1]['version']);

			$paymentType="null";
			$paymentKey="null";
			$refid = isset($_GET['Authority'])  ? sanitize_text_field(wp_unslash($_GET['Authority'])) : 'not';
			$Status_pay = isset($_GET['Status'])  ? sanitize_text_field(wp_unslash($_GET['Status'])) : 'NOK';
			$img['plugin_url'] = EMSFB_PLUGIN_URL;

			if($pro==1 || $pro==true){
					$efb_m= "<!--efb-->" ;

					$sms_exists = get_option('emsfb_addon_AdnSS',false);
					$sms_files_exists = file_exists(EMSFB_PLUGIN_DIRECTORY."/vendor/smssended/smsefb.php");
					if($sms_exists !== false && $sms_files_exists){
						require_once(EMSFB_PLUGIN_DIRECTORY."/vendor/smssended/smsefb.php");
						$smssendefb = new smssendefb() ;
					}

					$setting = null;
					if($typeOfForm=="payment"){
						$this->setting= $this->setting!=NULL  && empty($this->setting)!=true ? $this->setting:  get_setting_Emsfb('raw');
						$r = $this->setting;
						if(gettype($r)=="string"){
							$setting = $this->decode_settings_json_efb( $r );

						} elseif ( is_object( $r ) ) {
							$setting = $r;
						} elseif ( is_array( $r ) ) {
							$setting = (object) $r;
						}
						if ( ! is_object( $setting ) ) {
							$decoded_setting = get_setting_Emsfb('decoded');
							$setting = is_object( $decoded_setting ) ? $decoded_setting : null;
						}
						$ar_core = array_merge($ar_core , array(
							'paymentGateway' =>$paymentType,
							'paymentKey' => $paymentKey
						));
					}
				}
					$_efb_logic_addon_active = emsfb_is_addon_active_efb( $rp[1] ?? [], 'AdnSMF' );
					$_efb_form_has_logic = self::form_json_has_logic_efb($value);
					if ( $_efb_logic_addon_active && $_efb_form_has_logic ) {
						wp_register_script(
							'efb-conditional-logic-public',
							EMSFB_PLUGIN_URL . 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js',
							array( 'Emsfb-core_js' ),
							// File time: an add-on update must reach browsers and page caches.
							EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime( EMSFB_PLUGIN_DIRECTORY . 'vendor/logic/logic/assets/public/js/conditional-logic-efb.js' ),
							true
						);
						wp_enqueue_script( 'efb-conditional-logic-public' );
					}

				$send=array();
			$content_new="";
			$values ="";
			$is_user = 'guest';
			if ($admin_verified) {
				$is_user = 'admin';
			} else if (is_user_logged_in()) {
				$is_user = current_user_can('administrator') ? 'admin' : 'user';
			}
			/* F08 §12.1 (open question 4): a form in a widget, footer or popup stays in page caches, so the
			 * signed-in user's login is not printed into the page; forms/session/prepare gives it (no-store,
			 * same origin) to the scripts that name the author of a reply. Role slugs (user_state) stay: they are
			 * shared by every user of the role and Conditional Logic reads them on the first pass. */
			$username = is_user_logged_in() ? '' : 'guest';
			if ($is_track==null){

					$fs =\emsfb_json_normalize_efb($value_form_data->form_structer);
					$fs = preg_replace('/"email":"[^"]*"/', '"email":""', $fs);
					$formObj= json_decode($fs,true);
					$valj_efb = json_decode($fs, false, 512, JSON_UNESCAPED_UNICODE);
					if(!is_array($valj_efb)||!isset($valj_efb[0]))return class_exists('\\Emsfb\\Form_Status')?\Emsfb\Form_Status::unreadable_note($this->id):'';
					if(!empty($valj_efb[0]->stateForm) && ($valj_efb[0]->stateForm==true || $valj_efb[0]->stateForm==1) &&  is_user_logged_in()==false ){
						$typeOfForm="";
						$value="";
						$stng="";
						$fs= "";
					}
					if(isset($valj_efb[0]->thank_you) && $valj_efb[0]->thank_you=="rdrct"){
						$valj_efb[0]->rePage="";
						$val_ = json_encode($valj_efb,JSON_UNESCAPED_UNICODE);
						$value = str_replace('"', '\\"', $val_);
					}
					/* F05: choices built from the site are expanded here (the page) and again on submit, with the same
					 * ids; the page's copy of the form carries them (the browser checks and Conditional Logic read it). */
					if (class_exists('\\Emsfb\\Choices') && is_string($fs) && strpos($fs, '"dyn_src":"') !== false && is_array($formObj)) {
						$dyn_rows_efb = \Emsfb\Choices::expand_dynamic($formObj, (int) $this->id);
						if (count($dyn_rows_efb) !== count($formObj)) {
							if (isset($valj_efb[0]->thank_you) && $valj_efb[0]->thank_you == "rdrct") $dyn_rows_efb[0]['rePage'] = '';
							$formObj = $dyn_rows_efb;
							$val_ = json_encode($dyn_rows_efb, JSON_UNESCAPED_UNICODE);
							$valj_efb = json_decode($val_, false);
							$value = str_replace('"', '\\"', $val_);
							$fs = $val_;
						}
					}
					/* F10-D: fields this viewer may not see leave the page (the HTML and the copy of the form the browser
					 * reads), with their options; the page is kept out of page caches. A site that keeps it cacheable
					 * anyway (emsfb_cache_bypass false for 'vis') gets the view every visitor shares (only fields shown
					 * to all, vis_view "public"), which the submit follows. The redirect address (rePage) leaves the
					 * page copy too: the server answers the redirect after a submit (it was only cleared in $value). */
					$vis_rows_efb = null;
					if (is_string($fs) && $fs !== '' && is_array($formObj) && class_exists('\\Emsfb\\Layout') && \Emsfb\Layout::has_vis($formObj)) {
						\Emsfb\Cache_Compat::render_bypass((int) $this->id, 'vis');
						$vis_public_efb = !\Emsfb\Cache_Compat::is_dynamic();
						$vis_rows_efb = \Emsfb\Layout::filter_rows($formObj, null, $vis_public_efb);
						if ($vis_public_efb) $vis_rows_efb[0]['vis_view'] = 'public';
					}
					if (is_string($fs) && $fs !== '' && is_array($formObj) && ($vis_rows_efb !== null || (isset($formObj[0]['thank_you']) && $formObj[0]['thank_you'] === 'rdrct' && !empty($formObj[0]['rePage'])))) {
						if ($vis_rows_efb !== null) $formObj = $vis_rows_efb;
						if (isset($formObj[0]['thank_you']) && $formObj[0]['thank_you'] === 'rdrct') $formObj[0]['rePage'] = '';
						$val_ = json_encode($formObj, JSON_UNESCAPED_UNICODE);
						$valj_efb = json_decode($val_, false);
						$value = str_replace('"', '\\"', $val_);
						$fs = $val_;
					}
					/* SPLIT §4.1: a field an absent add-on draws (the map, a calc result) shows its notice: the page's copy of
					 * the form does not require it either (the submit does the same), so the visitor can send the form. */
					if (is_string($fs) && $fs !== '' && is_array($formObj) && class_exists('\\Emsfb\\Split')) {
						$unreq_rows_efb = \Emsfb\Split::unrequire_absent($formObj);
						if ($unreq_rows_efb !== $formObj) {
							if (isset($unreq_rows_efb[0]['thank_you']) && $unreq_rows_efb[0]['thank_you'] === 'rdrct') $unreq_rows_efb[0]['rePage'] = '';
							$formObj = $unreq_rows_efb;
							$val_ = json_encode($formObj, JSON_UNESCAPED_UNICODE);
							$valj_efb = json_decode($val_, false);
							$value = str_replace('"', '\\"', $val_);
							$fs = $val_;
						}
					}

				$k="";
				if(($value_form_data->form_type=="login" || $value_form_data->form_type=="register"))$value= $value_form_data->form_structer;
				$stng = $this->pub_stting;
				if(gettype($stng)!=="integer" && $lanText['settingsNfound']){

				$s_m ='<!--efb-->';

				if( is_string($value) && (strpos($value , '\"type\":\"maps\"') !== false || strpos($value , '"type":"maps"') !== false)){
					// SPLIT §10.2: Leaflet from the Address & Postal add-on; without it the field shows its notice (no alert()).
					$this->efbFunction->openstreet_map_required_efb(1);
				}else{
					$new_string_value = json_encode($value);
					if(strpos($new_string_value , 'type":"maps"') !== false || strpos($new_string_value , 'type\":\"maps\"') !== false){
						// SPLIT §10.2: Leaflet from the Address & Postal add-on; without it the field shows its notice (no alert()).
						$this->efbFunction->openstreet_map_required_efb(1);
					}

				}
			}

		 	$width =0;
			$value =\emsfb_json_normalize_efb($value);
			$values = $value;

			   require_once(EMSFB_PLUGIN_DIRECTORY . '/includes/class-Emsfb-formbuilder.php');
			   $efbFormBuilder = new Formbuilder($valj_efb , $this->pro_efb);
			   // F05: places left of each choice with a capacity (a cached page gets fresh numbers from forms/session/prepare).
			   if (class_exists('\\Emsfb\\Stock') && isset($formObj) && is_array($formObj)) $efbFormBuilder->stock_left = \Emsfb\Stock::left((int) $this->id, $formObj);
			   // F08: what the HTML may carry for smart tags: the same for every visitor of this page (no user value).
			   if (class_exists('\\Emsfb\\Smart_Tags')) {
				   $st_rows_efb = json_decode(wp_json_encode($valj_efb), true);
				   $st_page_efb = $this->smart_page_block_efb(get_the_ID());
				   $efbFormBuilder->st_ctx = array(
					   'form' => array('id' => (string) $this->id, 'name' => isset($valj_efb[0]->formName) && is_scalar($valj_efb[0]->formName) ? (string) $valj_efb[0]->formName : ''),
					   'site' => $st_page_efb['site'],
					   'post' => $st_page_efb['post'],
					   'fields' => is_array($st_rows_efb) ? \Emsfb\Smart_Tags::fields_of($st_rows_efb) : array(),
					   // Answer piping in labels, options and headings is Free Plus (spec §14).
					   'piping' => class_exists('\\Emsfb\\Builder_Api') ? \Emsfb\Builder_Api::plan_at_least('free_plus') : true,
				   );
			   }
			   $content="<!--efb-->";
			   $head ='<!--start head -->';
			   $form_id = $this->id;
			   if(!empty($valj_efb[0]->stateForm) && $valj_efb[0]->stateForm==true  && is_user_logged_in()==false ){
					$content ="
					".$bootstrap_icons."
					<div id='body_efb' class='efb row pb-3 efb px-2 v4'> <div class='efb text-center my-5'>
					<div class='efb bi-shield-lock-fill efb text-center display-1 my-2'></div><h3 class='efb  text-center fs-5'>". $lanText['formPrivateM']."</h3>
					".$efb_m."
					".$s_m."
					</div> </div>";
					return $content;
				}else if(($value_form_data->form_type=="login" || $value_form_data->form_type=="register") && is_user_logged_in()){

					$content = $efbFormBuilder->show_user_profile_emsFormBuilder( $lanText['logout'], $this->id);

					if(empty( $this->pub_stting)){
						$this->pub_stting = get_setting_Emsfb('pub')[1];
					}
					$this->value_forms[] = ['id' => $this->id, 'type' => $typeOfForm, 'form_structer' => $fs, 'sid' => $sid];
					$this->ajax_object_efm_efb($ar_core ,$values ,$typeOfForm ,$state ,$lang ,$poster ,$img ,$pro ,$page_builder ,$is_user ,$username,$lanText);
					return $content;
				}

			   /* F11: the form gate (schedule, total cap, per-person limits, roles). A page that is not
			    * cached shows the card instead of the form; a cacheable one (widget, popup, footer)
			    * carries both and core-efb.js asks forms/session/prepare which one to show. The submit
			    * decides again in any case. */
			   /* A payer coming back from the provider (?efb_pay=…, PersiaPay ?Authority=…) sees the result of
			    * their payment, even when that payment took the last place: no card there (the submit and
			    * payments/create are gated on the server in any case). The access lock still applies (R7). */
			   $gate_payment_return_efb = isset($_GET['efb_pay']) || isset($_GET['Authority']); // phpcs:ignore WordPress.Security.NonceVerification -- read-only flags
			   $gate_render_efb = (class_exists('\\Emsfb\\Form_Gate') && (($valj_efb[0]->type ?? '') !== 'login')) ? \Emsfb\Form_Gate::render_gate($valj_efb[0], $this->id, null, $gate_payment_return_efb) : null;
			   if (isset($valj_efb[0]->draft_on) || isset($valj_efb[0]->partial_on)) self::enqueue_access_css_efb(); // F11-E/F styles
			   if ($gate_render_efb && $gate_render_efb['card_only']) {
					return $bootstrap_icons . "<div class='efb row pb-3 efb px-2 v4 efb-gate-wrap' data-formid='" . intval($this->id) . "'" . (is_rtl() ? " dir='rtl'" : '') . ">" . $gate_render_efb['html'] . ($efb_m ?? '') . ($s_m ?? '') . "</div>";
			   }

			   $count = count($valj_efb);
				$step_no= 0;
				$head ='<!--start head efb-->';

				$msgs = [$lanText['pleaseWaiting'],$lanText['stf']];
				$wv = sprintf(
					'<div class="efb text-center">
						%1$s

					</div>',
				$efbFormBuilder->loading_message_efb($this->pro_efb,$msgs,1),

			);

			$style ='<style>.efb.d-none{display:none!important;} #teststyleefb{display:none;}';
			unset( $steps_style_efb, $step_icon_colors_efb );
			$jss ='<script> //efbJs';
			$icons_els =[];
			$pro_element_exists = false;
			$auto_filled = false;

			$loading_type = isset($valj_efb[0]->loading_type) ? $valj_efb[0]->loading_type : 'dots';
			$loading_color = isset($valj_efb[0]->loading_color) ? $valj_efb[0]->loading_color : '#abb8c3';
			$loading_svg = $efbFormBuilder->efb_selected_loading_svg($loading_type, $loading_color);

			$efb_loading_ui_script = '<script>window.efb_loading_ui_' . intval($form_id) . ' = ' . json_encode($loading_svg) . ';</script>';

			$loading_svg_encoded = rawurlencode($loading_svg);
			$form_id_int = intval($form_id);
			$style .= ' .efb-waiting-' . $form_id_int . ' { position: relative; }';
			$style .= ' .efb-waiting-' . $form_id_int . ' * { pointer-events: none; opacity: 0.9; }';
			$style .= ' .efb-waiting-' . $form_id_int . '::after { content: ""; position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 120px; height: 30px; background: url("data:image/svg+xml,' . $loading_svg_encoded . '") no-repeat center center; background-size: contain; z-index: 9999; }';

			$is_file_element_exist = false;
			// F09: the fields of a repeater group are drawn by the group (copies in its rows), not here.
			$rpt_children_efb = class_exists('\\Emsfb\\Repeater') && \Emsfb\Repeater::has_groups($valj_efb) ? \Emsfb\Repeater::child_groups($valj_efb) : array();
			// F17: name / address groups: their parts in one fieldset (legend for screen readers), EFBNameAddr and the formats used.
			$na_runs_efb = array(array(), array());
			if (class_exists('\\Emsfb\\Address_Schemes') && \Emsfb\Address_Schemes::form_has_groups($valj_efb)) {
				$na_runs_efb = \Emsfb\Address_Schemes::fieldset_runs($valj_efb, is_array($rpt_children_efb) ? $rpt_children_efb : array());
				$na_js_efb = EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/name-address-efb.js';
				wp_enqueue_script('efb-name-address-js', EMSFB_PLUGIN_URL . 'public/assets/js/name-address-efb.js', array(), EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime($na_js_efb), true);
				$na_data_efb = \Emsfb\Address_Schemes::runtime_data($valj_efb);
				wp_add_inline_script('efb-name-address-js', '(function(d){var o=window.efb_na_data||{schemes:{},names:{},words:[]};Object.assign(o.schemes,d.schemes);Object.assign(o.names,d.names);o.words=d.words;o.v=d.v;window.efb_na_data=o;})(' . wp_json_encode($na_data_efb) . ');', 'before');
			}
			$list_pro_elements = ['calc','prcfld','dadfile','ttlprc','table_matrix','smartcr','pointr5','pointr10','booking','heading','zarinPal','persiaPay','stripe','paypal','link','yesNo','html','cityList','city','statePro','stateProvince','country','conturyList','paySelect','rating','esign','switch','trmCheckbox','imgRadio','chlRadio','chlCheckBox','payRadio','payCheckbox','mobile','maps','ardate','pdate'];
			for( $i=0; $i<$count; $i++){
				$randomId = wp_unique_id('efb_');

				 foreach ($valj_efb[$i] as $key => $value) {

					if(is_string($value)){
						if(strpos($value, 'colorDEfb') !== false){

							$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value, $key, $valj_efb[$i]);
						}else if(strpos($value, 'bi-') !== false && strpos($key, 'icon') !== false){

							$icons_els[] = $value;
						}
						// Handle checked_color for radio/checkbox elements
						if($key === 'checked_color' && !empty($value)){
							$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value, $key, $valj_efb[$i]);
						}
						// Handle range_thumb_color for range elements
						if($key === 'range_thumb_color' && !empty($value)){
							$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value, $key, $valj_efb[$i]);
						}
						// Handle range_value_color for range elements
						if($key === 'range_value_color' && !empty($value)){
							$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value, $key, $valj_efb[$i]);
						}
						// Handle switch_on_color for switch elements
						if($key === 'switch_on_color' && !empty($value)){
							$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value, $key, $valj_efb[$i]);
						}
						// Handle switch_handle_color for switch elements
						if($key === 'switch_handle_color' && !empty($value)){
							$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value, $key, $valj_efb[$i]);
						}
						// Handle switch_off_color for switch elements
						if($key === 'switch_off_color' && !empty($value)){
							$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value, $key, $valj_efb[$i]);
						}
					}else if(is_array($value) || is_object($value)){
						foreach ($value as $key2 => $value2) {
							if(is_string($value2)){
								if(strpos($value2, 'colorDEfb') !== false){

									$style .= ' '.$efbFormBuilder->fun_addStyle_customize_efb($value2, $key2, $valj_efb[$i]);
								}else if(strpos($value2, 'bi-') !== false && strpos($key2, 'icon') !== false){

									$icons_els[] = $value2;
								}
							}
						}
					}

				}

				if($valj_efb[$i]->type=="step" ){
					$valj_efb_first = $valj_efb[0];
					$value = $valj_efb[$i];
					$step_no = intval($valj_efb[$i]->step);
					$fieldset= '';
					if($step_no == 1){
						$fieldset=sprintf(
							'<fieldset data-step="step-%d-efb" id="step-%d-efb" class="efb my-2 mx-0 px-0 steps-efb efb row fieldset" data-formid="%s" tabindex="-1">',
							$step_no, $step_no, $form_id
						);
					}else{
						$fieldset= sprintf(
							'<div id="step-%d-efb-msg"></div></fieldset><!-- end fieldset --><fieldset data-step="step-%d-efb" id="step-%d-efb" class="efb my-2 mx-0 px-0 steps-efb efb row d-none fieldset" data-formid="%s" tabindex="-1">',
							$step_no - 1 , $step_no, $step_no, $form_id
						);

					}
					// F10-D: a step whose every field is hidden from this viewer is skipped like a step hidden by logic.
					if (!empty($valj_efb[$i]->vis_empty)) $fieldset = substr($fieldset, 0, -1) . ' data-vis-empty="1">';
					// F16-D: the step's name for screen readers ("Step 2 of 4: Contact"), the fieldset's first child.
					if (class_exists('\\Emsfb\\A11y')) $fieldset .= \Emsfb\A11y::step_legend($step_no, $valj_efb[0]->steps, isset($value->name) ? $value->name : '', isset($lanText['a11yStepOf']) ? $lanText['a11yStepOf'] : null);
					$content .= $fieldset;

					/* Resolved here rather than at the head assembly below because the
					 * <li> is written inside this loop, and the class list a step
					 * carries is what decides whether the row is the classic one or
					 * one of the new ones. */
					if ( ! isset( $steps_style_efb ) ) {
						$steps_style_efb       = efb_steps_style_name_efb( isset( $valj_efb_first->steps_style ) ? $valj_efb_first->steps_style : '' );
						$step_icon_colors_efb  = array();
					}
					/* Collected so one rule per distinct colour can be printed for the
					 * whole row instead of five custom properties on every step. */
					$step_icon_colors_efb[] = $value->icon_color ?? '';

					/* data-num draws the number in place of the glyph once the form is
					 * long enough for the captions to be dropped, and it is also how
					 * efbStepsSyncEfb() knows which step a row is without parsing its
					 * id. The icon and colour classes are passed through untouched:
					 * they are still what paints the step. */
					$head .= sprintf(
						'<li id="%1$s-f-step-efb-%3$s" data-step="icon-s-%2$d-efb" data-formid="%3$s" data-num="%2$d" class="%4$s %5$s"><strong class="efb fs-5 %6$s%7$s">%8$s</strong></li>',
						$value->id_,
						$step_no,
						$form_id,
						efb_steps_item_class_efb( $step_no, 1, $value->icon_color ?? '', $value->icon ?? '', $steps_style_efb ),
						$valj_efb_first->steps <= 6 ? 'step-w-' . $valj_efb_first->steps : 'step-w-6',
						'classic' === $steps_style_efb ? '' : 'efb-sp__label ',
						$value->label_text_color ?? '',
						$value->name
					);
					continue;
				}

				if($i>1){
					// F01: remember the presets this page uses; their catalog entries go to the browser.
					if (isset($valj_efb[$i]->mask_preset) && is_string($valj_efb[$i]->mask_preset) && $valj_efb[$i]->mask_preset !== '' && $valj_efb[$i]->mask_preset !== 'custom' && $valj_efb[$i]->mask_preset !== 'numeric') {
						$this->mask_ids_efb[] = $valj_efb[$i]->mask_preset;
					}
					// Their scripts live in pro_els-efb.js; the fields that became
					// free in 4.3.1 need it on every plan.
					if(in_array($valj_efb[$i]->type, $list_pro_elements) && $pro_element_exists == false && ($pro == true || in_array($valj_efb[$i]->type, emsfb_free_element_types_efb(), true))){
						wp_enqueue_script('efb-pro-els', self::asset_efb('includes/admin/assets/js/pro_els-efb.js')[0], array('jquery'), self::asset_efb('includes/admin/assets/js/pro_els-efb.js')[1]);
						$pro_element_exists = true;
					}
					if(in_array($valj_efb[$i]->type, ["option","r_matrix"])) {continue;
					}else if($valj_efb[$i]->type =='mobile'){
						$img ['utilsJs']= EMSFB_PLUGIN_URL . 'includes/admin/assets/js/utils-efb.js';

					}
					$img['logo']= EMSFB_PLUGIN_URL . 'includes/admin/assets/image/logo-easy-form-builder.svg';
					$img['head']= EMSFB_PLUGIN_URL . 'includes/admin/assets/image/header.png';

					if(in_array($valj_efb[$i]->type, ["file","dadfile","audio_recorder","video_recorder","screen_recorder"],true)){
						$is_file_element_exist = true;
					}

					if ($rpt_children_efb && isset($valj_efb[$i]->id_) && isset($rpt_children_efb[(string) $valj_efb[$i]->id_])) continue;
					if (isset($na_runs_efb[0][$i])) {
						$content .= \Emsfb\Address_Schemes::fieldset_open($na_runs_efb[0][$i], isset($valj_efb[$i]->cmp_kind) ? (string) $valj_efb[$i]->cmp_kind : 'address', is_array($lanText) ? $lanText : array());
						// F17 contract: what an add-on adds to a group (AdnADR: the address search block), first in the fieldset.
						$content .= (string) apply_filters('efb_addr_group_extra', '', $valj_efb[$i], $form_id, is_array($lanText) ? $lanText : array());
					}
					$r = $efbFormBuilder->addNewElement_efb($i, $randomId, $form_id, $lanText ,$pro);
					if($pro==true ){

						// Only a form that uses Auto-Populate waits for its add-on ("autofill_id":"0" / "" alone is not a use).
						if($auto_filled == false &&  isset($valj_efb[0]->autofill_id) && \efbFunction::form_uses_autofill_efb($valj_efb[0]) ){
							$autofill_id = intval($valj_efb[0]->autofill_id);

							if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/autofill")) {
								/* Recovery is queued, never performed here: a visitor request
								 * must not wait on the add-on server. The notice only reloads
								 * itself when a repair is really pending, so a site without a
								 * working cron is not put in a refresh loop. */
								$queued = $this->efbFunction->queue_addon_recovery_efb(array('form_id' => $form_id, 'addon' => 'AdnATF', 'source' => 'public_form'));
								return $this->efbFunction->addon_wait_message_public_efb(empty($queued['queued']) ? 0 : 25);
							}

							if($autofill_id >0){
								// Versioned by file time so an add-on update reaches browsers and page caches.
								$autofill_public_path = EMSFB_PLUGIN_DIRECTORY . 'vendor/autofill/assets/js/autofill-public-efb.js';
								$autofill_public_version = is_readable($autofill_public_path) ? EMSFB_PLUGIN_VERSION . '.' . (string) filemtime($autofill_public_path) : EMSFB_PLUGIN_VERSION;
								wp_enqueue_script('efb-autofill', EMSFB_PLUGIN_URL . 'vendor/autofill/assets/js/autofill-public-efb.js', array('jquery'), $autofill_public_version);
							}else if($autofill_id == 0){

								$autofill_api = isset($valj_efb[0]->autofill_api) ? $valj_efb[0]->autofill_api : false;
								$autofill_api_id = isset($valj_efb[0]->autofill_api_id) ? $valj_efb[0]->autofill_api_id : '';
								if($autofill_api && !empty($autofill_api_id)){
									$autofill_api_public_path = EMSFB_PLUGIN_DIRECTORY . 'vendor/autofill/assets/js/autofill-api-public-efb.js';
									$autofill_api_public_version = is_readable($autofill_api_public_path) ? (string) filemtime($autofill_api_public_path) : EMSFB_PLUGIN_VERSION;
									wp_enqueue_script('efb-autofill-api', EMSFB_PLUGIN_URL . 'vendor/autofill/assets/js/autofill-api-public-efb.js', array('jquery'), $autofill_api_public_version);
								}
							}
						}

						else if($auto_filled == false && !isset($valj_efb[0]->autofill_id) && isset($valj_efb[0]->autofill_api) && $valj_efb[0]->autofill_api){
							if(!is_dir(EMSFB_PLUGIN_DIRECTORY."/vendor/autofill")) {
								$queued = $this->efbFunction->queue_addon_recovery_efb(array('form_id' => $form_id, 'addon' => 'AdnATF', 'source' => 'public_form'));
								return $this->efbFunction->addon_wait_message_public_efb(empty($queued['queued']) ? 0 : 25);
							}
							$autofill_api_id = isset($valj_efb[0]->autofill_api_id) ? $valj_efb[0]->autofill_api_id : '';
							if(!empty($autofill_api_id)){
								$autofill_api_public_path = EMSFB_PLUGIN_DIRECTORY . 'vendor/autofill/assets/js/autofill-api-public-efb.js';
								$autofill_api_public_version = is_readable($autofill_api_public_path) ? (string) filemtime($autofill_api_public_path) : EMSFB_PLUGIN_VERSION;
								wp_enqueue_script('efb-autofill-api', EMSFB_PLUGIN_URL . 'vendor/autofill/assets/js/autofill-api-public-efb.js', array('jquery'), $autofill_api_public_version);
							}
						}

						if($typeOfForm=="payment"){

							// SPLIT §5.2: Stripe / PayPal / PersiaPay scripts and keys come from their add-ons
							// (efb_legacy_gateway_localize). Flag on but the files gone: the recovery and its notice, as before.
							$legacy_types_efb = class_exists('\\Emsfb\\Split') ? \Emsfb\Split::legacy_types() : array();
							$lg_type_efb = isset($valj_efb[$i]->type) && is_string($valj_efb[$i]->type) ? $valj_efb[$i]->type : '';
							if (isset($legacy_types_efb[$lg_type_efb])) {
								$lg_code_efb = $legacy_types_efb[$lg_type_efb];
								$lg_dir_efb = class_exists('\\Emsfb\\Addon_Catalog') ? \Emsfb\Addon_Catalog::get($lg_code_efb)['dir'] : '';
								if ($lg_dir_efb !== '' && \Emsfb\Addon_Catalog::flag_on($lg_code_efb, $setting) && !is_dir(EMSFB_PLUGIN_DIRECTORY . '/vendor/' . $lg_dir_efb)) {
									$queued = $this->efbFunction->queue_addon_recovery_efb(array('form_id' => $form_id, 'addon' => $lg_code_efb, 'source' => 'public_payment_form'));
									return $this->efbFunction->addon_wait_message_public_efb(empty($queued['queued']) ? 0 : 25);
								}
								if (function_exists('efb_legacy_gateway_ready') && efb_legacy_gateway_ready($lg_type_efb)) {
									if ($lg_type_efb === 'paypal') { $paymentType = 'paypal'; $currency = 'USD'; }
									$ar_core = apply_filters('efb_legacy_gateway_localize', $ar_core, $lg_type_efb, $setting, (int) $form_id);
								}
							}
						}
					}

					if($typeOfForm=="survey" ){

						wp_register_script('poll-chart-efb-js', self::asset_efb('public/assets/js/poll-chart-efb.js')[0], array('jquery'), self::asset_efb('public/assets/js/poll-chart-efb.js')[1], true);
						wp_enqueue_script('poll-chart-efb-js');
						wp_localize_script('poll-chart-efb-js', 'efbPollChart', array(
							'text' => $this->efbFunction->text_efb(array('pcResponses','pcAverage','pcMin','pcMax','pcAvgLength','rnkAvg','rnkBorda','rnkTimes','rnkChoice')),
							// SEC-02: Chart.js bundled by the release build (bin/fetch-public-assets.sh); '' = not bundled.
							'chartjs' => is_readable(EMSFB_PLUGIN_DIRECTORY . 'public/assets/js/vendor/chart.umd.min.js') ? self::asset_efb('public/assets/js/vendor/chart.umd.min.js')[0] : '',
						));

					}
					$content .= $r[0];
					if (isset($na_runs_efb[1][$i])) $content .= '</fieldset>';
					$style .= $r[1];
					$r[2]!='' ? $jss .= $r[2] : 0;

				}
			}
			$captcha_content = '';
			if (empty($this->pub_stting) || !is_array($this->pub_stting)) {

				if (isset($rp) && is_array($rp) && isset($rp[1]) && is_array($rp[1])) {
					$this->pub_stting = $rp[1];
				} else {
					$pub = get_setting_Emsfb('pub');
					$this->pub_stting = (is_array($pub) && isset($pub[1]) && is_array($pub[1])) ? $pub[1] : [];
				}
			}
			/* F12 / F12b: the CAPTCHA box of the form's service at the end of the last step: the provider the form
			 * really uses (Registry::effective_for(): its own, else the site's; an add-on that is off, a plan below
			 * it or missing keys fall back to the site's Google mode, else to the forced hidden field and minimum
			 * time). The form is always shown (4.3.1 hid it without keys); a signed-in administrator reads why. */
			if (\Emsfb\Captcha::form_on($valj_efb[0]) && class_exists('\\Emsfb\\Captcha\\Registry')) {
				$cp_eff_efb = \Emsfb\Captcha\Registry::effective_for($valj_efb[0]);
				if ($cp_eff_efb['provider'] !== null) {
					$captcha_content = $efbFormBuilder->fun_captcha_widget_efb($cp_eff_efb['id'], '', $form_id, $step_no - 1, $valj_efb[0]);
					$rgister_captcha_url = $captcha_content !== '';
				}
				if ($cp_eff_efb['fallback'] && function_exists('current_user_can') && current_user_can('manage_options')) {
					$captcha_content = '<div class="efb alert alert-warning efb-cp-admin-note fs-7 my-2" role="note" dir="auto" style="unicode-bidi:plaintext">' . esc_html($this->efbFunction->text_efb(array('cpKeysMissingAdmin'))['cpKeysMissingAdmin'] ?? 'The CAPTCHA keys of this form are not set. Visitors see the form with basic spam protection.') . '</div>' . $captcha_content;
				}
				// F12b §3: Human Shield (or anyone) learns which visible check this form has (one per form).
				apply_filters('efb_captcha_active_for_form', $cp_eff_efb['provider'], array('form_id' => (int) $form_id, 'form' => $valj_efb[0]));
			}

			if (strlen((string) $content) > 10) {
				$step_no++;
				$loading = $efbFormBuilder->loading_message_efb($this->pro_efb, $msgs, 1);

				$content .= "
					" . $captcha_content . "
					</fieldset>
					<fieldset data-step='step-{$step_no}-efb' class='efb my-5 steps-efb efb row d-none text-center' id='efb-final-step' data-formid='".$form_id."'>
						<!-- fieldset finall -->
						".$loading."
						<div step-{$step_no}-efb></div>
					</fieldset>";

				$show_steps_efb    = intval($valj_efb[0]->show_icon ?? 0) != 1;
				$show_progress_efb = intval($valj_efb[0]->show_pro_bar ?? 0) != 1;
				$steps_style_efb   = efb_steps_style_name_efb( isset($valj_efb[0]->steps_style) ? $valj_efb[0]->steps_style : '' );
				$prog_style_efb    = efb_progress_style_name_efb( isset($valj_efb[0]->progress_style) ? $valj_efb[0]->progress_style : '' );
				if ( ! isset( $step_icon_colors_efb ) ) {
					$step_icon_colors_efb = array();
				}
				/* The Finish row is drawn from the first step's colours, the way it
				 * always was, so it belongs in the colour set too. */
				$finish_icon_color_efb  = $valj_efb[1]->icon_color ?? '';
				$finish_label_color_efb = $valj_efb[1]->label_text_color ?? '';
				$step_icon_colors_efb[] = $finish_icon_color_efb;

				$head_final_step = "<li id='f-step-efb-{$form_id}' data-step='icon-s-{$step_no}-efb' data-formid='{$form_id}' data-num='{$step_no}' class='"
					. efb_steps_item_class_efb( $step_no, 1, $finish_icon_color_efb, 'bi-check-lg', $steps_style_efb ) . " "
					. ( ( $valj_efb[0]->steps <= 6 ) ? "step-w-{$valj_efb[0]->steps}" : 'step-w-6' ) . " mx-0'>
					<strong class='efb fs-5 " . ( 'classic' === $steps_style_efb ? '' : 'efb-sp__label ' ) . "{$finish_label_color_efb}'>".$lanText['finish']."</strong>
				</li>";

				$bgc = isset($valj_efb[0]->prg_bar_color) ? $valj_efb[0]->prg_bar_color : 'btn-primary';

				$first_name_efb    = isset($valj_efb[1]->name) ? $valj_efb[1]->name : '';
				$shell_args_efb    = array(
					'form_id'        => $form_id,
					'total'          => $step_no,
					'current'        => 1,
					'current_name'   => $first_name_efb,
					'steps_style'    => $steps_style_efb,
					'progress_style' => $prog_style_efb,
					'accent_class'   => $bgc,
					'lan_text'       => $lanText,
					'rtl'            => is_rtl(),
					'show_steps'     => $show_steps_efb,
					'show_progress'  => $show_progress_efb,
				);

				/* One rule per distinct step colour, printed with the row it belongs
				 * to. Only the new styles read these properties, so the classic row
				 * gets none of it. */
				$steps_color_rules_efb = ( $show_steps_efb && 'classic' !== $steps_style_efb )
					? efb_steps_color_rules_efb( $step_icon_colors_efb )
					: '';

				$steps_row_efb = $show_steps_efb
					? '<ul id="steps-efb" class="efb ' . ( 'classic' === $steps_style_efb ? '' : 'efb-sp__steps ' ) . 'mb-2 px-2" data-formid="'.$form_id.'">' . $head . $head_final_step . '</ul>'
					: '';

				if ( ! $show_steps_efb && ! $show_progress_efb ) {
					$head = '';
				} elseif ( ! efb_steps_needs_shell_efb( $shell_args_efb ) ) {
					/* Classic throughout: the same markup and the same code path as
					 * before the styles existed, with no wrapper for the runtime to
					 * claim and nothing inlined into the page. */
					$head = $steps_row_efb . ( $show_progress_efb ? efb_steps_progress_efb( $shell_args_efb ) : '' );
				} else {
					$head = efb_steps_wrap_open_efb( $shell_args_efb )
						. ( $steps_color_rules_efb !== '' ? '<style>' . $steps_color_rules_efb . '</style>' : '' )
						. ( efb_steps_wants_header_efb( $shell_args_efb ) ? efb_steps_header_efb( $shell_args_efb ) : '' )
						/* The gap under the bar is a margin rather than the <br> that
						 * used to sit here: a bare <br> between two blocks is one of
						 * the pieces wpautop wraps in a paragraph of its own. The
						 * class carries the same 32px the line break produced. */
						. $steps_row_efb
						. ( $show_progress_efb ? efb_steps_progress_efb( $shell_args_efb ) : '' )
						. '</div>';

					/* Only the CSS chunks this form uses ride along in the page. The
					 * JavaScript runtime is enqueued as a real file from the public
					 * asset setup so page-cache/optimizer plugins cannot corrupt the
					 * inline script before efbStepsSyncEfb() is defined. */
					$style .= ' ' . efb_steps_inline_css_efb( $shell_args_efb );
				}

				$step_no--;
			}
			$row_form_info= ['id' => $this->id, 'type' => $typeOfForm, 'form_structer' => $fs, 'sid' => $sid];
			if($is_file_element_exist){

				$code = 'efb'.$this->id;
				$row_form_info['nonce_msg'] = wp_create_nonce($code);
			}
			$this->value_forms[] = $row_form_info;
			/* F19: per-step backgrounds. '' for a form without step_bg_* keys, so old forms
			 * print exactly what they printed before. */
			if (function_exists('efb_step_bg_form_css_efb')) {
				$style .= efb_step_bg_form_css_efb($valj_efb, $form_id, $pro);
			}
			/* PAY00: the payment field's colours, sizes and mobile order ('' without a gateway field). */
			if (class_exists('\\Emsfb\\Payments\\Frontend')) {
				$style .= \Emsfb\Payments\Frontend::form_css($valj_efb, $form_id);
			}
			/* F11-G: the form's own CSS, cleaned again and scoped to #body_efb_{id} ('' without custom_css). */
			if (class_exists('\\Emsfb\\Form_Css') && isset($valj_efb[0]->custom_css)) {
				$style .= \Emsfb\Form_Css::scoped($valj_efb[0]->custom_css, $form_id);
			}
			$style = $style.'</style>';
			$jss = $jss.'</script>';

			/* Kept out of the hoist and left where it has always been, just
			 * above the form. It is the largest block the page carries - forty
			 * kilobytes - and it installs its listeners and waits for
			 * DOMContentLoaded, so being early buys it nothing while being in
			 * <head> would hold up the first paint of the whole page by that
			 * much. It still sees every error the plugin's own scripts can
			 * raise: those are enqueued into the footer, below it. */
			/* Administrators only. Printed for everyone, it gave every visitor a
			 * red "Warning" pill and an "Error Monitor / ADMIN" modal after any
			 * failed submit. Without the panel the core helpers that feed it
			 * (efb_get_error_panel_efb() returns null) simply do nothing. */
			$console_script_efb = (is_user_logged_in() && current_user_can('manage_options')) ? '<script>'.$efbFormBuilder->check_error_console_efb().'</script>' : '';

			$stps_state = $step_no>1 ? 1 : 0;
			$navButton = $efbFormBuilder->add_buttons_zone_efb($stps_state, $this->id, $valj_efb, $lanText, $this->id);

			$dShow = isset($valj_efb[0]->dShowBg) && intval($valj_efb[0]->dShowBg) != 1 ? 'card' : '';
			$direction_attr = is_rtl() ? ' dir="rtl"' : '';

			$mobile_css_efb = $efbFormBuilder->generate_mobile_css_efb();
			if($valj_efb[0]->type=="login" || $valj_efb[0]->type=="register"){

				$ps_form = $this->pub_stting ?? (get_setting_Emsfb('pub')[1] ?? []);
				$overrides_form = $this->efb_build_inline_style_overrides($ps_form);
				$inline_style_form = $overrides_form['inline_style'];
				$font_link_form = $overrides_form['font_link'];
				$mobile_css_efb = $mobile_css_efb.$font_link_form.$inline_style_form;

			}
			/* Everything above the form that is not markup: the generated
			 * stylesheet, the mobile rules and their font <link>, the loading
			 * SVG global, the error monitor, and the icon rules. All of it either
			 * styles the page or only defines things, so
			 * it belongs in <head> - and hoist_to_head_efb() hands it straight
			 * back to be printed here when there is no <head> to move it to.
			 *
			 * $iconst_html_preload is markup and stays. So does $jss, at the
			 * bottom where it already was: it reads its fields on the line it
			 * runs, and in <head> those fields do not exist yet. */
			$head_payload_efb = $style.$mobile_css_efb.$efb_loading_ui_script.$bootstrap_icons;

                        $content_new = $this->hoist_to_head_efb($head_payload_efb).$console_script_efb.$iconst_html_preload.'
				<!-- start body_efb-->

				'.($gate_render_efb ? $gate_render_efb['html'] : '').'
				<div id="body_efb_'.$form_id.'" class="efb row pb-3 efb px-2 pre-efb body_efb efb-waiting-'.$this->id.' '.$dShow.(isset($valj_efb[0]->val_timing) && $valj_efb[0]->val_timing === 'blur' ? ' efb-vt-blur' : '').(($gate_render_efb && $gate_render_efb['hide_form']) ? ' d-none' : '').'" data-currentstep="1" data-steps="'.$valj_efb[0]->steps.'" data-formid="'.$this->id.'"'.$direction_attr.'>
					<div id="efb-live-'.$form_id.'" class="efb efb-vh" role="status" aria-live="polite" aria-atomic="true" data-efb-live></div><div id="efb-errsum-'.$form_id.'" class="efb efb-errsum d-none" tabindex="-1"></div>
					<form id="efbform" class="mx-0 px-0 efb" data-formid="'.$this->id.'"'.$direction_attr.'>'.(class_exists('\\Emsfb\\Spam') ? \Emsfb\Spam::honeypot_html($this->id, $valj_efb[0]) : '').'
						<div class="efb px-0 pt-2 pb-0 my-1 col-12 mb-2 view-efb" id="view-efb" data-formid="'.$this->id.'">
						' . (intval($valj_efb[0]->show_icon ?? 0) != 1
							? '<h4 id="title_efb" class="efb fs-3 ' . ($valj_efb[1]->label_text_color ?? '') . ' text-center mt-3 mb-0 title_efb" data-formid="'.$this->id.'">' . ($valj_efb[1]->name ?? '') . '</h4>
							<p id="desc_efb" class="efb ' . ($valj_efb[1]->message_text_color ?? '') . ' text-center fs-6 mb-2 desc_efb" data-formid="'.$this->id.'">' . ($valj_efb[1]->message ?? '') . '</p>'
							: '') . '
							' . $head . '
							<div class="efb mt-1 px-2">' . $content . '</div>
						</div>
						<!-- end view-efb-->
						' . $navButton . '
					</form>
					<!-- end form-->
					</div>
					<!-- end body_efb-->
					<div id="alert_efb" class="efb mx-5 alert_efb" data-formid="'.$this->id.'"></div>
					<!-- style efb -->
					 '.$k . $jss;
		}else{
			if(  $is_track['captcha'] == true && $rgister_captcha_url==false){
				$rgister_captcha_url = $this->efbFunction->check_and_enqueue_google_captcha_efb($lang);
			}
			$content_new =$is_track['content'];
		}
					if(empty( $this->pub_stting)){
					$this->pub_stting = get_setting_Emsfb('pub')[1];
					}

					$this->ajax_object_efm_efb($ar_core ,$values ,$typeOfForm ,$state ,$lang,$poster ,$img ,$pro ,$page_builder ,$is_user ,$username,$lanText);

					return $content_new;

	}

	/** SEC-02: the response box's font families (as Settings stores them) and their folder in public/assets/fonts. */
	const RESP_FONTS_EFB = array(
		'Vazirmatn, Tahoma, sans-serif' => 'vazirmatn', 'Vazir, Tahoma, sans-serif' => 'vazir', 'Sahel, Tahoma, sans-serif' => 'sahel',
		'Samim, Tahoma, sans-serif' => 'samim', "'Shabnam', Tahoma, sans-serif" => 'shabnam', 'Parastoo, Tahoma, sans-serif' => 'parastoo',
		'Gandom, Tahoma, sans-serif' => 'gandom', 'Lalezar, Tahoma, sans-serif' => 'lalezar', 'Cairo, Tahoma, sans-serif' => 'cairo',
		'Tajawal, Tahoma, sans-serif' => 'tajawal', "'Noto Sans Arabic', Tahoma, sans-serif" => 'noto-sans-arabic',
		"'IBM Plex Sans Arabic', Tahoma, sans-serif" => 'ibm-plex-sans-arabic', 'Amiri, Tahoma, serif' => 'amiri',
		"'Noto Kufi Arabic', Tahoma, sans-serif" => 'noto-kufi-arabic', "'Inter', sans-serif" => 'inter', "'Roboto', sans-serif" => 'roboto',
		"'Open Sans', sans-serif" => 'open-sans',
	);

	/** SEC-02: [url, version] of a response box font's local @font-face file, or null when it is not bundled. */
	public static function local_font_css_efb($family) {
		$slug = is_string($family) && isset(self::RESP_FONTS_EFB[$family]) ? self::RESP_FONTS_EFB[$family] : '';
		if ($slug === '' || !is_readable(EMSFB_PLUGIN_DIRECTORY . 'public/assets/fonts/' . $slug . '/font.css')) return null;
		return self::asset_efb('public/assets/fonts/' . $slug . '/font.css');
	}

	/** SEC-02: where the country / province / city lists are read: the plugin's copy when the build bundled it, else the CDN. */
	public static function geo_base_url_efb() {
		return is_readable(EMSFB_PLUGIN_DIRECTORY . 'public/assets/json/geo/json/states/ir.json') ? EMSFB_PLUGIN_URL . 'public/assets/json/geo/' : CDN_ZONE_AREA;
	}

	private function efb_build_inline_style_overrides($ps = null) {
		if ($ps === null) {
			$pl = get_setting_Emsfb('pub');
			$ps = $pl[1] ?? [];
		}

		$css_var_map = [
			'respPrimary'     => ['--efb-resp-primary',      '#3644d2'],
			'respPrimaryDark' => ['--efb-resp-primary-dark', '#202a8d'],
			'respAccent'      => ['--efb-resp-accent',       '#ffc107'],
			'respText'        => ['--efb-resp-text',         '#1a1a2e'],
			'respTextMuted'   => ['--efb-resp-text-muted',   '#657096'],
			'respBgCard'      => ['--efb-resp-bg-card',      '#ffffff'],
			'respBgMeta'      => ['--efb-resp-bg-meta',      '#f6f7fb'],
			'respBgTrack'     => ['--efb-resp-bg-track',     '#ffffff'],
			'respBgResp'      => ['--efb-resp-bg-resp',      '#f8f9fd'],
			'respBgEditor'    => ['--efb-resp-bg-editor',    '#ffffff'],
			'respEditorText'  => ['--efb-resp-editor-text',  '#1a1a2e'],
			'respEditorPh'    => ['--efb-resp-editor-ph',    '#a0aec0'],
			'respBtnText'     => ['--efb-resp-btn-text',     '#ffffff'],
			'respFontFamily'  => ['--efb-resp-font-family',  'inherit'],
			'respFontSize'    => ['--efb-resp-font-size',    '0.9rem'],
		];

		$css_overrides = '';
		$primary_hex   = '';
		foreach ($css_var_map as $key => $info) {
			$val_s = isset($ps[$key]) && $ps[$key] !== '' ? $ps[$key] : $info[1];
			if ($val_s !== $info[1]) {
				$safe_val = preg_replace('/[<>&{}]/', '', $val_s);
				$css_overrides .= $info[0] . ':' . $safe_val . ';';
			}
			if ($key === 'respPrimary') $primary_hex = $val_s;
		}

		if ($primary_hex !== '#3644d2' && preg_match('/^#[0-9a-fA-F]{6}$/', $primary_hex)) {
			$r = hexdec(substr($primary_hex, 1, 2));
			$g = hexdec(substr($primary_hex, 3, 2));
			$b = hexdec(substr($primary_hex, 5, 2));
			$css_overrides .= "--efb-resp-primary-08:rgba({$r},{$g},{$b},0.08);";
			$css_overrides .= "--efb-resp-primary-10:rgba({$r},{$g},{$b},0.10);";
			$css_overrides .= "--efb-resp-primary-06:rgba({$r},{$g},{$b},0.06);";
			$css_overrides .= "--efb-resp-border:rgba({$r},{$g},{$b},0.12);";
			$css_overrides .= "--efb-resp-shadow:0 2px 16px rgba({$r},{$g},{$b},0.07);";
			$css_overrides .= "--efb-resp-shadow-hover:0 4px 24px rgba({$r},{$g},{$b},0.13);";
		}

		/*
		 * ":root:root", not ":root".
		 *
		 * response-viewer-efb.css declares the whole palette on :root as its
		 * defaults, and this override is printed inside the post content -
		 * which, for a shortcode, runs long after wp_head(). WordPress prints a
		 * stylesheet enqueued that late in the footer, so the stylesheet's
		 * :root came *after* this one in document order and won on equal
		 * specificity: every colour and font an administrator had chosen was
		 * silently ignored on the public code finder, the tracker card and the
		 * login-required notice. The response viewer only looked right because
		 * its script re-applies the same values inline once it renders.
		 *
		 * Doubling the pseudo-class makes the override (0,2,0) against the
		 * stylesheet's (0,1,0), so it wins wherever either ends up - head,
		 * footer, or merged into one file by a caching plugin - without an
		 * !important on twenty declarations.
		 */
		$inline_style = $css_overrides !== '' ? '<style>:root:root{' . $css_overrides . '}</style>' : '';

		/* SEC-02 (owner decision 9): the response box's font comes from the plugin (public/assets/fonts, bundled by the
		 * release build: bin/fetch-public-assets.sh), never from Google Fonts or jsDelivr; without its files the box keeps
		 * its fallback (Tahoma / the theme's). A custom font URL is the administrator's own choice. Both are enqueued
		 * styles (printed in the footer when the shortcode runs after wp_head), no <link> in the post content. */
		$font_link = '';
		$cf = !empty($ps['respCustomFont']) ? json_decode($ps['respCustomFont'], true) : null;
		if (is_array($cf) && !empty($cf['url']) && is_string($cf['url']) && preg_match('#^https?://#i', $cf['url'])) {
			wp_enqueue_style('efb-resp-custom-font', esc_url_raw($cf['url']), array(), null); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the administrator's own font address
		} elseif (!empty($ps['respFontFamily']) && $ps['respFontFamily'] !== 'inherit' && ($local_font_efb = self::local_font_css_efb($ps['respFontFamily']))) {
			wp_enqueue_style('efb-resp-font', $local_font_efb[0], array(), $local_font_efb[1]);
		}

		return ['inline_style' => $inline_style, 'font_link' => $font_link];
	}

	public function EMS_Form_Builder_track(){
		$this->enqueue_jquery();

		$this->id=0;
		if($this->efbFunction===null) $this->efbFunction = get_efbFunction();
		$text=['pleaseEnterTheTracking','pleaseWaiting','fil','trackingCode','entrTrkngNo','search','easyFormBuilder','createdBy','tfnapca'];
		$text= $this->efbFunction->text_efb($text) ;
		$state="tracker";
		$pl= get_setting_Emsfb('pub');
		$stng= $pl[0];
		$s_m ='<!--efb-->';
		if(gettype($stng)=="integer" && $stng==0){
			$stng=$text['settingsNfound'];
			$state="tracker";
		}else{
			   $valstng= json_decode($stng);
			   if(!empty($valstng->siteKey) && isset($valstng->scaptcha) && $valstng->scaptcha==true){

				}

				if(isset($valstng->osLocationPicker) && $valstng->osLocationPicker==true){
					// SPLIT §10.2: Leaflet from the Address & Postal add-on; without it the field shows its notice (no alert()).
					$this->efbFunction->openstreet_map_required_efb(1);
				}
		}

		$pro = intval(get_option('emsfb_pro'));

		$pro = $pro==1 || $pro == 3 ? true : false;
		$this->pro_efb = $pro;

		$this->comper_version_efb($pl[1]['version']);
		if($pro==true){
			wp_enqueue_script('efb-pro-els', self::asset_efb('includes/admin/assets/js/pro_els-efb.js')[0], array('jquery'), self::asset_efb('includes/admin/assets/js/pro_els-efb.js')[1]);
		}

		$location = '';

		$sid = $this->efbFunction->efb_code_validate_create( 0 , 0, 'visit' , 0);
		$sc = isset($_GET['sc']) ? sanitize_text_field(wp_unslash($_GET['sc'])) : 'null';

		$get_track ='';
		$captcha_exist = false;
		if(isset($_GET['track'])){
			$get_track = sanitize_text_field(wp_unslash($_GET['track']));
		}
			$script_call_captcha = '';
			/* Only with a site key: without one the widget cannot render, the
			 * page's own "tick the box" check then blocked every lookup, and
			 * the server (verify_tracker_captcha_efb) does not enforce it. */
			// F12 / F12b / P20: the site's CAPTCHA (any provider, Google v2 included) draws its own box, context
			// "tracker" (Spam::captcha_widget(): its own id, no inline script, the fallback when its add-on is gone).
			if (isset($valstng->scaptcha) && $valstng->scaptcha==true && class_exists('\\Emsfb\\Spam')) {
				$tracker_widget_efb = \Emsfb\Spam::captcha_widget('tracker');
				if ($tracker_widget_efb !== '') $script_call_captcha = '<div class="efb efb-tracker-captcha">' . $tracker_widget_efb . '</div>';
			}

		$track_content =  sprintf(
			'<div class="efb %1$s">
				<div class="efb efb-tracker-card" id="body_efb-track" data-formid="0">
					<div class="efb efb-tracker-icon-wrap">
						<i class="efb bi-shield-check efb-tracker-icon-circle"></i>
					</div>
					<h4 class="efb efb-tracker-title">%2$s</h4>
					<p class="efb efb-tracker-subtitle">%3$s</p>
					<div class="efb efb-tracker-input-group">
						<i class="efb bi-hash efb-tracker-input-icon"></i>
						<input type="text" class="efb input-efb efb-tracker-input"
							   placeholder="%4$s" id="trackingCodeEfb" value="%5$s" autocomplete="off" spellcheck="false">
					</div>
					%6$s
					<button type="submit" class="efb btn btn-pinkEfb efb-tracker-btn" id="vaid_check_emsFormBuilder" onclick="fun_vaid_tracker_check_emsFormBuilder()">
						<i class="efb bi-search efb-tracker-btn-icon"></i> %7$s
					</button>
				</div>
			</div>
			<div id="alert_efb" class="efb mx-5"></div>',
			is_rtl() ? 'rtl-text' : '',
			esc_html($text['pleaseEnterTheTracking']),
			esc_html($text['trackingCode']),
			esc_attr($text['entrTrkngNo']),
			esc_attr($get_track),
			$script_call_captcha,
			esc_html($text['search'])
		);
		 $val = $pro==true ? '<!--efb.app-->' : '<div class="efb d-none"><a href="https://whitestudio.team"  class="efb text-decoration-none" target="_blank"><p class="efb fs-7 text-darkb mb-4" style="text-align: center;">'.esc_html($text['easyFormBuilder']).'<p></a></div>';

		$ps = $pl[1] ?? [];
		$overrides_track = $this->efb_build_inline_style_overrides($ps);
		$inline_style      = $overrides_track['inline_style'];
		$builtin_font_link = $overrides_track['font_link'];

	 	$content=$this->hoist_to_head_efb("<script> sitekye_emsFormBuilder='' </script>" . $builtin_font_link . $inline_style) . $s_m ."
		<div id='body_tracker_emsFormBuilder' class='efb '><div id='alert_efb' class='efb mx-5 text-center'></div>
		".$track_content."</div>" . $val ;

		return  ['content'=>$content, 'captcha'=>$captcha_exist];
		return $content;
	}
	private function efb_form_needs_steps_runtime_efb($form_structure_json = null) {
		if ( ! is_string($form_structure_json) || '' === trim($form_structure_json) ) {
			return false;
		}

		$decoded = \emsfb_json_decode_efb($form_structure_json, false);
		if ( ! is_array($decoded) || empty($decoded[0]) || ! is_object($decoded[0]) ) {
			return false;
		}

		$first = $decoded[0];
		$show_steps = ! isset($first->show_icon) || intval($first->show_icon) !== 1;
		$show_progress = ! isset($first->show_pro_bar) || intval($first->show_pro_bar) !== 1;
		$steps_style = function_exists('efb_steps_style_name_efb')
			? efb_steps_style_name_efb(isset($first->steps_style) ? $first->steps_style : '')
			: (isset($first->steps_style) ? (string) $first->steps_style : 'classic');
		$progress_style = function_exists('efb_progress_style_name_efb')
			? efb_progress_style_name_efb(isset($first->progress_style) ? $first->progress_style : '')
			: (isset($first->progress_style) ? (string) $first->progress_style : 'classic');

		return ( $show_steps && 'classic' !== $steps_style ) || ( $show_progress && 'classic' !== $progress_style );
	}

	/**
	 * PERF-01: the address and version of a plugin asset ($rel from the plugin folder): its minified twin (x.min.js,
	 * x.min.css; made by the release build next to the source) when it exists, is not older than the source and
	 * SCRIPT_DEBUG is off; else the source itself. The version is the file's time, so no browser or CDN keeps a copy of
	 * an older release. @return array{0: string, 1: string} url, version
	 */
	public static function asset_efb($rel) {
		static $memo = array();
		$rel = ltrim((string) $rel, '/');
		if (isset($memo[$rel])) return $memo[$rel];
		$use = $rel;
		// is_file() first: a missing twin is the usual case, and filemtime() warns (an error handler sees it despite @).
		$mtime = function ($p) { return is_file($p) ? (int) filemtime($p) : 0; };
		$src_t = $mtime(EMSFB_PLUGIN_DIRECTORY . $rel);
		if (!(defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) && preg_match('/^(.+)(?<!\.min)\.(js|css)$/', $rel, $m)) {
			$min_t = $mtime(EMSFB_PLUGIN_DIRECTORY . $m[1] . '.min.' . $m[2]);
			if ($min_t > 0 && $min_t >= $src_t) { $use = $m[1] . '.min.' . $m[2]; $src_t = $min_t; }
		}
		return $memo[$rel] = array(EMSFB_PLUGIN_URL . $use, $src_t > 0 ? EMSFB_PLUGIN_VERSION . '.' . $src_t : EMSFB_PLUGIN_VERSION);
	}

	function public_scripts_and_css_head($state='', $form_structure_json = null){

		wp_register_style('Emsfb-style-css', self::asset_efb('includes/admin/assets/css/style-efb.css')[0], true, self::asset_efb('includes/admin/assets/css/style-efb.css')[1]);
		wp_enqueue_style('Emsfb-style-css');

		if(is_rtl()){
			/* Direction only: the form takes the theme's font. The file used to
			 * force Roboto (with !important) on every RTL front end. Versioned by
			 * file time so a cached copy with that rule is not kept. */
			wp_register_style('Emsfb-css-rtl', self::asset_efb('includes/admin/assets/css/admin-rtl-efb.css')[0], true, self::asset_efb('includes/admin/assets/css/admin-rtl-efb.css')[1]);
			wp_enqueue_style('Emsfb-css-rtl');
		}
		$googleCaptcha=false;
		wp_register_style('Emsfb-bootstrap-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap.min-efb.css', true, EMSFB_PLUGIN_VERSION . '.' . (int) @filemtime(EMSFB_PLUGIN_DIRECTORY . 'includes/admin/assets/css/bootstrap.min-efb.css'));
		wp_enqueue_style('Emsfb-bootstrap-css');

		if($state=='css') return;

		// Only the forms that actually contain a recorder field need the recorder JS/CSS bundle.
		$has_recorder_field = is_string($form_structure_json) && (
			strpos($form_structure_json, 'audio_recorder') !== false ||
			strpos($form_structure_json, 'video_recorder') !== false ||
			strpos($form_structure_json, 'screen_recorder') !== false
		);
		/* The recorder submit flow spans three assets. Version them from the file
		 * timestamp so a browser/CDN cannot combine a new widget with an older
		 * uploader or submit gate after a plugin update. */
		$asset_version = function($relative_path) {
			$path = EMSFB_PLUGIN_DIRECTORY . ltrim($relative_path, '/');
			return is_readable($path) ? (string) filemtime($path) : EMSFB_PLUGIN_VERSION;
		};
		$core_deps = array('jquery', 'efb-main-js');
		$main_deps = array('jquery');
		$steps_runtime_needed_efb = $this->efb_form_needs_steps_runtime_efb($form_structure_json);
		if ( ! empty( $steps_runtime_needed_efb ) ) {
			wp_register_script(
				'efb-steps-progress-runtime-public',
				self::asset_efb('includes/admin/assets/js/steps-progress-runtime-efb.js')[0],
				array(),
				self::asset_efb('includes/admin/assets/js/steps-progress-runtime-efb.js')[1],
				true
			);
			wp_enqueue_script('efb-steps-progress-runtime-public');
			$core_deps[] = 'efb-steps-progress-runtime-public';
		}
		if ($has_recorder_field) {
			wp_register_script('efb-recorder-js', self::asset_efb('public/assets/js/recorder-efb.js')[0], array('jquery'), self::asset_efb('public/assets/js/recorder-efb.js')[1], true);
			wp_enqueue_script('efb-recorder-js');
			wp_register_style('efb-recorder-css', self::asset_efb('includes/admin/assets/css/recorder-efb.css')[0], array(), self::asset_efb('includes/admin/assets/css/recorder-efb.css')[1]);
			wp_enqueue_style('efb-recorder-css');
			// Recorder controls use icons that are created client-side (pause, stop,
			// play and re-record), so they are not present in the saved form JSON.
			// Load the icon definitions on public recorder forms instead of relying on
			// the JSON-driven inline subset of Bootstrap Icons.
			wp_register_style('efb-bootstrap-icons-css', EMSFB_PLUGIN_URL . 'includes/admin/assets/css/bootstrap-icons-efb.css', array(), EMSFB_PLUGIN_VERSION);
			wp_enqueue_style('efb-bootstrap-icons-css');
			$core_deps[] = 'efb-recorder-js';
			$main_deps[] = 'efb-recorder-js';
		}

		// F01: the mask engine only on pages with a masked field (a preset id or "custom").
		if (is_string($form_structure_json) && preg_match('/mask_preset\\\\?"\s*:\s*\\\\?"[a-z]/', $form_structure_json)) {
			wp_register_script('efb-masks-js', self::asset_efb('public/assets/js/masks-efb.js')[0], array(), self::asset_efb('public/assets/js/masks-efb.js')[1], true);
			wp_enqueue_script('efb-masks-js');
			$core_deps[] = 'efb-masks-js';
		}
		// F03: the field-rule engine only on pages with a field that has one of its keys.
		if (is_string($form_structure_json) && preg_match('/\\\\?"(?:unique|wmin|wmax|counter|pattern_b64|email_domain_mode|email_suggest|readonly|prefix|suffix|message_place|pw_confirm|pw_meter|pw_toggle|pw_strength_min|msg_[a-z]+)\\\\?"\s*:/', $form_structure_json)) {
			wp_register_script('efb-field-rules-js', self::asset_efb('public/assets/js/field-rules-efb.js')[0], array(), self::asset_efb('public/assets/js/field-rules-efb.js')[1], true);
			wp_enqueue_script('efb-field-rules-js');
			wp_enqueue_style('efb-field-rules-css', self::asset_efb('public/assets/css/field-rules-efb.css')[0], array(), self::asset_efb('public/assets/css/field-rules-efb.css')[1]);
			$core_deps[] = 'efb-field-rules-js';
			$this->field_rules_page_efb = true;
		}
		// F02: the one-time code runtime only on pages with a field that asks for a code or a second e-mail copy.
		if (class_exists('\\Emsfb\\Verification') && \Emsfb\Verification::json_has_verification($form_structure_json)) {
			wp_register_script('efb-verify-js', self::asset_efb('public/assets/js/verify-efb.js')[0], array(), self::asset_efb('public/assets/js/verify-efb.js')[1], true);
			wp_enqueue_script('efb-verify-js');
			wp_enqueue_style('efb-verify-css', self::asset_efb('public/assets/css/verify-efb.css')[0], array(), self::asset_efb('public/assets/css/verify-efb.css')[1]);
			$core_deps[] = 'efb-verify-js';
			$this->verify_page_efb = true;
		}
		// F07: the file list of upload fields that take several files (and the resize / camera options).
		if (is_string($form_structure_json) && preg_match('/type\\\\?"\s*:\s*\\\\?"(?:file|dadfile)\\\\?"/', $form_structure_json)) {
			wp_register_script('efb-upload-js', self::asset_efb('public/assets/js/upload-efb.js')[0], array(), self::asset_efb('public/assets/js/upload-efb.js')[1], true);
			wp_enqueue_script('efb-upload-js');
			wp_enqueue_style('efb-upload-css', self::asset_efb('public/assets/css/upload-efb.css')[0], array(), self::asset_efb('public/assets/css/upload-efb.css')[1]);
			$core_deps[] = 'efb-upload-js';
		}
		// F08: hidden fields, smart tags, answer piping and URL prefill (only on a form that uses one of them).
		if (is_string($form_structure_json) && preg_match('/\\\\?"(?:st_uses|prefill_key)\\\\?"\s*:\s*\\\\?"[A-Za-z0-9_-]|type\\\\?"\s*:\s*\\\\?"hiddenField\\\\?"/', $form_structure_json)) {
			wp_register_script('efb-smart-tags-js', self::asset_efb('public/assets/js/smart-tags-efb.js')[0], array(), self::asset_efb('public/assets/js/smart-tags-efb.js')[1], true);
			wp_enqueue_script('efb-smart-tags-js');
			$core_deps[] = 'efb-smart-tags-js';
		}
		// F05: shuffled order, Other, Select all, the maximum lock, capacities and the ranking widget (only on a form that uses one).
		if (is_string($form_structure_json) && preg_match('/\\\\?"(?:op_random|op_other|op_select_all|maxSelect|minSelect|inv_on|booking|dyn_src)\\\\?"\s*:\s*(?:\\\\?")?[1-9a-z]|type\\\\?"\s*:\s*\\\\?"ranking\\\\?"/', $form_structure_json)) {
			wp_register_script('efb-choices-js', self::asset_efb('public/assets/js/choices-efb.js')[0], array(), self::asset_efb('public/assets/js/choices-efb.js')[1], true);
			wp_enqueue_script('efb-choices-js');
			wp_enqueue_style('efb-choices-css', self::asset_efb('public/assets/css/choices-efb.css')[0], array(), self::asset_efb('public/assets/css/choices-efb.css')[1]);
			$core_deps[] = 'efb-choices-js';
		}
		// F04: numbers with the F04 keys, calc fields, choice calc values and two-handle sliders (only on a form that uses one).
		// F04 (the Numbers & Calculations add-on, SPLIT §6): its page script and style come from efb_calc_api()['assets'].
		$calc_api_efb = function_exists('efb_calc_api') ? efb_calc_api() : null;
		if ($calc_api_efb && !empty($calc_api_efb['assets']['js']) && class_exists('\\Emsfb\\Calc') && \Emsfb\Calc::json_needs_runtime($form_structure_json)) {
			$calc_ver_efb = isset($calc_api_efb['assets']['ver']) ? (string) $calc_api_efb['assets']['ver'] : EMSFB_PLUGIN_VERSION;
			wp_register_script('efb-calc-js', $calc_api_efb['assets']['js'], array(), $calc_ver_efb, true);
			wp_enqueue_script('efb-calc-js');
			if (!empty($calc_api_efb['assets']['css'])) wp_enqueue_style('efb-calc-css', $calc_api_efb['assets']['css'], array(), $calc_ver_efb);
			$core_deps[] = 'efb-calc-js';
		}
		// F09: the repeater group's rows (add / remove, min / max, collapsible, rows_from), only on a form with one.
		if (is_string($form_structure_json) && preg_match('/type\\\\?"\s*:\s*\\\\?"repeater\\\\?"/', $form_structure_json)) {
			wp_register_script('efb-repeater-js', self::asset_efb('public/assets/js/repeater-efb.js')[0], array(), self::asset_efb('public/assets/js/repeater-efb.js')[1], true);
			wp_enqueue_script('efb-repeater-js');
			wp_enqueue_style('efb-repeater-css', self::asset_efb('public/assets/css/repeater-efb.css')[0], array(), self::asset_efb('public/assets/css/repeater-efb.css')[1]);
			$core_deps[] = 'efb-repeater-js';
		}
		// F10: the review page, sections, rich text and the typed signature (only on a form that uses one of them).
		if (class_exists('\\Emsfb\\Layout') && \Emsfb\Layout::json_needs_runtime($form_structure_json)) {
			wp_register_script('efb-layout-js', self::asset_efb('public/assets/js/layout-efb.js')[0], array(), self::asset_efb('public/assets/js/layout-efb.js')[1], true);
			wp_enqueue_script('efb-layout-js');
			wp_enqueue_style('efb-layout-css', self::asset_efb('public/assets/css/layout-efb.css')[0], array(), self::asset_efb('public/assets/css/layout-efb.css')[1]);
			$core_deps[] = 'efb-layout-js';
		}
		// SPLIT: a SPLIT add-on (Typed Signature, Address & Postal, Visitor Country, …) enqueues what this form needs and
		// returns the handles core's script must load after (efb_public_enqueue).
		$core_deps = (array) apply_filters('efb_public_enqueue', $core_deps, $form_structure_json, $asset_version);
		// F10-C: the visitor's rich text editor, only on a form with a rich textarea.
		if (class_exists('\\Emsfb\\Layout') && \Emsfb\Layout::json_has_rich($form_structure_json)) {
			wp_register_script('efb-rich-text-js', self::asset_efb('public/assets/js/rich-text-efb.js')[0], array(), self::asset_efb('public/assets/js/rich-text-efb.js')[1], true);
			wp_enqueue_script('efb-rich-text-js');
			wp_enqueue_style('efb-rich-text-css', self::asset_efb('public/assets/css/rich-text-efb.css')[0], array(), self::asset_efb('public/assets/css/rich-text-efb.css')[1]);
			$core_deps[] = 'efb-rich-text-js';
			$main_deps[] = 'efb-rich-text-js';
		}
		// F06: the advanced date field's engines and picker, only on pages with one (and only the calendars it can show).
		if (class_exists('\\Emsfb\\Calendar') && \Emsfb\Calendar::enqueue_public($form_structure_json)) {
			$core_deps[] = 'efb-cal-ui';
		}
		// A6: a mobile field needs intlTelInput before its init runs; declare it as a
		// dependency so script optimisers keep the order (the renderer registers the
		// same handle later, which is then a no-op).
		if (is_string($form_structure_json) && preg_match('/type\\\\?"\s*:\s*\\\\?"mobile\\\\?"/', $form_structure_json)) {
			wp_register_script('intlTelInput-js', EMSFB_PLUGIN_URL . 'includes/admin/assets/js/intlTelInput.min-efb.js', array(), EMSFB_PLUGIN_VERSION, true);
			wp_enqueue_script('intlTelInput-js');
			$core_deps[] = 'intlTelInput-js';
		}
		/* The palette of the code finder, the tracker card, the recovery card and the login notice (CSS custom properties). */
		// QA2-019: not on a plain form (43 KB): the code finder / a response (track, css) and the login / register forms' cards.
		if ($state !== '' || !is_string($form_structure_json) || preg_match('/type\\\\?"\s*:\s*\\\\?"(?:login|register)\\\\?"/', $form_structure_json)) {
			wp_register_style('Emsfb-response-viewer-css', self::asset_efb('includes/admin/assets/css/response-viewer-efb.css')[0], true, self::asset_efb('includes/admin/assets/css/response-viewer-efb.css')[1]);
			wp_enqueue_style('Emsfb-response-viewer-css');
		}
		/* PERF-01: the response viewer (124 KB: the conversation, replies, PDF and CSV) only where a response is opened:
		 * the confirmation code finder and a form page opened with ?track=… ($state 'track'). A form page never calls it. */
		if ($state === 'track') {
			wp_register_script('efb-response-viewer-js', self::asset_efb('includes/admin/assets/js/response-viewer-efb.js')[0], array('efb-main-js'), self::asset_efb('includes/admin/assets/js/response-viewer-efb.js')[1], true);
			wp_enqueue_script('efb-response-viewer-js');
			$core_deps[] = 'efb-response-viewer-js';
		}
		// F16 / P21: field errors, the error summary, focus and the leave warning (EFBInline).
		wp_register_script('efb-inline-js', self::asset_efb('public/assets/js/inline-efb.js')[0], array(), self::asset_efb('public/assets/js/inline-efb.js')[1], true);
		$core_deps[] = 'efb-inline-js';
		wp_enqueue_script('efb-main-js', self::asset_efb('includes/admin/assets/js/new-efb.js')[0], $main_deps, self::asset_efb('includes/admin/assets/js/new-efb.js')[1], true);
		wp_register_script('Emsfb-core_js', self::asset_efb('public/assets/js/core-efb.js')[0], $core_deps, self::asset_efb('public/assets/js/core-efb.js')[1], true);
		wp_enqueue_script('Emsfb-core_js');

		$ar_core = array(
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('wp_rest'),
			'upload_max' => function_exists('wp_max_upload_size') ? (int) floor(wp_max_upload_size() / MB_IN_BYTES) : 0,
			/* Conditional-logic runtime env: user-state conditions (source: 'user').
			 * Roles are public-safe slugs; no capabilities or IDs are exposed. */
			'user_state' => array(
				'logged_in' => is_user_logged_in(),
				'roles' => is_user_logged_in() ? array_values((array) wp_get_current_user()->roles) : array(),
			),
		);
		wp_localize_script( 'Emsfb-core_js', 'efb_var', $ar_core);
		// PAY00: the payment field's style and runtime, only on pages with a framework gateway field.
		if (class_exists('\\Emsfb\\Payments\\Frontend') && \Emsfb\Payments\Frontend::json_has_gateway($form_structure_json)) {
			\Emsfb\Payments\Frontend::enqueue((string) $form_structure_json);
		}
	  }

	private function efb_send_json_and_continue($response, $status_code = 200) {
		if ($this->operation_key && !empty($response['success'])) \Emsfb\Form_Runtime::finish($this->operation_key,$response);

		if ( emsfb_is_php_function_available_efb( 'ini_set' ) ) {
			@ini_set('zlib.output_compression', 0);
			@ini_set('implicit_flush', 1);
		}
		if ( emsfb_is_php_function_available_efb( 'ignore_user_abort' ) ) {
			ignore_user_abort(true);
		}
		// set_time_limit can be disabled via disable_functions on hardened hosts;
		// calling a disabled function throws a fatal Error, so guard it.
		if (emsfb_is_php_function_available_efb('set_time_limit')) {
			@set_time_limit(300);
		}

		$environment_method = 'Unknown';
		$start_time = microtime(true);

		if (session_id()) {
			session_write_close();
		}

		if ($status_code >= 200 && $status_code < 300) {
			$json_response = array(
				'success' => true,
				'data'    => $response,
			);
		} else {
			$json_response = array(
				'success' => false,
				'data'    => $response,
			);
		}

		$output = wp_json_encode($json_response);
		$content_length = strlen($output);

		while (ob_get_level() > 0) {
			ob_end_clean();
		}

		ob_start();

		header('Content-Type: application/json; charset=utf-8');
		header('Content-Length: ' . $content_length);
		header('Connection: close');
		header('Content-Encoding: none');

		header('Cache-Control: no-cache, no-store, must-revalidate');
		header('Pragma: no-cache');
		header('Expires: 0');

		echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON body made by wp_json_encode()

		if (ob_get_level() > 0) {
			ob_end_flush();
		}

		@ob_flush();
		flush();

		if (emsfb_is_php_function_available_efb('fastcgi_finish_request')) {
			$environment_method = 'PHP-FPM (fastcgi_finish_request)';
			fastcgi_finish_request();
			$this->log_background_method($environment_method, $start_time);
			return true;
		}

		if (emsfb_is_php_function_available_efb('apache_setenv')) {
			@apache_setenv('no-gzip', '1');
		}

		if (emsfb_is_php_function_available_efb('litespeed_finish_request')) {
			$environment_method = 'LiteSpeed (litespeed_finish_request)';
			litespeed_finish_request();
			$this->log_background_method($environment_method, $start_time);
			return true;
		}

		if (ob_get_level() == 0) {
			ob_start();
		}

		echo str_repeat(' ', 4096); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- padding spaces that flush the buffer

		if (ob_get_level() > 0) {
			ob_end_flush();
		}
		flush();

		if (emsfb_is_php_function_available_efb('apache_setenv')) {
			$environment_method = 'Apache (fallback with padding)';
		} else {
			$environment_method = 'Generic (padding fallback)';
		}

		$this->log_background_method($environment_method, $start_time);
		return true;
	}

	private function log_background_method($method, $start_time) {
		$elapsed = round((microtime(true) - $start_time) * 1000, 2);
		$log_message = sprintf(
			'[EFB Background] Method: %s | Response Time: %sms | Server: %s | PHP: %s',
			$method,
			$elapsed,
			isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'Unknown',
			PHP_SAPI
		);
	}

	/** Read canonical decoded settings; never strip valid JSON escapes. */
	private function get_submission_settings_efb(&$source) {
		$source = 'object-cache';
		$settings = wp_cache_get('emsfb_settings', 'emsfb');
		$sb = class_exists('\Emsfb\Setting_Secrets');
		if (!is_array($settings) || empty($settings)) {
			$source = 'storage';
			$decoded = get_setting_Emsfb('decoded');
			$settings = (is_object($decoded) || is_array($decoded)) ? json_decode(wp_json_encode($decoded), true) : [];
			$settings = is_array($settings) ? $settings : [];
			if (!empty($settings)) {
				wp_cache_set('emsfb_settings', $sb ? \Emsfb\Setting_Secrets::seal($settings) : $settings, 'emsfb', 3600); // SEC-05
			}
		} elseif ($sb) $settings = \Emsfb\Setting_Secrets::open($settings);
		// Keep the submission gate and the mail template on the same snapshot.
		$this->setting = json_decode(wp_json_encode($settings));
		return $settings;
	}

	/** The phrases the submit handler answers with (also an administrator's edit of an entry, F14). */
	public static function submit_translation_keys_efb() {
		$translation_keys = [
			'somethingWentWrongPleaseRefresh', 'pleaseMakeSureAllFields', 'PleaseFillForm', 'bkXpM_', 'bkFlM_', 'mnvvXXX_', 'ptrnMmm_', 'ptrnMmx_', 'payment', 'error403', 'errorSiteKeyM',
			'errorCaptcha', 'captchaExpired', 'cpChallenge', 'replyTooMany', 'pleaseEnterVaildValue', 'createAcountDoneM', 'uraatn', 'incorrectUP', 'sentBy', 'newPassM', 'done', 'surveyComplatedM', 'error405', 'errorSettingNFound', 'errorMRobot',
			'clcdetls', 'vmgs', 'youRecivedNewMessage', 'WeRecivedUrM', 'thankRegistering', 'welcome', 'thankSubscribing', 'thankDonePoll', 'thankFillForm', 'trackNo', 'fernvtf', 'msgdml', 'newMessageReceived','sxnlex','snotfound','response','fform','msgSndBut','smsWPN',
			'surveyResults', 'responses', 'submitBlocked', 'enterValidDate',
			/* F01 input masks: server messages for masked fields. */
			'mskFormat_', 'mskChecksum_', 'mskRule_', 'mskIncomplete_', 'mskRange_',
			/* F11 form gate (Form_Gate::message() reads them through text_efb() too). */
			'limFullM', 'limReachedM', 'limReachedUntilM', 'schedPendingM', 'schedClosedM', 'roleDeniedM',
			/* F03 field rules (Field_Rules::message_keys()). */
			'tvUnique_', 'tvUniqueEm_', 'tvMinLen_', 'tvMaxLen_', 'tvMinWords_', 'tvMaxWords_', 'tvPattern_', 'tvDomAllow_', 'tvDomDeny_', 'tvPwMismatch_', 'tvPwWeak_',
			/* F02 one-time codes (Verification::server_keys()). */
			'vrfExpired', 'vrfRequired', 'vrfEmailMismatch', 'vrfUnavailable', 'vrfRefresh',
			/* F06 advanced date field (Calendar::message()). */
			/* F07 upload fields (Uploads::check_field() and the ownership check). */
			'maxFilesMsg', 'minFilesMsg', 'maxTotalMsg', 'fileNotOwned',
			/* F05 choices (Choices::message(), Stock): Other, minimum / maximum, capacity, ranking. */
			'otherOpt', 'otherReq', 'minSelM_', 'maxSelM_', 'soldOut', 'rnkReq',
			/* F04 numbers and calculations (Calc::check_row(), Calc::evaluate_form()). */
			'numStepM_', 'numDecM_', 'numNanM_', 'calcErr', 'mcplen', 'mxcplen', 'rngOrder',
			/* F17 name and address parts (Address_Schemes::check_row(), finish_rows()). */
			'addrInvalidX', 'addrPlaceCharsX', 'addrPlaceLongX', 'addrPostalX', 'addrSaShortOrFull', 'nmInvalidX', 'address', 'name',
			/* F09 repeater group (Repeater::validate()). */
			'repeater', 'rowN', 'rptMinRowsMsg', 'rptMaxRowsMsg', 'rptCountMismatch', 'rptRowRequired',
			'cal_err_invalid_format', 'cal_err_invalid_date', 'cal_err_calendar_not_allowed', 'cal_err_before_min', 'cal_err_after_max', 'cal_err_weekday_disabled', 'cal_err_date_disabled', 'cal_err_not_enabled', 'cal_err_holiday', 'cal_err_unavailable', 'cal_err_full', 'cal_err_range_order', 'cal_err_range_too_short', 'cal_err_range_too_long', 'cal_err_range_contains_disabled', 'cal_err_too_many_dates', 'cal_err_time_required', 'cal_err_time_out_of_range', 'cal_err_time_step', 'cal_err_time_closed_weekday', 'cal_err_age_too_young', 'cal_err_age_too_old', 'cal_err_depends_on_empty', 'cal_err_required', 'cal_nights_n', 'cal_days_n'
		];
		return $translation_keys;
	}

	/**
	 * F14: this object ready to check answers outside a submit request (an administrator's edit of an entry): the
	 * helpers, the phrases, the plan and the database, as get_form_public_efb() sets them.
	 */
	public function prepare_validation_efb($form_id) {
		global $wpdb;
		if (empty($this->db)) $this->db = $wpdb;
		$this->efbFunction = get_efbFunction();
		$this->lanText = $this->efbFunction->text_efb(self::submit_translation_keys_efb());
		$p = intval(get_option('emsfb_pro'));
		$this->pro_efb = $p == 1 || $p == 3;
		$this->id = (int) $form_id;
		$this->choices_code_efb = '';
		$this->num_code_efb = '';
		$this->field_rules_code_efb = '';
		$this->advdate_code_efb = '';
		$this->upload_code_efb = '';
		$this->unique_pending_efb = array();
		$this->upload_files_efb = array();
		return $this;
	}

	  public function get_form_public_efb($data_POST_) {
		$request_data = $data_POST_->get_json_params();
		if (!is_array($request_data)) wp_send_json_error(array('code'=>'efb_invalid_payload','m'=>__('Invalid form request.', 'easy-form-builder')),400);
		foreach (array('sid','id','page_id','url','type','name') as $field) {
			if (isset($request_data[$field]) && !is_scalar($request_data[$field])) wp_send_json_error(array('code'=>'efb_invalid_payload','m'=>__('Invalid form request.', 'easy-form-builder')),400);
		}
		$request_data += array('sid'=>'','id'=>0,'page_id'=>0,'url'=>'','type'=>'','name'=>'');
		// The page's query string, for Conditional Logic "URL parameter" rules:
		// the Referer loses it under a strict Referrer-Policy.
		$this->efb_request_query_efb = null;
		if (isset($request_data['query']) && is_scalar($request_data['query'])) {
			$request_query_efb = array();
			parse_str(substr((string) $request_data['query'], 0, 2000), $request_query_efb);
			$this->efb_request_query_efb = is_array($request_query_efb) ? $request_query_efb : array();
			$query_for_logic_efb = $this->efb_request_query_efb;
			add_filter('efb_logic_environment', function ($env) use ($query_for_logic_efb) {
				if (is_array($env)) {
					$env['query'] = $query_for_logic_efb;
				}
				return $env;
			});
		}
		$this->operation_key = '';
		$this->operation_data = is_array($request_data) ? $request_data : array();
		// F12: no verdict of an earlier request in this process.
		$this->spam_cfg_efb = null;
		if (class_exists('\\Emsfb\\Spam')) \Emsfb\Spam::reset();
		// F05: nothing of an earlier request in this process (choice refusal code, capacities to take).
		$this->choices_code_efb = '';
		$this->num_code_efb = '';
		$this->stock_rows_efb = null;
		$this->stock_form_efb = null;
		$this->stock_fid_efb = 0;
		$this->stock_taken_efb = array();

		$translation_keys = self::submit_translation_keys_efb();
		$efbFunction = get_efbFunction();

		$session_id = sanitize_text_field($request_data['sid']);
		$this->id = sanitize_text_field($request_data['id']);
		$page_id = sanitize_text_field($request_data['page_id']);
		$request_data['url'] = $url = sanitize_url($request_data['url']);

		if(empty($this->efbFunction)) {
			$this->efbFunction = $efbFunction;
		}

		$session_is_valid = $this->efbFunction->efb_code_validate_select($session_id, $this->id);
		/*
		 * Session check. A current client sends the runtime token it got from
		 * forms/session/prepare together with the sid that token was issued
		 * for, so for it the session is enforced: the token must belong to this
		 * form, carry this sid, and the session must still exist. A request
		 * without a token comes from a page cached before 4.3.1 (or a bot) and
		 * is accepted as before - rejecting it would drop real submissions from
		 * stale page caches. It is traced, so a later release can decide on
		 * enforcing the sid for those as well once caches have turned over.
		 */
		if (!empty($request_data['runtime_token']) && class_exists('\\Emsfb\\Form_Runtime')) {
			$runtime_proof = \Emsfb\Form_Runtime::verify((string) $request_data['runtime_token'], $this->id);
			if (is_wp_error($runtime_proof)) {
				wp_send_json_error(array('code' => $runtime_proof->get_error_code(), 'm' => $runtime_proof->get_error_message()), 409);
			}
			if (!$runtime_proof || (string) $runtime_proof['sid'] !== (string) $session_id || (int) $session_is_valid !== 1) {
				// A finished submission consumes its session, so a repeat of the same
				// request (a lost response, a double click) lands here. Answer it with
				// the saved result, or say the request changed, instead of "expired".
				if ($runtime_proof && (string) $runtime_proof['sid'] === (string) $session_id
					&& ($this->operation_data['type'] ?? '') === 'form') {
					$replay = \Emsfb\Form_Runtime::replay('form', $this->id, $this->operation_data);
					if (is_wp_error($replay)) {
						$replay_data = $replay->get_error_data();
						wp_send_json_error(array('code' => $replay->get_error_code(), 'm' => $replay->get_error_message()), is_array($replay_data) && isset($replay_data['status']) ? (int) $replay_data['status'] : 409);
					}
					if ($replay instanceof \WP_REST_Response) {
						wp_send_json($replay->get_data(), $replay->get_status());
					}
				}
				wp_send_json_error(array('code' => 'efb_context_expired', 'm' => __('This form has expired. Please refresh the page and send it again.', 'easy-form-builder')), 409);
			}
		} elseif ((int) $session_is_valid !== 1) {
			$this->efb_trace('submit.legacy-session-invalid', [
				'form_id' => intval($this->id),
				'type'    => isset($request_data['type']) ? sanitize_key((string) $request_data['type']) : '',
			]);
		}
		$this->lanText = $this->efbFunction->text_efb($translation_keys);
		$plugin_settings;
		$cache_plugins = get_option('emsfb_cache_plugins','0');
		// Published form pages are excluded by Cache_Compat. A visitor-supplied
		// page_id must not trigger cache purges on public requests.

		$user_id = 1;
		$admin_email_list = [];

		$plugin_settings = $this->get_submission_settings_efb($settings_source);

		$this->efb_trace('submit.settings', [
			'form_id'         => intval($this->id),
			'source'          => $settings_source,
			'settings_type'   => gettype($plugin_settings),
			'smtp_raw'        => is_array($plugin_settings) && array_key_exists('smtp', $plugin_settings) ? $plugin_settings['smtp'] : '(key missing)',
			'sending_enabled' => emsfb_is_email_sending_enabled_efb($plugin_settings),
			'emailSupporter'  => is_array($plugin_settings) && isset($plugin_settings['emailSupporter']) ? $plugin_settings['emailSupporter'] : null,
		]);

		if (isset($plugin_settings['emailSupporter'])) {
			array_push($admin_email_list, $plugin_settings['emailSupporter']);
		}
		if(emsfb_is_email_sending_enabled_efb($plugin_settings)){

						$should_send_email = true;
		}
		$is_pro = intval(get_option('emsfb_pro'));
		$is_pro = $is_pro == 1 || $is_pro == 3 ? true : false;
		$this->pro_efb = $is_pro;
		$submission_type = sanitize_text_field($request_data['type']);
		$email = get_option('admin_email');
		$redirect_url = "null";
		if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
		$this->id = intval($this->id);
		$form_db_data = $this->get_form_data_efb($this->id, array('form_structer', 'form_type'));

		if (empty($form_db_data)) {
			$msg = 'Form not found.';
			if (isset($this->lanText) && isset($this->lanText['snotfound']) && isset($this->lanText['fform'])) {
				$msg = sprintf($this->lanText['snotfound'], ucfirst($this->lanText['fform']));
			}
			$response = ['success' => false, 'm' => $msg];
			wp_send_json_success($response, 200);
		}

		$form_structure_json = isset($form_db_data) ? \emsfb_json_normalize_efb($form_db_data->form_structer) : '';
		$access_structure=\emsfb_json_decode_efb($form_structure_json,true);
		if (in_array($access_structure[0]['stateForm'] ?? false,array(true,1,'1'),true) && !is_user_logged_in()) {
			wp_send_json_error(array('code'=>'efb_login_required','m'=>__('Please log in to use this form.', 'easy-form-builder')),403);
		}
		// PAY00 readiness: a form with a payment field that cannot take the payment now (no keys for
		// the mode, gateway add-on off, plan, currency, required payer field, …) stores nothing and
		// starts nothing, whichever endpoint the browser used (the page shows the notice instead).
		if (class_exists('\\Emsfb\\Payments\\Readiness') && is_array($access_structure) && \Emsfb\Payments\Readiness::has_payment($access_structure)) {
			$pay_ready_efb = \Emsfb\Payments\Readiness::of_form($access_structure, (int) $this->id);
			if (!$pay_ready_efb['ready']) {
				wp_send_json_success(array('success' => false, 'code' => 'pay_not_ready', 'm' => \Emsfb\Payments\Readiness::visitor_text()), 200);
			}
		}
		$skip_captcha = $form_fields_array = $has_tracking_code  = $track_code = "";
		if ($submission_type==='form') {
			$replay=\Emsfb\Form_Runtime::replay('form',$this->id,$this->operation_data);
			if (is_wp_error($replay)) wp_send_json_error(array('code'=>$replay->get_error_code(),'m'=>$replay->get_error_message()),$replay->get_error_data()['status']);
			if ($replay instanceof \WP_REST_Response) wp_send_json($replay->get_data(),$replay->get_status());
		}
		/* F11: the authoritative gate (role, schedule, total cap, per-person limits), after the
		 * replay so a repeated request still gets its first answer. Every submit endpoint comes
		 * through here: forms/message/add, payments/create (before anything is stored), the
		 * offline add-on's restore and any API client. The legacy gateway follow-up (type
		 * payment with payid) completes an entry that already took its place, so it is not
		 * refused again. The places themselves are taken in insert_message_db(). */
		$this->gate_s0 = null;
		$this->gate_claims = array();
		$this->gate_cookie = '';
		$this->gate_reserved = false;
		$gate_followup_efb = $submission_type === 'payment' && !empty($request_data['payid']) && empty($this->pay_create_efb);
		if (class_exists('\\Emsfb\\Form_Gate') && is_array($access_structure) && isset($access_structure[0]) && is_array($access_structure[0])
			&& !$gate_followup_efb && !in_array($submission_type, array('logout', 'recovery'), true) && ($form_db_data->form_type ?? '') !== 'login') {
			$this->gate_fid = (int) $this->id;
			$this->gate_ctx = \Emsfb\Form_Gate::context($this->gate_fid, array('t0' => isset($runtime_proof) && is_array($runtime_proof) && isset($runtime_proof['t0']) ? (int) $runtime_proof['t0'] : null));
			$gate_err_efb = \Emsfb\Form_Gate::check($access_structure[0], $this->gate_ctx);
			if ($gate_err_efb) {
				$this->efb_trace('submit.blocked', array('form_id' => intval($this->id), 'gate' => 'form_gate', 'reason' => $gate_err_efb->get_error_code()));
				$gate_data_efb = $gate_err_efb->get_error_data();
				$gate_answer_efb = array('code' => $gate_err_efb->get_error_code(), 'm' => $gate_err_efb->get_error_message());
				if (is_array($gate_data_efb) && isset($gate_data_efb['reopen_at'])) $gate_answer_efb['reopen_at'] = (int) $gate_data_efb['reopen_at'];
				wp_send_json_error($gate_answer_efb, 403);
			}
			$this->gate_s0 = $access_structure[0];
		}
		$this->runtime_owner_efb = isset($runtime_proof) && is_array($runtime_proof) && isset($runtime_proof['owner']) ? (string) $runtime_proof['owner'] : '';
		/* F12 (1): the cheap checks (hidden field, minimum time, JavaScript), from the request and the runtime proof
		 * (its t0 is the live session's start, so a cached page is measured too). Nothing remote. A form that refuses
		 * spam (payment, register, login, or the site's "reject") stops here: payments/create and payments/quote store
		 * and start nothing. The others are decided after every check (content checks, verdict). The legacy gateway
		 * follow-up completes an entry that was already checked and paid: never checked again. */
		$spam_soft_efb = array('spam' => false, 'reasons' => array());
		if (class_exists('\\Emsfb\\Spam') && is_array($access_structure) && isset($access_structure[0]) && is_array($access_structure[0])
			&& !$gate_followup_efb && $submission_type !== 'logout') {
			$spam_pay_efb = $submission_type === 'payment' || $this->pay_create_efb !== null || $this->pay_quote_efb !== null
				|| (class_exists('\\Emsfb\\Payments\\Readiness') && \Emsfb\Payments\Readiness::has_payment($access_structure));
			$this->spam_cfg_efb = \Emsfb\Spam::cfg($access_structure[0], $plugin_settings, array('form_type' => (string) ($form_db_data->form_type ?? ''), 'payment' => $spam_pay_efb));
			$spam_soft_efb = \Emsfb\Spam::soft_checks($request_data, $access_structure[0], $plugin_settings, isset($runtime_proof) && is_array($runtime_proof) ? $runtime_proof : null, array('cfg' => $this->spam_cfg_efb));
			if ($spam_soft_efb['spam'] && $this->spam_cfg_efb['action'] === 'reject') {
				$spam_v_efb = \Emsfb\Spam::verdict(array($spam_soft_efb), array('form_id' => (int) $this->id, 'action' => 'reject', 'stage' => 'soft', 'type' => $submission_type));
				if ($spam_v_efb['spam']) $this->spam_reject_efb($spam_v_efb, $request_data);
			}
		}
		$should_send_email=false;
		$email_recipients = [];
		// The form client always posts `value` as a JSON string, but nothing
		// enforces that on the wire. A request carrying an array (a bot, a
		// mangled proxy, a hand-built call) used to reach json_decode() with a
		// non-string and throw a TypeError - an uncaught fatal, so the endpoint
		// answered HTTP 500 and wrote a stack trace to the error log for every
		// such request. Form Security & Spam Protection happens to absorb these
		// first, but it is off by default, so on a stock install this was
		// reachable by anyone.
		$raw_value = isset($request_data['value']) ? $request_data['value'] : '';

		if (is_array($raw_value)) {
			$submitted_values = $raw_value;
			$encoded = wp_json_encode($raw_value);
			$this->value = is_string($encoded) ? $encoded : '';
		} elseif (is_scalar($raw_value)) {
			// Decode as the client sent it, so a value containing a double
			// quote (which arrives JSON-escaped) no longer breaks the JSON and
			// makes the whole form look empty. The stripped form stays a
			// fallback for older/page-cached clients; $this->value keeps its
			// legacy stripped meaning for the few paths that read it directly.
			$raw_value = (string) $raw_value;
			$submitted_values = json_decode($raw_value, true);
			if (!is_array($submitted_values)) {
				$submitted_values = \emsfb_json_decode_efb($raw_value, true);
			}
			$this->value = \emsfb_json_normalize_efb($raw_value);
		} else {
			$this->value = '';
			$submitted_values = null;
		}

		// Everything downstream walks this as a list of field objects. A bare
		// scalar is still valid JSON ("12345" decodes to an int), so the decode
		// succeeding is not enough - it has to be the right shape, or the empty
		// check below is skipped and the field loop fatals instead.
		if (!is_array($submitted_values)) {
			$submitted_values = [];
		}

		// Passwords are taken as typed, before the field sanitizing below:
		// sanitize_text_field() strips "<…", "%41" and runs of spaces, so the
		// account ended up with a password other than the one the visitor chose.
		$raw_passwords_efb = $this->raw_passwords_efb($submitted_values);

		// The client seeds one placeholder row per upload field at render time and
		// posts it whether or not anything was ever attached, so a submission is
		// never literally empty on a form that has a file field. Drop those rows
		// before anything reads $submitted_values: they are not the visitor's
		// data, and treating them as data is what made an untouched optional
		// upload field answer "Please enter valid value for the ... field." and
		// hid the fact that the whole form had been left blank.
		$submitted_values = $this->strip_untouched_upload_rows_efb($submitted_values);
		// F09: a submission holds at most efb_submission_rows_cap rows (1500; repeater rows included).
		if (class_exists('\\Emsfb\\Repeater') && count($submitted_values) > \Emsfb\Repeater::caps()['submission_rows']) {
			wp_send_json_error(array('code' => 'efb_invalid_payload', 'm' => __('Invalid form request.', 'easy-form-builder')), 400);
		}

		if ( empty($submitted_values)) {

			/* Same phrase core-efb.js already shows when it catches a blank form
			 * locally (validation_before_send_efb), so the visitor sees one
			 * message for one condition whichever side notices it first. */
			$msg = 'Please complete the form.';
			if (isset($this->lanText['PleaseFillForm'])) {
				$msg = $this->lanText['PleaseFillForm'];
			}

			$response = ['success' => false, 'm' =>$msg];
			wp_send_json_success($response, 200);
		}else{

			$submitted_values = $this->dedupe_by_id_and_ob_efb($submitted_values);
		}
		$sms_notification_enabled = 0;
		$phone_numbers = [[], []];
		$has_multiple_emails = false;
		$should_send_email = false;
		if (isset($plugin_settings['sms_config']) && $plugin_settings['sms_config'] == "wpsms") {
			// Upgrade audit U6: no admin phone set (the key missing, or not a string) is no fatal error; the admin is told (Email_Monitor).
			$numbers = isset($plugin_settings['phnNo']) && is_scalar($plugin_settings['phnNo']) ? (string) $plugin_settings['phnNo'] : '';
			if (strlen($numbers) > 5) $phone_numbers[0] = explode(',', $numbers);
			$sms_notification_enabled = 1;
		}
		$sms_notification_enabled = strpos($form_structure_json, '\"smsnoti\":\"1\"') !== false || $sms_notification_enabled == 1 ? 1 : 0;
		if ($form_structure_json != '') {
			$form_fields_array = json_decode($form_structure_json, true);
			// SPLIT §4.1: a field an absent add-on draws (the map, a calc result) is shown as a notice: never required.
			if (is_array($form_fields_array) && class_exists('\\Emsfb\\Split')) $form_fields_array = \Emsfb\Split::unrequire_absent($form_fields_array);
			// F17: a Saudi address in "short address or full address" mode with a short code sent: its other parts are optional
			// (and AdnADR's "Same as", request key na_same).
			if (is_array($form_fields_array) && class_exists('\\Emsfb\\Address_Schemes') && is_array($submitted_values ?? null)) $form_fields_array = \Emsfb\Address_Schemes::prepare_form($form_fields_array, $submitted_values, $request_data);
			$form_structure_json = null;
			// F05: choices built from the site (posts, terms, users, CSV), expanded again with the same ids, so a
			// choice that is gone (deleted, made private) is not accepted and every check below sees the real list.
			// The submit reads the source itself (not the page's cached list): a post trashed meanwhile is gone.
			if (is_array($form_fields_array) && class_exists('\\Emsfb\\Choices')) $form_fields_array = \Emsfb\Choices::expand_dynamic($form_fields_array, (int) $this->id, true);
			// F10-D: fields the sender may not see (login, role) are out of the form here, before anything reads it:
			// never required or checked, and an answer sent for them (a forged request, a page cached before a login)
			// is dropped. A page in a page cache holds the view every visitor shares and says so (vis_view "public",
			// in the body or the X-EFB-Vis-View header): that only narrows what is accepted.
			if (is_array($form_fields_array) && class_exists('\\Emsfb\\Layout') && \Emsfb\Layout::has_vis($form_fields_array)) {
				$vis_public_efb = (isset($request_data['vis_view']) && $request_data['vis_view'] === 'public')
					|| (is_object($data_POST_) && method_exists($data_POST_, 'get_header') && $data_POST_->get_header('x_efb_vis_view') === 'public');
				list($form_fields_array, $submitted_values, $vis_dropped_efb) = \Emsfb\Layout::filter_submission($form_fields_array, is_array($submitted_values) ? $submitted_values : array(), null, $vis_public_efb);
				if ($vis_dropped_efb > 0 && defined('WP_DEBUG') && WP_DEBUG) error_log('Easy Form Builder: ' . (int) $vis_dropped_efb . ' answer row(s) for fields hidden from this sender were dropped (form ' . (int) $this->id . ').'); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}

			// F08: hidden fields get the server's value before anything reads the answers (Conditional Logic,
			// the field loop, notifications, webhooks): server tags rebuilt, the browser's copy ignored for them.
			$submitted_values = $this->smart_hidden_rows_efb($form_fields_array, $submitted_values, $request_data);
			// F08: hidden values alone are not an answer (the blank-form refusal above, with hidden rows sent).
			if ($this->smart_hidden_efb && !array_filter($submitted_values, function ($r) { return is_array($r) && ($r['type'] ?? '') !== 'hiddenField'; })
				&& array_filter($form_fields_array, function ($f) { return is_array($f) && isset($f['id_'], $f['type']) && !in_array($f['type'], array('hiddenField', 'step', 'option', 'r_matrix', 'html', 'heading', 'link', 'section'), true); })
				&& !in_array($submission_type, array('logout', 'recovery'), true)) {
				wp_send_json_success(['success' => false, 'm' => isset($this->lanText['PleaseFillForm']) ? $this->lanText['PleaseFillForm'] : 'Please complete the form.'], 200);
			}
			// F03 J4: "Do not accept an empty form": nothing but untouched defaults is not an answer.
			if (class_exists('\\Emsfb\\Field_Rules') && !\Emsfb\Field_Rules::form_filled($form_fields_array, $submitted_values)) wp_send_json_success(['success' => false, 'm' => \Emsfb\Field_Rules::empty_msg($form_fields_array, $this->lanText)], 200);

			// F04: Conditional Logic reads calc fields as the server computes them from the answers (not the
			// browser's rows); the stored results are computed again after the field loop (Calc::submit_rows).
			if (class_exists('\\Emsfb\\Calc') && is_array($form_fields_array) && is_array($submitted_values)) $submitted_values = \Emsfb\Calc::logic_rows($form_fields_array, $submitted_values);

			// Conditional forms have an independent normalization/required-validation
			// phase. The default result keeps ordinary forms on the legacy path.
			$_efb_logic_prepared = apply_filters(
				'efb_logic_prepare_submission',
				[
					'is_conditional' => false,
					'submitted_values' => $submitted_values,
					'logic_result' => [],
				],
				$form_fields_array,
				$submitted_values
			);

			$_efb_is_conditional_logic_active = false;
			if ( ! empty( $_efb_logic_prepared['is_conditional'] ) ) {
				$_efb_is_conditional_logic_active = true;
				$submitted_values = isset( $_efb_logic_prepared['submitted_values'] ) && is_array( $_efb_logic_prepared['submitted_values'] )
					? array_values( $_efb_logic_prepared['submitted_values'] )
					: [];
				$efb_logic_result = isset( $_efb_logic_prepared['logic_result'] ) && is_array( $_efb_logic_prepared['logic_result'] )
					? $_efb_logic_prepared['logic_result']
					: [];

				$_ignored_set = array_flip( $efb_logic_result['ignored_fields'] ?? [] );
				$_optional_set = array_flip( $efb_logic_result['optional_fields'] ?? [] );
				$_required_set = array_flip( $efb_logic_result['required_fields'] ?? [] );
				$_disabled_set = array_flip( $efb_logic_result['disabled_fields'] ?? [] );
				$_enabled_set = array_flip( $efb_logic_result['enabled_fields'] ?? [] );

				foreach ( $form_fields_array as &$_f ) {
					if ( ! isset( $_f['id_'] ) ) continue;
					$_fid = $_f['id_'];
					if ( isset( $_enabled_set[ $_fid ] ) ) $_f['disabled'] = 0;
					if ( isset( $_disabled_set[ $_fid ] ) ) $_f['disabled'] = 1;
					if ( isset( $_ignored_set[ $_fid ] ) ) {
						$_f['required'] = false;
						continue;
					}
					if ( isset( $_required_set[ $_fid ] ) ) {
						$_f['required'] = true;
					} elseif ( isset( $_optional_set[ $_fid ] ) ) {
						$_f['required'] = false;
					}
				}
				unset( $_f );
				// F10-B: a section hidden by a rule hides the fields in it (they are not required, their answers dropped).
				if ( class_exists( '\\Emsfb\\Layout' ) && ! empty( $_ignored_set ) ) {
					list( $form_fields_array, $_ignored_set ) = \Emsfb\Layout::expand_hidden_sections( $form_fields_array, $_ignored_set );
				}

				// block_submit / end_form: the server is authoritative — a matched
				// veto rule rejects the submission even if the frontend was bypassed.
				if ( ! empty( $efb_logic_result['submit_blocked'] ) ) {
					$_block_msg = '';
					if ( ! empty( $efb_logic_result['end_form']['message'] ) ) {
						$_block_msg = (string) $efb_logic_result['end_form']['message'];
					} elseif ( ! empty( $efb_logic_result['block_messages'][0]['value'] ) ) {
						$_block_msg = (string) $efb_logic_result['block_messages'][0]['value'];
					}
					if ( $_block_msg === '' ) {
						$_block_msg = isset( $this->lanText['submitBlocked'] )
							? $this->lanText['submitBlocked']
							: __( 'Submission is not allowed for the current answers.', 'easy-form-builder' );
					}
					wp_send_json_success( [ 'success' => false, 'm' => esc_html( $_block_msg ) ], 200 );
				}
			}

			// F09: the rows of repeater groups (count, rows_from, ri / rg, hidden groups, the plan), then every child as a
			// copy per row ({child}_r{ri}) in the fields and the answers: the field loop checks each row with its rules.
			$rpt_virtual_efb = array();
			$rpt_original_fields_efb = $form_fields_array;
			if (class_exists('\\Emsfb\\Repeater') && is_array($form_fields_array) && \Emsfb\Repeater::has_groups($form_fields_array)
				&& !apply_filters('efb_logic_supports_repeater_rows', false)) {
				// F09 §10.3: a rule "in the same row" (a child shown / required from another child of its group) runs in the
				// page only until the Conditional Logic add-on evaluates rules per row: the server does not refuse such a
				// child as missing (fail open); its format is still checked.
				$rpt_scoped_efb = array_flip(\Emsfb\Repeater::row_scoped_targets($form_fields_array));
				if ($rpt_scoped_efb) foreach ($form_fields_array as $rpt_i_efb => $rpt_f_efb) {
					if (is_array($rpt_f_efb) && isset($rpt_f_efb['id_']) && isset($rpt_scoped_efb[(string) $rpt_f_efb['id_']])) $form_fields_array[$rpt_i_efb]['required'] = false;
				}
			}
			if (class_exists('\\Emsfb\\Repeater') && is_array($form_fields_array) && is_array($submitted_values)) {
				$rpt_x_efb = \Emsfb\Repeater::expand($form_fields_array, $submitted_values, array(
					'ignored' => isset($_ignored_set) && is_array($_ignored_set) ? $_ignored_set : array(),
					'ignored_rows' => isset($efb_logic_result['ignored_rows']) && is_array($efb_logic_result['ignored_rows']) ? $efb_logic_result['ignored_rows'] : array(),
					'repeat_ok' => \Emsfb\Repeater::plan_ok('repeat'),
					'group_ok' => \Emsfb\Repeater::plan_ok('group'),
					'lanText' => $this->lanText,
				));
				if (!$rpt_x_efb['ok']) {
					$rpt_e_efb = $rpt_x_efb['error'];
					wp_send_json_success(array('success' => false, 'm' => $rpt_e_efb['m'], 'field_id' => $rpt_e_efb['field_id'], 'code' => $rpt_e_efb['code']), 200);
				}
				$form_fields_array = $rpt_x_efb['fields'];
				$submitted_values = $rpt_x_efb['rows'];
				$rpt_virtual_efb = $rpt_x_efb['virtual'];
				if ($rpt_x_efb['ignored']) {
					if (!isset($_ignored_set) || !is_array($_ignored_set)) $_ignored_set = array();
					foreach ($rpt_x_efb['ignored'] as $rpt_ig_efb) $_ignored_set[$rpt_ig_efb] = true;
				}
			}

			$has_multiple_emails = isset($form_fields_array[0]["email_send_type"]) ? $form_fields_array[0]["email_send_type"] : false;

			$form_type = $form_fields_array[0]['type'] ?? 'form';

			// Security: the submitted type must always match the form's stored type,
			// for every form type, before anything below dispatches on it. This used
			// to be checked only inside the block below, which is skipped entirely
			// for login/register forms - letting any submission type (including
			// "register" against a login form) reach the switch() dispatch further
			// down unchecked. logout/recovery are session actions, valid only
			// against a login/register form, never a stored form type themselves.
			$_is_session_action_efb = ($submission_type === 'logout' || $submission_type === 'recovery');
			if ($_is_session_action_efb) {
				if ($form_type !== 'login' && $form_type !== 'register') {
					$response = ['success' => false, 'm' => $this->lanText['fernvtf']];
					wp_send_json_success($response, 200);
				}
			} elseif ($submission_type !== $form_type) {
				$response = ['success' => false, 'm' => $this->lanText['fernvtf']];
				wp_send_json_success($response, 200);
			}

			if (!isset($submitted_values['logout']) && !isset($submitted_values['recovery']) && $form_type!='register' && $form_type!='login') {
				// Required-field presence check — runs for every ordinary submission,
				// with or without the conditional-logic addon, because the legacy
				// per-field validation loop below only checks the FORMAT of values
				// that were submitted; it never notices a required field that is
				// missing entirely from $submitted_values.
				$_req_check = $this->validate_required_fields_present_efb( $form_fields_array, $submitted_values, (bool) $this->efbFunction->is_efb_pro(1) );
				if ( empty( $_req_check['valid'] ) ) {
					$_missing_name = $_req_check['missing_name'] ?? '';
					$_req_msg = isset( $this->lanText['pleaseMakeSureAllFields'] )
						? $this->lanText['pleaseMakeSureAllFields']
						: 'Please fill in all required fields.';
					if ( $_missing_name !== '' && isset( $this->lanText['mnvvXXX_'] ) ) {
						$_req_msg = str_replace( '%s', '<b>' . esc_html( $_missing_name ) . '</b>', $this->lanText['mnvvXXX_'] );
					}
					// F03: the field's own required message (customRequiredMsg), as the browser shows it.
					if ( ! empty( $_req_check['missing_field'] ) && class_exists( '\Emsfb\Field_Rules' ) ) {
						foreach ( (array) $form_fields_array as $_req_f ) {
							if ( is_array( $_req_f ) && isset( $_req_f['id_'] ) && (string) $_req_f['id_'] === (string) $_req_check['missing_field'] ) {
								$_custom_req = \Emsfb\Field_Rules::required_msg( $_req_f );
								if ( $_custom_req !== null ) $_req_msg = $_custom_req;
								break;
							}
						}
					}
					$response = [ 'success' => false, 'm' => $_req_msg, 'field_id' => $_req_check['missing_field'] ?? '' ];
					// F09: a field of a repeater row: its own id and the row (row_index from 0), "%1$s in row %2$s is required."
					$rpt_at_efb = !empty($rpt_virtual_efb) ? \Emsfb\Repeater::locate($response['field_id'], $rpt_virtual_efb) : null;
					if ($rpt_at_efb) {
						$response['field_id'] = $rpt_at_efb['field_id'];
						$response['row_index'] = $rpt_at_efb['row_index'];
						$response['code'] = \Emsfb\Repeater::CODES['required'];
						if ( empty( $_custom_req ) ) $response['m'] = str_replace(array('%1$s', '%2$s'), array('<b><bdi>' . esc_html($_missing_name) . '</bdi></b>', '<b><bdi>' . esc_html(\Emsfb\Repeater::digits((string) ($rpt_at_efb['row_index'] + 1))) . '</bdi></b>'), \Emsfb\Repeater::t('rptRowRequired', $this->lanText));
					}
					wp_send_json_success( $response, 200 );
				}

				if(emsfb_is_email_sending_enabled_efb($plugin_settings)){
						$should_send_email = true;
				}
				$form_admin_email = $form_fields_array[0]['email'];
				if($should_send_email && !empty($form_admin_email)){
					$is_multipleEmail = strpos($form_admin_email, ',') !== false;
					$this->email_list_efb($email_recipients , 0 , $form_admin_email ,$is_multipleEmail);
				}
				$has_tracking_code = $form_fields_array[0]['trackingCode'] == true || $form_fields_array[0]['trackingCode'] == "true" || $form_fields_array[0]['trackingCode'] == 1 ? 1 : 0;
				if ($form_fields_array[0]['thank_you'] == "rdrct") {
					$redirect_url = $this->string_to_url($form_fields_array[0]['rePage']);
				}
				$validated_items = [];
				$is_valid = 0;
				$validated_item;
				if (isset($request_data['url']) && strlen($request_data['url']) > 5) {
					/* A prefix test let "https://example.com.evil.tld/" and
					 * "https://example.com@evil.tld/" pass as this site. The
					 * address becomes the link in the owner's email, carrying the
					 * per-ticket admin code, so compare the host itself. */
					if ($this->is_same_site_url_efb($request_data['url'])) {
						$is_valid = 1;
					}
					if ($is_valid == 1) {
						$protocol = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] != 'off') || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
					}
				}
				if ($is_valid == 0) {
					$response = ['success' => false, 'm' => $this->lanText['error403']];
					wp_send_json_success($response, 200);
				}
				$error_message = '';
				$error_field_id = '';
				$is_valid = 1;
				$form_condition = '';
				if (isset($form_fields_array[0]['booking']) && $form_fields_array[0]['booking'] == 1) $form_condition = 'booking';
				$currency = '';
				if(isset($form_fields_array[0]['currency']) && strlen($form_fields_array[0]['currency'])>1) $currency = $form_fields_array[0]['currency'];

				// F06: the context of the advdate fields of this submission (other fields' values for
				// field limits, fields hidden by Conditional Logic, the request's calendar and zone).
				$this->advdate_prepare_efb($form_fields_array, $submitted_values, isset($_ignored_set) ? $_ignored_set : array());
				// F07: who may attach a file to this submission (the upload token's session or address)
				// and which entry a legacy gateway follow-up rewrites (its own files are not "elsewhere").
				$upload_ctx_efb = array(
					'form_id' => (int) $this->id,
					'buckets' => array_values(array_unique(array_filter(array(
						\Emsfb\Upload_Guard::token_bucket((string) $session_id, ''),
						isset($runtime_proof) && is_array($runtime_proof) && isset($runtime_proof['sid']) ? \Emsfb\Upload_Guard::token_bucket((string) $runtime_proof['sid'], '') : '',
						\Emsfb\Upload_Guard::token_bucket('', $this->get_ip_address()),
					)))),
					'exclude_track' => ($submission_type === 'payment' && !empty($request_data['payid'])) ? (string) $request_data['payid'] : '',
				);
				$this->upload_files_efb = array();
				$this->upload_code_efb = '';
				$this->upload_form_row_efb = isset($form_fields_array[0]) && is_array($form_fields_array[0]) ? $form_fields_array[0] : array();
				/* F14-E: the per-field checks of every answer, the same code as before in one method that the
				 * administrator's edit of an entry reuses (Entries::update): the submit's behaviour is unchanged. */
				$vr_ctx_efb = array(
					'email_recipients' => $email_recipients,
					'sms'              => $sms_notification_enabled,
					'phone_numbers'    => $phone_numbers,
					'form_condition'   => $form_condition,
					'upload_ctx'       => $upload_ctx_efb,
					'request_data'     => $request_data,
					'raw_passwords'    => $raw_passwords_efb,
				);
				if (isset($_ignored_set)) $vr_ctx_efb['ignored'] = $_ignored_set;
				$vr_efb = $this->validate_rows_efb($form_fields_array, $submitted_values, $vr_ctx_efb);
				$is_valid = $vr_efb['is_valid'];
				$validated_items = $vr_efb['rows'];
				$error_message = $vr_efb['m'];
				$error_field_id = $vr_efb['field_id'];
				$email_recipients = $vr_efb['email_recipients'];
				$sms_notification_enabled = $vr_efb['sms'];
				$phone_numbers = $vr_efb['phone_numbers'];

				/*
				 * Redundant server-side guard (Conditional Logic addon only):
				 * even if a disabled/hidden field's value slipped through the
				 * normalization pass above (stale client data, race condition,
				 * tampered request), never let it reach the saved submission
				 * record. ignored_fields already covers hidden, rule-disabled and
				 * hidden-step fields (a read-only field is not ignored, BUG-04), so this single check is the structural
				 * source of truth for "should this value ever be persisted".
				 * Scoped strictly to conditional forms (AdnSMF active AND form
				 * has active logic_rules) — plain forms are untouched.
				 */
				if ( $_efb_is_conditional_logic_active && ! empty( $_ignored_set ) ) {
					$validated_items = array_values( array_filter( $validated_items, function ( $vi ) use ( $_ignored_set ) {
						$vid = is_array( $vi ) && isset( $vi['id_'] ) ? $vi['id_'] : null;
						return $vid === null || ! isset( $_ignored_set[ $vid ] );
					} ) );
				}

				// F05: the minimum / maximum of checkbox fields (after the loop: one row per choice), then the stored
				// value of each chosen choice (ov) from the saved form; a field hidden by Conditional Logic is not counted.
				if ($is_valid == 1 && class_exists('\\Emsfb\\Choices')) {
					$ch_err_efb = \Emsfb\Choices::count_check($form_fields_array, $validated_items, isset($_ignored_set) && is_array($_ignored_set) ? $_ignored_set : array(), $this->lanText);
					if ($ch_err_efb) {
						$is_valid = 0;
						$error_message = $ch_err_efb['m'];
						$error_field_id = $ch_err_efb['field_id'];
						$this->choices_code_efb = $ch_err_efb['code'];
					} else {
						$validated_items = \Emsfb\Choices::add_ov($validated_items, $form_fields_array);
					}
				}

				// F04: every calc field's result, computed by the server from the checked answers (a forged calc row was
				// dropped in the loop); a field hidden by Conditional Logic reads as empty; a required calc with no
				// result stops the submit at its field.
				if ($is_valid == 1 && class_exists('\\Emsfb\\Calc')) {
					$calc_res_efb = \Emsfb\Calc::submit_rows($form_fields_array, $validated_items, isset($_ignored_set) && is_array($_ignored_set) ? array_keys($_ignored_set) : array(), $this->lanText);
					if (!$calc_res_efb['ok']) {
						$is_valid = 0;
						$error_message = $calc_res_efb['m'];
						$error_field_id = $calc_res_efb['field_id'];
						$this->num_code_efb = $calc_res_efb['code'];
					} else {
						$validated_items = $calc_res_efb['rows'];
					}
				}

				// F08: {field:…} in hidden values from the checked answers; the answers for e-mails, messages and redirects.
				if ($is_valid == 1) $validated_items = $this->smart_hidden_final_efb($validated_items, $form_fields_array);

				$count = count($validated_items);
				if ($count == 0) {
					$is_valid = 0;
					if ($error_message == '') $error_message = $this->lanText['pleaseMakeSureAllFields'];
				}

				array_push($validated_items, ['type' => 'w_link', 'value' => $url, 'amount' => -1]);
				if($currency!=''){
				 	foreach ($validated_items as $key => $value) {
						if (!is_array($value) || !isset($value['type'])) continue;
						$t=strpos((string) $value['type'],'pay');
						if(gettype($t)!='boolean'){
							$validated_items[$key]['currency'] = $currency;
						}
					}
				}
				$this->id = $submission_type == "payment" ? (isset($request_data['payid']) ? sanitize_text_field($request_data['payid']) : '') : $this->id;
				$skip_captcha = $submission_type != "payment" ? ($form_fields_array[0]['captcha'] ?? '') : "";
				if ($is_valid == 0) {
					$response = ['success' => false, 'm' => $error_message, 'field_id' => $error_field_id];
					// F09: an error on a field of a repeater row names the field's own id and the row (row_index from 0).
					$rpt_at_efb = !empty($rpt_virtual_efb) && $error_field_id !== '' ? \Emsfb\Repeater::locate($error_field_id, $rpt_virtual_efb) : null;
					if ($rpt_at_efb) { $response['field_id'] = $rpt_at_efb['field_id']; $response['row_index'] = $rpt_at_efb['row_index']; $error_field_id = $rpt_at_efb['field_id']; }
					// F03: the stable code of the field rule that refused it (SitePilot contract).
					if ($this->field_rules_code_efb !== '') $response['code'] = 'efb_field_' . $this->field_rules_code_efb;
					// F06: the stable code of a date rule (calendar-engine-contract §4.3), for assistants.
					if ($this->advdate_code_efb !== '' && $error_field_id !== '') $response['code'] = 'efb_date_' . $this->advdate_code_efb;
					// F07: the stable code of an upload refusal (efb_file_max_files, _min_files, _max_total, _not_owned, _invalid).
					if ($this->upload_code_efb !== '' && $error_field_id !== '') $response['code'] = 'efb_file_' . $this->upload_code_efb;
					// F05: the stable code of a choice refusal (efb_choice_other, _min, _max, _ranking, _invalid).
					if ($this->choices_code_efb !== '' && $error_field_id !== '') $response['code'] = $this->choices_code_efb;
					// F04: the stable code of a number / calc refusal (efb_num_nan, _dec, _step, _min, _max, _order, efb_calc_required).
					if ($this->num_code_efb !== '' && $error_field_id !== '') $response['code'] = strpos($this->num_code_efb, 'efb_') === 0 ? $this->num_code_efb : 'efb_num_' . $this->num_code_efb;
					wp_send_json_success($response, 200);
				}
				// Verification gate: every field that requires a one-time code must carry a valid token
				// for exactly the value being saved, and a "type it twice" e-mail its second copy (F02 §5.6).
				// Nothing is consumed here; insert_message_db() consumes the tokens once, atomically.
				$this->verification_claims = array();
				if (class_exists('\Emsfb\Verification')) {
					$vr_efb = \Emsfb\Verification::validate_submission(array(
						'fid'            => intval($request_data['id']),
						'sid'            => (string) $session_id,
						'runtime_sid'    => isset($runtime_proof) && is_array($runtime_proof) && isset($runtime_proof['sid']) ? (string) $runtime_proof['sid'] : null,
						'fields'         => $form_fields_array,
						'items'          => $validated_items,
						'ignored'        => ($_efb_is_conditional_logic_active && !empty($_ignored_set)) ? array_keys($_ignored_set) : array(),
						'tokens'         => isset($request_data['verifications']) && is_array($request_data['verifications']) ? $request_data['verifications'] : array(),
						'email_confirms' => isset($request_data['email_confirms']) && is_array($request_data['email_confirms']) ? $request_data['email_confirms'] : array(),
						'lanText'        => $this->lanText,
					));
					if (is_wp_error($vr_efb)) {
						$vr_data_efb = $vr_efb->get_error_data();
						$this->efb_trace('submit.blocked', array('form_id' => intval($request_data['id']), 'gate' => 'verification', 'reason' => $vr_efb->get_error_code()));
						wp_send_json_success(array('success' => false, 'm' => $vr_efb->get_error_message(), 'field_id' => is_array($vr_data_efb) && isset($vr_data_efb['field_id']) ? $vr_data_efb['field_id'] : '', 'code' => $vr_efb->get_error_code()), 200);
					}
					$this->verification_claims = array_values($vr_efb);
					// The badge is set by the server only (a client-sent "verified" key never survives filter_attributes_by_type_efb()).
					foreach ($validated_items as &$vi_efb) {
						if (is_array($vi_efb) && isset($vi_efb['id_']) && isset($vr_efb[(string) $vi_efb['id_']])) $vi_efb = \Emsfb\Verification::stamp($vi_efb, $vr_efb[(string) $vi_efb['id_']]);
					}
					unset($vi_efb);
				}
				// End verification gate.
				// F09: the answers of repeater rows back under their fields' own ids, with rg (group) and ri (row);
				// the unique claims under the field's id (two rows of one entry with one value are refused there).
				if (!empty($rpt_virtual_efb)) {
					$validated_items = \Emsfb\Repeater::fold($validated_items, $rpt_virtual_efb);
					// From here on (payment, capacities, e-mails, notification / webhook rules) the stored form and the stored rows.
					$form_fields_array = $rpt_original_fields_efb;
					foreach ($this->unique_pending_efb as $rpt_uk_efb => $rpt_up_efb) {
						$rpt_at_efb = \Emsfb\Repeater::locate($rpt_up_efb['f'], $rpt_virtual_efb);
						if ($rpt_at_efb) $this->unique_pending_efb[$rpt_uk_efb]['f'] = $rpt_at_efb['field_id'];
					}
				}
				if (!empty($this->gate_s0) && class_exists('\\Emsfb\\Form_Access')) $validated_items = \Emsfb\Form_Access::entry_rows($validated_items, $this->gate_fid); // P24: access_id
				$this->value = $this->efb_encode_rows_for_storage_efb($validated_items);
				$this->gate_items = $validated_items; // F11: the normalized e-mail for lim_email
				// F05: the capacities of the chosen choices are taken in insert_message_db() (\Emsfb\Stock, atomic).
				// The form itself is never written on submit any more (it stored Conditional Logic's required /
				// disabled changes for good, before the captcha, with no lock: spec §2).
				$this->stock_rows_efb = $validated_items;
				// F09: the stored form (its options' ids); the rows carry ri, so a choice taken in three rows takes three places.
				$this->stock_form_efb = !empty($rpt_virtual_efb) ? $rpt_original_fields_efb : $form_fields_array;
				$this->stock_fid_efb = intval($request_data['id']);
				// F10-A: payments/quote stops here: every answer was checked, nothing is stored, no captcha is spent.
				if ($this->pay_quote_efb !== null) {
					$this->payment_quote_answer_efb($form_fields_array, $validated_items, $request_data);
					exit;
				}
			}elseif($form_type=='register' || $form_type=='login'){

				if($submission_type=='logout'){
					$this->efbFunction->efb_code_validate_update($session_id ,'logout' ,'logout' );
					wp_logout();
					$response = array( 'success' => true , 'm' =>'logout');
					wp_send_json_success($response,200);
					return;
				}
				if($submission_type=='recovery'){
					/* F12b D1: a password recovery request (it sends an e-mail) is limited per address (5 an hour) and,
					 * when the login form has a CAPTCHA that gets its token while sending (v3, v2 invisible, an add-on
					 * that checks on submit), checked like the login. A visible widget is not on the recovery view, so
					 * it is not asked for there (the hidden field still is). Nothing is sent when refused. */
					$rc_gate_efb = $this->recovery_gate_efb(is_array($access_structure) && isset($access_structure[0]) ? $access_structure[0] : array(), $plugin_settings, $request_data);
					if ($rc_gate_efb !== null) {
						wp_send_json_success(array('success' => false, 'm' => $rc_gate_efb['m'], 'code' => $rc_gate_efb['code']), 200);
						return;
					}
					// Try to get email from original raw data or numeric array
					$raw_recovery_data = json_decode($this->value, true);
					$email = null;

					// First try associative key (original format)
					if (isset($raw_recovery_data['email'])) {
						$email = sanitize_email($raw_recovery_data['email']);
					}
					// Fallback to numeric array (after dedupe)
					elseif (isset($submitted_values[0])) {
						$email = sanitize_email($submitted_values[0]);
					}


					// PUB-03: in the visitor's language (the phrase of invalidEmail), not a fixed English sentence.
					$response = ['success' => false, 'm' => esc_html__('Invalid Email address', 'easy-form-builder')];
					if ($email!==null && is_email($email)) {

						$state= get_user_by( 'email', $email);

						$texts = ['imvpwsy'];
						$lanTextReg =$this->efbFunction->text_efb($texts);
						if(is_object($state)){
							$userid =(int) $state->data->ID;
							$username = $state->data->user_login;

							// Prepare recovery data - returns array with url and username
							$recovery_data = $this->fun_get_content_email_register_recovery_efb($userid, $username, $email, $this->id, 'recovery', $page_id);
							$recovery_url = $recovery_data['url'];

							$subject = esc_html__("Password recovery", 'easy-form-builder') . " [" . get_bloginfo('name') . "]";

							// Use the plugin's centralized email sender with the full recovery URL
							$pro = $this->efbFunction->is_efb_pro(1);
							$sent = $this->efbFunction->send_email_state_new(
								$email,
								$subject,
								$username,
								$pro,
								'recovery',
								$recovery_url,
								$plugin_settings
							);

							$this->efbFunction->efb_code_validate_update($session_id, 'recovery', 'recovery');
						}

						$response = array( 'success' => true, 'm' => $lanTextReg['imvpwsy']);
					}
					wp_send_json_success($response,200);

				}

			} else if ($form_structure_json == '') {
				$m = "Error 404";
				$response = ['success' => false, 'm' => $m];
				wp_send_json_success($response, 200);
			}

				$captcha_verification_result = "null";
				$form_admin_email = $plugin_settings['emailSupporter'] ?? null;

					if(emsfb_is_email_sending_enabled_efb($plugin_settings)){

						$should_send_email = true;
					}

					if($should_send_email && !empty($form_admin_email)){
							$this->email_list_efb($email_recipients, 0, $form_admin_email, true);
					}

					if(isset($plugin_settings['femail']) && is_email($plugin_settings['femail'])){
						$email_recipients[2] = $plugin_settings['femail'];
					}

					$this->efb_trace('submit.gate', [
						'form_id'            => intval($this->id),
						'submission_type'    => $submission_type,
						'should_send_email'  => $should_send_email,
						'reason'             => $should_send_email
							? 'switch on'
							: 'settings->smtp is off - no notification email will be sent',
						'form_admin_email'   => $form_admin_email,
						'recipients_so_far'  => $email_recipients,
					]);

				$response = isset($request_data['valid']) && is_scalar($request_data['valid']) ? sanitize_text_field($request_data['valid']) : null;
				/* F12 (3) / F12b: the form's CAPTCHA, a hard gate (the visitor tries again). The provider is the one the
				 * form really uses (Registry::effective_for(): its own captcha_provider, else the site's; an add-on that
				 * is off, a plan below it or missing keys fall back to the site's Google mode, else to the forced soft
				 * checks, which already ran) — decided from the stored form and the settings, never from the request.
				 * Registry::verify() asks the service (a POST, 8 s, no remote IP; a network error or an answer that is
				 * not JSON fails closed) and checks hostname, action, age and replay. v3: a score under the threshold is
				 * low_score (spam / block) or, with rc3_fallback, efb_captcha_challenge (nothing stored; the page shows
				 * the v2 checkbox in the same box and sends its token with captcha_kind v2).
				 * D1: register and login forms (and a password recovery request) are checked too (captcha_login). */
				$captcha_on_efb = is_array($form_fields_array) && isset($form_fields_array[0]) && is_array($form_fields_array[0]) && \Emsfb\Captcha::form_on($form_fields_array[0]);
				$captcha_d1_efb = $captcha_on_efb && in_array($form_type, array('register', 'login'), true) && in_array($submission_type, array('register', 'login', 'recovery'), true)
					&& class_exists('\\Emsfb\\Spam') && \Emsfb\Spam::setting('captcha_login', $plugin_settings) === '1';
				$captcha_need_efb = $captcha_on_efb && (($skip_captcha && !in_array($submission_type, array('logout', 'recovery'), true)) || $captcha_d1_efb);
				$cp_eff_efb = $captcha_need_efb && class_exists('\\Emsfb\\Captcha\\Registry') ? \Emsfb\Captcha\Registry::effective_for($form_fields_array[0], $plugin_settings) : null;
				if ($captcha_need_efb && $cp_eff_efb && $cp_eff_efb['provider'] !== null) {
					$captcha_check_efb = \Emsfb\Spam::verify_captcha((string) $response, 'form', array(
						'form'       => $form_fields_array[0],
						'settings'   => $plugin_settings,
						'request_id' => isset($request_data['request_id']) && is_string($request_data['request_id']) ? $request_data['request_id'] : '',
						// F02 phase 2: the pass of this session's code request stands for the widget (efb_captcha_pre_verify).
						'form_id'    => intval($request_data['id'] ?? 0),
						'sid'        => isset($session_id) ? (string) $session_id : '',
						'kind'       => isset($request_data['captcha_kind']) && $request_data['captcha_kind'] === 'v2' ? 'v2' : '',
						// A spam answer must not create an account: register / login refuse a low score (D1).
						'low_score'  => $captcha_d1_efb || \Emsfb\Captcha::low_action($plugin_settings) === 'block' ? 'block' : 'soft',
					));
					if (!empty($captcha_check_efb['ok'])) {
						$captcha_verification_result = (object) array('success' => true);
						if (!empty($captcha_check_efb['spam'])) $spam_soft_efb = array('spam' => true, 'reasons' => array_merge($spam_soft_efb['reasons'], array('low_score')));
					} else {
						$this->efb_trace('submit.blocked', [
							'form_id' => intval($this->id),
							'gate'    => 'captcha_' . $captcha_check_efb['provider'],
							'codes'   => $captcha_check_efb['code'],
							'reason'  => 'The CAPTCHA service did not confirm the token; the submission stops here, so no email is ever attempted.',
						]);
						$captcha_code_efb = $captcha_check_efb['code'] !== '' ? $captcha_check_efb['code'] : 'failed';
						wp_send_json_success(['success' => false, 'm' => \Emsfb\Spam::captcha_message($captcha_code_efb, $form_fields_array[0], is_array($this->lanText) ? $this->lanText : array()), 'code' => 'efb_captcha_' . $captcha_code_efb], 200);
						die();
					}
				} elseif ($captcha_need_efb) {
					// No service can check this form now (F12b §5): the hidden field and the minimum time were forced on
					// for it (Spam::cfg) and already passed; a login form is never locked out (D1).
					$captcha_verification_result = (object) array('success' => true);
					$this->efb_trace('submit.gate', array('form_id' => intval($this->id), 'gate' => 'captcha_fallback_soft', 'reason' => 'no CAPTCHA service is usable for this form now (' . (string) ($cp_eff_efb['why'] ?? '') . ')'));
				}
				$shield_should_block = apply_filters('efb_submit_bot_decision', false, [
					'setting' => is_array($plugin_settings) ? $plugin_settings : [],
					'form' => (is_array($form_fields_array) && isset($form_fields_array[0]) && is_array($form_fields_array[0])) ? $form_fields_array[0] : [],
					'ip' => $this->get_ip_address(),
					'efbFunction' => $this->efbFunction,
				]);
				if ($shield_should_block === true) {
					$this->efb_trace('submit.blocked', [
						'form_id' => intval($this->id),
						'gate'    => 'human_shield',
						'reason'  => 'efb_submit_bot_decision vetoed the submission; nothing is saved and no email is sent.',
						// F13: never the full address in a log (anonymized, or '' when the form stores none).
						'ip'      => \Emsfb\Privacy::log_ip($this->get_ip_address(), intval($this->id)),
					]);
					$response = ['success' => false, 'm' => $this->lanText['errorMRobot']];
					wp_send_json_success($response, 200);
					return;
				}

				if ($submission_type == "logout" || $submission_type == "recovery") {
					$skip_captcha = true;
					if($submission_type!="recovery") $should_send_email=false;
				}
				if ( ($submission_type != "logout" && $submission_type != "recovery") && $skip_captcha && ($captcha_verification_result == "null" || $captcha_verification_result->success != true)) {

					$this->efb_trace('submit.blocked', [
						'form_id' => intval($this->id),
						'gate'    => 'recaptcha_verification',
						'reason'  => 'Google siteverify did not return success; the submission stops here, so no email is ever attempted.',
						'siteverify_result' => $captcha_verification_result,
					]);
					$response = ['success' => false, 'm' => $this->lanText['errorCaptcha']];
					wp_send_json_success($response, 200);
					die();
				} else if (!$skip_captcha || ($skip_captcha &&  isset($captcha_verification_result->success) && $captcha_verification_result->success == true)) {
					if (empty($request_data['value']) || empty($request_data['name']) || empty($request_data['id'])) {
						$this->efb_trace('submit.blocked', [
							'form_id' => intval($this->id),
							'gate'    => 'incomplete_payload',
							'reason'  => 'One of value/name/id is empty in the request body; the submission is rejected before saving or sending.',
							'has_value' => !empty($request_data['value']),
							'has_name'  => !empty($request_data['name']),
							'has_id'    => !empty($request_data['id']),
						]);
						$response = ['success' => false, "m" => $this->lanText['pleaseEnterVaildValue']];
						wp_send_json_success($response, 200);
						die();
					}
					$this->name = sanitize_text_field($request_data['name']);
					$this->id = sanitize_text_field($request_data['id']);
					if ($should_send_email) {
						/* Read the visitor's address from the validated rows, once. The
						 * raw request may hold a second row for the same field (another
						 * id_ob) that the validator never looked at, and its value was
						 * split on commas into any number of recipients. */
						$user_email_address = '';
						// Login, register, logout and recovery skip the field checks that make $validated_items.
						foreach ((isset($validated_items) && is_array($validated_items) ? $validated_items : array()) as $item) {
							if (is_array($item) && isset($item['id_'], $item['value'], $form_fields_array[0]['email_to'])
								&& is_string($item['value']) && $item['id_'] == $form_fields_array[0]['email_to']) {
								$candidate_efb = sanitize_email($item['value']);
								if ($candidate_efb !== '' && is_email($candidate_efb)) $user_email_address = $candidate_efb;
								break;
							}
						}

						$this->email_list_efb($email_recipients, 1, $user_email_address, true);

						/* index 0 = admin recipients, index 1 = the person who filled
						   the form. An empty index 1 almost always means the form's
						   "email_to" points at a field id that is not in the payload. */
						$this->efb_trace('submit.recipients', [
							'form_id'         => intval($this->id),
							'email_to_field'  => $form_fields_array[0]['email_to'] ?? null,
							'user_email'      => $user_email_address,
							'admin_recipients'=> $email_recipients[0] ?? [],
							'user_recipients' => $email_recipients[1] ?? [],
							'from_override'   => $email_recipients[2] ?? null,
						]);
					} else {
						$this->efb_trace('submit.skipped', [
							'form_id' => intval($this->id),
							'reason'  => 'should_send_email is false at dispatch time',
						]);
					}
					// F13: the address as this form may store it (as is, anonymized or ''),
					// decided from the stored form and the site setting, never from the request.
					$this->ip = \Emsfb\Privacy::store_ip($this->get_ip_address(), $this->id);
					$style_trackingCode = "date_en_mix";
					if (is_object($this->setting) && isset($this->setting->trackCodeStyle)) {
							$style_trackingCode = $this->setting->trackCodeStyle;
					}

					/* F12 (5, 6): WordPress' disallowed words and Akismet on the stored answers (a field hidden by
					 * Conditional Logic is not in them), only now that every other check passed; then the verdict
					 * (filter efb_spam_verdict). "reject" stores nothing (errorMRobot); "spam" stores the answer in
					 * F14's spam status, sends nothing and reserves nothing, and answers the sender as usual. */
					if (class_exists('\\Emsfb\\Spam') && $this->spam_cfg_efb !== null && in_array($submission_type, array('form', 'payment'), true) && !$gate_followup_efb) {
						$spam_content_efb = \Emsfb\Spam::content_checks(is_array($validated_items) ? $validated_items : array(), is_array($form_fields_array) ? $form_fields_array : array(), array(
							'cfg' => $this->spam_cfg_efb, 'form_id' => intval($this->id), 'ip' => $this->get_ip_address(), 'url' => $url,
							'hp' => isset($request_data['efb_hp']) && is_scalar($request_data['efb_hp']) ? (string) $request_data['efb_hp'] : '',
						));
						$spam_v_efb = \Emsfb\Spam::verdict(array($spam_soft_efb, $spam_content_efb), array('form_id' => intval($this->id), 'action' => $this->spam_cfg_efb['action'], 'stage' => 'final', 'type' => $submission_type, 'form' => is_array($form_fields_array) && isset($form_fields_array[0]) ? $form_fields_array[0] : array()));
						if ($spam_v_efb['spam']) {
							if ($spam_v_efb['action'] === 'reject' || $submission_type !== 'form') $this->spam_reject_efb($spam_v_efb, $request_data);
							\Emsfb\Spam::mark($spam_v_efb['reasons']);
							$this->efb_trace('submit.spam', array('form_id' => intval($this->id), 'reasons' => \Emsfb\Spam::reasons()));
						}
					}
					$is_spam_efb = class_exists('\\Emsfb\\Spam') && \Emsfb\Spam::is_spam();
					/* Owner rule (Conditional Logic forward jump): every gateway field of the form is on a step the
					 * visitor's answers jumped over (the add-on's skipped_fields, computed here from the answers): no
					 * payment is taken; the entry is stored as an ordinary one. payments/create for such a field is refused. */
					if ($submission_type === 'payment' && !empty($efb_logic_result['skipped_fields'])) {
						$pay_skip_efb = array_flip(array_map('strval', (array) $efb_logic_result['skipped_fields']));
						$gw_efb = array_filter($form_fields_array, function ($f) { return is_array($f) && isset($f['id_'], $f['type']) && is_string($f['type']) && (in_array(strtolower($f['type']), array('stripe', 'paypal', 'persiapay', 'zarinpal'), true) || (class_exists('\\Emsfb\\Payments\\Readiness') && \Emsfb\Payments\Readiness::is_payment_type($f['type']))); });
						if ($gw_efb && !array_diff_key(array_flip(array_map(function ($f) { return (string) $f['id_']; }, $gw_efb)), $pay_skip_efb)) {
							if ($this->pay_create_efb !== null) wp_send_json_success(array('success' => false, 'code' => 'pay_field_skipped', 'm' => esc_html($this->lanText['pleaseEnterVaildValue'] ?? 'Please enter valid values')), 200);
							$submission_type = 'form';
						}
					}

					switch ($submission_type) {
						case "form":
							$track_code = $this->store_entry_efb($form_fields_array, $style_trackingCode);
							// F13: without a stored entry there is no response page to link to.
							$entry_link_efb = (class_exists('\\Emsfb\\Privacy') && \Emsfb\Privacy::nostore($this->id, $form_fields_array)) ? '' : $url;
							$nonce_token = wp_create_nonce($track_code);
							// F12: a spam answer's visit is "spam", not "send" (not counted as sent in the statistics).
							if ($is_spam_efb) $this->efbFunction->efb_code_validate_update($session_id, 'spam', $track_code);
							else $this->efbFunction->efb_code_validate_update($session_id, 'send', $track_code);
							// F08: the answers, the request and the confirmation code for messages, e-mails and the redirect.
							$this->smart_finish_ctx_efb($form_fields_array, $validated_items, $track_code);
							$response = ['success' => true, 'ID' => $request_data['id'], 'track' => $track_code, 'nonce' => $nonce_token];
							$st_msg_efb = $this->smart_message_values_efb($form_fields_array);
							if ($st_msg_efb) $response['st'] = $st_msg_efb;
							if ($redirect_url != "null") {
								$response = ['success' => true, 'm' => $this->smart_url_efb($redirect_url)];
							}
							$conditional_confirmation = $this->get_conditional_confirmation_result($form_fields_array, $submitted_values);
							if (is_array($conditional_confirmation)) {
								if ($conditional_confirmation['action'] === 'redirect' && !empty($conditional_confirmation['url'])) {
									$response = ['success' => true, 'm' => $conditional_confirmation['url'], 'conditional_redirect' => true];
								} elseif ($conditional_confirmation['action'] === 'message' && !empty($conditional_confirmation['message'])) {
									$response = ['success' => true, 'ID' => $request_data['id'], 'track' => $track_code, 'nonce' => $nonce_token];
									if ($st_msg_efb) $response['st'] = $st_msg_efb;
									$response['conditional_message'] = $conditional_confirmation['message'];
									/* Full display payload (message + optional done/icon/color overrides)
									   for the done screen; conditional_message stays for back-compat. */
									$response['conditional_confirmation'] = $conditional_confirmation;
								}
							}

							$this->efb_send_json_and_continue($response, 200);
							// F12: a spam answer is stored and answered like any other; no e-mail, SMS, Telegram, webhook or Sheets.
							if ($is_spam_efb) exit;
							/* The rows that were stored, not the raw request: webhooks,
							 * Telegram and Sheets received script tags and rows for fields
							 * the form does not have, while the saved entry was clean. */
							$integration_rows = array_values(array_filter($validated_items, function ($row) {
								return !is_array($row) || ($row['type'] ?? '') !== 'w_link';
							}));
							$this->efb_intgrate_with_3rd_party_services_efb($track_code, $integration_rows, $form_fields_array);

							if (isset($form_fields_array[0]['smsnoti']) && $form_fields_array[0]['smsnoti'] == 1) {
								$smsSendResult = $this->send_optional_sms_efb($this->id, $phone_numbers, $url, 'fform', 'wpsms', $track_code);
								if($smsSendResult !== true) {
									// The entry and success response already exist. An optional
									// SMS failure must not abort the remaining email notifications.
									$this->efb_trace('submit.sms-failed', [
										'form_id' => intval($this->id),
										'track' => $track_code,
										'reason' => 'SMS was not sent; continuing email notifications',
									]);
								}
							}
							if ($should_send_email) {

								$has_active_email_rules = isset($form_fields_array[0]['notification_rules'])
									&& is_array($form_fields_array[0]['notification_rules'])
									&& count($this->efb_conditional_sorted_rules($form_fields_array[0]['notification_rules'])) > 0;

								$state_email_user = $has_tracking_code == 1 ? 'notiToUserFormFilled_TrackingCode' : 'notiToUserFormFilled';
								$msg_content = 'null';
								if ($this->efb_email_noti_type_efb($form_fields_array) == 'msg') {
									$msg_content = $this->email_get_content_efb($validated_items, $track_code);
									$msg_content = str_replace("\"", "'", $msg_content);
								}
								/* The stored rows, as the payment path already does: the raw
								 * request also carries rows for fields the form does not have,
								 * browser-chosen types and a page link of its own choosing. */
								$status_email = $this->email_status_efb($form_fields_array,$validated_items,$track_code);
								$state_of_email = ['newMessage',$state_email_user,$status_email['type'],$status_email['visitor_type']];

								// A matching email notification rule replaces the standard admin
								// notification: admin recipients are dropped so only rule
								// recipients get notified; the user email (index 1) still goes out.
								// When rules exist but none matches this submission, dropping the
								// admin email left the entry with no notification to anyone, so
								// the standard admin notification goes out instead.
								$matched_email_rules = $has_active_email_rules
									? $this->process_conditional_notification_rules($form_fields_array, $submitted_values, $track_code, $is_pro, $entry_link_efb, $status_email)
									: 0;

								if ($matched_email_rules > 0) {
									$email_recipients[0] = [];
									$this->efb_email_debug_log('admin-email-suppressed', [
										'track' => $track_code,
										'form_id' => intval($this->id),
										'reason' => 'notification_rule_matched',
										'matched_rules' => $matched_email_rules,
									]);
								} else {
									$this->email_list_efb($email_recipients, 0, $form_admin_email, true);
									if ($has_active_email_rules) {
										$this->efb_email_debug_log('admin-email-fallback', [
											'track' => $track_code,
											'form_id' => intval($this->id),
											'reason' => 'no_notification_rule_matched',
										]);
									}
								}

								/* Last checkpoint before the mailer runs. If the trace shows
								   this line but no wp_mail.args after it, the send was stopped
								   inside send_email_Emsfb_ (empty recipient slot, or an
								   email_key/template guard) rather than by the transport. */
								$this->efb_trace('submit.dispatch', [
									'form_id'          => intval($this->id),
									'track'            => $track_code,
									'admin_recipients' => $email_recipients[0] ?? [],
									'user_recipients'  => $email_recipients[1] ?? [],
									'from_override'    => $email_recipients[2] ?? null,
									'states'           => $state_of_email,
									'has_active_email_rules' => $has_active_email_rules,
								]);

								$this->send_email_Emsfb_( $email_recipients,$track_code ,$is_pro,$state_of_email,$entry_link_efb,$status_email['content'], $status_email['subject'] );

								$this->efb_trace('submit.dispatch-done', [
									'form_id' => intval($this->id),
									'track'   => $track_code,
									'note'    => 'send_email_Emsfb_ returned. Check the wp_mail.args / phpmailer.init / wp_mail.failed lines above for the transport result.',
								]);
							}

						exit;
					break;
					case "payment":
							// PAY00: payments/create of a framework gateway. Every row passed the checks
							// above; the entry is stored as "pending payment" and the payment is started.
							if ($this->pay_create_efb !== null) {
								$this->payment_framework_create_efb($form_fields_array, $validated_items, $request_data, $session_id, $url, $style_trackingCode);
								exit;
							}
							// SPLIT §5.3: a Stripe / PayPal / PersiaPay field whose add-on is absent, off or too old: refused
							// before the payment reference is read (pay_not_ready); no entry is stored.
							$legacy_block_efb = $this->legacy_gateway_blocked_efb($form_fields_array);
							if ($legacy_block_efb !== '') {
								wp_send_json_success(array('success' => false, 'code' => 'pay_not_ready', 'gateway' => $legacy_block_efb,
									'm' => class_exists('\\Emsfb\\Payments\\Readiness') ? \Emsfb\Payments\Readiness::visitor_text() : esc_html__('Online payment for this form is not available right now. Please try again later or contact the site.', 'easy-form-builder')), 200);
								die();
							}
							$id = isset($request_data['payid']) ? sanitize_text_field($request_data['payid']) : '';
							$table_name_ = $this->db->prefix . "emsfb_msg_";
							$currentDateTime = gmdate('Y-m-d H'); // UTC, as date() is under WordPress
							$payment_gateway = isset($request_data['payment']) ? sanitize_text_field($request_data['payment']) : 'stripe';
							if ($payment_gateway == "paypal") {
								// error_log('[EFB][PayPal][SUBMIT] Final payment submit received: payid=' . ($id ?: '(empty)') . ', form_id=' . (isset($request_data['id']) ? sanitize_text_field($request_data['id']) : '(empty)') . ', submitted_count=' . (is_array($submitted_values) ? count($submitted_values) : 0));
							}
							/* No payment reference: the visitor pressed Submit without paying
							 * (the ZarinPal client sends payment "persiaPay", so the old
							 * "zarinPal" test never ran and the visitor got "Error Code /
							 * Payment Form"). Say what to do instead. */
							if (strlen($id) < 7) {
								$response = array('success' => false, 'm' => esc_html__('Your payment has not been completed. Please pay before sending the form.', 'easy-form-builder'));
								wp_send_json_success($response, 200);
							}
							$sql = $this->db->prepare(
								"SELECT content, form_id FROM `$table_name_` WHERE track = %s AND read_ = %d",
								$id,
								2
							);

							$value = $this->db->get_results($sql);
							$payment_track_id = $id;
							if ($payment_gateway == "paypal") {
								// error_log('[EFB][PayPal][SUBMIT] Initial payment row lookup: found=' . ($value != null ? 'yes' : 'no') . ', track=' . ($payment_track_id ?: '(empty)'));
							}
							if ($value != null) {
								$saved_payment_content = \emsfb_json_decode_efb($value[0]->content, true);
								/* A Stripe one-time order is stored only once Stripe says it was
								 * paid: card/add's row alone let a page that skipped the card
								 * step (or faked "paid" in the console) file an order marked
								 * active and mail its amount to the owner. Decided by the saved
								 * card/add row, not by the request's gateway parameter. */
								// SPLIT §5.2: each gateway add-on answers for its own saved row (efb_legacy_payment_state);
								// a saved row no add-on can check counts as unpaid (fail closed).
								$stripe_state = $this->legacy_payment_state_efb($saved_payment_content, 'stripe');
								if ($stripe_state === 'unpaid') {
									$response = array('success' => false, 'm' => esc_html__('Your payment has not been completed. Please pay before sending the form.', 'easy-form-builder'));
									wp_send_json_success($response, 200);
									die();
								}
								$paypal_state = $this->legacy_payment_state_efb($saved_payment_content, 'paypal');
								if ($paypal_state === 'unpaid') {
									$response = array('success' => false, 'm' => esc_html__('Your payment has not been completed. Please pay before sending the form.', 'easy-form-builder'));
									wp_send_json_success($response, 200);
									die();
								}
								if (($stripe_state === 'unverified' || $paypal_state === 'unverified') && is_array($saved_payment_content)) {
									// Stripe unreachable: kept, as when the confirmation fails after
									// the charge, but marked pending; the background check settles it.
									foreach ($saved_payment_content as $k => $row) {
										if (is_array($row) && ($row['type'] ?? '') === 'payment') $saved_payment_content[$k]['status'] = 'pending';
									}
								}
								$submitted_values = $submitted_values;
								$filtered = array_filter($submitted_values, function ($item) use ($saved_payment_content) {
									return is_array($item) && (!isset($item['type']) || !is_string($item['type']) || strpos($item['type'], 'pay') === false);
								});
								$amount = array_reduce($saved_payment_content, function ($carry, $item) {
									return $carry + ($item['price'] ?? 0);
								}, 0);
								if ($payment_gateway == "persiaPay") {
									// SPLIT §5.2: the ZarinPal verification lives in the PersiaPay add-on (efb_legacy_payment_verify).
									$result = apply_filters('efb_legacy_payment_verify', null, $payment_gateway, $request_data, $amount, array('track' => $id, 'table' => $table_name_, 'settings' => is_array($plugin_settings) ? $plugin_settings : (array) $plugin_settings, 'rows' => $saved_payment_content));
									if (!is_array($result)) {
										$m_lv_efb = is_wp_error($result) ? $result->get_error_message() : (class_exists('\\Emsfb\\Payments\\Readiness') ? \Emsfb\Payments\Readiness::visitor_text() : esc_html__('Online payment for this form is not available right now. Please try again later or contact the site.', 'easy-form-builder'));
										wp_send_json_success(array('success' => false, 'm' => $m_lv_efb, 'code' => is_wp_error($result) ? 'pay_verify_failed' : 'pay_not_ready'), 200);
										die();
									}
								}
								$form_id = $value[0]->form_id;
								$table_name = $this->db->prefix . "emsfb_form";
								$form_structure_json = $this->db->get_results(
									$this->db->prepare(
										"SELECT form_structer, form_type FROM `$table_name` WHERE form_id = %d",
										$form_id
									)
								);
								$form_structure_json = isset($form_structure_json[0]->form_structer) ? \emsfb_json_decode_efb($form_structure_json[0]->form_structer, true) : '';
								if ($form_structure_json == '') {
									$response = array('success' => false, 'm' => esc_html__('Form not found.', 'easy-form-builder') . ' E406'); // PUB-03
									wp_send_json_success($response, 200);
									die();
								}
								if ($form_structure_json[0]['thank_you'] == "rdrct") {
									$redirect_url = $this->string_to_url($form_structure_json[0]['rePage']);
								}
								/* PAY-OUT step 3: the visitor's other answers are the rows the submit's own checks just validated
								 * (the field loop, F03, Conditional Logic, smart tags, repeater rows); the priced rows and the payment
								 * are the ones saved when the payment was created ($saved_payment_content). */
								$validated_items = array_values(array_filter((array) $validated_items, function ($item) {
									return is_array($item) && (!isset($item['type']) || !is_string($item['type']) || strpos($item['type'], 'pay') === false);
								}));
								// P24: the follow-up skips the gate (the place was taken), so the unlocked identity is added here.
								if (class_exists('\\Emsfb\\Form_Access')) $validated_items = \Emsfb\Form_Access::entry_rows($validated_items, (int) $form_id);
								if ($payment_gateway == "persiaPay") $validated_items[] = $result;
								if ($payment_gateway == "paypal") {
									// error_log('[EFB][PayPal][SUBMIT] Merge data: saved_payment_count=' . (is_array($saved_payment_content) ? count($saved_payment_content) : 0) . ', filtered_submit_count=' . (is_array($filtered) ? count($filtered) : 0) . ', validated_count=' . (is_array($validated_items) ? count($validated_items) : 0));
								}
								$this->efb_trace('payment.merge', [
									'form_id'                => intval($form_id),
									'track'                  => $payment_track_id,
									'gateway'                => $payment_gateway,
									'submitted_rows'         => $this->efb_trace_rows($submitted_values),
									'non_pay_rows'           => $this->efb_trace_rows($filtered),
									'saved_payment_rows'     => $this->efb_trace_rows($saved_payment_content),
									'validated_rows'         => $this->efb_trace_rows($validated_items),
								]);
								$filtered = array_unique(array_merge($validated_items, $saved_payment_content), SORT_REGULAR);
								$filtered[] = array('type' => 'w_link', 'id_' => 'w_link', 'id' => 'w_link', 'value' => $url, 'amount' => -1);
								/* What the notification email must describe is the record that
								 * was just stored, not the leftovers of the final request.
								 * $validated_items holds only the non-payment fields the
								 * visitor re-sent at submit time - every payment row (chosen
								 * options, amount, gateway, transaction id, date) lives in
								 * $saved_payment_content and is merged in here. Passing
								 * $validated_items instead left the "message content" modes
								 * with no payment details at all, and with nothing whatsoever
								 * on a form built only from payment fields. */
								$email_content_rows = array_values($filtered);
								$this->value = sanitize_text_field(json_encode($filtered, JSON_UNESCAPED_UNICODE));
								$this->id = isset($request_data['payid']) ? sanitize_text_field($request_data['payid']) : '';
								// F03: the legacy gateways store the answers on the paid entry: its unique values are claimed for it.
								if (!empty($this->unique_pending_efb)) {
									$pay_msg_efb = (int) $this->db->get_var($this->db->prepare("SELECT msg_id FROM `$table_name_` WHERE track = %s ORDER BY msg_id DESC LIMIT 1", $this->id));
									$this->unique_claim_efb($pay_msg_efb > 0 ? $pay_msg_efb : null);
								}
								// F02: the legacy gateways store the answers on the paid entry: the verified values are the ones
								// stored (with the server's badge) and the codes are used once, for that entry.
								if (!empty($this->verification_claims)) {
									$vr_by_field_efb = array();
									foreach ($this->verification_claims as $vc_efb) $vr_by_field_efb[(string) $vc_efb['field_id']] = $vc_efb;
									foreach ($filtered as $fk_efb => $fr_efb) {
										if (is_array($fr_efb) && isset($fr_efb['id_']) && isset($vr_by_field_efb[(string) $fr_efb['id_']])) {
											$filtered[$fk_efb]['value'] = $vr_by_field_efb[(string) $fr_efb['id_']]['value'];
											$filtered[$fk_efb] = \Emsfb\Verification::stamp($filtered[$fk_efb], $vr_by_field_efb[(string) $fr_efb['id_']]);
										}
									}
									$this->value = sanitize_text_field(json_encode($filtered, JSON_UNESCAPED_UNICODE));
									$this->verification_consume_efb();
									$pay_msg_vr_efb = (int) $this->db->get_var($this->db->prepare("SELECT msg_id FROM `$table_name_` WHERE track = %s ORDER BY msg_id DESC LIMIT 1", $this->id));
									$this->verification_after_insert_efb($pay_msg_vr_efb);
								}
								$db_update_result = $this->update_message_db();
								if ($payment_gateway == "paypal") {
									// error_log('[EFB][PayPal][SUBMIT] update_message_db result=' . var_export($db_update_result, true) . ', track=' . $this->id . ', final_count=' . count($filtered));
								}
							} else {
								/* A reference with no open payment row: already used for an
								 * entry, or never created. The visitor may have paid, so tell
								 * them not to pay twice and to keep their payment code. */
								$response = array('success' => false, 'm' => esc_html__('We could not find an open payment for this form. If you have already paid, please do not pay again: contact the site owner with your payment receipt.', 'easy-form-builder'));
								wp_send_json_success($response, 200);
							}
							$m = "Error 500";

							$response = $db_update_result == 1 ? array('success' => true, 'ID' => $request_data['id'], 'track' => $this->id, 'nonce' => wp_create_nonce($this->id)) : array('success' => false, 'm' => $m);
							$this->efbFunction->efb_code_validate_update($session_id, 'pay', $payment_track_id);
							// F08: messages, e-mails and the redirect of the paid entry from its stored answers.
							if (is_array($form_structure_json)) $this->smart_finish_ctx_efb($form_structure_json, $filtered, $this->id);
							if ($db_update_result == 1 && is_array($form_structure_json) && ($st_pay_efb = $this->smart_message_values_efb($form_structure_json))) $response['st'] = $st_pay_efb;
							if ($redirect_url != "null" && $db_update_result == 1) {
								$response = array('success' => true, 'm' => $this->smart_url_efb($redirect_url));
							}

							$this->efb_send_json_and_continue($response, 200);
							// $this->id was reassigned to the payment track code for update_message_db(),
							// so the integration context must be rebuilt from the real form id — otherwise
							// intval(track) produces a bogus form_id and every 3rd-party sync (Google Sheet,
							// Telegram, webhooks) silently skips the submission. Pass compatible values and stored payment
							// data separately so integrations can opt into gateway, amount, and intent details.
							$this->id = $form_id;
							$compatible_submitted_values = array_values(array_unique(array_filter($validated_items, function ($item) {
								if (!is_array($item)) return false;
								$type = isset($item['type']) ? (string) $item['type'] : '';
								$id_ = isset($item['id_']) ? (string) $item['id_'] : '';
								$id = isset($item['id']) ? (string) $item['id'] : '';
								return $type !== 'payment' && $id_ !== 'payment' && $id !== 'payment' && $type !== 'w_link' && $id_ !== 'w_link' && $id !== 'w_link';
							}), SORT_REGULAR));
							$this->efb_intgrate_with_3rd_party_services_efb(
								$payment_track_id,
								$compatible_submitted_values,
								$form_fields_array,
								'payment',
								[
									'enriched_submitted_values' => array_values($filtered),
								]
							);

							if ($should_send_email) {
								$state_email_user = $has_tracking_code==1 ? 'notiToUserFormFilled_TrackingCode' : 'notiToUserFormFilled';
								$status_email = $this->email_status_efb($form_fields_array,$email_content_rows,$payment_track_id);
								$state_of_email = ['newMessage',$state_email_user,$status_email['type'],$status_email['visitor_type']];
								$this->efb_trace('payment.email', [
									'form_id'          => intval($form_id),
									'track'            => $payment_track_id,
									'noti_type'        => $form_fields_array[0]['email_noti_type'] ?? null,
									'content_rows'     => $this->efb_trace_rows($email_content_rows),
									'states'           => $state_of_email,
									'admin_recipients' => $email_recipients[0] ?? [],
									'user_recipients'  => $email_recipients[1] ?? [],
									'content_len'      => is_string($status_email['content']) ? strlen($status_email['content']) : gettype($status_email['content']),
									'content_preview'  => is_string($status_email['content']) ? mb_substr(trim(self::strip_tags_efb($status_email['content'])), 0, 300) : '',
								]);
								$this->send_email_Emsfb_( $email_recipients,$payment_track_id ,$is_pro,$state_of_email,$url,$status_email['content'],$status_email['subject'] );
							}

							if (isset($form_fields_array[0]['smsnoti']) && $form_fields_array[0]['smsnoti'] == 1) {
								$smsSendResult = $this->send_optional_sms_efb($form_id, $phone_numbers, $url, 'fform', 'wpsms',$payment_track_id);
								if($smsSendResult !== true) {
								}
							}
							exit;
								break;
					case "register":
								$username = '';
								$password = '';
								$email = 'null';
								foreach ($submitted_values as &$rv) {
									if (isset($rv['id_'])) {
										switch ($rv['id_']) {
											case 'passwordRegisterEFB':
												$password = $rv['value'];
												$rv['value'] = str_repeat('*', strlen($rv['value']));
												break;
											case 'usernameRegisterEFB':
												$username = $rv['value'];
												break;
											case 'emailRegisterEFB':
												$email = self::normalize_email_input_efb($rv['value']);
												break;
										}
									}
								}
								if (isset($raw_passwords_efb['passwordRegisterEFB'])) {
									$password = $raw_passwords_efb['passwordRegisterEFB'];
								}
								$r = $this->new_user_validate_efb($username, $email, $password);
								if (is_string($r)) {
									$response = ['success' => false, 'm' => $r];
									wp_send_json_success($response, 200);
								}

								$creds = [
									'user_login' => $username,
									// Slashed, as wp-login.php compares the slashed $_POST['pwd']:
									// a password with ' " or \ must hash the same way here.
									'user_pass' => wp_slash($password),
									'user_email' => $email,
									'role' => '',
									'rich_editing' => 'false',
									'user_registered' => wp_date('Y-m-d H:i:s')

								];
								$state = wp_insert_user($creds);
								$response;
								$m = $this->lanText['createAcountDoneM'];
								if (is_wp_error($state)) {
									foreach ($state->errors as $key => $value) {
										$m = $value[0];
									}
									$response = ['success' => false, 'm' => $m];
								} else {
									if ($should_send_email && $email != "null") {
										// Signs in after the verification link (block_unverified_login_efb()).
										update_user_meta($state, 'efb_pending_verification', 1);
									} else {
										/* No verification mail can go out (e-mail is off for this
										 * site or form), so the link would never arrive and the
										 * account stayed without a role for good. */
										$new_user = get_user_by('id', $state);
										if ($new_user) $new_user->set_role('subscriber');
										$m = $this->lanText['uraatn']; // "activated, you can now log in", not "you will receive an email"
									}

									if ($email != "null") {

										$this->ip = \Emsfb\Privacy::store_ip($this->get_ip_address(), $this->id);
										/* $this->value still held the request exactly as sent: register
										 * forms skip the per-field validator, so the stored entry kept
										 * the plaintext password and any extra rows or attributes the
										 * browser chose to add. Store only the form's own fields,
										 * sanitized, never a password. */
										$this->value = $this->efb_encode_rows_for_storage_efb(
											$this->sanitize_account_form_rows_efb($submitted_values, $form_fields_array, $url)
										);
										$track_code = $this->insert_message_db(0, false, $style_trackingCode);
										$to = $email;

										$this->email_list_efb($email_recipients, 1, $email, true);

										// Prepare registration verification data
										$register_data = $this->fun_get_content_email_register_recovery_efb($state, $username, $email, $this->id, 'register', $page_id);
										$verification_url = $register_data['url'];

										$state_of_email = ['newUser', 'register'];
										$this->efbFunction->efb_code_validate_update($session_id, 'register', $track_code);
									}
									$response = ['success' => true, 'm' => $m];
									if(!is_wp_error($state) && isset($form_fields_array[0]['rePage']) && isset($form_fields_array[0]['thank_you'] ) && $form_fields_array[0]['thank_you'] == "rdrct"){
										$redirect_url = $this->string_to_url($form_fields_array[0]['rePage']);
										$response['redirect_url'] = $redirect_url;
									}
								}

								$this->efb_send_json_and_continue($response, 200);

								if (!is_wp_error($state) && $email != "null" && isset($track_code)) {
									$this->efb_intgrate_with_3rd_party_services_efb($track_code, $submitted_values, $form_fields_array, 'register');

									if ($should_send_email) {
										$msg_sub = isset($form_fields_array[0]['email_sub']) && $form_fields_array[0]['email_sub'] != '' ? $form_fields_array[0]['email_sub'] : 'null';
										// Pass username for email content and verification_url for the button link
										$this->send_email_Emsfb_($email_recipients, $username, $is_pro, $state_of_email, $verification_url, 'null', $msg_sub);
									}

									if (isset($form_fields_array[0]['smsnoti']) && $form_fields_array[0]['smsnoti'] == 1) {
										$smsSendResult = $this->send_optional_sms_efb($this->id, $phone_numbers, $url, 'fform', 'wpsms', $track_code);
										if($smsSendResult !== true) {
										}
									}
								}
								exit;
								break;
						case "login":

									$username = '';
									$password = '';

									foreach ($submitted_values as $value) {
										if (isset($value['id_']) && isset($value['value'])) {
											switch ($value['id_']) {
												case 'emaillogin':
													$username = self::normalize_email_input_efb($value['value']);
													break;
												case 'passwordlogin':
													$password = $value['value'];
													break;
											}
										}
									}
									if (isset($raw_passwords_efb['passwordlogin'])) {
										$password = $raw_passwords_efb['passwordlogin'];
									}
									$creds = [
										'user_login' => $username,
										// Slashed like wp-login.php's $_POST['pwd'], see the register case.
										'user_password' => wp_slash($password),
										'remember' => true
									];
									$user = wp_signon($creds, false);
									if(is_array($form_fields_array) && isset($form_fields_array[0]['rePage']) && isset($form_fields_array[0]['thank_you'] ) && $form_fields_array[0]['thank_you'] == "rdrct"){
										$redirect_url = $this->string_to_url($form_fields_array[0]['rePage']);
									}
									if (isset($user->ID)) {
										$userID = $user->ID;
										do_action('wp_login', $creds['user_login'], $user);
										wp_set_current_user($user->ID);
										wp_set_auth_cookie($user->ID, true, false);
										$send = [
											'state' => true,
											'display_name' => $user->data->display_name,
											'user_email' => $user->data->user_email,
											'user_login' => $user->data->user_login,
											'user_nicename' => $user->data->user_nicename,
											'user_registered' => $user->data->user_registered,
											'user_image' => get_avatar_url($user->data->ID),
											'redirect_url' => $redirect_url
										];
										$response = ['success' => true, 'm' => $send];
										$this->efbFunction->efb_code_validate_update($session_id, 'login', 'login');

										$this->efb_send_json_and_continue($response, 200);
										$this->efb_intgrate_with_3rd_party_services_efb('login', $submitted_values, $form_fields_array, 'login');

										if (isset($form_fields_array[0]['smsnoti']) && $form_fields_array[0]['smsnoti'] == 1) {
											$smsSendResult = $this->send_optional_sms_efb($this->id, $phone_numbers, $url, 'fform', 'wpsms', '');
											if($smsSendResult !== true) {
											}
										}
										exit;
									} else {

										/* Wrong credentials keep the one generic message (it does not
										 * reveal whether the username exists). Any other refusal - a
										 * lockout from Limit Login Attempts, a 2FA or captcha step, a
										 * pending verification - shows its own message: calling a
										 * lockout "wrong password" made visitors retry and stay locked. */
										$login_error_code = is_wp_error($user) ? (string) $user->get_error_code() : '';
										/* An allowlist, not a denylist: only refusals that do not depend on
										 * the account (IP lockouts, rate limits) and EFB's own pending
										 * verification are shown as they are. Anything else - an unknown
										 * plugin's "account disabled", a 2FA step that only appears after a
										 * correct password - could tell a stranger that an account exists. */
										$login_passthrough = (array) apply_filters('efb_login_error_passthrough_codes', array('efb_pending_verification', 'too_many_retries', 'lockout', 'locked_out', 'ip_blocked', 'ip_blacklisted', 'loginizer_lockout', 'wfls_captcha_blocked', 'aiowps_login_lockout', 'login_lockout'));
										$login_error_text = ($login_error_code !== '' && in_array($login_error_code, $login_passthrough, true)) ? trim(wp_strip_all_tags($user->get_error_message())) : '';
										$send = [
											'state' => false,
											'pro' => $is_pro,
											'error' => $login_error_text !== '' ? $login_error_text : $this->lanText['incorrectUP']
										];
										$response = ['success' => true, 'm' => $send];
										wp_send_json_success($response, 200);
									}
							break;

						case "subscribe":
									$track_code=	$this->store_entry_efb($form_fields_array, $style_trackingCode);
									// F13: without a stored entry there is no response page to link to.
									$entry_link_efb = (class_exists('\\Emsfb\\Privacy') && \Emsfb\Privacy::nostore($this->id, $form_fields_array)) ? '' : $url;
									$response = array( 'success' => true , 'm' =>$this->lanText['done']);
									$this->smart_finish_ctx_efb($form_fields_array, $validated_items, $track_code);
									if($redirect_url!="null"){$response = array( 'success' => true  ,'m'=>$this->smart_url_efb($redirect_url)); }
									$this->efbFunction->efb_code_validate_update($session_id ,'nwltr' ,'nwltr' );

									$this->efb_send_json_and_continue($response, 200);
									$this->efb_intgrate_with_3rd_party_services_efb($track_code, $submitted_values, $form_fields_array, 'subscribe');

									if($should_send_email){
										$status_email = $this->email_status_efb($form_fields_array,$validated_items,$track_code);
										$state_of_email = ['newMessage','subscribe',$status_email['type'],$status_email['visitor_type']];
										$this->send_email_Emsfb_( $email_recipients,$track_code ,$is_pro,$state_of_email,$entry_link_efb,$status_email['content'],$status_email['subject'] );
									}
									exit;
							break;
						case "survey":

									$track_code=	$this->insert_message_db(0,false,$style_trackingCode);
									$response = array( 'success' => true , 'm' =>$this->lanText['surveyComplatedM']);
									$this->smart_finish_ctx_efb($form_fields_array, $validated_items, $track_code);
									if($redirect_url!="null"){$response = array( 'success' => true  ,'m'=>$this->smart_url_efb($redirect_url)); }

									$survey_chart_type = isset($form_fields_array[0]['survey_chart_type']) ? $form_fields_array[0]['survey_chart_type'] : 'none';
									$survey_results = [];
									if ($survey_chart_type !== 'none') {
										$survey_results = $this->efb_get_survey_results_data($this->id, $form_fields_array);

										if (!empty($survey_results)) {
											$response['survey_chart_type'] = $survey_chart_type;
											$response['survey_results'] = $survey_results;
											$response['survey_labels'] = [
												'title' => $this->lanText['surveyResults'] ?? 'Survey Results',
												'responses' => $this->lanText['responses'] ?? 'Responses'
											];
										}
									}
									$this->efbFunction->efb_code_validate_update($session_id ,'poll' ,'poll' );
									$this->efb_send_json_and_continue($response, 200);
									$this->efb_intgrate_with_3rd_party_services_efb($track_code, $submitted_values, $form_fields_array, 'survey');

									if($should_send_email){
										$status_email = $this->email_status_efb($form_fields_array,$validated_items,$track_code);
										$state_of_email = ['newMessage',"survey",$status_email['type'],$status_email['visitor_type']];
										$this->send_email_Emsfb_( $email_recipients,$track_code ,$is_pro,$state_of_email,$url,$status_email['content'],$status_email['subject'] );
									}

									if(isset($form_fields_array[0]['smsnoti']) && $form_fields_array[0]['smsnoti']==1 ) {
										$smsSendResult = $this->send_optional_sms_efb($this->id, $phone_numbers,$url,'fform' ,'wpsms' ,$track_code);
										if($smsSendResult !== true) {
										}
									}
									exit;
							break;
						default:
								$response = array( 'success' => false  ,'m'=>$this->lanText['somethingWentWrongPleaseRefresh']);
								wp_send_json_success($response, 200);
							break;
					}
				}

		}else{
			$response = array( 'success' => false , "m"=>$this->lanText['errorSettingNFound']);
			wp_send_json_success($response, 200);
		}
	  }
	/**
	 * Per-IP throttle for tracking-code lookups.
	 *
	 * Tracking codes are the only secret protecting a submission's data, so an
	 * unthrottled lookup endpoint allows enumeration. Two windows are enforced:
	 *   - a short burst cap on total lookups, and
	 *   - a stricter cap on "code not found" results, which is what enumeration
	 *     produces almost exclusively (legitimate users use a real code, so they
	 *     virtually never hit the failure cap).
	 * Returns false when the current request must be rejected.
	 */
	private function efb_track_lookup_allowed() {
		$ip = $this->get_ip_address();
		if ( empty( $ip ) ) {
			return true; // never lock out when the IP cannot be determined
		}
		$hash = md5( $ip );

		// 1) Hard block if this IP recently produced too many not-found lookups.
		//    This is the primary enumeration defense; legitimate users use a real
		//    code and virtually never reach it.
		$fail_max = (int) apply_filters( 'efb_track_fail_max', 25 );
		if ( ( (int) get_transient( 'efb_trk_f_' . $hash ) ) >= $fail_max ) {
			return false;
		}

		// 2) DoS backstop: a fixed-window cap on total lookups (incl. successes).
		//    Deliberately kept ABOVE the failure cap so it never pre-empts (and
		//    thus never starves) the failure counter above, and generous enough
		//    that a human re-checking their conversation is never throttled. A
		//    per-window time bucket gives a clean fixed window (no sliding TTL).
		$burst_max    = (int) apply_filters( 'efb_track_burst_max', 40 );
		$burst_window = (int) apply_filters( 'efb_track_burst_window', 30 );
		$burst_window = $burst_window > 0 ? $burst_window : 30;
		$bucket       = (int) floor( time() / $burst_window );
		$burst_key    = 'efb_trk_b_' . $hash . '_' . $bucket;
		$burst        = (int) get_transient( $burst_key );
		if ( $burst >= $burst_max ) {
			return false;
		}
		set_transient( $burst_key, $burst + 1, $burst_window + 5 );
		return true;
	}

	/**
	 * Records a not-found tracking-code lookup for the current IP. Uses a sliding
	 * window so an actively-enumerating IP stays blocked as long as it keeps
	 * probing. Successful lookups never call this, so legitimate users are unaffected.
	 */
	private function efb_track_register_failure() {
		$ip = $this->get_ip_address();
		if ( empty( $ip ) ) {
			return;
		}
		$hash        = md5( $ip );
		$fail_window = (int) apply_filters( 'efb_track_fail_window', 15 * MINUTE_IN_SECONDS );
		$fails       = (int) get_transient( 'efb_trk_f_' . $hash );
		set_transient( 'efb_trk_f_' . $hash, $fails + 1, $fail_window );
	}

	/*
	 * A Response Box is not a form field.  It deliberately accepts every safe
	 * file type, but only while the caller is working on an existing ticket.
	 * The helpers below establish that ticket scope once and reuse it for the
	 * upload and the final reply save.
	 */
	private function response_upload_token_key_efb($token) {
		return 'emsfb_response_upload_' . hash('sha256', (string) $token);
	}

	private function issue_response_upload_token_efb($message_id, $track) {
		$token = wp_generate_password(48, false, false);
		$record = array(
			'message_id' => absint($message_id),
			'track_hash' => hash('sha256', (string) $track),
			'ip_hash'    => hash('sha256', $this->get_ip_address()),
		);
		if (!set_transient($this->response_upload_token_key_efb($token), $record, 30 * MINUTE_IN_SECONDS)) {
			\Emsfb\Request_Health::record('upload',503,'server','ticket_token_storage_failed');
			return '';
		}
		return $token;
	}

	/** F12b follow-up: the end of a guest's reply pass after the last reply (0: no pass in play). */
	private $reply_pass_until_efb = 0;

	private function user_can_manage_response_box_efb() {
		return is_user_logged_in()
			&& (current_user_can('manage_options') || current_user_can('Emsfb'));
	}

	private function response_ticket_track_efb($message_id) {
		$message_id = absint($message_id);
		if ($message_id < 1) return '';
		if (empty($this->db)) {
			global $wpdb;
			$this->db = $wpdb;
		}
		$table_name = $this->db->prefix . 'emsfb_msg_';
		return (string) $this->db->get_var(
			$this->db->prepare("SELECT track FROM `$table_name` WHERE msg_id = %d LIMIT 1", $message_id)
		);
	}

	/**
	 * Resolve a response-box upload to a real message. Dashboard users are
	 * authorised by their WordPress capability; public users must present the
	 * short-lived token issued only after looking up this exact tracking code.
	 *
	 * @return array|false Message id and canonical track, or false when denied.
	 */
	private function resolve_response_upload_scope_efb($message_id, $track, $token = '') {
		$message_id = absint($message_id);
		$track = sanitize_text_field((string) $track);
		if ($message_id < 1 || $track === '') return false;

		$stored_track = $this->response_ticket_track_efb($message_id);
		if ($stored_track === '' || !hash_equals($stored_track, $track)) return false;

		if (!$this->user_can_manage_response_box_efb()) {
			$token = (string) $token;
			$record = $token === '' ? false : get_transient($this->response_upload_token_key_efb($token));
			if (!is_array($record)
				|| !isset($record['message_id'], $record['track_hash'], $record['ip_hash'])
				|| (int) $record['message_id'] !== $message_id
				|| !hash_equals((string) $record['track_hash'], hash('sha256', $stored_track))
				|| !hash_equals((string) $record['ip_hash'], hash('sha256', $this->get_ip_address()))) {
				return false;
			}
		}

		return array('message_id' => $message_id, 'track' => $stored_track);
	}

	private function response_attachments_are_reserved_efb($message, $message_id, $track) {
		if (!class_exists('\\Emsfb\\Upload_Guard')) return array();
		$urls = \Emsfb\Upload_Guard::response_attachment_urls($message);
		if ($urls === false) return false;
		foreach ($urls as $url) {
			if (!\Emsfb\Upload_Guard::response_attachment_is_reserved($url, $message_id, $track)) {
				return false;
			}
		}
		return $urls;
	}

	/**
	 * Server-side check of the reCAPTCHA on the confirmation-code finder.
	 *
	 * Enforced exactly when the page renders the widget: a site key is set and
	 * "Enable Google reCAPTCHA in the response box" (scaptcha) is on. Returns
	 * true when the lookup may go ahead, 'config' when the widget is shown but
	 * no secret key is saved (fails closed, as form submissions do), or
	 * 'failed' when the token is missing or Google does not confirm it.
	 *
	 * @param array|object|null $setting Decoded plugin settings.
	 * @param string            $token   The g-recaptcha-response from the page.
	 * @return true|string
	 */
	/** F12b D3: the gate of a guest's reply: null = go on, else ['code', 'm']. */
	/**
	 * F12b D3 + follow-up (owner decision 2026-11-15): the gate of a reply that is not staff's. null = go on, else
	 * ['code', 'm', 'retry_after'?]. The hidden field; the visitor limits (per tracking code: reply_rl_track in 10 minutes,
	 * default 5; per address: reply_rl_ip in an hour, default 20, 0 = Off; filter efb_reply_rate_limits); then, for a
	 * guest when "CAPTCHA in the response box" is on, the site's CAPTCHA once: the pass lasts reply_pass_min minutes
	 * (default 30), renews with each reply (sliding) and is bound to the tracking code and the visitor's session (the
	 * runtime owner), never the IP. The signed-in owner of the entry ($owner) is not asked for a CAPTCHA.
	 */
	private function reply_gate_efb($data, $setting, $track, $ip, $owner = false) {
		$this->reply_pass_until_efb = 0;
		$hp = isset($data['efb_hp']) ? $data['efb_hp'] : null;
		if ($hp !== null && (!is_scalar($hp) || trim((string) $hp) !== '')) {
			$this->efb_trace('submit.blocked', array('gate' => 'reply_honeypot', 'reason' => 'the hidden field of the reply box was filled'));
			return array('code' => 'efb_spam_honeypot', 'm' => $this->lanText['errorMRobot'] ?? 'Your message was not sent.');
		}
		$sp = class_exists('\\Emsfb\\Spam');
		$tr_lim = $sp ? (int) \Emsfb\Spam::setting('reply_rl_track', $setting) : 5;
		$ip_lim = $sp ? (int) \Emsfb\Spam::setting('reply_rl_ip', $setting) : 20;
		$lim = apply_filters('efb_reply_rate_limits', array('track' => array(600, $tr_lim), 'ip' => array(3600, $ip_lim)));
		if (class_exists('\\Emsfb\\Rate_Limit') && \Emsfb\Rate_Limit::ready() && is_array($lim)) {
			foreach (array('track' => array('rplt', (string) $track), 'ip' => array('rply', (string) $ip)) as $k => $sc) {
				if (!isset($lim[$k][0], $lim[$k][1]) || (int) $lim[$k][1] <= 0) continue; // 0 = Off
				$win = max(60, (int) $lim[$k][0]);
				if (\Emsfb\Rate_Limit::hit($sc[0], \Emsfb\Rate_Limit::hash($sc[0], $sc[1]), $win, (int) $lim[$k][1])) continue;
				$retry = max(1, $win - (\Emsfb\Rate_Limit::time() % $win));
				$this->efb_trace('submit.blocked', array('gate' => 'reply_rate_' . $k, 'reason' => 'too many replies', 'retry_after' => $retry));
				return array('code' => 'efb_reply_rate', 'retry_after' => $retry, 'm' => $this->lanText['replyTooMany'] ?? 'Too many replies. Please wait a few minutes.');
			}
		}
		if ($owner) return null;
		$on = is_object($setting) ? !empty($setting->scaptcha) : (is_array($setting) && !empty($setting['scaptcha']));
		if (!$on || !class_exists('\\Emsfb\\Captcha\\Registry')) return null;
		$eff = \Emsfb\Captcha\Registry::effective_for(array('captcha' => 1), $setting);
		if ($eff['provider'] === null) return null; // no box on the page either (no keys): the limits above stay
		$proof = \Emsfb\Form_Runtime::verify(isset($data['runtime_token']) && is_string($data['runtime_token']) ? $data['runtime_token'] : '', 0);
		$sess = is_array($proof) && isset($proof['owner']) ? (string) $proof['owner'] : '';
		$pass = $sess !== '' ? 'efb_rpcp_' . substr(hash('sha256', $sess . '|' . $track), 0, 40) : '';
		$min = $sp ? (int) \Emsfb\Spam::setting('reply_pass_min', $setting) : 30;
		if ($pass === '' || !get_transient($pass)) {
			$chk = \Emsfb\Spam::verify_captcha(isset($data['valid']) && is_scalar($data['valid']) ? (string) $data['valid'] : '', 'reply', array(
				'settings' => $setting, 'provider' => $eff['id'], 'low_score' => 'block',
				'request_id' => isset($data['request_id']) && is_string($data['request_id']) ? $data['request_id'] : '',
			));
			if (empty($chk['ok'])) {
				$this->efb_trace('submit.blocked', array('gate' => 'captcha_' . $chk['provider'], 'codes' => $chk['code'], 'reason' => 'reply without a valid CAPTCHA token'));
				return array('code' => 'efb_captcha_' . ($chk['code'] !== '' ? $chk['code'] : 'failed'), 'm' => $chk['code'] === 'expired' && !empty($this->lanText['captchaExpired']) ? $this->lanText['captchaExpired'] : ($this->lanText['errorCaptcha'] ?? 'Please complete the security check.'));
			}
		}
		// Solved now or within the pass: the pass (re)starts — a sliding window, renewed by every reply.
		if ($pass !== '') {
			set_transient($pass, 1, $min * MINUTE_IN_SECONDS);
			$this->reply_pass_until_efb = time() + $min * MINUTE_IN_SECONDS;
		}
		return null;
	}

	/** F12b follow-up: who replies — 'staff' (answers entries in the admin), 'owner' (the signed-in sender), else 'guest'. */
	private function reply_actor_efb($msg_id, $track) {
		if ($this->user_can_manage_response_box_efb()) return 'staff';
		if (!is_user_logged_in()) return 'guest';
		if (empty($this->db)) { global $wpdb; $this->db = $wpdb; }
		$t = $this->db->prefix . 'emsfb_msg_';
		$was = method_exists($this->db, 'suppress_errors') ? $this->db->suppress_errors(true) : null;
		$uid = (int) $this->db->get_var($this->db->prepare("SELECT uid FROM `$t` WHERE msg_id = %d AND track = %s LIMIT 1", (int) $msg_id, (string) $track)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		if ($was !== null) $this->db->suppress_errors($was);
		return $uid > 0 && $uid === (int) get_current_user_id() ? 'owner' : 'guest';
	}

	/** F12b D1: the gate of a password recovery request: null = go on, else ['code', 'm']. */
	private function recovery_gate_efb($s0, $settings, $request_data) {
		if (class_exists('\\Emsfb\\Rate_Limit') && \Emsfb\Rate_Limit::ready()) {
			$ip_efb = \Emsfb\Rate_Limit::hash('rcv', (string) $this->get_ip_address());
			if (!\Emsfb\Rate_Limit::hit('rcvr', $ip_efb, 3600, (int) apply_filters('efb_recovery_rate_limit', 5))) {
				return array('code' => 'efb_recovery_rate', 'm' => isset($this->lanText['replyTooMany']) ? $this->lanText['replyTooMany'] : 'Too many requests. Please wait a few minutes.');
			}
		}
		if (!class_exists('\\Emsfb\\Captcha\\Registry') || !\Emsfb\Captcha::form_on($s0) || \Emsfb\Spam::setting('captcha_login', $settings) !== '1') return null;
		$eff = \Emsfb\Captcha\Registry::effective_for($s0, $settings);
		if ($eff['provider'] === null || $eff['provider']->kind() === 'widget') return null;
		$chk = \Emsfb\Spam::verify_captcha(isset($request_data['valid']) && is_scalar($request_data['valid']) ? (string) $request_data['valid'] : '', 'login', array(
			'form' => $s0, 'settings' => $settings, 'provider' => $eff['id'], 'low_score' => 'block',
			'request_id' => isset($request_data['request_id']) && is_string($request_data['request_id']) ? $request_data['request_id'] : '',
		));
		if (!empty($chk['ok'])) return null;
		$this->efb_trace('submit.blocked', array('form_id' => intval($this->id), 'gate' => 'captcha_' . $chk['provider'], 'codes' => $chk['code'], 'reason' => 'recovery request without a valid CAPTCHA token'));
		return array('code' => 'efb_captcha_' . ($chk['code'] !== '' ? $chk['code'] : 'failed'), 'm' => \Emsfb\Spam::captcha_message($chk['code'], $s0, is_array($this->lanText) ? $this->lanText : array()));
	}

	private function verify_tracker_captcha_efb($setting, $token) {
		$get = function ($key) use ($setting) {
			if (is_array($setting)) return $setting[$key] ?? null;
			if (is_object($setting)) return $setting->$key ?? null;
			return null;
		};
		$site_key = $get('siteKey');
		$enabled  = $get('scaptcha');
		/* F12b / P20: the site's effective CAPTCHA (any provider; the site's Google mode or none when its add-on is
		 * gone) through the public check, context "tracker". No usable provider: no box on the page, not enforced. */
		if (class_exists('\\Emsfb\\Captcha\\Registry') && class_exists('\\Emsfb\\Spam')) {
			if ($enabled != true) return true;
			$eff = \Emsfb\Captcha\Registry::effective_for(array('captcha' => 1), $setting);
			if ($eff['provider'] === null) return true;
			$check = \Emsfb\Spam::verify_captcha($token, 'tracker', array('provider' => $eff['id'], 'settings' => $setting));
			return !empty($check['ok']) ? true : 'failed';
		}
		if (!is_string($site_key) || $site_key === '' || $enabled != true) return true;

		$secret = $get('secretKey');
		if (!is_string($secret) || strlen($secret) <= 5) return 'config';

		$token = is_string($token) ? trim($token) : '';
		if (strlen($token) < 20) return 'failed';

		/* Same request as the form submission check (secret + response, no
		 * remoteip: behind a proxy REMOTE_ADDR is not the visitor). */
		$verify = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', array(
			'timeout' => 10,
			'body'    => array('secret' => $secret, 'response' => $token),
		));
		if (is_wp_error($verify)) return 'failed';
		$result = json_decode((string) wp_remote_retrieve_body($verify), true);
		return (is_array($result) && isset($result['success']) && $result['success'] === true) ? true : 'failed';
	}

	  public function get_track_public_api($data_POST_) {

		$data_POST = $data_POST_->get_json_params();
		$this->efbFunction = get_efbFunction();
		$text_ = ['spprt','sxnlex','error403','errorMRobot','enterVValue','guest','cCodeNFound','errorSiteKeyM'];
		$lanText= $this->efbFunction->text_efb($text_);

		// Throttle tracking-code lookups per IP to make enumeration of
		// submission tracking codes impractical (security review, item 1).
		if ( ! $this->efb_track_lookup_allowed() ) {
			$response = array(
				'success' => false,
				'm'       => esc_html__( 'Too many attempts. Please wait a few minutes and try again.', 'easy-form-builder' ),
			);
			wp_send_json_success( $response, 200 );
			return;
		}

		$response = isset($data_POST['valid']) && is_scalar($data_POST['valid']) ? sanitize_text_field($data_POST['valid']) : '';
		$captcha_success =[];
		$not_captcha=true;
		$r = $this->setting != NULL && !empty($this->setting) ? $this->setting : get_setting_Emsfb('raw');
		$setting = is_string($r) ? \emsfb_json_decode_efb($r, true) : $r;
		if(gettype($this->setting)=="string"){
			$r=\emsfb_json_normalize_efb($this->setting);
			 $setting =json_decode($r);
			 $r=null;
		}

		/* The page shows a reCAPTCHA when "Enable Google reCAPTCHA in the
		 * response box" is on, but the token it produces was never checked
		 * here: $not_captcha stayed true, so a script could look up tracking
		 * codes without solving anything. Verify it with Google whenever the
		 * page would show the widget. */
		$captcha_check = $this->verify_tracker_captcha_efb($setting, $response);
		if ($captcha_check !== true) {
			$response = array( 'success' => false , 'm' => $captcha_check === 'config' ? $lanText['errorSiteKeyM'] : $lanText['errorMRobot'] );
			wp_send_json_success($response, 200);
			return;
		}

		 $strR = json_encode($captcha_success);
		 if (!empty($captcha_success) &&$captcha_success->success==false &&  $not_captcha==false ) {
		  $response = array( 'success' => false  , 'm'=> $lanText['errorMRobot']);
		  wp_send_json_success($response, 200);
		 }
		 else if ((!empty($captcha_success) && $captcha_success->success==true) ||  $not_captcha==true) {
			if(empty($data_POST['value']) ){
				$response = array( 'success' => false , "m"=>$lanText['enterVValue']);
				wp_send_json_success($response, 200);
				die();
			}
			$id = sanitize_text_field($data_POST['value']);
			$this->ip=$this->get_ip_address();
			$ip = $this->ip;
			if(empty($this->db)){
				global $wpdb;
				$this->db = $wpdb;
			}
			$table_name = $this->db->prefix . "emsfb_msg_";
			$value = $this->db->get_results(
				$this->db->prepare(
					// F14: an entry in the spam or the trash is "not found" (nothing says it exists).
					"SELECT content, msg_id, track, date, form_id FROM `$table_name` WHERE track = %s" . (class_exists('\\Emsfb\\Entries') ? \Emsfb\Entries::active_sql() : ''),
					$id
				)
			);
			if($value!=null){
				// F08: the visitor's own page shows no hidden value unless its field says so (as the visitor's e-mail).
				$value[0]->content = $this->smart_public_content_efb($value[0]->content, isset($value[0]->form_id) ? (int) $value[0]->form_id : 0);
				unset($value[0]->form_id);
				$id=$value[0]->msg_id;
				$id = preg_replace('/[,]+/','',$id);
				$this->id =intval($id);
				$id = intval($id);
				$table_name = $this->db->prefix . "emsfb_rsp_";
				$sql = $this->db->prepare(
					"SELECT * FROM `$table_name` WHERE msg_id = %d",
					$id
				);
				$content = $this->db->get_results($sql);
				foreach($content as $key=>$val){
					$r = (int)$val->rsp_by;
					if ($r>0){
						$usr =get_user_by('id',$r);
						// A replier whose account was deleted: get_user_by() is false (BUGS-FOUND).
						$val->rsp_by= $usr ? $usr->display_name : $lanText['spprt'];
					}else if ($r==-1){
						$val->rsp_by=$lanText['spprt'];
					}else{
						$val->rsp_by=$lanText['guest'];
					}
				}
			}
			$r = false;
			$code = 'efb'.$this->id;
			$code =wp_create_nonce($code);
			if($value!=null){
				$r=true;
				$date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
				if ( ! empty( $value[0]->date ) ) {
					$ts = strtotime( $value[0]->date );
					if ( $ts !== false ) {
						$value[0]->date = wp_date( $date_format, $ts );
					}
				}
				foreach ( $content as $c ) {
					if ( ! empty( $c->date ) ) {
						$ts = strtotime( $c->date );
						if ( $ts !== false ) {
							$c->date = wp_date( $date_format, $ts );
						}
					}
				}
				// F12b D3: the reply box's own CAPTCHA (context reply_{id}) for a visitor, when it is on for the response box.
				$reply_cp_efb = '';
				// F12b follow-up: staff and the signed-in owner of the entry are not asked (no box for them).
				if (!current_user_can('administrator') && $this->reply_actor_efb((int) $this->id, (string) $value[0]->track) === 'guest' && class_exists('\\Emsfb\\Spam') && ((is_object($setting) && !empty($setting->scaptcha)) || (is_array($setting) && !empty($setting['scaptcha'])))) {
					$reply_cp_efb = \Emsfb\Spam::captcha_widget('reply_' . (int) $this->id, array('settings' => $setting));
				}
				$response = array( 'success' => true  , "value" =>$value[0] , "content"=>$content,'nonce_msg'=> $code , 'id'=>$this->id,
					'reply_captcha' => $reply_cp_efb,
					'response_upload_token' => $this->issue_response_upload_token_efb($this->id, $value[0]->track),
					'response_access_token'=>\Emsfb\Form_Runtime::token(0,$this->id.':'.hash('sha256',$value[0]->track)));
			}else{
				// Count this miss toward the per-IP enumeration throttle.
				$this->efb_track_register_failure();
				$response = array( 'success' => false  , "m" =>$lanText['cCodeNFound']);
			}
			wp_send_json_success($response, 200);
			}

	  }
	/**
	 * Mark the files referenced by a stored submission as claimed.
	 *
	 * An upload and the submission that uses it are two separate requests. The
	 * upload handler notes each stored file as "pending"; this is the other
	 * half, telling the daily sweeper that these files now belong to a real
	 * submission and must never be removed.
	 *
	 * @param string $content Saved submission or reply content.
	 * @return void
	 */
	private function claim_uploaded_files_efb($content) {
		if (!is_string($content) || $content === '' || !class_exists('\\Emsfb\\Upload_Guard')) {
			return;
		}

		if (!preg_match_all('/efb-(?:PLG|rec)-[0-9]{6}-[A-Za-z0-9]+\.[A-Za-z0-9]{1,10}/', $content, $matches)) {
			return;
		}

		\Emsfb\Upload_Guard::release_pending_uploads(array_unique($matches[0]));
	}

	/**
	 * Idempotency guard of a form submission (Form_Runtime): a replay of the same
	 * request answers the first result instead of running twice. Shared by the stored
	 * and the not-stored (F13 prv_nostore) paths.
	 */
	private function begin_operation_efb() {
		if (($this->operation_data['type'] ?? '') === 'form' && class_exists('\\Emsfb\\Form_Runtime')) {
			$guard = \Emsfb\Form_Runtime::begin('form',$this->id,$this->operation_data);
			if (is_wp_error($guard)) wp_send_json_error(array('code'=>$guard->get_error_code(),'m'=>$guard->get_error_message()),$guard->get_error_data()['status']);
			if ($guard instanceof \WP_REST_Response) wp_send_json($guard->get_data(),$guard->get_status());
			$this->operation_key = $guard;
		}
	}

	private function finish_operation_efb($track) {
		if ($this->operation_key) \Emsfb\Form_Runtime::finish($this->operation_key,array('success'=>true,'ID'=>$this->id,'track'=>$track,'nonce'=>wp_create_nonce($track)));
	}

	/**
	 * F13: store the entry, unless the stored form says "do not store entries"
	 * (prv_nostore, form and subscribe types only, decided by Privacy from the
	 * saved form, never from the request). Then no row is written: the tracking
	 * code is a reference number only, uploads go to a ledger that deletes them
	 * after prv_nostore_file_days, and every notification still runs.
	 *
	 * @param array $form_rows The stored form.
	 * @return string Tracking code.
	 */
	public function store_entry_efb($form_rows, $style_trackingCode = 'date_en_mix') {
		// Privacy store gate:
		if (!class_exists('\\Emsfb\\Privacy') || !\Emsfb\Privacy::nostore($this->id, $form_rows)) {
			return $this->insert_message_db(0, false, $style_trackingCode);
		}
		$this->begin_operation_efb();
		// F12: a spam answer on a form that stores no entries: nothing is kept or reserved; the visitor gets a code.
		if (class_exists('\\Emsfb\\Spam') && \Emsfb\Spam::is_spam()) {
			$track = $this->generate_track_code_efb($style_trackingCode);
			if (class_exists('\\Emsfb\\Entries')) { \Emsfb\Entries::bump((int) $this->id, 'submits'); \Emsfb\Entries::bump((int) $this->id, 'spam'); }
			if (class_exists('\\Emsfb\\Request_Health')) \Emsfb\Request_Health::mark_saved();
			\Emsfb\Spam::drop_uploads((string) $this->value, (int) $this->id);
			$this->finish_operation_efb($track);
			return $track;
		}
		$this->gate_reserve_efb();
		// F03: a form that stores no entries still accepts each value once (the claim has no entry: msg_id 0,
		// forgotten after the form's retention period by the daily job).
		$this->unique_claim_efb(0);
		// F05: the capacities count for a form that stores no entries too.
		$this->stock_reserve_efb();
		$this->stock_taken_efb = array();
		// F02: the codes are used once here too (no entry: msg_id 0).
		$this->verification_consume_efb();
		$this->verification_after_insert_efb(0);
		$track = $this->generate_track_code_efb($style_trackingCode);
		// F14: a form that stores no entries still counts its submissions.
		if (class_exists('\\Emsfb\\Entries')) \Emsfb\Entries::bump((int) $this->id, 'submits');
		$this->gate_after_insert_efb(0);
		if (class_exists('\\Emsfb\\Request_Health')) \Emsfb\Request_Health::mark_saved();
		\Emsfb\Privacy::ledger_nostore_files($this->value);
		$this->finish_operation_efb($track);
		return $track;
		// End privacy store gate.
	}

	/**
	 * F12: a submission refused as spam ("reject": the site's choice, or a payment / register / login form). Nothing
	 * is stored, reserved or started; the files it uploaded are deleted now (F07); the visitor reads errorMRobot.
	 * payments/create and payments/quote answer the payment code pay_spam (docs/payments/payment-error-matrix.en.md).
	 */
	private function spam_reject_efb($verdict, $request_data) {
		$this->efb_trace('submit.blocked', array('form_id' => intval($this->id), 'gate' => 'spam', 'reasons' => isset($verdict['reasons']) ? $verdict['reasons'] : array()));
		if (class_exists('\\Emsfb\\Spam')) \Emsfb\Spam::drop_uploads(isset($request_data['value']) && is_string($request_data['value']) ? $request_data['value'] : (isset($request_data['value']) ? (string) wp_json_encode($request_data['value']) : ''), (int) ($request_data['id'] ?? 0));
		if (class_exists('\\Emsfb\\Request_Health')) \Emsfb\Request_Health::mark_saved(); // a decision, not a failure of the site
		$pay = $this->pay_create_efb !== null || $this->pay_quote_efb !== null;
		$m = isset($this->lanText['errorMRobot']) ? $this->lanText['errorMRobot'] : __('Please try again.', 'easy-form-builder');
		wp_send_json_success(array('success' => false, 'm' => $m, 'code' => $pay ? 'pay_spam' : 'efb_spam_rejected'), 200);
		exit;
	}

	/**
	 * F11: takes the places of the gate (total cap, per-person limits) for the submission this
	 * request serves, after the idempotency guard and before anything is stored. Refused: the
	 * guard is released and the visitor reads why (the answers stay in the form).
	 */
	private function gate_reserve_efb() {
		if (!empty($this->gate_reserved) || empty($this->gate_s0) || !class_exists('\\Emsfb\\Form_Gate')) return;
		// Review 2 S25: the timed form's signed start token the page sends (no cookie needed).
		if (class_exists('\\Emsfb\\Form_Access') && method_exists('\\Emsfb\\Form_Access', 'submit_token') && isset($this->operation_data['tl_token']) && is_string($this->operation_data['tl_token'])) \Emsfb\Form_Access::submit_token((int) $this->gate_fid, $this->operation_data['tl_token']);
		$r = \Emsfb\Form_Gate::reserve_for_submit($this->gate_s0, is_array($this->gate_items) ? $this->gate_items : array(), $this->gate_fid, $this->gate_ctx);
		if (is_wp_error($r)) {
			\Emsfb\Form_Runtime::abort($this->operation_key);
			$this->efb_trace('submit.blocked', array('form_id' => intval($this->gate_fid), 'gate' => 'form_gate_reserve', 'reason' => $r->get_error_code()));
			$d = $r->get_error_data();
			$answer = array('success' => false, 'm' => $r->get_error_message(), 'code' => $r->get_error_code());
			if (is_array($d) && isset($d['reopen_at'])) $answer['reopen_at'] = (int) $d['reopen_at'];
			wp_send_json_success($answer, 200);
		}
		$this->gate_claims = $r['claims'];
		$this->gate_cookie = $r['cookie'];
		$this->gate_reserved = true;
	}

	/**
	 * F03: takes the unique values of this submission (Unique_Values::claim, all or nothing) after
	 * the F11 places. Refused: the operation and the F11 places are given back and the visitor reads
	 * which field and why (or a general sentence once the refusals look like probing).
	 */
	private function unique_claim_efb($msg_id = null) {
		if (empty($this->unique_pending_efb) || !class_exists('\\Emsfb\\Unique_Values')) return;
		$fid = (int) $this->unique_pending_efb[0]['fid'];
		$r = \Emsfb\Unique_Values::claim($fid, $this->unique_pending_efb, $msg_id);
		if ($r['ok']) {
			$this->unique_claimed_efb = $r['ids'];
			$this->unique_pending_efb = array();
			return;
		}
		\Emsfb\Form_Runtime::abort($this->operation_key);
		if (!empty($this->gate_reserved) && class_exists('\\Emsfb\\Form_Gate')) { \Emsfb\Form_Gate::release($this->gate_claims); $this->gate_reserved = false; $this->gate_claims = array(); }
		if (!empty($r['error'])) {
			wp_send_json_error(array('code' => 'efb_storage_failed', 'm' => __('The form could not be saved. Your input has been kept.', 'easy-form-builder')), 500);
		}
		$this->efb_trace('submit.blocked', array('form_id' => $fid, 'gate' => 'unique', 'field' => $r['field_id']));
		$m = '';
		foreach ($this->unique_pending_efb as $p) { if ((string) $p['f'] === (string) $r['field_id']) { $m = $p['m']; break; } }
		if (!\Emsfb\Unique_Values::fail_allowed($fid)) {
			wp_send_json_success(array('success' => false, 'm' => isset($this->lanText['pleaseEnterVaildValue']) ? $this->lanText['pleaseEnterVaildValue'] : 'Please enter a valid value.'), 200);
		}
		wp_send_json_success(array('success' => false, 'm' => $m, 'field_id' => $r['field_id'], 'code' => 'efb_field_unique'), 200);
	}

	/**
	 * F11: the gate of an endpoint that stores an entry without the submit handler (the legacy
	 * Stripe add-on route). Refuses at once; the places are taken in insert_message_db().
	 */
	public function gate_prepare_for_endpoint_efb($fid, $req = null) {
		$this->gate_s0 = null;
		$this->gate_reserved = false;
		$this->stock_rows_efb = null;
		$this->stock_form_efb = null;
		$this->stock_taken_efb = array();
		if ($fid <= 0 || !class_exists('\\Emsfb\\Form_Gate')) return;
		$form = $this->get_form_data_efb($fid, array('form_structer', 'form_type'));
		if (!$form) return;
		$rows = \emsfb_json_decode_efb(\emsfb_json_normalize_efb($form->form_structer), true);
		if (!is_array($rows) || !isset($rows[0]) || !is_array($rows[0])) return;
		/* F12: the legacy gateway routes start a payment: the hidden field and the minimum time refuse (payment forms
		 * always reject spam) before a provider is called or anything is stored. */
		if (is_array($req) && class_exists('\\Emsfb\\Spam')) {
			$proof = !empty($req['runtime_token']) && class_exists('\\Emsfb\\Form_Runtime') ? \Emsfb\Form_Runtime::verify((string) $req['runtime_token'], (int) $fid) : null;
			$soft = \Emsfb\Spam::soft_checks($req, $rows[0], null, is_array($proof) ? $proof : null, array('payment' => true));
			if ($soft['spam']) {
				$v = \Emsfb\Spam::verdict(array($soft), array('form_id' => (int) $fid, 'action' => 'reject', 'stage' => 'legacy_payment'));
				if ($v['spam']) {
					$this->efb_trace('submit.blocked', array('form_id' => (int) $fid, 'gate' => 'spam', 'reasons' => $v['reasons']));
					$t = get_efbFunction()->text_efb(array('errorMRobot'));
					wp_send_json_success(array('success' => false, 'code' => 'pay_spam', 'm' => is_array($t) && !empty($t['errorMRobot']) ? $t['errorMRobot'] : __('Please try again.', 'easy-form-builder')), 200);
				}
			}
		}
		// F05: the legacy gateway routes store the entry themselves: its rows (read in insert_message_db()) take the capacities too.
		$this->stock_form_efb = $rows;
		$this->stock_fid_efb = (int) $fid;
		$this->gate_fid = (int) $fid;
		$this->gate_ctx = \Emsfb\Form_Gate::context($this->gate_fid);
		$err = \Emsfb\Form_Gate::check($rows[0], $this->gate_ctx);
		if ($err) wp_send_json_success(array('success' => false, 'code' => $err->get_error_code(), 'm' => $err->get_error_message()), 200);
		$this->gate_s0 = $rows[0];
		$this->gate_items = array();
	}

	/** F11: after the entry is stored: the cookie of a cookie limit, the hold of a pending payment,
	 * the saved answers (draft_token) and the partial entry of this tab are completed and emptied. */
	private function gate_after_insert_efb($msg_id) {
		if (class_exists('\\Emsfb\\Drafts') && method_exists('\\Emsfb\\Drafts', 'complete') && (int) ($this->id) > 0) {
			$draft_token = isset($this->operation_data['draft_token']) && is_string($this->operation_data['draft_token']) ? $this->operation_data['draft_token'] : '';
			$owner = isset($this->runtime_owner_efb) ? (string) $this->runtime_owner_efb : '';
			if ($draft_token !== '' || $owner !== '') \Emsfb\Drafts::complete(!empty($this->gate_fid) ? (int) $this->gate_fid : (int) $this->id, $draft_token, $owner, (int) $msg_id);
		}
		if (empty($this->gate_reserved) || !class_exists('\\Emsfb\\Form_Gate')) return;
		if ($this->gate_cookie !== '') {
			$cfg = \Emsfb\Form_Gate::cfg($this->gate_s0);
			\Emsfb\Form_Gate::set_cookie($this->gate_fid, $this->gate_cookie, $cfg['period']);
		}
		if ((int) $msg_id > 0 && !empty($this->pay_create_efb) && $this->gate_claims) {
			\Emsfb\Form_Gate::hold_save((int) $msg_id, $this->gate_fid, $this->gate_claims);
		}
		if ((int) $msg_id > 0) { // phase 2: the places to give back on a delete (A2), the time limit ends (A9)
			\Emsfb\Form_Gate::ledger_save((int) $msg_id, $this->gate_claims);
			if (class_exists('\\Emsfb\\Form_Access')) \Emsfb\Form_Access::after_insert($this->gate_fid, (int) $msg_id);
		}
	}

	/**
	 * F02: consumes the verified destinations of this submission once (Verification::consume, all or
	 * nothing) after the F11 places and the F03 claims. Refused (a token used meanwhile): every claim of
	 * this request is given back and the visitor is asked to verify again.
	 */
	private function verification_consume_efb() {
		if (empty($this->verification_claims) || !class_exists('\\Emsfb\\Verification')) return;
		$claims = $this->verification_claims;
		if (\Emsfb\Verification::consume($claims) === count($claims)) return;
		$this->verification_claims = array();
		\Emsfb\Form_Runtime::abort($this->operation_key);
		$this->advdate_commit_failed_efb(); // F06
		$this->stock_release_efb(); // F05
		if (!empty($this->unique_claimed_efb) && class_exists('\\Emsfb\\Unique_Values')) { \Emsfb\Unique_Values::drop_claims(0, $this->unique_claimed_efb); $this->unique_claimed_efb = array(); }
		if (!empty($this->gate_reserved) && class_exists('\\Emsfb\\Form_Gate')) { \Emsfb\Form_Gate::release($this->gate_claims); $this->gate_reserved = false; $this->gate_claims = array(); }
		$this->efb_trace('submit.blocked', array('form_id' => intval($this->id), 'gate' => 'verification_consume'));
		$m = isset($this->lanText['vrfExpired']) ? $this->lanText['vrfExpired'] : \Emsfb\Verification::t('vrfExpired');
		wp_send_json_success(array('success' => false, 'm' => $m, 'field_id' => (string) $claims[0]['field_id'], 'code' => 'efb_verify_required'), 200);
	}

	/** F02: the claims are given back after a failed insert (no new code needed), or tied to the entry. */
	private function verification_after_insert_efb($msg_id) {
		if (empty($this->verification_claims) || !class_exists('\\Emsfb\\Verification')) return;
		if ($msg_id === false) \Emsfb\Verification::release($this->verification_claims);
		else \Emsfb\Verification::attach($this->verification_claims, (int) $msg_id);
		$this->verification_claims = array();
	}


	/* ---------------------------------------------------------------- F06 advdate */

	/** F06: context of the advdate fields of one submission (raw values of the others for field limits; logic-hidden ids). */
	private function advdate_prepare_efb($fields, $submitted, $ignored) {
		$this->advdate_ctx_efb = array('values' => array(), 'ignored' => is_array($ignored) ? $ignored : array(), 'form_id' => (int) $this->id);
		$this->advdate_code_efb = '';
		$this->advdate_rows_efb = array();
		$this->advdate_committed_efb = false;
		$types = array();
		foreach ((array) $fields as $i => $f) {
			if ($i > 0 && is_array($f) && isset($f['id_'], $f['type']) && $f['type'] === 'advdate') $types[(string) $f['id_']] = true;
		}
		if (!$types) return;
		foreach ((array) $submitted as $row) {
			if (!is_array($row) || !isset($row['id_'], $row['value']) || !is_scalar($row['value'])) continue;
			$id = (string) $row['id_'];
			if (isset($types[$id]) && !isset($this->advdate_ctx_efb['ignored'][$id])) $this->advdate_ctx_efb['values'][$id] = (string) $row['value'];
		}
	}

	/** F06: the locale the visitor saw (sent with the row), only when this site has it; else the site's. */
	private function advdate_locale_efb($loc) {
		$site = function_exists('get_locale') ? get_locale() : 'en_US';
		if (!is_string($loc) || !preg_match('/^[a-z]{2,3}(_[A-Z]{2})?(_[a-z]+)?$/', $loc) || $loc === $site) return $site;
		$have = function_exists('get_available_languages') ? (array) get_available_languages() : array();
		return in_array($loc, $have, true) || $loc === 'en_US' ? $loc : $site;
	}

	/**
	 * F06: one advdate row through the server's rules (\Emsfb\Calendar, the same as the picker's).
	 * @return array{ok:bool,row:array|null,m:string}
	 */
	private function advdate_check_efb($f, $item) {
		$out = array('ok' => true, 'row' => null, 'm' => '');
		$fid = isset($f['id_']) ? (string) $f['id_'] : '';
		if (isset($this->advdate_ctx_efb['ignored'][$fid])) return $out; // hidden by Conditional Logic: not stored
		$base = $this->filter_attributes_by_type_efb($item, 'advdate');
		if (!is_array($base)) return $out;
		$raw = isset($item['value']) && is_scalar($item['value']) ? (string) $item['value'] : '';
		if (!class_exists('\\Emsfb\\Calendar') || !function_exists('efb_date_validate_value')) {
			// The calendar files are missing (incomplete update): keep a clean ISO-looking value, as text.
			$v = sanitize_text_field($raw);
			if ($v === '' || preg_match('#^[0-9T:/,\-]{10,}$#', $v)) { $base['value'] = $v; $out['row'] = $v === '' ? null : array_intersect_key($base, array_flip(array('id_', 'name', 'id_ob', 'amount', 'type', 'value', 'session', 'form_id'))); return $out; }
			return array('ok' => false, 'row' => null, 'm' => isset($this->lanText['enterValidDate']) ? $this->lanText['enterValidDate'] : 'Please enter a valid date.');
		}
		$values = $this->advdate_ctx_efb['values'];
		unset($values[$fid]);
		$ctx = array(
			'form_id' => (int) $this->advdate_ctx_efb['form_id'], 'values' => $values,
			'cal' => isset($base['cal']) ? (string) $base['cal'] : '', 'visitor_tz' => isset($base['tz']) ? (string) $base['tz'] : '',
			'locale' => $this->advdate_locale_efb(isset($base['loc']) ? $base['loc'] : ''), 'lang' => is_array($this->lanText) ? $this->lanText : array(),
		);
		$res = efb_date_validate_value($f, $raw, $ctx);
		if (!$res['ok']) {
			$e = $res['errors'][0];
			$this->advdate_code_efb = (string) $e->get_error_code();
			return array('ok' => false, 'row' => null, 'm' => esc_html($e->get_error_message()));
		}
		if (!isset($res['row']['value']) || (string) $res['row']['value'] === '') return $out; // optional and empty
		$row = array_intersect_key($base, array_flip(array('id_', 'name', 'id_ob', 'amount', 'type', 'session', 'form_id')));
		$row['type'] = 'advdate';
		foreach ($res['row'] as $k => $v) $row[$k] = is_string($v) ? sanitize_text_field($v) : $v;
		$ok = apply_filters('efb_date_validated', true, $row, $f, (int) $this->advdate_ctx_efb['form_id'], $ctx);
		if (is_wp_error($ok)) {
			$this->advdate_code_efb = (string) $ok->get_error_code();
			return array('ok' => false, 'row' => null, 'm' => esc_html($ok->get_error_message()));
		}
		$this->advdate_rows_efb[] = $row;
		$out['row'] = $row;
		return $out;
	}

	/**
	 * F06: efb_date_before_commit once per submission with every advdate row, right before the entry is
	 * stored (the Booking add-on reserves capacity here, atomically). A refusal gives back the F11 places
	 * and the F03 claims of this request and answers at the field.
	 */
	private function advdate_commit_efb() {
		if (empty($this->advdate_rows_efb) || $this->advdate_committed_efb) return;
		$ctx = array('form_id' => (int) $this->advdate_ctx_efb['form_id']);
		$ok = apply_filters('efb_date_before_commit', true, $this->advdate_rows_efb, (int) $this->advdate_ctx_efb['form_id'], $ctx);
		if ($ok === true || !is_wp_error($ok)) { $this->advdate_committed_efb = true; return; }
		do_action('efb_date_commit_failed', $this->advdate_rows_efb, (int) $this->advdate_ctx_efb['form_id'], $ctx);
		\Emsfb\Form_Runtime::abort($this->operation_key);
		$this->stock_release_efb(); // F05
		if (!empty($this->unique_claimed_efb) && class_exists('\\Emsfb\\Unique_Values')) { \Emsfb\Unique_Values::drop_claims(0, $this->unique_claimed_efb); $this->unique_claimed_efb = array(); }
		if (!empty($this->gate_reserved) && class_exists('\\Emsfb\\Form_Gate')) { \Emsfb\Form_Gate::release($this->gate_claims); $this->gate_reserved = false; $this->gate_claims = array(); }
		$d = $ok->get_error_data();
		$field = is_array($d) && isset($d['field_id']) ? (string) $d['field_id'] : (string) $this->advdate_rows_efb[0]['id_'];
		$this->efb_trace('submit.blocked', array('form_id' => (int) $this->advdate_ctx_efb['form_id'], 'gate' => 'date_commit', 'reason' => $ok->get_error_code()));
		$this->advdate_rows_efb = array();
		wp_send_json_success(array('success' => false, 'm' => esc_html($ok->get_error_message()), 'field_id' => $field, 'code' => 'efb_date_' . sanitize_key($ok->get_error_code())), 200);
	}

	/** F06: the reservations of this submission are released (the entry was not stored). */
	private function advdate_commit_failed_efb() {
		if (empty($this->advdate_rows_efb) || !$this->advdate_committed_efb) return;
		do_action('efb_date_commit_failed', $this->advdate_rows_efb, (int) $this->advdate_ctx_efb['form_id'], array('form_id' => (int) $this->advdate_ctx_efb['form_id']));
		$this->advdate_rows_efb = array();
		$this->advdate_committed_efb = false;
	}

	/** F06: the entry exists: reservations are linked to its tracking code. */
	private function advdate_after_commit_efb($track) {
		if (empty($this->advdate_rows_efb)) return;
		do_action('efb_date_after_commit', $this->advdate_rows_efb, (int) $this->advdate_ctx_efb['form_id'], (string) $track, array('form_id' => (int) $this->advdate_ctx_efb['form_id']));
		$this->advdate_rows_efb = array();
		$this->advdate_committed_efb = false;
	}

	/**
	 * F05: takes one place of every chosen choice that has a capacity (\Emsfb\Stock::reserve, all or nothing)
	 * after the F11 places and the F03 claims. A full choice: everything this request took is given back and
	 * the visitor reads which choice (the other answers stay in the form). No table: refused, never unlocked.
	 */
	private function stock_reserve_efb() {
		$this->stock_taken_efb = array();
		if (!isset($this->stock_form_efb) || !is_array($this->stock_form_efb) || !class_exists('\\Emsfb\\Stock')) return;
		$rows = isset($this->stock_rows_efb) ? $this->stock_rows_efb : null;
		if (!is_array($rows)) {
			$rows = class_exists('\\Emsfb\\Privacy') ? \Emsfb\Privacy::decode_content($this->value) : json_decode(str_replace('\\"', '"', (string) $this->value), true);
			if (!is_array($rows)) return;
		}
		$claims = \Emsfb\Stock::claims($this->stock_form_efb, $rows);
		if (!$claims) return;
		$fid = isset($this->stock_fid_efb) ? (int) $this->stock_fid_efb : 0;
		$r = \Emsfb\Stock::reserve($fid, $claims);
		if ($r['ok']) { $this->stock_taken_efb = $r['taken']; return; }
		\Emsfb\Form_Runtime::abort($this->operation_key);
		if (!empty($this->unique_claimed_efb) && class_exists('\\Emsfb\\Unique_Values')) { \Emsfb\Unique_Values::drop_claims(0, $this->unique_claimed_efb); $this->unique_claimed_efb = array(); }
		if (!empty($this->gate_reserved) && class_exists('\\Emsfb\\Form_Gate')) { \Emsfb\Form_Gate::release($this->gate_claims); $this->gate_reserved = false; $this->gate_claims = array(); }
		$c = isset($r['claim']) ? $r['claim'] : array('f' => '', 'label' => '');
		if (!empty($r['error'])) {
			$this->efb_trace('submit.blocked', array('form_id' => $fid, 'gate' => 'stock', 'reason' => 'unavailable'));
			if (function_exists('error_log')) error_log('[EFB stock] form ' . $fid . ': the capacity table emsfb_stock_ is missing or cannot be written; a choice with a capacity was refused.');
			wp_send_json_error(array('code' => 'efb_stock_unavailable', 'm' => __('This choice cannot be booked right now. Please try again later.', 'easy-form-builder'), 'field_id' => (string) $c['f']), 503);
		}
		$this->efb_trace('submit.blocked', array('form_id' => $fid, 'gate' => 'stock', 'field' => $c['f']));
		$m = isset($this->lanText['bkFlM_']) ? $this->lanText['bkFlM_'] : 'We are sorry, the %s option is currently at full capacity. Please choose from the other available options.';
		wp_send_json_success(array('success' => false, 'm' => str_replace('%s', '<b><bdi>' . esc_html($c['label']) . '</bdi></b>', $m), 'field_id' => (string) $c['f'], 'code' => 'efb_choice_full', 'option_id' => isset($c['o']) ? (string) $c['o'] : ''), 200);
	}

	/** F05: the places this request took are given back (a later step refused the submission). */
	private function stock_release_efb() {
		if (empty($this->stock_taken_efb) || !class_exists('\\Emsfb\\Stock')) return;
		\Emsfb\Stock::release((int) $this->stock_fid_efb, $this->stock_taken_efb);
		$this->stock_taken_efb = array();
	}

	/** F05: a pending payment keeps the places as a hold (given back if the payment fails, see Stock). */
	private function stock_after_insert_efb($msg_id) {
		if (!empty($this->stock_taken_efb) && (int) $msg_id > 0 && class_exists('\\Emsfb\\Stock')) {
			// payments/create (PAY00): the entry is "pending payment" (same rule as F11's places and F03's values).
			if (!empty($this->pay_create_efb)) \Emsfb\Stock::hold_save((int) $msg_id, (int) $this->stock_fid_efb, $this->stock_taken_efb);
			// Review 2 S17/S18: the pool places this entry took, so a delete gives back exactly those.
			\Emsfb\Stock::ledger_add((int) $msg_id, $this->stock_taken_efb, isset($this->stock_form_efb) ? $this->stock_form_efb : null);
		}
		$this->stock_taken_efb = array();
	}

	public function insert_message_db($read,$uniqid,$style_trackingCode = 'date_en_mix'){
		$this->begin_operation_efb();
		// F12: a spam answer takes no place: no F11 limit, F03 unique value, F05 capacity or F06 booking.
		$spam_efb = class_exists('\\Emsfb\\Spam') && \Emsfb\Spam::is_spam();
		if (!$spam_efb) {
			$this->gate_reserve_efb();
			$this->unique_claim_efb(); // F03, after the F11 places
			$this->stock_reserve_efb(); // F05, the capacities of the chosen choices (atomic), after the F03 claims
			$this->advdate_commit_efb(); // F06, the Booking add-on's atomic reservation (efb_date_before_commit)
		} else {
			$this->unique_pending_efb = array();
			$this->stock_rows_efb = null;
		}
		$this->verification_consume_efb(); // F02, last: a refusal above keeps the codes usable
		if(isset($read)==false) $read=0;

		if($uniqid==false){
			$uniqid = $this->generate_track_code_efb($style_trackingCode);
		}
		if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
		$table_name = $this->db->prefix . "emsfb_msg_";
		$row_efb = array(
			'form_title_x' => $this->name,
			'content' => $this->value,
			'form_id' => $this->id,
			'track' => $uniqid,
			// F13: idempotent for an address store_ip() already shaped; covers every caller.
			'ip' => \Emsfb\Privacy::store_ip($this->ip, $this->id),
			'read_' => $read,
			'date'=>wp_date('Y-m-d H:i:s'),
			// F13: the logged-in sender (0 for a guest), so WordPress' personal-data
			// export and erase tools find a member's entries without an email field.
			'uid' => (int) get_current_user_id(),
		);
		// F12: F14's spam status (entry_status 1), only once the DB 1.10 column is there.
		if ($spam_efb && class_exists('\\Emsfb\\Entries') && \Emsfb\Entries::has_status_column()) $row_efb['entry_status'] = 1;
		$inserted = $this->db->insert($table_name, $row_efb);
		if ($inserted === false && stripos((string) $this->db->last_error, 'uid') !== false) {
			// The 1.4 schema step has not reached this site yet (another request holds
			// emsfb_schema_lock, or the database user may not ALTER): never lose the
			// entry over the new column.
			unset($row_efb['uid']);
			$inserted = $this->db->insert($table_name, $row_efb);
		}
		if ($inserted === false) {
			\Emsfb\Form_Runtime::abort($this->operation_key);
			// F02: the verified codes are given back (the visitor does not verify again).
			$this->verification_after_insert_efb(false);
			// F03: the values this submission took are given back.
			if (!empty($this->unique_claimed_efb) && class_exists('\\Emsfb\\Unique_Values')) { \Emsfb\Unique_Values::drop_claims(0, $this->unique_claimed_efb); $this->unique_claimed_efb = array(); }
			// F11: the places this submission took are given back.
			// F06: the reservations of the date fields are released.
			$this->advdate_commit_failed_efb();
			// F05: the places of the chosen choices are given back.
			$this->stock_release_efb();
			if (!empty($this->gate_reserved) && class_exists('\\Emsfb\\Form_Gate')) { \Emsfb\Form_Gate::release($this->gate_claims); $this->gate_reserved = false; $this->gate_claims = array(); }
			if (class_exists('\\Emsfb\\Request_Health')) \Emsfb\Request_Health::record('form',500,'server','storage_failed');
			wp_send_json_error(array('code'=>'efb_storage_failed','m'=>__('The form could not be saved. Your input has been kept.', 'easy-form-builder')),500);
		}
		$new_msg_id_efb = isset($this->db->insert_id) ? (int) $this->db->insert_id : 0; // F12 (read before any other insert)
		// F03: the claims belong to this entry now (deleting it frees the values).
		if (!empty($this->unique_claimed_efb) && class_exists('\\Emsfb\\Unique_Values')) { \Emsfb\Unique_Values::attach($this->unique_claimed_efb, isset($this->db->insert_id) ? (int) $this->db->insert_id : 0); $this->unique_claimed_efb = array(); }
		$this->verification_after_insert_efb(isset($this->db->insert_id) ? (int) $this->db->insert_id : 0);
		$this->gate_after_insert_efb(isset($this->db->insert_id) ? (int) $this->db->insert_id : 0);
		$this->stock_after_insert_efb(isset($this->db->insert_id) ? (int) $this->db->insert_id : 0);
		// F14: one submission of the form today (every endpoint that stores an entry comes through here).
		if (class_exists('\\Emsfb\\Entries')) \Emsfb\Entries::bump((int) $this->id, 'submits');
		// F12: a spam answer is one of today's spam too (as F14's "Mark as spam" counts it), and says why in its history.
		if ($spam_efb) {
			if (class_exists('\\Emsfb\\Entries')) \Emsfb\Entries::bump((int) $this->id, 'spam');
			\Emsfb\Spam::record($new_msg_id_efb, \Emsfb\Spam::reasons());
		}
		$this->advdate_after_commit_efb($uniqid);
		\Emsfb\Request_Health::mark_saved();
		$this->finish_operation_efb($uniqid);
		$this->claim_uploaded_files_efb($this->value);
		// F07 §7.4: the files of Media Library fields become private attachments of this entry.
		if (!empty($this->upload_files_efb) && class_exists('\\Emsfb\\Uploads')) \Emsfb\Uploads::register_media($this->upload_files_efb, (int) $this->id, (string) $uniqid);
		// F20-core P4: one action per stored entry, whatever the route (submit, payments/create, the legacy gateways, Offline).
		do_action('efb_entry_stored', $new_msg_id_efb, (int) $this->id, (string) $uniqid, (array) \Emsfb\Privacy::decode_content($this->value));
		return $uniqid;
	}

	private function generate_track_code_efb($style = 'date_en_mix') {

		$dp = wp_date('ymd');
		$len = 5;
		$local ='';
		$en_styles = ['date_en_mix','unique_num','date_num'];
		if(!in_array($style, $en_styles)){
			$local = get_locale_script_chars_efb();
		}

		$en = str_split('ASDFGHJKLQWERTYUIOPZXCVBNM');

		switch ($style) {
			case 'date_num':
				return $dp . '-' . str_pad((string) wp_rand(10000, 99999), 5, '0', STR_PAD_LEFT);

			case 'date_local_mix':
				if (!$local) return $dp . substr(str_shuffle('0123456789ASDFGHJKLQWERTYUIOPZXCVBNM'), 0, $len);
				$ld = $local['digits'] ? strtr($dp, array_combine(range(0,9), $local['digits'])) : $dp;
				$pool = $local['alpha'];
				$pool = array_merge($pool, $local['digits'] ?: str_split('0123456789'));
				shuffle($pool);
				return $ld . implode('', array_slice($pool, 0, $len));

			case 'date_local_alpha':
				if (!$local) return $dp . substr(str_shuffle('ASDFGHJKLQWERTYUIOPZXCVBNM'), 0, $len);
				$pool = $local['alpha'];
				shuffle($pool);
				return $dp . implode('', array_slice($pool, 0, $len));

			case 'date_local_num':
				$rand = str_pad((string) wp_rand(10000, 99999), 5, '0', STR_PAD_LEFT);
				if (!$local || !$local['digits']) return $dp . '-' . $rand;
				$ld = strtr($dp, array_combine(range(0,9), $local['digits']));
				$lr = strtr($rand, array_combine(range(0,9), $local['digits']));
				return $ld . '-' . $lr;

			case 'unique_num':
				return (string)(intval($dp) * 100000 + wp_rand(10000, 99999));

			case 'local_mix':
				if (!$local) return substr(str_shuffle('0123456789ASDFGHJKLQWERTYUIOPZXCVBNM'), 0, 11);
				$pool = array_merge($local['alpha'], $local['digits'] ?: str_split('0123456789'));
				shuffle($pool);
				return implode('', array_slice($pool, 0, 11));

			case 'date_en_mix':
			default:
				return $dp . substr(str_shuffle('0123456789ASDFGHJKLQWERTYUIOPZXCVBNM'), 0, $len);
		}
	}

	public function update_message_db(){
		if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
		$table_name = $this->db->prefix . "emsfb_msg_";
		$updated = $this->db->update( $table_name, array( 'content' => $this->value , 'read_' =>0,  'ip'=>$this->ip , 'read_date'=>wp_date('Y-m-d H:i:s') ), array( 'track' => $this->id ) );
		$this->claim_uploaded_files_efb($this->value);
		if (!empty($this->upload_files_efb) && class_exists('\\Emsfb\\Uploads')) {
			$form_of_entry_efb = (int) $this->db->get_var($this->db->prepare("SELECT form_id FROM `{$table_name}` WHERE track = %s ORDER BY msg_id DESC LIMIT 1", (string) $this->id));
			\Emsfb\Uploads::register_media($this->upload_files_efb, $form_of_entry_efb, (string) $this->id);
		}
		return $updated;

	}
	/**
	 * The visitor's address: REMOTE_ADDR, or the forwarded address when the
	 * request came through a trusted proxy (\Emsfb\Privacy::client_ip()).
	 * Client-IP / X-Forwarded-For sent by the visitor directly are ignored:
	 * they let anyone choose the stored IP and the rate-limit key.
	 */
	public function get_ip_address() {
		if (!class_exists('\\Emsfb\\Privacy')) require_once __DIR__ . '/class-Emsfb-privacy.php';
		return \Emsfb\Privacy::client_ip();
	}
	private function get_form_data_efb($form_id, $fields = array('form_structer', 'form_type')) {
		$form_id = intval($form_id);
		$cache_key = $form_id . '_' . md5(implode('_', $fields));

		if(empty($this->db)){
			global $wpdb;
			$this->db = $wpdb;
		}

		if (isset($this->form_cache[$cache_key])) {
			return $this->form_cache[$cache_key];
		}

		$cache_data = wp_cache_get('efb_form_' . $cache_key, 'emsfb');
		if ($cache_data !== false) {
			$this->form_cache[$cache_key] = $cache_data;
			return $cache_data;
		}

		$table_name = $this->db->prefix . "emsfb_form";
		$fields_str = implode(', ', array_map('esc_sql', $fields));

		$result = $this->db->get_results(
			$this->db->prepare(
				"SELECT {$fields_str} FROM `{$table_name}` WHERE form_id = %d ORDER BY form_id DESC LIMIT 1",
				$form_id
			)
		);

		if (!$result || empty($result)) {
			return null;
		}

		$this->form_cache[$cache_key] = $result[0];
		wp_cache_set('efb_form_' . $cache_key, $result[0], 'emsfb', 3600);

		return $result[0];
	}

	/**
	 * Return the published definition for one recorder field. Uploads must be
	 * checked against this server-side source of truth, never against the field
	 * type, size or duration supplied by the browser.
	 */
	private function get_upload_field_definition_efb($form_id, $field_id) {
		if ($form_id < 1 || !is_string($field_id) || $field_id === '') return null;
		$form_data = $this->get_form_data_efb($form_id, array('form_structer'));
		$raw = isset($form_data->form_structer) ? $form_data->form_structer : '';
		if (!is_string($raw) || $raw === '') return null;

		/* Older records contain escaped JSON while newer records may contain
		 * ordinary JSON. Try both representations, without trusting anything
		 * supplied by the browser. */
		$candidates = array(\emsfb_json_normalize_efb($raw));
		foreach (array_unique($candidates) as $candidate) {
			$fields = json_decode($candidate, true);
			if (is_string($fields)) $fields = json_decode($fields, true);
			if (!is_array($fields)) continue;
			foreach ($fields as $field) {
				if (!is_array($field) || !isset($field['id_'], $field['type'])) continue;
				if ((string) $field['id_'] !== $field_id) continue;
				if (in_array($field['type'], array('dadfile', 'file', 'audio_recorder', 'video_recorder', 'screen_recorder'), true)) {
					return $field;
				}
			}
		}

		return null;
	}

	private function get_recorder_field_definition_efb($form_id, $field_id) {
		$field = $this->get_upload_field_definition_efb($form_id, $field_id);
		return is_array($field) && in_array($field['type'], array('audio_recorder', 'video_recorder', 'screen_recorder'), true)
			? $field
			: null;
	}

	private function recorder_upload_error_response_efb($message) {
		return array('success' => false, 'error' => $message);
	}

	/* Read a WebM element header without trusting its declared size. This is only
	 * used on the first 16 MB of an already size-limited temporary upload. */
	private function read_webm_element_header_efb($data, &$offset, $limit) {
		if ($offset >= $limit) return null;
		$id_first = ord($data[$offset]);
		$id_length = 0;
		for ($i = 1; $i <= 4; $i++) {
			if ($id_first & (0x80 >> ($i - 1))) { $id_length = $i; break; }
		}
		if ($id_length === 0 || $offset + $id_length >= $limit) return null;
		$id = strtolower(bin2hex(substr($data, $offset, $id_length)));
		$offset += $id_length;

		$size_first = ord($data[$offset]);
		$size_length = 0;
		for ($i = 1; $i <= 8; $i++) {
			if ($size_first & (0x80 >> ($i - 1))) { $size_length = $i; break; }
		}
		if ($size_length === 0 || $offset + $size_length > $limit) return null;
		$marker = 0x80 >> ($size_length - 1);
		$unknown = (($size_first & ($marker - 1)) === ($marker - 1));
		$size = $size_first & ($marker - 1);
		for ($i = 1; $i < $size_length; $i++) {
			$byte = ord($data[$offset + $i]);
			$size = ($size * 256) + $byte;
			if ($byte !== 255) $unknown = false;
		}
		$offset += $size_length;
		return array('id' => $id, 'size' => $size, 'unknown' => $unknown, 'body_start' => $offset);
	}

	private function webm_unsigned_value_efb($bytes) {
		$value = 0;
		$length = strlen($bytes);
		if ($length < 1 || $length > 8) return 0;
		for ($i = 0; $i < $length; $i++) $value = ($value * 256) + ord($bytes[$i]);
		return $value;
	}

	private function webm_float_value_efb($bytes) {
		$length = strlen($bytes);
		if ($length === 4) {
			$unpacked = unpack('Gvalue', $bytes);
			return isset($unpacked['value']) ? floatval($unpacked['value']) : 0;
		}
		if ($length === 8) {
			$unpacked = unpack('Evalue', $bytes);
			return isset($unpacked['value']) ? floatval($unpacked['value']) : 0;
		}
		return 0;
	}

	private function scan_webm_info_efb($data, $offset, $end, &$timecode_scale, &$duration) {
		while ($offset < $end) {
			$header = $this->read_webm_element_header_efb($data, $offset, $end);
			if ($header === null || $header['unknown'] || $header['size'] > ($end - $header['body_start'])) break;
			$body_end = $header['body_start'] + $header['size'];
			$body = substr($data, $header['body_start'], $header['size']);
			if ($header['id'] === '2ad7b1') $timecode_scale = $this->webm_unsigned_value_efb($body);
			if ($header['id'] === '4489') $duration = $this->webm_float_value_efb($body);
			$offset = $body_end;
		}
	}

	/* Return the byte offset where the next Cluster starts. SimpleBlock contains
	 * the signed relative timecode, which provides a safe fallback when the
	 * browser omitted the optional Info/Duration element. */
	private function scan_webm_cluster_efb($data, $offset, $end, &$max_timecode) {
		$cluster_timecode = 0;
		while ($offset < $end) {
			$element_start = $offset;
			$header = $this->read_webm_element_header_efb($data, $offset, $end);
			if ($header === null) break;
			if ($header['id'] === '1f43b675') return $element_start;
			if ($header['unknown'] || $header['size'] > ($end - $header['body_start'])) break;
			$body_end = $header['body_start'] + $header['size'];
			if ($header['id'] === 'e7') {
				$cluster_timecode = $this->webm_unsigned_value_efb(substr($data, $header['body_start'], $header['size']));
				$max_timecode = max($max_timecode, $cluster_timecode);
			} elseif ($header['id'] === 'a3' && $header['size'] >= 4) {
				$first = ord($data[$header['body_start']]);
				$track_length = 0;
				for ($i = 1; $i <= 8; $i++) {
					if ($first & (0x80 >> ($i - 1))) { $track_length = $i; break; }
				}
				if ($track_length > 0 && $header['size'] >= $track_length + 3) {
					$relative = unpack('nvalue', substr($data, $header['body_start'] + $track_length, 2));
					$relative = isset($relative['value']) ? intval($relative['value']) : 0;
					if ($relative >= 32768) $relative -= 65536;
					$max_timecode = max($max_timecode, $cluster_timecode + $relative);
				}
			}
			$offset = $body_end;
		}
		return $offset;
	}

	/* Browser MediaRecorder output is WebM on Chromium/Firefox. getID3 can crash
	 * some local Windows PHP builds while parsing a live MediaRecorder WebM, so
	 * use a bounded, container-level duration reader for that format instead. */
	private function get_webm_duration_efb($path) {
		$file_size = @filesize($path);
		if (!$file_size || $file_size < 1) return 0;
		$read_size = min(intval($file_size), 16 * MB_IN_BYTES);
		$data = @file_get_contents($path, false, null, 0, $read_size);
		if (!is_string($data) || $data === '') return 0;
		$limit = strlen($data);
		$offset = 0;
		$timecode_scale = 1000000; // WebM default: one millisecond.
		$duration = 0;
		$max_timecode = 0;
		while ($offset < $limit) {
			$header = $this->read_webm_element_header_efb($data, $offset, $limit);
			if ($header === null) break;
			if ($header['id'] !== '18538067') {
				if ($header['unknown'] || $header['size'] > ($limit - $header['body_start'])) break;
				$offset = $header['body_start'] + $header['size'];
				continue;
			}
			$segment_end = $header['unknown'] || $header['size'] > ($limit - $header['body_start']) ? $limit : $header['body_start'] + $header['size'];
			$offset = $header['body_start'];
			while ($offset < $segment_end) {
				$element_start = $offset;
				$child = $this->read_webm_element_header_efb($data, $offset, $segment_end);
				if ($child === null) break;
				$child_end = $child['unknown'] || $child['size'] > ($segment_end - $child['body_start']) ? $segment_end : $child['body_start'] + $child['size'];
				if ($child['id'] === '1549a966') {
					$this->scan_webm_info_efb($data, $child['body_start'], $child_end, $timecode_scale, $duration);
					if ($duration > 0) return ($duration * $timecode_scale) / 1000000000;
				} elseif ($child['id'] === '1f43b675') {
					$next_offset = $this->scan_webm_cluster_efb($data, $child['body_start'], $child_end, $max_timecode);
					$offset = $child['unknown'] ? $next_offset : $child_end;
					if ($offset <= $element_start) break;
					continue;
				}
				if ($child['unknown']) break;
				$offset = $child_end;
			}
			break;
		}
		return $max_timecode > 0 ? ($max_timecode * $timecode_scale) / 1000000000 : 0;
	}

	/** Strict, recorder-only upload validation. Generic file fields retain their
	 * existing pipeline; recordings use the persisted field definition, actual
	 * MIME sniffing, a real uploaded-file check and media metadata duration. */
	private function process_recorder_upload_efb($field, $uploaded_file, $declared_duration) {
		$verification_error = esc_html__('The recording upload could not be verified. Please record it again and retry.','easy-form-builder');
		if (!is_array($uploaded_file) || !isset($uploaded_file['error']) || intval($uploaded_file['error']) !== UPLOAD_ERR_OK) {
			return $this->recorder_upload_error_response_efb($verification_error);
		}
		$tmp_name = isset($uploaded_file['tmp_name']) ? $uploaded_file['tmp_name'] : '';
		if ($tmp_name === '' || !is_uploaded_file($tmp_name) || !is_readable($tmp_name)) {
			return $this->recorder_upload_error_response_efb($verification_error);
		}

		$type = $field['type'];
		$mime_rules = $type === 'audio_recorder'
			? array(
				/* libmagic commonly reports an audio-only WebM as video/webm because
				 * WebM is a shared container. The extension, WebM container sniff and
				 * subsequent media-duration verification still remain mandatory. */
				'webm' => array('audio/webm', 'video/webm'),
				'm4a'  => array('audio/mp4'),
				'mp4'  => array('audio/mp4'),
				'ogg'  => array('audio/ogg', 'application/ogg'),
				'oga'  => array('audio/ogg', 'application/ogg'),
			)
			: array(
				'webm' => array('video/webm'),
				'mp4'  => array('video/mp4'),
			);
		$original_name = isset($uploaded_file['name']) ? sanitize_file_name(wp_unslash($uploaded_file['name'])) : '';
		$extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
		if ($extension === '' || !isset($mime_rules[$extension])) {
			return $this->recorder_upload_error_response_efb(esc_html__('This recording format is not supported. Please record it again.','easy-form-builder'));
		}

		$size = isset($uploaded_file['size']) ? intval($uploaded_file['size']) : 0;
		$configured_mb = isset($field['max_fsize']) && is_numeric($field['max_fsize']) && floatval($field['max_fsize']) > 0 ? floatval($field['max_fsize']) : 20;
		$max_bytes = min($configured_mb * 1024 * 1024, 1024 * 1024 * 1024); // never allow a corrupted form setting to remove the cap.
		$host_limit = function_exists('wp_max_upload_size') ? intval(wp_max_upload_size()) : 0;
		if ($host_limit > 0) $max_bytes = min($max_bytes, $host_limit);
		if ($size < 1 || $size > $max_bytes) {
			return $this->recorder_upload_error_response_efb(esc_html__('The recording is larger than the allowed file size.','easy-form-builder'));
		}

		if (!function_exists('finfo_open')) {
			return $this->recorder_upload_error_response_efb(esc_html__('The server could not verify the recording format. Please contact the site administrator.','easy-form-builder'));
		}
		$finfo = finfo_open(FILEINFO_MIME_TYPE);
		$detected_mime = $finfo ? finfo_file($finfo, $tmp_name) : false;
		if ($finfo) finfo_close($finfo);
		if (!$detected_mime || !in_array($detected_mime, $mime_rules[$extension], true)) {
			return $this->recorder_upload_error_response_efb(esc_html__('The recording format could not be verified. Please record it again.','easy-form-builder'));
		}

		$max_duration = isset($field['max_duration']) && is_numeric($field['max_duration']) ? intval($field['max_duration']) : 90;
		$max_duration = max(5, min(1800, $max_duration));
		if (!is_numeric($declared_duration) || floatval($declared_duration) < 0 || floatval($declared_duration) > ($max_duration + 2)) {
			return $this->recorder_upload_error_response_efb(esc_html__('The recording is longer than the allowed duration.','easy-form-builder'));
		}

		$actual_duration = $extension === 'webm' ? $this->get_webm_duration_efb($tmp_name) : 0;
		/* Safari can produce MP4/M4A and some browsers offer Ogg. Keep WordPress'
		 * established metadata reader for those containers; WebM takes the safe
		 * bounded parser above because it is the normal MediaRecorder output. */
		if ($actual_duration <= 0 && $extension !== 'webm') {
			if (!function_exists('wp_read_audio_metadata') || !function_exists('wp_read_video_metadata')) {
				require_once ABSPATH . 'wp-admin/includes/media.php';
			}
			$metadata = $type === 'audio_recorder' && function_exists('wp_read_audio_metadata')
				? @wp_read_audio_metadata($tmp_name)
				: (function_exists('wp_read_video_metadata') ? @wp_read_video_metadata($tmp_name) : false);
			$actual_duration = is_array($metadata) && isset($metadata['length']) ? floatval($metadata['length']) : 0;
			if ($actual_duration <= 0 && function_exists('wp_read_video_metadata')) {
				$alternate_metadata = @wp_read_video_metadata($tmp_name);
				$actual_duration = is_array($alternate_metadata) && isset($alternate_metadata['length']) ? floatval($alternate_metadata['length']) : 0;
			}
		}
		if ($actual_duration <= 0) {
			return $this->recorder_upload_error_response_efb(esc_html__('The server could not verify the recording duration. Please record it again and try uploading.','easy-form-builder'));
		}
		if ($actual_duration > ($max_duration + 2)) {
			return $this->recorder_upload_error_response_efb(esc_html__('The recording is longer than the allowed duration.','easy-form-builder'));
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$stored_file = $uploaded_file;
		$stored_file['name'] = 'efb-rec-' . wp_date('ymd') . '-' . wp_generate_password(12, false, false) . '.' . $extension;
		$mimes = array();
		foreach ($mime_rules as $ext => $mimes_for_extension) $mimes[$ext] = $mimes_for_extension[0];
		/* WordPress performs its own filetype lookup during wp_handle_upload().
		 * For an audio-only WebM, libmagic may correctly identify the shared
		 * container as video/webm; use the already allow-listed detected value so
		 * that the second server-side check does not reject that same file. */
		$mimes[$extension] = $detected_mime;
		$upload = wp_handle_upload($stored_file, array('test_form' => false, 'mimes' => $mimes));
		if (!is_array($upload) || !empty($upload['error']) || empty($upload['url'])) {
			return $this->recorder_upload_error_response_efb(esc_html__('The server could not store the recording. Please try again or contact the site administrator.','easy-form-builder'));
		}
		if (is_ssl()) $upload['url'] = str_replace('http://', 'https://', $upload['url']);
		return array('success' => true, 'ID' => 'id', 'file' => array('url' => $upload['url'], 'type' => $upload['type'] ?? ''), 'name' => wp_basename(isset($upload['file']) ? $upload['file'] : $stored_file['name']), 'type' => $detected_mime, 'duration' => $actual_duration, 'stored_path' => isset($upload['file']) ? $upload['file'] : '');
	}

	/**
	 * F07 §7.1 / §8.2: every row a submission names for one upload field (file, dadfile,
	 * recorders), on every submit endpoint (forms/message/add, payments/create, the legacy
	 * gateway follow-up, the offline queue, API clients).
	 *
	 * Each row must point at a stored file of this plugin that passes the field's size and
	 * type checks again (validate_submitted_upload_url_efb()), and that belongs to this
	 * submission: a valid upload token (form, field and session of the upload), or, for a
	 * page cached before F07 (no token, filter emsfb_upload_require_token false), a pending
	 * ledger row of this form field. A file another entry or reply already names is refused,
	 * and so is the same file twice. Then the field's count, minimum and total size
	 * (Uploads::check_field()). The stored rows are rebuilt by the server: id_ob = the stored
	 * name (rows stay distinct), fsz = the size on disk, fnm = the visitor's file name, cleaned.
	 *
	 * @return array{ok:bool,items:array,files:array,m:string,field_id:string,code:string}
	 */
	private function validate_upload_field_efb($f, $submitted_values, $ctx) {
		$out = array('ok' => true, 'items' => array(), 'files' => array(), 'm' => '', 'field_id' => '', 'code' => '');
		$fid_s = isset($f['id_']) ? (string) $f['id_'] : '';
		$fail = function ($m, $code = 'invalid') use (&$out, $fid_s) {
			$out['ok'] = false;
			$out['items'] = array();
			$out['files'] = array();
			$out['m'] = $m;
			$out['field_id'] = $fid_s;
			$out['code'] = $code;
			return $out;
		};
		$name_msg = isset($this->lanText['mnvvXXX_']) && isset($f['name'])
			? str_replace('%s', '<b>' . esc_html((string) $f['name']) . '</b>', $this->lanText['mnvvXXX_'])
			: \Emsfb\Upload_Guard::type_message();
		$rows = array();
		foreach ((array) $submitted_values as $item) {
			if (!is_array($item) || !isset($item['id_']) || (string) $item['id_'] !== $fid_s || $fid_s === '') continue;
			$rows[] = $item;
		}
		$disabled = isset($f['disabled']) && in_array($f['disabled'], array(1, '1', true), true)
			&& (!isset($f['hidden']) || !in_array($f['hidden'], array(1, '1', true), true));
		if ($disabled && !empty($rows)) return $fail($name_msg);
		$host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
		$seen = array();
		$sizes = array();
		$is_upload_class = class_exists('\\Emsfb\\Uploads');
		$store = $is_upload_class ? \Emsfb\Uploads::config($f)['file_store'] : '';
		foreach ($rows as $raw) {
			$ut = isset($raw['ut']) && is_string($raw['ut']) ? $raw['ut'] : '';
			$fnm = isset($raw['fnm']) && is_scalar($raw['fnm']) ? (string) $raw['fnm'] : '';
			$item = $this->normalize_submitted_row_efb($raw, (string) $f['type']);
			$item = $this->filter_attributes_by_type_efb($item, $f['type']);
			if (!is_array($item)) return $fail($name_msg);
			$item['type'] = $f['type'];
			$url = isset($item['url']) && is_string($item['url']) ? $item['url'] : '';
			if (strlen($url) <= 5) return $fail($name_msg);
			$same_host = false;
			foreach (array('http://www.' . $host, 'https://www.' . $host, 'http://' . $host, 'https://' . $host) as $prefix) {
				if ($host !== '' && strpos($url, $prefix) === 0) { $same_host = true; break; }
			}
			$check = $same_host ? $this->validate_submitted_upload_url_efb($url, $f) : false;
			if ($check !== true) {
				return $fail(is_string($check) && $check !== '' ? $check : \Emsfb\Upload_Guard::type_message(), 'invalid');
			}
			$basename = wp_basename((string) strtok($url, '?#'));
			$not_owned = isset($this->lanText['fileNotOwned']) && $this->lanText['fileNotOwned'] !== '' ? $this->lanText['fileNotOwned'] : esc_html__('This file could not be verified. Please attach it again.', 'easy-form-builder');
			if (isset($seen[$basename]) || !\Emsfb\Upload_Guard::is_plugin_upload_name($basename)) return $fail($not_owned, 'not_owned');
			$seen[$basename] = true;
			$owned = false;
			if ($ut !== '') {
				// F09: a file of a repeater row was uploaded for the field's own id (the copy {child}_r{n} is the page's).
				$owned = \Emsfb\Upload_Guard::verify_upload_token($ut, $basename, (int) $ctx['form_id'], isset($f['rpt_base']) ? (string) $f['rpt_base'] : $fid_s, $ctx['buckets']);
				if (!$owned) return $fail($not_owned, 'not_owned');
			} elseif (!\Emsfb\Upload_Guard::require_token()) {
				$entry = \Emsfb\Upload_Guard::pending_entry($basename);
				$owned = $entry !== null
					&& ($entry[1] === 0 || $entry[1] === (int) $ctx['form_id'])
					&& ($entry[2] === '' || $entry[2] === $fid_s || (isset($f['rpt_base']) && $entry[2] === (string) $f['rpt_base']));
			}
			if (!$owned) return $fail($not_owned, 'not_owned');
			if (\Emsfb\Upload_Guard::upload_is_referenced($basename, $ctx['exclude_track'])) return $fail($not_owned, 'not_owned');
			$path = \Emsfb\Upload_Guard::path_from_url($url);
			if ($path === '') $path = \Emsfb\Upload_Guard::locate_upload($basename);
			$size = $path !== '' ? (int) @filesize($path) : 0;
			$item['url'] = sanitize_url($url);
			$item['value'] = '@file@';
			$item['id_ob'] = $basename;
			$item['fsz'] = (string) $size;
			$clean = $is_upload_class ? \Emsfb\Uploads::clean_display_name($fnm) : '';
			if ($clean !== '') $item['fnm'] = $clean; else unset($item['fnm']);
			$sizes[] = $size;
			$out['items'][] = $item;
			$out['files'][] = array('path' => $path, 'url' => $item['url'], 'field_id' => isset($f['rpt_base']) ? (string) $f['rpt_base'] : $fid_s, 'store' => $store, 'fnm' => $clean, 'size' => $size);
		}
		if ($is_upload_class && in_array($f['type'], \Emsfb\Uploads::MULTI_TYPES, true)) {
			$agg = \Emsfb\Uploads::check_field($f, $sizes, (array) $this->lanText);
			if ($agg !== null) return $fail($agg[1], $agg[0]);
		} elseif (count($out['items']) > 1) {
			// A recorder keeps one recording; a request with two is not the page's.
			return $fail($name_msg);
		}
		return $out;
	}

	/* Final form submission is separate from the upload request. Re-check every
	 * submitted file against the saved field, so changing pl/fid in a direct
	 * request cannot turn a restricted field into an unrestricted attachment. */
	private function validate_submitted_upload_url_efb($url, $field) {
		if (!is_string($url) || $url === '' || !function_exists('wp_upload_dir')) return false;
		if (!is_array($field) || empty($field['type'])) return false;
		// F07: a private file's address is resolved into the private folder (which a filter may move).
		if (class_exists('\\Emsfb\\Uploads') && \Emsfb\Uploads::is_private_url($url)) {
			$private_path = \Emsfb\Upload_Guard::path_from_url($url);
			if ($private_path === '') return false;
			return $this->validate_stored_upload_file_efb($private_path, $field);
		}
		$uploads = wp_upload_dir();
		$base_url = rtrim(isset($uploads['baseurl']) ? $uploads['baseurl'] : '', '/');
		$base_dir = isset($uploads['basedir']) ? $uploads['basedir'] : '';
		if ($base_url === '' || $base_dir === '' || strpos($url, $base_url . '/') !== 0) return false;
		$relative = rawurldecode(substr($url, strlen($base_url) + 1));
		if ($relative === '' || strpos($relative, '..') !== false || strpos($relative, "\0") !== false) return false;
		$path = wp_normalize_path(trailingslashit($base_dir) . ltrim($relative, '/'));
		$base_path = wp_normalize_path(realpath($base_dir));
		$real_path = realpath($path);
		if ($base_path === false || $real_path === false || strpos(wp_normalize_path($real_path), trailingslashit($base_path)) !== 0 || !is_file($real_path)) return false;
		return $this->validate_stored_upload_file_efb($real_path, $field);
	}

	/** The size / type / content checks of one stored file against the saved field (split out for F07). */
	private function validate_stored_upload_file_efb($real_path, $field) {
		$field_max_mb = isset($field['max_fsize']) && is_numeric($field['max_fsize']) && floatval($field['max_fsize']) > 0
			? floatval($field['max_fsize'])
			: null;
		$upload_context = array(
			'source'           => 'form',
			'form_id'          => isset($this->id) ? absint($this->id) : 0,
			'field_id'         => isset($field['id_']) ? (string) $field['id_'] : '',
			'max_mb'           => $field_max_mb,
			'field_extensions' => \Emsfb\Upload_Guard::field_extensions($field, 'form'),
		);
		$validation = \Emsfb\Upload_Guard::validate_stored_file($real_path, basename($real_path), $upload_context);
		if ($validation !== true) return $validation;

		$extension = strtolower(pathinfo($real_path, PATHINFO_EXTENSION));
		$field_type = (string) $field['type'];
		if ($field_type === 'audio_recorder') {
			return in_array($extension, array('webm', 'm4a', 'mp4', 'ogg', 'oga'), true)
				? true
				: \Emsfb\Upload_Guard::type_message();
		}
		if ($field_type === 'video_recorder' || $field_type === 'screen_recorder') {
			return in_array($extension, array('webm', 'mp4'), true)
				? true
				: \Emsfb\Upload_Guard::type_message();
		}

		return true;
	}

	/**
	 * Describe "who is uploading, into what" for the shared upload policy.
	 *
	 * Both the size/type layers and the per-visitor quota need the same facts,
	 * and the quota has to know the form's shape before any file is examined,
	 * so this is built once at the top of every upload handler.
	 *
	 * @param string $source 'form' for a form field, 'response' for the reply box.
	 * @param int    $fid    Form id, 0 for the response box.
	 * @param string $field_id Field id being uploaded into, when known.
	 * @return array Context array consumed by \Emsfb\Upload_Guard.
	 */
	private function build_upload_context_efb($source, $fid = 0, $field_id = '') {
		$fid = intval($fid);

		/* The response box is a single attachment slot on an existing ticket:
		 * there is no form structure to measure, so its budget is fixed.
		 * Counted through Upload_Guard so this and the Human Shield rate
		 * limiter always agree on how wide a given form is. */
		$fields = $source === 'form' && $fid > 0
			? \Emsfb\Upload_Guard::upload_field_count_for_form($fid)
			: 0;

		$ip        = $this->get_ip_address();
		$raw_nonce = isset($_SERVER['HTTP_X_WP_NONCE']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) ) : '';

		/* The quota buckets on this value, so it must not be something the
		 * caller gets to choose. Passing the header through verbatim meant a
		 * different string per request minted a different bucket, and the
		 * per-session cap could be walked straight past with no cost at all.
		 *
		 * Only a nonce that actually verifies identifies a session. Anything
		 * else is metered against the IP rather than a shared constant, so an
		 * abuser stays inside their own budget instead of being able to
		 * exhaust the one every other visitor on a cached page is sharing. */
		$quota_nonce = ($raw_nonce !== '' && wp_verify_nonce($raw_nonce, 'wp_rest'))
			? $raw_nonce
			: 'ip:' . $ip;

		return array(
			'source'   => $source,
			'form_id'  => $fid,
			'field_id' => (string) $field_id,
			'fields'   => $fields,
			'nonce'    => $quota_nonce,
			'sid'      => isset($_SERVER['HTTP_SID']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SID'] ) ) : '',
			'ip'       => $ip,
		);
	}

	/**
	 * Uniform "we refused this upload, and here is why" response.
	 *
	 * efb_user_message marks the text as written for the visitor, so the
	 * frontend shows it on its own instead of prefixing the generic
	 * "connection problem" warning it uses for transport failures.
	 *
	 * @param string $message Ready-to-display sentence.
	 * @return array
	 */
	private function upload_rejected_response_efb($message) {
		return array(
			'success'          => false,
			'error'            => $message,
			'efb_user_message' => true,
		);
	}

	public function file_upload_api(){

		// QA4-008: a body over post_max_size reaches PHP with $_POST and $_FILES empty: "too large", not "not verified".
		if (empty($_POST) && empty($_FILES) && isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 0 && class_exists('\\Emsfb\\Upload_Guard')) {
			wp_send_json_success($this->upload_rejected_response_efb(\Emsfb\Upload_Guard::size_message(wp_max_upload_size())), 200);
		}
		if($this->efbFunction===null) $this->efbFunction = get_efbFunction();
		$_POST['id']= isset($_POST['id']) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $_POST['pl']= isset($_POST['pl']) ? sanitize_text_field(wp_unslash($_POST['pl'])) : '';
        $fid= isset($_POST['fid']) ? intval( wp_unslash( $_POST['fid'] ) ) : 0;
		$sid = '';
		$page_id = isset($_POST['page_id']) ? sanitize_text_field(wp_unslash($_POST['page_id'])) : '';
		$this->text_ = empty($this->text_) == false ? $this->text_ : array('error403', 'errorMRobot', 'errorFilePer');
		$this->lanText = $this->efbFunction->text_efb($this->text_);
		if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $_POST['id'])) {
			wp_send_json_success($this->recorder_upload_error_response_efb(esc_html__('The recording request could not be verified. Please retry.','easy-form-builder')), 200);
		}
		if (!in_array($_POST['pl'], array('msg', 'resp'), true)) {
			wp_send_json_success($this->upload_rejected_response_efb(esc_html__('The upload request could not be verified. Please try again.','easy-form-builder')), 200);
		}

		$is_form_upload = $_POST['pl'] === 'msg';
		$field_definition = null;
		$response_scope = null;
		if ($is_form_upload) {
			/* Never turn a missing/tampered fid into an "all formats, 20 MB"
			 * upload. That fallback is valid only for the response box, which has
			 * no form-field definition of its own. */
			if ($fid < 1) {
				wp_send_json_success($this->upload_rejected_response_efb(esc_html__('The upload field could not be verified. Please refresh the form and try again.','easy-form-builder')), 200);
			}

			$field_definition = $this->get_upload_field_definition_efb($fid, $_POST['id']);
			if ($field_definition === null) {
				wp_send_json_success($this->upload_rejected_response_efb(esc_html__('The upload field could not be verified. Please refresh the form and try again.','easy-form-builder')), 200);
			}
		} else {
			/* `pl=resp` only selects the policy.  It is not an authority on its
			 * own: the request must also name a real ticket and carry either the
			 * public ticket token or a dashboard capability. */
			$response_id = isset($_POST['response_id']) ? absint(wp_unslash($_POST['response_id'])) : 0;
			$response_track = isset($_POST['response_track']) ? sanitize_text_field(wp_unslash($_POST['response_track'])) : '';
			$response_token = isset($_POST['response_token']) ? sanitize_text_field(wp_unslash($_POST['response_token'])) : '';
			$response_scope = $this->resolve_response_upload_scope_efb($response_id, $response_track, $response_token);
			if ($response_scope === false) {
				$failure=$this->upload_rejected_response_efb(esc_html__('The response box could not be verified. Reopen the conversation and try again.','easy-form-builder'));
				$failure['code']='efb_ticket_access_expired';
				wp_send_json_success($failure, 200);
			}
			/* Response attachments are never part of a form quota/budget. */
			$fid = 0;
		}
		if (!isset($_FILES['async-upload'])) {
			$field_max_mb = is_array($field_definition) && isset($field_definition['max_fsize'])
				&& is_numeric($field_definition['max_fsize']) && floatval($field_definition['max_fsize']) > 0
				? floatval($field_definition['max_fsize'])
				: null;
			$max_bytes = \Emsfb\Upload_Guard::max_bytes($field_max_mb, array(
				'source' => $is_form_upload ? 'form' : 'response',
				'form_id' => $fid,
				'field_id' => $_POST['id'],
			));
			$content_length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
			$message = $content_length > $max_bytes
				? \Emsfb\Upload_Guard::size_message($max_bytes)
				: esc_html__('No file was received. Please choose a file and try again.','easy-form-builder');
			wp_send_json_success($this->upload_rejected_response_efb($message), 200);
		}

		/* How many files this visitor may still push through. Checked before the
		 * file is looked at, so a flood costs nothing but a transient read, and
		 * charged only after a file is actually stored, so a rejected upload
		 * never eats part of a legitimate visitor's allowance. */
		$upload_context = $this->build_upload_context_efb(
			$is_form_upload ? 'form' : 'response',
			$fid,
			$_POST['id']
		);

		/* F07: the place is taken atomically here (Rate_Limit, per session and per address) and
		 * given back below whenever the file is refused or not stored. */
		if (!\Emsfb\Upload_Guard::quota_reserve($upload_context)) {
			wp_send_json_success(
				$this->upload_rejected_response_efb(\Emsfb\Upload_Guard::quota_message($upload_context)),
				200
			);
		}

		/* Recorder uploads are bound to the form/session header as well as the
		 * published field definition. This blocks field-id swapping between forms. */
		$recorder_field = $is_form_upload && is_array($field_definition)
			&& in_array($field_definition['type'], array('audio_recorder', 'video_recorder', 'screen_recorder'), true)
			? $field_definition
			: null;
		if ($recorder_field !== null) {
		$header_form_id = isset($_SERVER['HTTP_X_EFB_FORM_ID']) ? intval(wp_unslash($_SERVER['HTTP_X_EFB_FORM_ID'])) : (isset($_SERVER['HTTP_FORM_ID']) ? intval(wp_unslash($_SERVER['HTTP_FORM_ID'])) : 0);
			if ($_POST['pl'] !== 'msg' || $header_form_id !== $fid || !isset($_FILES['async-upload'])) {
				wp_send_json_success($this->recorder_upload_error_response_efb(esc_html__('The recording request could not be verified. Please retry.','easy-form-builder')), 200);
			}
			$duration = isset($_POST['recording_duration']) ? sanitize_text_field(wp_unslash($_POST['recording_duration'])) : '';
			$response = $this->process_recorder_upload_efb($recorder_field, $_FILES['async-upload'], $duration);
			/* The old test read $response['file']['file'], which the answer never has: recordings
			 * were never put in the pending ledger (so never swept) nor counted. F07: both, and the
			 * recording carries an upload token like any other file (§12). */
			if (!empty($response['success']) && !empty($response['stored_path'])) {
				\Emsfb\Upload_Guard::track_pending_upload($response['stored_path'], $fid, $_POST['id']);
				$response['ut'] = \Emsfb\Upload_Guard::issue_upload_token($response['name'], $fid, $_POST['id'], \Emsfb\Upload_Guard::token_bucket($upload_context['sid'], $upload_context['ip']));
				$response['size'] = (int) @filesize($response['stored_path']);
			} else {
				\Emsfb\Upload_Guard::quota_release($upload_context);
			}
			unset($response['stored_path']);
			wp_send_json_success($response, 200);
		}

		$_FILES['async-upload']['name'] = sanitize_file_name( wp_unslash( $_FILES['async-upload']['name'] ) );

		/* Read the field's own rules straight off the published structure: the
		 * size ceiling the form owner typed into the builder, and the accepted
		 * file types behind whichever "Acceptable file types" option they chose.
		 * Both used to be enforced in the browser only, which made a direct
		 * POST ignore them entirely.
		 *
		 * The reply box takes neither: it has no field definition, so it keeps
		 * the global allow-list, matching the "allformat" check its own client
		 * runs. Upload_Guard::field_extensions() owns that decision. */
		$field_max_mb = is_array($field_definition) && isset($field_definition['max_fsize'])
			&& is_numeric($field_definition['max_fsize']) && floatval($field_definition['max_fsize']) > 0
			? floatval($field_definition['max_fsize'])
			: null;

		$field_extensions = \Emsfb\Upload_Guard::field_extensions(
			$field_definition,
			$upload_context['source']
		);

		$upload_context['max_mb']           = $field_max_mb;
		$upload_context['field_extensions'] = $field_extensions;

		/* Size, then extension allow-list, then the real sniffed MIME. Replaces
		 * the old gate that trusted the client-declared Content-Type. */
		$validation = \Emsfb\Upload_Guard::validate_file($_FILES['async-upload'], $upload_context);
		if ($validation !== true) {
			\Emsfb\Upload_Guard::quota_release($upload_context);
			wp_send_json_success($this->upload_rejected_response_efb($validation), 200);
		}

		$async_file_name = isset($_FILES['async-upload']['name']) ? sanitize_file_name( wp_unslash( $_FILES['async-upload']['name'] ) ) : '';
		$async_file_tmp  = isset($_FILES['async-upload']['tmp_name']) ? $_FILES['async-upload']['tmp_name'] : '';
		$async_file_type = isset($_FILES['async-upload']['type']) ? sanitize_text_field( wp_unslash( $_FILES['async-upload']['type'] ) ) : '';

		// F07 §11: a random name from WordPress' generator (str_shuffle is not a secure source).
		$name = 'efb-PLG-'. wp_date("ymd"). '-'.wp_generate_password(12, false, false).'.'.strtolower(pathinfo($async_file_name, PATHINFO_EXTENSION));

		/* Redundant with the allow-list above, kept as a second net so that a
		 * future allow-list entry cannot quietly re-admit an executable. */
		if (\Emsfb\Upload_Guard::is_blocked_extension(\Emsfb\Upload_Guard::extension_of($name))) {
			\Emsfb\Upload_Guard::quota_release($upload_context);
			wp_send_json_success($this->upload_rejected_response_efb(\Emsfb\Upload_Guard::type_message()), 200);
		}

		$file_contents = emsfb_read_file_efb($async_file_tmp);
		if ($file_contents === false) {
			\Emsfb\Upload_Guard::quota_release($upload_context);
			$response = array( 'success' => false, 'error' => $this->lanText["errorFilePer"]);
			wp_send_json_success($response,200);
		}
		// F07 §7.4: the private folder for a field set to "private"; the uploads folder otherwise
		// (a Media Library field's files become attachments when the entry is stored).
		$store_mode = $is_form_upload && class_exists('\\Emsfb\\Uploads') ? \Emsfb\Uploads::config($field_definition)['file_store'] : '';
		$upload = class_exists('\\Emsfb\\Uploads') ? \Emsfb\Uploads::store_upload($name, $file_contents, $store_mode) : wp_upload_bits($name, null, $file_contents);
		if (!is_array($upload) || !empty($upload['error']) || empty($upload['url'])) {
			\Emsfb\Upload_Guard::quota_release($upload_context);
			wp_send_json_success($this->upload_rejected_response_efb(\Emsfb\Upload_Guard::type_message()), 200);
		}
		if(is_ssl()==true){
			$upload['url'] = str_replace('http://', 'https://', $upload['url']);
		}

		/* Charged only now, so nothing above spends a visitor's allowance. The
		 * ledger entry lets the daily sweeper remove this file if the form is
		 * never actually submitted. */
		if (!empty($upload['file'])) {
			if (!$is_form_upload && !\Emsfb\Upload_Guard::reserve_response_attachment($upload['file'], $response_scope['message_id'], $response_scope['track'])) {
				/* A response file without a ticket reservation must never be
				 * returned to the browser: otherwise it could be attached to a
				 * different conversation during the reservation outage. */
				if (function_exists('wp_delete_file')) wp_delete_file($upload['file']);
				\Emsfb\Upload_Guard::quota_release($upload_context);
				wp_send_json_success($this->upload_rejected_response_efb(esc_html__('The response attachment could not be secured. Please try again.','easy-form-builder')), 200);
			}
			\Emsfb\Upload_Guard::track_pending_upload($upload['file'], $is_form_upload ? $fid : 0, $is_form_upload ? $_POST['id'] : '');
		}
		$stored_name = !empty($upload['file']) ? wp_basename($upload['file']) : $name;

		/* wp_handle_upload() also returns the absolute server path in 'file';
		 * the browser only needs the address. */
		/* F07: ut binds the stored file to this form, field and session (checked at submit,
		 * never stored); size is the server's own count. */
		$response = array( 'success' => true  ,'ID'=>"id" , "file"=>array('url' => $upload['url'], 'type' => $upload['type'] ?? '') ,"name"=>$stored_name ,'type'=>$async_file_type);
		if ($is_form_upload) {
			$response['ut'] = \Emsfb\Upload_Guard::issue_upload_token($stored_name, $fid, $_POST['id'], \Emsfb\Upload_Guard::token_bucket($upload_context['sid'], $upload_context['ip']));
			$response['size'] = !empty($upload['file']) ? (int) @filesize($upload['file']) : 0;
		}
		wp_send_json_success($response,200);
	}
	public function set_rMessage_id_Emsfb_api($data_POST_) {
		$data_POST = $data_POST_->get_json_params();
		$reply_key='';
		$replay=\Emsfb\Form_Runtime::replay('reply',0,is_array($data_POST)?$data_POST:array());
		if (is_wp_error($replay)) wp_send_json_error(array('code'=>$replay->get_error_code(),'m'=>$replay->get_error_message()),$replay->get_error_data()['status']);
		if ($replay instanceof \WP_REST_Response) wp_send_json($replay->get_data(),$replay->get_status());
		$this->text_ = empty($this->text_)==false ? $this->text_ = ['error400','hdnBadge','atcfle','tfnapca','clcdetls','vmgs','required','mcplen','mmxplen','mxcplen','mmplen','offlineSend','settingsNfound','error405','error403','videoDownloadLink','downloadViedo','pleaseEnterVaildValue','errorSomthingWrong','nAllowedUseHtml','guest','messageSent','MMessageNSendEr',
        'youRecivedNewMessage','trackNo','WeRecivedUrM','thankFillForm','msgdml','spprt','newMessageReceived','sxnlex','msgSndBut','smsWPN','errorCaptcha','captchaExpired','errorMRobot','replyTooMany','cpChallenge','replyWaitFor','replyReady']: $this->text_;
		if($this->efbFunction===null) $this->efbFunction = get_efbFunction();
		$this->lanText= $this->efbFunction->text_efb($this->text_);
		$rsp_by = isset($data_POST['user_type']) ?  sanitize_text_field($data_POST['user_type']) :'guest';
		$sc = isset($data_POST['sc']) ? sanitize_text_field($data_POST['sc']) : 'null';
		/* `sc` only ever carries a claim to an emailed admin capability token,
		 * and 'null' is the sole "absent" marker the guards below understand.
		 * Since the response viewer began reading the code out of
		 * ajax_object_efm, the browser sends the key on every reply - as an
		 * empty string for an ordinary visitor on a plain ?track= link. Left
		 * unnormalised, that blank claim was verified against an email_key the
		 * site may never have been given, and every public reply came back as
		 * E400 "security session expired". */
		if ($sc === '') $sc = 'null';
		$track = isset($data_POST['track']) && is_scalar($data_POST['track']) ? sanitize_text_field($data_POST['track']) : '';

		$this->id = isset($data_POST['id']) && is_scalar($data_POST['id']) ? sanitize_text_field($data_POST['id']) : '';
		$by ="";
		/* The composer always sends the reply as a JSON string; anything else
		 * (an array from a hand-built request) used to reach isHTML()'s
		 * preg_match() and fatal. */
		if(empty($data_POST['message']) || !is_string($data_POST['message'])){
			$response = array( 'success' => false , "m"=>$this->lanText['pleaseEnterVaildValue']);
			wp_send_json_success($response,200);
		}
		if(empty($this->id) ){
			$response = array( 'success' => false , "m"=>$this->lanText['errorSomthingWrong']);
			wp_send_json_success($response,200);
		}
		if($this->isHTML($data_POST['message'])){
			$response = array( 'success' => false , "m"=>$this->lanText['nAllowedUseHtml']);
			wp_send_json_success($response,200);
		}
		 $page_id = isset($data_POST['page_id']) ? absint($data_POST['page_id']) : 0;
		$cache_plugins = get_option('emsfb_cache_plugins','0');
		/* Only the raw string is usable below: other methods - this one
		 * included - keep the decoded object in $this->setting, and reading
		 * that answered every later reply with "Settings not found". */
		$r= is_string($this->setting) && $this->setting !== '' ? $this->setting: get_setting_Emsfb('raw');
		// Defined on every path: with email sending off (the default on a new
		// install) the reply further down read an undefined variable.
		$email_actived = false;

		if(gettype($r)=="string"){
			$r =\emsfb_json_normalize_efb($r);
			$setting =json_decode($r);
			$this->setting = $setting;

			if(emsfb_is_email_sending_enabled_efb($setting))  $email_actived = true;
			$secretKey=isset($setting->secretKey) && strlen($setting->secretKey)>5 ?$setting->secretKey:null ;
			$email = isset($setting->emailSupporter) && strlen($setting->emailSupporter)>5 ?$setting->emailSupporter :null  ;
			$pro = intval(get_option('emsfb_pro'));
			$pro = $pro==1 || $pro == 3 ? true : false;
			$email_key = isset($setting->email_key) && strlen($setting->email_key)>5 ?$setting->email_key:null ;
			if($sc!='null' && $email_key==null){
				$response = array( 'success' => false , "m"=>$this->lanText['error400']);
				wp_send_json_success($response,200);
			}
			$response = isset($data_POST['valid']) ? sanitize_text_field($data_POST['valid']) : '';
			$id;
				$id=number_format(sanitize_text_field($data_POST['id']));
				$m=sanitize_text_field($data_POST['message']);
				/* The reply composer sends its text as-is, so a straight double
				 * quote arrives JSON-escaped (\"). Stripping every backslash
				 * before decoding turned that into invalid JSON, json_decode()
				 * returned null and array_values(null) below ended the request
				 * with a PHP fatal - the browser only saw "HTTP 500" and the
				 * reply was lost. Decode the payload as sent first; the stripped
				 * form stays as a fallback for older clients. */
				$message = json_decode($m);
				if (!is_array($message)) $message = \emsfb_json_decode_efb($m);
				if (!is_array($message) || empty($message)) {
					$response = array( 'success' => false , "m"=>$this->lanText['pleaseEnterVaildValue']);
					wp_send_json_success($response,200);
				}
				$valobj=[];
				$stated=1;
				/* Every reply row is rebuilt from an allow-list. Only the message
				 * text and attachment rows were ever validated; anything else on a
				 * row (its type, a url, a price, a color...) was stored as sent and
				 * later drove the response viewer, e.g. a "media" row whose url was
				 * javascript:. The bundled composer sends exactly these two shapes:
				 *   {id_:'message', name, type:'text', amount, value, by, session, form_id}
				 *   {id_, name, amount, type:'allformat', value:'@file@', url, session, page_id, form_id} */
				$scalar_efb = function ($o, $k) {
					return is_object($o) && isset($o->$k) && is_scalar($o->$k) ? (string) $o->$k : '';
				};
				$rebuilt_efb = array();
				foreach ($message as $k =>$f){
					if($stated==0){break;}
					if (!is_object($f)) { $stated = 0; break; }
					$row_id_efb = $scalar_efb($f, 'id_');
					if($row_id_efb=='captcha_v2'){
						continue;
					}
					$row_type_efb = $scalar_efb($f, 'type');
					if ($row_type_efb === 'allformat') {
						$stated = 0;
						$row_url_efb = $scalar_efb($f, 'url');
						$uploads_efb = function_exists('wp_upload_dir') ? wp_upload_dir() : array();
						$uploads_base_efb = rtrim(isset($uploads_efb['baseurl']) ? (string) $uploads_efb['baseurl'] : '', '/');
						if (!empty($setting->dsupfile) && strlen($row_url_efb) > 5 && $this->is_same_site_url_efb($row_url_efb)
							&& $uploads_base_efb !== ''
							/* Inside the uploads folder; the scheme may differ when an
							 * https rewrite sits in front of an http site URL. */
							&& stripos(preg_replace('#^https?:#i', '', $row_url_efb), preg_replace('#^https?:#i', '', $uploads_base_efb) . '/') === 0) {
							$stated = 1;
							$clean_row_efb = (object) array(
								'id_'     => sanitize_text_field($row_id_efb),
								'name'    => sanitize_text_field($scalar_efb($f, 'name')),
								'amount'  => (int) $scalar_efb($f, 'amount'),
								'type'    => 'allformat',
								'value'   => '@file@',
								'url'     => sanitize_url($row_url_efb),
								'session' => sanitize_text_field($scalar_efb($f, 'session')),
							);
							if (isset($f->page_id)) $clean_row_efb->page_id = absint($scalar_efb($f, 'page_id'));
							if (isset($f->form_id)) $clean_row_efb->form_id = intval($scalar_efb($f, 'form_id'));
							$rebuilt_efb[] = $clean_row_efb;
						}
					} elseif ($row_id_efb === 'message' && isset($f->value) && is_string($f->value)) {
						$clean_row_efb = (object) array(
							'id_'     => 'message',
							'name'    => 'message',
							'type'    => 'text',
							'amount'  => 0,
							'value'   => sanitize_text_field($f->value),
							'by'      => sanitize_text_field($scalar_efb($f, 'by')),
							'session' => sanitize_text_field($scalar_efb($f, 'session')),
						);
						if (isset($f->form_id)) $clean_row_efb->form_id = intval($scalar_efb($f, 'form_id'));
						$rebuilt_efb[] = $clean_row_efb;
					} else {
						$stated = 0;
					}
					if($stated==0){
						$response = array( 'success' => false  , 'm'=>$this->lanText['error405']);
						wp_send_json_success($response,200);
					}
				}
				if ($stated == 0 || empty($rebuilt_efb)) {
					$response = array( 'success' => false  , 'm'=>$this->lanText['error405']);
					wp_send_json_success($response,200);
				}
				$message = $rebuilt_efb;
				$message = array_values($message);
				/* Retain the existing reply storage format for compatibility;
				 * readers preserve JSON escapes and decode the legacy markers. */
				foreach ($message as $row) {
					if (!is_object($row)) continue;
					foreach (get_object_vars($row) as $prop => $val) {
						if (is_string($val) && strpos($val, '"') !== false) $row->$prop = str_replace('"', '@efb@dq#', $val);
					}
				}
				$m = json_encode($message,JSON_UNESCAPED_UNICODE);
				$m = str_replace('"', '\\"', $m);
				$raw_ip_efb = $this->get_ip_address();
				$id = preg_replace('/[,]+/','',$id);
				if(empty($this->db)){
					global $wpdb;
					$this->db = $wpdb;
				}

				$id = intval($id);

				$table_msg = $this->db->prefix . "emsfb_msg_";
				$sql = $this->db->prepare(
					"SELECT content, track, form_id FROM `$table_msg` WHERE msg_id = %d AND track = %s LIMIT 1",
					$id,
					$track
				);
				$value = $this->db->get_results($sql);

				if (empty($value) || !isset($value[0]) || !isset($value[0]->content)) {
					$response = array('success' => false, 'm' => esc_html__('Not allowed to respond to this message.', 'easy-form-builder') . ' E400');
					wp_send_json_success($response, 200);
				}

				// F13: the reply's IP as the entry's form may store it.
				$ip = $this->ip = \Emsfb\Privacy::store_ip($raw_ip_efb, isset($value[0]->form_id) ? intval($value[0]->form_id) : 0);
				$valn = \emsfb_json_normalize_efb($value[0]->content);
				$msg_obj = json_decode($valn, true);

				$vv_ = "";
				if (empty($msg_obj) || !is_array($msg_obj)) {
					$lst = null;
					$link_w = 'null';
				} else {
					$lst = end($msg_obj);
					$link_w = (is_array($lst) && isset($lst['type']) && $lst['type'] == "w_link") ? $lst['value'] : 'null';
				}
				$table_name = $this->db->prefix . "emsfb_rsp_";

				// Server-side admin verification: don't trust client user_type
				$admin_verified_rsp = false;
				if (is_user_logged_in() && current_user_can('administrator')) {
					$admin_verified_rsp = true;
					$rsp_by = 'admin';
				} else if ($sc !== 'null' && !empty($sc) && isset($this->setting->email_key) && strlen($this->setting->email_key) > 3) {
					$expected_sc_rsp = md5($track . $this->setting->email_key);
					if (hash_equals($expected_sc_rsp, $sc)) {
						$admin_verified_rsp = true;
						$rsp_by = 'admin';
					} else {
						$response = array('success' => false, 'm' => $this->lanText['error405']);
						wp_send_json_success($response, 200);
					}
				} else {
					$rsp_by = is_user_logged_in() ? 'user' : 'guest';
				}

				/* F12b D3: a reply that is not the administrator's (signed in, or the e-mailed sc link) passes the
				 * hidden field, the rate limits (10 in 10 minutes per address, 30 an hour per conversation; filter
				 * efb_reply_rate_limits) and, when "CAPTCHA in the response box" is on, the site's CAPTCHA — one
				 * solve is good for 10 minutes of the same reply session. Refused: nothing stored, nothing sent. */
				$rp_actor_efb = $admin_verified_rsp ? 'staff' : $this->reply_actor_efb($id, $track);
				if ($rp_actor_efb !== 'staff') {
					$rp_gate_efb = $this->reply_gate_efb($data_POST, $setting, $track, $raw_ip_efb, $rp_actor_efb === 'owner');
					if ($rp_gate_efb !== null) {
						$rp_out_efb = array('success' => false, 'm' => $rp_gate_efb['m'], 'code' => $rp_gate_efb['code']);
						if (isset($rp_gate_efb['retry_after'])) {
							// Too many replies: 429 with Retry-After; the page says when, keeps the text and counts down.
							$rp_out_efb['retry_after'] = (int) $rp_gate_efb['retry_after'];
							if (!headers_sent()) header('Retry-After: ' . (int) $rp_gate_efb['retry_after']);
							wp_send_json_success($rp_out_efb, 429);
						}
						wp_send_json_success($rp_out_efb, 200);
					}
				}

				// F20-core P10: the storage and the notifications of a reply (also efb_entry_add_reply(), the owner's reply).
				wp_send_json_success($this->entry_reply_store_efb(compact('admin_verified_rsp', 'id', 'track', 'message', 'm', 'ip', 'data_POST', 'value', 'msg_obj', 'link_w', 'setting', 'email_actived', 'pro', 'rsp_by', 'table_name')), 200);
		}else{
			$m = $this->lanText['settingsNfound'] . '</br>' . $this->lanText['MMessageNSendEr'] ;
			$response = array( 'success' => false , "m"=>$m, "by"=>$by);
			wp_send_json_success($response,200);
		}
	}

	/**
	 * F20-core P10: the second half of a reply (forms/response/add, and efb_entry_add_reply() for the owner of an
	 * entry in the customer portal): the entry checked, the attachments, the row stored, the entry's state, the
	 * notifications. $c: admin_verified_rsp, id, track, message (rows), m (stored JSON), ip, data_POST, value (the
	 * entry), msg_obj, link_w, setting, email_actived, pro, rsp_by, table_name. Returns the answer (never exits but
	 * through Form_Runtime's own guard, which a call without a runtime token skips).
	 */
	public function entry_reply_store_efb(array $c) {
		extract($c, EXTR_SKIP); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- the handler's own locals, by name
		$read_s = $admin_verified_rsp ? 1 : 0;
		$by=$this->lanText['guest'];
		$table_emsfb_msg_ = $this->db->prefix . "emsfb_msg_";

		$exists = (int) $this->db->get_var(
			$this->db->prepare(
				"SELECT EXISTS(SELECT 1 FROM `$table_emsfb_msg_` WHERE msg_id = %d AND track = %s LIMIT 1)",
				$id,
				$track
			)
		);

		if (!$exists) {
			return array('success' => false, 'm' => esc_html__('Not allowed to respond to this message.', 'easy-form-builder') . ' E500');
		}
		$response_attachment_urls = $this->response_attachments_are_reserved_efb($message, $id, $track);
		if ($response_attachment_urls === false) {
			return array(
				'success' => false,
				'm' => esc_html__('The response attachment could not be verified. Please attach the file again.', 'easy-form-builder'),
			);
		}
		if($read_s==1){
			if($this->efb_uid > 0) {
				/* Answered with the display name the tracker resolves from
				   rsp_by on the next load, so the card appended right now
				   and the reloaded one credit the same person. */
				$usr_rsp = get_user_by('id',$this->efb_uid);
				$by = $usr_rsp ? $usr_rsp->display_name : $this->lanText['spprt'];
			} else {
				$this->efb_uid = -1;
				$by = $this->lanText['spprt'];
			}
		}
		$guard=\Emsfb\Form_Runtime::begin('reply',0,$data_POST);
		if (is_wp_error($guard)) wp_send_json_error(array('code'=>$guard->get_error_code(),'m'=>$guard->get_error_message()),$guard->get_error_data()['status']);
		if ($guard instanceof \WP_REST_Response) wp_send_json($guard->get_data(),$guard->get_status());
		$reply_key=$guard;
		$reply_inserted = $this->db->insert($table_name, array(
			'ip' => $ip,
			'content' => $m,
			'msg_id' => $id,
			'rsp_by' => $this->efb_uid,
			'read_' => $read_s,
			'date'=>wp_date('Y-m-d H:i:s'),
		));
		if ($reply_inserted === false) {
			\Emsfb\Form_Runtime::abort($reply_key);
			\Emsfb\Request_Health::record('reply',500,'server','storage_failed');
			return array('success' => false, 'm' => $this->lanText['errorSomthingWrong']);
		}
		\Emsfb\Request_Health::mark_saved();
		\Emsfb\Form_Runtime::finish($reply_key,array('success'=>true,'m'=>$this->lanText['messageSent'],'by'=>$by,'track'=>$track,'nonce_msg'=>wp_create_nonce($track)));

		$this->claim_uploaded_files_efb($m);
		if (!empty($response_attachment_urls)) {
			\Emsfb\Upload_Guard::release_response_attachment_reservations($response_attachment_urls);
		}

		$track = isset($value[0]->track) ? $value[0]->track : null;
		if (empty($track)) {
			$response = array('success' => false, 'm' => esc_html__('Invalid Confirmation Code.', 'easy-form-builder')); // PUB-03 (cCodeNFound)
			return $response;
		}

		// The entry's state (F14 read_): staff read it (0, 3 → 1); the visitor's reply on a read or closed entry is a new reply (1, 4 → 3), a new one stays 0; a pending payment (2) stays.
		$table_name = $this->db->prefix . "emsfb_msg_";
		$this->db->query($this->db->prepare("UPDATE `$table_name` SET read_ = %d WHERE msg_id = %d AND read_ IN " . ($read_s ? '(0,3)' : '(1,4)'), $read_s ? 1 : 3, $id));
		$email_usr ="";
		if($this->efb_uid!=0 && $this->efb_uid!==-1){
			$usr= wp_get_current_user();
			$by = $usr->display_name;
			$email_usr = $usr->user_email;
		}

		$form_id = isset($value[0]->form_id) ? intval($value[0]->form_id) : 0;
		if (empty($form_id)) {
			$response = array('success' => false, 'm' => esc_html__('Form not found.', 'easy-form-builder')); // PUB-03 (formNotFound)
			return $response;
		}
		$table_name = $this->db->prefix . "emsfb_form";
		$vald = $this->db->get_results(
			$this->db->prepare(
				"SELECT form_structer ,form_type FROM `$table_name` WHERE form_id = %d",
				$form_id
			)
		);
		$valb =\emsfb_json_normalize_efb($vald[0]->form_structer);
		$valn= json_decode($valb,true);
		$usr;
		$email_noti_ids=[] ;
		$users_email =array();
		$valb=null;
		$email_to = isset($valn[0]["email_to"]) ? $valn[0]["email_to"] : '';
		$emailsId = [];
		if($email_actived){
				foreach($valn as $key=>$val){
					if($val['type']=="email" && isset($val['noti']) && in_array($val['noti'] ,[1,'1',true,'true'],true) ){
						$emailsId[]=$val['id_'];
					}else if ($val['type']=="email" &&  $val['id_']==$email_to ){
						$emailsId[]=$val['id_'];
					}
				}
				if(!empty($emailsId)){
					foreach ($msg_obj as $value) {
						if(isset($value['id_']) && in_array($value['id_'],$emailsId)){
							array_push($users_email,$value["value"]);
						}
					}
				}

		}
		$smsnoti = (isset($valn[0]['smsnoti']) && intval($valn[0]['smsnoti'])==1) ? 1 :0;
		if($smsnoti){
			$phone_numbers=[[],[]];
			if(isset($setting->sms_config) && isset($setting->phnNo) && is_string($setting->phnNo) && strlen($setting->phnNo)>5){
				$phone_numbers[0] =explode(',',$setting->phnNo);
			}
			$have_noti_id=[];

			foreach($valn as $val){
				if($val['type']=="mobile" && isset($val['smsnoti']) && intval($val['smsnoti'])==1){
					array_push($have_noti_id,$val['id_']);
				}
			}

			if(!empty($have_noti_id)){
				foreach ($msg_obj as $value) {
					if($value['type']=="mobile" && in_array($value['id_'],$have_noti_id)){
						array_push($phone_numbers[1],$value['value']);
					}
				}
			}
		$tt = $rsp_by=='admin' ? 'respadmin' : 'resppa';
		if(isset($setting->sms_config) && ($setting->sms_config=="wpsms" || $setting->sms_config=='ws.team') ) {
			// Delivery always goes through WP-SMS for now; ws.team has no gateway implementation yet
			$smsSendResult = $this->send_optional_sms_efb($form_id, $phone_numbers,$link_w,$tt ,'wpsms' ,$track);
			// SMS failures are traced by the adapter; continue to reply email.
		}

		}
		$user_eamil=[[],[],null];
		if (isset($setting->emailSupporter) && strlen($setting->emailSupporter)>5){
			$this->email_list_efb($user_eamil , 0 , $setting->emailSupporter ,true);
		}
		if(isset($setting->femail)) $user_eamil[2]=$setting->femail;
		$email_fa = $valn[0]['email'];
		if (isset($email_fa) && strlen($email_fa)>5){
			$this->email_list_efb($user_eamil , 0 , $email_fa ,true);
		}
		$links=$link_w;
		$email_status =["",""];
				    !empty($users_email) ? $user_eamil[1]= $users_email : 0;
		if($rsp_by=='admin'){
			$email_status[1]= "newMessage";
			$email_status[0] ='respRecivedMessage';
			$user_eamil[0]=[null];
		}else{
			$email_status[1]= "respRecivedMessage";
			$email_status[0] ='newMessage';
		}
		if(emsfb_is_email_sending_enabled_efb($setting)) $this->send_email_Emsfb_($user_eamil,$track,$pro,$email_status,$links ,'null','null');

		$reply_event_type = ($rsp_by == 'admin') ? 'admin_reply' : 'received_reply';
		$this->id = $form_id;
		$this->efb_intgrate_with_3rd_party_services_efb($track, $valobj ?? [], $valn, $reply_event_type);

		$response = array(
		'success' => true , "m"=>$this->lanText['messageSent'] , "by"=>$by,
		'track'=>$track,
		'nonce_msg'=>wp_create_nonce($track));
		// F12b follow-up: until when this guest's CAPTCHA pass lasts (the page hides the box until then).
		if ($this->reply_pass_until_efb > 0) $response['reply_pass_until'] = (int) $this->reply_pass_until_efb;
		return $response;
	}

	public function get_autofilled_list_efb($data_POST_) {
		$data_POST = $data_POST_->get_json_params();
		$data_POST = is_array($data_POST) ? $data_POST : array();
		$fid = sanitize_text_field($data_POST['id'] ?? '');
		if($this->efbFunction===null) $this->efbFunction = get_efbFunction();
		$sid = sanitize_text_field($data_POST['sid'] ?? '');
		$s_sid = $sid === '' ? 0 : $this->efbFunction->efb_code_validate_select($sid, $fid);
		if ($s_sid !=1 || $sid === ''){
			// No alert email here: this route is public, and one email per bad
			// request would let anyone flood the administrator's inbox. (The old
			// line meant to send one but was a no-op typo.)
			if (empty($this->lanText) || !isset($this->lanText['sxnlex'])) {
				$this->lanText = $this->efbFunction->text_efb(['sxnlex']);
			}
			$m = $this->lanText['sxnlex'] ?? esc_html__('Error! Please try again later.', 'easy-form-builder');
			$response = array( 'success' => false  , 'm'=>$m );
			wp_send_json_success($response,200);
		}
		$page_id = sanitize_text_field($data_POST['page_id'] ?? '');
		$cache_plugins = get_option('emsfb_cache_plugins','0');

		$path =  EMSFB_PLUGIN_DIRECTORY . 'vendor/autofill/autofillefb.php';
		$path_exists = file_exists($path);
		if($path_exists){

			require_once $path;
			$autofill = new autofillefb();
		}else{
			$response = array('success' => false, 'm' => 'autofilled add-on not found');
			wp_send_json_success($response, 200);
		}

		$autofill->get_autofill_api_efb($data_POST);
	}
	private function efb_conditional_sorted_rules($rules) {
		if (!is_array($rules)) return [];
		$clean = [];
		foreach ($rules as $position => $rule) {
			if (!is_array($rule) || (isset($rule['enabled']) && !$rule['enabled'])) continue;
			if (empty($rule['conditions']['items']) || !is_array($rule['conditions']['items'])) continue;
			$rule['_position'] = $position;
			$rule['priority'] = isset($rule['priority']) ? intval($rule['priority']) : 10;
			$clean[] = $rule;
		}
		usort($clean, function($a, $b) {
			if ($a['priority'] === $b['priority']) return $a['_position'] - $b['_position'];
			return $a['priority'] - $b['priority'];
		});
		return $clean;
	}

	/* Highest step number of the current form; a submission always arrives from
	 * the last step, so source:'current_step' conditions compare against it. */
	private $efb_conditional_max_step = 1;

	/** URL parameters the browser sent with this submission (null: none sent, use the Referer). */
	private $efb_request_query_efb = null;

	/* The form and the rows the current rule pass is reading, kept so the
	 * add-on's validator can be handed the option index and the payment rows it
	 * needs. Set by efb_conditional_values_map(), which every rule scope calls
	 * before evaluating anything. */
	private $efb_conditional_form = null;
	private $efb_conditional_rows = array();

	private function efb_conditional_values_map($form_fields_array, $submitted_values) {
		$max_step = 0;
		foreach ((array) $form_fields_array as $item) {
			if (is_array($item) && strtolower((string)($item['type'] ?? '')) === 'step' && isset($item['step']) && is_numeric($item['step'])) {
				$max_step = max($max_step, (int) $item['step']);
			}
		}
		$this->efb_conditional_max_step = $max_step > 0 ? $max_step : 1;
		$this->efb_conditional_form = is_array($form_fields_array) ? $form_fields_array : null;
		// F10-C: notification, confirmation and webhook rules read a rich answer as its text (contains, equals …).
		if (is_array($submitted_values) && class_exists('\\Emsfb\\Layout')) {
			foreach ($submitted_values as $rich_i_efb => $rich_r_efb) {
				if (is_array($rich_r_efb) && isset($rich_r_efb['fmt']) && $rich_r_efb['fmt'] === 'html') $submitted_values[$rich_i_efb]['value'] = \Emsfb\Layout::row_text($rich_r_efb);
			}
		}
		$this->efb_conditional_rows = is_array($submitted_values) ? $submitted_values : array();

		if (class_exists('Emsfb\\Emsfb_Logic_Validator')) {
			$validator = new \Emsfb\Emsfb_Logic_Validator();
			if (is_callable(array($validator, 'build_values_map'))) {
				try {
					$rpt_vals_efb = $validator->build_values_map($form_fields_array, $submitted_values);
					// F09: a group is its number of rows, a child the list of its rows' values (an add-on that does it already is left as it is).
					return class_exists('\\Emsfb\\Repeater') ? \Emsfb\Repeater::logic_values($form_fields_array, $submitted_values, $rpt_vals_efb) : $rpt_vals_efb;
				} catch (\Throwable $error) {
					// Fall through to the built-in values map.
				}
			}
		}

		$values = [];
		// F07 §10: an upload field's value is how many files it holds ("0", "2"), so is_empty,
		// not_empty and the number comparisons work on a field of several files.
		$this->efb_conditional_upload_ids = array();
		foreach ((array) $form_fields_array as $item) {
			if (is_array($item) && isset($item['id_'], $item['type']) && in_array($item['type'], array('file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder'), true)) {
				$this->efb_conditional_upload_ids[(string) $item['id_']] = true;
				$values[(string) $item['id_']] = '0';
			}
		}
		foreach ($submitted_values as $row) {
			if (!is_array($row) || empty($row['id_'])) continue;
			$field_id = (string) $row['id_'];
			$type = strtolower((string)($row['type'] ?? ''));
			if (isset($this->efb_conditional_upload_ids[$field_id])) {
				if (($row['value'] ?? '') === '@file@' && is_string($row['url'] ?? null) && $row['url'] !== '') $values[$field_id] = (string) ((int) $values[$field_id] + 1);
				continue;
			}
			if (strpos($type, 'checkbox') !== false) {
				if (!isset($values[$field_id]) || !is_array($values[$field_id])) $values[$field_id] = [];
				$option = $row['id_ob'] ?? ($row['value'] ?? '');
				if ($option !== '' && !in_array($option, $values[$field_id], true)) $values[$field_id][] = $option;
				continue;
			}
			if ($type === 'yesno') {
				$value = (string)($row['id_ob'] ?? ($row['value'] ?? ''));
				$values[$field_id] = ($value === $field_id . '_1' || strtolower($value) === 'yes' || $value === '1') ? 'yes' : (($value === $field_id . '_2' || strtolower($value) === 'no' || $value === '0') ? 'no' : '');
				continue;
			}
			if (strpos($type, 'radio') !== false) {
				$values[$field_id] = $row['id_ob'] ?? ($row['value'] ?? '');
				continue;
			}
			if (strpos($type, 'multiselect') !== false) {
				$raw = $row['value'] ?? '';
				$values[$field_id] = is_array($raw) ? array_values(array_filter($raw)) : array_values(array_filter(array_map('trim', explode('@efb!', (string)$raw))));
				continue;
			}
			// F05: a ranking is its choice ids in order (a rule "is first" reads the list's first id).
			if ($type === 'ranking') {
				$values[$field_id] = isset($row['ids']) && is_string($row['ids']) ? array_values(array_filter(array_map('trim', explode(',', $row['ids'])), 'strlen')) : array();
				continue;
			}
			$values[$field_id] = $row['value'] ?? '';
		}
		// F09: a group is its number of rows, a child the list of its rows' values.
		return class_exists('\\Emsfb\\Repeater') ? \Emsfb\Repeater::logic_values($form_fields_array, $submitted_values, $values) : $values;
	}

	/**
	 * Notification / confirmation / webhook rules carry the same condition shape
	 * as field rules, so they must answer the same way. The add-on's validator
	 * is the one evaluator that resolves an option id_ to the value a row
	 * actually stores — without it, a rule the UI built on a select or
	 * multiselect option compared an id against the visible text and never
	 * matched, so the email was never sent, the conditional thank-you never
	 * appeared and the webhook was never called. The local implementation below
	 * stays as the fallback for a site whose logic add-on is not installed.
	 *
	 * @param array $group  Condition group as stored on the rule.
	 * @param array $values Values map from efb_conditional_values_map().
	 */
	private function efb_evaluate_conditional_group($group, $values) {
		if (is_array($this->efb_conditional_form) && class_exists('Emsfb\\Emsfb_Logic_Validator')) {
			$validator = new \Emsfb\Emsfb_Logic_Validator();
			// Logic add-on builds before 4.2 declare this method private; a stale
			// build must fall back instead of fataling the submission.
			if (is_callable(array($validator, 'evaluate_condition_group'))) {
				try {
					$validator->set_environment($this->efb_conditional_environment_for_validator());
					return (bool) $validator->evaluate_condition_group(
						$this->efb_conditional_form,
						$group,
						$values,
						$this->efb_conditional_rows
					);
				} catch (\Throwable $error) {
					// Fall through to the built-in evaluator.
				}
			}
		}
		return $this->efb_evaluate_conditional_group_fallback($group, $values);
	}

	private function efb_evaluate_conditional_group_fallback($group, $values) {
		$items = isset($group['items']) && is_array($group['items']) ? $group['items'] : [];
		if (empty($items)) return false;
		$result = false;
		foreach ($items as $index => $item) {
			$is_group = is_array($item) && (($item['type'] ?? '') === 'group' || isset($item['items']));
			$matched = $is_group ? $this->efb_evaluate_conditional_group_fallback($item, $values) : $this->efb_evaluate_conditional_condition($item, $values);
			if ($index === 0) {
				$result = $matched;
				continue;
			}
			$connector = strtoupper((string)($item['connector'] ?? ($group['operator'] ?? 'AND'))) === 'OR' ? 'OR' : 'AND';
			$result = $connector === 'OR' ? ($result || $matched) : ($result && $matched);
		}
		/* negate turns AND into NAND, OR into NOR, and a single item into NOT. */
		return !empty($group['negate']) ? !$result : $result;
	}

	/**
	 * Request environment for non-field condition sources in notification /
	 * confirmation / webhook rules: query params from the page the form was
	 * submitted from, plus the real WordPress user state.
	 */
	private function efb_conditional_environment() {
		$env = ['query' => [], 'user' => ['logged_in' => false, 'roles' => []]];
		$referer = function_exists('wp_get_referer') ? wp_get_referer() : '';
		if (is_array($this->efb_request_query_efb)) {
			$env['query'] = $this->efb_request_query_efb;
		} elseif (is_string($referer) && $referer !== '') {
			$query_string = (string) (function_exists('wp_parse_url') ? wp_parse_url($referer, PHP_URL_QUERY) : parse_url($referer, PHP_URL_QUERY)); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- outside WordPress only
			if ($query_string !== '') parse_str($query_string, $env['query']);
		}
		if (function_exists('is_user_logged_in') && is_user_logged_in()) {
			$env['user']['logged_in'] = true;
			$env['user']['roles'] = array_values((array) wp_get_current_user()->roles);
		}
		return $env;
	}

	/* The request environment in the shape the add-on validator expects. A
	 * submission always arrives from the last step, which is what current_step
	 * means for a rule that runs after submit. */
	private function efb_conditional_environment_for_validator() {
		$env = $this->efb_conditional_environment();
		$env['current_step'] = $this->efb_conditional_max_step;
		return $env;
	}

	private function efb_evaluate_conditional_condition($condition, $values) {
		if (!is_array($condition) || empty($condition['field_id'])) return false;
		$field_id = (string) $condition['field_id'];
		$compare = (string)($condition['compare'] ?? 'is');
		$expected = $condition['value'] ?? '';
		$source = (string)($condition['source'] ?? 'field');

		if ($source === 'query_param' || $source === 'user' || $source === 'current_step') {
			$env = $this->efb_conditional_environment();
			if ($source === 'query_param') {
				$param = (string)($condition['param'] ?? $field_id);
				$query_value = isset($env['query'][$param]) ? $env['query'][$param] : '';
				$value = is_array($query_value) ? implode(',', $query_value) : $query_value;
			} elseif ($source === 'user') {
				if ($field_id === 'role') {
					$roles = array_map('strtolower', array_map('strval', $env['user']['roles']));
					$expected_role = strtolower(trim((string)(is_array($expected) ? implode(',', $expected) : $expected)));
					$has_role = in_array($expected_role, $roles, true);
					if ($compare === 'is') return $has_role;
					if ($compare === 'is_not') return !$has_role;
					if ($compare === 'is_empty') return count($roles) === 0;
					if ($compare === 'is_not_empty') return count($roles) > 0;
					$value = implode(' ', $roles);
				} else {
					$value = !empty($env['user']['logged_in']) ? 'yes' : 'no';
				}
			} else {
				/* current_step: a submission always arrives from the last step */
				$value = (string) $this->efb_conditional_max_step;
			}
		}

		$spellings = null;
		if ($source !== 'query_param' && $source !== 'user' && $source !== 'current_step') {
			$value = array_key_exists($field_id, $values) ? $values[$field_id] : '';
			/* The builder writes a choice condition as the OPTION'S id_, while a
			 * row may record either that id or the visible text. Without
			 * resolving the two spellings against each other a select or
			 * multiselect condition compares an id to a label and never matches.
			 * This path only runs when the logic add-on is inactive — the
			 * delegation above covers every other case — but scope rules are
			 * still processed there, so it has to answer the same way. */
			$spellings = $this->efb_conditional_option_spellings($field_id, $expected);
		}

		if (is_array($value)) {
			$expected_scalar = is_array($expected) ? implode(',', $expected) : (string)$expected;
			$wanted = $spellings === null ? array(strtolower(trim($expected_scalar))) : $spellings;
			$present = false;
			foreach ($value as $entry) {
				if (in_array(strtolower(trim((string) $entry)), $wanted, true)) { $present = true; break; }
			}
			if ($compare === 'is') return $present;
			if ($compare === 'is_not') return !$present;
			if ($compare === 'is_empty') return count($value) === 0;
			if ($compare === 'is_not_empty') return count($value) > 0;
			// F09: a repeater child read from outside its group: true when at least one row holds the condition.
			if (class_exists('\\Emsfb\\Repeater') && is_array($this->efb_conditional_form) && \Emsfb\Repeater::is_list_field($this->efb_conditional_form, $field_id)) {
				foreach ($value as $entry) {
					if (!is_array($entry) && $this->efb_evaluate_conditional_condition($condition, array($field_id => (string) $entry))) return true;
				}
				return false;
			}
			$value = implode(' ', array_map('strval', $value));
		}

		/* Equality on a single-value choice field has the same two spellings. */
		if ($spellings !== null && ($compare === 'is' || $compare === 'is_not')) {
			$hit = in_array(strtolower(trim((string) $value)), $spellings, true);
			return $compare === 'is' ? $hit : !$hit;
		}

		$value = trim((string)$value);
		$expected_scalar = is_array($expected) ? implode(',', $expected) : trim((string)$expected);
		$value_lower = strtolower($value);
		$expected_lower = strtolower($expected_scalar);

		if ($compare === 'count_gte' || $compare === 'count_lte') $compare = substr($compare, 6); // ADD-03: an upload field's count
		switch ($compare) {
			case 'is': return $value_lower === $expected_lower;
			case 'is_not': return $value_lower !== $expected_lower;
			case 'contains': return strpos($value_lower, $expected_lower) !== false;
			case 'not_contains': return strpos($value_lower, $expected_lower) === false;
			case 'starts_with': return strpos($value_lower, $expected_lower) === 0;
			case 'ends_with':
				$length = strlen($expected_lower);
				return $length === 0 || substr($value_lower, -$length) === $expected_lower;
			case 'gt': return is_numeric($value) && is_numeric($expected_scalar) && (float)$value > (float)$expected_scalar;
			case 'gte': return is_numeric($value) && is_numeric($expected_scalar) && (float)$value >= (float)$expected_scalar;
			case 'lt': return is_numeric($value) && is_numeric($expected_scalar) && (float)$value < (float)$expected_scalar;
			case 'lte': return is_numeric($value) && is_numeric($expected_scalar) && (float)$value <= (float)$expected_scalar;
			/* The amount lives on the payment row too, so these cannot reuse the
			 * plain numeric comparison above. */
			case 'amount_eq': case 'amount_gt': case 'amount_lt':
				$amount = $this->efb_conditional_payment_state($field_id, 'amount');
				if ($amount === null || !is_numeric($expected_scalar)) return false;
				if ($compare === 'amount_eq') return abs($amount - (float)$expected_scalar) < 0.00001;
				return $compare === 'amount_gt' ? $amount > (float)$expected_scalar : $amount < (float)$expected_scalar;
			case 'between':
			case 'not_between':
				$range = is_array($expected) ? $expected : preg_split('/\s*,\s*/', $expected_scalar);
				/* Numeric operators never match a non-numeric value: an empty budget is
				 * neither inside nor outside the range, so not_between must not fire. */
				if (count($range) < 2 || !is_numeric($value) || !is_numeric($range[0]) || !is_numeric($range[1])) return false;
				$inside = (float)$value >= (float)$range[0] && (float)$value <= (float)$range[1];
				return $compare === 'between' ? $inside : !$inside;
			case 'is_empty': return $value === '' || ($value === '0' && isset($this->efb_conditional_upload_ids[(string) $field_id]));
			case 'is_not_empty': return $value !== '' && !($value === '0' && isset($this->efb_conditional_upload_ids[(string) $field_id]));
			/* Whether a payment went through is recorded on the ROW (status,
			 * gateway reference), not in the field's own value — reading the
			 * value alone called an unpaid gateway field "paid" whenever it
			 * carried a price. */
			case 'is_paid': return $this->efb_conditional_payment_state($field_id, 'paid');
			case 'is_not_paid': return !$this->efb_conditional_payment_state($field_id, 'paid');
			// F06: date operators through the calendar engine (the start of a range or list, "today+N",
			// the site's today); the same answers as the logic add-on and EFBCalendar.rules.logicCompare.
			case 'date_weekday_is':
			case 'date_age_gte':
			case 'date_age_lte':
			case 'date_within_next':
			case 'date_range_nights_gte':
			case 'date_range_nights_lte':
				return class_exists('\\Emsfb\\Calendar') ? (bool) \Emsfb\Calendar::logic_compare($compare, $value, $expected) : false;
			case 'date_before':
			case 'date_after':
				if (class_exists('\\Emsfb\\Calendar')) return (bool) \Emsfb\Calendar::logic_compare($compare, $value, $expected);
				$value_ts = $this->efb_conditional_date_ts($value);
				$expected_ts = $this->efb_conditional_date_ts($expected_scalar);
				if ($value_ts === null || $expected_ts === null) return false;
				return $compare === 'date_before' ? $value_ts < $expected_ts : $value_ts > $expected_ts;
			case 'date_between':
				if (class_exists('\\Emsfb\\Calendar')) return (bool) \Emsfb\Calendar::logic_compare($compare, $value, $expected);
				$date_range = is_array($expected) ? $expected : preg_split('/\s*,\s*/', $expected_scalar);
				if (count($date_range) < 2) return false;
				$ts = $this->efb_conditional_date_ts($value);
				$from_ts = $this->efb_conditional_date_ts($date_range[0]);
				$to_ts = $this->efb_conditional_date_ts($date_range[1]);
				if ($ts === null || $from_ts === null || $to_ts === null) return false;
				return $ts >= $from_ts && $ts <= $to_ts;
			default: return false;
		}
	}

	/**
	 * Whether a gateway field was actually paid, and for how much, read from the
	 * submitted rows. Mirrors the add-on validator so the two answer alike; used
	 * only on the fallback path, when the logic add-on is inactive.
	 *
	 * @param string $field_id Payment field id.
	 * @param string $want     'paid' for a boolean, 'amount' for a float or null.
	 */
	private function efb_conditional_payment_state($field_id, $want) {
		$paid_states = array('paid', 'succeeded', 'success', 'completed', 'complete', 'approved', 'captured', 'authorized');
		$payment_types = array('payment', 'stripe', 'paypal', 'persiapay');
		$paid = false;
		$amount = null;

		foreach ((array) $this->efb_conditional_rows as $row) {
			if (!is_array($row)) continue;
			$row_type = strtolower((string)($row['type'] ?? ''));
			$is_target = (string)($row['id_'] ?? '') === (string) $field_id;
			if (!$is_target && !in_array($row_type, $payment_types, true)) continue;

			foreach (array('payment_status', 'status', 'state') as $key) {
				if (isset($row[$key]) && in_array(strtolower((string) $row[$key]), $paid_states, true)) $paid = true;
			}
			if (!empty($row['paymentIntent']) || !empty($row['transaction_id']) || !empty($row['refId']) || !empty($row['authority'])) {
				$paid = true;
			}
			/* `amount` is the field's ordering index in an EFB row, and the row a
			 * gateway pushes after a charge sets it to 0 — the paid figure lives
			 * in paymentAmount (and value). Most specific key wins. */
			$row_amount = null;
			$keys = in_array($row_type, $payment_types, true)
				? array('paymentAmount', 'paid_amount', 'total', 'price', 'value', 'amount')
				: array('paymentAmount', 'paid_amount', 'total', 'price', 'amount');
			foreach ($keys as $key) {
				if (isset($row[$key]) && is_numeric($row[$key])) { $row_amount = (float) $row[$key]; break; }
			}
			if ($row_amount !== null) $amount = $row_amount;
		}
		return $want === 'paid' ? $paid : $amount;
	}

	/**
	 * Every lowercase spelling that means "this option", for a choice condition.
	 * Returns null when the field has no options, so non-choice fields keep the
	 * ordinary text comparison.
	 */
	private function efb_conditional_option_spellings($field_id, $expected) {
		if (!is_array($this->efb_conditional_form)) return null;
		if (is_array($expected)) $expected = implode(',', $expected);
		$expected = (string) $expected;

		$options = array();
		foreach ($this->efb_conditional_form as $item) {
			if (!is_array($item) || ($item['type'] ?? '') !== 'option') continue;
			if ((string)($item['parent'] ?? '') !== (string) $field_id) continue;
			$options[(string)($item['id_'] ?? '')] = (string)($item['value'] ?? '');
		}
		if (!$options) return null;

		$spellings = array();
		$add = function ($candidate) use (&$spellings) {
			$text = strtolower(trim((string) $candidate));
			if ($text !== '' && !in_array($text, $spellings, true)) $spellings[] = $text;
		};
		$add($expected);
		foreach ($options as $option_id => $option_text) {
			if ($option_id === $expected) $add($option_text);
			if ($option_text === $expected) $add($option_id);
		}
		return $spellings;
	}

	/* Timestamp for a date string, or null when unparseable (never matches). */
	private function efb_conditional_date_ts($value) {
		// F06: an advanced date range / list compares by its first date.
		$text = trim((string) preg_split('#[/,]#', (string) $value)[0]);
		if ($text === '') return null;
		$parsed = strtotime(strlen($text) === 10 ? $text . ' 00:00:00' : $text);
		return $parsed === false ? null : $parsed;
	}

	/* ------------------------------------------------------------------ F08 smart tags on submit */

	/** The trusted smart-tag context of this submission (null until a form with tags or hidden fields is sent). */
	private $smart_ctx_efb = null;
	/** Hidden fields of the submitted form, id => field row. */
	private $smart_hidden_efb = array();
	/** The request of this submission (for a context built after the field loop). */
	private $smart_req_efb = array();

	/** The context of this submission: the server's own values, the request only for visitor tags. */
	private function smart_context_efb($form_fields_array, $request_data) {
		if ($this->smart_ctx_efb !== null) return $this->smart_ctx_efb;
		if (!class_exists('\\Emsfb\\Smart_Tags') || !is_array($form_fields_array)) return null;
		$url = isset($request_data['url']) && is_string($request_data['url']) && $this->is_same_site_url_efb($request_data['url']) ? $request_data['url'] : '';
		$this->smart_ctx_efb = \Emsfb\Smart_Tags::submit_context($form_fields_array, (int) $this->id, array(
			'query'   => is_array($this->efb_request_query_efb) ? $this->efb_request_query_efb : array(),
			'url'     => $url,
			'page_id' => isset($request_data['page_id']) && is_numeric($request_data['page_id']) ? (int) $request_data['page_id'] : 0,
			// F13: {ip} as this form may store it (as is, anonymized, or '').
			'ip'      => class_exists('\\Emsfb\\Privacy') ? \Emsfb\Privacy::store_ip($this->get_ip_address(), (int) $this->id) : '',
			// SPLIT §10.6: the address an add-on's server-side namespace may look up (Visitor Country); never stored.
			'visitor_ip' => class_exists('\\Emsfb\\Client_IP') ? (string) \Emsfb\Client_IP::get() : (string) $this->get_ip_address(),
		));
		return $this->smart_ctx_efb;
	}

	/**
	 * F08: every hidden field of the form gets one row with the server's value. Server tags (user, ip, uid,
	 * date, post, form, site, page id / title) and fixed texts are rebuilt and the posted copy is ignored;
	 * visitor tags (get, cookie, page url / path) come from this request, the posted (cleaned) copy only when the
	 * request has nothing ({ref}, a resume link); a prefill_key in the request wins over the template. A row the
	 * browser did not send (no JavaScript) is made here. Rows for an empty value are not kept.
	 */
	private function smart_hidden_rows_efb($form_fields_array, $submitted_values, $request_data) {
		if (!class_exists('\\Emsfb\\Smart_Tags') || !is_array($form_fields_array) || !is_array($submitted_values)) return $submitted_values;
		$this->smart_req_efb = is_array($request_data) ? $request_data : array();
		$this->smart_hidden_efb = array();
		foreach ($form_fields_array as $i => $f) {
			if ($i > 0 && is_array($f) && ($f['type'] ?? '') === 'hiddenField' && isset($f['id_']) && is_scalar($f['id_'])) $this->smart_hidden_efb[(string) $f['id_']] = $f;
		}
		if (!$this->smart_hidden_efb) return $submitted_values;
		$ctx = $this->smart_context_efb($form_fields_array, $request_data);
		if ($ctx === null) return $submitted_values;
		$posted = array();
		$rows = array();
		foreach ($submitted_values as $row) {
			if (is_array($row) && isset($row['id_']) && is_scalar($row['id_']) && isset($this->smart_hidden_efb[(string) $row['id_']])) {
				if (!isset($posted[(string) $row['id_']])) $posted[(string) $row['id_']] = isset($row['value']) && is_scalar($row['value']) ? (string) $row['value'] : null;
				continue;
			}
			$rows[] = $row;
		}
		// Field tags read the answers as sent here; smart_hidden_final_efb() reads them again once checked.
		$ctx['values'] = \Emsfb\Smart_Tags::values_of($rows, $ctx['fields']);
		$ctx['ovals'] = \Emsfb\Smart_Tags::ovals_of($rows); // F05
		$query = is_array($this->efb_request_query_efb) ? $this->efb_request_query_efb : array();
		foreach ($this->smart_hidden_efb as $id => $f) {
			$value = \Emsfb\Smart_Tags::hidden_value($f, $ctx, isset($posted[$id]) ? $posted[$id] : null);
			$pk = isset($f['prefill_key']) && is_string($f['prefill_key']) ? $f['prefill_key'] : '';
			if ($pk !== '' && isset($query[$pk]) && (is_scalar($query[$pk]) || is_array($query[$pk]))) {
				$pv = \Emsfb\Smart_Tags::clean_value(is_array($query[$pk]) ? implode(', ', array_filter($query[$pk], 'is_scalar')) : (string) $query[$pk]);
				if ($pv !== '') $value = \Emsfb\Smart_Tags::clean_value(sanitize_text_field($pv));
			}
			$this->smart_hidden_efb[$id]['_value'] = $value;
			if ($value === '') continue;
			$rows[] = array('id_' => $id, 'name' => isset($f['name']) && is_scalar($f['name']) ? (string) $f['name'] : '', 'id_ob' => $id . '_', 'amount' => isset($f['amount']) ? (string) $f['amount'] : '0', 'type' => 'hiddenField', 'value' => $value, 'session' => '', 'form_id' => (string) (int) $this->id);
		}
		return $rows;
	}

	/** After the field loop: {field:…} of hidden values from the checked answers, and the answers for later tags. */
	private function smart_hidden_final_efb($validated_items, $form_fields_array) {
		if (!class_exists('\\Emsfb\\Smart_Tags')) return $validated_items;
		// A form whose messages, e-mail subject or redirect use tags needs the context too.
		if ($this->smart_ctx_efb === null && is_array($form_fields_array) && \Emsfb\Smart_Tags::uses(isset($form_fields_array[0]) ? $form_fields_array[0] : array())) {
			$this->smart_context_efb($form_fields_array, $this->smart_req_efb);
		}
		if ($this->smart_ctx_efb === null) return $validated_items;
		$this->smart_ctx_efb['values'] = \Emsfb\Smart_Tags::values_of($validated_items, $this->smart_ctx_efb['fields']);
		$this->smart_ctx_efb['ovals'] = \Emsfb\Smart_Tags::ovals_of($validated_items); // F05
		$changed = false;
		foreach ($this->smart_hidden_efb as $id => $f) {
			$uses_field = false;
			foreach (\Emsfb\Smart_Tags::tags(isset($f['value']) ? $f['value'] : '') as $t) if ($t['ns'] === 'field') { $uses_field = true; break; }
			if (!$uses_field || !empty($f['prefill_key']) && isset($this->efb_request_query_efb[$f['prefill_key']])) continue;
			$value = \Emsfb\Smart_Tags::hidden_value($f, $this->smart_ctx_efb, null);
			$at = null;
			foreach ($validated_items as $k => $row) if (is_array($row) && isset($row['id_']) && (string) $row['id_'] === (string) $id && ($row['type'] ?? '') === 'hiddenField') { $at = $k; break; }
			if ($at !== null) {
				if ($value === '') unset($validated_items[$at]); else $validated_items[$at]['value'] = $value;
			} elseif ($value !== '') {
				$validated_items[] = array('id_' => $id, 'name' => isset($f['name']) && is_scalar($f['name']) ? (string) $f['name'] : '', 'id_ob' => $id . '_', 'amount' => isset($f['amount']) ? (string) $f['amount'] : '0', 'type' => 'hiddenField', 'value' => $value, 'session' => '', 'form_id' => (string) (int) $this->id);
			}
			$changed = true;
		}
		if ($changed) {
			$validated_items = array_values($validated_items);
			$this->smart_ctx_efb['values'] = \Emsfb\Smart_Tags::values_of($validated_items, $this->smart_ctx_efb['fields']);
			$this->smart_ctx_efb['ovals'] = \Emsfb\Smart_Tags::ovals_of($validated_items); // F05
		}
		return $validated_items;
	}

	/** F08: the context of a stored submission for messages, e-mails and the redirect (with the confirmation code). */
	private function smart_finish_ctx_efb($form_fields_array, $validated_items, $track) {
		if (!class_exists('\\Emsfb\\Smart_Tags') || !is_array($form_fields_array)) return null;
		if ($this->smart_ctx_efb === null) $this->smart_context_efb($form_fields_array, $this->smart_req_efb);
		if ($this->smart_ctx_efb === null) return null;
		if (empty($this->smart_ctx_efb['values']) && is_array($validated_items)) $this->smart_ctx_efb['values'] = \Emsfb\Smart_Tags::values_of($validated_items, $this->smart_ctx_efb['fields']);
		if (empty($this->smart_ctx_efb['ovals']) && is_array($validated_items)) $this->smart_ctx_efb['ovals'] = \Emsfb\Smart_Tags::ovals_of($validated_items); // F05
		$this->smart_ctx_efb['entry'] = \Emsfb\Smart_Tags::entry_of($validated_items, $track); // with {access_id} / {access_name} (F22)
		return $this->smart_ctx_efb;
	}

	/**
	 * F08: the values of the tags of the thank-you texts, resolved by the server (place "message": no ip,
	 * cookie, uid or user:email): {"field:k3x9.value": "pro", "entry:track": "…"}. The page fills its
	 * pieces with these through textContent; nothing for a form without tags there.
	 */
	private function smart_message_values_efb($form_fields_array) {
		if ($this->smart_ctx_efb === null || !class_exists('\\Emsfb\\Smart_Tags')) return array();
		$tm = isset($form_fields_array[0]['thank_you_message']) && is_array($form_fields_array[0]['thank_you_message']) ? $form_fields_array[0]['thank_you_message'] : array();
		$out = array();
		foreach (array('thankYou', 'done') as $k) {
			if (!isset($tm[$k]) || !is_string($tm[$k]) || strpos($tm[$k], '{') === false) continue;
			foreach (\Emsfb\Smart_Tags::tags($tm[$k], true) as $t) {
				$inner = $t['legacy'] ? 'field:' . $t['arg'] : substr($t['raw'], 1, -1);
				if ($t['legacy'] && !isset($this->smart_ctx_efb['fields'][$t['arg']])) continue;
				$out[$inner] = \Emsfb\Smart_Tags::resolve('{' . $inner . '}', $this->smart_ctx_efb, 'text', 'message');
			}
		}
		return $out;
	}

	/** F08: a redirect address with its tags (host kept, values encoded); the address as before without a tag. */
	private function smart_url_efb($url) {
		if (!is_string($url) || strpos($url, '{') === false || !class_exists('\\Emsfb\\Smart_Tags')) return $url;
		return \Emsfb\Smart_Tags::url($url, $this->smart_ctx_efb !== null ? $this->smart_ctx_efb : array('site' => \Emsfb\Smart_Tags::site()), 'redirect');
	}

	/**
	 * Replace {field_id} tokens with the submitted value of that field.
	 * Used for dynamic notification subjects and redirect URLs (PRD C4/C5).
	 * Unknown tokens are removed; array values are joined with a comma.
	 */
	private function efb_replace_field_tokens($text, $values, $url_encode = false) {
		/* F08: one resolver (Smart_Tags) when this submission has its context: a choice gives its label, not the
		 * option id; {ns:…} tags work too; a subject stays on one line. The old rule below otherwise. */
		if ($this->smart_ctx_efb !== null && class_exists('\\Emsfb\\Smart_Tags')) {
			$out = \Emsfb\Smart_Tags::resolve((string) $text, $this->smart_ctx_efb, $url_encode ? 'url_query' : 'subject', $url_encode ? 'redirect' : 'email_admin', array('legacy_drop' => true));
			return $url_encode ? $out : sanitize_text_field($out);
		}
		return preg_replace_callback('/\{([A-Za-z0-9_-]+)\}/', function ($match) use ($values, $url_encode) {
			$value = array_key_exists($match[1], $values) ? $values[$match[1]] : '';
			if (is_array($value)) $value = implode(',', array_map('strval', $value));
			$value = sanitize_text_field((string) $value);
			return $url_encode ? rawurlencode($value) : $value;
		}, (string) $text);
	}

	private function get_conditional_confirmation_result($form_fields_array, $submitted_values) {
		if (empty($form_fields_array[0]['confirmation_rules']) || !is_array($form_fields_array[0]['confirmation_rules'])) return function_exists('apply_filters') ? apply_filters('efb_submit_confirmation', null, $form_fields_array, $submitted_values) : null; // A8
		$values = $this->efb_conditional_values_map($form_fields_array, $submitted_values);
		foreach ($this->efb_conditional_sorted_rules($form_fields_array[0]['confirmation_rules']) as $rule) {
			if (!$this->efb_evaluate_conditional_group($rule['conditions'] ?? [], $values)) continue;
			$action = ($rule['action'] ?? 'message') === 'redirect' ? 'redirect' : 'message';
			if ($action === 'redirect') {
				return [
					'action' => 'redirect',
					/* {field_id} tokens make personalized redirects possible:
					 * https://example.com/thanks?plan={plan}&mail={email}
					 * esc_url_raw, not esc_url: the browser navigates to this value
					 * from JSON, and esc_url's "&#038;" turned every parameter after
					 * the first into a URL fragment. Disallowed protocols are still
					 * stripped. */
					'url' => $this->smart_ctx_efb !== null && class_exists('\\Emsfb\\Smart_Tags')
						? \Emsfb\Smart_Tags::url((string) ($rule['url'] ?? ''), $this->smart_ctx_efb, 'redirect') // F08: host kept, values encoded
						: esc_url_raw($this->efb_replace_field_tokens($rule['url'] ?? '', $values, true)),
					'message' => '',
				];
			}
			$icon = isset($rule['icon']) && is_string($rule['icon']) ? trim($rule['icon']) : '';
			return [
				'action' => 'message',
				'url' => '',
				// F08: tags in a confirmation message from the stored answers, each value escaped; the owner's HTML as before.
				'message' => wp_kses_post($this->smart_ctx_efb !== null && class_exists('\\Emsfb\\Smart_Tags') && is_string($rule['message'] ?? null) && strpos($rule['message'], '{') !== false
					? \Emsfb\Smart_Tags::resolve($rule['message'], $this->smart_ctx_efb, 'html', 'message', array('raw_static' => true, 'legacy_drop' => true))
					: ($rule['message'] ?? '')),
				/* Optional done-screen display overrides (empty string = keep form default) */
				'done' => sanitize_text_field($rule['done'] ?? ''),
				'icon' => preg_match('/^bi-[a-z0-9-]+$/', $icon) ? $icon : '',
				'tracking_label' => sanitize_text_field($rule['tracking_label'] ?? ''),
				'icon_color' => $this->efb_confirmation_hex_color($rule['icon_color'] ?? ''),
				'title_color' => $this->efb_confirmation_hex_color($rule['title_color'] ?? ''),
				'message_color' => $this->efb_confirmation_hex_color($rule['message_color'] ?? ''),
			];
		}
		return null;
	}

	private function efb_confirmation_hex_color($color) {
		$color = is_string($color) ? trim($color) : '';
		return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : '';
	}

	/**
	 * Email debug trace for E2E testing (doc section 17.11). Off by default;
	 * enable with define('EMSFB_EMAIL_DEBUG', true) in wp-config.php. Kept
	 * behind its own switch (not WP_DEBUG) because the lines contain
	 * recipients and message previews.
	 */
	private function efb_email_debug_log($event, array $data) {
		$this->efb_trace('email.' . $event, $data);
	}

	/**
	 * Record one step of the notification-email path.
	 *
	 * Thin wrapper over Emsfb\Email_Trace so a missing trace file (degraded
	 * install) can never fatal a form submission - delivering the form always
	 * outranks logging it.
	 *
	 * @param string $stage Dot-separated step id, e.g. "submit.gate".
	 * @param array  $data  Context for that step.
	 */
	private function efb_trace($stage, array $data = []) {
		if (!class_exists('\Emsfb\Email_Trace')) return;
		\Emsfb\Email_Trace::log($stage, $data);
	}

	/**
	 * Compact one-line-per-row view of a submission array for the trace.
	 *
	 * Only the keys that decide whether a row reaches the notification email:
	 * the identity it is matched on (id_/name), what it renders as (type/value),
	 * and the payment marker. Full rows would blow past the trace's 600-byte
	 * per-string clip and hide exactly what is being looked for.
	 */
	private function efb_trace_rows($rows) {
		if (!is_array($rows)) return gettype($rows);
		$out = [];
		foreach ($rows as $row) {
			// A long form must not turn one trace entry into a wall of text.
			if (count($out) >= 40) { $out[] = ['note' => (count($rows) - 40) . ' more rows not listed']; break; }
			if (!is_array($row) && !is_object($row)) { $out[] = ['raw' => gettype($row)]; continue; }
			$r = (array) $row;
			$out[] = [
				'type'  => $r['type'] ?? null,
				'id_'   => $r['id_'] ?? null,
				'name'  => $r['name'] ?? null,
				'value' => isset($r['value']) && is_scalar($r['value']) ? mb_substr((string) $r['value'], 0, 60) : gettype($r['value'] ?? null),
				'price' => $r['price'] ?? null,
			];
		}
		return $out;
	}

	/**
	 * Send the email of every notification rule that matches this submission.
	 *
	 * @return int How many rules matched and were sent.
	 */
	private function process_conditional_notification_rules($form_fields_array, $submitted_values, $track_code, $is_pro, $url, $status_email) {
		if (empty($form_fields_array[0]['notification_rules']) || !is_array($form_fields_array[0]['notification_rules'])) return 0;
		$matched = 0;
		$values = $this->efb_conditional_values_map($form_fields_array, $submitted_values);
		$content = isset($status_email['content']) ? $status_email['content'] : 'null';
		$type = isset($status_email['type']) ? $status_email['type'] : 'traking_link';
		$rules = $this->efb_conditional_sorted_rules($form_fields_array[0]['notification_rules']);
		$this->efb_email_debug_log('notification-rules', [
			'track' => $track_code,
			'form_id' => intval($this->id),
			'active_rules' => count($rules),
			'values' => $values,
		]);

		foreach ($rules as $rule) {
			$rule_id = isset($rule['id']) ? (string)$rule['id'] : '';
			$recipient = sanitize_email($rule['recipient'] ?? '');
			if ($recipient === '' || !is_email($recipient)) {
				$this->efb_email_debug_log('rule-skipped', [
					'track' => $track_code,
					'rule' => $rule_id,
					'reason' => 'invalid_recipient',
					'recipient_raw' => (string)($rule['recipient'] ?? ''),
				]);
				continue;
			}
			if (!$this->efb_evaluate_conditional_group($rule['conditions'] ?? [], $values)) {
				$this->efb_email_debug_log('rule-not-matched', [
					'track' => $track_code,
					'rule' => $rule_id,
					'recipient' => $recipient,
				]);
				continue;
			}

			$subject = isset($rule['subject']) && trim((string)$rule['subject']) !== '' ? sanitize_text_field($rule['subject']) : ($status_email['subject'] ?? 'null');
			/* {field_id} tokens personalize the subject per submission (PRD C4) */
			// F08: with the submission's context send_email_Emsfb_() resolves the subject once (one pass, no re-parse).
			if ($subject !== '' && $subject !== 'null' && $this->smart_ctx_efb === null) $subject = $this->efb_replace_field_tokens($subject, $values);
			if ($subject === '') $subject = 'null';

			/* Conditional CC/BCC (PRD C4): every extra recipient gets its own copy.
			 * send_email_Emsfb_ has no header channel, so copies are separate sends. */
			$copy_recipients = [];
			foreach (['cc', 'bcc'] as $copy_key) {
				$copy_list = isset($rule[$copy_key]) && is_array($rule[$copy_key]) ? $rule[$copy_key] : [];
				foreach ($copy_list as $copy_email) {
					$copy_email = sanitize_email((string) $copy_email);
					if ($copy_email !== '' && is_email($copy_email) && $copy_email !== $recipient && !in_array($copy_email, $copy_recipients, true)) {
						$copy_recipients[] = $copy_email;
					}
				}
			}

			$this->efb_email_debug_log('rule-matched-send', [
				'track' => $track_code,
				'rule' => $rule_id,
				'priority' => isset($rule['priority']) ? intval($rule['priority']) : 10,
				'recipient' => $recipient,
				'cc_bcc' => $copy_recipients,
				'subject' => $subject,
				'content_preview' => $content === 'null' ? '(default template)' : mb_substr(trim(self::strip_tags_efb((string)$content)), 0, 200),
			]);
			$this->send_email_Emsfb_([$recipient, ''], $track_code, $is_pro, ['newMessage', 'newMessage', $type], $url, $content, $subject);
			foreach ($copy_recipients as $copy_email) {
				$this->send_email_Emsfb_([$copy_email, ''], $track_code, $is_pro, ['newMessage', 'newMessage', $type], $url, $content, $subject);
			}
			$matched++;
		}
		return $matched;
	}

	private function process_conditional_webhook_rules($form_fields_array, $submitted_values, $track_code, $event_type, $context = array(), $allow_send = null) {
		if (empty($form_fields_array[0]['webhook_rules']) || !is_array($form_fields_array[0]['webhook_rules'])) return array();
		$webhook_submitted_values = isset($context['integration_values']) && is_array($context['integration_values'])
			? $context['integration_values']
			: $submitted_values;
		$values = $this->efb_conditional_values_map($form_fields_array, $webhook_submitted_values);
		$sent = array();
		$sorted_rules = $this->efb_conditional_sorted_rules($form_fields_array[0]['webhook_rules']);

		/* Stop rules (PRD C6 "Stop webhook") run first: a matched stop rule
		 * cancels trigger rules with the same webhook_id — or every trigger
		 * rule when its webhook_id is empty. */
		$stop_all = false;
		$stopped_ids = array();
		foreach ($sorted_rules as $rule) {
			if ((isset($rule['enabled']) && !$rule['enabled']) || ($rule['action'] ?? 'trigger') !== 'stop') continue;
			if (!$this->efb_evaluate_conditional_group($rule['conditions'] ?? array(), $values)) continue;
			$stop_id = isset($rule['webhook_id']) ? sanitize_text_field($rule['webhook_id']) : '';
			if ($stop_id === '') $stop_all = true;
			else $stopped_ids[$stop_id] = true;
		}

		foreach ($sorted_rules as $rule) {
			if (isset($rule['enabled']) && !$rule['enabled']) continue;
			if (($rule['action'] ?? 'trigger') === 'stop') continue;
			$url = isset($rule['url']) ? esc_url_raw($rule['url'], array('http', 'https')) : ''; // a webhook is an http(s) endpoint, never ftp:
			if ($url === '') continue;
			$rule_webhook_id = isset($rule['webhook_id']) ? sanitize_text_field($rule['webhook_id']) : '';
			if ($stop_all || ($rule_webhook_id !== '' && isset($stopped_ids[$rule_webhook_id]))) continue;
			if (!$this->efb_evaluate_conditional_group($rule['conditions'] ?? array(), $values)) continue;

			/* $allow_send (the side-effect gate) is asked once, when the first
			 * rule is really about to be sent, so a submission whose rules do
			 * not match spends nothing from the webhook stop-loss. */
			if ($allow_send !== null) {
				if (!call_user_func($allow_send)) return $sent;
				$allow_send = null;
			}

			/* payload_fields (PRD C6 "Modify webhook payload"): when set, only
			 * the whitelisted field ids are sent to the webhook endpoint. */
			$payload_values = $values;
			$payload_submitted = $webhook_submitted_values;
			if (!empty($rule['payload_fields']) && is_array($rule['payload_fields'])) {
				$allowed_payload = array_flip(array_map('strval', $rule['payload_fields']));
				$payload_values = array_intersect_key($values, $allowed_payload);
				$payload_submitted = array_values(array_filter((array) $webhook_submitted_values, function ($row) use ($allowed_payload) {
					return is_array($row) && isset($row['id_']) && isset($allowed_payload[(string) $row['id_']]);
				}));
			}

			$method = isset($rule['method']) && strtoupper((string)$rule['method']) === 'GET' ? 'GET' : 'POST';
			$payload = array(
				'webhook_id' => $rule_webhook_id,
				'rule_id' => isset($rule['id']) ? sanitize_text_field($rule['id']) : '',
				'rule_name' => isset($rule['name']) ? sanitize_text_field($rule['name']) : '',
				'track_code' => $track_code,
				'form_id' => intval($this->id),
				'event_type' => $event_type,
				'page_url' => isset($context['page_url']) ? esc_url_raw($context['page_url']) : '',
				'values' => $payload_values,
				'submitted_values' => $payload_submitted,
			);

			$args = array(
				'timeout' => 8,
				'redirection' => 3,
				'headers' => array(
					'Content-Type' => 'application/json; charset=utf-8',
					'X-EFB-Webhook-Id' => $payload['webhook_id'],
					'X-EFB-Rule-Id' => $payload['rule_id'],
					'X-EFB-Track-Code' => (string)$track_code,
				),
				'body' => wp_json_encode($payload),
			);

			do_action('efb_conditional_webhook_before_send', $payload, $rule, $context);
			/* GET carries no body, so it gets the identifying fields as query
			 * arguments and the same X-EFB-* headers as a POST: a receiver can
			 * tell which rule and webhook fired whatever the method. */
			$response = $method === 'GET'
				? wp_remote_get(
					add_query_arg(
						array(
							'track_code' => $track_code,
							'event_type' => $event_type,
							'webhook_id' => $payload['webhook_id'],
							'rule_id'    => $payload['rule_id'],
							'form_id'    => $payload['form_id'],
						),
						$url
					),
					array(
						'timeout'     => 8,
						'redirection' => 3,
						'headers'     => array(
							'X-EFB-Webhook-Id' => $payload['webhook_id'],
							'X-EFB-Rule-Id'    => $payload['rule_id'],
							'X-EFB-Track-Code' => (string) $track_code,
						),
					)
				)
				: wp_remote_post($url, $args);
			do_action('efb_conditional_webhook_after_send', $response, $payload, $rule, $context);

			$sent[] = array(
				'rule_id' => $payload['rule_id'],
				'webhook_id' => $payload['webhook_id'],
				'url' => $url,
				'method' => $method,
			);
		}

		return $sent;
	}

	public function send_email_Emsfb_($to, $track, $pro, $state, $link, $content = 'null', $sub = 'null') {
		$homeUrl = home_url();
		$blogName = get_bloginfo('name');
		$micr = microtime(true);

		$link_w = ['',''];
		$cont = ['',''];
		$subject = ['',''];
		$message = ['',''];

		$micr = microtime(true);
		if($this->efbFunction===null) $this->efbFunction = get_efbFunction();

    $modern_button_template = "
        <!--[if mso]>
        <v:roundrect xmlns:v='urn:schemas-microsoft-com:vml' xmlns:w='urn:schemas-microsoft-com:office:word' href='%s' style='height:50px;v-text-anchor:middle;width:220px;' arcsize='12%%' strokecolor='#202a8d' fillcolor='#202a8d'>
            <w:anchorlock/>
            <center style='color:#ffffff;font-family:sans-serif;font-size:18px;font-weight:bold;'>%s</center>
        </v:roundrect>
        <![endif]-->
        <!--[if !mso]><!-->
        <div style='text-align:center; margin: 30px 0;'>
            <table role='presentation' cellspacing='0' cellpadding='0' border='0' style='margin: 0 auto;'>
                <tr>
                    <td style='background: linear-gradient(135deg, #202a8d 0%%, #1e3a8a 100%%); border-radius: 8px; text-align: center; box-shadow: 0 4px 15px rgba(32, 42, 141, 0.3);'>
                        <a href='%s' target='_blank' style='display: inline-block; padding: 16px 32px; background: transparent; color: #ffffff !important; text-decoration: none; border-radius: 8px; font-weight: 700; font-size: 18px; line-height: 1; text-align: center; font-family: \"Segoe UI\", Tahoma, Geneva, Verdana, Arial, sans-serif; border: none; cursor: pointer;'>
                            %s
                        </a>
                    </td>
                </tr>
            </table>
        </div>
        <!--<![endif]-->
    ";
    $default_message = "<h2>%s</h2>" . $modern_button_template;

    /* The phrases of these e-mails, whatever loaded $this->lanText before (the customer portal's owner reply loads
       only its own few: the e-mail went out with empty sentences and a PHP warning for each). */
    $mail_keys_efb = array('msgdml', 'thankFillForm', 'trackNo', 'vmgs', 'WeRecivedUrM', 'thankRegistering', 'welcome', 'thankSubscribing', 'thankDonePoll', 'newMessageReceived', 'youRecivedNewMessage');
    $mail_missing_efb = array_values(array_diff($mail_keys_efb, array_keys(is_array($this->lanText) ? $this->lanText : array())));
    if ($mail_missing_efb) {
        if ($this->efbFunction === null) $this->efbFunction = get_efbFunction();
        $this->lanText = array_merge(is_array($this->lanText) ? $this->lanText : array(), (array) $this->efbFunction->text_efb($mail_missing_efb));
    }

    $dt = str_replace('%s', $track, $this->lanText['msgdml']);
    $thankFillForm = $this->lanText['thankFillForm'];
    $trackNo = $this->lanText['trackNo'];
    $vmgs = $this->lanText['vmgs'];
    $weRecivedUrM = $this->lanText['WeRecivedUrM'];
    $thankRegistering = $this->lanText['thankRegistering'];
    $welcome = $this->lanText['welcome'];
    $thankSubscribing = $this->lanText['thankSubscribing'];
    $thankDonePoll = $this->lanText['thankDonePoll'];
    $newUserRegistration = esc_html__('New user registration', 'easy-form-builder');
	$newMassageReciver = $this->lanText['newMessageReceived'];

    for ($i = 0; $i < 2; $i++) {
		if(strlen($link)>5){

			$isRegistrationState = in_array($state[$i], ['newUser', 'register']) || (isset($state[0]) && $state[0] === 'newUser');
			$trackParam = $isRegistrationState ? '' : urlencode($track);
			$link_w[$i] = strpos($link,'?')!==false ? $link . ($trackParam ? '&track='.$trackParam : '') : $link . ($trackParam ? '?track='.$trackParam : '');
			if ($i == 1 && $trackParam) $link_w[1] = apply_filters('efb_entry_view_url', $link_w[1], 0, (string) $track, 'email'); // F20-core P8
			if($i==0 && !$isRegistrationState){
				$sc = $this->genrate_sacure_code_admin_email($track);
				$link_w[$i] .= (strpos($link_w[$i],'?')!==false ? '&' : '?') . 'sc='.$sc;
			}
		}else{
			$link_w[$i] = $homeUrl;
		}

        $cont[$i] = $track;

        $will_have_custom_content = ($content != "null" && $i < 2);
        $isRegistrationState = in_array($state[$i], ['newUser', 'register']);

        switch ($state[$i]) {
			case "newMessage":
				$subject[$i] = $this->lanText['youRecivedNewMessage'] .' ['.$track.']';

				$message[$i] = "<h2>$newMassageReciver</h2><p>$trackNo:<br> $track </p><p>$dt </p>";
				break;
            case "notiToUserFormFilled_TrackingCode":
                $subject[$i] = $weRecivedUrM;

                $message[$i] = "<h2>$thankFillForm</h2><p>$trackNo:<br> $track </p><p>$dt </p>";
                break;
            case "notiToUserFormFilled":
                $subject[$i] = $weRecivedUrM;
                $message[$i] = sprintf($default_message, $thankFillForm, $homeUrl, $blogName, $homeUrl, $blogName);
                break;
            case "respRecivedMessage":
                $subject[$i] = "$weRecivedUrM [$track]";

                $message[$i] = "<h2>$weRecivedUrM</h2><p>$trackNo:<br> $track </p><p>$dt </p>";
                break;
            case "register":
                $subject[$i] = $thankRegistering;
                // Don't generate message here - let email_template_efb handle it with generate_register_content
                $message[$i] = $track; // Pass username, email_template_efb will generate the content
                break;
            case "subscribe":
            case "survey":
                $subject[$i] = $welcome;
                $message[$i] = sprintf($default_message, ($state[$i] == "subscribe") ? $thankSubscribing : $thankDonePoll, $homeUrl, $blogName, $homeUrl, $blogName);
                break;
            case "newUser":
                $subject[$i] = $newUserRegistration;
                // Don't generate message here - let email_template_efb handle it with generate_register_content
                $message[$i] = $track; // Pass username, email_template_efb will generate the content
                break;
        }
        // For registration states, keep username as content for email_template_efb
        $cont[$i] = $isRegistrationState ? $track : $message[$i];
        // The visitor's copy (index 1) keeps the plain confirmation when the
        // form did not choose to send it the submitted content ($state[3],
        // set by email_status_efb).
        $visitor_plain = (1 === $i && is_array($state) && isset($state[3]) && 'traking_link' === $state[3]);
        if ($content != "null" && !$visitor_plain) {
            // F08: the visitor's copy has no hidden value unless its field says so (hdn_visitor_mail).
            $cont[$i] = [$track, 1 === $i ? self::smart_visitor_content_efb($content) : $content];
        }
        if ($sub != "null") {
            /* F08: tags in the subject, on one line (no header injection), from the stored answers; the visitor's
             * copy without ip and cookie tags; the bracket tokens below as before. */
            $sub_efb = $sub;
            if (is_string($sub) && strpos($sub, '{') !== false && class_exists('\\Emsfb\\Smart_Tags')) {
                $st_ctx_efb = $this->smart_ctx_efb !== null ? $this->smart_ctx_efb : array('site' => \Emsfb\Smart_Tags::site());
                if (empty($st_ctx_efb['entry']['track'])) $st_ctx_efb['entry'] = array('track' => (string) $track);
                $sub_efb = sanitize_text_field(\Emsfb\Smart_Tags::resolve($sub, $st_ctx_efb, 'subject', $i === 0 ? 'email_admin' : 'email_visitor', array('legacy_drop' => true)));
            }
            $rp = [
                '[confirmation_code]' => $track,
                '[link_page]' => $link_w[$i],
                '[link_domain]' => get_site_url(),
                '[link_response]' => $link_w[$i],
                '[website_name]' => get_bloginfo('name')
            ];
            $subject[$i] = strtr(isset($sub_efb) ? $sub_efb : $sub, $rp);
        }
    }


    $this->efb_email_debug_log('dispatch', [
        'track' => $track,
        'to' => is_array($to) ? array_values(array_filter($to, function ($v) { return $v !== '' && $v !== 'null'; })) : $to,
        'state' => $state,
        'subject' => $subject,
        'has_custom_content' => $content !== 'null',
        'content_preview' => $content === 'null' ? '(state template)' : mb_substr(trim(self::strip_tags_efb((string)$content)), 0, 200),
    ]);
    // The owner answers the visitor straight from their inbox.
    $reply_to = is_string($this->owner_reply_to_efb) ? $this->owner_reply_to_efb : '';
    $reply_to_cb = null;
    if ('' !== $reply_to) {
        $reply_to_cb = function () use ($reply_to) { return $reply_to; };
        add_filter('emsfb_owner_reply_to_efb', $reply_to_cb);
    }
    // F07 §7.2 (Pro, form key email_attach): the files of this submission ride on the owner's copy only,
    // up to emsfb_email_attach_max_bytes; the visitor's copy never carries them. The links stay in the text.
    $attach_cb_efb = null;
    if (is_array($state) && isset($state[0]) && $state[0] === 'newMessage' && !empty($this->upload_files_efb) && class_exists('\\Emsfb\\Uploads')) {
        $attach_paths_efb = \Emsfb\Uploads::email_attachments($this->upload_form_row_efb, $this->upload_files_efb);
        if (!empty($attach_paths_efb)) {
            $admins_efb = array();
            $owner_to_efb = is_array($to) && isset($to[0]) ? $to[0] : $to;
            foreach ((array) $owner_to_efb as $a_efb) foreach (explode(',', (string) $a_efb) as $one_efb) if (trim($one_efb) !== '') $admins_efb[] = strtolower(trim($one_efb));
            $owner_subject_efb = is_array($subject) ? (string) $subject[0] : (string) $subject;
            $attach_cb_efb = function ($args) use ($attach_paths_efb, $admins_efb, $owner_subject_efb) {
                if (!is_array($args)) return $args;
                $rcpt = array();
                foreach ((array) (isset($args['to']) ? $args['to'] : array()) as $r) foreach (explode(',', (string) $r) as $one) $rcpt[] = strtolower(trim($one));
                if ((string) (isset($args['subject']) ? $args['subject'] : '') === $owner_subject_efb && array_intersect($rcpt, $admins_efb)) {
                    $args['attachments'] = array_values(array_unique(array_merge((array) (isset($args['attachments']) ? $args['attachments'] : array()), $attach_paths_efb)));
                }
                return $args;
            };
            add_filter('wp_mail', $attach_cb_efb, 20);
        }
    }
    $st_on_efb = class_exists('\\Emsfb\\Smart_Tags'); // F08-1: this entry, for the tags of the global e-mail template
    if ($st_on_efb) \Emsfb\Smart_Tags::$mail_ctx = $this->smart_ctx_efb;
    $check = $this->efbFunction->send_email_state_new($to, $subject, $cont, $pro, $state, $link_w, $this->setting);
    if ($st_on_efb) \Emsfb\Smart_Tags::$mail_ctx = null;
    if (null !== $attach_cb_efb) remove_filter('wp_mail', $attach_cb_efb, 20);
    if (null !== $reply_to_cb) {
        remove_filter('emsfb_owner_reply_to_efb', $reply_to_cb);
    }

	}
	public function isHTML( $str ) { return preg_match( "/\/[a-z]*>/i", $str ) != 0; }

	/** F08: an entry's stored content as the visitor's response box may show it (hidden rows only with hdn_visitor_mail). */
	private function smart_public_content_efb($raw, $form_id) {
		if (!is_string($raw) || strpos($raw, 'hiddenField') === false || !class_exists('\\Emsfb\\Privacy')) return $raw;
		$rows = \Emsfb\Privacy::decode_content($raw);
		if (!is_array($rows)) return $raw;
		$show = array();
		$form = $form_id > 0 ? $this->get_form_data_efb($form_id, array('form_structer')) : null;
		$fs = $form && isset($form->form_structer) ? \emsfb_json_decode_efb(\emsfb_json_normalize_efb($form->form_structer), true) : array();
		foreach ((array) $fs as $i => $f) {
			if ($i > 0 && is_array($f) && ($f['type'] ?? '') === 'hiddenField' && isset($f['id_']) && in_array($f['hdn_visitor_mail'] ?? '', array(1, '1', true), true)) $show[(string) $f['id_']] = true;
		}
		$rows = array_values(array_filter($rows, function ($r) use ($show) {
			return !(is_array($r) && ($r['type'] ?? '') === 'hiddenField' && !isset($show[(string) ($r['id_'] ?? '')]));
		}));
		return \Emsfb\Privacy::encode_content($rows);
	}

	/** F08: the e-mail content for the visitor: hidden rows not marked for the visitor are removed. */
	public static function smart_visitor_content_efb($content) {
		if (!is_string($content) || strpos($content, '<!--efb-hdn:') === false) return $content;
		$out = preg_replace('/<!--efb-hdn:0-->.*?<!--\/efb-hdn-->/s', '', $content);
		return is_string($out) ? $out : $content;
	}
	/* SPLIT §5 / PAY-OUT: the Stripe, PayPal and PersiaPay code that was here (the REST callbacks, their payments table,
	 * the Stripe SDK and background reconcile, the order states of the final submit, the ZarinPal verification, the
	 * server pricing and the keys) lives in their add-ons (vendor/stripe|paypal|persiapay). Core keeps the hooks:
	 * efb_legacy_gateway_render / _localize / efb_legacy_payment_state / efb_legacy_payment_verify,
	 * efb_legacy_server_price() and efb_gate_prepare() (includes/addon-contracts-functions-efb.php). */

	/**
	 * SPLIT §5.2: the state of the saved order of one legacy gateway on the final submit. 'none' when the saved rows
	 * hold no order of that gateway; otherwise the add-on's answer (paid / unpaid / unverified), and 'unpaid' when no
	 * add-on answers (absent, off or too old): a row nobody can check is never taken as paid.
	 */
	public function legacy_payment_state_efb($saved_rows, $gateway) {
		$has = false;
		foreach ((array) $saved_rows as $row) {
			if (is_array($row) && ($row['type'] ?? '') === 'payment' && ($row['paymentGateway'] ?? '') === $gateway) { $has = true; break; }
		}
		if (!$has) return 'none';
		$state = apply_filters('efb_legacy_payment_state', null, (array) $saved_rows, (string) $gateway);
		return in_array($state, array('paid', 'unpaid', 'unverified', 'none'), true) ? $state : 'unpaid';
	}

	/** SPLIT §5.3: the type of the first legacy gateway field of a stored form whose add-on cannot take it now, or ''. */
	public function legacy_gateway_blocked_efb($form_rows) {
		if (!is_array($form_rows) || !function_exists('efb_legacy_gateway_ready') || !class_exists('\\Emsfb\\Split')) return '';
		$types = \Emsfb\Split::legacy_types();
		foreach ($form_rows as $i => $r) {
			if ($i === 0) continue;
			$t = is_array($r) ? ($r['type'] ?? '') : (is_object($r) && isset($r->type) ? $r->type : '');
			if (is_string($t) && isset($types[$t]) && !efb_legacy_gateway_ready($t)) return $t;
		}
		return '';
	}

	/**
	 * SPLIT §7: a signature row's typed-signature keys (sig_mode "type", sig_text, sig_font) are kept only by the Typed
	 * Signature add-on (efb_esign_row) on a field that allows typing; without it they are removed, as on a draw-only
	 * field (a forged "type" row is never stored). The PNG itself is checked as for every signature.
	 */
	public function esign_row_efb(array $item, $field) {
		$out = apply_filters('efb_esign_row', null, $item, $field);
		if (is_array($out)) return $out;
		unset($item['sig_mode'], $item['sig_text'], $item['sig_font']);
		return $item;
	}

	/**
	 * SPLIT §9.1-9.2: whether a choice of a booking form can still be picked. Core keeps the frozen rule every live
	 * booking form relies on (an option whose dateExp has passed is closed, with bkXpM_; its capacity is taken atomically
	 * by Stock); the Booking add-on may decide instead (efb_choice_option_state). @return array{open: bool, code: string, m: string}
	 */
	public function choice_option_state_efb($option, $field) {
		$st = array('open' => true, 'code' => '', 'm' => '');
		if (is_array($option) && isset($option['dateExp']) && is_string($option['dateExp']) && $option['dateExp'] !== '' && strtotime($option['dateExp']) !== false && strtotime($option['dateExp']) < strtotime(wp_date('Y-m-d'))) {
			$m = isset($this->lanText['bkXpM_']) ? $this->lanText['bkXpM_'] : '%s';
			$st = array('open' => false, 'code' => 'efb_booking_expired', 'm' => str_replace('%s', isset($option['value']) && is_scalar($option['value']) ? (string) $option['value'] : '', $m));
		}
		$f = apply_filters('efb_choice_option_state', $st, is_array($option) ? $option : array(), is_array($field) ? $field : array(), array('form_id' => (int) $this->id));
		return is_array($f) && isset($f['open']) ? array('open' => (bool) $f['open'], 'code' => isset($f['code']) ? (string) $f['code'] : '', 'm' => isset($f['m']) ? (string) $f['m'] : '') : $st;
	}

	public function string_to_url($string) {
			$rePage= preg_replace('/(http:@efb@)+/','http://',$string);
			$rePage= preg_replace('/(https:@efb@)+/','https://',$rePage);
			$rePage =preg_replace('/(@efb@)+/','/',$rePage);
			// Same as efb_url_from_storage_efb() in new-efb.js: repair "https:/host" saved by the old panel.
			$rePage = preg_replace('#^(https?):/(?!/)#i', '$1://', $rePage);
		return $rePage;
	}
	public function new_user_validate_efb($username,$email,$password){
		if(!is_email($email)){
			return esc_html__("The Email Address Is Not Valid" , 'easy-form-builder');
		}
		 if(preg_match('/^[a-z0-9._]*$/',$username)!=true ){
			return esc_html__("The Username Must Contain Only Letters, Numbers And Lowercase letters" , 'easy-form-builder');
		}else if(strlen($username)<3){
			return esc_html__("The Username Must Contain At Least 3 Characters." , 'easy-form-builder');
		}
		$password_error = $this->password_policy_error_efb($password);
		if ($password_error !== null) {
			return $password_error;
		}
		return 0;
	}

	/**
	 * The password rules of the register form, shared with the set-new-password
	 * endpoint.
	 *
	 * @param string $password As typed.
	 * @return string|null Message, or null when the password is acceptable.
	 */
	private function password_policy_error_efb($password) {
		if (strlen($password) <  8) {
			return esc_html__("The Password Must Contain At Least 8 Characters!" , 'easy-form-builder');
		}
		elseif(!preg_match("#[0-9]+#",$password)) {
			return esc_html__("The Password Must Contain At Least 1 Number!" , 'easy-form-builder');
		}
		elseif(!preg_match("#[A-Z]+#",$password)) {
			return esc_html__("The Password Must Contain At Least 1 Capital Letter!" , 'easy-form-builder');
		}
		elseif(!preg_match("#[a-z]+#",$password)) {
			return  esc_html__("The Password Must Contain At Least 1 Lowercase Letter!" , 'easy-form-builder');
		}
		return null;
	}

	/**
	 * The register and login passwords of a submission, exactly as sent.
	 *
	 * @param array $submitted_values Decoded rows, before sanitizing.
	 * @return array<string,string> Keyed by field id_.
	 */
	/**
	 * F03: what Field_Rules::check() needs beyond the field (once per submit): the form id and
	 * name, and the local parts of the e-mail addresses in this submission (password score).
	 */
	private function field_rules_ctx_efb($form_fields_array, $submitted_values) {
		if (is_array($this->field_rules_ctx_cache_efb)) return $this->field_rules_ctx_cache_efb;
		$emails = array();
		$email_ids = array();
		foreach ((array) $form_fields_array as $ff) {
			if (is_array($ff) && isset($ff['type'], $ff['id_']) && $ff['type'] === 'email') $email_ids[(string) $ff['id_']] = true;
		}
		foreach ((array) $submitted_values as $row) {
			if (is_array($row) && isset($row['id_'], $row['value']) && is_string($row['value']) && isset($email_ids[(string) $row['id_']])) {
				$local = strstr(self::normalize_email_input_efb($row['value']), '@', true);
				if (is_string($local) && $local !== '') $emails[] = $local;
			}
		}
		$this->field_rules_ctx_cache_efb = array(
			'form_id'   => (int) $this->id,
			'form_name' => isset($form_fields_array[0]['formName']) && is_scalar($form_fields_array[0]['formName']) ? (string) $form_fields_array[0]['formName'] : '',
			'emails'    => $emails,
		);
		return $this->field_rules_ctx_cache_efb;
	}

	private function raw_passwords_efb($submitted_values) {
		$passwords = array();
		foreach ((array) $submitted_values as $row) {
			if (is_array($row) && isset($row['id_'], $row['value'])
				&& in_array($row['id_'], array('passwordRegisterEFB', 'passwordlogin'), true)
				&& is_string($row['value'])) {
				$passwords[$row['id_']] = $row['value'];
			}
			// F03: a password field's value as typed, for its confirmation and strength (Field_Rules::check).
			if (is_array($row) && isset($row['id_'], $row['value'], $row['type']) && $row['type'] === 'password' && is_string($row['value']) && is_scalar($row['id_'])) {
				$passwords['f:' . $row['id_']] = $row['value'];
			}
		}
		return $passwords;
	}
	public function replaceContentMessageEfb($value) {
		if (!is_string($value)) { return $value; }
		// Decoded field text must retain its literal backslashes.
		$value = str_replace('@efb@sq#', "'", $value);

		$value = str_replace('@efb@vq#', "`", $value);
		/* The stored double-quote token. Rows reach this already decoded from
		 * JSON, and every reader escapes the value afterwards
		 * (email_escape_leaf_efb / esc_html), so a real " is safe and correct;
		 * '' showed the visitor's quotes as two apostrophes. */
		$value = str_replace('@efb@dq#', '"', $value);
		$value = str_replace('@efb@nq#', "<br>", $value);
		return $value;
	}
	/**
	 * Format a price for the notification email.
	 *
	 * Delegates to Formbuilder, which owns the only currency table in the
	 * plugin - this class must not grow a second copy of it. The file is
	 * required here rather than at the top of email_get_content_efb() so a form
	 * without any priced field never pays to load it.
	 *
	 * @param int|float $amount   Raw amount, not pre-grouped.
	 * @param string    $currency ISO currency code.
	 * @return string
	 */
	private function email_format_price_efb($amount, $currency) {
		if (!class_exists('\Emsfb\Formbuilder')) {
			require_once EMSFB_PLUGIN_DIRECTORY . 'includes/class-Emsfb-formbuilder.php';
		}

		if (!class_exists('\Emsfb\Formbuilder')) {
			// Degraded install: the email still has to go out, so fall back to a
			// plain grouped number rather than losing the whole notification.
			return number_format((float) $amount, 0, '.', ',');
		}

		return Formbuilder::formatPrice_efb($amount, $currency);
	}

	/**
	 * Entity-escape one stored value for the notification email, keeping only
	 * the <br> that replaceContentMessageEfb() produced from the line-break
	 * token. Values are tag-stripped on the way in; this is the second layer
	 * for rows stored before that and for any stray '<' or '"'.
	 */
	private function email_escape_leaf_efb($value) {
		$value = is_scalar($value) ? (string) $value : '';
		return str_replace(array('&lt;br&gt;', '&lt;br/&gt;', '&lt;br /&gt;'), '<br>', esc_html($value));
	}

	public function email_get_content_efb($content, $track){
		$m  = '<table border="0" cellpadding="0" cellspacing="0" width="100%" class="container containerEmailEfb" >';

			$text_     = ['msgemlmp','paymentCreated','videoDownloadLink','downloadViedo','payment','id','payAmount','ddate','updated','methodPayment','interval','otherOpt'];
			$list      = [];
			$checboxs  = [];
			$total_amount = 0;

			$lst    = end($content);
			$link_w = (is_array($lst) && isset($lst['type']) && $lst['type']==="w_link" && isset($lst['value']) && is_string($lst['value'])) ? $lst['value'] : '';
			if (strlen($link_w)>5){
				$link_w = (strpos($link_w,'?')!==false) ? ($link_w.'&track='.$track) : ($link_w.'?track='.$track);
			} else {
				$link_w = home_url();
			}

			$currency = (isset($content[0]['paymentcurrency'])) ? $content[0]['paymentcurrency'] : 'usd';

			if($this->efbFunction===null) $this->efbFunction = get_efbFunction();
			$lanText = $this->efbFunction->text_efb($text_);

			usort($content, function($a,$b){
				$aa = isset($a['amount']) ? $a['amount'] : 0;
				$bb = isset($b['amount']) ? $b['amount'] : 0;
				return $aa <=> $bb;
			});

			$addPair = function($title, $value) use (&$m){
				// A stored row can carry an array where a label or a value is
				// expected (a crafted submission); print nothing for it rather
				// than stopping the notification with a TypeError.
				$title = is_scalar($title) ? (string) $title : '';
				$value = is_scalar($value) ? (string) $value : '';
				$title = $this->efbFunction->ensure_trailing_colon_efb($title);
				if($title==='' && $value===''){ return; }
				$m .= '<tr>';
				$m .= '<td valign="top" width="50%" class="columnEmailEfb" style="padding:5px; line-height:20px;">';
				$m .= '<p style="margin:0 0 10px 0;font-weight: bold;font-size:16px;">'.esc_html($title).'</p>';
				$m .= '</td>';
				$m .= '<td valign="top" width="50%" class="columnEmailEfb" style="padding:5px; line-height:20px;">';
				$m .= '<p style="margin:0 0 10px 0;font-size:14px;">'.$value.'</p>';
				$m .= '</td>';
				$m .= '</tr>';

			};

			/* F09: the rows of a repeater group (rg / ri) are printed at the group's own row as one block: its name and
			 * number of rows, then each row ("Row N") as its own small table of answers (the same branches as any answer),
			 * at most efb_email_repeater_rows rows (20) and a line that says how many more are in the dashboard. */
			$rpt_groups_efb = array();
			foreach ($content as $c) { if (is_array($c) && ($c['type'] ?? '') === 'repeater' && isset($c['id_']) && is_scalar($c['id_'])) $rpt_groups_efb[(string) $c['id_']] = array(); }
			if ($rpt_groups_efb) {
				foreach ($content as $c) {
					if (is_array($c) && isset($c['rg'], $c['ri']) && is_scalar($c['rg']) && isset($rpt_groups_efb[(string) $c['rg']]) && preg_match('/^\d{1,4}$/D', (string) $c['ri'])) $rpt_groups_efb[(string) $c['rg']][(int) $c['ri']][] = $c;
				}
			}

			// F17 / P22: a name or address group gets one line in its format's order before its parts.
			$na_groups_efb = function_exists('efb_name_address_groups') ? efb_name_address_groups($content) : array();
			$na_seen_efb = array();
			$na_title_efb = $na_groups_efb ? $this->efbFunction->text_efb(array('addrFullLine', 'nmFull')) : array();
			// QA2-015: the choices of one checkbox field on one line ("C1, C3"), not a row each.
			$cb_at_efb = array(); $cb_out_efb = array();
			foreach ((array) $content as $c) {
				if (is_array($c) && ($c['type'] ?? '') === 'checkbox' && isset($c['id_'], $c['value']) && is_scalar($c['id_']) && is_string($c['value']) && !isset($c['rg'])) {
					if (isset($cb_at_efb[(string) $c['id_']])) { $cb_out_efb[$cb_at_efb[(string) $c['id_']]]['value'] .= '@efb!' . $c['value']; continue; }
					$cb_at_efb[(string) $c['id_']] = count($cb_out_efb);
				}
				$cb_out_efb[] = $c;
			}
			$content = $cb_out_efb;
			foreach ($content as $c){

				if (!is_array($c)) { continue; }
				// SEC-04: an entry saved before 4.3.2 (resent, or a reply's copy) may still hold a password as typed.
				if (isset($c['value']) && (($c['type'] ?? '') === 'password' || in_array($c['id_'] ?? '', array('passwordRegisterEFB', 'repasswordRegisterEFB', 'passwordlogin'), true))) $c['value'] = self::PASSWORD_MASK_EFB;
				if ($na_groups_efb && isset($c['grp']) && is_scalar($c['grp']) && !isset($na_seen_efb[(string) $c['grp']])) {
					$na_seen_efb[(string) $c['grp']] = true;
					foreach ($na_groups_efb as $na_g_efb) {
						if ($na_g_efb['grp'] !== (string) $c['grp'] || $na_g_efb['text'] === '' || count($na_g_efb['parts']) < 2) continue;
						$na_t_efb = $na_g_efb['kind'] === 'name' ? ($na_title_efb['nmFull'] ?? 'Full name') : ($na_title_efb['addrFullLine'] ?? 'Full address');
						$addPair($na_t_efb, '<bdi dir="auto" style="unicode-bidi:plaintext">' . esc_html($na_g_efb['text']) . '</bdi>');
					}
				}
				if ($rpt_groups_efb && isset($c['rg'], $c['ri']) && is_scalar($c['rg']) && isset($rpt_groups_efb[(string) $c['rg']])) { continue; }
				if ($rpt_groups_efb && ($c['type'] ?? '') === 'repeater' && isset($c['id_']) && isset($rpt_groups_efb[(string) $c['id_']])) {
					$rpt_rows_efb = $rpt_groups_efb[(string) $c['id_']];
					ksort($rpt_rows_efb);
					$rpt_cap_efb = class_exists('\\Emsfb\\Repeater') ? \Emsfb\Repeater::caps()['email_rows'] : 20;
					$rpt_t_efb = function ($k, $fb) { return class_exists('\\Emsfb\\Repeater') ? \Emsfb\Repeater::t($k) : $fb; };
					$rpt_d_efb = function ($n) { return class_exists('\\Emsfb\\Repeater') ? \Emsfb\Repeater::digits((string) $n) : (string) $n; };
					$rpt_name_efb = isset($c['name']) && is_scalar($c['name']) ? str_replace('@efb@dq#', '"', (string) $c['name']) : '';
					$m .= '<tr><td colspan="2" class="columnEmailEfb" style="padding:5px; line-height:20px;">';
					$m .= '<p style="margin:0 0 6px 0;font-weight:bold;font-size:16px;" dir="auto">' . esc_html($rpt_name_efb) . ': <span style="font-weight:normal;font-size:14px;">' . esc_html(str_replace('%s', $rpt_d_efb(count($rpt_rows_efb)), $rpt_t_efb('rptRowsCount', '%s rows'))) . '</span></p>';
					$rpt_i_efb = 0;
					foreach ($rpt_rows_efb as $rpt_list_efb) {
						if ($rpt_i_efb >= $rpt_cap_efb) break;
						$rpt_i_efb++;
						$m .= '<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="border:1px solid #e3e3e3;border-radius:6px;margin:0 0 8px 0;"><tr><td style="padding:6px 8px;">';
						$m .= '<p style="margin:0 0 4px 0;font-weight:bold;font-size:14px;" dir="auto">' . esc_html(str_replace('%s', $rpt_d_efb($rpt_i_efb), $rpt_t_efb('rowN', 'Row %s'))) . '</p>';
						$m .= $this->email_get_content_efb($rpt_list_efb, $track);
						$m .= '</td></tr></table>';
					}
					if (count($rpt_rows_efb) > $rpt_cap_efb) {
						$m .= '<p style="margin:0 0 6px 0;font-size:13px;" dir="auto">' . esc_html(str_replace('%s', $rpt_d_efb(count($rpt_rows_efb) - $rpt_cap_efb), $rpt_t_efb('rptMoreRows', '%s more rows. See the whole answer in the dashboard.'))) . '</p>';
					}
					$m .= '</td></tr>';
					continue;
				}
				foreach (array('type', 'name') as $text_key_efb) {
					if (isset($c[$text_key_efb]) && !is_string($c[$text_key_efb])) {
						$c[$text_key_efb] = is_scalar($c[$text_key_efb]) ? (string) $c[$text_key_efb] : '';
					}
				}

				if (isset($c['type']) && $c['type']==="w_link"){ continue; }

				/* F08: a hidden value is one escaped row, marked so the visitor's copy leaves it out unless the
				 * field says otherwise (hdn_visitor_mail); the owner's copy keeps it. */
				if (isset($c['type']) && $c['type'] === 'hiddenField') {
					$hid_efb = isset($c['id_']) && is_scalar($c['id_']) ? (string) $c['id_'] : '';
					$to_visitor_efb = isset($this->smart_hidden_efb[$hid_efb]['hdn_visitor_mail']) && in_array($this->smart_hidden_efb[$hid_efb]['hdn_visitor_mail'], array(1, '1', true), true) ? '1' : '0';
					$hv_efb = isset($c['value']) && is_scalar($c['value']) ? (string) $c['value'] : '';
					$m .= '<!--efb-hdn:' . $to_visitor_efb . '-->';
					$addPair(isset($c['name']) && is_string($c['name']) ? str_replace('@efb@dq#', '"', $c['name']) : '', '<b>' . esc_html(str_replace('@efb@dq#', '"', $hv_efb)) . '</b>');
					$m .= '<!--/efb-hdn-->';
					continue;
				}

				/* F10-C: a rich answer (fmt html) is cleaned again with the allow-list before it goes into the mail (the
				 * second layer: the stored value was cleaned on submit), in a block that keeps its own direction. */
				if (isset($c['fmt'], $c['value']) && $c['fmt'] === 'html' && is_string($c['value']) && class_exists('\\Emsfb\\Layout')) {
					$rich_mail_efb = \Emsfb\Layout::rich_sanitize(str_replace('@efb@dq#', '"', $c['value']));
					$addPair(isset($c['name']) && is_string($c['name']) ? str_replace('@efb@dq#', '"', $c['name']) : '', '<div dir="auto" style="unicode-bidi:plaintext">' . $rich_mail_efb . '</div>');
					continue;
				}

				if (isset($c['currency'])) { $currency = $c['currency']; }

				if (isset($c['value']) && $c['type']!=="maps") {
					$c['value'] = $this->replaceContentMessageEfb($c['value']);
				}
				if (isset($c['qty'])) {
					$c['qty']  = $this->replaceContentMessageEfb($c['qty']);
				}

				$title = isset($c['name']) && is_string($c['name']) ? str_replace('@efb@dq#', '"', $c['name']) : (isset($c['name']) ? $c['name'] : '');
				$q     = '';

				if (isset($c['value']) && is_string($c['value'])) {
					// QA2-015: "M1, M2" (no trailing comma); a terms answer's [text](link) is a link.
					$q = str_replace('@efb!', ', ', preg_replace('/(?:@efb!)+\s*$/', '', $c['value']));
					$q = str_replace('@n#', '<br>', $q);
					$q = $this->email_escape_leaf_efb($q);
					if ($q !== '@file@') {
						$q = '<b>' . preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\s)"<]+)\)/', '<a href="$2">$1</a>', $q) . '</b>';
						// F01: phone numbers, IDs and IBANs read left to right in RTL mail clients
						// (+989121234567, not 989121234567+). Only values made of those characters.
						if (preg_match('/^[+(0-9A-Z][0-9A-Z +\-\/().:]*$/', $c['value'])) {
							$q = '<span dir="ltr" style="unicode-bidi:embed">'.$q.'</span>';
						}
					}
				}
				if (isset($c['qty'])) {
					$q .= ($q ? ' ' : '') . ': <b>'.$this->email_escape_leaf_efb($c['qty']).'</b>';
				}

				if (isset($c['value']) && $c['value']==='@file@' && !in_array(($c['url'] ?? ''), $list)) {
					/* F07 §9: every file of one field in one row, one link per line (the visitor's file
					 * name when the server kept it). A private file is a signed, expiring link and is
					 * never shown inline. */
					$group_efb = array();
					$fid_efb = isset($c['id_']) && is_string($c['id_']) ? $c['id_'] : '';
					if ($fid_efb !== '') {
						foreach ($content as $o_efb) {
							if (is_array($o_efb) && ($o_efb['value'] ?? '') === '@file@' && ($o_efb['id_'] ?? '') === $fid_efb && is_string($o_efb['url'] ?? null) && $o_efb['url'] !== '' && !in_array($o_efb['url'], $list, true)) $group_efb[$o_efb['url']] = $o_efb;
						}
					}
					if (count($group_efb) > 1) {
						$lines_efb = array();
						foreach ($group_efb as $g_url_efb => $g_efb) {
							$list[] = $g_url_efb;
							$g_show_efb = class_exists('\\Emsfb\\Uploads') ? \Emsfb\Uploads::display_url($g_url_efb, 'email') : $g_url_efb;
							$g_name_efb = isset($g_efb['fnm']) && is_string($g_efb['fnm']) && $g_efb['fnm'] !== '' ? $g_efb['fnm'] : wp_basename((string) strtok($g_url_efb, '?#'));
							$lines_efb[] = '<a href="'.esc_url($g_show_efb).'" target="_blank" rel="noopener noreferrer" style="text-decoration:none;unicode-bidi:plaintext;" dir="auto">'.esc_html($g_name_efb).'</a>';
						}
						$addPair($title ?: 'file', implode('<br>', $lines_efb));
						continue;
					}
					$url = $c['url'] ?? '';
					$nm  = isset($c['fnm']) && is_string($c['fnm']) && $c['fnm'] !== '' ? $c['fnm'] : ($c['name'] ?? (substr($url, strrpos($url,'/')+1)));
					$t   = strtolower($c['type'] ?? '');

					$list[] = $url;
					if (class_exists('\\Emsfb\\Uploads') && \Emsfb\Uploads::is_private_url($url)) {
						$url = \Emsfb\Uploads::display_url($url, 'email');
						if ($t === 'image') $t = 'document';
					}

					if (in_array($t, array('audio_recorder', 'video_recorder', 'screen_recorder'), true)) {
						$kind_label = $t === 'audio_recorder' ? esc_html__('Audio recording','easy-form-builder') : ($t === 'video_recorder' ? esc_html__('Video recording','easy-form-builder') : esc_html__('Screen recording','easy-form-builder'));
						$duration = isset($c['recording_duration']) && is_numeric($c['recording_duration']) ? max(0, intval($c['recording_duration'])) : 0;
						$duration_label = $duration > 0 ? ' (' . esc_html($duration . 's') . ')' : '';
						$q = '<a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer" style="text-decoration:none;">'.esc_html($kind_label . $duration_label . ' — ' . __('Download','easy-form-builder')).'</a>';
					} elseif ($t==='image') {
						$q = '<img src="'.esc_url($url).'" alt="'.esc_attr($nm).'" style="display:block;max-width:100%;height:auto;border:0;">';
					} elseif ($t==='document' || $t==='allformat') {
						$q = '<a href="'.esc_url($url).'" target="_blank" style="text-decoration:none;">'.esc_html($nm).'</a>';
					} elseif ($t==='media') {

						$audios = ['mp3','wav','ogg'];
						$isAudio = false;
						foreach($audios as $a){ if(strpos($url,$a)!==false){ $isAudio=true; break; } }
						if ($isAudio){
							$q = '<a href="'.esc_url($url).'" target="_blank" style="text-decoration:none;">'.esc_html($nm).'</a>';
						} else {
							$q = '<a href="'.esc_url($url).'" target="_blank" style="text-decoration:none;">'.$lanText['videoDownloadLink'].'</a>';
						}
					} else {
						$q = strlen($url)>1 ? '<a href="'.esc_url($url).'" target="_blank" style="text-decoration:none;">'.esc_html($nm).'</a>' : '<span>💤</span>';
					}
					$addPair($title ?: 'file', $q);
					continue;
				}

				// F05: a ranking as "1. … 2. …", an "Other" answer as "Other: text" (never priced), and the stored value of
				// a choice beside its label when they differ. Every piece escaped; mixed scripts keep their order.
				if (isset($c['type']) && $c['type'] === 'ranking') {
					$rk_l_efb = array_values(array_filter(explode('@efb!', isset($c['value']) && is_string($c['value']) ? $c['value'] : ''), 'strlen'));
					$rk_v_efb = array_values(array_filter(explode('@efb!', isset($c['ov']) && is_string($c['ov']) ? $c['ov'] : ''), 'strlen'));
					$rk_out_efb = array();
					foreach ($rk_l_efb as $rk_i_efb => $rk_x_efb) {
						$rk_line_efb = ($rk_i_efb + 1) . '. <bdi>' . $this->email_escape_leaf_efb($rk_x_efb) . '</bdi>';
						if (isset($rk_v_efb[$rk_i_efb]) && $rk_v_efb[$rk_i_efb] !== $rk_x_efb) $rk_line_efb .= ' <small>(' . $this->email_escape_leaf_efb($rk_v_efb[$rk_i_efb]) . ')</small>';
						$rk_out_efb[] = $rk_line_efb;
					}
					$addPair($title, '<b style="unicode-bidi:plaintext">' . implode('<br>', $rk_out_efb) . '</b>');
					continue;
				}
				if (!empty($c['other']) && isset($c['value']) && is_string($c['value'])) {
					$oth_t_efb = isset($lanText['otherOpt']) ? $lanText['otherOpt'] : (class_exists('\\Emsfb\\Choices') ? \Emsfb\Choices::t('otherOpt') : 'Other');
					$addPair($title, '<b style="unicode-bidi:plaintext">' . esc_html($oth_t_efb) . ': <bdi>' . $this->email_escape_leaf_efb($c['value']) . '</bdi></b>');
					if (isset($c['type']) && stripos($c['type'], 'checkbox') !== false) $checboxs[] = $c['id_'] ?? '';
					continue;
				}
				if (isset($c['ov']) && is_scalar($c['ov']) && (string) $c['ov'] !== '' && isset($c['value']) && is_string($c['value']) && str_replace('@efb!', '', (string) $c['ov']) !== str_replace('@efb!', '', $c['value'])) {
					$q .= ' <small>(' . $this->email_escape_leaf_efb(rtrim(str_replace('@efb!', ', ', (string) $c['ov']), ', ')) . ')</small>';
				}

				// F04: a number, slider or calc result with its display (disp, written by the server from the field's
				// format: separators, local digits, affixes, currency); the number is isolated so a currency or a
				// suffix next to it never flips in a right-to-left mail client.
				if (isset($c['type']) && in_array($c['type'], array('number', 'range', 'calc', 'blanks'), true) && isset($c['disp']) && is_string($c['disp']) && $c['disp'] !== '') {
					$addPair($title, '<b style="unicode-bidi:plaintext"><span dir="auto" style="unicode-bidi:isolate">' . $this->email_escape_leaf_efb($c['disp']) . '</span></b>');
					continue;
				}
				// F06: an advanced date as Settings > "Date display for admins" says (the site calendar and the
				// ISO date by default); the ISO part keeps its order in right-to-left mail clients.
				if (isset($c['type']) && $c['type']==='advdate' && class_exists('\\Emsfb\\Calendar')){
					$adv_txt = \Emsfb\Calendar::display_text($c, 'email');
					$adv_iso = isset($c['iso']) && is_string($c['iso']) && $c['iso'] !== '' ? $c['iso'] : (isset($c['value']) && is_string($c['value']) ? $c['value'] : '');
					$q = esc_html($adv_txt);
					if ($adv_iso !== '') $q = str_replace(esc_html('(' . $adv_iso . ')'), '<span dir="ltr" style="unicode-bidi:isolate">(' . esc_html($adv_iso) . ')</span>', $q);
					$addPair($title, '<b style="unicode-bidi:plaintext">' . $q . '</b>');
					continue;
				}
				if (isset($c['type']) && $c['type']==='esign'){
					$esign_src = isset($c['value']) && is_string($c['value']) && preg_match('/^data:image\/png;base64,[A-Za-z0-9+\/]+={0,2}$/', $c['value']) === 1 ? $c['value'] : '';
					$q = $esign_src !== ''
						? '<img src="'.$esign_src.'" alt="'.esc_attr($title).'" style="display:block;max-width:100%;height:auto;border:0;">'
						: '<code>'.$this->email_escape_leaf_efb($c['value'] ?? '').'</code>';
					// F10-E: a typed signature says so, with the name (text).
					$sig_typed_efb = class_exists('\\Emsfb\\Layout') ? \Emsfb\Layout::sig_text_of($c) : '';
					if ($esign_src !== '' && $sig_typed_efb !== '') $q .= '<div dir="auto" style="unicode-bidi:plaintext;font-size:13px;color:#555;">' . esc_html((isset($this->lanText['sigTyped']) ? $this->lanText['sigTyped'] : __('Typed signature', 'easy-form-builder')) . ': ' . str_replace('@efb@dq#', '"', $sig_typed_efb)) . '</div>';
					$addPair($title, $q);
					continue;
				}

				if (isset($c['type']) && $c['type']==='color'){
					/* The value goes into a style attribute: only the #rrggbb an
					 * <input type="color"> produces is printed. */
					$color_efb = isset($c['value']) && is_string($c['value']) && preg_match('/^#[0-9a-fA-F]{6}$/', $c['value']) === 1 ? $c['value'] : '';
					$q = $color_efb !== ''
						? '<span style="display:inline-block;width:50px;height:20px;vertical-align:middle;background:'.$color_efb.'"></span> '
							. '<span style="vertical-align:middle;">'.$color_efb.'</span>'
						: '<span style="vertical-align:middle;">'.$this->email_escape_leaf_efb($c['value'] ?? '').'</span>';
					$addPair($title, $q);
					continue;
				}

				if (isset($c['type']) && $c['type']==='maps'){
					if (is_array($c['value'] ?? null)){
						$q = '<a href="'.esc_url($link_w).'" style="text-decoration:none;">'.$lanText['msgemlmp'].'</a>';
						$addPair($title ?: 'Location', $q);
					}
					continue;
				}

				if (isset($c['type']) && $c['type']==='rating'){
					$stars = intval($c['value'] ?? 0);
					$q = str_repeat('⭐', $stars);
					$addPair($title ?: 'Rating', $q);
					continue;
				}

				if (isset($c['type']) && ($c['type']==='payCheckbox' || $c['type']==='payRadio')){
					$price = (float) ($c['price'] ?? 0);
					$total_amount += $price;
					$numberformat = $this->email_format_price_efb($price, $currency);
					$addPair($c['name'] ?? 'Item', '<b>'.$numberformat.'</b>');
					$checboxs[] = $c['id_'] ?? '';
					continue;
				}

				if (isset($c['type']) && $c['type']==='prcfld'){
					$numberformat = $this->email_format_price_efb((float) ($c['price'] ?? 0), $currency);
					$addPair($c['name'] ?? 'Price', '<b>'.$numberformat.'</b>');
					continue;
				}

				if (isset($c['type']) && $c['type']==='r_matrix' && !in_array(($c['id_'] ?? ''), $checboxs)){
					$checboxs[] = $c['id_'] ?? '';
					$vals = [];
					foreach($content as $op){
						if (($op['type'] ?? '')==='r_matrix' && ($op['id_'] ?? '')===($c['id_'] ?? '')){
							$vals[] = '<b>'.$this->email_escape_leaf_efb($op['value'] ?? '').'</b>';
						}
					}
					$addPair($title ?: 'Options', implode('<br>', $vals));
					continue;
				}

				if (isset($c['type']) && $c['type']==='payment'){
					if (($c['paymentGateway'] ?? '')==='stripe'){
						$numberformat = $this->email_format_price_efb((float) ($c['paymentAmount'] ?? 0), ($c['paymentcurrency'] ?? $currency));
						$addPair($lanText['payment'].' '.$lanText['id'], '<span>'.$this->email_escape_leaf_efb($c['paymentIntent'] ?? '').'</span>');
						$addPair($lanText['methodPayment'], '<span>'.$this->email_escape_leaf_efb($c['paymentmethod'] ?? '').'</span>');
						if (($c['paymentmethod'] ?? '')!=='charge'){
							$addPair($lanText['interval'], '<span>'.$this->email_escape_leaf_efb($c['interval'] ?? '').'</span>');
						}
						$addPair($lanText['payAmount'], '<span>'.$numberformat.'</span>');
						$addPair($lanText['ddate'], '<span>'.$this->email_escape_leaf_efb($c['paymentCreated'] ?? '').'</span>');
					} else {
						$addPair($lanText['payment'].' '.$lanText['id'], '<span>'.$this->email_escape_leaf_efb($c['paymentIntent'] ?? '').'</span>');
						$addPair($lanText['payAmount'], '<span>'.number_format(intval($c['total'] ?? 0),0,'.',',').' ریال</span>');
					}
					continue;
				}

				if (isset($c['id_']) && $c['id_']==='passwordRegisterEFB'){
					$q = '**********';
				}

				if (
					(!isset($c['type']) || $c['type']!=='checkbox') &&
					(!isset($c['value']) || $c['value']!=='@file@') &&
					(!isset($c['id_'])   || $c['id_']!=='payment')
				){

					/* Priced payment rows the dedicated branches above did not claim
					 * (paySelect, payMultiselect, and the option_payment rows stored
					 * when the payment intent was created). This is the row's final
					 * rendering - falling through to the generic $addPair below
					 * printed every one of them a second time. */
					if (isset($c['type']) && strpos($c['type'],'pay')!==false && isset($c['price'])){
						$total_amount += (float) $c['price'];
						$title = $c['value'] ?? ($title ?: 'Item');
						$q = $this->email_format_price_efb((float) $c['price'], $currency);
						$addPair($title, '<b>'.$q.'</b>');
						continue;
					}

					if (isset($c['type']) && strpos($c['type'],'imgRadio')!==false){
						$q = '<b>'.$this->email_escape_leaf_efb($c['value'] ?? '').'</b>';
					}

					if ($title==='file'){ $title = 'atcfle'; }

					if ($title!=='' || $q!==''){
						$addPair($title, $q);
					}
				}else if (isset($c['type']) && $c['type']==='checkbox' && isset($c['value']) && $c['value']!=='@file@') {
					// F05: $q carries the stored value beside the label when they differ.
					$addPair($title, $q !== '' ? $q : '<b>'.$this->email_escape_leaf_efb($c['value']).'</b>');
				}
			}

			$m .= '</table>';
			return $m;
		}

	function fun_imgRadio_efb($id ,$link,$row){

		$poster =  EMSFB_PLUGIN_URL . 'public/assets/images/efb-poster.svg';
		$u = function($url){
			$patterns = [
				'/http:@efb@/',
				'/https:@efb@/',
				'/@efb@/'
			];
			$replacements = [
				'http://',
				'https://',
				'/'
			];

			$processedLink = preg_replace($patterns, $replacements, $url);

			return $processedLink;
			};
		$value = $row->value ?? '';
		$sub_value = $row->sub_value ?? '';
		$link =strpos($link,'http')===false  ?  $poster : $row->src;
		$link = $u($link);
		return '
			<label class="efb  " id="'.$id.'_lab" for="'.$id.'">
			<div class="efb card col-md-3 mx-0 my-1 w-100" style="">
			<img src="'.$link.'" alt="'.$value.'" style="width: 100%"  id="'.$id.'_img">
			<div class="efb card-body">
				<h5 class="efb card-title text-dark" id="'.$id.'_value">'.$value.'</h5>
				<p class="efb card-text" id="'.$id.'_value_sub">'.$sub_value.'</p>
			</div>
			</div>
			</label>';
	}

	public function bootstrap_icon_efb($w){
		if($w==null || sizeof($w)==0) return;
		$st = ' .bi-123::before {content:"\f67f";} .bi-alarm-fill::before {content:"\f101";} .bi-alarm::before {content:"\f102";} .bi-align-bottom::before {content:"\f103";} .bi-align-center::before {content:"\f104";} .bi-align-end::before {content:"\f105";} .bi-align-middle::before {content:"\f106";} .bi-align-start::before {content:"\f107";} .bi-align-top::before {content:"\f108";} .bi-alt::before {content:"\f109";} .bi-app-indicator::before {content:"\f10a";} .bi-app::before {content:"\f10b";} .bi-archive-fill::before {content:"\f10c";} .bi-archive::before {content:"\f10d";} .bi-arrow-90deg-down::before {content:"\f10e";} .bi-arrow-90deg-left::before {content:"\f10f";} .bi-arrow-90deg-right::before {content:"\f110";} .bi-arrow-90deg-up::before {content:"\f111";} .bi-arrow-bar-down::before {content:"\f112";} .bi-arrow-bar-left::before {content:"\f113";} .bi-arrow-bar-right::before {content:"\f114";} .bi-arrow-bar-up::before {content:"\f115";} .bi-arrow-clockwise::before {content:"\f116";} .bi-arrow-counterclockwise::before {content:"\f117";} .bi-arrow-down-circle-fill::before {content:"\f118";} .bi-arrow-down-circle::before {content:"\f119";} .bi-arrow-down-left-circle-fill::before {content:"\f11a";} .bi-arrow-down-left-circle::before {content:"\f11b";} .bi-arrow-down-left-square-fill::before {content:"\f11c";} .bi-arrow-down-left-square::before {content:"\f11d";} .bi-arrow-down-left::before {content:"\f11e";} .bi-arrow-down-right-circle-fill::before {content:"\f11f";} .bi-arrow-down-right-circle::before {content:"\f120";} .bi-arrow-down-right-square-fill::before {content:"\f121";} .bi-arrow-down-right-square::before {content:"\f122";} .bi-arrow-down-right::before {content:"\f123";} .bi-arrow-down-short::before {content:"\f124";} .bi-arrow-down-square-fill::before {content:"\f125";} .bi-arrow-down-square::before {content:"\f126";} .bi-arrow-down-up::before {content:"\f127";} .bi-arrow-down::before {content:"\f128";} .bi-arrow-left-circle-fill::before {content:"\f129";} .bi-arrow-left-circle::before {content:"\f12a";} .bi-arrow-left-right::before {content:"\f12b";} .bi-arrow-left-short::before {content:"\f12c";} .bi-arrow-left-square-fill::before {content:"\f12d";} .bi-arrow-left-square::before {content:"\f12e";} .bi-arrow-left::before {content:"\f12f";} .bi-arrow-repeat::before {content:"\f130";} .bi-arrow-return-left::before {content:"\f131";} .bi-arrow-return-right::before {content:"\f132";} .bi-arrow-right-circle-fill::before {content:"\f133";} .bi-arrow-right-circle::before {content:"\f134";} .bi-arrow-right-short::before {content:"\f135";} .bi-arrow-right-square-fill::before {content:"\f136";} .bi-arrow-right-square::before {content:"\f137";} .bi-arrow-right::before {content:"\f138";} .bi-arrow-up-circle-fill::before {content:"\f139";} .bi-arrow-up-circle::before {content:"\f13a";} .bi-arrow-up-left-circle-fill::before {content:"\f13b";} .bi-arrow-up-left-circle::before {content:"\f13c";} .bi-arrow-up-left-square-fill::before {content:"\f13d";} .bi-arrow-up-left-square::before {content:"\f13e";} .bi-arrow-up-left::before {content:"\f13f";} .bi-arrow-up-right-circle-fill::before {content:"\f140";} .bi-arrow-up-right-circle::before {content:"\f141";} .bi-arrow-up-right-square-fill::before {content:"\f142";} .bi-arrow-up-right-square::before {content:"\f143";} .bi-arrow-up-right::before {content:"\f144";} .bi-arrow-up-short::before {content:"\f145";} .bi-arrow-up-square-fill::before {content:"\f146";} .bi-arrow-up-square::before {content:"\f147";} .bi-arrow-up::before {content:"\f148";} .bi-arrows-angle-contract::before {content:"\f149";} .bi-arrows-angle-expand::before {content:"\f14a";} .bi-arrows-collapse::before {content:"\f14b";} .bi-arrows-expand::before {content:"\f14c";} .bi-arrows-fullscreen::before {content:"\f14d";} .bi-arrows-move::before {content:"\f14e";} .bi-aspect-ratio-fill::before {content:"\f14f";} .bi-aspect-ratio::before {content:"\f150";} .bi-asterisk::before {content:"\f151";} .bi-at::before {content:"\f152";} .bi-award-fill::before {content:"\f153";} .bi-award::before {content:"\f154";} .bi-back::before {content:"\f155";} .bi-backspace-fill::before {content:"\f156";} .bi-backspace-reverse-fill::before {content:"\f157";} .bi-backspace-reverse::before {content:"\f158";} .bi-backspace::before {content:"\f159";} .bi-badge-3d-fill::before {content:"\f15a";} .bi-badge-3d::before {content:"\f15b";} .bi-badge-4k-fill::before {content:"\f15c";} .bi-badge-4k::before {content:"\f15d";} .bi-badge-8k-fill::before {content:"\f15e";} .bi-badge-8k::before {content:"\f15f";} .bi-badge-ad-fill::before {content:"\f160";} .bi-badge-ad::before {content:"\f161";} .bi-badge-ar-fill::before {content:"\f162";} .bi-badge-ar::before {content:"\f163";} .bi-badge-cc-fill::before {content:"\f164";} .bi-badge-cc::before {content:"\f165";} .bi-badge-hd-fill::before {content:"\f166";} .bi-badge-hd::before {content:"\f167";} .bi-badge-tm-fill::before {content:"\f168";} .bi-badge-tm::before {content:"\f169";} .bi-badge-vo-fill::before {content:"\f16a";} .bi-badge-vo::before {content:"\f16b";} .bi-badge-vr-fill::before {content:"\f16c";} .bi-badge-vr::before {content:"\f16d";} .bi-badge-wc-fill::before {content:"\f16e";} .bi-badge-wc::before {content:"\f16f";} .bi-bag-check-fill::before {content:"\f170";} .bi-bag-check::before {content:"\f171";} .bi-bag-dash-fill::before {content:"\f172";} .bi-bag-dash::before {content:"\f173";} .bi-bag-fill::before {content:"\f174";} .bi-bag-plus-fill::before {content:"\f175";} .bi-bag-plus::before {content:"\f176";} .bi-bag-x-fill::before {content:"\f177";} .bi-bag-x::before {content:"\f178";} .bi-bag::before {content:"\f179";} .bi-bar-chart-fill::before {content:"\f17a";} .bi-bar-chart-line-fill::before {content:"\f17b";} .bi-bar-chart-line::before {content:"\f17c";} .bi-bar-chart-steps::before {content:"\f17d";} .bi-bar-chart::before {content:"\f17e";} .bi-basket-fill::before {content:"\f17f";} .bi-basket::before {content:"\f180";} .bi-basket2-fill::before {content:"\f181";} .bi-basket2::before {content:"\f182";} .bi-basket3-fill::before {content:"\f183";} .bi-basket3::before {content:"\f184";} .bi-battery-charging::before {content:"\f185";} .bi-battery-full::before {content:"\f186";} .bi-battery-half::before {content:"\f187";} .bi-battery::before {content:"\f188";} .bi-bell-fill::before {content:"\f189";} .bi-bell::before {content:"\f18a";} .bi-bezier::before {content:"\f18b";} .bi-bezier2::before {content:"\f18c";} .bi-bicycle::before {content:"\f18d";} .bi-binoculars-fill::before {content:"\f18e";} .bi-binoculars::before {content:"\f18f";} .bi-blockquote-left::before {content:"\f190";} .bi-blockquote-right::before {content:"\f191";} .bi-book-fill::before {content:"\f192";} .bi-book-half::before {content:"\f193";} .bi-book::before {content:"\f194";} .bi-bookmark-check-fill::before {content:"\f195";} .bi-bookmark-check::before {content:"\f196";} .bi-bookmark-dash-fill::before {content:"\f197";} .bi-bookmark-dash::before {content:"\f198";} .bi-bookmark-fill::before {content:"\f199";} .bi-bookmark-heart-fill::before {content:"\f19a";} .bi-bookmark-heart::before {content:"\f19b";} .bi-bookmark-plus-fill::before {content:"\f19c";} .bi-bookmark-plus::before {content:"\f19d";} .bi-bookmark-star-fill::before {content:"\f19e";} .bi-bookmark-star::before {content:"\f19f";} .bi-bookmark-x-fill::before {content:"\f1a0";} .bi-bookmark-x::before {content:"\f1a1";} .bi-bookmark::before {content:"\f1a2";} .bi-bookmarks-fill::before {content:"\f1a3";} .bi-bookmarks::before {content:"\f1a4";} .bi-bookshelf::before {content:"\f1a5";} .bi-bootstrap-fill::before {content:"\f1a6";} .bi-bootstrap-reboot::before {content:"\f1a7";} .bi-bootstrap::before {content:"\f1a8";} .bi-border-all::before {content:"\f1a9";} .bi-border-bottom::before {content:"\f1aa";} .bi-border-center::before {content:"\f1ab";} .bi-border-inner::before {content:"\f1ac";} .bi-border-left::before {content:"\f1ad";} .bi-border-middle::before {content:"\f1ae";} .bi-border-outer::before {content:"\f1af";} .bi-border-right::before {content:"\f1b0";} .bi-border-style::before {content:"\f1b1";} .bi-border-top::before {content:"\f1b2";} .bi-border-width::before {content:"\f1b3";} .bi-border::before {content:"\f1b4";} .bi-bounding-box-circles::before {content:"\f1b5";} .bi-bounding-box::before {content:"\f1b6";} .bi-box-arrow-down-left::before {content:"\f1b7";} .bi-box-arrow-down-right::before {content:"\f1b8";} .bi-box-arrow-down::before {content:"\f1b9";} .bi-box-arrow-in-down-left::before {content:"\f1ba";} .bi-box-arrow-in-down-right::before {content:"\f1bb";} .bi-box-arrow-in-down::before {content:"\f1bc";} .bi-box-arrow-in-left::before {content:"\f1bd";} .bi-box-arrow-in-right::before {content:"\f1be";} .bi-box-arrow-in-up-left::before {content:"\f1bf";} .bi-box-arrow-in-up-right::before {content:"\f1c0";} .bi-box-arrow-in-up::before {content:"\f1c1";} .bi-box-arrow-left::before {content:"\f1c2";} .bi-box-arrow-right::before {content:"\f1c3";} .bi-box-arrow-up-left::before {content:"\f1c4";} .bi-box-arrow-up-right::before {content:"\f1c5";} .bi-box-arrow-up::before {content:"\f1c6";} .bi-box-seam::before {content:"\f1c7";} .bi-box::before {content:"\f1c8";} .bi-braces::before {content:"\f1c9";} .bi-bricks::before {content:"\f1ca";} .bi-briefcase-fill::before {content:"\f1cb";} .bi-briefcase::before {content:"\f1cc";} .bi-brightness-alt-high-fill::before {content:"\f1cd";} .bi-brightness-alt-high::before {content:"\f1ce";} .bi-brightness-alt-low-fill::before {content:"\f1cf";} .bi-brightness-alt-low::before {content:"\f1d0";} .bi-brightness-high-fill::before {content:"\f1d1";} .bi-brightness-high::before {content:"\f1d2";} .bi-brightness-low-fill::before {content:"\f1d3";} .bi-brightness-low::before {content:"\f1d4";} .bi-broadcast-pin::before {content:"\f1d5";} .bi-broadcast::before {content:"\f1d6";} .bi-brush-fill::before {content:"\f1d7";} .bi-brush::before {content:"\f1d8";} .bi-bucket-fill::before {content:"\f1d9";} .bi-bucket::before {content:"\f1da";} .bi-bug-fill::before {content:"\f1db";} .bi-bug::before {content:"\f1dc";} .bi-building::before {content:"\f1dd";} .bi-bullseye::before {content:"\f1de";} .bi-calculator-fill::before {content:"\f1df";} .bi-calculator::before {content:"\f1e0";} .bi-calendar-check-fill::before {content:"\f1e1";} .bi-calendar-check::before {content:"\f1e2";} .bi-calendar-date-fill::before {content:"\f1e3";} .bi-calendar-date::before {content:"\f1e4";} .bi-calendar-day-fill::before {content:"\f1e5";} .bi-calendar-day::before {content:"\f1e6";} .bi-calendar-event-fill::before {content:"\f1e7";} .bi-calendar-event::before {content:"\f1e8";} .bi-calendar-fill::before {content:"\f1e9";} .bi-calendar-minus-fill::before {content:"\f1ea";} .bi-calendar-minus::before {content:"\f1eb";} .bi-calendar-month-fill::before {content:"\f1ec";} .bi-calendar-month::before {content:"\f1ed";} .bi-calendar-plus-fill::before {content:"\f1ee";} .bi-calendar-plus::before {content:"\f1ef";} .bi-calendar-range-fill::before {content:"\f1f0";} .bi-calendar-range::before {content:"\f1f1";} .bi-calendar-week-fill::before {content:"\f1f2";} .bi-calendar-week::before {content:"\f1f3";} .bi-calendar-x-fill::before {content:"\f1f4";} .bi-calendar-x::before {content:"\f1f5";} .bi-calendar::before {content:"\f1f6";} .bi-calendar2-check-fill::before {content:"\f1f7";} .bi-calendar2-check::before {content:"\f1f8";} .bi-calendar2-date-fill::before {content:"\f1f9";} .bi-calendar2-date::before {content:"\f1fa";} .bi-calendar2-day-fill::before {content:"\f1fb";} .bi-calendar2-day::before {content:"\f1fc";} .bi-calendar2-event-fill::before {content:"\f1fd";} .bi-calendar2-event::before {content:"\f1fe";} .bi-calendar2-fill::before {content:"\f1ff";} .bi-calendar2-minus-fill::before {content:"\f200";} .bi-calendar2-minus::before {content:"\f201";} .bi-calendar2-month-fill::before {content:"\f202";} .bi-calendar2-month::before {content:"\f203";} .bi-calendar2-plus-fill::before {content:"\f204";} .bi-calendar2-plus::before {content:"\f205";} .bi-calendar2-range-fill::before {content:"\f206";} .bi-calendar2-range::before {content:"\f207";} .bi-calendar2-week-fill::before {content:"\f208";} .bi-calendar2-week::before {content:"\f209";} .bi-calendar2-x-fill::before {content:"\f20a";} .bi-calendar2-x::before {content:"\f20b";} .bi-calendar2::before {content:"\f20c";} .bi-calendar3-event-fill::before {content:"\f20d";} .bi-calendar3-event::before {content:"\f20e";} .bi-calendar3-fill::before {content:"\f20f";} .bi-calendar3-range-fill::before {content:"\f210";} .bi-calendar3-range::before {content:"\f211";} .bi-calendar3-week-fill::before {content:"\f212";} .bi-calendar3-week::before {content:"\f213";} .bi-calendar3::before {content:"\f214";} .bi-calendar4-event::before {content:"\f215";} .bi-calendar4-range::before {content:"\f216";} .bi-calendar4-week::before {content:"\f217";} .bi-calendar4::before {content:"\f218";} .bi-camera-fill::before {content:"\f219";} .bi-camera-reels-fill::before {content:"\f21a";} .bi-camera-reels::before {content:"\f21b";} .bi-camera-video-fill::before {content:"\f21c";} .bi-camera-video-off-fill::before {content:"\f21d";} .bi-camera-video-off::before {content:"\f21e";} .bi-camera-video::before {content:"\f21f";} .bi-camera::before {content:"\f220";} .bi-camera2::before {content:"\f221";} .bi-capslock-fill::before {content:"\f222";} .bi-capslock::before {content:"\f223";} .bi-card-checklist::before {content:"\f224";} .bi-card-heading::before {content:"\f225";} .bi-card-image::before {content:"\f226";} .bi-card-list::before {content:"\f227";} .bi-card-text::before {content:"\f228";} .bi-caret-down-fill::before {content:"\f229";} .bi-caret-down-square-fill::before {content:"\f22a";} .bi-caret-down-square::before {content:"\f22b";} .bi-caret-down::before {content:"\f22c";} .bi-caret-left-fill::before {content:"\f22d";} .bi-caret-left-square-fill::before {content:"\f22e";} .bi-caret-left-square::before {content:"\f22f";} .bi-caret-left::before {content:"\f230";} .bi-caret-right-fill::before {content:"\f231";} .bi-caret-right-square-fill::before {content:"\f232";} .bi-caret-right-square::before {content:"\f233";} .bi-caret-right::before {content:"\f234";} .bi-caret-up-fill::before {content:"\f235";} .bi-caret-up-square-fill::before {content:"\f236";} .bi-caret-up-square::before {content:"\f237";} .bi-caret-up::before {content:"\f238";} .bi-cart-check-fill::before {content:"\f239";} .bi-cart-check::before {content:"\f23a";} .bi-cart-dash-fill::before {content:"\f23b";} .bi-cart-dash::before {content:"\f23c";} .bi-cart-fill::before {content:"\f23d";} .bi-cart-plus-fill::before {content:"\f23e";} .bi-cart-plus::before {content:"\f23f";} .bi-cart-x-fill::before {content:"\f240";} .bi-cart-x::before {content:"\f241";} .bi-cart::before {content:"\f242";} .bi-cart2::before {content:"\f243";} .bi-cart3::before {content:"\f244";} .bi-cart4::before {content:"\f245";} .bi-cash-stack::before {content:"\f246";} .bi-cash::before {content:"\f247";} .bi-cast::before {content:"\f248";} .bi-chat-dots-fill::before {content:"\f249";} .bi-chat-dots::before {content:"\f24a";} .bi-chat-fill::before {content:"\f24b";} .bi-chat-left-dots-fill::before {content:"\f24c";} .bi-chat-left-dots::before {content:"\f24d";} .bi-chat-left-fill::before {content:"\f24e";} .bi-chat-left-quote-fill::before {content:"\f24f";} .bi-chat-left-quote::before {content:"\f250";} .bi-chat-left-text-fill::before {content:"\f251";} .bi-chat-left-text::before {content:"\f252";} .bi-chat-left::before {content:"\f253";} .bi-chat-quote-fill::before {content:"\f254";} .bi-chat-quote::before {content:"\f255";} .bi-chat-right-dots-fill::before {content:"\f256";} .bi-chat-right-dots::before {content:"\f257";} .bi-chat-right-fill::before {content:"\f258";} .bi-chat-right-quote-fill::before {content:"\f259";} .bi-chat-right-quote::before {content:"\f25a";} .bi-chat-right-text-fill::before {content:"\f25b";} .bi-chat-right-text::before {content:"\f25c";} .bi-chat-right::before {content:"\f25d";} .bi-chat-square-dots-fill::before {content:"\f25e";} .bi-chat-square-dots::before {content:"\f25f";} .bi-chat-square-fill::before {content:"\f260";} .bi-chat-square-quote-fill::before {content:"\f261";} .bi-chat-square-quote::before {content:"\f262";} .bi-chat-square-text-fill::before {content:"\f263";} .bi-chat-square-text::before {content:"\f264";} .bi-chat-square::before {content:"\f265";} .bi-chat-text-fill::before {content:"\f266";} .bi-chat-text::before {content:"\f267";} .bi-chat::before {content:"\f268";} .bi-check-all::before {content:"\f269";} .bi-check-circle-fill::before {content:"\f26a";} .bi-check-circle::before {content:"\f26b";} .bi-check-square-fill::before {content:"\f26c";} .bi-check-square::before {content:"\f26d";} .bi-check::before {content:"\f26e";} .bi-check2-all::before {content:"\f26f";} .bi-check2-circle::before {content:"\f270";} .bi-check2-square::before {content:"\f271";} .bi-check2::before {content:"\f272";} .bi-chevron-bar-contract::before {content:"\f273";} .bi-chevron-bar-down::before {content:"\f274";} .bi-chevron-bar-expand::before {content:"\f275";} .bi-chevron-bar-left::before {content:"\f276";} .bi-chevron-bar-right::before {content:"\f277";} .bi-chevron-bar-up::before {content:"\f278";} .bi-chevron-compact-down::before {content:"\f279";} .bi-chevron-compact-left::before {content:"\f27a";} .bi-chevron-compact-right::before {content:"\f27b";} .bi-chevron-compact-up::before {content:"\f27c";} .bi-chevron-contract::before {content:"\f27d";} .bi-chevron-double-down::before {content:"\f27e";} .bi-chevron-double-left::before {content:"\f27f";} .bi-chevron-double-right::before {content:"\f280";} .bi-chevron-double-up::before {content:"\f281";} .bi-chevron-down::before {content:"\f282";} .bi-chevron-expand::before {content:"\f283";} .bi-chevron-left::before {content:"\f284";} .bi-chevron-right::before {content:"\f285";} .bi-chevron-up::before {content:"\f286";} .bi-circle-fill::before {content:"\f287";} .bi-circle-half::before {content:"\f288";} .bi-circle-square::before {content:"\f289";} .bi-circle::before {content:"\f28a";} .bi-clipboard-check::before {content:"\f28b";} .bi-clipboard-data::before {content:"\f28c";} .bi-clipboard-minus::before {content:"\f28d";} .bi-clipboard-plus::before {content:"\f28e";} .bi-clipboard-x::before {content:"\f28f";} .bi-clipboard::before {content:"\f290";} .bi-clock-fill::before {content:"\f291";} .bi-clock-history::before {content:"\f292";} .bi-clock::before {content:"\f293";} .bi-cloud-arrow-down-fill::before {content:"\f294";} .bi-cloud-arrow-down::before {content:"\f295";} .bi-cloud-arrow-up-fill::before {content:"\f296";} .bi-cloud-arrow-up::before {content:"\f297";} .bi-cloud-check-fill::before {content:"\f298";} .bi-cloud-check::before {content:"\f299";} .bi-cloud-download-fill::before {content:"\f29a";} .bi-cloud-download::before {content:"\f29b";} .bi-cloud-drizzle-fill::before {content:"\f29c";} .bi-cloud-drizzle::before {content:"\f29d";} .bi-cloud-fill::before {content:"\f29e";} .bi-cloud-fog-fill::before {content:"\f29f";} .bi-cloud-fog::before {content:"\f2a0";} .bi-cloud-fog2-fill::before {content:"\f2a1";} .bi-cloud-fog2::before {content:"\f2a2";} .bi-cloud-hail-fill::before {content:"\f2a3";} .bi-cloud-hail::before {content:"\f2a4";} .bi-cloud-haze-fill::before {content:"\f2a6";} .bi-cloud-haze::before {content:"\f2a7";} .bi-cloud-haze2-fill::before {content:"\f2a8";} .bi-cloud-lightning-fill::before {content:"\f2a9";} .bi-cloud-lightning-rain-fill::before {content:"\f2aa";} .bi-cloud-lightning-rain::before {content:"\f2ab";} .bi-cloud-lightning::before {content:"\f2ac";} .bi-cloud-minus-fill::before {content:"\f2ad";} .bi-cloud-minus::before {content:"\f2ae";} .bi-cloud-moon-fill::before {content:"\f2af";} .bi-cloud-moon::before {content:"\f2b0";} .bi-cloud-plus-fill::before {content:"\f2b1";} .bi-cloud-plus::before {content:"\f2b2";} .bi-cloud-rain-fill::before {content:"\f2b3";} .bi-cloud-rain-heavy-fill::before {content:"\f2b4";} .bi-cloud-rain-heavy::before {content:"\f2b5";} .bi-cloud-rain::before {content:"\f2b6";} .bi-cloud-slash-fill::before {content:"\f2b7";} .bi-cloud-slash::before {content:"\f2b8";} .bi-cloud-sleet-fill::before {content:"\f2b9";} .bi-cloud-sleet::before {content:"\f2ba";} .bi-cloud-snow-fill::before {content:"\f2bb";} .bi-cloud-snow::before {content:"\f2bc";} .bi-cloud-sun-fill::before {content:"\f2bd";} .bi-cloud-sun::before {content:"\f2be";} .bi-cloud-upload-fill::before {content:"\f2bf";} .bi-cloud-upload::before {content:"\f2c0";} .bi-cloud::before {content:"\f2c1";} .bi-clouds-fill::before {content:"\f2c2";} .bi-clouds::before {content:"\f2c3";} .bi-cloudy-fill::before {content:"\f2c4";} .bi-cloudy::before {content:"\f2c5";} .bi-code-slash::before {content:"\f2c6";} .bi-code-square::before {content:"\f2c7";} .bi-code::before {content:"\f2c8";} .bi-collection-fill::before {content:"\f2c9";} .bi-collection-play-fill::before {content:"\f2ca";} .bi-collection-play::before {content:"\f2cb";} .bi-collection::before {content:"\f2cc";} .bi-columns-gap::before {content:"\f2cd";} .bi-columns::before {content:"\f2ce";} .bi-command::before {content:"\f2cf";} .bi-compass-fill::before {content:"\f2d0";} .bi-compass::before {content:"\f2d1";} .bi-cone-striped::before {content:"\f2d2";} .bi-cone::before {content:"\f2d3";} .bi-controller::before {content:"\f2d4";} .bi-cpu-fill::before {content:"\f2d5";} .bi-cpu::before {content:"\f2d6";} .bi-credit-card-2-back-fill::before {content:"\f2d7";} .bi-credit-card-2-back::before {content:"\f2d8";} .bi-credit-card-2-front-fill::before {content:"\f2d9";} .bi-credit-card-2-front::before {content:"\f2da";} .bi-credit-card-fill::before {content:"\f2db";} .bi-credit-card::before {content:"\f2dc";} .bi-crop::before {content:"\f2dd";} .bi-cup-fill::before {content:"\f2de";} .bi-cup-straw::before {content:"\f2df";} .bi-cup::before {content:"\f2e0";} .bi-cursor-fill::before {content:"\f2e1";} .bi-cursor-text::before {content:"\f2e2";} .bi-cursor::before {content:"\f2e3";} .bi-dash-circle-dotted::before {content:"\f2e4";} .bi-dash-circle-fill::before {content:"\f2e5";} .bi-dash-circle::before {content:"\f2e6";} .bi-dash-square-dotted::before {content:"\f2e7";} .bi-dash-square-fill::before {content:"\f2e8";} .bi-dash-square::before {content:"\f2e9";} .bi-dash::before {content:"\f2ea";} .bi-diagram-2-fill::before {content:"\f2eb";} .bi-diagram-2::before {content:"\f2ec";} .bi-diagram-3-fill::before {content:"\f2ed";} .bi-diagram-3::before {content:"\f2ee";} .bi-diamond-fill::before {content:"\f2ef";} .bi-diamond-half::before {content:"\f2f0";} .bi-diamond::before {content:"\f2f1";} .bi-dice-1-fill::before {content:"\f2f2";} .bi-dice-1::before {content:"\f2f3";} .bi-dice-2-fill::before {content:"\f2f4";} .bi-dice-2::before {content:"\f2f5";} .bi-dice-3-fill::before {content:"\f2f6";} .bi-dice-3::before {content:"\f2f7";} .bi-dice-4-fill::before {content:"\f2f8";} .bi-dice-4::before {content:"\f2f9";} .bi-dice-5-fill::before {content:"\f2fa";} .bi-dice-5::before {content:"\f2fb";} .bi-dice-6-fill::before {content:"\f2fc";} .bi-dice-6::before {content:"\f2fd";} .bi-disc-fill::before {content:"\f2fe";} .bi-disc::before {content:"\f2ff";} .bi-discord::before {content:"\f300";} .bi-display-fill::before {content:"\f301";} .bi-display::before {content:"\f302";} .bi-distribute-horizontal::before {content:"\f303";} .bi-distribute-vertical::before {content:"\f304";} .bi-door-closed-fill::before {content:"\f305";} .bi-door-closed::before {content:"\f306";} .bi-door-open-fill::before {content:"\f307";} .bi-door-open::before {content:"\f308";} .bi-dot::before {content:"\f309";} .bi-download::before {content:"\f30a";} .bi-droplet-fill::before {content:"\f30b";} .bi-droplet-half::before {content:"\f30c";} .bi-droplet::before {content:"\f30d";} .bi-earbuds::before {content:"\f30e";} .bi-easel-fill::before {content:"\f30f";} .bi-easel::before {content:"\f310";} .bi-egg-fill::before {content:"\f311";} .bi-egg-fried::before {content:"\f312";} .bi-egg::before {content:"\f313";} .bi-eject-fill::before {content:"\f314";} .bi-eject::before {content:"\f315";} .bi-emoji-angry-fill::before {content:"\f316";} .bi-emoji-angry::before {content:"\f317";} .bi-emoji-dizzy-fill::before {content:"\f318";} .bi-emoji-dizzy::before {content:"\f319";} .bi-emoji-expressionless-fill::before {content:"\f31a";} .bi-emoji-expressionless::before {content:"\f31b";} .bi-emoji-frown-fill::before {content:"\f31c";} .bi-emoji-frown::before {content:"\f31d";} .bi-emoji-heart-eyes-fill::before {content:"\f31e";} .bi-emoji-heart-eyes::before {content:"\f31f";} .bi-emoji-laughing-fill::before {content:"\f320";} .bi-emoji-laughing::before {content:"\f321";} .bi-emoji-neutral-fill::before {content:"\f322";} .bi-emoji-neutral::before {content:"\f323";} .bi-emoji-smile-fill::before {content:"\f324";} .bi-emoji-smile-upside-down-fill::before {content:"\f325";} .bi-emoji-smile-upside-down::before {content:"\f326";} .bi-emoji-smile::before {content:"\f327";} .bi-emoji-sunglasses-fill::before {content:"\f328";} .bi-emoji-sunglasses::before {content:"\f329";} .bi-emoji-wink-fill::before {content:"\f32a";} .bi-emoji-wink::before {content:"\f32b";} .bi-envelope-fill::before {content:"\f32c";} .bi-envelope-open-fill::before {content:"\f32d";} .bi-envelope-open::before {content:"\f32e";} .bi-envelope::before {content:"\f32f";} .bi-eraser-fill::before {content:"\f330";} .bi-eraser::before {content:"\f331";} .bi-exclamation-circle-fill::before {content:"\f332";} .bi-exclamation-circle::before {content:"\f333";} .bi-exclamation-diamond-fill::before {content:"\f334";} .bi-exclamation-diamond::before {content:"\f335";} .bi-exclamation-octagon-fill::before {content:"\f336";} .bi-exclamation-octagon::before {content:"\f337";} .bi-exclamation-square-fill::before {content:"\f338";} .bi-exclamation-square::before {content:"\f339";} .bi-exclamation-triangle-fill::before {content:"\f33a";} .bi-exclamation-triangle::before {content:"\f33b";} .bi-exclamation::before {content:"\f33c";} .bi-exclude::before {content:"\f33d";} .bi-eye-fill::before {content:"\f33e";} .bi-eye-slash-fill::before {content:"\f33f";} .bi-eye-slash::before {content:"\f340";} .bi-eye::before {content:"\f341";} .bi-eyedropper::before {content:"\f342";} .bi-eyeglasses::before {content:"\f343";} .bi-facebook::before {content:"\f344";} .bi-file-arrow-down-fill::before {content:"\f345";} .bi-file-arrow-down::before {content:"\f346";} .bi-file-arrow-up-fill::before {content:"\f347";} .bi-file-arrow-up::before {content:"\f348";} .bi-file-bar-graph-fill::before {content:"\f349";} .bi-file-bar-graph::before {content:"\f34a";} .bi-file-binary-fill::before {content:"\f34b";} .bi-file-binary::before {content:"\f34c";} .bi-file-break-fill::before {content:"\f34d";} .bi-file-break::before {content:"\f34e";} .bi-file-check-fill::before {content:"\f34f";} .bi-file-check::before {content:"\f350";} .bi-file-code-fill::before {content:"\f351";} .bi-file-code::before {content:"\f352";} .bi-file-diff-fill::before {content:"\f353";} .bi-file-diff::before {content:"\f354";} .bi-file-earmark-arrow-down-fill::before {content:"\f355";} .bi-file-earmark-arrow-down::before {content:"\f356";} .bi-file-earmark-arrow-up-fill::before {content:"\f357";} .bi-file-earmark-arrow-up::before {content:"\f358";} .bi-file-earmark-bar-graph-fill::before {content:"\f359";} .bi-file-earmark-bar-graph::before {content:"\f35a";} .bi-file-earmark-binary-fill::before {content:"\f35b";} .bi-file-earmark-binary::before {content:"\f35c";} .bi-file-earmark-break-fill::before {content:"\f35d";} .bi-file-earmark-break::before {content:"\f35e";} .bi-file-earmark-check-fill::before {content:"\f35f";} .bi-file-earmark-check::before {content:"\f360";} .bi-file-earmark-code-fill::before {content:"\f361";} .bi-file-earmark-code::before {content:"\f362";} .bi-file-earmark-diff-fill::before {content:"\f363";} .bi-file-earmark-diff::before {content:"\f364";} .bi-file-earmark-easel-fill::before {content:"\f365";} .bi-file-earmark-easel::before {content:"\f366";} .bi-file-earmark-excel-fill::before {content:"\f367";} .bi-file-earmark-excel::before {content:"\f368";} .bi-file-earmark-fill::before {content:"\f369";} .bi-file-earmark-font-fill::before {content:"\f36a";} .bi-file-earmark-font::before {content:"\f36b";} .bi-file-earmark-image-fill::before {content:"\f36c";} .bi-file-earmark-image::before {content:"\f36d";} .bi-file-earmark-lock-fill::before {content:"\f36e";} .bi-file-earmark-lock::before {content:"\f36f";} .bi-file-earmark-lock2-fill::before {content:"\f370";} .bi-file-earmark-lock2::before {content:"\f371";} .bi-file-earmark-medical-fill::before {content:"\f372";} .bi-file-earmark-medical::before {content:"\f373";} .bi-file-earmark-minus-fill::before {content:"\f374";} .bi-file-earmark-minus::before {content:"\f375";} .bi-file-earmark-music-fill::before {content:"\f376";} .bi-file-earmark-music::before {content:"\f377";} .bi-file-earmark-person-fill::before {content:"\f378";} .bi-file-earmark-person::before {content:"\f379";} .bi-file-earmark-play-fill::before {content:"\f37a";} .bi-file-earmark-play::before {content:"\f37b";} .bi-file-earmark-plus-fill::before {content:"\f37c";} .bi-file-earmark-plus::before {content:"\f37d";} .bi-file-earmark-post-fill::before {content:"\f37e";} .bi-file-earmark-post::before {content:"\f37f";} .bi-file-earmark-ppt-fill::before {content:"\f380";} .bi-file-earmark-ppt::before {content:"\f381";} .bi-file-earmark-richtext-fill::before {content:"\f382";} .bi-file-earmark-richtext::before {content:"\f383";} .bi-file-earmark-ruled-fill::before {content:"\f384";} .bi-file-earmark-ruled::before {content:"\f385";} .bi-file-earmark-slides-fill::before {content:"\f386";} .bi-file-earmark-slides::before {content:"\f387";} .bi-file-earmark-spreadsheet-fill::before {content:"\f388";} .bi-file-earmark-spreadsheet::before {content:"\f389";} .bi-file-earmark-text-fill::before {content:"\f38a";} .bi-file-earmark-text::before {content:"\f38b";} .bi-file-earmark-word-fill::before {content:"\f38c";} .bi-file-earmark-word::before {content:"\f38d";} .bi-file-earmark-x-fill::before {content:"\f38e";} .bi-file-earmark-x::before {content:"\f38f";} .bi-file-earmark-zip-fill::before {content:"\f390";} .bi-file-earmark-zip::before {content:"\f391";} .bi-file-earmark::before {content:"\f392";} .bi-file-easel-fill::before {content:"\f393";} .bi-file-easel::before {content:"\f394";} .bi-file-excel-fill::before {content:"\f395";} .bi-file-excel::before {content:"\f396";} .bi-file-fill::before {content:"\f397";} .bi-file-font-fill::before {content:"\f398";} .bi-file-font::before {content:"\f399";} .bi-file-image-fill::before {content:"\f39a";} .bi-file-image::before {content:"\f39b";} .bi-file-lock-fill::before {content:"\f39c";} .bi-file-lock::before {content:"\f39d";} .bi-file-lock2-fill::before {content:"\f39e";} .bi-file-lock2::before {content:"\f39f";} .bi-file-medical-fill::before {content:"\f3a0";} .bi-file-medical::before {content:"\f3a1";} .bi-file-minus-fill::before {content:"\f3a2";} .bi-file-minus::before {content:"\f3a3";} .bi-file-music-fill::before {content:"\f3a4";} .bi-file-music::before {content:"\f3a5";} .bi-file-person-fill::before {content:"\f3a6";} .bi-file-person::before {content:"\f3a7";} .bi-file-play-fill::before {content:"\f3a8";} .bi-file-play::before {content:"\f3a9";} .bi-file-plus-fill::before {content:"\f3aa";} .bi-file-plus::before {content:"\f3ab";} .bi-file-post-fill::before {content:"\f3ac";} .bi-file-post::before {content:"\f3ad";} .bi-file-ppt-fill::before {content:"\f3ae";} .bi-file-ppt::before {content:"\f3af";} .bi-file-richtext-fill::before {content:"\f3b0";} .bi-file-richtext::before {content:"\f3b1";} .bi-file-ruled-fill::before {content:"\f3b2";} .bi-file-ruled::before {content:"\f3b3";} .bi-file-slides-fill::before {content:"\f3b4";} .bi-file-slides::before {content:"\f3b5";} .bi-file-spreadsheet-fill::before {content:"\f3b6";} .bi-file-spreadsheet::before {content:"\f3b7";} .bi-file-text-fill::before {content:"\f3b8";} .bi-file-text::before {content:"\f3b9";} .bi-file-word-fill::before {content:"\f3ba";} .bi-file-word::before {content:"\f3bb";} .bi-file-x-fill::before {content:"\f3bc";} .bi-file-x::before {content:"\f3bd";} .bi-file-zip-fill::before {content:"\f3be";} .bi-file-zip::before {content:"\f3bf";} .bi-file::before {content:"\f3c0";} .bi-files-alt::before {content:"\f3c1";} .bi-files::before {content:"\f3c2";} .bi-film::before {content:"\f3c3";} .bi-filter-circle-fill::before {content:"\f3c4";} .bi-filter-circle::before {content:"\f3c5";} .bi-filter-left::before {content:"\f3c6";} .bi-filter-right::before {content:"\f3c7";} .bi-filter-square-fill::before {content:"\f3c8";} .bi-filter-square::before {content:"\f3c9";} .bi-filter::before {content:"\f3ca";} .bi-flag-fill::before {content:"\f3cb";} .bi-flag::before {content:"\f3cc";} .bi-flower1::before {content:"\f3cd";} .bi-flower2::before {content:"\f3ce";} .bi-flower3::before {content:"\f3cf";} .bi-folder-check::before {content:"\f3d0";} .bi-folder-fill::before {content:"\f3d1";} .bi-folder-minus::before {content:"\f3d2";} .bi-folder-plus::before {content:"\f3d3";} .bi-folder-symlink-fill::before {content:"\f3d4";} .bi-folder-symlink::before {content:"\f3d5";} .bi-folder-x::before {content:"\f3d6";} .bi-folder::before {content:"\f3d7";} .bi-folder2-open::before {content:"\f3d8";} .bi-folder2::before {content:"\f3d9";} .bi-fonts::before {content:"\f3da";} .bi-forward-fill::before {content:"\f3db";} .bi-forward::before {content:"\f3dc";} .bi-front::before {content:"\f3dd";} .bi-fullscreen-exit::before {content:"\f3de";} .bi-fullscreen::before {content:"\f3df";} .bi-funnel-fill::before {content:"\f3e0";} .bi-funnel::before {content:"\f3e1";} .bi-gear-fill::before {content:"\f3e2";} .bi-gear-wide-connected::before {content:"\f3e3";} .bi-gear-wide::before {content:"\f3e4";} .bi-gear::before {content:"\f3e5";} .bi-gem::before {content:"\f3e6";} .bi-geo-alt-fill::before {content:"\f3e7";} .bi-geo-alt::before {content:"\f3e8";} .bi-geo-fill::before {content:"\f3e9";} .bi-geo::before {content:"\f3ea";} .bi-gift-fill::before {content:"\f3eb";} .bi-gift::before {content:"\f3ec";} .bi-github::before {content:"\f3ed";} .bi-globe::before {content:"\f3ee";} .bi-globe2::before {content:"\f3ef";} .bi-google::before {content:"\f3f0";} .bi-graph-down::before {content:"\f3f1";} .bi-graph-up::before {content:"\f3f2";} .bi-grid-1x2-fill::before {content:"\f3f3";} .bi-grid-1x2::before {content:"\f3f4";} .bi-grid-3x2-gap-fill::before {content:"\f3f5";} .bi-grid-3x2-gap::before {content:"\f3f6";} .bi-grid-3x2::before {content:"\f3f7";} .bi-grid-3x3-gap-fill::before {content:"\f3f8";} .bi-grid-3x3-gap::before {content:"\f3f9";} .bi-grid-3x3::before {content:"\f3fa";} .bi-grid-fill::before {content:"\f3fb";} .bi-grid::before {content:"\f3fc";} .bi-grip-horizontal::before {content:"\f3fd";} .bi-grip-vertical::before {content:"\f3fe";} .bi-hammer::before {content:"\f3ff";} .bi-hand-index-fill::before {content:"\f400";} .bi-hand-index-thumb-fill::before {content:"\f401";} .bi-hand-index-thumb::before {content:"\f402";} .bi-hand-index::before {content:"\f403";} .bi-hand-thumbs-down-fill::before {content:"\f404";} .bi-hand-thumbs-down::before {content:"\f405";} .bi-hand-thumbs-up-fill::before {content:"\f406";} .bi-hand-thumbs-up::before {content:"\f407";} .bi-handbag-fill::before {content:"\f408";} .bi-handbag::before {content:"\f409";} .bi-hash::before {content:"\f40a";} .bi-hdd-fill::before {content:"\f40b";} .bi-hdd-network-fill::before {content:"\f40c";} .bi-hdd-network::before {content:"\f40d";} .bi-hdd-rack-fill::before {content:"\f40e";} .bi-hdd-rack::before {content:"\f40f";} .bi-hdd-stack-fill::before {content:"\f410";} .bi-hdd-stack::before {content:"\f411";} .bi-hdd::before {content:"\f412";} .bi-headphones::before {content:"\f413";} .bi-headset::before {content:"\f414";} .bi-heart-fill::before {content:"\f415";} .bi-heart-half::before {content:"\f416";} .bi-heart::before {content:"\f417";} .bi-heptagon-fill::before {content:"\f418";} .bi-heptagon-half::before {content:"\f419";} .bi-heptagon::before {content:"\f41a";} .bi-hexagon-fill::before {content:"\f41b";} .bi-hexagon-half::before {content:"\f41c";} .bi-hexagon::before {content:"\f41d";} .bi-hourglass-bottom::before {content:"\f41e";} .bi-hourglass-split::before {content:"\f41f";} .bi-hourglass-top::before {content:"\f420";} .bi-hourglass::before {content:"\f421";} .bi-house-door-fill::before {content:"\f422";} .bi-house-door::before {content:"\f423";} .bi-house-fill::before {content:"\f424";} .bi-house::before {content:"\f425";} .bi-hr::before {content:"\f426";} .bi-hurricane::before {content:"\f427";} .bi-image-alt::before {content:"\f428";} .bi-image-fill::before {content:"\f429";} .bi-image::before {content:"\f42a";} .bi-images::before {content:"\f42b";} .bi-inbox-fill::before {content:"\f42c";} .bi-inbox::before {content:"\f42d";} .bi-inboxes-fill::before {content:"\f42e";} .bi-inboxes::before {content:"\f42f";} .bi-info-circle-fill::before {content:"\f430";} .bi-info-circle::before {content:"\f431";} .bi-info-square-fill::before {content:"\f432";} .bi-info-square::before {content:"\f433";} .bi-info::before {content:"\f434";} .bi-input-cursor-text::before {content:"\f435";} .bi-input-cursor::before {content:"\f436";} .bi-instagram::before {content:"\f437";} .bi-intersect::before {content:"\f438";} .bi-journal-album::before {content:"\f439";} .bi-journal-arrow-down::before {content:"\f43a";} .bi-journal-arrow-up::before {content:"\f43b";} .bi-journal-bookmark-fill::before {content:"\f43c";} .bi-journal-bookmark::before {content:"\f43d";} .bi-journal-check::before {content:"\f43e";} .bi-journal-code::before {content:"\f43f";} .bi-journal-medical::before {content:"\f440";} .bi-journal-minus::before {content:"\f441";} .bi-journal-plus::before {content:"\f442";} .bi-journal-richtext::before {content:"\f443";} .bi-journal-text::before {content:"\f444";} .bi-journal-x::before {content:"\f445";} .bi-journal::before {content:"\f446";} .bi-journals::before {content:"\f447";} .bi-joystick::before {content:"\f448";} .bi-justify-left::before {content:"\f449";} .bi-justify-right::before {content:"\f44a";} .bi-justify::before {content:"\f44b";} .bi-kanban-fill::before {content:"\f44c";} .bi-kanban::before {content:"\f44d";} .bi-key-fill::before {content:"\f44e";} .bi-key::before {content:"\f44f";} .bi-keyboard-fill::before {content:"\f450";} .bi-keyboard::before {content:"\f451";} .bi-ladder::before {content:"\f452";} .bi-lamp-fill::before {content:"\f453";} .bi-lamp::before {content:"\f454";} .bi-laptop-fill::before {content:"\f455";} .bi-laptop::before {content:"\f456";} .bi-layer-backward::before {content:"\f457";} .bi-layer-forward::before {content:"\f458";} .bi-layers-fill::before {content:"\f459";} .bi-layers-half::before {content:"\f45a";} .bi-layers::before {content:"\f45b";} .bi-layout-sidebar-inset-reverse::before {content:"\f45c";} .bi-layout-sidebar-inset::before {content:"\f45d";} .bi-layout-sidebar-reverse::before {content:"\f45e";} .bi-layout-sidebar::before {content:"\f45f";} .bi-layout-split::before {content:"\f460";} .bi-layout-text-sidebar-reverse::before {content:"\f461";} .bi-layout-text-sidebar::before {content:"\f462";} .bi-layout-text-window-reverse::before {content:"\f463";} .bi-layout-text-window::before {content:"\f464";} .bi-layout-three-columns::before {content:"\f465";} .bi-layout-wtf::before {content:"\f466";} .bi-life-preserver::before {content:"\f467";} .bi-lightbulb-fill::before {content:"\f468";} .bi-lightbulb-off-fill::before {content:"\f469";} .bi-lightbulb-off::before {content:"\f46a";} .bi-lightbulb::before {content:"\f46b";} .bi-lightning-charge-fill::before {content:"\f46c";} .bi-lightning-charge::before {content:"\f46d";} .bi-lightning-fill::before {content:"\f46e";} .bi-lightning::before {content:"\f46f";} .bi-link-45deg::before {content:"\f470";} .bi-link::before {content:"\f471";} .bi-linkedin::before {content:"\f472";} .bi-list-check::before {content:"\f473";} .bi-list-nested::before {content:"\f474";} .bi-list-ol::before {content:"\f475";} .bi-list-stars::before {content:"\f476";} .bi-list-task::before {content:"\f477";} .bi-list-ul::before {content:"\f478";} .bi-list::before {content:"\f479";} .bi-lock-fill::before {content:"\f47a";} .bi-lock::before {content:"\f47b";} .bi-mailbox::before {content:"\f47c";} .bi-mailbox2::before {content:"\f47d";} .bi-map-fill::before {content:"\f47e";} .bi-map::before {content:"\f47f";} .bi-markdown-fill::before {content:"\f480";} .bi-markdown::before {content:"\f481";} .bi-mask::before {content:"\f482";} .bi-megaphone-fill::before {content:"\f483";} .bi-megaphone::before {content:"\f484";} .bi-menu-app-fill::before {content:"\f485";} .bi-menu-app::before {content:"\f486";} .bi-menu-button-fill::before {content:"\f487";} .bi-menu-button-wide-fill::before {content:"\f488";} .bi-menu-button-wide::before {content:"\f489";} .bi-menu-button::before {content:"\f48a";} .bi-menu-down::before {content:"\f48b";} .bi-menu-up::before {content:"\f48c";} .bi-mic-fill::before {content:"\f48d";} .bi-mic-mute-fill::before {content:"\f48e";} .bi-mic-mute::before {content:"\f48f";} .bi-mic::before {content:"\f490";} .bi-minecart-loaded::before {content:"\f491";} .bi-minecart::before {content:"\f492";} .bi-moisture::before {content:"\f493";} .bi-moon-fill::before {content:"\f494";} .bi-moon-stars-fill::before {content:"\f495";} .bi-moon-stars::before {content:"\f496";} .bi-moon::before {content:"\f497";} .bi-mouse-fill::before {content:"\f498";} .bi-mouse::before {content:"\f499";} .bi-mouse2-fill::before {content:"\f49a";} .bi-mouse2::before {content:"\f49b";} .bi-mouse3-fill::before {content:"\f49c";} .bi-mouse3::before {content:"\f49d";} .bi-music-note-beamed::before {content:"\f49e";} .bi-music-note-list::before {content:"\f49f";} .bi-music-note::before {content:"\f4a0";} .bi-music-player-fill::before {content:"\f4a1";} .bi-music-player::before {content:"\f4a2";} .bi-newspaper::before {content:"\f4a3";} .bi-node-minus-fill::before {content:"\f4a4";} .bi-node-minus::before {content:"\f4a5";} .bi-node-plus-fill::before {content:"\f4a6";} .bi-node-plus::before {content:"\f4a7";} .bi-nut-fill::before {content:"\f4a8";} .bi-nut::before {content:"\f4a9";} .bi-octagon-fill::before {content:"\f4aa";} .bi-octagon-half::before {content:"\f4ab";} .bi-octagon::before {content:"\f4ac";} .bi-option::before {content:"\f4ad";} .bi-outlet::before {content:"\f4ae";} .bi-paint-bucket::before {content:"\f4af";} .bi-palette-fill::before {content:"\f4b0";} .bi-palette::before {content:"\f4b1";} .bi-palette2::before {content:"\f4b2";} .bi-paperclip::before {content:"\f4b3";} .bi-paragraph::before {content:"\f4b4";} .bi-patch-check-fill::before {content:"\f4b5";} .bi-patch-check::before {content:"\f4b6";} .bi-patch-exclamation-fill::before {content:"\f4b7";} .bi-patch-exclamation::before {content:"\f4b8";} .bi-patch-minus-fill::before {content:"\f4b9";} .bi-patch-minus::before {content:"\f4ba";} .bi-patch-plus-fill::before {content:"\f4bb";} .bi-patch-plus::before {content:"\f4bc";} .bi-patch-question-fill::before {content:"\f4bd";} .bi-patch-question::before {content:"\f4be";} .bi-pause-btn-fill::before {content:"\f4bf";} .bi-pause-btn::before {content:"\f4c0";} .bi-pause-circle-fill::before {content:"\f4c1";} .bi-pause-circle::before {content:"\f4c2";} .bi-pause-fill::before {content:"\f4c3";} .bi-pause::before {content:"\f4c4";} .bi-peace-fill::before {content:"\f4c5";} .bi-peace::before {content:"\f4c6";} .bi-pen-fill::before {content:"\f4c7";} .bi-pen::before {content:"\f4c8";} .bi-pencil-fill::before {content:"\f4c9";} .bi-pencil-square::before {content:"\f4ca";} .bi-pencil::before {content:"\f4cb";} .bi-pentagon-fill::before {content:"\f4cc";} .bi-pentagon-half::before {content:"\f4cd";} .bi-pentagon::before {content:"\f4ce";} .bi-people-fill::before {content:"\f4cf";} .bi-people::before {content:"\f4d0";} .bi-percent::before {content:"\f4d1";} .bi-person-badge-fill::before {content:"\f4d2";} .bi-person-badge::before {content:"\f4d3";} .bi-person-bounding-box::before {content:"\f4d4";} .bi-person-check-fill::before {content:"\f4d5";} .bi-person-check::before {content:"\f4d6";} .bi-person-circle::before {content:"\f4d7";} .bi-person-dash-fill::before {content:"\f4d8";} .bi-person-dash::before {content:"\f4d9";} .bi-person-fill::before {content:"\f4da";} .bi-person-lines-fill::before {content:"\f4db";} .bi-person-plus-fill::before {content:"\f4dc";} .bi-person-plus::before {content:"\f4dd";} .bi-person-square::before {content:"\f4de";} .bi-person-x-fill::before {content:"\f4df";} .bi-person-x::before {content:"\f4e0";} .bi-person::before {content:"\f4e1";} .bi-phone-fill::before {content:"\f4e2";} .bi-phone-landscape-fill::before {content:"\f4e3";} .bi-phone-landscape::before {content:"\f4e4";} .bi-phone-vibrate-fill::before {content:"\f4e5";} .bi-phone-vibrate::before {content:"\f4e6";} .bi-phone::before {content:"\f4e7";} .bi-pie-chart-fill::before {content:"\f4e8";} .bi-pie-chart::before {content:"\f4e9";} .bi-pin-angle-fill::before {content:"\f4ea";} .bi-pin-angle::before {content:"\f4eb";} .bi-pin-fill::before {content:"\f4ec";} .bi-pin::before {content:"\f4ed";} .bi-pip-fill::before {content:"\f4ee";} .bi-pip::before {content:"\f4ef";} .bi-play-btn-fill::before {content:"\f4f0";} .bi-play-btn::before {content:"\f4f1";} .bi-play-circle-fill::before {content:"\f4f2";} .bi-play-circle::before {content:"\f4f3";} .bi-play-fill::before {content:"\f4f4";} .bi-play::before {content:"\f4f5";} .bi-plug-fill::before {content:"\f4f6";} .bi-plug::before {content:"\f4f7";} .bi-plus-circle-dotted::before {content:"\f4f8";} .bi-plus-circle-fill::before {content:"\f4f9";} .bi-plus-circle::before {content:"\f4fa";} .bi-plus-square-dotted::before {content:"\f4fb";} .bi-plus-square-fill::before {content:"\f4fc";} .bi-plus-square::before {content:"\f4fd";} .bi-plus::before {content:"\f4fe";} .bi-power::before {content:"\f4ff";} .bi-printer-fill::before {content:"\f500";} .bi-printer::before {content:"\f501";} .bi-puzzle-fill::before {content:"\f502";} .bi-puzzle::before {content:"\f503";} .bi-question-circle-fill::before {content:"\f504";} .bi-question-circle::before {content:"\f505";} .bi-question-diamond-fill::before {content:"\f506";} .bi-question-diamond::before {content:"\f507";} .bi-question-octagon-fill::before {content:"\f508";} .bi-question-octagon::before {content:"\f509";} .bi-question-square-fill::before {content:"\f50a";} .bi-question-square::before {content:"\f50b";} .bi-question::before {content:"\f50c";} .bi-rainbow::before {content:"\f50d";} .bi-receipt-cutoff::before {content:"\f50e";} .bi-receipt::before {content:"\f50f";} .bi-reception-0::before {content:"\f510";} .bi-reception-1::before {content:"\f511";} .bi-reception-2::before {content:"\f512";} .bi-reception-3::before {content:"\f513";} .bi-reception-4::before {content:"\f514";} .bi-record-btn-fill::before {content:"\f515";} .bi-record-btn::before {content:"\f516";} .bi-record-circle-fill::before {content:"\f517";} .bi-record-circle::before {content:"\f518";} .bi-record-fill::before {content:"\f519";} .bi-record::before {content:"\f51a";} .bi-record2-fill::before {content:"\f51b";} .bi-record2::before {content:"\f51c";} .bi-reply-all-fill::before {content:"\f51d";} .bi-reply-all::before {content:"\f51e";} .bi-reply-fill::before {content:"\f51f";} .bi-reply::before {content:"\f520";} .bi-rss-fill::before {content:"\f521";} .bi-rss::before {content:"\f522";} .bi-rulers::before {content:"\f523";} .bi-save-fill::before {content:"\f524";} .bi-save::before {content:"\f525";} .bi-save2-fill::before {content:"\f526";} .bi-save2::before {content:"\f527";} .bi-scissors::before {content:"\f528";} .bi-screwdriver::before {content:"\f529";} .bi-search::before {content:"\f52a";} .bi-segmented-nav::before {content:"\f52b";} .bi-server::before {content:"\f52c";} .bi-share-fill::before {content:"\f52d";} .bi-share::before {content:"\f52e";} .bi-shield-check::before {content:"\f52f";} .bi-shield-exclamation::before {content:"\f530";} .bi-shield-fill-check::before {content:"\f531";} .bi-shield-fill-exclamation::before {content:"\f532";} .bi-shield-fill-minus::before {content:"\f533";} .bi-shield-fill-plus::before {content:"\f534";} .bi-shield-fill-x::before {content:"\f535";} .bi-shield-fill::before {content:"\f536";} .bi-shield-lock-fill::before {content:"\f537";} .bi-shield-lock::before {content:"\f538";} .bi-shield-minus::before {content:"\f539";} .bi-shield-plus::before {content:"\f53a";} .bi-shield-shaded::before {content:"\f53b";} .bi-shield-slash-fill::before {content:"\f53c";} .bi-shield-slash::before {content:"\f53d";} .bi-shield-x::before {content:"\f53e";} .bi-shield::before {content:"\f53f";} .bi-shift-fill::before {content:"\f540";} .bi-shift::before {content:"\f541";} .bi-shop-window::before {content:"\f542";} .bi-shop::before {content:"\f543";} .bi-shuffle::before {content:"\f544";} .bi-signpost-2-fill::before {content:"\f545";} .bi-signpost-2::before {content:"\f546";} .bi-signpost-fill::before {content:"\f547";} .bi-signpost-split-fill::before {content:"\f548";} .bi-signpost-split::before {content:"\f549";} .bi-signpost::before {content:"\f54a";} .bi-sim-fill::before {content:"\f54b";} .bi-sim::before {content:"\f54c";} .bi-skip-backward-btn-fill::before {content:"\f54d";} .bi-skip-backward-btn::before {content:"\f54e";} .bi-skip-backward-circle-fill::before {content:"\f54f";} .bi-skip-backward-circle::before {content:"\f550";} .bi-skip-backward-fill::before {content:"\f551";} .bi-skip-backward::before {content:"\f552";} .bi-skip-end-btn-fill::before {content:"\f553";} .bi-skip-end-btn::before {content:"\f554";} .bi-skip-end-circle-fill::before {content:"\f555";} .bi-skip-end-circle::before {content:"\f556";} .bi-skip-end-fill::before {content:"\f557";} .bi-skip-end::before {content:"\f558";} .bi-skip-forward-btn-fill::before {content:"\f559";} .bi-skip-forward-btn::before {content:"\f55a";} .bi-skip-forward-circle-fill::before {content:"\f55b";} .bi-skip-forward-circle::before {content:"\f55c";} .bi-skip-forward-fill::before {content:"\f55d";} .bi-skip-forward::before {content:"\f55e";} .bi-skip-start-btn-fill::before {content:"\f55f";} .bi-skip-start-btn::before {content:"\f560";} .bi-skip-start-circle-fill::before {content:"\f561";} .bi-skip-start-circle::before {content:"\f562";} .bi-skip-start-fill::before {content:"\f563";} .bi-skip-start::before {content:"\f564";} .bi-slack::before {content:"\f565";} .bi-slash-circle-fill::before {content:"\f566";} .bi-slash-circle::before {content:"\f567";} .bi-slash-square-fill::before {content:"\f568";} .bi-slash-square::before {content:"\f569";} .bi-slash::before {content:"\f56a";} .bi-sliders::before {content:"\f56b";} .bi-smartwatch::before {content:"\f56c";} .bi-snow::before {content:"\f56d";} .bi-snow2::before {content:"\f56e";} .bi-snow3::before {content:"\f56f";} .bi-sort-alpha-down-alt::before {content:"\f570";} .bi-sort-alpha-down::before {content:"\f571";} .bi-sort-alpha-up-alt::before {content:"\f572";} .bi-sort-alpha-up::before {content:"\f573";} .bi-sort-down-alt::before {content:"\f574";} .bi-sort-down::before {content:"\f575";} .bi-sort-numeric-down-alt::before {content:"\f576";} .bi-sort-numeric-down::before {content:"\f577";} .bi-sort-numeric-up-alt::before {content:"\f578";} .bi-sort-numeric-up::before {content:"\f579";} .bi-sort-up-alt::before {content:"\f57a";} .bi-sort-up::before {content:"\f57b";} .bi-soundwave::before {content:"\f57c";} .bi-speaker-fill::before {content:"\f57d";} .bi-speaker::before {content:"\f57e";} .bi-speedometer::before {content:"\f57f";} .bi-speedometer2::before {content:"\f580";} .bi-spellcheck::before {content:"\f581";} .bi-square-fill::before {content:"\f582";} .bi-square-half::before {content:"\f583";} .bi-square::before {content:"\f584";} .bi-stack::before {content:"\f585";} .bi-star-fill::before {content:"\f586";} .bi-star-half::before {content:"\f587";} .bi-star::before {content:"\f588";} .bi-stars::before {content:"\f589";} .bi-stickies-fill::before {content:"\f58a";} .bi-stickies::before {content:"\f58b";} .bi-sticky-fill::before {content:"\f58c";} .bi-sticky::before {content:"\f58d";} .bi-stop-btn-fill::before {content:"\f58e";} .bi-stop-btn::before {content:"\f58f";} .bi-stop-circle-fill::before {content:"\f590";} .bi-stop-circle::before {content:"\f591";} .bi-stop-fill::before {content:"\f592";} .bi-stop::before {content:"\f593";} .bi-stoplights-fill::before {content:"\f594";} .bi-stoplights::before {content:"\f595";} .bi-stopwatch-fill::before {content:"\f596";} .bi-stopwatch::before {content:"\f597";} .bi-subtract::before {content:"\f598";} .bi-suit-club-fill::before {content:"\f599";} .bi-suit-club::before {content:"\f59a";} .bi-suit-diamond-fill::before {content:"\f59b";} .bi-suit-diamond::before {content:"\f59c";} .bi-suit-heart-fill::before {content:"\f59d";} .bi-suit-heart::before {content:"\f59e";} .bi-suit-spade-fill::before {content:"\f59f";} .bi-suit-spade::before {content:"\f5a0";} .bi-sun-fill::before {content:"\f5a1";} .bi-sun::before {content:"\f5a2";} .bi-sunglasses::before {content:"\f5a3";} .bi-sunrise-fill::before {content:"\f5a4";} .bi-sunrise::before {content:"\f5a5";} .bi-sunset-fill::before {content:"\f5a6";} .bi-sunset::before {content:"\f5a7";} .bi-symmetry-horizontal::before {content:"\f5a8";} .bi-symmetry-vertical::before {content:"\f5a9";} .bi-table::before {content:"\f5aa";} .bi-tablet-fill::before {content:"\f5ab";} .bi-tablet-landscape-fill::before {content:"\f5ac";} .bi-tablet-landscape::before {content:"\f5ad";} .bi-tablet::before {content:"\f5ae";} .bi-tag-fill::before {content:"\f5af";} .bi-tag::before {content:"\f5b0";} .bi-tags-fill::before {content:"\f5b1";} .bi-tags::before {content:"\f5b2";} .bi-telegram::before {content:"\f5b3";} .bi-telephone-fill::before {content:"\f5b4";} .bi-telephone-forward-fill::before {content:"\f5b5";} .bi-telephone-forward::before {content:"\f5b6";} .bi-telephone-inbound-fill::before {content:"\f5b7";} .bi-telephone-inbound::before {content:"\f5b8";} .bi-telephone-minus-fill::before {content:"\f5b9";} .bi-telephone-minus::before {content:"\f5ba";} .bi-telephone-outbound-fill::before {content:"\f5bb";} .bi-telephone-outbound::before {content:"\f5bc";} .bi-telephone-plus-fill::before {content:"\f5bd";} .bi-telephone-plus::before {content:"\f5be";} .bi-telephone-x-fill::before {content:"\f5bf";} .bi-telephone-x::before {content:"\f5c0";} .bi-telephone::before {content:"\f5c1";} .bi-terminal-fill::before {content:"\f5c2";} .bi-terminal::before {content:"\f5c3";} .bi-text-center::before {content:"\f5c4";} .bi-text-indent-left::before {content:"\f5c5";} .bi-text-indent-right::before {content:"\f5c6";} .bi-text-left::before {content:"\f5c7";} .bi-text-paragraph::before {content:"\f5c8";} .bi-text-right::before {content:"\f5c9";} .bi-textarea-resize::before {content:"\f5ca";} .bi-textarea-t::before {content:"\f5cb";} .bi-textarea::before {content:"\f5cc";} .bi-thermometer-half::before {content:"\f5cd";} .bi-thermometer-high::before {content:"\f5ce";} .bi-thermometer-low::before {content:"\f5cf";} .bi-thermometer-snow::before {content:"\f5d0";} .bi-thermometer-sun::before {content:"\f5d1";} .bi-thermometer::before {content:"\f5d2";} .bi-three-dots-vertical::before {content:"\f5d3";} .bi-three-dots::before {content:"\f5d4";} .bi-toggle-off::before {content:"\f5d5";} .bi-toggle-on::before {content:"\f5d6";} .bi-toggle2-off::before {content:"\f5d7";} .bi-toggle2-on::before {content:"\f5d8";} .bi-toggles::before {content:"\f5d9";} .bi-toggles2::before {content:"\f5da";} .bi-tools::before {content:"\f5db";} .bi-tornado::before {content:"\f5dc";} .bi-trash-fill::before {content:"\f5dd";} .bi-trash::before {content:"\f5de";} .bi-trash2-fill::before {content:"\f5df";} .bi-trash2::before {content:"\f5e0";} .bi-tree-fill::before {content:"\f5e1";} .bi-tree::before {content:"\f5e2";} .bi-triangle-fill::before {content:"\f5e3";} .bi-triangle-half::before {content:"\f5e4";} .bi-triangle::before {content:"\f5e5";} .bi-trophy-fill::before {content:"\f5e6";} .bi-trophy::before {content:"\f5e7";} .bi-tropical-storm::before {content:"\f5e8";} .bi-truck-flatbed::before {content:"\f5e9";} .bi-truck::before {content:"\f5ea";} .bi-tsunami::before {content:"\f5eb";} .bi-tv-fill::before {content:"\f5ec";} .bi-tv::before {content:"\f5ed";} .bi-twitch::before {content:"\f5ee";} .bi-twitter::before {content:"\f5ef";} .bi-type-bold::before {content:"\f5f0";} .bi-type-h1::before {content:"\f5f1";} .bi-type-h2::before {content:"\f5f2";} .bi-type-h3::before {content:"\f5f3";} .bi-type-italic::before {content:"\f5f4";} .bi-type-strikethrough::before {content:"\f5f5";} .bi-type-underline::before {content:"\f5f6";} .bi-type::before {content:"\f5f7";} .bi-ui-checks-grid::before {content:"\f5f8";} .bi-ui-checks::before {content:"\f5f9";} .bi-ui-radios-grid::before {content:"\f5fa";} .bi-ui-radios::before {content:"\f5fb";} .bi-umbrella-fill::before {content:"\f5fc";} .bi-umbrella::before {content:"\f5fd";} .bi-union::before {content:"\f5fe";} .bi-unlock-fill::before {content:"\f5ff";} .bi-unlock::before {content:"\f600";} .bi-upc-scan::before {content:"\f601";} .bi-upc::before {content:"\f602";} .bi-upload::before {content:"\f603";} .bi-vector-pen::before {content:"\f604";} .bi-view-list::before {content:"\f605";} .bi-view-stacked::before {content:"\f606";} .bi-vinyl-fill::before {content:"\f607";} .bi-vinyl::before {content:"\f608";} .bi-voicemail::before {content:"\f609";} .bi-volume-down-fill::before {content:"\f60a";} .bi-volume-down::before {content:"\f60b";} .bi-volume-mute-fill::before {content:"\f60c";} .bi-volume-mute::before {content:"\f60d";} .bi-volume-off-fill::before {content:"\f60e";} .bi-volume-off::before {content:"\f60f";} .bi-volume-up-fill::before {content:"\f610";} .bi-volume-up::before {content:"\f611";} .bi-vr::before {content:"\f612";} .bi-wallet-fill::before {content:"\f613";} .bi-wallet::before {content:"\f614";} .bi-wallet2::before {content:"\f615";} .bi-watch::before {content:"\f616";} .bi-water::before {content:"\f617";} .bi-whatsapp::before {content:"\f618";} .bi-wifi-1::before {content:"\f619";} .bi-wifi-2::before {content:"\f61a";} .bi-wifi-off::before {content:"\f61b";} .bi-wifi::before {content:"\f61c";} .bi-wind::before {content:"\f61d";} .bi-window-dock::before {content:"\f61e";} .bi-window-sidebar::before {content:"\f61f";} .bi-window::before {content:"\f620";} .bi-wrench::before {content:"\f621";} .bi-x-circle-fill::before {content:"\f622";} .bi-x-circle::before {content:"\f623";} .bi-x-diamond-fill::before {content:"\f624";} .bi-x-diamond::before {content:"\f625";} .bi-x-octagon-fill::before {content:"\f626";} .bi-x-octagon::before {content:"\f627";} .bi-x-square-fill::before {content:"\f628";} .bi-x-square::before {content:"\f629";} .bi-x::before {content:"\f62a";} .bi-youtube::before {content:"\f62b";} .bi-zoom-in::before {content:"\f62c";} .bi-zoom-out::before {content:"\f62d";} .bi-bank::before {content:"\f62e";} .bi-bank2::before {content:"\f62f";} .bi-bell-slash-fill::before {content:"\f630";} .bi-bell-slash::before {content:"\f631";} .bi-cash-coin::before {content:"\f632";} .bi-check-lg::before {content:"\f633";} .bi-coin::before {content:"\f634";} .bi-currency-bitcoin::before {content:"\f635";} .bi-currency-dollar::before {content:"\f636";} .bi-currency-euro::before {content:"\f637";} .bi-currency-exchange::before {content:"\f638";} .bi-currency-pound::before {content:"\f639";} .bi-currency-yen::before {content:"\f63a";} .bi-dash-lg::before {content:"\f63b";} .bi-exclamation-lg::before {content:"\f63c";} .bi-file-earmark-pdf-fill::before {content:"\f63d";} .bi-file-earmark-pdf::before {content:"\f63e";} .bi-file-pdf-fill::before {content:"\f63f";} .bi-file-pdf::before {content:"\f640";} .bi-gender-ambiguous::before {content:"\f641";} .bi-gender-female::before {content:"\f642";} .bi-gender-male::before {content:"\f643";} .bi-gender-trans::before {content:"\f644";} .bi-headset-vr::before {content:"\f645";} .bi-info-lg::before {content:"\f646";} .bi-mastodon::before {content:"\f647";} .bi-messenger::before {content:"\f648";} .bi-piggy-bank-fill::before {content:"\f649";} .bi-piggy-bank::before {content:"\f64a";} .bi-pin-map-fill::before {content:"\f64b";} .bi-pin-map::before {content:"\f64c";} .bi-plus-lg::before {content:"\f64d";} .bi-question-lg::before {content:"\f64e";} .bi-recycle::before {content:"\f64f";} .bi-reddit::before {content:"\f650";} .bi-safe-fill::before {content:"\f651";} .bi-safe2-fill::before {content:"\f652";} .bi-safe2::before {content:"\f653";} .bi-sd-card-fill::before {content:"\f654";} .bi-sd-card::before {content:"\f655";} .bi-skype::before {content:"\f656";} .bi-slash-lg::before {content:"\f657";} .bi-translate::before {content:"\f658";} .bi-x-lg::before {content:"\f659";} .bi-safe::before {content:"\f65a";} .bi-apple::before {content:"\f65b";} .bi-microsoft::before {content:"\f65d";} .bi-windows::before {content:"\f65e";} .bi-behance::before {content:"\f65c";} .bi-dribbble::before {content:"\f65f";} .bi-line::before {content:"\f660";} .bi-medium::before {content:"\f661";} .bi-paypal::before {content:"\f662";} .bi-pinterest::before {content:"\f663";} .bi-signal::before {content:"\f664";} .bi-snapchat::before {content:"\f665";} .bi-spotify::before {content:"\f666";} .bi-stack-overflow::before {content:"\f667";} .bi-strava::before {content:"\f668";} .bi-wordpress::before {content:"\f669";} .bi-vimeo::before {content:"\f66a";} .bi-activity::before {content:"\f66b";} .bi-easel2-fill::before {content:"\f66c";} .bi-easel2::before {content:"\f66d";} .bi-easel3-fill::before {content:"\f66e";} .bi-easel3::before {content:"\f66f";} .bi-fan::before {content:"\f670";} .bi-fingerprint::before {content:"\f671";} .bi-graph-down-arrow::before {content:"\f672";} .bi-graph-up-arrow::before {content:"\f673";} .bi-hypnotize::before {content:"\f674";} .bi-magic::before {content:"\f675";} .bi-person-rolodex::before {content:"\f676";} .bi-person-video::before {content:"\f677";} .bi-person-video2::before {content:"\f678";} .bi-person-video3::before {content:"\f679";} .bi-person-workspace::before {content:"\f67a";} .bi-radioactive::before {content:"\f67b";} .bi-webcam-fill::before {content:"\f67c";} .bi-webcam::before {content:"\f67d";} .bi-yin-yang::before {content:"\f67e";} .bi-bandaid-fill::before {content:"\f680";} .bi-bandaid::before {content:"\f681";} .bi-bluetooth::before {content:"\f682";} .bi-body-text::before {content:"\f683";} .bi-boombox::before {content:"\f684";} .bi-boxes::before {content:"\f685";} .bi-dpad-fill::before {content:"\f686";} .bi-dpad::before {content:"\f687";} .bi-ear-fill::before {content:"\f688";} .bi-ear::before {content:"\f689";} .bi-envelope-check-fill::before {content:"\f68b";} .bi-envelope-check::before {content:"\f68c";} .bi-envelope-dash-fill::before {content:"\f68e";} .bi-envelope-dash::before {content:"\f68f";} .bi-envelope-exclamation-fill::before {content:"\f691";} .bi-envelope-exclamation::before {content:"\f692";} .bi-envelope-plus-fill::before {content:"\f693";} .bi-envelope-plus::before {content:"\f694";} .bi-envelope-slash-fill::before {content:"\f696";} .bi-envelope-slash::before {content:"\f697";} .bi-envelope-x-fill::before {content:"\f699";} .bi-envelope-x::before {content:"\f69a";} .bi-explicit-fill::before {content:"\f69b";} .bi-explicit::before {content:"\f69c";} .bi-git::before {content:"\f69d";} .bi-infinity::before {content:"\f69e";} .bi-list-columns-reverse::before {content:"\f69f";} .bi-list-columns::before {content:"\f6a0";} .bi-meta::before {content:"\f6a1";} .bi-nintendo-switch::before {content:"\f6a4";} .bi-pc-display-horizontal::before {content:"\f6a5";} .bi-pc-display::before {content:"\f6a6";} .bi-pc-horizontal::before {content:"\f6a7";} .bi-pc::before {content:"\f6a8";} .bi-playstation::before {content:"\f6a9";} .bi-plus-slash-minus::before {content:"\f6aa";} .bi-projector-fill::before {content:"\f6ab";} .bi-projector::before {content:"\f6ac";} .bi-qr-code-scan::before {content:"\f6ad";} .bi-qr-code::before {content:"\f6ae";} .bi-quora::before {content:"\f6af";} .bi-quote::before {content:"\f6b0";} .bi-robot::before {content:"\f6b1";} .bi-send-check-fill::before {content:"\f6b2";} .bi-send-check::before {content:"\f6b3";} .bi-send-dash-fill::before {content:"\f6b4";} .bi-send-dash::before {content:"\f6b5";} .bi-send-exclamation-fill::before {content:"\f6b7";} .bi-send-exclamation::before {content:"\f6b8";} .bi-send-fill::before {content:"\f6b9";} .bi-send-plus-fill::before {content:"\f6ba";} .bi-send-plus::before {content:"\f6bb";} .bi-send-slash-fill::before {content:"\f6bc";} .bi-send-slash::before {content:"\f6bd";} .bi-send-x-fill::before {content:"\f6be";} .bi-send-x::before {content:"\f6bf";} .bi-send::before {content:"\f6c0";} .bi-steam::before {content:"\f6c1";} .bi-terminal-dash::before {content:"\f6c3";} .bi-terminal-plus::before {content:"\f6c4";} .bi-terminal-split::before {content:"\f6c5";} .bi-ticket-detailed-fill::before {content:"\f6c6";} .bi-ticket-detailed::before {content:"\f6c7";} .bi-ticket-fill::before {content:"\f6c8";} .bi-ticket-perforated-fill::before {content:"\f6c9";} .bi-ticket-perforated::before {content:"\f6ca";} .bi-ticket::before {content:"\f6cb";} .bi-tiktok::before {content:"\f6cc";} .bi-window-dash::before {content:"\f6cd";} .bi-window-desktop::before {content:"\f6ce";} .bi-window-fullscreen::before {content:"\f6cf";} .bi-window-plus::before {content:"\f6d0";} .bi-window-split::before {content:"\f6d1";} .bi-window-stack::before {content:"\f6d2";} .bi-window-x::before {content:"\f6d3";} .bi-xbox::before {content:"\f6d4";} .bi-ethernet::before {content:"\f6d5";} .bi-hdmi-fill::before {content:"\f6d6";} .bi-hdmi::before {content:"\f6d7";} .bi-usb-c-fill::before {content:"\f6d8";} .bi-usb-c::before {content:"\f6d9";} .bi-usb-fill::before {content:"\f6da";} .bi-usb-plug-fill::before {content:"\f6db";} .bi-usb-plug::before {content:"\f6dc";} .bi-usb-symbol::before {content:"\f6dd";} .bi-usb::before {content:"\f6de";} .bi-boombox-fill::before {content:"\f6df";} .bi-displayport::before {content:"\f6e1";} .bi-gpu-card::before {content:"\f6e2";} .bi-memory::before {content:"\f6e3";} .bi-modem-fill::before {content:"\f6e4";} .bi-modem::before {content:"\f6e5";} .bi-motherboard-fill::before {content:"\f6e6";} .bi-motherboard::before {content:"\f6e7";} .bi-optical-audio-fill::before {content:"\f6e8";} .bi-optical-audio::before {content:"\f6e9";} .bi-pci-card::before {content:"\f6ea";} .bi-router-fill::before {content:"\f6eb";} .bi-router::before {content:"\f6ec";} .bi-thunderbolt-fill::before {content:"\f6ef";} .bi-thunderbolt::before {content:"\f6f0";} .bi-usb-drive-fill::before {content:"\f6f1";} .bi-usb-drive::before {content:"\f6f2";} .bi-usb-micro-fill::before {content:"\f6f3";} .bi-usb-micro::before {content:"\f6f4";} .bi-usb-mini-fill::before {content:"\f6f5";} .bi-usb-mini::before {content:"\f6f6";} .bi-cloud-haze2::before {content:"\f6f7";} .bi-device-hdd-fill::before {content:"\f6f8";} .bi-device-hdd::before {content:"\f6f9";} .bi-device-ssd-fill::before {content:"\f6fa";} .bi-device-ssd::before {content:"\f6fb";} .bi-displayport-fill::before {content:"\f6fc";} .bi-mortarboard-fill::before {content:"\f6fd";} .bi-mortarboard::before {content:"\f6fe";} .bi-terminal-x::before {content:"\f6ff";} .bi-arrow-through-heart-fill::before {content:"\f700";} .bi-arrow-through-heart::before {content:"\f701";} .bi-badge-sd-fill::before {content:"\f702";} .bi-badge-sd::before {content:"\f703";} .bi-bag-heart-fill::before {content:"\f704";} .bi-bag-heart::before {content:"\f705";} .bi-balloon-fill::before {content:"\f706";} .bi-balloon-heart-fill::before {content:"\f707";} .bi-balloon-heart::before {content:"\f708";} .bi-balloon::before {content:"\f709";} .bi-box2-fill::before {content:"\f70a";} .bi-box2-heart-fill::before {content:"\f70b";} .bi-box2-heart::before {content:"\f70c";} .bi-box2::before {content:"\f70d";} .bi-braces-asterisk::before {content:"\f70e";} .bi-calendar-heart-fill::before {content:"\f70f";} .bi-calendar-heart::before {content:"\f710";} .bi-calendar2-heart-fill::before {content:"\f711";} .bi-calendar2-heart::before {content:"\f712";} .bi-chat-heart-fill::before {content:"\f713";} .bi-chat-heart::before {content:"\f714";} .bi-chat-left-heart-fill::before {content:"\f715";} .bi-chat-left-heart::before {content:"\f716";} .bi-chat-right-heart-fill::before {content:"\f717";} .bi-chat-right-heart::before {content:"\f718";} .bi-chat-square-heart-fill::before {content:"\f719";} .bi-chat-square-heart::before {content:"\f71a";} .bi-clipboard-check-fill::before {content:"\f71b";} .bi-clipboard-data-fill::before {content:"\f71c";} .bi-clipboard-fill::before {content:"\f71d";} .bi-clipboard-heart-fill::before {content:"\f71e";} .bi-clipboard-heart::before {content:"\f71f";} .bi-clipboard-minus-fill::before {content:"\f720";} .bi-clipboard-plus-fill::before {content:"\f721";} .bi-clipboard-pulse::before {content:"\f722";} .bi-clipboard-x-fill::before {content:"\f723";} .bi-clipboard2-check-fill::before {content:"\f724";} .bi-clipboard2-check::before {content:"\f725";} .bi-clipboard2-data-fill::before {content:"\f726";} .bi-clipboard2-data::before {content:"\f727";} .bi-clipboard2-fill::before {content:"\f728";} .bi-clipboard2-heart-fill::before {content:"\f729";} .bi-clipboard2-heart::before {content:"\f72a";} .bi-clipboard2-minus-fill::before {content:"\f72b";} .bi-clipboard2-minus::before {content:"\f72c";} .bi-clipboard2-plus-fill::before {content:"\f72d";} .bi-clipboard2-plus::before {content:"\f72e";} .bi-clipboard2-pulse-fill::before {content:"\f72f";} .bi-clipboard2-pulse::before {content:"\f730";} .bi-clipboard2-x-fill::before {content:"\f731";} .bi-clipboard2-x::before {content:"\f732";} .bi-clipboard2::before {content:"\f733";} .bi-emoji-kiss-fill::before {content:"\f734";} .bi-emoji-kiss::before {content:"\f735";} .bi-envelope-heart-fill::before {content:"\f736";} .bi-envelope-heart::before {content:"\f737";} .bi-envelope-open-heart-fill::before {content:"\f738";} .bi-envelope-open-heart::before {content:"\f739";} .bi-envelope-paper-fill::before {content:"\f73a";} .bi-envelope-paper-heart-fill::before {content:"\f73b";} .bi-envelope-paper-heart::before {content:"\f73c";} .bi-envelope-paper::before {content:"\f73d";} .bi-filetype-aac::before {content:"\f73e";} .bi-filetype-ai::before {content:"\f73f";} .bi-filetype-bmp::before {content:"\f740";} .bi-filetype-cs::before {content:"\f741";} .bi-filetype-css::before {content:"\f742";} .bi-filetype-csv::before {content:"\f743";} .bi-filetype-doc::before {content:"\f744";} .bi-filetype-docx::before {content:"\f745";} .bi-filetype-exe::before {content:"\f746";} .bi-filetype-gif::before {content:"\f747";} .bi-filetype-heic::before {content:"\f748";} .bi-filetype-html::before {content:"\f749";} .bi-filetype-java::before {content:"\f74a";} .bi-filetype-jpg::before {content:"\f74b";} .bi-filetype-js::before {content:"\f74c";} .bi-filetype-jsx::before {content:"\f74d";} .bi-filetype-key::before {content:"\f74e";} .bi-filetype-m4p::before {content:"\f74f";} .bi-filetype-md::before {content:"\f750";} .bi-filetype-mdx::before {content:"\f751";} .bi-filetype-mov::before {content:"\f752";} .bi-filetype-mp3::before {content:"\f753";} .bi-filetype-mp4::before {content:"\f754";} .bi-filetype-otf::before {content:"\f755";} .bi-filetype-pdf::before {content:"\f756";} .bi-filetype-php::before {content:"\f757";} .bi-filetype-png::before {content:"\f758";} .bi-filetype-ppt::before {content:"\f75a";} .bi-filetype-psd::before {content:"\f75b";} .bi-filetype-py::before {content:"\f75c";} .bi-filetype-raw::before {content:"\f75d";} .bi-filetype-rb::before {content:"\f75e";} .bi-filetype-sass::before {content:"\f75f";} .bi-filetype-scss::before {content:"\f760";} .bi-filetype-sh::before {content:"\f761";} .bi-filetype-svg::before {content:"\f762";} .bi-filetype-tiff::before {content:"\f763";} .bi-filetype-tsx::before {content:"\f764";} .bi-filetype-ttf::before {content:"\f765";} .bi-filetype-txt::before {content:"\f766";} .bi-filetype-wav::before {content:"\f767";} .bi-filetype-woff::before {content:"\f768";} .bi-filetype-xls::before {content:"\f76a";} .bi-filetype-xml::before {content:"\f76b";} .bi-filetype-yml::before {content:"\f76c";} .bi-heart-arrow::before {content:"\f76d";} .bi-heart-pulse-fill::before {content:"\f76e";} .bi-heart-pulse::before {content:"\f76f";} .bi-heartbreak-fill::before {content:"\f770";} .bi-heartbreak::before {content:"\f771";} .bi-hearts::before {content:"\f772";} .bi-hospital-fill::before {content:"\f773";} .bi-hospital::before {content:"\f774";} .bi-house-heart-fill::before {content:"\f775";} .bi-house-heart::before {content:"\f776";} .bi-incognito::before {content:"\f777";} .bi-magnet-fill::before {content:"\f778";} .bi-magnet::before {content:"\f779";} .bi-person-heart::before {content:"\f77a";} .bi-person-hearts::before {content:"\f77b";} .bi-phone-flip::before {content:"\f77c";} .bi-plugin::before {content:"\f77d";} .bi-postage-fill::before {content:"\f77e";} .bi-postage-heart-fill::before {content:"\f77f";} .bi-postage-heart::before {content:"\f780";} .bi-postage::before {content:"\f781";} .bi-postcard-fill::before {content:"\f782";} .bi-postcard-heart-fill::before {content:"\f783";} .bi-postcard-heart::before {content:"\f784";} .bi-postcard::before {content:"\f785";} .bi-search-heart-fill::before {content:"\f786";} .bi-search-heart::before {content:"\f787";} .bi-sliders2-vertical::before {content:"\f788";} .bi-sliders2::before {content:"\f789";} .bi-trash3-fill::before {content:"\f78a";} .bi-trash3::before {content:"\f78b";} .bi-valentine::before {content:"\f78c";} .bi-valentine2::before {content:"\f78d";} .bi-wrench-adjustable-circle-fill::before {content:"\f78e";} .bi-wrench-adjustable-circle::before {content:"\f78f";} .bi-wrench-adjustable::before {content:"\f790";} .bi-filetype-json::before {content:"\f791";} .bi-filetype-pptx::before {content:"\f792";} .bi-filetype-xlsx::before {content:"\f793";} .bi-1-circle-fill::before {content:"\f796";} .bi-1-circle::before {content:"\f797";} .bi-1-square-fill::before {content:"\f798";} .bi-1-square::before {content:"\f799";} .bi-2-circle-fill::before {content:"\f79c";} .bi-2-circle::before {content:"\f79d";} .bi-2-square-fill::before {content:"\f79e";} .bi-2-square::before {content:"\f79f";} .bi-3-circle-fill::before {content:"\f7a2";} .bi-3-circle::before {content:"\f7a3";} .bi-3-square-fill::before {content:"\f7a4";} .bi-3-square::before {content:"\f7a5";} .bi-4-circle-fill::before {content:"\f7a8";} .bi-4-circle::before {content:"\f7a9";} .bi-4-square-fill::before {content:"\f7aa";} .bi-4-square::before {content:"\f7ab";} .bi-5-circle-fill::before {content:"\f7ae";} .bi-5-circle::before {content:"\f7af";} .bi-5-square-fill::before {content:"\f7b0";} .bi-5-square::before {content:"\f7b1";} .bi-6-circle-fill::before {content:"\f7b4";} .bi-6-circle::before {content:"\f7b5";} .bi-6-square-fill::before {content:"\f7b6";} .bi-6-square::before {content:"\f7b7";} .bi-7-circle-fill::before {content:"\f7ba";} .bi-7-circle::before {content:"\f7bb";} .bi-7-square-fill::before {content:"\f7bc";} .bi-7-square::before {content:"\f7bd";} .bi-8-circle-fill::before {content:"\f7c0";} .bi-8-circle::before {content:"\f7c1";} .bi-8-square-fill::before {content:"\f7c2";} .bi-8-square::before {content:"\f7c3";} .bi-9-circle-fill::before {content:"\f7c6";} .bi-9-circle::before {content:"\f7c7";} .bi-9-square-fill::before {content:"\f7c8";} .bi-9-square::before {content:"\f7c9";} .bi-airplane-engines-fill::before {content:"\f7ca";} .bi-airplane-engines::before {content:"\f7cb";} .bi-airplane-fill::before {content:"\f7cc";} .bi-airplane::before {content:"\f7cd";} .bi-alexa::before {content:"\f7ce";} .bi-alipay::before {content:"\f7cf";} .bi-android::before {content:"\f7d0";} .bi-android2::before {content:"\f7d1";} .bi-box-fill::before {content:"\f7d2";} .bi-box-seam-fill::before {content:"\f7d3";} .bi-browser-chrome::before {content:"\f7d4";} .bi-browser-edge::before {content:"\f7d5";} .bi-browser-firefox::before {content:"\f7d6";} .bi-browser-safari::before {content:"\f7d7";} .bi-c-circle-fill::before {content:"\f7da";} .bi-c-circle::before {content:"\f7db";} .bi-c-square-fill::before {content:"\f7dc";} .bi-c-square::before {content:"\f7dd";} .bi-capsule-pill::before {content:"\f7de";} .bi-capsule::before {content:"\f7df";} .bi-car-front-fill::before {content:"\f7e0";} .bi-car-front::before {content:"\f7e1";} .bi-cassette-fill::before {content:"\f7e2";} .bi-cassette::before {content:"\f7e3";} .bi-cc-circle-fill::before {content:"\f7e6";} .bi-cc-circle::before {content:"\f7e7";} .bi-cc-square-fill::before {content:"\f7e8";} .bi-cc-square::before {content:"\f7e9";} .bi-cup-hot-fill::before {content:"\f7ea";} .bi-cup-hot::before {content:"\f7eb";} .bi-currency-rupee::before {content:"\f7ec";} .bi-dropbox::before {content:"\f7ed";} .bi-escape::before {content:"\f7ee";} .bi-fast-forward-btn-fill::before {content:"\f7ef";} .bi-fast-forward-btn::before {content:"\f7f0";} .bi-fast-forward-circle-fill::before {content:"\f7f1";} .bi-fast-forward-circle::before {content:"\f7f2";} .bi-fast-forward-fill::before {content:"\f7f3";} .bi-fast-forward::before {content:"\f7f4";} .bi-filetype-sql::before {content:"\f7f5";} .bi-fire::before {content:"\f7f6";} .bi-google-play::before {content:"\f7f7";} .bi-h-circle-fill::before {content:"\f7fa";} .bi-h-circle::before {content:"\f7fb";} .bi-h-square-fill::before {content:"\f7fc";} .bi-h-square::before {content:"\f7fd";} .bi-indent::before {content:"\f7fe";} .bi-lungs-fill::before {content:"\f7ff";} .bi-lungs::before {content:"\f800";} .bi-microsoft-teams::before {content:"\f801";} .bi-p-circle-fill::before {content:"\f804";} .bi-p-circle::before {content:"\f805";} .bi-p-square-fill::before {content:"\f806";} .bi-p-square::before {content:"\f807";} .bi-pass-fill::before {content:"\f808";} .bi-pass::before {content:"\f809";} .bi-prescription::before {content:"\f80a";} .bi-prescription2::before {content:"\f80b";} .bi-r-circle-fill::before {content:"\f80e";} .bi-r-circle::before {content:"\f80f";} .bi-r-square-fill::before {content:"\f810";} .bi-r-square::before {content:"\f811";} .bi-repeat-1::before {content:"\f812";} .bi-repeat::before {content:"\f813";} .bi-rewind-btn-fill::before {content:"\f814";} .bi-rewind-btn::before {content:"\f815";} .bi-rewind-circle-fill::before {content:"\f816";} .bi-rewind-circle::before {content:"\f817";} .bi-rewind-fill::before {content:"\f818";} .bi-rewind::before {content:"\f819";} .bi-train-freight-front-fill::before {content:"\f81a";} .bi-train-freight-front::before {content:"\f81b";} .bi-train-front-fill::before {content:"\f81c";} .bi-train-front::before {content:"\f81d";} .bi-train-lightrail-front-fill::before {content:"\f81e";} .bi-train-lightrail-front::before {content:"\f81f";} .bi-truck-front-fill::before {content:"\f820";} .bi-truck-front::before {content:"\f821";} .bi-ubuntu::before {content:"\f822";} .bi-unindent::before {content:"\f823";} .bi-unity::before {content:"\f824";} .bi-universal-access-circle::before {content:"\f825";} .bi-universal-access::before {content:"\f826";} .bi-virus::before {content:"\f827";} .bi-virus2::before {content:"\f828";} .bi-wechat::before {content:"\f829";} .bi-yelp::before {content:"\f82a";} .bi-sign-stop-fill::before {content:"\f82b";} .bi-sign-stop-lights-fill::before {content:"\f82c";} .bi-sign-stop-lights::before {content:"\f82d";} .bi-sign-stop::before {content:"\f82e";} .bi-sign-turn-left-fill::before {content:"\f82f";} .bi-sign-turn-left::before {content:"\f830";} .bi-sign-turn-right-fill::before {content:"\f831";} .bi-sign-turn-right::before {content:"\f832";} .bi-sign-turn-slight-left-fill::before {content:"\f833";} .bi-sign-turn-slight-left::before {content:"\f834";} .bi-sign-turn-slight-right-fill::before {content:"\f835";} .bi-sign-turn-slight-right::before {content:"\f836";} .bi-sign-yield-fill::before {content:"\f837";} .bi-sign-yield::before {content:"\f838";} .bi-ev-station-fill::before {content:"\f839";} .bi-ev-station::before {content:"\f83a";} .bi-fuel-pump-diesel-fill::before {content:"\f83b";} .bi-fuel-pump-diesel::before {content:"\f83c";} .bi-fuel-pump-fill::before {content:"\f83d";} .bi-fuel-pump::before {content:"\f83e";} .bi-0-circle-fill::before {content:"\f83f";} .bi-0-circle::before {content:"\f840";} .bi-0-square-fill::before {content:"\f841";} .bi-0-square::before {content:"\f842";} .bi-rocket-fill::before {content:"\f843";} .bi-rocket-takeoff-fill::before {content:"\f844";} .bi-rocket-takeoff::before {content:"\f845";} .bi-rocket::before {content:"\f846";} .bi-stripe::before {content:"\f847";} .bi-subscript::before {content:"\f848";} .bi-superscript::before {content:"\f849";} .bi-trello::before {content:"\f84a";} .bi-envelope-at-fill::before {content:"\f84b";} .bi-envelope-at::before {content:"\f84c";} .bi-regex::before {content:"\f84d";} .bi-text-wrap::before {content:"\f84e";} .bi-sign-dead-end-fill::before {content:"\f84f";} .bi-sign-dead-end::before {content:"\f850";} .bi-sign-do-not-enter-fill::before {content:"\f851";} .bi-sign-do-not-enter::before {content:"\f852";} .bi-sign-intersection-fill::before {content:"\f853";} .bi-sign-intersection-side-fill::before {content:"\f854";} .bi-sign-intersection-side::before {content:"\f855";} .bi-sign-intersection-t-fill::before {content:"\f856";} .bi-sign-intersection-t::before {content:"\f857";} .bi-sign-intersection-y-fill::before {content:"\f858";} .bi-sign-intersection-y::before {content:"\f859";} .bi-sign-intersection::before {content:"\f85a";} .bi-sign-merge-left-fill::before {content:"\f85b";} .bi-sign-merge-left::before {content:"\f85c";} .bi-sign-merge-right-fill::before {content:"\f85d";} .bi-sign-merge-right::before {content:"\f85e";} .bi-sign-no-left-turn-fill::before {content:"\f85f";} .bi-sign-no-left-turn::before {content:"\f860";} .bi-sign-no-parking-fill::before {content:"\f861";} .bi-sign-no-parking::before {content:"\f862";} .bi-sign-no-right-turn-fill::before {content:"\f863";} .bi-sign-no-right-turn::before {content:"\f864";} .bi-sign-railroad-fill::before {content:"\f865";} .bi-sign-railroad::before {content:"\f866";} .bi-building-add::before {content:"\f867";} .bi-building-check::before {content:"\f868";} .bi-building-dash::before {content:"\f869";} .bi-building-down::before {content:"\f86a";} .bi-building-exclamation::before {content:"\f86b";} .bi-building-fill-add::before {content:"\f86c";} .bi-building-fill-check::before {content:"\f86d";} .bi-building-fill-dash::before {content:"\f86e";} .bi-building-fill-down::before {content:"\f86f";} .bi-building-fill-exclamation::before {content:"\f870";} .bi-building-fill-gear::before {content:"\f871";} .bi-building-fill-lock::before {content:"\f872";} .bi-building-fill-slash::before {content:"\f873";} .bi-building-fill-up::before {content:"\f874";} .bi-building-fill-x::before {content:"\f875";} .bi-building-fill::before {content:"\f876";} .bi-building-gear::before {content:"\f877";} .bi-building-lock::before {content:"\f878";} .bi-building-slash::before {content:"\f879";} .bi-building-up::before {content:"\f87a";} .bi-building-x::before {content:"\f87b";} .bi-buildings-fill::before {content:"\f87c";} .bi-buildings::before {content:"\f87d";} .bi-bus-front-fill::before {content:"\f87e";} .bi-bus-front::before {content:"\f87f";} .bi-ev-front-fill::before {content:"\f880";} .bi-ev-front::before {content:"\f881";} .bi-globe-americas::before {content:"\f882";} .bi-globe-asia-australia::before {content:"\f883";} .bi-globe-central-south-asia::before {content:"\f884";} .bi-globe-europe-africa::before {content:"\f885";} .bi-house-add-fill::before {content:"\f886";} .bi-house-add::before {content:"\f887";} .bi-house-check-fill::before {content:"\f888";} .bi-house-check::before {content:"\f889";} .bi-house-dash-fill::before {content:"\f88a";} .bi-house-dash::before {content:"\f88b";} .bi-house-down-fill::before {content:"\f88c";} .bi-house-down::before {content:"\f88d";} .bi-house-exclamation-fill::before {content:"\f88e";} .bi-house-exclamation::before {content:"\f88f";} .bi-house-gear-fill::before {content:"\f890";} .bi-house-gear::before {content:"\f891";} .bi-house-lock-fill::before {content:"\f892";} .bi-house-lock::before {content:"\f893";} .bi-house-slash-fill::before {content:"\f894";} .bi-house-slash::before {content:"\f895";} .bi-house-up-fill::before {content:"\f896";} .bi-house-up::before {content:"\f897";} .bi-house-x-fill::before {content:"\f898";} .bi-house-x::before {content:"\f899";} .bi-person-add::before {content:"\f89a";} .bi-person-down::before {content:"\f89b";} .bi-person-exclamation::before {content:"\f89c";} .bi-person-fill-add::before {content:"\f89d";} .bi-person-fill-check::before {content:"\f89e";} .bi-person-fill-dash::before {content:"\f89f";} .bi-person-fill-down::before {content:"\f8a0";} .bi-person-fill-exclamation::before {content:"\f8a1";} .bi-person-fill-gear::before {content:"\f8a2";} .bi-person-fill-lock::before {content:"\f8a3";} .bi-person-fill-slash::before {content:"\f8a4";} .bi-person-fill-up::before {content:"\f8a5";} .bi-person-fill-x::before {content:"\f8a6";} .bi-person-gear::before {content:"\f8a7";} .bi-person-lock::before {content:"\f8a8";} .bi-person-slash::before {content:"\f8a9";} .bi-person-up::before {content:"\f8aa";} .bi-scooter::before {content:"\f8ab";} .bi-taxi-front-fill::before {content:"\f8ac";} .bi-taxi-front::before {content:"\f8ad";} .bi-amd::before {content:"\f8ae";} .bi-database-add::before {content:"\f8af";} .bi-database-check::before {content:"\f8b0";} .bi-database-dash::before {content:"\f8b1";} .bi-database-down::before {content:"\f8b2";} .bi-database-exclamation::before {content:"\f8b3";} .bi-database-fill-add::before {content:"\f8b4";} .bi-database-fill-check::before {content:"\f8b5";} .bi-database-fill-dash::before {content:"\f8b6";} .bi-database-fill-down::before {content:"\f8b7";} .bi-database-fill-exclamation::before {content:"\f8b8";} .bi-database-fill-gear::before {content:"\f8b9";} .bi-database-fill-lock::before {content:"\f8ba";} .bi-database-fill-slash::before {content:"\f8bb";} .bi-database-fill-up::before {content:"\f8bc";} .bi-database-fill-x::before {content:"\f8bd";} .bi-database-fill::before {content:"\f8be";} .bi-database-gear::before {content:"\f8bf";} .bi-database-lock::before {content:"\f8c0";} .bi-database-slash::before {content:"\f8c1";} .bi-database-up::before {content:"\f8c2";} .bi-database-x::before {content:"\f8c3";} .bi-database::before {content:"\f8c4";} .bi-houses-fill::before {content:"\f8c5";} .bi-houses::before {content:"\f8c6";} .bi-nvidia::before {content:"\f8c7";} .bi-person-vcard-fill::before {content:"\f8c8";} .bi-person-vcard::before {content:"\f8c9";} .bi-sina-weibo::before {content:"\f8ca";} .bi-tencent-qq::before {content:"\f8cb";} .bi-wikipedia::before {content:"\f8cc";} .bi-alphabet-uppercase::before {content:"\f2a5";} .bi-alphabet::before {content:"\f68a";} .bi-amazon::before {content:"\f68d";} .bi-arrows-collapse-vertical::before {content:"\f690";} .bi-arrows-expand-vertical::before {content:"\f695";} .bi-arrows-vertical::before {content:"\f698";} .bi-arrows::before {content:"\f6a2";} .bi-ban-fill::before {content:"\f6a3";} .bi-ban::before {content:"\f6b6";} .bi-bing::before {content:"\f6c2";} .bi-cake::before {content:"\f6e0";} .bi-cake2::before {content:"\f6ed";} .bi-cookie::before {content:"\f6ee";} .bi-copy::before {content:"\f759";} .bi-crosshair::before {content:"\f769";} .bi-crosshair2::before {content:"\f794";} .bi-emoji-astonished-fill::before {content:"\f795";} .bi-emoji-astonished::before {content:"\f79a";} .bi-emoji-grimace-fill::before {content:"\f79b";} .bi-emoji-grimace::before {content:"\f7a0";} .bi-emoji-grin-fill::before {content:"\f7a1";} .bi-emoji-grin::before {content:"\f7a6";} .bi-emoji-surprise-fill::before {content:"\f7a7";} .bi-emoji-surprise::before {content:"\f7ac";} .bi-emoji-tear-fill::before {content:"\f7ad";} .bi-emoji-tear::before {content:"\f7b2";} .bi-envelope-arrow-down-fill::before {content:"\f7b3";} .bi-envelope-arrow-down::before {content:"\f7b8";} .bi-envelope-arrow-up-fill::before {content:"\f7b9";} .bi-envelope-arrow-up::before {content:"\f7be";} .bi-feather::before {content:"\f7bf";} .bi-feather2::before {content:"\f7c4";} .bi-floppy-fill::before {content:"\f7c5";} .bi-floppy::before {content:"\f7d8";} .bi-floppy2-fill::before {content:"\f7d9";} .bi-floppy2::before {content:"\f7e4";} .bi-gitlab::before {content:"\f7e5";} .bi-highlighter::before {content:"\f7f8";} .bi-marker-tip::before {content:"\f802";} .bi-nvme-fill::before {content:"\f803";} .bi-nvme::before {content:"\f80c";} .bi-opencollective::before {content:"\f80d";} .bi-pci-card-network::before {content:"\f8cd";} .bi-pci-card-sound::before {content:"\f8ce";} .bi-radar::before {content:"\f8cf";} .bi-send-arrow-down-fill::before {content:"\f8d0";} .bi-send-arrow-down::before {content:"\f8d1";} .bi-send-arrow-up-fill::before {content:"\f8d2";} .bi-send-arrow-up::before {content:"\f8d3";} .bi-sim-slash-fill::before {content:"\f8d4";} .bi-sim-slash::before {content:"\f8d5";} .bi-sourceforge::before {content:"\f8d6";} .bi-substack::before {content:"\f8d7";} .bi-threads-fill::before {content:"\f8d8";} .bi-threads::before {content:"\f8d9";} .bi-transparency::before {content:"\f8da";} .bi-twitter-x::before {content:"\f8db";} .bi-type-h4::before {content:"\f8dc";} .bi-type-h5::before {content:"\f8dd";} .bi-type-h6::before {content:"\f8de";} .bi-backpack-fill::before {content:"\f8df";} .bi-backpack::before {content:"\f8e0";} .bi-backpack2-fill::before {content:"\f8e1";} .bi-backpack2::before {content:"\f8e2";} .bi-backpack3-fill::before {content:"\f8e3";} .bi-backpack3::before {content:"\f8e4";} .bi-backpack4-fill::before {content:"\f8e5";} .bi-backpack4::before {content:"\f8e6";} .bi-brilliance::before {content:"\f8e7";} .bi-cake-fill::before {content:"\f8e8";} .bi-cake2-fill::before {content:"\f8e9";} .bi-duffle-fill::before {content:"\f8ea";} .bi-duffle::before {content:"\f8eb";} .bi-exposure::before {content:"\f8ec";} .bi-gender-neuter::before {content:"\f8ed";} .bi-highlights::before {content:"\f8ee";} .bi-luggage-fill::before {content:"\f8ef";} .bi-luggage::before {content:"\f8f0";} .bi-mailbox-flag::before {content:"\f8f1";} .bi-mailbox2-flag::before {content:"\f8f2";} .bi-noise-reduction::before {content:"\f8f3";} .bi-passport-fill::before {content:"\f8f4";} .bi-passport::before {content:"\f8f5";} .bi-person-arms-up::before {content:"\f8f6";} .bi-person-raised-hand::before {content:"\f8f7";} .bi-person-standing-dress::before {content:"\f8f8";} .bi-person-standing::before {content:"\f8f9";} .bi-person-walking::before {content:"\f8fa";} .bi-person-wheelchair::before {content:"\f8fb";} .bi-shadows::before {content:"\f8fc";} .bi-suitcase-fill::before {content:"\f8fd";} .bi-suitcase-lg-fill::before {content:"\f8fe";} .bi-suitcase-lg::before {content:"\f8ff";} .bi-suitcase::before {content:"\f900";} .bi-suitcase2-fill::before {content:"\f901";} .bi-suitcase2::before {content:"\f902";} .bi-vignette::before {content:"\f903";}';
		$icons = "";
			foreach ($w as  $value) {
				$reg = "/".$value.'::\s*(.*?)\;}/';
				preg_match_all($reg, $st, $r);
				if(isset($r) && isset($r[0][0])){
					$icons .= " .".$r[0][0];
				}
			}
		return  '
		<!-- styleEfB -->
	 <style>
		@font-face {  font-family: "bootstrap-icons";  src: url("'.EMSFB_PLUGIN_URL.'includes/admin/assets/css/fonts/bootstrap-icons.woff2?856008caa5eb66df68595e734e59580d")
	   format("woff2"),url("'.EMSFB_PLUGIN_URL.'includes/admin/assets/css/fonts/bootstrap-icons.woff?856008caa5eb66df68595e734e59580d") format("woff");}[class^="bi-"]::before,[class*=" bi-"]::before {  display: inline-block;  font-family: bootstrap-icons !important;  font-style: normal;  font-weight: normal !important;  font-variant: normal;  text-transform: none;  line-height: 1;  vertical-align: -.125em;  -webkit-font-smoothing: antialiased;  -moz-osx-font-smoothing: grayscale;}
	   '.$icons.'
			</style>
	';
	}
	public function bootstrap_style_efb($w){
		return "
		<style>
		@charset 'UTF-8';:root{--bs-blue:#0d6efd;--bs-indigo:#6610f2;--bs-purple:#6f42c1;--bs-pink:#d63384;--bs-red:#dc3545;--bs-orange:#fd7e14;--bs-yellow:#ffc107;--bs-green:#198754;--bs-teal:#20c997;--bs-cyan:#0dcaf0;--bs-white:#fff;--bs-gray:#6c757d;--bs-gray-dark:#343a40;--bs-primary:#0d6efd;--bs-secondary:#6c757d;--bs-success:#198754;--bs-info:#0dcaf0;--bs-warning:#ffc107;--bs-danger:#dc3545;--bs-light:#f8f9fa;--bs-dark:#212529;--bs-gradient:linear-gradient(180deg,rgba(255,255,255,.15),rgba(255,255,255,0))}.efb,.efb::after,.efb::before{box-sizing:border-box}@media (prefers-reduced-motion:no-preference){:root.efb{scroll-behavior:smooth}}hr .efb{margin:1rem 0;color:inherit;background-color:currentColor;border:0;opacity:.25}hr .efb:not([size]){height:1px}.efb.h1,.efb.h2,.efb.h3,.efb.h4,.efb.h5,.efb.h6,h1.efb,h2.efb,h3.efb,h4.efb,h5.efb,h6.efb{margin-top:0;margin-bottom:.5rem;font-weight:500;line-height:1.2}.efb.h1,h1.efb{font-size:calc(1.375rem + 1.5vw)}@media (min-width:1200px){.efb.h1,h1.efb{font-size:2.5rem}}.efb.h2,h2.efb{font-size:calc(1.325rem + .9vw)}@media (min-width:1200px){.h2.efb,h2.efb{font-size:2rem}}.efb.h3,h3.efb{font-size:calc(1.3rem + .6vw)}@media (min-width:1200px){.efb.h3,h3.efb{font-size:1.75rem}}.efb.h4,h4.efb{font-size:calc(1.275rem + .3vw)}@media (min-width:1200px){.h4.efb,h4.efb{font-size:1.5rem}}.efb.h5,h5.efb{font-size:1.25rem}.efb.h6,h6.efb{font-size:1rem}p.efb{margin-top:0;margin-bottom:1rem}abbr.efb[data-bs-original-title],abbr[title].efb{-webkit-text-decoration:underline dotted;text-decoration:underline dotted;cursor:help;-webkit-text-decoration-skip-ink:none;text-decoration-skip-ink:none}address.efb{margin-bottom:1rem;font-style:normal;line-height:inherit}ol.efb,ul.efb{padding-left:2rem}dl.efb,ol.efb,ul.efb{margin-top:0;margin-bottom:1rem}ol.efb ol.efb,ol.efb ul.efb,ul.efb ol.efb,ul.efb ul.efb{margin-bottom:0}dt.efb{font-weight:700}dd.efb{margin-bottom:.5rem;margin-left:0}blockquote.efb{margin:0 0 1rem}b.efb,strong.efb{font-weight:bolder}.efb.small,small.efb{font-size:.875em}.efb.mark,mark.efb{padding:.2em;background-color:#fcf8e3}sub.efb,sup.efb{position:relative;font-size:.75em;line-height:0;vertical-align:baseline}sub.efb{bottom:-.25em}sup.efb{top:-.5em}a.efb{color:#0d6efd;text-decoration:underline}a.efb:hover{color:#0a58ca}a.efb:not([href]):not([class]),a.efb:not([href]):not([class]):hover{color:inherit;text-decoration:none}code.efb,kbd.efb,pre.efb,samp.efb{font-family:var(--bs-font-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace);font-size:1em;direction:ltr;unicode-bidi:bidi-override}pre.efb{display:block;margin-top:0;margin-bottom:1rem;overflow:auto;font-size:.875em}pre code.efb{font-size:inherit;color:inherit;word-break:normal}code.efb{font-size:.875em;color:#d63384;word-wrap:break-word}a.efb>code{color:inherit}kbd.efb{padding:.2rem .4rem;font-size:.875em;color:#fff;background-color:#212529;border-radius:.2rem}kbd.efb kbd{padding:0;font-size:1em;font-weight:700}figure.efb{margin:0 0 1rem}img.efb,svg.efb{vertical-align:middle}table.efb{caption-side:bottom;border-collapse:collapse}caption.efb{padding-top:.5rem;padding-bottom:.5rem;color:#6c757d;text-align:left}th.efb{text-align:inherit;text-align:-webkit-match-parent}tbody.efb,td.efb,tfoot.efb,th.efb,thead.efb,tr.efb{border-color:inherit;border-style:solid;border-width:0}label.efb{display:inline-block}button.efb{border-radius:0}button.efb:focus:not(:focus-visible){outline:0}button.efb,input.efb,optgroup.efb,select.efb,textarea.efb{margin:0;font-family:inherit;font-size:inherit;line-height:inherit;color:#a5a3d1}textarea.efb:focus{box-shadow:0 2px 10px rgba(84,131,207,.25)!important;color:#a5a3d1}button.efb,select.efb{text-transform:none}[role=button]{cursor:pointer}select.efb{word-wrap:normal}select.efb:disabled{opacity:1}[list].efb::-webkit-calendar-picker-indicator{display:none}[type=button],[type=reset],[type=submit],button.efb{-webkit-appearance:button}[type=button]:not(:disabled) .efb,[type=reset]:not(:disabled) .efb,[type=submit]:not(:disabled) .efb,button:not(:disabled) .efb{cursor:pointer}.efb::-moz-focus-inner{padding:0;border-style:none}textarea.efb{resize:vertical}fieldset.efb{min-width:0;padding:0;margin:0;border:0}legend.efb{float:left;width:100%;padding:0;margin-bottom:.5rem;font-size:calc(1.275rem + .3vw);line-height:inherit}@media (min-width:1200px){legend.efb{font-size:1.5rem}}legend.efb+*{clear:left}.efb::-webkit-datetime-edit-day-field,.efb::-webkit-datetime-edit-fields-wrapper,.efb::-webkit-datetime-edit-hour-field,.efb::-webkit-datetime-edit-minute,.efb::-webkit-datetime-edit-month-field,.efb::-webkit-datetime-edit-text,.efb::-webkit-datetime-edit-year-field{padding:0}.efb::-webkit-inner-spin-button{height:auto}[type=search] .efb{outline-offset:-2px;-webkit-appearance:textfield}.efb::-webkit-search-decoration{-webkit-appearance:none}.efb::-webkit-color-swatch-wrapper{padding:0}.efb::file-selector-button{font:inherit}.efb::-webkit-file-upload-button{font:inherit;-webkit-appearance:button}output.efb{display:inline-block}iframe.efb{border:0}summary.efb{display:list-item;cursor:pointer}progress.efb{vertical-align:baseline}[hidden]{display:none!important}.efb.lead{font-size:1.25rem;font-weight:300}.efb.display-1{font-size:calc(1.625rem + 4.5vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-1{font-size:5rem}}.efb.display-2{font-size:calc(1.575rem + 3.9vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-2{font-size:4.5rem}}.efb.display-3{font-size:calc(1.525rem + 3.3vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-3{font-size:4rem}}.efb.display-4{font-size:calc(1.475rem + 2.7vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-4{font-size:3.5rem}}.efb.display-5{font-size:calc(1.425rem + 2.1vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-5{font-size:3rem}}.efb.display-6{font-size:calc(1.375rem + 1.5vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-6{font-size:2.5rem}}.efb.list-unstyled{padding-left:0;list-style:none}.efb.list-inline{padding-left:0;list-style:none}.efb.list-inline-item{display:inline-block}.efb.list-inline-item:not(:last-child){margin-right:.5rem}.efb.initialism{font-size:.875em;text-transform:uppercase}.efb.blockquote{margin-bottom:1rem;font-size:1.25rem}.efb.blockquote>:last-child{margin-bottom:0}.efb.blockquote-footer{margin-top:-1rem;margin-bottom:1rem;font-size:.875em;color:#6c757d}.efb.blockquote-footer::before{content:'— '}.efb.img-fluid{max-width:100%;height:auto}.efb.img-thumbnail{padding:.25rem;background-color:#fff;border:1px solid #dee2e6;border-radius:.25rem;max-width:100%;height:auto}.efb.figure{display:inline-block}.efb.figure-img{margin-bottom:.5rem;line-height:1}.efb.figure-caption{font-size:.875em;color:#6c757d}.efb.container,.efb.container-fluid,.efb.container-lg,.efb.container-md,.efb.container-sm,.efb.container-xl,.efb.container-xxl{width:100%;padding-right:var(--bs-gutter-x,.75rem);padding-left:var(--bs-gutter-x,.75rem);margin-right:auto;margin-left:auto}@media (min-width:576px){.efb.container,.efb.container-sm{max-width:540px}}@media (min-width:768px){.efb.container,.efb.container-md,.efb.container-sm{max-width:720px}}@media (min-width:992px){.efb.container,.efb.container-lg,.efb.container-md,.efb.container-sm{max-width:960px}}@media (min-width:1200px){.efb.container,.efb.container-lg,.efb.container-md,.efb.container-sm,.efb.container-xl{max-width:1140px}}@media (min-width:1400px){.efb.container,.efb.container-lg,.efb.container-md,.efb.container-sm,.efb.container-xl,.efb.container-xxl{max-width:1320px}}.row.efb{--bs-gutter-x:1.5rem;--bs-gutter-y:0;display:flex;flex-wrap:wrap;margin-top:calc(var(--bs-gutter-y) * -1);margin-right:calc(var(--bs-gutter-x)/ -2);margin-left:calc(var(--bs-gutter-x)/ -2)}.efb.row>*{flex-shrink:0;width:100%;max-width:100%;padding-right:calc(var(--bs-gutter-x)/ 2);padding-left:calc(var(--bs-gutter-x)/ 2);margin-top:var(--bs-gutter-y)}.efb.col{flex:1 0 0%}.efb.row-cols-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-1>*{flex:0 0 auto;width:100%}.efb.row-cols-2>*{flex:0 0 auto;width:50%}.efb.row-cols-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-4>*{flex:0 0 auto;width:25%}.efb.row-cols-5>*{flex:0 0 auto;width:20%}.efb.row-cols-6>*{flex:0 0 auto;width:16.6666666667%}.col-auto{flex:0 0 auto;width:auto}.efb.col-1{flex:0 0 auto;width:8.3333333333%}.efb.col-2{flex:0 0 auto;width:16.6666666667%}.efb.efb-col-3{flex:0 0 auto;width:25%}.efb.col-4{flex:0 0 auto;width:33.3333333333%}.efb.col-5{flex:0 0 auto;width:41.6666666667%}.efb.col-6{flex:0 0 auto;width:50%}.efb.col-7{flex:0 0 auto;width:58.3333333333%}.efb.col-8{flex:0 0 auto;width:66.6666666667%}.efb.col-9{flex:0 0 auto;width:75%}.efb.col-10{flex:0 0 auto;width:83.3333333333%}.efb.col-11{flex:0 0 auto;width:91.6666666667%}.efb.col-12{flex:0 0 auto;width:100%}.efb.offset-1{margin-left:8.3333333333%}.efb.offset-2{margin-left:16.6666666667%}.efb.offset-3{margin-left:25%}.efb.offset-4{margin-left:33.3333333333%}.efb.offset-5{margin-left:41.6666666667%}.efb.offset-6{margin-left:50%}.efb.offset-7{margin-left:58.3333333333%}.efb.offset-8{margin-left:66.6666666667%}.efb.offset-9{margin-left:75%}.efb.offset-10{margin-left:83.3333333333%}.efb.offset-11{margin-left:91.6666666667%}.efb.g-0,.efb.gx-0{--bs-gutter-x:0}.efb.g-0,.efb.gy-0{--bs-gutter-y:0}.efb.g-1,.efb.gx-1{--bs-gutter-x:.25rem}.efb.g-1,.efb.gy-1{--bs-gutter-y:.25rem}.efb.g-2,.efb.gx-2{--bs-gutter-x:.5rem}.efb.g-2,.efb.gy-2{--bs-gutter-y:.5rem}.efb.g-3,.efb.gx-3{--bs-gutter-x:1rem}.efb.g-3,.efb.gy-3{--bs-gutter-y:1rem}.efb.g-4,.efb.gx-4{--bs-gutter-x:1.5rem}.efb.g-4,.efb.gy-4{--bs-gutter-y:1.5rem}.efb.g-5,.efb.gx-5{--bs-gutter-x:3rem}.efb.g-5,.efb.gy-5{--bs-gutter-y:3rem}@media (min-width:576px){.efb.col-sm{flex:1 0 0%}.efb.row-cols-sm-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-sm-1>*{flex:0 0 auto;width:100%}.efb.row-cols-sm-2>*{flex:0 0 auto;width:50%}.efb.row-cols-sm-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-sm-4>*{flex:0 0 auto;width:25%}.efb.row-cols-sm-5>*{flex:0 0 auto;width:20%}.efb.row-cols-sm-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-sm-auto{flex:0 0 auto;width:auto}.efb.col-sm-1{flex:0 0 auto;width:8.3333333333%}.efb.col-sm-2{flex:0 0 auto;width:16.6666666667%}.efb.col-sm-3{flex:0 0 auto;width:25%}.efb.col-sm-4{flex:0 0 auto;width:33.3333333333%}.efb.col-sm-5{flex:0 0 auto;width:41.6666666667%}.efb.col-sm-6{flex:0 0 auto;width:50%}.efb.col-sm-7{flex:0 0 auto;width:58.3333333333%}.efb.col-sm-8{flex:0 0 auto;width:66.6666666667%}.efb.col-sm-9{flex:0 0 auto;width:75%}.efb.col-sm-10{flex:0 0 auto;width:83.3333333333%}.efb.col-sm-11{flex:0 0 auto;width:91.6666666667%}.efb.col-sm-12{flex:0 0 auto;width:100%}.efb.offset-sm-0{margin-left:0}.efb.offset-sm-1{margin-left:8.3333333333%}.efb.offset-sm-2{margin-left:16.6666666667%}.efb.offset-sm-3{margin-left:25%}.efb.offset-sm-4{margin-left:33.3333333333%}.efb.offset-sm-5{margin-left:41.6666666667%}.efb.offset-sm-6{margin-left:50%}.efb.offset-sm-7{margin-left:58.3333333333%}.efb.offset-sm-8{margin-left:66.6666666667%}.efb.offset-sm-9{margin-left:75%}.efb.offset-sm-10{margin-left:83.3333333333%}.efb.offset-sm-11{margin-left:91.6666666667%}.efb.g-sm-0,.efb.gx-sm-0{--bs-gutter-x:0}.efb.g-sm-0,.efb.gy-sm-0{--bs-gutter-y:0}.efb.g-sm-1,.efb.gx-sm-1{--bs-gutter-x:.25rem}.efb.g-sm-1,.efb.gy-sm-1{--bs-gutter-y:.25rem}.efb.g-sm-2,.efb.gx-sm-2{--bs-gutter-x:.5rem}.efb.g-sm-2,.efb.gy-sm-2{--bs-gutter-y:.5rem}.efb.g-sm-3,.efb.gx-sm-3{--bs-gutter-x:1rem}.efb.g-sm-3,.efb.gy-sm-3{--bs-gutter-y:1rem}.efb.g-sm-4,.efb.gx-sm-4{--bs-gutter-x:1.5rem}.efb.g-sm-4,.efb.gy-sm-4{--bs-gutter-y:1.5rem}.efb.g-sm-5,.efb.gx-sm-5{--bs-gutter-x:3rem}.efb.g-sm-5,.efb.gy-sm-5{--bs-gutter-y:3rem}}@media (min-width:768px){.efb.col-md{flex:1 0 0%}.efb.row-cols-md-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-md-1>*{flex:0 0 auto;width:100%}.efb.row-cols-md-2>*{flex:0 0 auto;width:50%}.efb.row-cols-md-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-md-4>*{flex:0 0 auto;width:25%}.efb.row-cols-md-5>*{flex:0 0 auto;width:20%}.efb.row-cols-md-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-md-auto{flex:0 0 auto;width:auto}.efb.col-md-1{flex:0 0 auto;width:8.3333333333%}.efb.col-md-2{flex:0 0 auto;width:16.6666666667%}.efb.col-md-3{flex:0 0 auto;width:25%}.efb.col-md-4{flex:0 0 auto;width:33.3333333333%}.efb.col-md-5{flex:0 0 auto;width:41.6666666667%}.efb.col-md-6{flex:0 0 auto;width:50%}.efb.col-md-7{flex:0 0 auto;width:58.3333333333%}.efb.col-md-8{flex:0 0 auto;width:66.6666666667%}.efb.col-md-9{flex:0 0 auto;width:75%}.efb.col-md-10{flex:0 0 auto;width:83.3333333333%}.efb.col-md-11{flex:0 0 auto;width:91.6666666667%}.efb.col-md-12{flex:0 0 auto;width:100%}.efb.offset-md-0{margin-left:0}.efb.offset-md-1{margin-left:8.3333333333%}.efb.offset-md-2{margin-left:16.6666666667%}.efb.offset-md-3{margin-left:25%}.efb.offset-md-4{margin-left:33.3333333333%}.efb.offset-md-5{margin-left:41.6666666667%}.efb.offset-md-6{margin-left:50%}.efb.offset-md-7{margin-left:58.3333333333%}.efb.offset-md-8{margin-left:66.6666666667%}.efb.offset-md-9{margin-left:75%}.efb.offset-md-10{margin-left:83.3333333333%}.efb.offset-md-11{margin-left:91.6666666667%}.efb.g-md-0,.efb.gx-md-0{--bs-gutter-x:0}.efb.g-md-0,.efb.gy-md-0{--bs-gutter-y:0}.efb.g-md-1,.efb.gx-md-1{--bs-gutter-x:.25rem}.efb.g-md-1,.efb.gy-md-1{--bs-gutter-y:.25rem}.efb.g-md-2,.efb.gx-md-2{--bs-gutter-x:.5rem}.efb.g-md-2,.efb.gy-md-2{--bs-gutter-y:.5rem}.efb.g-md-3,.efb.gx-md-3{--bs-gutter-x:1rem}.efb.g-md-3,.efb.gy-md-3{--bs-gutter-y:1rem}.efb.g-md-4,.efb.gx-md-4{--bs-gutter-x:1.5rem}.efb.g-md-4,.efb.gy-md-4{--bs-gutter-y:1.5rem}.efb.g-md-5,.efb.gx-md-5{--bs-gutter-x:3rem}.efb.g-md-5,.efb.gy-md-5{--bs-gutter-y:3rem}}@media (min-width:992px){.efb.col-lg{flex:1 0 0%}.efb.row-cols-lg-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-lg-1>*{flex:0 0 auto;width:100%}.efb.row-cols-lg-2>*{flex:0 0 auto;width:50%}.efb.row-cols-lg-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-lg-4>*{flex:0 0 auto;width:25%}.efb.row-cols-lg-5>*{flex:0 0 auto;width:20%}.efb.row-cols-lg-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-lg-auto{flex:0 0 auto;width:auto}.efb.col-lg-1{flex:0 0 auto;width:8.3333333333%}.efb.col-lg-2{flex:0 0 auto;width:16.6666666667%}.efb.col-lg-3{flex:0 0 auto;width:25%}.efb.col-lg-4{flex:0 0 auto;width:33.3333333333%}.efb.col-lg-5{flex:0 0 auto;width:41.6666666667%}.efb.col-lg-6{flex:0 0 auto;width:50%}.efb.col-lg-7{flex:0 0 auto;width:58.3333333333%}.efb.col-lg-8{flex:0 0 auto;width:66.6666666667%}.efb.col-lg-9{flex:0 0 auto;width:75%}.efb.col-lg-10{flex:0 0 auto;width:83.3333333333%}.efb.col-lg-11{flex:0 0 auto;width:91.6666666667%}.efb.col-lg-12{flex:0 0 auto;width:100%}.efb.offset-lg-0{margin-left:0}.efb.offset-lg-1{margin-left:8.3333333333%}.efb.offset-lg-2{margin-left:16.6666666667%}.efb.offset-lg-3{margin-left:25%}.efb.offset-lg-4{margin-left:33.3333333333%}.efb.offset-lg-5{margin-left:41.6666666667%}.efb.offset-lg-6{margin-left:50%}.efb.offset-lg-7{margin-left:58.3333333333%}.efb.offset-lg-8{margin-left:66.6666666667%}.efb.offset-lg-9{margin-left:75%}.efb.offset-lg-10{margin-left:83.3333333333%}.efb.offset-lg-11{margin-left:91.6666666667%}.efb.g-lg-0,.efb.gx-lg-0{--bs-gutter-x:0}.efb.g-lg-0,.efb.gy-lg-0{--bs-gutter-y:0}.efb.g-lg-1,.efb.gx-lg-1{--bs-gutter-x:.25rem}.efb.g-lg-1,.efb.gy-lg-1{--bs-gutter-y:.25rem}.efb.g-lg-2,.efb.gx-lg-2{--bs-gutter-x:.5rem}.efb.g-lg-2,.efb.gy-lg-2{--bs-gutter-y:.5rem}.efb.g-lg-3,.efb.gx-lg-3{--bs-gutter-x:1rem}.efb.g-lg-3,.efb.gy-lg-3{--bs-gutter-y:1rem}.efb.g-lg-4,.efb.gx-lg-4{--bs-gutter-x:1.5rem}.efb.g-lg-4,.efb.gy-lg-4{--bs-gutter-y:1.5rem}.efb.g-lg-5,.efb.gx-lg-5{--bs-gutter-x:3rem}.efb.g-lg-5,.efb.gy-lg-5{--bs-gutter-y:3rem}}@media (min-width:1200px){.efb.col-xl{flex:1 0 0%}.efb.row-cols-xl-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-xl-1>*{flex:0 0 auto;width:100%}.efb.row-cols-xl-2>*{flex:0 0 auto;width:50%}.efb.row-cols-xl-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-xl-4>*{flex:0 0 auto;width:25%}.efb.row-cols-xl-5>*{flex:0 0 auto;width:20%}.efb.row-cols-xl-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-xl-auto{flex:0 0 auto;width:auto}.efb.col-xl-1{flex:0 0 auto;width:8.3333333333%}.efb.col-xl-2{flex:0 0 auto;width:16.6666666667%}.efb.col-xl-3{flex:0 0 auto;width:25%}.efb.col-xl-4{flex:0 0 auto;width:33.3333333333%}.efb.col-xl-5{flex:0 0 auto;width:41.6666666667%}.efb.col-xl-6{flex:0 0 auto;width:50%}.efb.col-xl-7{flex:0 0 auto;width:58.3333333333%}.efb.col-xl-8{flex:0 0 auto;width:66.6666666667%}.efb.col-xl-9{flex:0 0 auto;width:75%}.efb.col-xl-10{flex:0 0 auto;width:83.3333333333%}.efb.col-xl-11{flex:0 0 auto;width:91.6666666667%}.efb.col-xl-12{flex:0 0 auto;width:100%}.efb.offset-xl-0{margin-left:0}.efb.offset-xl-1{margin-left:8.3333333333%}.efb.offset-xl-2{margin-left:16.6666666667%}.efb.offset-xl-3{margin-left:25%}.efb.offset-xl-4{margin-left:33.3333333333%}.efb.offset-xl-5{margin-left:41.6666666667%}.efb.offset-xl-6{margin-left:50%}.efb.offset-xl-7{margin-left:58.3333333333%}.efb.offset-xl-8{margin-left:66.6666666667%}.efb.offset-xl-9{margin-left:75%}.efb.offset-xl-10{margin-left:83.3333333333%}.efb.offset-xl-11{margin-left:91.6666666667%}.efb.g-xl-0,.efb.gx-xl-0{--bs-gutter-x:0}.efb.g-xl-0,.efb.gy-xl-0{--bs-gutter-y:0}.efb.g-xl-1,.efb.gx-xl-1{--bs-gutter-x:.25rem}.efb.g-xl-1,.efb.gy-xl-1{--bs-gutter-y:.25rem}.efb.g-xl-2,.efb.gx-xl-2{--bs-gutter-x:.5rem}.efb.g-xl-2,.efb.gy-xl-2{--bs-gutter-y:.5rem}.efb.g-xl-3,.efb.gx-xl-3{--bs-gutter-x:1rem}.efb.g-xl-3,.efb.gy-xl-3{--bs-gutter-y:1rem}.efb.g-xl-4,.efb.gx-xl-4{--bs-gutter-x:1.5rem}.efb.g-xl-4,.efb.gy-xl-4{--bs-gutter-y:1.5rem}.efb.g-xl-5,.efb.gx-xl-5{--bs-gutter-x:3rem}.efb.g-xl-5,.efb.gy-xl-5{--bs-gutter-y:3rem}}@media (min-width:1400px){.efb.col-xxl{flex:1 0 0%}.efb.row-cols-xxl-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-xxl-1>*{flex:0 0 auto;width:100%}.efb.row-cols-xxl-2>*{flex:0 0 auto;width:50%}.efb.row-cols-xxl-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-xxl-4>*{flex:0 0 auto;width:25%}.efb.row-cols-xxl-5>*{flex:0 0 auto;width:20%}.efb.row-cols-xxl-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-xxl-auto{flex:0 0 auto;width:auto}.efb.col-xxl-1{flex:0 0 auto;width:8.3333333333%}.efb.col-xxl-2{flex:0 0 auto;width:16.6666666667%}.efb.col-xxl-3{flex:0 0 auto;width:25%}.efb.col-xxl-4{flex:0 0 auto;width:33.3333333333%}.efb.col-xxl-5{flex:0 0 auto;width:41.6666666667%}.efb.col-xxl-6{flex:0 0 auto;width:50%}.efb.col-xxl-7{flex:0 0 auto;width:58.3333333333%}.efb.col-xxl-8{flex:0 0 auto;width:66.6666666667%}.efb.col-xxl-9{flex:0 0 auto;width:75%}.efb.col-xxl-10{flex:0 0 auto;width:83.3333333333%}.efb.col-xxl-11{flex:0 0 auto;width:91.6666666667%}.efb.col-xxl-12{flex:0 0 auto;width:100%}.efb.offset-xxl-0{margin-left:0}.efb.offset-xxl-1{margin-left:8.3333333333%}.efb.offset-xxl-2{margin-left:16.6666666667%}.efb.offset-xxl-3{margin-left:25%}.efb.offset-xxl-4{margin-left:33.3333333333%}.efb.offset-xxl-5{margin-left:41.6666666667%}.efb.offset-xxl-6{margin-left:50%}.efb.offset-xxl-7{margin-left:58.3333333333%}.efb.offset-xxl-8{margin-left:66.6666666667%}.efb.offset-xxl-9{margin-left:75%}.efb.offset-xxl-10{margin-left:83.3333333333%}.efb.offset-xxl-11{margin-left:91.6666666667%}.efb.g-xxl-0,.efb.gx-xxl-0{--bs-gutter-x:0}.efb.g-xxl-0,.efb.gy-xxl-0{--bs-gutter-y:0}.efb.g-xxl-1,.efb.gx-xxl-1{--bs-gutter-x:.25rem}.efb.g-xxl-1,.efb.gy-xxl-1{--bs-gutter-y:.25rem}.efb.g-xxl-2,.efb.gx-xxl-2{--bs-gutter-x:.5rem}.efb.g-xxl-2,.efb.gy-xxl-2{--bs-gutter-y:.5rem}.efb.g-xxl-3,.efb.gx-xxl-3{--bs-gutter-x:1rem}.efb.g-xxl-3,.efb.gy-xxl-3{--bs-gutter-y:1rem}.efb.g-xxl-4,.efb.gx-xxl-4{--bs-gutter-x:1.5rem}.efb.g-xxl-4,.efb.gy-xxl-4{--bs-gutter-y:1.5rem}.efb.g-xxl-5,.efb.gx-xxl-5{--bs-gutter-x:3rem}.efb.g-xxl-5,.efb.gy-xxl-5{--bs-gutter-y:3rem}}.efb.table{--bs-table-bg:transparent;--bs-table-accent-bg:transparent;--bs-table-striped-color:#212529;--bs-table-striped-bg:rgba(0,0,0,.05);--bs-table-active-color:#212529;--bs-table-active-bg:rgba(0,0,0,.1);--bs-table-hover-color:#212529;--bs-table-hover-bg:rgba(0,0,0,.075);width:100%;margin-bottom:1rem;color:#212529;vertical-align:top;border-color:#dee2e6;border-left:none;border-right:none;border-bottom:none}.efb.table>:not(caption)>*>*{padding:.5rem .5rem;background-color:var(--bs-table-bg);border-bottom-width:1px;box-shadow:inset 0 0 0 9999px var(--bs-table-accent-bg)}.efb.table>tbody{vertical-align:inherit}.efb.table>thead{vertical-align:bottom}.efb.table>:not(:last-child)>:last-child>*{border-bottom-color:currentColor}.efb.caption-top{caption-side:top}.efb.table-sm>:not(caption)>*>*{padding:.25rem .25rem}.efb.table-bordered>:not(caption)>*{border-width:1px 0}.efb.table-bordered>:not(caption)>*>*{border-width:0 1px}.efb.table-borderless>:not(caption)>*>*{border-bottom-width:0}.efb.table-striped>tbody>tr:nth-of-type(odd){--bs-table-accent-bg:var(--bs-table-striped-bg);color:var(--bs-table-striped-color)}.efb.table-active{--bs-table-accent-bg:var(--bs-table-active-bg);color:var(--bs-table-active-color)}.efb.table-hover>tbody>tr:hover{--bs-table-accent-bg:var(--bs-table-hover-bg);color:var(--bs-table-hover-color)}.efb.table-primary{--bs-table-bg:#cfe2ff;--bs-table-striped-bg:#c5d7f2;--bs-table-striped-color:#000;--bs-table-active-bg:#bacbe6;--bs-table-active-color:#000;--bs-table-hover-bg:#bfd1ec;--bs-table-hover-color:#000;color:#000;border-color:#bacbe6}.efb.table-secondary{--bs-table-bg:#e2e3e5;--bs-table-striped-bg:#d7d8da;--bs-table-striped-color:#000;--bs-table-active-bg:#cbccce;--bs-table-active-color:#000;--bs-table-hover-bg:#d1d2d4;--bs-table-hover-color:#000;color:#000;border-color:#cbccce}.efb.table-success{--bs-table-bg:#d1e7dd;--bs-table-striped-bg:#c7dbd2;--bs-table-striped-color:#000;--bs-table-active-bg:#bcd0c7;--bs-table-active-color:#000;--bs-table-hover-bg:#c1d6cc;--bs-table-hover-color:#000;color:#000;border-color:#bcd0c7}.efb.table-info{--bs-table-bg:#cff4fc;--bs-table-striped-bg:#c5e8ef;--bs-table-striped-color:#000;--bs-table-active-bg:#badce3;--bs-table-active-color:#000;--bs-table-hover-bg:#bfe2e9;--bs-table-hover-color:#000;color:#000;border-color:#badce3}.efb.table-warning{--bs-table-bg:#fff3cd;--bs-table-striped-bg:#f2e7c3;--bs-table-striped-color:#000;--bs-table-active-bg:#e6dbb9;--bs-table-active-color:#000;--bs-table-hover-bg:#ece1be;--bs-table-hover-color:#000;color:#000;border-color:#e6dbb9}.efb.table-danger{--bs-table-bg:#f8d7da;--bs-table-striped-bg:#eccccf;--bs-table-striped-color:#000;--bs-table-active-bg:#dfc2c4;--bs-table-active-color:#000;--bs-table-hover-bg:#e5c7ca;--bs-table-hover-color:#000;color:#000;border-color:#dfc2c4}.efb.table-light{--bs-table-bg:#f8f9fa;--bs-table-striped-bg:#ecedee;--bs-table-striped-color:#000;--bs-table-active-bg:#dfe0e1;--bs-table-active-color:#000;--bs-table-hover-bg:#e5e6e7;--bs-table-hover-color:#000;color:#000;border-color:#dfe0e1}.efb.table-dark{--bs-table-bg:#212529;--bs-table-striped-bg:#2c3034;--bs-table-striped-color:#fff;--bs-table-active-bg:#373b3e;--bs-table-active-color:#fff;--bs-table-hover-bg:#323539;--bs-table-hover-color:#fff;color:#fff;border-color:#373b3e}.efb.table-responsive{overflow-x:auto;-webkit-overflow-scrolling:touch}@media (max-width:575.98px){.efb.table-responsive-sm{overflow-x:auto;-webkit-overflow-scrolling:touch}}@media (max-width:767.98px){.efb.table-responsive-md{overflow-x:auto;-webkit-overflow-scrolling:touch}}@media (max-width:991.98px){.efb.table-responsive-lg{overflow-x:auto;-webkit-overflow-scrolling:touch}}@media (max-width:1199.98px){.efb.table-responsive-xl{overflow-x:auto;-webkit-overflow-scrolling:touch}}@media (max-width:1399.98px){.efb.table-responsive-xxl{overflow-x:auto;-webkit-overflow-scrolling:touch}}.efb.form-label{margin-bottom:.5rem}.efb.col-form-label{padding-top:calc(.375rem + 1px);padding-bottom:calc(.375rem + 1px);margin-bottom:0;font-size:inherit;line-height:1.5}.efb.col-form-label-lg{padding-top:calc(.5rem + 1px);padding-bottom:calc(.5rem + 1px);font-size:1.25rem}.efb.col-form-label-sm{padding-top:calc(.25rem + 1px);padding-bottom:calc(.25rem + 1px);font-size:.875rem}.efb.form-control{display:block;width:100%;padding:.375rem .75rem;font-size:1rem;font-weight:400;line-height:1.5;color:#212529;background-color:#fff;background-clip:padding-box;border:1px solid #ced4da;-webkit-appearance:none;-moz-appearance:none;appearance:none;border-radius:.25rem;transition:border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-control{transition:none}}.efb.form-control[type=file]{overflow:hidden}.efb.form-control[type=file]:not(:disabled):not([readonly]){cursor:pointer}.efb.form-control:focus{color:#212529;background-color:#fff;border-color:#86b7fe;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-control::-webkit-date-and-time-value{height:1.5em}.efb.form-control::-moz-placeholder{color:#6c757d;opacity:1}.efb.form-control::placeholder{color:#6c757d;opacity:1}.efb.form-control:disabled,.efb.form-control[readonly]{background-color:#e9ecef;opacity:1}.efb.form-control::file-selector-button{padding:.375rem .75rem;margin:-.375rem -.75rem;-webkit-margin-end:.75rem;margin-inline-end:.75rem;color:#212529;background-color:#e9ecef;pointer-events:none;border-color:inherit;border-style:solid;border-width:0;border-inline-end-width:1px;border-radius:0;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-control::file-selector-button{transition:none}}.efb.form-control:hover:not(:disabled):not([readonly])::file-selector-button{background-color:#dde0e3}.efb.form-control::-webkit-file-upload-button{padding:.375rem .75rem;margin:-.375rem -.75rem;-webkit-margin-end:.75rem;margin-inline-end:.75rem;color:#212529;background-color:#e9ecef;pointer-events:none;border-color:inherit;border-style:solid;border-width:0;border-inline-end-width:1px;border-radius:0;-webkit-transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-control::-webkit-file-upload-button{-webkit-transition:none;transition:none}}.efb.form-control:hover:not(:disabled):not([readonly])::-webkit-file-upload-button{background-color:#dde0e3}.efb.form-control-plaintext{display:block;width:100%;padding:.375rem 0;margin-bottom:0;line-height:1.5;color:#212529;background-color:transparent;border:solid transparent;border-width:1px 0}.efb.form-control-plaintext.efb.form-control-lg,.efb.form-control-plaintext.efb.form-control-sm{padding-right:0;padding-left:0}.efb.form-control-sm{min-height:calc(1.5em + .5rem + 2px);padding:.25rem .5rem;font-size:.875rem;border-radius:.2rem}.efb.form-control-sm::file-selector-button{padding:.25rem .5rem;margin:-.25rem -.5rem;-webkit-margin-end:.5rem;margin-inline-end:.5rem}.efb.form-control-sm::-webkit-file-upload-button{padding:.25rem .5rem;margin:-.25rem -.5rem;-webkit-margin-end:.5rem;margin-inline-end:.5rem}.efb.form-control-lg{min-height:calc(1.5em + 1rem + 2px);padding:.5rem 1rem;font-size:1.25rem;border-radius:.3rem}.efb.form-control-lg::file-selector-button{padding:.5rem 1rem;margin:-.5rem -1rem;-webkit-margin-end:1rem;margin-inline-end:1rem}.efb.form-control-lg::-webkit-file-upload-button{padding:.5rem 1rem;margin:-.5rem -1rem;-webkit-margin-end:1rem;margin-inline-end:1rem}textarea.efb.form-control{min-height:calc(1.5em + .75rem + 2px)}textarea.efb.form-control-sm{min-height:calc(1.5em + .5rem + 2px)}textarea.efb.form-control-lg{min-height:calc(1.5em + 1rem + 2px)}.efb.form-control-color{max-width:3rem;height:auto;padding:.375rem}.efb.form-control-color:not(:disabled):not([readonly]){cursor:pointer}.efb.form-control-color::-moz-color-swatch{height:1.5em;border-radius:.25rem}.efb.form-control-color::-webkit-color-swatch{height:1.5em;border-radius:.25rem}.efb.form-select{display:block;width:100%;padding:.375rem 2.25rem .375rem .75rem;font-size:1rem;font-weight:400;line-height:1.5;color:#212529;background-color:#fff;background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M2 5l6 6 6-6'/%3e%3c/svg%3e');background-repeat:no-repeat;background-position:right .75rem center;background-size:16px 12px;border:1px solid #ced4da;border-radius:.25rem;-webkit-appearance:none;-moz-appearance:none;appearance:none}.efb.form-select:focus{border-color:#86b7fe;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-select[multiple],.efb.form-select[size]:not([size='1']){padding-right:.75rem;background-image:none}.efb.form-select:disabled{background-color:#e9ecef}.efb.form-select:-moz-focusring{color:transparent;text-shadow:0 0 0 #212529}.efb.form-select-sm{padding-top:.25rem;padding-bottom:.25rem;padding-left:.5rem;font-size:.875rem}.efb.form-select-lg{padding-top:.5rem;padding-bottom:.5rem;padding-left:1rem;font-size:1.25rem}.efb.form-check{display:flex;min-height:1.5rem;margin-bottom:.125rem;align-items:center;}.efb.form-check .efb.form-check-input{float:left}.efb.form-check-input{width:1em;height:1em;margin-top:.25em;vertical-align:top;background-color:#fff;background-repeat:no-repeat;background-position:center;background-size:contain;border:1px solid rgba(0,0,0,.25);-webkit-appearance:none;-moz-appearance:none;appearance:none;-webkit-print-color-adjust:exact;color-adjust:exact}.efb.form-check-input[type=checkbox]{border-radius:.25em}.efb.form-check-input[type=radio]{border-radius:50%}.efb.form-check-input:active{filter:brightness(90%)}.efb.form-check-input:focus{border-color:#86b7fe;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-check-input:checked{background-color:#0d6efd;border-color:#0d6efd}.efb.form-check-input:checked[type=checkbox]{background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='M6 10l3 3l6-6'/%3e%3c/svg%3e')}.efb.form-check-input:checked[type=radio]{background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='-4 -4 8 8'%3e%3ccircle r='2' fill='%23fff'/%3e%3c/svg%3e')}.efb.form-check-input[type=checkbox]:indeterminate{background-color:#0d6efd;border-color:#0d6efd;background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3e%3cpath fill='none' stroke='%23fff' stroke-linecap='round' stroke-linejoin='round' stroke-width='3' d='M6 10h8'/%3e%3c/svg%3e')}.efb.form-check-input:disabled{pointer-events:none;filter:none;opacity:.5}.efb.form-check-input:disabled~.form-check-label,.efb.form-check-input[disabled]~.form-check-label{opacity:.5}.efb.form-switch{padding-left:2.5em}.efb.form-switch .efb.form-check-input{width:2em;margin-left:-2.5em;background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='-4 -4 8 8'%3e%3ccircle r='3' fill='rgba%280,0,0,.25%29'/%3e%3c/svg%3e');background-position:left center;border-radius:2em;transition:background-position .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-switch .efb.form-check-input{transition:none}}.efb.form-switch .efb.form-check-input:focus{background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='-4 -4 8 8'%3e%3ccircle r='3' fill='%2386b7fe'/%3e%3c/svg%3e')}.efb.form-switch .efb.form-check-input:checked{background-position:right center;background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='-4 -4 8 8'%3e%3ccircle r='3' fill='%23fff'/%3e%3c/svg%3e')}.efb.btn-check{position:absolute;clip:rect(0,0,0,0);pointer-events:none}.efb.btn-check:disabled+.efb.btn,.efb.btn-check[disabled]+.efb.btn{pointer-events:none;filter:none;opacity:.65}.efb.form-range{width:100%;height:1.5rem;padding:0;background-color:transparent;-webkit-appearance:none;-moz-appearance:none;appearance:none}.efb.form-range:focus{outline:0}.efb.form-range:focus::-webkit-slider-thumb{box-shadow:0 0 0 1px #fff,0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-range:focus::-moz-range-thumb{box-shadow:0 0 0 1px #fff,0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-range::-moz-focus-outer{border:0}.efb.form-range::-webkit-slider-thumb{width:1rem;height:1rem;margin-top:-.25rem;background-color:#0d6efd;border:0;border-radius:1rem;-webkit-transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;-webkit-appearance:none;appearance:none}@media (prefers-reduced-motion:reduce){.efb.form-range::-webkit-slider-thumb{-webkit-transition:none;transition:none}}.efb.form-range::-webkit-slider-thumb:active{background-color:#b6d4fe}.efb.form-range::-webkit-slider-runnable-track{width:100%;height:.5rem;color:transparent;cursor:pointer;background-color:#dee2e6;border-color:transparent;border-radius:1rem}.efb.form-range::-moz-range-thumb{width:1rem;height:1rem;background-color:#0d6efd;border:0;border-radius:1rem;-moz-transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;-moz-appearance:none;appearance:none}@media (prefers-reduced-motion:reduce){.efb.form-range::-moz-range-thumb{-moz-transition:none;transition:none}}.efb.form-range::-moz-range-thumb:active{background-color:#b6d4fe}.efb.form-range::-moz-range-track{width:100%;height:.5rem;color:transparent;cursor:pointer;background-color:#dee2e6;border-color:transparent;border-radius:1rem}.efb.form-range:disabled{pointer-events:none}.efb.form-range:disabled::-webkit-slider-thumb{background-color:#adb5bd}.efb.form-range:disabled::-moz-range-thumb{background-color:#adb5bd}.efb.form-floating{position:relative}.efb.form-floating>.efb.form-control,.efb.form-floating>.efb.form-select{height:calc(3.5rem + 2px);padding:1rem .75rem}.efb.form-floating>label{position:absolute;top:0;left:0;height:100%;padding:1rem .75rem;pointer-events:none;border:1px solid transparent;transform-origin:0 0;transition:opacity .1s ease-in-out,transform .1s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-floating>label{transition:none}}.efb.form-floating>.efb.form-control::-moz-placeholder{color:transparent}.efb.form-floating>.efb.form-control::placeholder{color:transparent}.efb.form-floating>.efb.form-control:not(:-moz-placeholder-shown){padding-top:1.625rem;padding-bottom:.625rem}.efb.form-floating>.efb.form-control:focus,.efb.form-floating>.efb.form-control:not(:placeholder-shown){padding-top:1.625rem;padding-bottom:.625rem}.efb.form-floating>.efb.form-control:-webkit-autofill{padding-top:1.625rem;padding-bottom:.625rem}.efb.form-floating>.efb.form-select{padding-top:1.625rem;padding-bottom:.625rem}.efb.form-floating>.efb.form-control:not(:-moz-placeholder-shown)~label{opacity:.65;transform:scale(.85) translateY(-.5rem) translateX(.15rem)}.efb.form-floating>.efb.form-control:focus~label,.efb.form-floating>.efb.form-control:not(:placeholder-shown)~label,.efb.form-floating>.efb.form-select~label{opacity:.65;transform:scale(.85) translateY(-.5rem) translateX(.15rem)}.efb.form-floating>.efb.form-control:-webkit-autofill~label{opacity:.65;transform:scale(.85) translateY(-.5rem) translateX(.15rem)}.efb.input-group{position:relative;display:flex;flex-wrap:wrap;align-items:stretch;width:100%}.efb.input-group>.efb.form-control,.efb.input-group>.efb.form-select{position:relative;flex:1 1 auto;width:1%;min-width:0}.efb.input-group>.efb.form-control:focus,.efb.input-group>.efb.form-select:focus{z-index:3}.efb.input-group .efb.btn{position:relative;z-index:2}.efb.input-group .efb.btn:focus{z-index:3}.efb.input-group-text{display:flex;align-items:center;padding:.375rem .75rem;font-size:1rem;font-weight:400;line-height:1.5;color:#212529;text-align:center;white-space:nowrap;background-color:#e9ecef;border:1px solid #ced4da;border-radius:.25rem}.efb.input-group-lg>.efb.btn,.efb.input-group-lg>.efb.form-control,.efb.input-group-lg>.efb.form-select,.efb.input-group-lg>.efb.input-group-text{padding:.5rem 1rem;font-size:1.25rem;border-radius:.3rem}.efb.input-group-sm>.efb.btn,.efb.input-group-sm>.efb.form-control,.efb.input-group-sm>.efb.form-select,.efb.input-group-sm>.efb.input-group-text{padding:.25rem .5rem;font-size:.875rem;border-radius:.2rem}.efb.input-group-lg>.efb.form-select,.efb.input-group-sm>.efb.form-select{padding-right:3rem}.efb.input-group:not(.has-validation)>.efb.dropdown-toggle:nth-last-child(n+3),.efb.input-group:not(.has-validation)>:not(:last-child):not(.efb.dropdown-toggle):not(.efb.dropdown-menu){border-top-right-radius:0;border-bottom-right-radius:0}.efb.input-group.has-validation>.efb.dropdown-toggle:nth-last-child(n+4),.efb.input-group.has-validation>:nth-last-child(n+3):not(.efb.dropdown-toggle):not(.efb.dropdown-menu){border-top-right-radius:0;border-bottom-right-radius:0}.efb.input-group>:not(:first-child):not(.efb.dropdown-menu):not(.valid-tooltip):not(.valid-feedback):not(.efb.invalid-tooltip):not(.efb.invalid-feedback){margin-left:-1px;border-top-left-radius:0;border-bottom-left-radius:0}.efb.valid-feedback{display:none;width:100%;margin-top:.25rem;font-size:.875em;color:#198754}.efb.valid-tooltip{position:absolute;top:100%;z-index:5;display:none;max-width:100%;padding:.25rem .5rem;margin-top:.1rem;font-size:.875rem;color:#fff;background-color:rgba(25,135,84,.9);border-radius:.25rem}.efb.is-valid~.efb.valid-feedback,.efb.was-validated:valid~.efb.valid-feedback,.efb.was-validated:valid~{display:block}.efb.form-control.is-valid,.efb.was-validated .efb.form-control:valid{border-color:#198754;padding-right:calc(1.5em + .75rem);background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 8'%3e%3cpath fill='%23198754' d='M2.3 6.73L.6 4.53c-.4-1.04.46-1.4 1.1-.8l1.1 1.4 3.4-3.8c.6-.63 1.6-.27 1.2.7l-4 4.6c-.43.5-.8.4-1.1.1z'/%3e%3c/svg%3e');background-repeat:no-repeat;background-position:right calc(.375em + .1875rem) center;background-size:calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-control.is-valid:focus,.efb.was-validated .efb.form-control:valid:focus{border-color:#198754;box-shadow:0 0 0 .25rem rgba(25,135,84,.25)}.efb.was-validated textarea.efb.form-control:valid,textarea.efb.form-control.is-valid{padding-right:calc(1.5em + .75rem);background-position:top calc(.375em + .1875rem) right calc(.375em + .1875rem)}.efb.form-select.is-valid,.efb.was-validated .efb.form-select:valid{border-color:#198754}.efb.form-select.is-valid:not([multiple]):not([size]),.efb.form-select.is-valid:not([multiple])[size='1'],.efb.was-validated .efb.form-select:valid:not([multiple]):not([size]),.efb.was-validated .efb.form-select:valid:not([multiple])[size='1']{padding-right:4.125rem;background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M2 5l6 6 6-6'/%3e%3c/svg%3e'),url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 8'%3e%3cpath fill='%23198754' d='M2.3 6.73L.6 4.53c-.4-1.04.46-1.4 1.1-.8l1.1 1.4 3.4-3.8c.6-.63 1.6-.27 1.2.7l-4 4.6c-.43.5-.8.4-1.1.1z'/%3e%3c/svg%3e');background-position:right .75rem center,center right 2.25rem;background-size:16px 12px,calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-select.is-valid:focus,.efb.was-validated .efb.form-select:valid:focus{border-color:#198754;box-shadow:0 0 0 .25rem rgba(25,135,84,.25)}.efb.form-check-input.is-valid,.efb.was-validated .efb.form-check-input:valid{border-color:#198754}.efb.form-check-input.is-valid:checked,.efb.was-validated .efb.form-check-input:valid:checked{background-color:#198754}.efb.form-check-input.is-valid:focus,.efb.was-validated .efb.form-check-input:valid:focus{box-shadow:0 0 0 .25rem rgba(25,135,84,.25)}.efb.form-check-input.is-valid~.form-check-label,.efb.was-validated .efb.form-check-input:valid{color:#198754}.form-check-inline .efb.form-check-input~.efb.valid-feedback{margin-left:.5em}.efb.input-group .efb.form-control.is-valid,.efb.input-group .efb.form-select.is-valid,.efb.was-validated .efb.input-group .efb.form-control:valid,.efb.was-validated .efb.input-group .efb.form-select:valid{z-index:1}.efb.input-group .efb.form-control.is-valid:focus,.efb.input-group .efb.form-select.is-valid:focus,.efb.was-validated .efb.input-group .efb.form-control:valid:focus,.efb.was-validated .efb.input-group .efb.form-select:valid:focus{z-index:3}.efb.invalid-feedback{display:none;width:100%;margin-top:.25rem;font-size:.875em;color:#dc3545}.efb.invalid-tooltip{position:absolute;top:100%;z-index:5;display:none;max-width:100%;padding:.25rem .5rem;margin-top:.1rem;font-size:.875rem;color:#fff;background-color:rgba(220,53,69,.9);border-radius:.25rem}.efb.is-invalid~.efb.invalid-feedback,.efb.is-invalid~.efb.invalid-tooltip,.efb.was-validated:invalid~.efb.invalid-feedback,.efb.was-validated:invalid~.efb.invalid-tooltip{display:block}.efb.form-control.efb.is-invalid,.efb.was-validated .efb.form-control:invalid{border-color:#dc3545;padding-right:calc(1.5em + .75rem);background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e');background-repeat:no-repeat;background-position:right calc(.375em + .1875rem) center;background-size:calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-control.efb.is-invalid:focus,.efb.was-validated .efb.form-control:invalid:focus{border-color:#dc3545;box-shadow:0 0 0 .25rem rgba(220,53,69,.25)}.efb.was-validated textarea.efb.form-control:invalid,textarea.efb.form-control.efb.is-invalid{padding-right:calc(1.5em + .75rem);background-position:top calc(.375em + .1875rem) right calc(.375em + .1875rem)}.efb.form-select.efb.is-invalid,.efb.was-validated .efb.form-select:invalid{border-color:#dc3545}.efb.form-select.efb.is-invalid:not([multiple]):not([size]),.efb.form-select.efb.is-invalid:not([multiple])[size='1'],.efb.was-validated .efb.form-select:invalid:not([multiple]):not([size]),.efb.was-validated .efb.form-select:invalid:not([multiple])[size='1']{padding-right:4.125rem;background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23343a40' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M2 5l6 6 6-6'/%3e%3c/svg%3e'),url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12' width='12' height='12' fill='none' stroke='%23dc3545'%3e%3ccircle cx='6' cy='6' r='4.5'/%3e%3cpath stroke-linejoin='round' d='M5.8 3.6h.4L6 6.5z'/%3e%3ccircle cx='6' cy='8.2' r='.6' fill='%23dc3545' stroke='none'/%3e%3c/svg%3e');background-position:right .75rem center,center right 2.25rem;background-size:16px 12px,calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-select.efb.is-invalid:focus,.efb.was-validated .efb.form-select:invalid:focus{border-color:#dc3545;box-shadow:0 0 0 .25rem rgba(220,53,69,.25)}.efb.form-check-input.efb.is-invalid,.efb.was-validated .efb.form-check-input:invalid{border-color:#dc3545}.efb.form-check-input.efb.is-invalid:checked,.efb.was-validated .efb.form-check-input:invalid:checked{background-color:#dc3545}.efb.form-check-input.efb.is-invalid:focus,.efb.was-validated .efb.form-check-input:invalid:focus{box-shadow:0 0 0 .25rem rgba(220,53,69,.25)}.efb.form-check-input.efb.is-invalid~.form-check-label,.efb.was-validated .efb.form-check-input:invalid~.form-check-label{color:#dc3545}.efb.form-check-inline .efb.form-check-input~.efb.invalid-feedback{margin-left:.5em}.efb.input-group .efb.form-control.efb.is-invalid,.efb.input-group .efb.form-select.efb.is-invalid,.efb.was-validated .efb.input-group .efb.form-control:invalid,.efb.was-validated .efb.input-group .efb.form-select:invalid{z-index:2}.efb.input-group .efb.form-control.efb.is-invalid:focus,.efb.input-group .efb.form-select.efb.is-invalid:focus,.efb.was-validated .efb.input-group .efb.form-control:invalid:focus,.efb.was-validated .efb.input-group .efb.form-select:invalid:focus{z-index:3}.efb.btn{display:inline-block;font-weight:400;line-height:1.5;color:#212529;text-align:center;text-decoration:none;vertical-align:middle;cursor:pointer;-webkit-user-select:none;-moz-user-select:none;user-select:none;background-color:transparent;border:1px solid transparent;padding:.375rem .75rem;font-size:1rem;border-radius:.25rem;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.btn{transition:none}}.efb.btn:hover{color:#212529}.efb.btn-check:focus+.efb.btn,.efb.btn:focus{outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.btn.disabled,.efb.btn:disabled,fieldset:disabled .efb.btn{pointer-events:none;opacity:.65}.efb.btn-primary{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-primary:hover{color:#fff;background-color:#0b5ed7;border-color:#0a58ca}.efb.btn-check:focus+.efb.btn-primary,.efb.btn-primary:focus{color:#fff;background-color:#0b5ed7;border-color:#0a58ca;box-shadow:0 0 0 .25rem rgba(49,132,253,.5)}.efb.btn-check:active+.efb.btn-primary,.efb.btn-check:checked+.efb.btn-primary,.efb.btn-primary.active,.efb.btn-primary:active,.show>.efb.btn-primary.efb.dropdown-toggle{color:#fff;background-color:#0a58ca;border-color:#0a53be}.efb.btn-check:active+.efb.btn-primary:focus,.efb.btn-check:checked+.efb.btn-primary:focus,.efb.btn-primary.active:focus,.efb.btn-primary:active:focus,.show>.efb.btn-primary.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(49,132,253,.5)}.efb.btn-primary.disabled,.efb.btn-primary:disabled{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-secondary{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-secondary:hover{color:#fff;background-color:#5c636a;border-color:#565e64}.efb.btn-check:focus+.efb.btn-secondary,.efb.btn-secondary:focus{color:#fff;background-color:#5c636a;border-color:#565e64;box-shadow:0 0 0 .25rem rgba(130,138,145,.5)}.efb.btn-check:active+.efb.btn-secondary,.efb.btn-check:checked+.efb.btn-secondary,.efb.btn-secondary.active,.efb.btn-secondary:active,.show>.efb.btn-secondary.efb.dropdown-toggle{color:#fff;background-color:#565e64;border-color:#51585e}.efb.btn-check:active+.efb.btn-secondary:focus,.efb.btn-check:checked+.efb.btn-secondary:focus,.efb.btn-secondary.active:focus,.efb.btn-secondary:active:focus,.show>.efb.btn-secondary.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(130,138,145,.5)}.efb.btn-secondary.disabled,.efb.btn-secondary:disabled{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-success{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-success:hover{color:#fff;background-color:#157347;border-color:#146c43}.efb.btn-check:focus+.efb.btn-success,.efb.btn-success:focus{color:#fff;background-color:#157347;border-color:#146c43;box-shadow:0 0 0 .25rem rgba(60,153,110,.5)}.efb.btn-check:active+.efb.btn-success,.efb.btn-check:checked+.efb.btn-success,.efb.btn-success.active,.efb.btn-success:active,.show>.efb.btn-success.efb.dropdown-toggle{color:#fff;background-color:#146c43;border-color:#13653f}.efb.btn-check:active+.efb.btn-success:focus,.efb.btn-check:checked+.efb.btn-success:focus,.efb.btn-success.active:focus,.efb.btn-success:active:focus,.show>.efb.btn-success.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(60,153,110,.5)}.efb.btn-success.disabled,.efb.btn-success:disabled{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-info{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-info:hover{color:#000;background-color:#31d2f2;border-color:#25cff2}.efb.btn-check:focus+.efb.btn-info,.efb.btn-info:focus{color:#000;background-color:#31d2f2;border-color:#25cff2;box-shadow:0 0 0 .25rem rgba(11,172,204,.5)}.efb.btn-check:active+.efb.btn-info,.efb.btn-check:checked+.efb.btn-info,.efb.btn-info.active,.efb.btn-info:active,.show>.efb.btn-info.efb.dropdown-toggle{color:#000;background-color:#3dd5f3;border-color:#25cff2}.efb.btn-check:active+.efb.btn-info:focus,.efb.btn-check:checked+.efb.btn-info:focus,.efb.btn-info.active:focus,.efb.btn-info:active:focus,.show>.efb.btn-info.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(11,172,204,.5)}.efb.btn-info.disabled,.efb.btn-info:disabled{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-warning{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-warning:hover{color:#000;background-color:#ffca2c;border-color:#ffc720}.efb.btn-check:focus+.efb.btn-warning,.efb.btn-warning:focus{color:#000;background-color:#ffca2c;border-color:#ffc720;box-shadow:0 0 0 .25rem rgba(217,164,6,.5)}.efb.btn-check:active+.efb.btn-warning,.efb.btn-check:checked+.efb.btn-warning,.efb.btn-warning.active,.efb.btn-warning:active,.show>.efb.btn-warning.efb.dropdown-toggle{color:#000;background-color:#ffcd39;border-color:#ffc720}.efb.btn-check:active+.efb.btn-warning:focus,.efb.btn-check:checked+.efb.btn-warning:focus,.efb.btn-warning.active:focus,.efb.btn-warning:active:focus,.show>.efb.btn-warning.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(217,164,6,.5)}.efb.btn-warning.disabled,.efb.btn-warning:disabled{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-danger{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-danger:hover{color:#fff;background-color:#bb2d3b;border-color:#b02a37}.efb.btn-check:focus+.efb.btn-danger,.efb.btn-danger:focus{color:#fff;background-color:#bb2d3b;border-color:#b02a37;box-shadow:0 0 0 .25rem rgba(225,83,97,.5)}.efb.btn-check:active+.efb.btn-danger,.efb.btn-check:checked+.efb.btn-danger,.efb.btn-danger.active,.efb.btn-danger:active,.show>.efb.btn-danger.efb.dropdown-toggle{color:#fff;background-color:#b02a37;border-color:#a52834}.efb.btn-check:active+.efb.btn-danger:focus,.efb.btn-check:checked+.efb.btn-danger:focus,.efb.btn-danger.active:focus,.efb.btn-danger:active:focus,.show>.efb.btn-danger.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(225,83,97,.5)}.efb.btn-danger.disabled,.efb.btn-danger:disabled{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-light{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-light:hover{color:#000;background-color:#f9fafb;border-color:#f9fafb}.efb.btn-check:focus+.efb.btn-light,.efb.btn-light:focus{color:#000;background-color:#f9fafb;border-color:#f9fafb;box-shadow:0 0 0 .25rem rgba(211,212,213,.5)}.efb.btn-check:active+.efb.btn-light,.efb.btn-check:checked+.efb.btn-light,.efb.btn-light.active,.efb.btn-light:active,.show>.efb.btn-light.efb.dropdown-toggle{color:#000;background-color:#f9fafb;border-color:#f9fafb}.efb.btn-check:active+.efb.btn-light:focus,.efb.btn-check:checked+.efb.btn-light:focus,.efb.btn-light.active:focus,.efb.btn-light:active:focus,.show>.efb.btn-light.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(211,212,213,.5)}.efb.btn-light.disabled,.efb.btn-light:disabled{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-dark{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-dark:hover{color:#fff;background-color:#1c1f23;border-color:#1a1e21}.efb.btn-check:focus+.efb.btn-dark,.efb.btn-dark:focus{color:#fff;background-color:#1c1f23;border-color:#1a1e21;box-shadow:0 0 0 .25rem rgba(66,70,73,.5)}.efb.btn-check:active+.efb.btn-dark,.efb.btn-check:checked+.efb.btn-dark,.efb.btn-dark.active,.efb.btn-dark:active,.show>.efb.btn-dark.efb.dropdown-toggle{color:#fff;background-color:#1a1e21;border-color:#191c1f}.efb.btn-check:active+.efb.btn-dark:focus,.efb.btn-check:checked+.efb.btn-dark:focus,.efb.btn-dark.active:focus,.efb.btn-dark:active:focus,.show>.efb.btn-dark.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(66,70,73,.5)}.efb.btn-dark.disabled,.efb.btn-dark:disabled{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-outline-primary{color:#0d6efd;border-color:#0d6efd}.efb.btn-outline-primary:hover{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-check:focus+.efb.btn-outline-primary,.efb.btn-outline-primary:focus{box-shadow:0 0 0 .25rem rgba(13,110,253,.5)}.efb.btn-check:active+.efb.btn-outline-primary,.efb.btn-check:checked+.efb.btn-outline-primary,.efb.btn-outline-primary.active,.efb.btn-outline-primary.efb.dropdown-toggle.show,.efb.btn-outline-primary:active{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-check:active+.efb.btn-outline-primary:focus,.efb.btn-check:checked+.efb.btn-outline-primary:focus,.efb.btn-outline-primary.active:focus,.efb.btn-outline-primary.efb.dropdown-toggle.show:focus,.efb.btn-outline-primary:active:focus{box-shadow:0 0 0 .25rem rgba(13,110,253,.5)}.efb.btn-outline-primary.disabled,.efb.btn-outline-primary:disabled{color:#0d6efd;background-color:transparent}.efb.btn-outline-secondary{color:#6c757d;border-color:#6c757d}.efb.btn-outline-secondary:hover{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-check:focus+.efb.btn-outline-secondary,.efb.btn-outline-secondary:focus{box-shadow:0 0 0 .25rem rgba(108,117,125,.5)}.efb.btn-check:active+.efb.btn-outline-secondary,.efb.btn-check:checked+.efb.btn-outline-secondary,.efb.btn-outline-secondary.active,.efb.btn-outline-secondary.efb.dropdown-toggle.show,.efb.btn-outline-secondary:active{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-check:active+.efb.btn-outline-secondary:focus,.efb.btn-check:checked+.efb.btn-outline-secondary:focus,.efb.btn-outline-secondary.active:focus,.efb.btn-outline-secondary.efb.dropdown-toggle.show:focus,.efb.btn-outline-secondary:active:focus{box-shadow:0 0 0 .25rem rgba(108,117,125,.5)}.efb.btn-outline-secondary.disabled,.efb.btn-outline-secondary:disabled{color:#6c757d;background-color:transparent}.efb.btn-outline-success{color:#198754;border-color:#198754}.efb.btn-outline-success:hover{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-check:focus+.efb.btn-outline-success,.efb.btn-outline-success:focus{box-shadow:0 0 0 .25rem rgba(25,135,84,.5)}.efb.btn-check:active+.efb.btn-outline-success,.efb.btn-check:checked+.efb.btn-outline-success,.efb.btn-outline-success.active,.efb.btn-outline-success.efb.dropdown-toggle.show,.efb.btn-outline-success:active{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-check:active+.efb.btn-outline-success:focus,.efb.btn-check:checked+.efb.btn-outline-success:focus,.efb.btn-outline-success.active:focus,.efb.btn-outline-success.efb.dropdown-toggle.show:focus,.efb.btn-outline-success:active:focus{box-shadow:0 0 0 .25rem rgba(25,135,84,.5)}.efb.btn-outline-success.disabled,.efb.btn-outline-success:disabled{color:#198754;background-color:transparent}.efb.btn-outline-info{color:#0dcaf0;border-color:#0dcaf0}.efb.btn-outline-info:hover{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-check:focus+.efb.btn-outline-info,.efb.btn-outline-info:focus{box-shadow:0 0 0 .25rem rgba(13,202,240,.5)}.efb.btn-check:active+.efb.btn-outline-info,.efb.btn-check:checked+.efb.btn-outline-info,.efb.btn-outline-info.active,.efb.btn-outline-info.efb.dropdown-toggle.show,.efb.btn-outline-info:active{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-check:active+.efb.btn-outline-info:focus,.efb.btn-check:checked+.efb.btn-outline-info:focus,.efb.btn-outline-info.active:focus,.efb.btn-outline-info.efb.dropdown-toggle.show:focus,.efb.btn-outline-info:active:focus{box-shadow:0 0 0 .25rem rgba(13,202,240,.5)}.efb.btn-outline-info.disabled,.efb.btn-outline-info:disabled{color:#0dcaf0;background-color:transparent}.efb.btn-outline-warning{color:#ffc107;border-color:#ffc107}.efb.btn-outline-warning:hover{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-check:focus+.efb.btn-outline-warning,.efb.btn-outline-warning:focus{box-shadow:0 0 0 .25rem rgba(255,193,7,.5)}.efb.btn-check:active+.efb.btn-outline-warning,.efb.btn-check:checked+.efb.btn-outline-warning,.efb.btn-outline-warning.active,.efb.btn-outline-warning.efb.dropdown-toggle.show,.efb.btn-outline-warning:active{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-check:active+.efb.btn-outline-warning:focus,.efb.btn-check:checked+.efb.btn-outline-warning:focus,.efb.btn-outline-warning.active:focus,.efb.btn-outline-warning.efb.dropdown-toggle.show:focus,.efb.btn-outline-warning:active:focus{box-shadow:0 0 0 .25rem rgba(255,193,7,.5)}.efb.btn-outline-warning.disabled,.efb.btn-outline-warning:disabled{color:#ffc107;background-color:transparent}.efb.btn-outline-danger{color:#dc3545;border-color:#dc3545}.efb.btn-outline-danger:hover{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-check:focus+.efb.btn-outline-danger,.efb.btn-outline-danger:focus{box-shadow:0 0 0 .25rem rgba(220,53,69,.5)}.efb.btn-check:active+.efb.btn-outline-danger,.efb.btn-check:checked+.efb.btn-outline-danger,.efb.btn-outline-danger.active,.efb.btn-outline-danger.efb.dropdown-toggle.show,.efb.btn-outline-danger:active{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-check:active+.efb.btn-outline-danger:focus,.efb.btn-check:checked+.efb.btn-outline-danger:focus,.efb.btn-outline-danger.active:focus,.efb.btn-outline-danger.efb.dropdown-toggle.show:focus,.efb.btn-outline-danger:active:focus{box-shadow:0 0 0 .25rem rgba(220,53,69,.5)}.efb.btn-outline-danger.disabled,.efb.btn-outline-danger:disabled{color:#dc3545;background-color:transparent}.efb.btn-outline-light{color:#f8f9fa;border-color:#f8f9fa}.efb.btn-outline-light:hover{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-check:focus+.efb.btn-outline-light,.efb.btn-outline-light:focus{box-shadow:0 0 0 .25rem rgba(248,249,250,.5)}.efb.btn-check:active+.efb.btn-outline-light,.efb.btn-check:checked+.efb.btn-outline-light,.efb.btn-outline-light.active,.efb.btn-outline-light.efb.dropdown-toggle.show,.efb.btn-outline-light:active{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-check:active+.efb.btn-outline-light:focus,.efb.btn-check:checked+.efb.btn-outline-light:focus,.efb.btn-outline-light.active:focus,.efb.btn-outline-light.efb.dropdown-toggle.show:focus,.efb.btn-outline-light:active:focus{box-shadow:0 0 0 .25rem rgba(248,249,250,.5)}.efb.btn-outline-light.disabled,.efb.btn-outline-light:disabled{color:#f8f9fa;background-color:transparent}.efb.btn-outline-dark{color:#212529;border-color:#212529}.efb.btn-outline-dark:hover{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-check:focus+.efb.btn-outline-dark,.efb.btn-outline-dark:focus{box-shadow:0 0 0 .25rem rgba(33,37,41,.5)}.efb.btn-check:active+.efb.btn-outline-dark,.efb.btn-check:checked+.efb.btn-outline-dark,.efb.btn-outline-dark.active,.efb.btn-outline-dark.efb.dropdown-toggle.show,.efb.btn-outline-dark:active{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-check:active+.efb.btn-outline-dark:focus,.efb.btn-check:checked+.efb.btn-outline-dark:focus,.efb.btn-outline-dark.active:focus,.efb.btn-outline-dark.efb.dropdown-toggle.show:focus,.efb.btn-outline-dark:active:focus{box-shadow:0 0 0 .25rem rgba(33,37,41,.5)}.efb.btn-outline-dark.disabled,.efb.btn-outline-dark:disabled{color:#212529;background-color:transparent}.efb.btn-link{font-weight:400;color:#0d6efd;text-decoration:underline}.efb.btn-link:hover{color:#0a58ca}.efb.btn-link.disabled,.efb.btn-link:disabled{color:#6c757d}.efb.btn-group-lg>.efb.btn,.efb.btn-lg{padding:.5rem 1rem;font-size:1.25rem;border-radius:.3rem}.efb.btn-group-sm>.efb.btn,.efb.btn-sm{padding:.2rem .3rem;font-size:.875rem;border-radius:.2rem}.efb.fade{transition:opacity .15s linear}@media (prefers-reduced-motion:reduce){.efb.fade{transition:none}}.efb.fade:not(.show){opacity:0}.efb.collapse:not(.show){display:none}.efb.collapsing{height:0;overflow:hidden;transition:height .35s ease}@media (prefers-reduced-motion:reduce){.efb.collapsing{transition:none}}.efb.dropdown,.efb.dropend,.efb.dropstart,.efb.dropup{position:relative}.efb.dropdown-toggle{white-space:nowrap}.efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:'';border-top:.3em solid;border-right:.3em solid transparent;border-bottom:0;border-left:.3em solid transparent}.efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropdown-menu{position:absolute;z-index:1000;display:none;min-width:10rem;padding:.5rem 0;margin:0;font-size:1rem;color:#212529;text-align:left;list-style:none;background-color:#fff;background-clip:padding-box;border:1px solid rgba(0,0,0,.15);border-radius:.25rem}.efb.dropdown-menu[data-bs-popper]{top:100%;left:0;margin-top:.125rem}.efb.dropdown-menu-start{--bs-position:start}.efb.dropdown-menu-start[data-bs-popper]{right:auto;left:0}.efb.dropdown-menu-end{--bs-position:end}.efb.dropdown-menu-end[data-bs-popper]{right:0;left:auto}.efb.dropup .efb.dropdown-menu[data-bs-popper]{top:auto;bottom:100%;margin-top:0;margin-bottom:.125rem}.efb.dropup .efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:'';border-top:0;border-right:.3em solid transparent;border-bottom:.3em solid;border-left:.3em solid transparent}.efb.dropup .efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropend .efb.dropdown-menu[data-bs-popper]{top:0;right:auto;left:100%;margin-top:0;margin-left:.125rem}.efb.dropend .efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:'';border-top:.3em solid transparent;border-right:0;border-bottom:.3em solid transparent;border-left:.3em solid}.efb.dropend .efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropend .efb.dropdown-toggle::after{vertical-align:0}.efb.dropstart .efb.dropdown-menu[data-bs-popper]{top:0;right:100%;left:auto;margin-top:0;margin-right:.125rem}.efb.dropstart .efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:''}.efb.dropstart .efb.dropdown-toggle::after{display:none}.efb.dropstart .efb.dropdown-toggle::before{display:inline-block;margin-right:.255em;vertical-align:.255em;content:'';border-top:.3em solid transparent;border-right:.3em solid;border-bottom:.3em solid transparent}.efb.dropstart .efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropstart .efb.dropdown-toggle::before{vertical-align:0}.efb.dropdown-divider{height:0;margin:.5rem 0;overflow:hidden;border-top:1px solid rgba(0,0,0,.15)}.efb.dropdown-item{display:block;width:100%;padding:.25rem 1rem;clear:both;font-weight:400;color:#212529;text-align:inherit;text-decoration:none;white-space:nowrap;background-color:transparent;border:0}.efb.dropdown-item:focus,.efb.dropdown-item:hover{color:#1e2125;background-color:#e9ecef}.efb.dropdown-item.active,.efb.dropdown-item:active{color:#fff;text-decoration:none;background-color:#0d6efd}.efb.dropdown-item.disabled,.efb.dropdown-item:disabled{color:#adb5bd;pointer-events:none;background-color:transparent}.efb.dropdown-menu.show{display:block}.efb.dropdown-header{display:block;padding:.5rem 1rem;margin-bottom:0;font-size:.875rem;color:#6c757d;white-space:nowrap}.efb.dropdown-item-text{display:block;padding:.25rem 1rem;color:#212529}.efb.dropdown-menu-dark{color:#dee2e6;background-color:#343a40;border-color:rgba(0,0,0,.15)}.efb.dropdown-menu-dark .efb.dropdown-item{color:#dee2e6}.efb.dropdown-menu-dark .efb.dropdown-item:focus,.efb.dropdown-menu-dark .efb.dropdown-item:hover{color:#fff;background-color:rgba(255,255,255,.15)}.efb.dropdown-menu-dark .efb.dropdown-item.active,.efb.dropdown-menu-dark .efb.dropdown-item:active{color:#fff;background-color:#0d6efd}.efb.dropdown-menu-dark .efb.dropdown-item.disabled,.efb.dropdown-menu-dark .efb.dropdown-item:disabled{color:#adb5bd}.efb.dropdown-menu-dark .efb.dropdown-divider{border-color:rgba(0,0,0,.15)}.efb.dropdown-menu-dark .efb.dropdown-item-text{color:#dee2e6}.efb.dropdown-menu-dark .efb.dropdown-header{color:#adb5bd}.efb.btn-group{position:relative;display:inline-flex;vertical-align:middle}.efb.btn-group>.efb.btn{position:relative;flex:1 1 auto}.efb.btn-group>.efb.btn-check:checked+.efb.btn,.efb.btn-group>.efb.btn-check:focus+.efb.btn,.efb.btn-group>.efb.btn.active,.efb.btn-group>.efb.btn:active,.efb.btn-group>.efb.btn:focus,.efb.btn-group>.efb.btn:hover{z-index:1}.efb.btn-toolbar{display:flex;flex-wrap:wrap;justify-content:flex-start}.efb.btn-toolbar .efb.input-group{width:auto}.efb.btn-group>.efb.btn-group:not(:first-child),.efb.btn-group>.efb.btn:not(:first-child){margin-left:-1px}.efb.btn-group>.efb.btn-group:not(:last-child)>.efb.btn,.efb.btn-group>.efb.btn:not(:last-child):not(.efb.dropdown-toggle){border-top-right-radius:0;border-bottom-right-radius:0}.efb.btn-group>.efb.btn-group:not(:first-child)>.efb.btn,.efb.btn-group>.efb.btn:nth-child(n+3),.efb.btn-group>:not(.efb.btn-check)+.efb.btn{border-top-left-radius:0;border-bottom-left-radius:0}.efb.dropdown-toggle-split{padding-right:.5625rem;padding-left:.5625rem}.efb.dropdown-toggle-split::after,.efb.dropend .efb.dropdown-toggle-split::after,.efb.dropup .efb.dropdown-toggle-split::after{margin-left:0}.efb.dropstart .efb.dropdown-toggle-split::before{margin-right:0}.efb.btn-group-sm>.efb.btn+.efb.dropdown-toggle-split,.efb.btn-sm+.efb.dropdown-toggle-split{padding-right:.375rem;padding-left:.375rem}.efb.btn-group-lg>.efb.btn+.efb.dropdown-toggle-split,.efb.btn-lg+.efb.dropdown-toggle-split{padding-right:.75rem;padding-left:.75rem}.efb.nav{display:flex;flex-wrap:wrap;padding-left:0;margin-bottom:0;list-style:none}.efb.nav-link{display:block;padding:.5rem 1rem;color:#0d6efd;text-decoration:none;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.nav-link{transition:none}}.efb.nav-link:focus,.efb.nav-link:hover{color:#0a58ca}.efb.nav-link.disabled{color:#6c757d;pointer-events:none;cursor:default}.efb.nav-tabs{border-bottom:1px solid #dee2e6}.efb.nav-tabs .efb.nav-link{margin-bottom:-1px;background:0 0;border:1px solid transparent;border-top-left-radius:.25rem;border-top-right-radius:.25rem}.efb.nav-tabs .efb.nav-link:focus,.efb.nav-tabs .efb.nav-link:hover{border-color:#e9ecef #e9ecef #dee2e6;isolation:isolate}.efb.nav-tabs .efb.nav-link.disabled{color:#6c757d;background-color:transparent;border-color:transparent}.efb.nav-tabs .efb.nav-item.show .efb.nav-link,.efb.nav-tabs .efb.nav-link.active{color:#495057;background-color:#fff;border-color:#dee2e6 #dee2e6 #fff}.efb.nav-tabs .efb.dropdown-menu{margin-top:-1px;border-top-left-radius:0;border-top-right-radius:0}.efb.nav-pills .efb.nav-link{background:0 0;border:0;border-radius:.25rem}.efb.nav-pills .efb.nav-link.active,.efb.nav-pills .show>.efb.nav-link{color:#fff;background-color:#0d6efd}.efb.nav-fill .efb.nav-item,.efb.nav-fill>.efb.nav-link{flex:1 1 auto;text-align:center}.efb.nav-justified .efb.nav-item,.efb.nav-justified>.efb.nav-link{flex-basis:0;flex-grow:1;text-align:center}.efb.nav-fill .efb.nav-item .efb.nav-link,.efb.nav-justified .efb.nav-item .efb.nav-link{width:100%}.efb.tab-content>.tab-pane{display:none}.efb.tab-content>.active{display:block}.efb.navbar{position:relative;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;padding-top:.5rem;padding-bottom:.5rem}.efb.navbar>.efb.container,.efb.navbar>.efb.container-fluid,.efb.navbar>.efb.container-lg,.efb.navbar>.efb.container-md,.efb.navbar>.efb.container-sm,.efb.navbar>.efb.container-xl,.efb.navbar>.efb.container-xxl{display:flex;flex-wrap:inherit;align-items:center;justify-content:space-between}.efb.navbar-brand{padding-top:.3125rem;padding-bottom:.3125rem;margin-right:1rem;font-size:1.25rem;text-decoration:none;white-space:nowrap}.efb.navbar-nav{display:flex;flex-direction:column;padding-left:0;margin-bottom:0;list-style:none}.efb.navbar-nav .efb.nav-link{padding-right:0;padding-left:0}.efb.navbar-nav .efb.dropdown-menu{position:static}.efb.navbar-text{padding-top:.5rem;padding-bottom:.5rem}.efb.navbar-collapse{flex-basis:100%;flex-grow:1;align-items:center}.efb.navbar-toggler{padding:.25rem .75rem;font-size:1.25rem;line-height:1;background-color:transparent;border:1px solid transparent;border-radius:.25rem;transition:box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.navbar-toggler{transition:none}}.efb.navbar-toggler:hover{text-decoration:none}.efb.navbar-toggler:focus{text-decoration:none;outline:0;box-shadow:0 0 0 .25rem}.efb.navbar-toggler-icon{display:inline-block;width:1.5em;height:1.5em;vertical-align:middle;background-repeat:no-repeat;background-position:center;background-size:100%}.efb.navbar-nav-scroll{max-height:var(--bs-scroll-height,75vh);overflow-y:auto}@media (min-width:992px){.efb.navbar-expand-lg{flex-wrap:nowrap;justify-content:flex-start}.efb.navbar-expand-lg .efb.navbar-nav{flex-direction:row}.efb.navbar-expand-lg .efb.navbar-nav .efb.dropdown-menu{position:absolute}.efb.navbar-expand-lg .efb.navbar-nav .efb.nav-link{padding-right:.5rem;padding-left:.5rem}.efb.navbar-expand-lg .efb.navbar-nav-scroll{overflow:visible}.efb.navbar-expand-lg .efb.navbar-collapse{display:flex!important;flex-basis:auto}.efb.navbar-expand-lg .efb.navbar-toggler{display:none}}@media (min-width:1400px){.efb.card-img{flex-wrap:nowrap;justify-content:flex-start}.efb.card-img .efb.navbar-nav{flex-direction:row}.efb.card-img .efb.navbar-nav .efb.dropdown-menu{position:absolute}.efb.card-img .efb.navbar-nav .efb.nav-link{padding-right:.5rem;padding-left:.5rem}.efb.card-img .efb.navbar-nav-scroll{overflow:visible}.efb.card-img .efb.navbar-collapse{display:flex!important;flex-basis:auto}.efb.card-img .efb.navbar-toggler{display:none}}.efb.navbar-expand{flex-wrap:nowrap;justify-content:flex-start}.efb.navbar-expand .efb.navbar-nav{flex-direction:row}.efb.navbar-expand .efb.navbar-nav .efb.dropdown-menu{position:absolute}.efb.navbar-expand .efb.navbar-nav .efb.nav-link{padding-right:.5rem;padding-left:.5rem}.efb.navbar-expand .efb.navbar-nav-scroll{overflow:visible}.efb.navbar-expand .efb.navbar-collapse{display:flex!important;flex-basis:auto}.efb.navbar-expand .efb.navbar-toggler{display:none}.efb.navbar-light .efb.navbar-brand{color:rgba(0,0,0,.9)}.efb.navbar-light .efb.navbar-brand:focus,.efb.navbar-light .efb.navbar-brand:hover{color:rgba(0,0,0,.9)}.efb.navbar-light .efb.navbar-nav .efb.nav-link{color:rgba(0,0,0,.55)}.efb.navbar-light .efb.navbar-nav .efb.nav-link:focus,.efb.navbar-light .efb.navbar-nav .efb.nav-link:hover{color:rgba(0,0,0,.7)}.efb.navbar-light .efb.navbar-nav .efb.nav-link.disabled{color:rgba(0,0,0,.3)}.efb.navbar-light .efb.navbar-nav .efb.nav-link.active,.efb.navbar-light .efb.navbar-nav .show>.efb.nav-link{color:rgba(0,0,0,.9)}.efb.navbar-light .efb.navbar-toggler{color:rgba(0,0,0,.55);border-color:rgba(0,0,0,.1)}.efb.navbar-light .efb.navbar-toggler-icon{background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba%280,0,0,.55%29' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e')}.efb.navbar-light .efb.navbar-text{color:rgba(0,0,0,.55)}.efb.navbar-light .efb.navbar-text a,.efb.navbar-light .efb.navbar-text a:focus,.efb.navbar-light .efb.navbar-text a:hover{color:rgba(0,0,0,.9)}.efb.navbar-dark .efb.navbar-brand{color:#fff}.efb.navbar-dark .efb.navbar-brand:focus,.efb.navbar-dark .efb.navbar-brand:hover{color:#fff}.efb.navbar-dark .efb.navbar-nav .efb.nav-link{color:rgba(255,255,255,.55)}.efb.navbar-dark .efb.navbar-nav .efb.nav-link:focus,.efb.navbar-dark .efb.navbar-nav .efb.nav-link:hover{color:rgba(255,255,255,.75)}.efb.navbar-dark .efb.navbar-nav .efb.nav-link.disabled{color:rgba(255,255,255,.25)}.efb.navbar-dark .efb.navbar-nav .efb.nav-link.active,.efb.navbar-dark .efb.navbar-nav .show>.efb.nav-link{color:#fff}.efb.navbar-dark .efb.navbar-toggler{color:rgba(255,255,255,.55);border-color:rgba(255,255,255,.1)}.efb.navbar-dark .efb.navbar-toggler-icon{background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='rgba%28255,255,255,.55%29' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e')}.efb.navbar-dark .efb.navbar-text{color:rgba(255,255,255,.55)}.efb.navbar-dark .efb.navbar-text a,.efb.navbar-dark .efb.navbar-text a:focus,.efb.navbar-dark .efb.navbar-text a:hover{color:#fff}.efb.card{position:relative;display:flex;flex-direction:column;min-width:0;word-wrap:break-word;background-color:#fff;background-clip:border-box;border:1px solid rgba(0,0,0,.125);border-radius:.25rem}.efb.card>hr{margin-right:0;margin-left:0}.efb.card>.efb.list-group{border-top:inherit;border-bottom:inherit}.efb.card>.efb.list-group:first-child{border-top-width:0;border-top-left-radius:calc(.25rem - 1px);border-top-right-radius:calc(.25rem - 1px)}.card>.efb.list-group:last-child{border-bottom-width:0;border-bottom-right-radius:calc(.25rem - 1px);border-bottom-left-radius:calc(.25rem - 1px)}.efb.card>.efb.card-header+.efb.list-group,.efb.card>.efb.list-group+.efb.card-footer{border-top:0}.efb.card-body{flex:1 1 auto;padding:1rem 1rem}.efb.card-title{margin-bottom:.5rem}.efb.card-text:last-child{margin-bottom:0}.efb.card-header{padding:.5rem 1rem;margin-bottom:0;background-color:rgba(0,0,0,.03);border-bottom:1px solid rgba(0,0,0,.125)}.efb.card-header:first-child{border-radius:calc(.25rem - 1px) calc(.25rem - 1px) 0 0}.efb.card-footer{padding:.5rem 1rem;background-color:rgba(0,0,0,.03);border-top:1px solid rgba(0,0,0,.125)}.efb.card-footer:last-child{border-radius:0 0 calc(.25rem - 1px) calc(.25rem - 1px)}.efb.card-header-tabs{margin-right:-.5rem;margin-bottom:-.5rem;margin-left:-.5rem;border-bottom:0}.efb.card-header-pills{margin-right:-.5rem;margin-left:-.5rem}.efb.card-img-overlay{position:absolute;top:0;right:0;bottom:0;left:0;padding:1rem;border-radius:calc(.25rem - 1px)}.efb.card-img,.efb.card-img-bottom,.efb.card-img-top{width:100%}.efb.card-img,.efb.card-img-top{border-top-left-radius:calc(.25rem - 1px);border-top-right-radius:calc(.25rem - 1px)}.efb.card-img,.efb.card-img-bottom{border-bottom-right-radius:calc(.25rem - 1px);border-bottom-left-radius:calc(.25rem - 1px)}.efb.card-group>.card{margin-bottom:.75rem}@media (min-width:576px){.efb.card-group{display:flex;flex-flow:row wrap}.efb.card-group>.card{flex:1 0 0%;margin-bottom:0}.efb.card-group>.card+.card{margin-left:0;border-left:0}.efb.card-group>.card:not(:last-child){border-top-right-radius:0;border-bottom-right-radius:0}.efb.card-group>.card:not(:last-child) .efb.card-header,.efb.card-group>.card:not(:last-child) .efb.card-img-top{border-top-right-radius:0}.efb.card-group>.card:not(:last-child) .efb.card-footer,.efb.card-group>.card:not(:last-child) .efb.card-img-bottom{border-bottom-right-radius:0}.efb.card-group>.card:not(:first-child){border-top-left-radius:0;border-bottom-left-radius:0}.efb.card-group>.card:not(:first-child) .efb.card-header,.efb.card-group>.card:not(:first-child) .efb.card-img-top{border-top-left-radius:0}.efb.card-group>.card:not(:first-child) .efb.card-footer,.efb.card-group>.card:not(:first-child) .efb.card-img-bottom{border-bottom-left-radius:0}}.efb.page-link{position:relative;display:block;color:#0d6efd;text-decoration:none;background-color:#fff;border:1px solid #dee2e6;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.page-link{transition:none}}.efb.page-link:hover{z-index:2;color:#0a58ca;background-color:#e9ecef;border-color:#dee2e6}.efb.page-link:focus{z-index:3;color:#0a58ca;background-color:#e9ecef;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.page-item:not(:first-child) .efb.page-link{margin-left:-1px}.efb.page-item.active .efb.page-link{z-index:3;color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.page-item.disabled .efb.page-link{color:#6c757d;pointer-events:none;background-color:#fff;border-color:#dee2e6}.efb.page-link{padding:.375rem .75rem}.efb.page-item:first-child .efb.page-link{border-top-left-radius:.25rem;border-bottom-left-radius:.25rem}.efb.page-item:last-child .efb.page-link{border-top-right-radius:.25rem;border-bottom-right-radius:.25rem}.efb.pagination-lg .efb.page-link{padding:.75rem 1.5rem;font-size:1.25rem}.efb.pagination-lg .efb.page-item:first-child .efb.page-link{border-top-left-radius:.3rem;border-bottom-left-radius:.3rem}.efb.pagination-lg .efb.page-item:last-child .efb.page-link{border-top-right-radius:.3rem;border-bottom-right-radius:.3rem}.efb.pagination-sm .efb.page-link{padding:.25rem .5rem;font-size:.875rem}.efb.pagination-sm .efb.page-item:first-child .efb.page-link{border-top-left-radius:.2rem;border-bottom-left-radius:.2rem}.pagination-sm .efb.page-item:last-child .efb.page-link{border-top-right-radius:.2rem;border-bottom-right-radius:.2rem}.efb.badge{display:inline-block;padding:.35em .65em;font-size:.75em;font-weight:700;line-height:1;color:#fff;text-align:center;white-space:nowrap;vertical-align:baseline;border-radius:.25rem}.efb.badge:empty{display:none}.efb.btn .efb.badge{position:relative;top:-1px}.efb.alert{position:relative;padding:1rem 1rem;margin-bottom:1rem;border:1px solid transparent;border-radius:.25rem}.efb.alert-heading{color:inherit}.efb.alert-link{font-weight:700}.efb.alert-dismissible{padding-right:3rem}.efb.alert-dismissible .efb.btn-close{position:absolute;top:0;right:0;z-index:2;padding:1.25rem 1rem}.efb.alert-primary{color:#084298;background-color:#cfe2ff;border-color:#b6d4fe}.efb.alert-primary .efb.alert-link{color:#06357a}.efb.alert-secondary{color:#41464b;background-color:#e2e3e5;border-color:#d3d6d8}.efb.alert-secondary .efb.alert-link{color:#34383c}.efb.alert-success{color:#0f5132;background-color:#d1e7dd;border-color:#badbcc}.efb.alert-success .efb.alert-link{color:#0c4128}.efb.alert-info{color:#055160;background-color:#cff4fc;border-color:#b6effb}.efb.alert-info .efb.alert-link{color:#04414d}.efb.alert-warning{color:#664d03;background-color:#fff3cd;border-color:#ffecb5}.efb.alert-warning .efb.alert-link{color:#523e02}.efb.alert-danger{color:#842029;background-color:#f8d7da;border-color:#f5c2c7}.efb.alert-danger .efb.alert-link{color:#6a1a21}.efb.alert-light{color:#636464;background-color:#fefefe;border-color:#fdfdfe}.efb.alert-light .efb.alert-link{color:#4f5050}.efb.alert-dark{color:#141619;background-color:#d3d3d4;border-color:#bcbebf}.efb.alert-dark .efb.alert-link{color:#101214}@-webkit-keyframes progress-bar-stripes{0%{background-position-x:1rem}}@keyframes progress-bar-stripes{0%{background-position-x:1rem}}.efb.progress{display:flex;height:1rem;overflow:hidden;font-size:.75rem;background-color:#e9ecef;border-radius:.25rem}.efb.progress-bar{display:flex;flex-direction:column;justify-content:center;overflow:hidden;color:#fff;text-align:center;white-space:nowrap;background-color:#0d6efd;transition:width .6s ease}@media (prefers-reduced-motion:reduce){.efb.progress-bar{transition:none}}.efb.progress-bar-striped{background-image:linear-gradient(45deg,rgba(255,255,255,.15) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.15) 50%,rgba(255,255,255,.15) 75%,transparent 75%,transparent)!important;background-size:1rem 1rem}.efb.progress-bar-animated{-webkit-animation:1s linear infinite progress-bar-stripes;animation:1s linear infinite progress-bar-stripes}@media (prefers-reduced-motion:reduce){.efb.progress-bar-animated{-webkit-animation:none;animation:none}}.efb.list-group{display:flex;flex-direction:column;padding-left:0;margin-bottom:0;border-radius:.25rem}.efb.list-group-numbered{list-style-type:none;counter-reset:section}.efb.list-group-numbered>li::before{content:counters(section,'.') '. ';counter-increment:section}.efb.list-group-item-action{width:100%;color:#495057;text-align:inherit}.efb.list-group-item-action:focus,.efb.list-group-item-action:hover{z-index:1;color:#495057;text-decoration:none;background-color:#f8f9fa}.efb.list-group-item-action:active{color:#212529;background-color:#e9ecef}.efb.list-group-item{position:relative;display:block;padding:.5rem 1rem;color:#212529;text-decoration:none;background-color:#fff;border:1px solid rgba(0,0,0,.125)}.efb.list-group-item:first-child{border-top-left-radius:inherit;border-top-right-radius:inherit}.efb.list-group-item:last-child{border-bottom-right-radius:inherit;border-bottom-left-radius:inherit}.efb.list-group-item.disabled,.efb.list-group-item:disabled{color:#6c757d;pointer-events:none;background-color:#fff}.efb.list-group-item.active{z-index:2;color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.list-group-item+.efb.list-group-item{border-top-width:0}.efb.list-group-item+.efb.list-group-item.active{margin-top:-1px;border-top-width:1px}.efb.list-group-horizontal{flex-direction:row}.efb.list-group-horizontal>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}@media (min-width:576px){.efb.list-group-horizontal-sm{flex-direction:row}.efb.list-group-horizontal-sm>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-sm>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-sm>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-sm>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-sm>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:768px){.efb.list-group-horizontal-md{flex-direction:row}.efb.list-group-horizontal-md>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-md>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-md>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-md>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-md>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:992px){.efb.list-group-horizontal-lg{flex-direction:row}.efb.list-group-horizontal-lg>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-lg>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-lg>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-lg>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-lg>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:1200px){.efb.list-group-horizontal-xl{flex-direction:row}.efb.list-group-horizontal-xl>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-xl>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-xl>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-xl>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-xl>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:1400px){.efb.list-group-horizontal-xxl{flex-direction:row}.efb.list-group-horizontal-xxl>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-xxl>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-xxl>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-xxl>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-xxl>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}.efb.list-group-flush{border-radius:0}.efb.list-group-flush>.efb.list-group-item{border-width:0 0 1px}.efb.list-group-flush>.efb.list-group-item:last-child{border-bottom-width:0}.efb.list-group-item-primary{color:#084298;background-color:#cfe2ff}.efb.list-group-item-primary.efb.list-group-item-action:focus,.efb.list-group-item-primary.efb.list-group-item-action:hover{color:#084298;background-color:#bacbe6}.efb.list-group-item-primary.efb.list-group-item-action.active{color:#fff;background-color:#084298;border-color:#084298}.efb.list-group-item-secondary{color:#41464b;background-color:#e2e3e5}.efb.list-group-item-secondary.efb.list-group-item-action:focus,.efb.list-group-item-secondary.efb.list-group-item-action:hover{color:#41464b;background-color:#cbccce}.efb.list-group-item-secondary.efb.list-group-item-action.active{color:#fff;background-color:#41464b;border-color:#41464b}.efb.list-group-item-success{color:#0f5132;background-color:#d1e7dd}.efb.list-group-item-success.efb.list-group-item-action:focus,.efb.list-group-item-success.efb.list-group-item-action:hover{color:#0f5132;background-color:#bcd0c7}.efb.list-group-item-success.efb.list-group-item-action.active{color:#fff;background-color:#0f5132;border-color:#0f5132}.efb.list-group-item-info{color:#055160;background-color:#cff4fc}.efb.list-group-item-info.efb.list-group-item-action:focus,.efb.list-group-item-info.efb.list-group-item-action:hover{color:#055160;background-color:#badce3}.efb.list-group-item-info.efb.list-group-item-action.active{color:#fff;background-color:#055160;border-color:#055160}.efb.list-group-item-warning{color:#664d03;background-color:#fff3cd}.efb.list-group-item-warning.efb.list-group-item-action:focus,.efb.list-group-item-warning.efb.list-group-item-action:hover{color:#664d03;background-color:#e6dbb9}.efb.list-group-item-warning.efb.list-group-item-action.active{color:#fff;background-color:#664d03;border-color:#664d03}.efb.list-group-item-danger{color:#842029;background-color:#f8d7da}.efb.list-group-item-danger.efb.list-group-item-action:focus,.efb.list-group-item-danger.efb.list-group-item-action:hover{color:#842029;background-color:#dfc2c4}.efb.list-group-item-danger.efb.list-group-item-action.active{color:#fff;background-color:#842029;border-color:#842029}.efb.list-group-item-light{color:#636464;background-color:#fefefe}.efb.list-group-item-light.efb.list-group-item-action:focus,.efb.list-group-item-light.efb.list-group-item-action:hover{color:#636464;background-color:#e5e5e5}.efb.list-group-item-light.efb.list-group-item-action.active{color:#fff;background-color:#636464;border-color:#636464}.efb.list-group-item-dark{color:#141619;background-color:#d3d3d4}.efb.list-group-item-dark.efb.list-group-item-action:focus,.efb.list-group-item-dark.efb.list-group-item-action:hover{color:#141619;background-color:#bebebf}.efb.list-group-item-dark.efb.list-group-item-action.active{color:#fff;background-color:#141619;border-color:#141619}.efb.btn-close{box-sizing:content-box;width:1em;height:1em;padding:.25em .25em;color:#000;background:transparent url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23000'%3e%3cpath d='M.293.293a1 1 0 011.414 0L8 6.586 14.293.293a1 1 0 111.414 1.414L9.414 8l6.293 6.293a1 1 0 01-1.414 1.414L8 9.414l-6.293 6.293a1 1 0 01-1.414-1.414L6.586 8 .293 1.707a1 1 0 010-1.414z'/%3e%3c/svg%3e') center/1em auto no-repeat;border:0;border-radius:.25rem;opacity:.5}.efb.btn-close:hover{color:#000;text-decoration:none;opacity:.75}.efb.btn-close:focus{outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25);opacity:1}.efb.btn-close.disabled,.efb.btn-close:disabled{pointer-events:none;-webkit-user-select:none;-moz-user-select:none;user-select:none;opacity:.25}.efb.btn-close-white{filter:invert(1) grayscale(100%) brightness(200%)}.efb.modal{position:fixed;top:0;left:0;z-index:1060;display:none;width:100%;height:100%;overflow-x:hidden;overflow-y:auto;outline:0}.efb.modal-dialog{position:relative;width:auto;margin:.5rem;pointer-events:none}.efb.modal.efb.fade .efb.modal-dialog{transition:transform .3s ease-out;transform:translate(0,-50px)}@media (prefers-reduced-motion:reduce){.efb.modal.efb.fade .efb.modal-dialog{transition:none}}.efb.modal.show .modal-dialog{transform:none}.efb.modal.modal-static .efb.modal-dialog{transform:scale(1.02)}.efb.modal-dialog-scrollable{height:calc(100% - 1rem)}.efb.modal-dialog-scrollable .efb.modal-content{max-height:100%;overflow:hidden}.efb.modal-dialog-scrollable .efb.modal-body{overflow-y:auto}.efb.modal-dialog-centered{display:flex;align-items:center;min-height:calc(100% - 1rem)}.efb.modal-content{position:relative;display:flex;flex-direction:column;width:100%;pointer-events:auto;background-color:#fff;background-clip:padding-box;border:1px solid rgba(0,0,0,.2);border-radius:.3rem;outline:0}.efb.modal-backdrop{position:fixed;top:0;left:0;z-index:1040;width:100vw;height:100vh;background-color:#000}.efb.modal-backdrop.efb.fade{opacity:0}.efb.modal-backdrop.show{opacity:.5}.efb.modal-header{display:flex;flex-shrink:0;align-items:center;justify-content:space-between;padding:1rem 1rem;border-bottom:1px solid #dee2e6;border-top-left-radius:calc(.3rem - 1px);border-top-right-radius:calc(.3rem - 1px)}.efb.modal-header .efb.btn-close{padding:.5rem .5rem;margin:-.5rem -.5rem -.5rem auto}.efb.modal-title{margin-bottom:0;line-height:1.5}.efb.modal-body{position:relative;flex:1 1 auto;padding:1rem}.efb.modal-footer{display:flex;flex-wrap:wrap;flex-shrink:0;align-items:center;justify-content:flex-end;padding:.75rem;border-top:1px solid #dee2e6;border-bottom-right-radius:calc(.3rem - 1px);border-bottom-left-radius:calc(.3rem - 1px)}.efb.modal-footer>*{margin:.25rem}@media (min-width:576px){.efb.modal-dialog{max-width:500px;margin:1.75rem auto}.efb.modal-dialog-scrollable{height:calc(100% - 3.5rem)}.efb.modal-dialog-centered{min-height:calc(100% - 3.5rem)}.efb.modal-sm{max-width:300px}}.efb.modal-content{height:100%;border:0;border-radius:0}.efb.modal-header{border-radius:0}.efb.modal-body{overflow-y:auto}.efb.modal-footer{border-radius:0}.efb.tooltip{position:absolute;z-index:1080;display:block;margin:0;font-family:inherit;font-style:normal;font-weight:400;line-height:1.5;text-align:left;text-align:start;text-decoration:none;text-shadow:none;text-transform:none;letter-spacing:normal;word-break:normal;word-spacing:normal;white-space:normal;line-break:auto;font-size:.875rem;word-wrap:break-word;opacity:0}.efb.tooltip.show{opacity:.9}.efb.tooltip .efb.tooltip-arrow{position:absolute;display:block;width:.8rem;height:.4rem}.efb.tooltip .efb.tooltip-arrow::before{position:absolute;content:'';border-color:transparent;border-style:solid}.efb.bs-tooltip-auto[data-popper-placement^=top],.efb.bs-tooltip-top{padding:.4rem 0}.efb.bs-tooltip-auto[data-popper-placement^=top] .efb.tooltip-arrow,.efb.bs-tooltip-top .efb.tooltip-arrow{bottom:0}.efb.bs-tooltip-auto[data-popper-placement^=top] .efb.tooltip-arrow::before,.efb.bs-tooltip-top .efb.tooltip-arrow::before{top:-1px;border-width:.4rem .4rem 0;border-top-color:#000}.efb.bs-tooltip-auto[data-popper-placement^=right],.efb.bs-tooltip-end{padding:0 .4rem}.efb.bs-tooltip-auto[data-popper-placement^=right] .efb.tooltip-arrow,.efb.bs-tooltip-end .efb.tooltip-arrow{left:0;width:.4rem;height:.8rem}.efb.bs-tooltip-auto[data-popper-placement^=right] .efb.tooltip-arrow::before,.efb.bs-tooltip-end .efb.tooltip-arrow::before{right:-1px;border-width:.4rem .4rem .4rem 0;border-right-color:#000}.efb.bs-tooltip-auto[data-popper-placement^=bottom],.efb.bs-tooltip-bottom{padding:.4rem 0}.efb.bs-tooltip-auto[data-popper-placement^=bottom] .efb.tooltip-arrow,.efb.bs-tooltip-bottom .efb.tooltip-arrow{top:0}.efb.bs-tooltip-auto[data-popper-placement^=bottom] .efb.tooltip-arrow::before,.efb.bs-tooltip-bottom .efb.tooltip-arrow::before{bottom:-1px;border-width:0 .4rem .4rem;border-bottom-color:#000}.efb.bs-tooltip-auto[data-popper-placement^=left],.efb.bs-tooltip-start{padding:0 .4rem}.efb.bs-tooltip-auto[data-popper-placement^=left] .efb.tooltip-arrow,.efb.bs-tooltip-start .efb.tooltip-arrow{right:0;width:.4rem;height:.8rem}.efb.bs-tooltip-auto[data-popper-placement^=left] .efb.tooltip-arrow::before,.efb.bs-tooltip-start .efb.tooltip-arrow::before{left:-1px;border-width:.4rem 0 .4rem .4rem;border-left-color:#000}.efb.tooltip-inner{max-width:200px;padding:.25rem .5rem;color:#fff;text-align:center;background-color:#000;border-radius:.25rem}.efb.popover{position:absolute;top:0;left:0;z-index:1070;display:block;max-width:276px;font-family:inherit;font-style:normal;font-weight:400;line-height:1.5;text-align:left;text-align:start;text-decoration:none;text-shadow:none;text-transform:none;letter-spacing:normal;word-break:normal;word-spacing:normal;white-space:normal;line-break:auto;font-size:.875rem;word-wrap:break-word;background-color:#fff;background-clip:padding-box;border:1px solid rgba(0,0,0,.2);border-radius:.3rem}.efb.popover .efb.popover-arrow{position:absolute;display:block;width:1rem;height:.5rem}.efb.popover .efb.popover-arrow::after,.efb.popover .efb.popover-arrow::before{position:absolute;display:block;content:'';border-color:transparent;border-style:solid}.efb.bs-popover-auto[data-popper-placement^=top]>.efb.popover-arrow,.efb.bs-popover-top>.efb.popover-arrow{bottom:calc(-.5rem - 1px)}.efb.bs-popover-auto[data-popper-placement^=top]>.efb.popover-arrow::before,.efb.bs-popover-top>.efb.popover-arrow::before{bottom:0;border-width:.5rem .5rem 0;border-top-color:rgba(0,0,0,.25)}.efb.bs-popover-auto[data-popper-placement^=top]>.efb.popover-arrow::after,.efb.bs-popover-top>.efb.popover-arrow::after{bottom:1px;border-width:.5rem .5rem 0;border-top-color:#fff}.efb.bs-popover-auto[data-popper-placement^=right]>.efb.popover-arrow,.efb.bs-popover-end>.efb.popover-arrow{left:calc(-.5rem - 1px);width:.5rem;height:1rem}.efb.bs-popover-auto[data-popper-placement^=right]>.efb.popover-arrow::before,.efb.bs-popover-end>.efb.popover-arrow::before{left:0;border-width:.5rem .5rem .5rem 0;border-right-color:rgba(0,0,0,.25)}.efb.bs-popover-auto[data-popper-placement^=right]>.efb.popover-arrow::after,.efb.bs-popover-end>.efb.popover-arrow::after{left:1px;border-width:.5rem .5rem .5rem 0;border-right-color:#fff}.efb.bs-popover-auto[data-popper-placement^=bottom]>.efb.popover-arrow,.efb.bs-popover-bottom>.efb.popover-arrow{top:calc(-.5rem - 1px)}.efb.bs-popover-auto[data-popper-placement^=bottom]>.efb.popover-arrow::before,.efb.bs-popover-bottom>.efb.popover-arrow::before{top:0;border-width:0 .5rem .5rem .5rem;border-bottom-color:rgba(0,0,0,.25)}.efb.bs-popover-auto[data-popper-placement^=bottom]>.efb.popover-arrow::after,.efb.bs-popover-bottom>.efb.popover-arrow::after{top:1px;border-width:0 .5rem .5rem .5rem;border-bottom-color:#fff}.efb.bs-popover-auto[data-popper-placement^=bottom] .efb.popover-header::before,.efb.bs-popover-bottom .efb.popover-header::before{position:absolute;top:0;left:50%;display:block;width:1rem;margin-left:-.5rem;content:'';border-bottom:1px solid #f0f0f0}.efb.bs-popover-auto[data-popper-placement^=left]>.efb.popover-arrow,.efb.bs-popover-start>.efb.popover-arrow{right:calc(-.5rem - 1px);width:.5rem;height:1rem}.efb.bs-popover-auto[data-popper-placement^=left]>.efb.popover-arrow::before,.efb.bs-popover-start>.efb.popover-arrow::before{right:0;border-width:.5rem 0 .5rem .5rem;border-left-color:rgba(0,0,0,.25)}.efb.bs-popover-auto[data-popper-placement^=left]>.efb.popover-arrow::after,.efb.bs-popover-start>.efb.popover-arrow::after{right:1px;border-width:.5rem 0 .5rem .5rem;border-left-color:#fff}.efb.popover-header{padding:.5rem 1rem;margin-bottom:0;font-size:1rem;background-color:#f0f0f0;border-bottom:1px solid #d8d8d8;border-top-left-radius:calc(.3rem - 1px);border-top-right-radius:calc(.3rem - 1px)}.efb.popover-header:empty{display:none}.efb.popover-body{padding:1rem 1rem;color:#212529}.efb.carousel{position:relative}.efb.carousel.pointer-event{touch-action:pan-y}.efb.carousel-inner{position:relative;width:100%;overflow:hidden}.efb.carousel-inner::after{display:block;clear:both;content:''}.efb.carousel-item{position:relative;display:none;float:left;width:100%;margin-right:-100%;-webkit-backface-visibility:hidden;backface-visibility:hidden;transition:transform .6s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.carousel-item{transition:none}}.efb.carousel-item-next,.efb.carousel-item-prev,.efb.carousel-item.active{display:block}.active.efb.carousel-item-end,.efb.carousel-item-next:not(.efb.carousel-item-start){transform:translateX(100%)}.active.efb.carousel-item-start,.efb.carousel-item-prev:not(.efb.carousel-item-end){transform:translateX(-100%)}.efb.carousel-fade .efb.carousel-item{opacity:0;transition-property:opacity;transform:none}.efb.carousel-fade .efb.carousel-item-next.efb.carousel-item-start,.efb.carousel-fade .efb.carousel-item-prev.efb.carousel-item-end,.efb.carousel-fade .efb.carousel-item.active{z-index:1;opacity:1}.efb.carousel-fade .active.efb.carousel-item-end,.efb.carousel-fade .active.efb.carousel-item-start{z-index:0;opacity:0;transition:opacity 0s .6s}@media (prefers-reduced-motion:reduce){.efb.carousel-fade .active.efb.carousel-item-end,.efb.carousel-fade .active.efb.carousel-item-start{transition:none}}.efb.carousel-control-next,.efb.carousel-control-prev{position:absolute;top:0;bottom:0;z-index:1;display:flex;align-items:center;justify-content:center;width:15%;padding:0;color:#fff;text-align:center;background:0 0;border:0;opacity:.5;transition:opacity .15s ease}@media (prefers-reduced-motion:reduce){.efb.carousel-control-next,.efb.carousel-control-prev{transition:none}}.efb.carousel-control-next:focus,.efb.carousel-control-next:hover,.efb.carousel-control-prev:focus,.efb.carousel-control-prev:hover{color:#fff;text-decoration:none;outline:0;opacity:.9}.efb.carousel-control-prev{left:0}.efb.carousel-control-next{right:0}.efb.carousel-control-next-icon,.efb.carousel-control-prev-icon{display:inline-block;width:2rem;height:2rem;background-repeat:no-repeat;background-position:50%;background-size:100% 100%}.efb.carousel-control-prev-icon{background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23fff'%3e%3cpath d='M11.354 1.646a.5.5 0 0 1 0 .708L5.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0z'/%3e%3c/svg%3e')}.efb.carousel-control-next-icon{background-image:url('data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='%23fff'%3e%3cpath d='M4.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L10.293 8 4.646 2.354a.5.5 0 0 1 0-.708z'/%3e%3c/svg%3e')}.efb.carousel-indicators{position:absolute;right:0;bottom:0;left:0;z-index:2;display:flex;justify-content:center;padding:0;margin-right:15%;margin-bottom:1rem;margin-left:15%;list-style:none}.efb.carousel-indicators [data-bs-target]{box-sizing:content-box;flex:0 1 auto;width:30px;height:3px;padding:0;margin-right:3px;margin-left:3px;text-indent:-999px;cursor:pointer;background-color:#fff;background-clip:padding-box;border:0;border-top:10px solid transparent;border-bottom:10px solid transparent;opacity:.5;transition:opacity .6s ease}@media (prefers-reduced-motion:reduce){.efb.carousel-indicators [data-bs-target]{transition:none}}.efb.carousel-indicators .active{opacity:1}.efb.carousel-caption{position:absolute;right:15%;bottom:1.25rem;left:15%;padding-top:1.25rem;padding-bottom:1.25rem;color:#fff;text-align:center}.efb.carousel-dark .efb.carousel-control-next-icon,.efb.carousel-dark .efb.carousel-control-prev-icon{filter:invert(1) grayscale(100)}.efb.carousel-dark .efb.carousel-indicators [data-bs-target]{background-color:#000}.efb.carousel-dark .efb.carousel-caption{color:#000}@-webkit-keyframes spinner-border{to{transform:rotate(360deg)}}@keyframes spinner-border{to{transform:rotate(360deg)}}.efb.spinner-border{display:inline-block;width:2rem;height:2rem;vertical-align:-.125em;border:.25em solid currentColor;border-right-color:transparent;border-radius:50%;-webkit-animation:.75s linear infinite spinner-border;animation:.75s linear infinite spinner-border}.efb.spinner-border-sm{width:1rem;height:1rem;border-width:.2em}@-webkit-keyframes spinner-grow{0%{transform:scale(0)}50%{opacity:1;transform:none}}@keyframes spinner-grow{0%{transform:scale(0)}50%{opacity:1;transform:none}}.efb.spinner-grow{display:inline-block;width:2rem;height:2rem;vertical-align:-.125em;background-color:currentColor;border-radius:50%;opacity:0;-webkit-animation:.75s linear infinite spinner-grow;animation:.75s linear infinite spinner-grow}.efb.spinner-grow-sm{width:1rem;height:1rem}@media (prefers-reduced-motion:reduce){.efb.spinner-border,.efb.spinner-grow{-webkit-animation-duration:1.5s;animation-duration:1.5s}}.efb.offcanvas{position:fixed;bottom:0;z-index:1050;display:flex;flex-direction:column;max-width:100%;visibility:hidden;background-color:#fff;background-clip:padding-box;outline:0;transition:transform .3s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.offcanvas{transition:none}}.efb.offcanvas-header{display:flex;align-items:center;justify-content:space-between;padding:1rem 1rem}.efb.offcanvas-header .efb.btn-close{padding:.5rem .5rem;margin:-.5rem -.5rem -.5rem auto}.efb.offcanvas-title{margin-bottom:0;line-height:1.5}.efb.offcanvas-body{flex-grow:1;padding:1rem 1rem;overflow-y:auto}.efb.offcanvas-start{top:0;left:0;width:400px;border-right:1px solid rgba(0,0,0,.2);transform:translateX(-100%)}.efb.offcanvas-end{top:0;right:0;width:400px;border-left:1px solid rgba(0,0,0,.2);transform:translateX(100%)}.efb.offcanvas-top{top:0;right:0;left:0;height:30vh;max-height:100%;border-bottom:1px solid rgba(0,0,0,.2);transform:translateY(-100%)}.efb.offcanvas-bottom{right:0;left:0;height:30vh;max-height:100%;border-top:1px solid rgba(0,0,0,.2);transform:translateY(100%)}.efb.offcanvas.show{transform:none}.efb.clearfix::after{display:block;clear:both;content:''}.efb.link-primary{color:#0d6efd}.efb.link-primary:focus,.efb.link-primary:hover{color:#0a58ca}.efb.link-secondary{color:#6c757d}.efb.link-secondary:focus,.efb.link-secondary:hover{color:#565e64}.efb.link-success{color:#198754}.efb.link-success:focus,.efb.link-success:hover{color:#146c43}.efb.link-info{color:#0dcaf0}.efb.link-info:focus,.efb.link-info:hover{color:#3dd5f3}.efb.link-warning{color:#ffc107}.efb.link-warning:focus,.efb.link-warning:hover{color:#ffcd39}.efb.link-danger{color:#dc3545}.efb.link-danger:focus,.efb.link-danger:hover{color:#b02a37}.efb.link-light{color:#f8f9fa}.efb.link-light:focus,.efb.link-light:hover{color:#f9fafb}.efb.link-dark{color:#212529}.efb.link-dark:focus,.efb.link-dark:hover{color:#1a1e21}.efb.ratio{position:relative;width:100%}.efb.ratio::before{display:block;padding-top:var(--bs-aspect-ratio);content:''}.efb.ratio>*{position:absolute;top:0;left:0;width:100%;height:100%}.efb.ratio-1x1{--bs-aspect-ratio:100%}.efb.ratio-4x3{--bs-aspect-ratio:calc(3 / 4 * 100%)}.efb.ratio-16x9{--bs-aspect-ratio:calc(9 / 16 * 100%)}.efb.ratio-21x9{--bs-aspect-ratio:calc(9 / 21 * 100%)}.efb.fixed-top{position:fixed;top:0;right:0;left:0;z-index:1030}.efb.fixed-bottom{position:fixed;right:0;bottom:0;left:0;z-index:1030}.efb.sticky-top{position:-webkit-sticky;position:sticky;top:0;z-index:1020}@media (min-width:576px){.efb.sticky-sm-top{position:-webkit-sticky;position:sticky;top:0;z-index:1020}}@media (min-width:768px){.efb.sticky-md-top{position:-webkit-sticky;position:sticky;top:0;z-index:1020}}@media (min-width:992px){.efb.sticky-lg-top{position:-webkit-sticky;position:sticky;top:0;z-index:1020}}@media (min-width:1200px){.efb.sticky-xl-top{position:-webkit-sticky;position:sticky;top:0;z-index:1020}}@media (min-width:1400px){.efb.sticky-xxl-top{position:-webkit-sticky;position:sticky;top:0;z-index:1020}}.efb.visually-hidden,.efb.visually-hidden-focusable:not(:focus):not(:focus-within){position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:-1px!important;overflow:hidden!important;clip:rect(0,0,0,0)!important;white-space:nowrap!important;border:0!important}.efb.stretched-link::after{position:absolute;top:0;right:0;bottom:0;left:0;z-index:1;content:''}.efb.text-truncate{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.efb.align-baseline{vertical-align:baseline!important}.efb.align-top{vertical-align:top!important}.efb.align-middle{vertical-align:middle!important}.efb.align-bottom{vertical-align:bottom!important}.efb.align-text-bottom{vertical-align:text-bottom!important}.efb.align-text-top{vertical-align:text-top!important}.efb.float-start{float:left!important}.efb.float-end{float:right!important}.efb.float-none{float:none!important}.efb.overflow-auto{overflow:auto!important}.efb.overflow-hidden{overflow:hidden!important}.efb.overflow-visible{overflow:visible!important}.efb.overflow-scroll{overflow:scroll!important}.efb.d-inline{display:inline!important}.efb.d-inline-block{display:inline-block!important}.efb.d-block{display:block!important}.efb.d-grid{display:grid!important}.efb.d-table{display:table!important}.efb.d-table-row{display:table-row!important}.efb.d-table-cell{display:table-cell!important}.efb.d-flex{display:flex!important}.efb.d-inline-flex{display:inline-flex!important}.efb.d-none{display:none!important}.efb.shadow{box-shadow:0 .5rem 1rem rgba(0,0,0,.15)!important}.efb.shadow-sm{box-shadow:0 .125rem .25rem rgba(0,0,0,.075)!important}.efb.shadow-lg{box-shadow:0 1rem 3rem rgba(0,0,0,.175)!important}.efb.shadow-none{box-shadow:none!important}.efb.position-static{position:static!important}.efb.position-relative{position:relative!important}.efb.position-absolute{position:absolute!important}.efb.position-fixed{position:fixed!important}.efb.position-sticky{position:-webkit-sticky!important;position:sticky!important}.efb.top-0{top:0!important}.efb.top-50{top:50%!important}.efb.top-100{top:100%!important}.efb.bottom-0{bottom:0!important}.efb.bottom-50{bottom:50%!important}.efb.bottom-100{bottom:100%!important}.efb.start-0{left:0!important}.efb.start-50{left:50%!important}.efb.start-100{left:100%!important}.efb.end-0{right:0!important}.efb.end-50{right:50%!important}.efb.end-100{right:100%!important}.efb.translate-middle{transform:translate(-50%,-50%)!important}.efb.translate-middle-x{transform:translateX(-50%)!important}.efb.translate-middle-y{transform:translateY(-50%)!important}.efb.border{border:1px solid #dee2e6!important}.efb.border-0{border:0!important}.efb.border-top{border-top:1px solid #dee2e6!important}.efb.border-top-0{border-top:0!important}.efb.border-end{border-right:1px solid #dee2e6!important}.efb.border-end-0{border-right:0!important}.efb.border-bottom{border-bottom:1px solid #dee2e6!important}.efb.border-bottom-0{border-bottom:0!important}.efb.border-start{border-left:1px solid #dee2e6!important}.efb.border-start-0{border-left:0!important}.efb.border-primary{border-color:#0d6efd!important}.efb.border-secondary{border-color:#6c757d!important}.efb.border-success{border-color:#198754!important}.efb.border-info{border-color:#0dcaf0!important}.efb.border-warning{border-color:#ffc107!important}.efb.border-danger{border-color:#dc3545!important}.efb.border-light{border-color:#f8f9fa!important}.efb.border-dark{border-color:#212529!important}.efb.border-white{border-color:#fff!important}.efb.border-1{border-width:1px!important}.efb.border-2{border-width:2px!important}.efb.border-3{border-width:3px!important}.efb.border-4{border-width:4px!important}.efb.border-5{border-width:5px!important}.efb.w-25{width:25%!important}.efb.w-50{width:50%!important}.efb.w-75{width:75%!important}.efb.w-100{width:100%!important}.efb.w-auto{width:auto!important}.efb.mw-100{max-width:100%!important}.efb.vw-100{width:100vw!important}.efb.min-vw-100{min-width:100vw!important}.efb.h-25{height:25%!important}.efb.h-50{height:50%!important}.efb.h-75{height:75%!important}.efb.h-100{height:100%!important}.efb.h-auto{height:auto!important}.efb.mh-100{max-height:100%!important}.efb.vh-100{height:100vh!important}.efb.min-vh-100{min-height:100vh!important}.efb.flex-fill{flex:1 1 auto!important}.efb.flex-row{flex-direction:row!important}.efb.flex-column{flex-direction:column!important}.efb.flex-row-reverse{flex-direction:row-reverse!important}.efb.flex-column-reverse{flex-direction:column-reverse!important}.efb.flex-grow-0{flex-grow:0!important}.efb.flex-grow-1{flex-grow:1!important}.efb.flex-shrink-0{flex-shrink:0!important}.efb.flex-shrink-1{flex-shrink:1!important}.efb.flex-wrap{flex-wrap:wrap!important}.efb.flex-nowrap{flex-wrap:nowrap!important}.efb.flex-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.gap-0{gap:0!important}.efb.gap-1{gap:.25rem!important}.efb.gap-2{gap:.5rem!important}.efb.gap-3{gap:1rem!important}.efb.gap-4{gap:1.5rem!important}.efb.gap-5{gap:3rem!important}.efb.justify-content-start{justify-content:flex-start!important}.efb.justify-content-end{justify-content:flex-end!important}.efb.justify-content-center{justify-content:center!important}.efb.justify-content-between{justify-content:space-between!important}.efb.justify-content-around{justify-content:space-around!important}.efb.justify-content-evenly{justify-content:space-evenly!important}.efb.align-items-start{align-items:flex-start!important}.efb.align-items-end{align-items:flex-end!important}.efb.align-items-center{align-items:center!important}.efb.align-items-baseline{align-items:baseline!important}.efb.align-items-stretch{align-items:stretch!important}.efb.align-content-start{align-content:flex-start!important}.efb.align-content-end{align-content:flex-end!important}.efb.align-content-center{align-content:center!important}.efb.align-content-between{align-content:space-between!important}.efb.align-content-around{align-content:space-around!important}.efb.align-content-stretch{align-content:stretch!important}.efb.align-self-auto{align-self:auto!important}.efb.align-self-start{align-self:flex-start!important}.efb.align-self-end{align-self:flex-end!important}.efb.align-self-center{align-self:center!important}.efb.align-self-baseline{align-self:baseline!important}.efb.align-self-stretch{align-self:stretch!important}.efb.order-first{order:-1!important}.efb.order-0{order:0!important}.efb.order-1{order:1!important}.efb.order-2{order:2!important}.efb.order-3{order:3!important}.efb.order-4{order:4!important}.efb.order-5{order:5!important}.efb.order-last{order:6!important}.efb.m-0{margin:0!important}.efb.m-1{margin:.25rem!important}.efb.m-2{margin:.5rem!important}.efb.m-3{margin:1rem!important}.efb.m-4{margin:1.5rem!important}.efb.m-5{margin:3rem!important}.efb.m-auto{margin:auto!important}.efb.mx-0{margin-right:0!important;margin-left:0!important}.efb.mx-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-0{margin-top:0!important;margin-bottom:0!important}.efb.my-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-0{margin-top:0!important}.efb.mt-1{margin-top:.25rem!important}.efb.mt-2{margin-top:.5rem!important}.efb.mt-3{margin-top:1rem!important}.efb.mt-4{margin-top:1.5rem!important}.efb.mt-5{margin-top:3rem!important}.efb.mt-auto{margin-top:auto!important}.efb.me-0{margin-right:0!important}.efb.me-1{margin-right:.25rem!important}.efb.me-2{margin-right:.5rem!important}.efb.me-3{margin-right:1rem!important}.efb.me-4{margin-right:1.5rem!important}.efb.me-5{margin-right:3rem!important}.efb.me-auto{margin-right:auto!important}.efb.mb-0{margin-bottom:0!important}.efb.mb-1{margin-bottom:.25rem!important}.efb.mb-2{margin-bottom:.5rem!important}.efb.mb-3{margin-bottom:1rem!important}.efb.mb-4{margin-bottom:1.5rem!important}.efb.mb-5{margin-bottom:3rem!important}.efb.mb-auto{margin-bottom:auto!important}.efb.ms-0{margin-left:0!important}.efb.ms-1{margin-left:.25rem!important}.efb.ms-2{margin-left:.5rem!important}.efb.ms-3{margin-left:1rem!important}.efb.ms-4{margin-left:1.5rem!important}.efb.ms-5{margin-left:3rem!important}.efb.ms-auto{margin-left:auto!important}.efb.p-0{padding:0!important}.efb.p-1{padding:.25rem!important}.efb.p-2{padding:.5rem!important}.efb.p-3{padding:1rem!important}.efb.p-4{padding:1.5rem!important}.efb.p-5{padding:3rem!important}.efb.px-0{padding-right:0!important;padding-left:0!important}.efb.px-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-0{padding-top:0!important;padding-bottom:0!important}.efb.py-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-0{padding-top:0!important}.efb.pt-1{padding-top:.25rem!important}.efb.pt-2{padding-top:.5rem!important}.efb.pt-3{padding-top:1rem!important}.efb.pt-4{padding-top:1.5rem!important}.efb.pt-5{padding-top:3rem!important}.efb.pe-0{padding-right:0!important}.efb.pe-1{padding-right:.25rem!important}.efb.pe-2{padding-right:.5rem!important}.efb.pe-3{padding-right:1rem!important}.efb.pe-4{padding-right:1.5rem!important}.efb.pe-5{padding-right:3rem!important}.efb.pb-0{padding-bottom:0!important}.efb.pb-1{padding-bottom:.25rem!important}.efb.pb-2{padding-bottom:.5rem!important}.efb.pb-3{padding-bottom:1rem!important}.efb.pb-4{padding-bottom:1.5rem!important}.efb.pb-5{padding-bottom:3rem!important}.efb.ps-0{padding-left:0!important}.efb.ps-1{padding-left:.25rem!important}.efb.ps-2{padding-left:.5rem!important}.efb.ps-3{padding-left:1rem!important}.efb.ps-4{padding-left:1.5rem!important}.efb.ps-5{padding-left:3rem!important}.efb.font-monospace{font-family:var(--bs-font-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace)!important}.efb.fst-italic{font-style:italic!important}.efb.fst-normal{font-style:normal!important}.efb.fw-light{font-weight:300!important}.efb.fw-lighter{font-weight:lighter!important}.efb.fw-normal{font-weight:400!important}.efb.fw-bold{font-weight:700!important}.efb.fw-bolder{font-weight:bolder!important}.efb.lh-1{line-height:1!important}.efb.lh-sm{line-height:1.25!important}.efb.lh-base{line-height:1.5!important}.efb.lh-lg{line-height:2!important}.efb.text-start{text-align:left!important}.efb.text-end{text-align:right!important}.efb.text-center{text-align:center!important}.efb.text-decoration-none{text-decoration:none!important}.efb.text-decoration-underline{text-decoration:underline!important}.efb.text-decoration-line-through{text-decoration:line-through!important}.efb.text-lowercase{text-transform:lowercase!important}.efb.text-uppercase{text-transform:uppercase!important}.efb.text-capitalize{text-transform:capitalize!important}.efb.text-wrap{white-space:normal!important}.efb.text-nowrap{white-space:nowrap!important}.efb.text-break{word-wrap:break-word!important;word-break:break-word!important}.efb.text-primary{color:#0d6efd!important}.efb.text-secondary{color:#6c757d!important}.efb.text-success{color:#198754!important}.efb.text-info{color:#0dcaf0!important}.efb.text-warning{color:#ffc107!important}.efb.text-danger{color:#dc3545!important}.efb.text-light{color:#f8f9fa!important}.efb.text-dark{color:#212529!important}.efb.text-white{color:#fff!important}.efb.text-body{color:#212529!important}.efb.text-muted{color:#6c757d!important}.efb.text-black-50{color:rgba(0,0,0,.5)!important}.efb.text-white-50{color:rgba(255,255,255,.5)!important}.efb.text-reset{color:inherit!important}.efb.bg-primary{background-color:#0d6efd!important}.efb.bg-secondary{background-color:#6c757d!important}.efb.bg-success{background-color:#198754!important}.efb.bg-info{background-color:#0dcaf0!important}.efb.bg-warning{background-color:#ffc107!important}.efb.bg-danger{background-color:#dc3545!important}.efb.bg-light{background-color:#f8f9fa!important}.efb.bg-dark{background-color:#212529!important}.efb.bg-body{background-color:#fff!important}.efb.bg-white{background-color:#fff!important}.efb.bg-transparent{background-color:transparent!important}.efb.bg-gradient{background-image:var(--bs-gradient)!important}.efb.user-select-all{-webkit-user-select:all!important;-moz-user-select:all!important;user-select:all!important}.efb.user-select-auto{-webkit-user-select:auto!important;-moz-user-select:auto!important;user-select:auto!important}.efb.user-select-none{-webkit-user-select:none!important;-moz-user-select:none!important;user-select:none!important}.efb.pe-none{pointer-events:none!important}.efb.pe-auto{pointer-events:auto!important}.efb.rounded{border-radius:.25rem!important}.efb.rounded-0{border-radius:0!important}.efb.rounded-1{border-radius:.2rem!important}.efb.rounded-2{border-radius:.25rem!important}.efb.rounded-3{border-radius:.3rem!important}.efb.rounded-circle{border-radius:50%!important}.efb.rounded-pill{border-radius:50rem!important}.efb.rounded-top{border-top-left-radius:.25rem!important;border-top-right-radius:.25rem!important}.efb.rounded-end{border-top-right-radius:.25rem!important;border-bottom-right-radius:.25rem!important}.efb.rounded-bottom{border-bottom-right-radius:.25rem!important;border-bottom-left-radius:.25rem!important}.efb.rounded-start{border-bottom-left-radius:.25rem!important;border-top-left-radius:.25rem!important}.efb.visible{visibility:visible!important}.efb.invisible{visibility:hidden!important}@media (min-width:576px){.efb.float-sm-start{float:left!important}.efb.float-sm-end{float:right!important}.efb.float-sm-none{float:none!important}.efb.d-sm-inline{display:inline!important}.efb.d-sm-inline-block{display:inline-block!important}.efb.d-sm-block{display:block!important}.efb.d-sm-grid{display:grid!important}.efb.d-sm-table{display:table!important}.efb.d-sm-table-row{display:table-row!important}.efb.d-sm-table-cell{display:table-cell!important}.efb.d-sm-flex{display:flex!important}.efb.d-sm-inline-flex{display:inline-flex!important}.efb.d-sm-none{display:none!important}.efb.flex-sm-fill{flex:1 1 auto!important}.efb.flex-sm-row{flex-direction:row!important}.efb.flex-sm-column{flex-direction:column!important}.efb.flex-sm-row-reverse{flex-direction:row-reverse!important}.efb.flex-sm-column-reverse{flex-direction:column-reverse!important}.efb.flex-sm-grow-0{flex-grow:0!important}.efb.flex-sm-grow-1{flex-grow:1!important}.efb.flex-sm-shrink-0{flex-shrink:0!important}.efb.flex-sm-shrink-1{flex-shrink:1!important}.efb.flex-sm-wrap{flex-wrap:wrap!important}.efb.flex-sm-nowrap{flex-wrap:nowrap!important}.efb.flex-sm-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.gap-sm-0{gap:0!important}.efb.gap-sm-1{gap:.25rem!important}.efb.gap-sm-2{gap:.5rem!important}.efb.gap-sm-3{gap:1rem!important}.efb.gap-sm-4{gap:1.5rem!important}.efb.gap-sm-5{gap:3rem!important}.efb.justify-content-sm-start{justify-content:flex-start!important}.efb.justify-content-sm-end{justify-content:flex-end!important}.efb.justify-content-sm-center{justify-content:center!important}.efb.justify-content-sm-between{justify-content:space-between!important}.efb.justify-content-sm-around{justify-content:space-around!important}.efb.justify-content-sm-evenly{justify-content:space-evenly!important}.efb.align-items-sm-start{align-items:flex-start!important}.efb.align-items-sm-end{align-items:flex-end!important}.efb.align-items-sm-center{align-items:center!important}.efb.align-items-sm-baseline{align-items:baseline!important}.efb.align-items-sm-stretch{align-items:stretch!important}.efb.align-content-sm-start{align-content:flex-start!important}.efb.align-content-sm-end{align-content:flex-end!important}.efb.align-content-sm-center{align-content:center!important}.efb.align-content-sm-between{align-content:space-between!important}.efb.align-content-sm-around{align-content:space-around!important}.efb.align-content-sm-stretch{align-content:stretch!important}.efb.align-self-sm-auto{align-self:auto!important}.efb.align-self-sm-start{align-self:flex-start!important}.efb.align-self-sm-end{align-self:flex-end!important}.efb.align-self-sm-center{align-self:center!important}.efb.align-self-sm-baseline{align-self:baseline!important}.efb.align-self-sm-stretch{align-self:stretch!important}.efb.order-sm-first{order:-1!important}.efb.order-sm-0{order:0!important}.efb.order-sm-1{order:1!important}.efb.order-sm-2{order:2!important}.efb.order-sm-3{order:3!important}.efb.order-sm-4{order:4!important}.efb.order-sm-5{order:5!important}.efb.order-sm-last{order:6!important}.efb.m-sm-0{margin:0!important}.efb.m-sm-1{margin:.25rem!important}.efb.m-sm-2{margin:.5rem!important}.efb.m-sm-3{margin:1rem!important}.efb.m-sm-4{margin:1.5rem!important}.efb.m-sm-5{margin:3rem!important}.efb.m-sm-auto{margin:auto!important}.efb.mx-sm-0{margin-right:0!important;margin-left:0!important}.efb.mx-sm-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-sm-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-sm-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-sm-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-sm-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-sm-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-sm-0{margin-top:0!important;margin-bottom:0!important}.efb.my-sm-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-sm-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-sm-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-sm-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-sm-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-sm-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-sm-0{margin-top:0!important}.efb.mt-sm-1{margin-top:.25rem!important}.efb.mt-sm-2{margin-top:.5rem!important}.efb.mt-sm-3{margin-top:1rem!important}.efb.mt-sm-4{margin-top:1.5rem!important}.efb.mt-sm-5{margin-top:3rem!important}.efb.mt-sm-auto{margin-top:auto!important}.efb.me-sm-0{margin-right:0!important}.efb.me-sm-1{margin-right:.25rem!important}.efb.me-sm-2{margin-right:.5rem!important}.efb.me-sm-3{margin-right:1rem!important}.efb.me-sm-4{margin-right:1.5rem!important}.efb.me-sm-5{margin-right:3rem!important}.efb.me-sm-auto{margin-right:auto!important}.efb.mb-sm-0{margin-bottom:0!important}.efb.mb-sm-1{margin-bottom:.25rem!important}.efb.mb-sm-2{margin-bottom:.5rem!important}.efb.mb-sm-3{margin-bottom:1rem!important}.efb.mb-sm-4{margin-bottom:1.5rem!important}.efb.mb-sm-5{margin-bottom:3rem!important}.efb.mb-sm-auto{margin-bottom:auto!important}.efb.ms-sm-0{margin-left:0!important}.efb.ms-sm-1{margin-left:.25rem!important}.efb.ms-sm-2{margin-left:.5rem!important}.efb.ms-sm-3{margin-left:1rem!important}.efb.ms-sm-4{margin-left:1.5rem!important}.efb.ms-sm-5{margin-left:3rem!important}.efb.ms-sm-auto{margin-left:auto!important}.efb.p-sm-0{padding:0!important}.efb.p-sm-1{padding:.25rem!important}.efb.p-sm-2{padding:.5rem!important}.efb.p-sm-3{padding:1rem!important}.efb.p-sm-4{padding:1.5rem!important}.efb.p-sm-5{padding:3rem!important}.efb.px-sm-0{padding-right:0!important;padding-left:0!important}.efb.px-sm-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-sm-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-sm-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-sm-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-sm-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-sm-0{padding-top:0!important;padding-bottom:0!important}.efb.py-sm-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-sm-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-sm-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-sm-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-sm-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-sm-0{padding-top:0!important}.efb.pt-sm-1{padding-top:.25rem!important}.efb.pt-sm-2{padding-top:.5rem!important}.efb.pt-sm-3{padding-top:1rem!important}.efb.pt-sm-4{padding-top:1.5rem!important}.efb.pt-sm-5{padding-top:3rem!important}.efb.pe-sm-0{padding-right:0!important}.efb.pe-sm-1{padding-right:.25rem!important}.efb.pe-sm-2{padding-right:.5rem!important}.efb.pe-sm-3{padding-right:1rem!important}.efb.pe-sm-4{padding-right:1.5rem!important}.efb.pe-sm-5{padding-right:3rem!important}.efb.pb-sm-0{padding-bottom:0!important}.efb.pb-sm-1{padding-bottom:.25rem!important}.efb.pb-sm-2{padding-bottom:.5rem!important}.efb.pb-sm-3{padding-bottom:1rem!important}.efb.pb-sm-4{padding-bottom:1.5rem!important}.efb.pb-sm-5{padding-bottom:3rem!important}.efb.ps-sm-0{padding-left:0!important}.efb.ps-sm-1{padding-left:.25rem!important}.efb.ps-sm-2{padding-left:.5rem!important}.efb.ps-sm-3{padding-left:1rem!important}.efb.ps-sm-4{padding-left:1.5rem!important}.efb.ps-sm-5{padding-left:3rem!important}.efb.text-sm-start{text-align:left!important}.efb.text-sm-end{text-align:right!important}.efb.text-sm-center{text-align:center!important}}@media (min-width:768px){.efb.float-md-start{float:left!important}.efb.float-md-end{float:right!important}.efb.float-md-none{float:none!important}.efb.d-md-inline{display:inline!important}.efb.d-md-inline-block{display:inline-block!important}.efb.d-md-block{display:block!important}.efb.d-md-grid{display:grid!important}.efb.d-md-table{display:table!important}.efb.d-md-table-row{display:table-row!important}.efb.d-md-table-cell{display:table-cell!important}.efb.d-md-flex{display:flex!important}.efb.d-md-inline-flex{display:inline-flex!important}.efb.d-md-none{display:none!important}.efb.flex-md-fill{flex:1 1 auto!important}.efb.flex-md-row{flex-direction:row!important}.efb.flex-md-column{flex-direction:column!important}.efb.flex-md-row-reverse{flex-direction:row-reverse!important}.efb.flex-md-column-reverse{flex-direction:column-reverse!important}.efb.flex-md-grow-0{flex-grow:0!important}.efb.flex-md-grow-1{flex-grow:1!important}.efb.flex-md-shrink-0{flex-shrink:0!important}.efb.flex-md-shrink-1{flex-shrink:1!important}.efb.flex-md-wrap{flex-wrap:wrap!important}.efb.flex-md-nowrap{flex-wrap:nowrap!important}.efb.flex-md-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.gap-md-0{gap:0!important}.efb.gap-md-1{gap:.25rem!important}.efb.gap-md-2{gap:.5rem!important}.efb.gap-md-3{gap:1rem!important}.efb.gap-md-4{gap:1.5rem!important}.efb.gap-md-5{gap:3rem!important}.efb.justify-content-md-start{justify-content:flex-start!important}.efb.justify-content-md-end{justify-content:flex-end!important}.efb.justify-content-md-center{justify-content:center!important}.efb.justify-content-md-between{justify-content:space-between!important}.efb.justify-content-md-around{justify-content:space-around!important}.efb.justify-content-md-evenly{justify-content:space-evenly!important}.efb.align-items-md-start{align-items:flex-start!important}.efb.align-items-md-end{align-items:flex-end!important}.efb.align-items-md-center{align-items:center!important}.efb.align-items-md-baseline{align-items:baseline!important}.efb.align-items-md-stretch{align-items:stretch!important}.efb.align-content-md-start{align-content:flex-start!important}.efb.align-content-md-end{align-content:flex-end!important}.efb.align-content-md-center{align-content:center!important}.efb.align-content-md-between{align-content:space-between!important}.efb.align-content-md-around{align-content:space-around!important}.efb.align-content-md-stretch{align-content:stretch!important}.efb.align-self-md-auto{align-self:auto!important}.efb.align-self-md-start{align-self:flex-start!important}.efb.align-self-md-end{align-self:flex-end!important}.efb.align-self-md-center{align-self:center!important}.efb.align-self-md-baseline{align-self:baseline!important}.efb.align-self-md-stretch{align-self:stretch!important}.efb.order-md-first{order:-1!important}.efb.order-md-0{order:0!important}.efb.order-md-1{order:1!important}.efb.order-md-2{order:2!important}.efb.order-md-3{order:3!important}.efb.order-md-4{order:4!important}.efb.order-md-5{order:5!important}.efb.order-md-last{order:6!important}.efb.m-md-0{margin:0!important}.efb.m-md-1{margin:.25rem!important}.efb.m-md-2{margin:.5rem!important}.efb.m-md-3{margin:1rem!important}.efb.m-md-4{margin:1.5rem!important}.efb.m-md-5{margin:3rem!important}.efb.m-md-auto{margin:auto!important}.efb.mx-md-0{margin-right:0!important;margin-left:0!important}.efb.mx-md-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-md-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-md-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-md-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-md-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-md-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-md-0{margin-top:0!important;margin-bottom:0!important}.efb.my-md-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-md-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-md-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-md-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-md-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-md-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-md-0{margin-top:0!important}.efb.mt-md-1{margin-top:.25rem!important}.efb.mt-md-2{margin-top:.5rem!important}.efb.mt-md-3{margin-top:1rem!important}.efb.mt-md-4{margin-top:1.5rem!important}.efb.mt-md-5{margin-top:3rem!important}.efb.mt-md-auto{margin-top:auto!important}.efb.me-md-0{margin-right:0!important}.efb.me-md-1{margin-right:.25rem!important}.efb.me-md-2{margin-right:.5rem!important}.efb.me-md-3{margin-right:1rem!important}.efb.me-md-4{margin-right:1.5rem!important}.efb.me-md-5{margin-right:3rem!important}.efb.me-md-auto{margin-right:auto!important}.efb.mb-md-0{margin-bottom:0!important}.efb.mb-md-1{margin-bottom:.25rem!important}.efb.mb-md-2{margin-bottom:.5rem!important}.efb.mb-md-3{margin-bottom:1rem!important}.efb.mb-md-4{margin-bottom:1.5rem!important}.efb.mb-md-5{margin-bottom:3rem!important}.efb.mb-md-auto{margin-bottom:auto!important}.efb.ms-md-0{margin-left:0!important}.efb.ms-md-1{margin-left:.25rem!important}.efb.ms-md-2{margin-left:.5rem!important}.efb.ms-md-3{margin-left:1rem!important}.efb.ms-md-4{margin-left:1.5rem!important}.efb.ms-md-5{margin-left:3rem!important}.efb.ms-md-auto{margin-left:auto!important}.efb.p-md-0{padding:0!important}.efb.p-md-1{padding:.25rem!important}.efb.p-md-2{padding:.5rem!important}.efb.p-md-3{padding:1rem!important}.efb.p-md-4{padding:1.5rem!important}.efb.p-md-5{padding:3rem!important}.efb.px-md-0{padding-right:0!important;padding-left:0!important}.efb.px-md-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-md-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-md-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-md-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-md-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-md-0{padding-top:0!important;padding-bottom:0!important}.efb.py-md-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-md-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-md-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-md-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-md-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-md-0{padding-top:0!important}.efb.pt-md-1{padding-top:.25rem!important}.efb.pt-md-2{padding-top:.5rem!important}.efb.pt-md-3{padding-top:1rem!important}.efb.pt-md-4{padding-top:1.5rem!important}.efb.pt-md-5{padding-top:3rem!important}.efb.pe-md-0{padding-right:0!important}.efb.pe-md-1{padding-right:.25rem!important}.efb.pe-md-2{padding-right:.5rem!important}.efb.pe-md-3{padding-right:1rem!important}.efb.pe-md-4{padding-right:1.5rem!important}.efb.pe-md-5{padding-right:3rem!important}.efb.pb-md-0{padding-bottom:0!important}.efb.pb-md-1{padding-bottom:.25rem!important}.efb.pb-md-2{padding-bottom:.5rem!important}.efb.pb-md-3{padding-bottom:1rem!important}.efb.pb-md-4{padding-bottom:1.5rem!important}.efb.pb-md-5{padding-bottom:3rem!important}.efb.ps-md-0{padding-left:0!important}.efb.ps-md-1{padding-left:.25rem!important}.efb.ps-md-2{padding-left:.5rem!important}.efb.ps-md-3{padding-left:1rem!important}.efb.ps-md-4{padding-left:1.5rem!important}.efb.ps-md-5{padding-left:3rem!important}.efb.text-md-start{text-align:left!important}.efb.text-md-end{text-align:right!important}.efb.text-md-center{text-align:center!important}}@media (min-width:992px){.efb.float-lg-start{float:left!important}.efb.float-lg-end{float:right!important}.efb.float-lg-none{float:none!important}.efb.d-lg-inline{display:inline!important}.efb.d-lg-inline-block{display:inline-block!important}.efb.d-lg-block{display:block!important}.efb.d-lg-grid{display:grid!important}.efb.d-lg-table{display:table!important}.efb.d-lg-table-row{display:table-row!important}.efb.d-lg-table-cell{display:table-cell!important}.efb.d-lg-flex{display:flex!important}.efb.d-lg-inline-flex{display:inline-flex!important}.efb.d-lg-none{display:none!important}.efb.flex-lg-fill{flex:1 1 auto!important}.efb.flex-lg-row{flex-direction:row!important}.efb.flex-lg-column{flex-direction:column!important}.efb.flex-lg-row-reverse{flex-direction:row-reverse!important}.efb.flex-lg-column-reverse{flex-direction:column-reverse!important}.efb.flex-lg-grow-0{flex-grow:0!important}.efb.flex-lg-grow-1{flex-grow:1!important}.efb.flex-lg-shrink-0{flex-shrink:0!important}.efb.flex-lg-shrink-1{flex-shrink:1!important}.efb.flex-lg-wrap{flex-wrap:wrap!important}.efb.flex-lg-nowrap{flex-wrap:nowrap!important}.efb.flex-lg-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.gap-lg-0{gap:0!important}.efb.gap-lg-1{gap:.25rem!important}.efb.gap-lg-2{gap:.5rem!important}.efb.gap-lg-3{gap:1rem!important}.efb.gap-lg-4{gap:1.5rem!important}.efb.gap-lg-5{gap:3rem!important}.efb.justify-content-lg-start{justify-content:flex-start!important}.efb.justify-content-lg-end{justify-content:flex-end!important}.efb.justify-content-lg-center{justify-content:center!important}.efb.justify-content-lg-between{justify-content:space-between!important}.efb.justify-content-lg-around{justify-content:space-around!important}.efb.justify-content-lg-evenly{justify-content:space-evenly!important}.efb.align-items-lg-start{align-items:flex-start!important}.efb.align-items-lg-end{align-items:flex-end!important}.efb.align-items-lg-center{align-items:center!important}.efb.align-items-lg-baseline{align-items:baseline!important}.efb.align-items-lg-stretch{align-items:stretch!important}.efb.align-content-lg-start{align-content:flex-start!important}.efb.align-content-lg-end{align-content:flex-end!important}.efb.align-content-lg-center{align-content:center!important}.efb.align-content-lg-between{align-content:space-between!important}.efb.align-content-lg-around{align-content:space-around!important}.efb.align-content-lg-stretch{align-content:stretch!important}.efb.align-self-lg-auto{align-self:auto!important}.efb.align-self-lg-start{align-self:flex-start!important}.efb.align-self-lg-end{align-self:flex-end!important}.efb.align-self-lg-center{align-self:center!important}.efb.align-self-lg-baseline{align-self:baseline!important}.efb.align-self-lg-stretch{align-self:stretch!important}.efb.order-lg-first{order:-1!important}.efb.order-lg-0{order:0!important}.efb.order-lg-1{order:1!important}.efb.order-lg-2{order:2!important}.efb.order-lg-3{order:3!important}.efb.order-lg-4{order:4!important}.efb.order-lg-5{order:5!important}.efb.order-lg-last{order:6!important}.efb.m-lg-0{margin:0!important}.efb.m-lg-1{margin:.25rem!important}.efb.m-lg-2{margin:.5rem!important}.efb.m-lg-3{margin:1rem!important}.efb.m-lg-4{margin:1.5rem!important}.efb.m-lg-5{margin:3rem!important}.efb.m-lg-auto{margin:auto!important}.efb.mx-lg-0{margin-right:0!important;margin-left:0!important}.efb.mx-lg-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-lg-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-lg-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-lg-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-lg-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-lg-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-lg-0{margin-top:0!important;margin-bottom:0!important}.efb.my-lg-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-lg-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-lg-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-lg-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-lg-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-lg-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-lg-0{margin-top:0!important}.efb.mt-lg-1{margin-top:.25rem!important}.efb.mt-lg-2{margin-top:.5rem!important}.efb.mt-lg-3{margin-top:1rem!important}.efb.mt-lg-4{margin-top:1.5rem!important}.efb.mt-lg-5{margin-top:3rem!important}.efb.mt-lg-auto{margin-top:auto!important}.efb.me-lg-0{margin-right:0!important}.efb.me-lg-1{margin-right:.25rem!important}.efb.me-lg-2{margin-right:.5rem!important}.efb.me-lg-3{margin-right:1rem!important}.efb.me-lg-4{margin-right:1.5rem!important}.efb.me-lg-5{margin-right:3rem!important}.efb.me-lg-auto{margin-right:auto!important}.efb.mb-lg-0{margin-bottom:0!important}.efb.mb-lg-1{margin-bottom:.25rem!important}.efb.mb-lg-2{margin-bottom:.5rem!important}.efb.mb-lg-3{margin-bottom:1rem!important}.efb.mb-lg-4{margin-bottom:1.5rem!important}.efb.mb-lg-5{margin-bottom:3rem!important}.efb.mb-lg-auto{margin-bottom:auto!important}.efb.ms-lg-0{margin-left:0!important}.efb.ms-lg-1{margin-left:.25rem!important}.efb.ms-lg-2{margin-left:.5rem!important}.efb.ms-lg-3{margin-left:1rem!important}.efb.ms-lg-4{margin-left:1.5rem!important}.efb.ms-lg-5{margin-left:3rem!important}.efb.ms-lg-auto{margin-left:auto!important}.efb.p-lg-0{padding:0!important}.efb.p-lg-1{padding:.25rem!important}.efb.p-lg-2{padding:.5rem!important}.efb.p-lg-3{padding:1rem!important}.efb.p-lg-4{padding:1.5rem!important}.efb.p-lg-5{padding:3rem!important}.efb.px-lg-0{padding-right:0!important;padding-left:0!important}.efb.px-lg-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-lg-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-lg-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-lg-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-lg-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-lg-0{padding-top:0!important;padding-bottom:0!important}.efb.py-lg-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-lg-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-lg-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-lg-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-lg-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-lg-0{padding-top:0!important}.efb.pt-lg-1{padding-top:.25rem!important}.efb.pt-lg-2{padding-top:.5rem!important}.efb.pt-lg-3{padding-top:1rem!important}.efb.pt-lg-4{padding-top:1.5rem!important}.efb.pt-lg-5{padding-top:3rem!important}.efb.pe-lg-0{padding-right:0!important}.efb.pe-lg-1{padding-right:.25rem!important}.efb.pe-lg-2{padding-right:.5rem!important}.efb.pe-lg-3{padding-right:1rem!important}.efb.pe-lg-4{padding-right:1.5rem!important}.efb.pe-lg-5{padding-right:3rem!important}.efb.pb-lg-0{padding-bottom:0!important}.efb.pb-lg-1{padding-bottom:.25rem!important}.efb.pb-lg-2{padding-bottom:.5rem!important}.efb.pb-lg-3{padding-bottom:1rem!important}.efb.pb-lg-4{padding-bottom:1.5rem!important}.efb.pb-lg-5{padding-bottom:3rem!important}.efb.ps-lg-0{padding-left:0!important}.efb.ps-lg-1{padding-left:.25rem!important}.efb.ps-lg-2{padding-left:.5rem!important}.efb.ps-lg-3{padding-left:1rem!important}.efb.ps-lg-4{padding-left:1.5rem!important}.efb.ps-lg-5{padding-left:3rem!important}.efb.text-lg-start{text-align:left!important}.efb.text-lg-end{text-align:right!important}.efb.text-lg-center{text-align:center!important}}@media (min-width:1200px){.efb.float-xl-start{float:left!important}.efb.float-xl-end{float:right!important}.efb.float-xl-none{float:none!important}.efb.d-xl-inline{display:inline!important}.efb.d-xl-inline-block{display:inline-block!important}.efb.d-xl-block{display:block!important}.efb.d-xl-grid{display:grid!important}.efb.d-xl-table{display:table!important}.efb.d-xl-table-row{display:table-row!important}.efb.d-xl-table-cell{display:table-cell!important}.efb.d-xl-flex{display:flex!important}.efb.d-xl-inline-flex{display:inline-flex!important}.efb.d-xl-none{display:none!important}.efb.flex-xl-fill{flex:1 1 auto!important}.efb.flex-xl-row{flex-direction:row!important}.efb.flex-xl-column{flex-direction:column!important}.efb.flex-xl-row-reverse{flex-direction:row-reverse!important}.efb.flex-xl-column-reverse{flex-direction:column-reverse!important}.efb.flex-xl-grow-0{flex-grow:0!important}.efb.flex-xl-grow-1{flex-grow:1!important}.efb.flex-xl-shrink-0{flex-shrink:0!important}.efb.flex-xl-shrink-1{flex-shrink:1!important}.efb.flex-xl-wrap{flex-wrap:wrap!important}.efb.flex-xl-nowrap{flex-wrap:nowrap!important}.efb.flex-xl-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.gap-xl-0{gap:0!important}.efb.gap-xl-1{gap:.25rem!important}.efb.gap-xl-2{gap:.5rem!important}.efb.gap-xl-3{gap:1rem!important}.efb.gap-xl-4{gap:1.5rem!important}.efb.gap-xl-5{gap:3rem!important}.efb.justify-content-xl-start{justify-content:flex-start!important}.efb.justify-content-xl-end{justify-content:flex-end!important}.efb.justify-content-xl-center{justify-content:center!important}.efb.justify-content-xl-between{justify-content:space-between!important}.efb.justify-content-xl-around{justify-content:space-around!important}.efb.justify-content-xl-evenly{justify-content:space-evenly!important}.efb.align-items-xl-start{align-items:flex-start!important}.efb.align-items-xl-end{align-items:flex-end!important}.efb.align-items-xl-center{align-items:center!important}.efb.align-items-xl-baseline{align-items:baseline!important}.efb.align-items-xl-stretch{align-items:stretch!important}.efb.align-content-xl-start{align-content:flex-start!important}.efb.align-content-xl-end{align-content:flex-end!important}.efb.align-content-xl-center{align-content:center!important}.efb.align-content-xl-between{align-content:space-between!important}.efb.align-content-xl-around{align-content:space-around!important}.efb.align-content-xl-stretch{align-content:stretch!important}.efb.align-self-xl-auto{align-self:auto!important}.efb.align-self-xl-start{align-self:flex-start!important}.efb.align-self-xl-end{align-self:flex-end!important}.efb.align-self-xl-center{align-self:center!important}.efb.align-self-xl-baseline{align-self:baseline!important}.efb.align-self-xl-stretch{align-self:stretch!important}.efb.order-xl-first{order:-1!important}.efb.order-xl-0{order:0!important}.efb.order-xl-1{order:1!important}.efb.order-xl-2{order:2!important}.efb.order-xl-3{order:3!important}.efb.order-xl-4{order:4!important}.efb.order-xl-5{order:5!important}.efb.order-xl-last{order:6!important}.efb.m-xl-0{margin:0!important}.efb.m-xl-1{margin:.25rem!important}.efb.m-xl-2{margin:.5rem!important}.efb.m-xl-3{margin:1rem!important}.efb.m-xl-4{margin:1.5rem!important}.efb.m-xl-5{margin:3rem!important}.efb.m-xl-auto{margin:auto!important}.efb.mx-xl-0{margin-right:0!important;margin-left:0!important}.efb.mx-xl-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-xl-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-xl-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-xl-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-xl-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-xl-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-xl-0{margin-top:0!important;margin-bottom:0!important}.efb.my-xl-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-xl-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-xl-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-xl-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-xl-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-xl-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-xl-0{margin-top:0!important}.efb.mt-xl-1{margin-top:.25rem!important}.efb.mt-xl-2{margin-top:.5rem!important}.efb.mt-xl-3{margin-top:1rem!important}.efb.mt-xl-4{margin-top:1.5rem!important}.efb.mt-xl-5{margin-top:3rem!important}.efb.mt-xl-auto{margin-top:auto!important}.efb.me-xl-0{margin-right:0!important}.efb.me-xl-1{margin-right:.25rem!important}.efb.me-xl-2{margin-right:.5rem!important}.efb.me-xl-3{margin-right:1rem!important}.efb.me-xl-4{margin-right:1.5rem!important}.efb.me-xl-5{margin-right:3rem!important}.efb.me-xl-auto{margin-right:auto!important}.efb.mb-xl-0{margin-bottom:0!important}.efb.mb-xl-1{margin-bottom:.25rem!important}.efb.mb-xl-2{margin-bottom:.5rem!important}.efb.mb-xl-3{margin-bottom:1rem!important}.efb.mb-xl-4{margin-bottom:1.5rem!important}.efb.mb-xl-5{margin-bottom:3rem!important}.efb.mb-xl-auto{margin-bottom:auto!important}.efb.ms-xl-0{margin-left:0!important}.efb.ms-xl-1{margin-left:.25rem!important}.efb.ms-xl-2{margin-left:.5rem!important}.efb.ms-xl-3{margin-left:1rem!important}.efb.ms-xl-4{margin-left:1.5rem!important}.efb.ms-xl-5{margin-left:3rem!important}.efb.ms-xl-auto{margin-left:auto!important}.efb.p-xl-0{padding:0!important}.efb.p-xl-1{padding:.25rem!important}.efb.p-xl-2{padding:.5rem!important}.efb.p-xl-3{padding:1rem!important}.efb.p-xl-4{padding:1.5rem!important}.efb.p-xl-5{padding:3rem!important}.efb.px-xl-0{padding-right:0!important;padding-left:0!important}.efb.px-xl-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-xl-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-xl-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-xl-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-xl-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-xl-0{padding-top:0!important;padding-bottom:0!important}.efb.py-xl-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-xl-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-xl-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-xl-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-xl-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-xl-0{padding-top:0!important}.efb.pt-xl-1{padding-top:.25rem!important}.efb.pt-xl-2{padding-top:.5rem!important}.efb.pt-xl-3{padding-top:1rem!important}.efb.pt-xl-4{padding-top:1.5rem!important}.efb.pt-xl-5{padding-top:3rem!important}.efb.pe-xl-0{padding-right:0!important}.efb.pe-xl-1{padding-right:.25rem!important}.efb.pe-xl-2{padding-right:.5rem!important}.efb.pe-xl-3{padding-right:1rem!important}.efb.pe-xl-4{padding-right:1.5rem!important}.efb.pe-xl-5{padding-right:3rem!important}.efb.pb-xl-0{padding-bottom:0!important}.efb.pb-xl-1{padding-bottom:.25rem!important}.efb.pb-xl-2{padding-bottom:.5rem!important}.efb.pb-xl-3{padding-bottom:1rem!important}.efb.pb-xl-4{padding-bottom:1.5rem!important}.efb.pb-xl-5{padding-bottom:3rem!important}.efb.ps-xl-0{padding-left:0!important}.efb.ps-xl-1{padding-left:.25rem!important}.efb.ps-xl-2{padding-left:.5rem!important}.efb.ps-xl-3{padding-left:1rem!important}.efb.ps-xl-4{padding-left:1.5rem!important}.efb.ps-xl-5{padding-left:3rem!important}.efb.text-xl-start{text-align:left!important}.efb.text-xl-end{text-align:right!important}.efb.text-xl-center{text-align:center!important}}@media (min-width:1400px){.efb.float-xxl-start{float:left!important}.efb.float-xxl-end{float:right!important}.efb.float-xxl-none{float:none!important}.efb.d-xxl-inline{display:inline!important}.efb.d-xxl-inline-block{display:inline-block!important}.efb.d-xxl-block{display:block!important}.efb.d-xxl-grid{display:grid!important}.efb.d-xxl-table{display:table!important}.efb.d-xxl-table-row{display:table-row!important}.efb.d-xxl-table-cell{display:table-cell!important}.efb.d-xxl-flex{display:flex!important}.efb.d-xxl-inline-flex{display:inline-flex!important}.efb.d-xxl-none{display:none!important}.efb.flex-xxl-fill{flex:1 1 auto!important}.efb.flex-xxl-row{flex-direction:row!important}.efb.flex-xxl-column{flex-direction:column!important}.efb.flex-xxl-row-reverse{flex-direction:row-reverse!important}.efb.flex-xxl-column-reverse{flex-direction:column-reverse!important}.efb.flex-xxl-grow-0{flex-grow:0!important}.efb.flex-xxl-grow-1{flex-grow:1!important}.efb.flex-xxl-shrink-0{flex-shrink:0!important}.efb.flex-xxl-shrink-1{flex-shrink:1!important}.efb.flex-xxl-wrap{flex-wrap:wrap!important}.efb.flex-xxl-nowrap{flex-wrap:nowrap!important}.efb.flex-xxl-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.gap-xxl-0{gap:0!important}.efb.gap-xxl-1{gap:.25rem!important}.efb.gap-xxl-2{gap:.5rem!important}.efb.gap-xxl-3{gap:1rem!important}.efb.gap-xxl-4{gap:1.5rem!important}.efb.gap-xxl-5{gap:3rem!important}.efb.justify-content-xxl-start{justify-content:flex-start!important}.efb.justify-content-xxl-end{justify-content:flex-end!important}.efb.justify-content-xxl-center{justify-content:center!important}.efb.justify-content-xxl-between{justify-content:space-between!important}.efb.justify-content-xxl-around{justify-content:space-around!important}.efb.justify-content-xxl-evenly{justify-content:space-evenly!important}.efb.align-items-xxl-start{align-items:flex-start!important}.efb.align-items-xxl-end{align-items:flex-end!important}.efb.align-items-xxl-center{align-items:center!important}.efb.align-items-xxl-baseline{align-items:baseline!important}.efb.align-items-xxl-stretch{align-items:stretch!important}.efb.align-content-xxl-start{align-content:flex-start!important}.efb.align-content-xxl-end{align-content:flex-end!important}.efb.align-content-xxl-center{align-content:center!important}.efb.align-content-xxl-between{align-content:space-between!important}.efb.align-content-xxl-around{align-content:space-around!important}.efb.align-content-xxl-stretch{align-content:stretch!important}.efb.align-self-xxl-auto{align-self:auto!important}.efb.align-self-xxl-start{align-self:flex-start!important}.efb.align-self-xxl-end{align-self:flex-end!important}.efb.align-self-xxl-center{align-self:center!important}.efb.align-self-xxl-baseline{align-self:baseline!important}.efb.align-self-xxl-stretch{align-self:stretch!important}.efb.order-xxl-first{order:-1!important}.efb.order-xxl-0{order:0!important}.efb.order-xxl-1{order:1!important}.efb.order-xxl-2{order:2!important}.efb.order-xxl-3{order:3!important}.efb.order-xxl-4{order:4!important}.efb.order-xxl-5{order:5!important}.efb.order-xxl-last{order:6!important}.efb.m-xxl-0{margin:0!important}.efb.m-xxl-1{margin:.25rem!important}.efb.m-xxl-2{margin:.5rem!important}.efb.m-xxl-3{margin:1rem!important}.efb.m-xxl-4{margin:1.5rem!important}.efb.m-xxl-5{margin:3rem!important}.efb.m-xxl-auto{margin:auto!important}.efb.mx-xxl-0{margin-right:0!important;margin-left:0!important}.efb.mx-xxl-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-xxl-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-xxl-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-xxl-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-xxl-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-xxl-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-xxl-0{margin-top:0!important;margin-bottom:0!important}.efb.my-xxl-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-xxl-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-xxl-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-xxl-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-xxl-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-xxl-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-xxl-0{margin-top:0!important}.efb.mt-xxl-1{margin-top:.25rem!important}.efb.mt-xxl-2{margin-top:.5rem!important}.efb.mt-xxl-3{margin-top:1rem!important}.efb.mt-xxl-4{margin-top:1.5rem!important}.efb.mt-xxl-5{margin-top:3rem!important}.efb.mt-xxl-auto{margin-top:auto!important}.efb.me-xxl-0{margin-right:0!important}.efb.me-xxl-1{margin-right:.25rem!important}.efb.me-xxl-2{margin-right:.5rem!important}.efb.me-xxl-3{margin-right:1rem!important}.efb.me-xxl-4{margin-right:1.5rem!important}.efb.me-xxl-5{margin-right:3rem!important}.efb.me-xxl-auto{margin-right:auto!important}.efb.mb-xxl-0{margin-bottom:0!important}.efb.mb-xxl-1{margin-bottom:.25rem!important}.efb.mb-xxl-2{margin-bottom:.5rem!important}.efb.mb-xxl-3{margin-bottom:1rem!important}.efb.mb-xxl-4{margin-bottom:1.5rem!important}.efb.mb-xxl-5{margin-bottom:3rem!important}.efb.mb-xxl-auto{margin-bottom:auto!important}.efb.ms-xxl-0{margin-left:0!important}.efb.ms-xxl-1{margin-left:.25rem!important}.efb.ms-xxl-2{margin-left:.5rem!important}.efb.ms-xxl-3{margin-left:1rem!important}.efb.ms-xxl-4{margin-left:1.5rem!important}.efb.ms-xxl-5{margin-left:3rem!important}.efb.ms-xxl-auto{margin-left:auto!important}.efb.p-xxl-0{padding:0!important}.efb.p-xxl-1{padding:.25rem!important}.efb.p-xxl-2{padding:.5rem!important}.efb.p-xxl-3{padding:1rem!important}.efb.p-xxl-4{padding:1.5rem!important}.efb.p-xxl-5{padding:3rem!important}.efb.px-xxl-0{padding-right:0!important;padding-left:0!important}.efb.px-xxl-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-xxl-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-xxl-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-xxl-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-xxl-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-xxl-0{padding-top:0!important;padding-bottom:0!important}.efb.py-xxl-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-xxl-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-xxl-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-xxl-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-xxl-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-xxl-0{padding-top:0!important}.efb.pt-xxl-1{padding-top:.25rem!important}.efb.pt-xxl-2{padding-top:.5rem!important}.efb.pt-xxl-3{padding-top:1rem!important}.efb.pt-xxl-4{padding-top:1.5rem!important}.efb.pt-xxl-5{padding-top:3rem!important}.efb.pe-xxl-0{padding-right:0!important}.efb.pe-xxl-1{padding-right:.25rem!important}.efb.pe-xxl-2{padding-right:.5rem!important}.efb.pe-xxl-3{padding-right:1rem!important}.efb.pe-xxl-4{padding-right:1.5rem!important}.efb.pe-xxl-5{padding-right:3rem!important}.efb.pb-xxl-0{padding-bottom:0!important}.efb.pb-xxl-1{padding-bottom:.25rem!important}.efb.pb-xxl-2{padding-bottom:.5rem!important}.efb.pb-xxl-3{padding-bottom:1rem!important}.efb.pb-xxl-4{padding-bottom:1.5rem!important}.efb.pb-xxl-5{padding-bottom:3rem!important}.efb.ps-xxl-0{padding-left:0!important}.efb.ps-xxl-1{padding-left:.25rem!important}.efb.ps-xxl-2{padding-left:.5rem!important}.efb.ps-xxl-3{padding-left:1rem!important}.efb.ps-xxl-4{padding-left:1.5rem!important}.efb.ps-xxl-5{padding-left:3rem!important}.efb.text-xxl-start{text-align:left!important}.efb.text-xxl-end{text-align:right!important}.efb.text-xxl-center{text-align:center!important}}@media (min-width:1200px){}@media print{.efb.d-print-inline{display:inline!important}.efb.d-print-inline-block{display:inline-block!important}.efb.d-print-block{display:block!important}.efb.d-print-grid{display:grid!important}.efb.d-print-table{display:table!important}.efb.d-print-table-row{display:table-row!important}.efb.d-print-table-cell{display:table-cell!important}.efb.d-print-flex{display:flex!important}.efb.d-print-inline-flex{display:inline-flex!important}.efb.d-print-none{display:none!important}}label input[type='radio'].efb{visibility:hidden}
		</style>
		";
	}
	public function bootstrap_style_efb_($w){
				return  '
				<!-- styleEfB bootstrap -->
			<style>
			@charset "UTF-8";:root{--bs-blue:#0d6efd;--bs-indigo:#6610f2;--bs-purple:#6f42c1;--bs-pink:#d63384;--bs-red:#dc3545;--bs-orange:#fd7e14;--bs-yellow:#ffc107;--bs-green:#198754;--bs-teal:#20c997;--bs-cyan:#0dcaf0;--bs-white:#fff;--bs-gray:#6c757d;--bs-gray-dark:#343a40;--bs-primary:#0d6efd;--bs-secondary:#6c757d;--bs-success:#198754;--bs-info:#0dcaf0;--bs-warning:#ffc107;--bs-danger:#dc3545;--bs-light:#f8f9fa;--bs-dark:#212529;--bs-gradient:linear-gradient(180deg,rgba(255,255,255,.15),rgba(255,255,255,0))}.efb,.efb::after,.efb::before{box-sizing:border-box}@media (prefers-reduced-motion:no-preference){:root.efb{scroll-behavior:smooth}}hr .efb{margin:1rem 0;color:inherit;background-color:currentColor;border:0;opacity:.25}hr .efb:not([size]){height:1px}.efb.h1,.efb.h2,.efb.h3,.efb.h4,.efb.h5,.efb.h6,h1.efb,h2.efb,h3.efb,h4.efb,h5.efb,h6.efb{margin-top:0;margin-bottom:.5rem;font-weight:500;line-height:1.2}.efb.h1,h1.efb{font-size:calc(1.375rem + 1.5vw)}@media (min-width:1200px){.efb.h1,h1.efb{font-size:2.5rem}}.efb.h2,h2.efb{font-size:calc(1.325rem + .9vw)}@media (min-width:1200px){.h2.efb,h2.efb{font-size:2rem}}.efb.h3,h3.efb{font-size:calc(1.3rem + .6vw)}@media (min-width:1200px){.efb.h3,h3.efb{font-size:1.75rem}}.efb.h4,h4.efb{font-size:calc(1.275rem + .3vw)}@media (min-width:1200px){.h4.efb,h4.efb{font-size:1.5rem}}.efb.h5,h5.efb{font-size:1.25rem}.efb.h6,h6.efb{font-size:1rem}p.efb{margin-top:0;margin-bottom:1rem}abbr.efb[data-bs-original-title],abbr[title].efb{-webkit-text-decoration:underline dotted;text-decoration:underline dotted;cursor:help;-webkit-text-decoration-skip-ink:none;text-decoration-skip-ink:none}address.efb{margin-bottom:1rem;font-style:normal;line-height:inherit}ol.efb,ul.efb{padding-left:2rem}dl.efb,ol.efb,ul.efb{margin-top:0;margin-bottom:1rem}ol.efb ol.efb,ol.efb ul.efb,ul.efb ol.efb,ul.efb ul.efb{margin-bottom:0}dt.efb{font-weight:700}dd.efb{margin-bottom:.5rem;margin-left:0}blockquote.efb{margin:0 0 1rem}b.efb,strong.efb{font-weight:bolder}.efb.small,small.efb{font-size:.875em}.efb.mark,mark.efb{padding:.2em;background-color:#fcf8e3}sub.efb,sup.efb{position:relative;font-size:.75em;line-height:0;vertical-align:baseline}sub.efb{bottom:-.25em}sup.efb{top:-.5em}a.efb{color:#0d6efd;text-decoration:underline}a.efb:hover{color:#0a58ca}a.efb:not([href]):not([class]),a.efb:not([href]):not([class]):hover{color:inherit;text-decoration:none}code.efb,kbd.efb,pre.efb,samp.efb{font-family:var(--bs-font-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace);font-size:1em;direction:ltr;unicode-bidi:bidi-override}pre.efb{display:block;margin-top:0;margin-bottom:1rem;overflow:auto;font-size:.875em}pre code.efb{font-size:inherit;color:inherit;word-break:normal}code.efb{font-size:.875em;color:#d63384;word-wrap:break-word}a.efb>code{color:inherit}kbd.efb{padding:.2rem .4rem;font-size:.875em;color:#fff;background-color:#212529;border-radius:.2rem}kbd.efb kbd{padding:0;font-size:1em;font-weight:700}figure.efb{margin:0 0 1rem}img.efb,svg.efb{vertical-align:middle}table.efb{caption-side:bottom;border-collapse:collapse}caption.efb{padding-top:.5rem;padding-bottom:.5rem;color:#6c757d;text-align:left}th.efb{text-align:inherit;text-align:-webkit-match-parent}tbody.efb,td.efb,tfoot.efb,th.efb,thead.efb,tr.efb{border-color:inherit;border-style:solid;border-width:0}label.efb{display:inline-block}button.efb{border-radius:0}button.efb:focus:not(:focus-visible){outline:0}button.efb,input.efb,optgroup.efb,select.efb,textarea.efb{margin:0;font-family:inherit;font-size:inherit;line-height:inherit;color:#a5a3d1}textarea.efb:focus{box-shadow:0 2px 10px rgba(84,131,207,.25)!important;color:#a5a3d1}button.efb,select.efb{text-transform:none}[role=button]{cursor:pointer}select.efb{word-wrap:normal}select.efb:disabled{opacity:1}[list].efb::-webkit-calendar-picker-indicator{display:none}[type=button],[type=reset],[type=submit],button.efb{-webkit-appearance:button}[type=button]:not(:disabled) .efb,[type=reset]:not(:disabled) .efb,[type=submit]:not(:disabled) .efb,button:not(:disabled) .efb{cursor:pointer}.efb::-moz-focus-inner{padding:0;border-style:none}textarea.efb{resize:vertical}fieldset.efb{min-width:0;padding:0;margin:0;border:0}legend.efb{float:left;width:100%;padding:0;margin-bottom:.5rem;font-size:calc(1.275rem + .3vw);line-height:inherit}@media (min-width:1200px){legend.efb{font-size:1.5rem}}legend.efb+*{clear:left}.efb::-webkit-datetime-edit-day-field,.efb::-webkit-datetime-edit-fields-wrapper,.efb::-webkit-datetime-edit-hour-field,.efb::-webkit-datetime-edit-minute,.efb::-webkit-datetime-edit-month-field,.efb::-webkit-datetime-edit-text,.efb::-webkit-datetime-edit-year-field{padding:0}.efb::-webkit-inner-spin-button{height:auto}[type=search] .efb{outline-offset:-2px;-webkit-appearance:textfield}.efb::-webkit-search-decoration{-webkit-appearance:none}.efb::-webkit-color-swatch-wrapper{padding:0}.efb::file-selector-button{font:inherit}.efb::-webkit-file-upload-button{font:inherit;-webkit-appearance:button}output.efb{display:inline-block}iframe.efb{border:0}summary.efb{display:list-item;cursor:pointer}progress.efb{vertical-align:baseline}[hidden]{display:none!important}.efb.lead{font-size:1.25rem;font-weight:300}.efb.display-1{font-size:calc(1.625rem + 4.5vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-1{font-size:5rem}}.efb.display-2{font-size:calc(1.575rem + 3.9vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-2{font-size:4.5rem}}.efb.display-3{font-size:calc(1.525rem + 3.3vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-3{font-size:4rem}}.efb.display-4{font-size:calc(1.475rem + 2.7vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-4{font-size:3.5rem}}.efb.display-5{font-size:calc(1.425rem + 2.1vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-5{font-size:3rem}}.efb.display-6{font-size:calc(1.375rem + 1.5vw);font-weight:300;line-height:1.2}@media (min-width:1200px){.efb.display-6{font-size:2.5rem}}.efb.list-unstyled{padding-left:0;list-style:none}.efb.list-inline{padding-left:0;list-style:none}.efb.list-inline-item{display:inline-block}.efb.list-inline-item:not(:last-child){margin-right:.5rem}.efb.initialism{font-size:.875em;text-transform:uppercase}.efb.blockquote{margin-bottom:1rem;font-size:1.25rem}.efb.blockquote>:last-child{margin-bottom:0}.efb.blockquote-footer{margin-top:-1rem;margin-bottom:1rem;font-size:.875em;color:#6c757d}.efb.blockquote-footer::before{content:"— "}.efb.img-fluid{max-width:100%;height:auto}.efb.img-thumbnail{padding:.25rem;background-color:#fff;border:1px solid #dee2e6;border-radius:.25rem;max-width:100%;height:auto}.efb.figure{display:inline-block}.efb.figure-img{margin-bottom:.5rem;line-height:1}.efb.figure-caption{font-size:.875em;color:#6c757d}.efb.container,.efb.container-fluid,.efb.container-lg,.efb.container-md,.efb.container-sm,.efb.container-xl,.efb.container-xxl{width:100%;padding-right:var(--bs-gutter-x,.75rem);padding-left:var(--bs-gutter-x,.75rem);margin-right:auto;margin-left:auto}@media (min-width:576px){.efb.container,.efb.container-sm{max-width:540px}}@media (min-width:768px){.efb.container,.efb.container-md,.efb.container-sm{max-width:720px}}@media (min-width:992px){.efb.container,.efb.container-lg,.efb.container-md,.efb.container-sm{max-width:960px}}@media (min-width:1200px){.efb.container,.efb.container-lg,.efb.container-md,.efb.container-sm,.efb.container-xl{max-width:1140px}}@media (min-width:1400px){.efb.container,.efb.container-lg,.efb.container-md,.efb.container-sm,.efb.container-xl,.efb.container-xxl{max-width:1320px}}.row.efb{--bs-gutter-x:1.5rem;--bs-gutter-y:0;display:flex;flex-wrap:wrap;margin-top:calc(var(--bs-gutter-y) * -1);margin-right:calc(var(--bs-gutter-x)/ -2);margin-left:calc(var(--bs-gutter-x)/ -2)}.efb.row>*{flex-shrink:0;width:100%;max-width:100%;padding-right:calc(var(--bs-gutter-x)/ 2);padding-left:calc(var(--bs-gutter-x)/ 2);margin-top:var(--bs-gutter-y)}.efb.col{flex:1 0 0%}.efb.row-cols-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-1>*{flex:0 0 auto;width:100%}.efb.row-cols-2>*{flex:0 0 auto;width:50%}.efb.row-cols-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-4>*{flex:0 0 auto;width:25%}.efb.row-cols-5>*{flex:0 0 auto;width:20%}.efb.row-cols-6>*{flex:0 0 auto;width:16.6666666667%}.col-auto{flex:0 0 auto;width:auto}.efb.col-1{flex:0 0 auto;width:8.3333333333%}.efb.col-2{flex:0 0 auto;width:16.6666666667%}.efb.efb-col-3{flex:0 0 auto;width:25%}.efb.col-4{flex:0 0 auto;width:33.3333333333%}.efb.col-5{flex:0 0 auto;width:41.6666666667%}.efb.col-6{flex:0 0 auto;width:50%}.efb.col-7{flex:0 0 auto;width:58.3333333333%}.efb.col-8{flex:0 0 auto;width:66.6666666667%}.efb.col-9{flex:0 0 auto;width:75%}.efb.col-10{flex:0 0 auto;width:83.3333333333%}.efb.col-11{flex:0 0 auto;width:91.6666666667%}.efb.col-12{flex:0 0 auto;width:100%}.efb.offset-1{margin-left:8.3333333333%}.efb.offset-2{margin-left:16.6666666667%}.efb.offset-3{margin-left:25%}.efb.offset-4{margin-left:33.3333333333%}.efb.offset-5{margin-left:41.6666666667%}.efb.offset-6{margin-left:50%}.efb.offset-7{margin-left:58.3333333333%}.efb.offset-8{margin-left:66.6666666667%}.efb.offset-9{margin-left:75%}.efb.offset-10{margin-left:83.3333333333%}.efb.offset-11{margin-left:91.6666666667%}.efb.g-0,.efb.gx-0{--bs-gutter-x:0}.efb.g-0,.efb.gy-0{--bs-gutter-y:0}.efb.g-1,.efb.gx-1{--bs-gutter-x:.25rem}.efb.g-1,.efb.gy-1{--bs-gutter-y:.25rem}.efb.g-2,.efb.gx-2{--bs-gutter-x:.5rem}.efb.g-2,.efb.gy-2{--bs-gutter-y:.5rem}.efb.g-3,.efb.gx-3{--bs-gutter-x:1rem}.efb.g-3,.efb.gy-3{--bs-gutter-y:1rem}.efb.g-4,.efb.gx-4{--bs-gutter-x:1.5rem}.efb.g-4,.efb.gy-4{--bs-gutter-y:1.5rem}.efb.g-5,.efb.gx-5{--bs-gutter-x:3rem}.efb.g-5,.efb.gy-5{--bs-gutter-y:3rem}@media (min-width:576px){.efb.col-sm{flex:1 0 0%}.efb.row-cols-sm-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-sm-1>*{flex:0 0 auto;width:100%}.efb.row-cols-sm-2>*{flex:0 0 auto;width:50%}.efb.row-cols-sm-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-sm-4>*{flex:0 0 auto;width:25%}.efb.row-cols-sm-5>*{flex:0 0 auto;width:20%}.efb.row-cols-sm-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-sm-auto{flex:0 0 auto;width:auto}.efb.col-sm-1{flex:0 0 auto;width:8.3333333333%}.efb.col-sm-2{flex:0 0 auto;width:16.6666666667%}.efb.col-sm-3{flex:0 0 auto;width:25%}.efb.col-sm-4{flex:0 0 auto;width:33.3333333333%}.efb.col-sm-5{flex:0 0 auto;width:41.6666666667%}.efb.col-sm-6{flex:0 0 auto;width:50%}.efb.col-sm-7{flex:0 0 auto;width:58.3333333333%}.efb.col-sm-8{flex:0 0 auto;width:66.6666666667%}.efb.col-sm-9{flex:0 0 auto;width:75%}.efb.col-sm-10{flex:0 0 auto;width:83.3333333333%}.efb.col-sm-11{flex:0 0 auto;width:91.6666666667%}.efb.col-sm-12{flex:0 0 auto;width:100%}}@media (min-width:768px){.efb.col-md{flex:1 0 0%}.efb.row-cols-md-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-md-1>*{flex:0 0 auto;width:100%}.efb.row-cols-md-2>*{flex:0 0 auto;width:50%}.efb.row-cols-md-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-md-4>*{flex:0 0 auto;width:25%}.efb.row-cols-md-5>*{flex:0 0 auto;width:20%}.efb.row-cols-md-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-md-auto{flex:0 0 auto;width:auto}.efb.col-md-1{flex:0 0 auto;width:8.3333333333%}.efb.col-md-2{flex:0 0 auto;width:16.6666666667%}.efb.col-md-3{flex:0 0 auto;width:25%}.efb.col-md-4{flex:0 0 auto;width:33.3333333333%}.efb.col-md-5{flex:0 0 auto;width:41.6666666667%}.efb.col-md-6{flex:0 0 auto;width:50%}.efb.col-md-7{flex:0 0 auto;width:58.3333333333%}.efb.col-md-8{flex:0 0 auto;width:66.6666666667%}.efb.col-md-9{flex:0 0 auto;width:75%}.efb.col-md-10{flex:0 0 auto;width:83.3333333333%}.efb.col-md-11{flex:0 0 auto;width:91.6666666667%}.efb.col-md-12{flex:0 0 auto;width:100%}}@media (min-width:992px){.efb.col-lg{flex:1 0 0%}.efb.row-cols-lg-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-lg-1>*{flex:0 0 auto;width:100%}.efb.row-cols-lg-2>*{flex:0 0 auto;width:50%}.efb.row-cols-lg-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-lg-4>*{flex:0 0 auto;width:25%}.efb.row-cols-lg-5>*{flex:0 0 auto;width:20%}.efb.row-cols-lg-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-lg-auto{flex:0 0 auto;width:auto}.efb.col-lg-1{flex:0 0 auto;width:8.3333333333%}.efb.col-lg-2{flex:0 0 auto;width:16.6666666667%}.efb.col-lg-3{flex:0 0 auto;width:25%}.efb.col-lg-4{flex:0 0 auto;width:33.3333333333%}.efb.col-lg-5{flex:0 0 auto;width:41.6666666667%}.efb.col-lg-6{flex:0 0 auto;width:50%}.efb.col-lg-7{flex:0 0 auto;width:58.3333333333%}.efb.col-lg-8{flex:0 0 auto;width:66.6666666667%}.efb.col-lg-9{flex:0 0 auto;width:75%}.efb.col-lg-10{flex:0 0 auto;width:83.3333333333%}.efb.col-lg-11{flex:0 0 auto;width:91.6666666667%}.efb.col-lg-12{flex:0 0 auto;width:100%}}@media (min-width:1200px){.efb.col-xl{flex:1 0 0%}.efb.row-cols-xl-auto>*{flex:0 0 auto;width:auto}.efb.row-cols-xl-1>*{flex:0 0 auto;width:100%}.efb.row-cols-xl-2>*{flex:0 0 auto;width:50%}.efb.row-cols-xl-3>*{flex:0 0 auto;width:33.3333333333%}.efb.row-cols-xl-4>*{flex:0 0 auto;width:25%}.efb.row-cols-xl-5>*{flex:0 0 auto;width:20%}.efb.row-cols-xl-6>*{flex:0 0 auto;width:16.6666666667%}.efb.col-xl-auto{flex:0 0 auto;width:auto}.efb.col-xl-1{flex:0 0 auto;width:8.3333333333%}.efb.col-xl-2{flex:0 0 auto;width:16.6666666667%}.efb.col-xl-3{flex:0 0 auto;width:25%}.efb.col-xl-4{flex:0 0 auto;width:33.3333333333%}.efb.col-xl-5{flex:0 0 auto;width:41.6666666667%}.efb.col-xl-6{flex:0 0 auto;width:50%}.efb.col-xl-7{flex:0 0 auto;width:58.3333333333%}.efb.col-xl-8{flex:0 0 auto;width:66.6666666667%}.efb.col-xl-9{flex:0 0 auto;width:75%}.efb.col-xl-10{flex:0 0 auto;width:83.3333333333%}.efb.col-xl-11{flex:0 0 auto;width:91.6666666667%}.efb.col-xl-12{flex:0 0 auto;width:100%}}.efb.table{--bs-table-bg:transparent;--bs-table-accent-bg:transparent;--bs-table-striped-color:#212529;--bs-table-striped-bg:rgba(0,0,0,.05);--bs-table-active-color:#212529;--bs-table-active-bg:rgba(0,0,0,.1);--bs-table-hover-color:#212529;--bs-table-hover-bg:rgba(0,0,0,.075);width:100%;margin-bottom:1rem;color:#212529;vertical-align:top;border-color:#dee2e6;border-left:none;border-right:none;border-bottom:none}.efb.table>:not(caption)>*>*{padding:.5rem .5rem;background-color:var(--bs-table-bg);border-bottom-width:1px;box-shadow:inset 0 0 0 9999px var(--bs-table-accent-bg)}.efb.table>tbody{vertical-align:inherit}.efb.table>thead{vertical-align:bottom}.efb.table>:not(:last-child)>:last-child>*{border-bottom-color:currentColor}.efb.caption-top{caption-side:top}.efb.form-label{margin-bottom:.5rem}.efb.col-form-label{padding-top:calc(.375rem + 1px);padding-bottom:calc(.375rem + 1px);margin-bottom:0;font-size:inherit;line-height:1.5}.efb.col-form-label-lg{padding-top:calc(.5rem + 1px);padding-bottom:calc(.5rem + 1px);font-size:1.25rem}.efb.col-form-label-sm{padding-top:calc(.25rem + 1px);padding-bottom:calc(.25rem + 1px);font-size:.875rem}.efb.form-control{display:block;width:100%;padding:.375rem .75rem;font-size:1rem;font-weight:400;line-height:1.5;color:#212529;background-color:#fff;background-clip:padding-box;border:1px solid #ced4da;-webkit-appearance:none;-moz-appearance:none;appearance:none;border-radius:.25rem;transition:border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-control{transition:none}}.efb.form-control[type=file]{overflow:hidden}.efb.form-control[type=file]:not(:disabled):not([readonly]){cursor:pointer}.efb.form-control:focus{color:#212529;background-color:#fff;border-color:#86b7fe;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-control::-webkit-date-and-time-value{height:1.5em}.efb.form-control::-moz-placeholder{color:#6c757d;opacity:1}.efb.form-control::placeholder{color:#6c757d;opacity:1}.efb.form-control:disabled,.efb.form-control[readonly]{background-color:#e9ecef;opacity:1}.efb.form-control::file-selector-button{padding:.375rem .75rem;margin:-.375rem -.75rem;-webkit-margin-end:.75rem;margin-inline-end:.75rem;color:#212529;background-color:#e9ecef;pointer-events:none;border-color:inherit;border-style:solid;border-width:0;border-inline-end-width:1px;border-radius:0;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-control::file-selector-button{transition:none}}.efb.form-control:hover:not(:disabled):not([readonly])::file-selector-button{background-color:#dde0e3}.efb.form-control::-webkit-file-upload-button{padding:.375rem .75rem;margin:-.375rem -.75rem;-webkit-margin-end:.75rem;margin-inline-end:.75rem;color:#212529;background-color:#e9ecef;pointer-events:none;border-color:inherit;border-style:solid;border-width:0;border-inline-end-width:1px;border-radius:0;-webkit-transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-control::-webkit-file-upload-button{-webkit-transition:none;transition:none}}.efb.form-control:hover:not(:disabled):not([readonly])::-webkit-file-upload-button{background-color:#dde0e3}.efb.form-control-plaintext{display:block;width:100%;padding:.375rem 0;margin-bottom:0;line-height:1.5;color:#212529;background-color:transparent;border:solid transparent;border-width:1px 0}.efb.form-control-plaintext.efb.form-control-lg,.efb.form-control-plaintext.efb.form-control-sm{padding-right:0;padding-left:0}.efb.form-control-sm{min-height:calc(1.5em + .5rem + 2px);padding:.25rem .5rem;font-size:.875rem;border-radius:.2rem}.efb.form-control-sm::file-selector-button{padding:.25rem .5rem;margin:-.25rem -.5rem;-webkit-margin-end:.5rem;margin-inline-end:.5rem}.efb.form-control-sm::-webkit-file-upload-button{padding:.25rem .5rem;margin:-.25rem -.5rem;-webkit-margin-end:.5rem;margin-inline-end:.5rem}.efb.form-control-lg{min-height:calc(1.5em + 1rem + 2px);padding:.5rem 1rem;font-size:1.25rem;border-radius:.3rem}.efb.form-control-lg::file-selector-button{padding:.5rem 1rem;margin:-.5rem -1rem;-webkit-margin-end:1rem;margin-inline-end:1rem}.efb.form-control-lg::-webkit-file-upload-button{padding:.5rem 1rem;margin:-.5rem -1rem;-webkit-margin-end:1rem;margin-inline-end:1rem}textarea.efb.form-control{min-height:calc(1.5em + .75rem + 2px)}textarea.efb.form-control-sm{min-height:calc(1.5em + .5rem + 2px)}textarea.efb.form-control-lg{min-height:calc(1.5em + 1rem + 2px)}.efb.form-control-color{max-width:3rem;height:auto;padding:.375rem}.efb.form-control-color:not(:disabled):not([readonly]){cursor:pointer}.efb.form-control-color::-moz-color-swatch{height:1.5em;border-radius:.25rem}.efb.form-control-color::-webkit-color-swatch{height:1.5em;border-radius:.25rem}.efb.form-select{display:block;width:100%;padding:.375rem 2.25rem .375rem .75rem;font-size:1rem;font-weight:400;line-height:1.5;color:#212529;background-color:#fff;background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 16 16\'%3e%3cpath fill=\'none\' stroke=\'%23343a40\' stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M2 5l6 6 6-6\'/%3e%3c/svg%3e");background-repeat:no-repeat;background-position:right .75rem center;background-size:16px 12px;border:1px solid #ced4da;border-radius:.25rem;-webkit-appearance:none;-moz-appearance:none;appearance:none}.efb.form-select:focus{border-color:#86b7fe;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-select[multiple],.efb.form-select[size]:not([size="1"]){padding-right:.75rem;background-image:none}.efb.form-select:disabled{background-color:#e9ecef}.efb.form-select:-moz-focusring{color:transparent;text-shadow:0 0 0 #212529}.efb.form-select-sm{padding-top:.25rem;padding-bottom:.25rem;padding-left:.5rem;font-size:.875rem}.efb.form-select-lg{padding-top:.5rem;padding-bottom:.5rem;padding-left:1rem;font-size:1.25rem}.efb.form-check{display:flex;min-height:1.5rem;margin-bottom:.125rem;align-items:center;}.efb.form-check .efb.form-check-input{float:left}.efb.form-check-input{width:1em;height:1em;margin-top:.25em;vertical-align:top;background-color:#fff;background-repeat:no-repeat;background-position:center;background-size:contain;border:1px solid rgba(0,0,0,.25);-webkit-appearance:none;-moz-appearance:none;appearance:none;-webkit-print-color-adjust:exact;color-adjust:exact}.efb.form-check-input[type=checkbox]{border-radius:.25em}.efb.form-check-input[type=radio]{border-radius:50%}.efb.form-check-input:active{filter:brightness(90%)}.efb.form-check-input:focus{border-color:#86b7fe;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-check-input:checked{background-color:#0d6efd;border-color:#0d6efd}.efb.form-check-input:checked[type=checkbox]{background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 20 20\'%3e%3cpath fill=\'none\' stroke=\'%23fff\' stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'3\' d=\'M6 10l3 3l6-6\'/%3e%3c/svg%3e")}.efb.form-check-input:checked[type=radio]{background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'-4 -4 8 8\'%3e%3ccircle r=\'2\' fill=\'%23fff\'/%3e%3c/svg%3e")}.efb.form-check-input[type=checkbox]:indeterminate{background-color:#0d6efd;border-color:#0d6efd;background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 20 20\'%3e%3cpath fill=\'none\' stroke=\'%23fff\' stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'3\' d=\'M6 10h8\'/%3e%3c/svg%3e")}.efb.form-check-input:disabled{pointer-events:none;filter:none;opacity:.5}.efb.form-check-input:disabled~.form-check-label,.efb.form-check-input[disabled]~.form-check-label{opacity:.5}.efb.form-switch{padding-left:2.5em}.efb.form-switch .efb.form-check-input{width:2em;margin-left:-2.5em;background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'-4 -4 8 8\'%3e%3ccircle r=\'3\' fill=\'rgba%280,0,0,.25%29\'/%3e%3c/svg%3e");background-position:left center;border-radius:2em;transition:background-position .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.form-switch .efb.form-check-input{transition:none}}.efb.form-switch .efb.form-check-input:focus{background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'-4 -4 8 8\'%3e%3ccircle r=\'3\' fill=\'%2386b7fe\'/%3e%3c/svg%3e")}.efb.form-switch .efb.form-check-input:checked{background-position:right center;background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'-4 -4 8 8\'%3e%3ccircle r=\'3\' fill=\'%23fff\'/%3e%3c/svg%3e")}.efb.btn-check{position:absolute;clip:rect(0,0,0,0);pointer-events:none}.efb.btn-check:disabled+.efb.btn,.efb.btn-check[disabled]+.efb.btn{pointer-events:none;filter:none;opacity:.65}.efb.form-range{width:100%;height:1.5rem;padding:0;background-color:transparent;-webkit-appearance:none;-moz-appearance:none;appearance:none}.efb.form-range:focus{outline:0}.efb.form-range:focus::-webkit-slider-thumb{box-shadow:0 0 0 1px #fff,0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-range:focus::-moz-range-thumb{box-shadow:0 0 0 1px #fff,0 0 0 .25rem rgba(13,110,253,.25)}.efb.form-range::-moz-focus-outer{border:0}.efb.form-range::-webkit-slider-thumb{width:1rem;height:1rem;margin-top:-.25rem;background-color:#0d6efd;border:0;border-radius:1rem;-webkit-transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;-webkit-appearance:none;appearance:none}@media (prefers-reduced-motion:reduce){.efb.form-range::-webkit-slider-thumb{-webkit-transition:none;transition:none}}.efb.form-range::-webkit-slider-thumb:active{background-color:#b6d4fe}.efb.form-range::-webkit-slider-runnable-track{width:100%;height:.5rem;color:transparent;cursor:pointer;background-color:#dee2e6;border-color:transparent;border-radius:1rem}.efb.form-range::-moz-range-thumb{width:1rem;height:1rem;background-color:#0d6efd;border:0;border-radius:1rem;-moz-transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;transition:background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out;-moz-appearance:none;appearance:none}@media (prefers-reduced-motion:reduce){.efb.form-range::-moz-range-thumb{-moz-transition:none;transition:none}}.efb.form-range::-moz-range-thumb:active{background-color:#b6d4fe}.efb.form-range::-moz-range-track{width:100%;height:.5rem;color:transparent;cursor:pointer;background-color:#dee2e6;border-color:transparent;border-radius:1rem}.efb.form-range:disabled{pointer-events:none}.efb.form-range:disabled::-webkit-slider-thumb{background-color:#adb5bd}.efb.form-range:disabled::-moz-range-thumb{background-color:#adb5bd}.efb.input-group{position:relative;display:flex;flex-wrap:wrap;align-items:stretch;width:100%}.efb.input-group>.efb.form-control,.efb.input-group>.efb.form-select{position:relative;flex:1 1 auto;width:1%;min-width:0}.efb.input-group>.efb.form-control:focus,.efb.input-group>.efb.form-select:focus{z-index:3}.efb.input-group .efb.btn{position:relative;z-index:2}.efb.input-group .efb.btn:focus{z-index:3}.efb.input-group-text{display:flex;align-items:center;padding:.375rem .75rem;font-size:1rem;font-weight:400;line-height:1.5;color:#212529;text-align:center;white-space:nowrap;background-color:#e9ecef;border:1px solid #ced4da;border-radius:.25rem}.efb.input-group-lg>.efb.btn,.efb.input-group-lg>.efb.form-control,.efb.input-group-lg>.efb.form-select,.efb.input-group-lg>.efb.input-group-text{padding:.5rem 1rem;font-size:1.25rem;border-radius:.3rem}.efb.input-group-sm>.efb.btn,.efb.input-group-sm>.efb.form-control,.efb.input-group-sm>.efb.form-select,.efb.input-group-sm>.efb.input-group-text{padding:.25rem .5rem;font-size:.875rem;border-radius:.2rem}.efb.input-group-lg>.efb.form-select,.efb.input-group-sm>.efb.form-select{padding-right:3rem}.efb.input-group:not(.has-validation)>.efb.dropdown-toggle:nth-last-child(n+3),.efb.input-group:not(.has-validation)>:not(:last-child):not(.efb.dropdown-toggle):not(.efb.dropdown-menu){border-top-right-radius:0;border-bottom-right-radius:0}.efb.input-group.has-validation>.efb.dropdown-toggle:nth-last-child(n+4),.efb.input-group.has-validation>:nth-last-child(n+3):not(.efb.dropdown-toggle):not(.efb.dropdown-menu){border-top-right-radius:0;border-bottom-right-radius:0}.efb.input-group>:not(:first-child):not(.efb.dropdown-menu):not(.valid-tooltip):not(.valid-feedback):not(.efb.invalid-tooltip):not(.efb.invalid-feedback){margin-left:-1px;border-top-left-radius:0;border-bottom-left-radius:0}.efb.valid-feedback{display:none;width:100%;margin-top:.25rem;font-size:.875em;color:#198754}.efb.valid-tooltip{position:absolute;top:100%;z-index:5;display:none;max-width:100%;padding:.25rem .5rem;margin-top:.1rem;font-size:.875rem;color:#fff;background-color:rgba(25,135,84,.9);border-radius:.25rem}.efb.is-valid~.efb.valid-feedback,.efb.was-validated:valid~.efb.valid-feedback,.efb.was-validated:valid~{display:block}.efb.form-control.is-valid,.efb.was-validated .efb.form-control:valid{border-color:#198754;padding-right:calc(1.5em + .75rem);background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 8 8\'%3e%3cpath fill=\'%23198754\' d=\'M2.3 6.73L.6 4.53c-.4-1.04.46-1.4 1.1-.8l1.1 1.4 3.4-3.8c.6-.63 1.6-.27 1.2.7l-4 4.6c-.43.5-.8.4-1.1.1z\'/%3e%3c/svg%3e");background-repeat:no-repeat;background-position:right calc(.375em + .1875rem) center;background-size:calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-control.is-valid:focus,.efb.was-validated .efb.form-control:valid:focus{border-color:#198754;box-shadow:0 0 0 .25rem rgba(25,135,84,.25)}.efb.was-validated textarea.efb.form-control:valid,textarea.efb.form-control.is-valid{padding-right:calc(1.5em + .75rem);background-position:top calc(.375em + .1875rem) right calc(.375em + .1875rem)}.efb.form-select.is-valid,.efb.was-validated .efb.form-select:valid{border-color:#198754}.efb.form-select.is-valid:not([multiple]):not([size]),.efb.form-select.is-valid:not([multiple])[size="1"],.efb.was-validated .efb.form-select:valid:not([multiple]):not([size]),.efb.was-validated .efb.form-select:valid:not([multiple])[size="1"]{padding-right:4.125rem;background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 16 16\'%3e%3cpath fill=\'none\' stroke=\'%23343a40\' stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M2 5l6 6 6-6\'/%3e%3c/svg%3e"),url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 8 8\'%3e%3cpath fill=\'%23198754\' d=\'M2.3 6.73L.6 4.53c-.4-1.04.46-1.4 1.1-.8l1.1 1.4 3.4-3.8c.6-.63 1.6-.27 1.2.7l-4 4.6c-.43.5-.8.4-1.1.1z\'/%3e%3c/svg%3e");background-position:right .75rem center,center right 2.25rem;background-size:16px 12px,calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-select.is-valid:focus,.efb.was-validated .efb.form-select:valid:focus{border-color:#198754;box-shadow:0 0 0 .25rem rgba(25,135,84,.25)}.efb.form-check-input.is-valid,.efb.was-validated .efb.form-check-input:valid{border-color:#198754}.efb.form-check-input.is-valid:checked,.efb.was-validated .efb.form-check-input:valid:checked{background-color:#198754}.efb.form-check-input.is-valid:focus,.efb.was-validated .efb.form-check-input:valid:focus{box-shadow:0 0 0 .25rem rgba(25,135,84,.25)}.efb.form-check-input.is-valid~.form-check-label,.efb.was-validated .efb.form-check-input:valid{color:#198754}.form-check-inline .efb.form-check-input~.efb.valid-feedback{margin-left:.5em}.efb.input-group .efb.form-control.is-valid,.efb.input-group .efb.form-select.is-valid,.efb.was-validated .efb.input-group .efb.form-control:valid,.efb.was-validated .efb.input-group .efb.form-select:valid{z-index:1}.efb.input-group .efb.form-control.is-valid:focus,.efb.input-group .efb.form-select.is-valid:focus,.efb.was-validated .efb.input-group .efb.form-control:valid:focus,.efb.was-validated .efb.input-group .efb.form-select:valid:focus{z-index:3}.efb.invalid-feedback{display:none;width:100%;margin-top:.25rem;font-size:.875em;color:#dc3545}.efb.invalid-tooltip{position:absolute;top:100%;z-index:5;display:none;max-width:100%;padding:.25rem .5rem;margin-top:.1rem;font-size:.875rem;color:#fff;background-color:rgba(220,53,69,.9);border-radius:.25rem}.efb.is-invalid~.efb.invalid-feedback,.efb.is-invalid~.efb.invalid-tooltip,.efb.was-validated:invalid~.efb.invalid-feedback,.efb.was-validated:invalid~.efb.invalid-tooltip{display:block}.efb.form-control.efb.is-invalid,.efb.was-validated .efb.form-control:invalid{border-color:#dc3545;padding-right:calc(1.5em + .75rem);background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 12 12\' width=\'12\' height=\'12\' fill=\'none\' stroke=\'%23dc3545\'%3e%3ccircle cx=\'6\' cy=\'6\' r=\'4.5\'/%3e%3cpath stroke-linejoin=\'round\' d=\'M5.8 3.6h.4L6 6.5z\'/%3e%3ccircle cx=\'6\' cy=\'8.2\' r=\'.6\' fill=\'%23dc3545\' stroke=\'none\'/%3e%3c/svg%3e");background-repeat:no-repeat;background-position:right calc(.375em + .1875rem) center;background-size:calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-control.efb.is-invalid:focus,.efb.was-validated .efb.form-control:invalid:focus{border-color:#dc3545;box-shadow:0 0 0 .25rem rgba(220,53,69,.25)}.efb.was-validated textarea.efb.form-control:invalid,textarea.efb.form-control.efb.is-invalid{padding-right:calc(1.5em + .75rem);background-position:top calc(.375em + .1875rem) right calc(.375em + .1875rem)}.efb.form-select.efb.is-invalid,.efb.was-validated .efb.form-select:invalid{border-color:#dc3545}.efb.form-select.efb.is-invalid:not([multiple]):not([size]),.efb.form-select.efb.is-invalid:not([multiple])[size="1"],.efb.was-validated .efb.form-select:invalid:not([multiple]):not([size]),.efb.was-validated .efb.form-select:invalid:not([multiple])[size="1"]{padding-right:4.125rem;background-image:url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 16 16\'%3e%3cpath fill=\'none\' stroke=\'%23343a40\' stroke-linecap=\'round\' stroke-linejoin=\'round\' stroke-width=\'2\' d=\'M2 5l6 6 6-6\'/%3e%3c/svg%3e"),url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 12 12\' width=\'12\' height=\'12\' fill=\'none\' stroke=\'%23dc3545\'%3e%3ccircle cx=\'6\' cy=\'6\' r=\'4.5\'/%3e%3cpath stroke-linejoin=\'round\' d=\'M5.8 3.6h.4L6 6.5z\'/%3e%3ccircle cx=\'6\' cy=\'8.2\' r=\'.6\' fill=\'%23dc3545\' stroke=\'none\'/%3e%3c/svg%3e");background-position:right .75rem center,center right 2.25rem;background-size:16px 12px,calc(.75em + .375rem) calc(.75em + .375rem)}.efb.form-select.efb.is-invalid:focus,.efb.was-validated .efb.form-select:invalid:focus{border-color:#dc3545;box-shadow:0 0 0 .25rem rgba(220,53,69,.25)}.efb.form-check-input.efb.is-invalid,.efb.was-validated .efb.form-check-input:invalid{border-color:#dc3545}.efb.form-check-input.efb.is-invalid:checked,.efb.was-validated .efb.form-check-input:invalid:checked{background-color:#dc3545}.efb.form-check-input.efb.is-invalid:focus,.efb.was-validated .efb.form-check-input:invalid:focus{box-shadow:0 0 0 .25rem rgba(220,53,69,.25)}.efb.form-check-input.efb.is-invalid~.form-check-label,.efb.was-validated .efb.form-check-input:invalid~.form-check-label{color:#dc3545}.efb.form-check-inline .efb.form-check-input~.efb.invalid-feedback{margin-left:.5em}.efb.input-group .efb.form-control.efb.is-invalid,.efb.input-group .efb.form-select.efb.is-invalid,.efb.was-validated .efb.input-group .efb.form-control:invalid,.efb.was-validated .efb.input-group .efb.form-select:invalid{z-index:2}.efb.input-group .efb.form-control.efb.is-invalid:focus,.efb.input-group .efb.form-select.efb.is-invalid:focus,.efb.was-validated .efb.input-group .efb.form-control:invalid:focus,.efb.was-validated .efb.input-group .efb.form-select:invalid:focus{z-index:3}.efb.btn{display:inline-block;font-weight:400;line-height:1.5;color:#212529;text-align:center;text-decoration:none;vertical-align:middle;cursor:pointer;-webkit-user-select:none;-moz-user-select:none;user-select:none;background-color:transparent;border:1px solid transparent;padding:.375rem .75rem;font-size:1rem;border-radius:.25rem;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.btn{transition:none}}.efb.btn:hover{color:#212529}.efb.btn-check:focus+.efb.btn,.efb.btn:focus{outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.btn.disabled,.efb.btn:disabled,fieldset:disabled .efb.btn{pointer-events:none;opacity:.65}.efb.btn-primary{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-primary:hover{color:#fff;background-color:#0b5ed7;border-color:#0a58ca}.efb.btn-check:focus+.efb.btn-primary,.efb.btn-primary:focus{color:#fff;background-color:#0b5ed7;border-color:#0a58ca;box-shadow:0 0 0 .25rem rgba(49,132,253,.5)}.efb.btn-check:active+.efb.btn-primary,.efb.btn-check:checked+.efb.btn-primary,.efb.btn-primary.active,.efb.btn-primary:active,.show>.efb.btn-primary.efb.dropdown-toggle{color:#fff;background-color:#0a58ca;border-color:#0a53be}.efb.btn-check:active+.efb.btn-primary:focus,.efb.btn-check:checked+.efb.btn-primary:focus,.efb.btn-primary.active:focus,.efb.btn-primary:active:focus,.show>.efb.btn-primary.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(49,132,253,.5)}.efb.btn-primary.disabled,.efb.btn-primary:disabled{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-secondary{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-secondary:hover{color:#fff;background-color:#5c636a;border-color:#565e64}.efb.btn-check:focus+.efb.btn-secondary,.efb.btn-secondary:focus{color:#fff;background-color:#5c636a;border-color:#565e64;box-shadow:0 0 0 .25rem rgba(130,138,145,.5)}.efb.btn-check:active+.efb.btn-secondary,.efb.btn-check:checked+.efb.btn-secondary,.efb.btn-secondary.active,.efb.btn-secondary:active,.show>.efb.btn-secondary.efb.dropdown-toggle{color:#fff;background-color:#565e64;border-color:#51585e}.efb.btn-check:active+.efb.btn-secondary:focus,.efb.btn-check:checked+.efb.btn-secondary:focus,.efb.btn-secondary.active:focus,.efb.btn-secondary:active:focus,.show>.efb.btn-secondary.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(130,138,145,.5)}.efb.btn-secondary.disabled,.efb.btn-secondary:disabled{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-success{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-success:hover{color:#fff;background-color:#157347;border-color:#146c43}.efb.btn-check:focus+.efb.btn-success,.efb.btn-success:focus{color:#fff;background-color:#157347;border-color:#146c43;box-shadow:0 0 0 .25rem rgba(60,153,110,.5)}.efb.btn-check:active+.efb.btn-success,.efb.btn-check:checked+.efb.btn-success,.efb.btn-success.active,.efb.btn-success:active,.show>.efb.btn-success.efb.dropdown-toggle{color:#fff;background-color:#146c43;border-color:#13653f}.efb.btn-check:active+.efb.btn-success:focus,.efb.btn-check:checked+.efb.btn-success:focus,.efb.btn-success.active:focus,.efb.btn-success:active:focus,.show>.efb.btn-success.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(60,153,110,.5)}.efb.btn-success.disabled,.efb.btn-success:disabled{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-info{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-info:hover{color:#000;background-color:#31d2f2;border-color:#25cff2}.efb.btn-check:focus+.efb.btn-info,.efb.btn-info:focus{color:#000;background-color:#31d2f2;border-color:#25cff2;box-shadow:0 0 0 .25rem rgba(11,172,204,.5)}.efb.btn-check:active+.efb.btn-info,.efb.btn-check:checked+.efb.btn-info,.efb.btn-info.active,.efb.btn-info:active,.show>.efb.btn-info.efb.dropdown-toggle{color:#000;background-color:#3dd5f3;border-color:#25cff2}.efb.btn-check:active+.efb.btn-info:focus,.efb.btn-check:checked+.efb.btn-info:focus,.efb.btn-info.active:focus,.efb.btn-info:active:focus,.show>.efb.btn-info.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(11,172,204,.5)}.efb.btn-info.disabled,.efb.btn-info:disabled{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-warning{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-warning:hover{color:#000;background-color:#ffca2c;border-color:#ffc720}.efb.btn-check:focus+.efb.btn-warning,.efb.btn-warning:focus{color:#000;background-color:#ffca2c;border-color:#ffc720;box-shadow:0 0 0 .25rem rgba(217,164,6,.5)}.efb.btn-check:active+.efb.btn-warning,.efb.btn-check:checked+.efb.btn-warning,.efb.btn-warning.active,.efb.btn-warning:active,.show>.efb.btn-warning.efb.dropdown-toggle{color:#000;background-color:#ffcd39;border-color:#ffc720}.efb.btn-check:active+.efb.btn-warning:focus,.efb.btn-check:checked+.efb.btn-warning:focus,.efb.btn-warning.active:focus,.efb.btn-warning:active:focus,.show>.efb.btn-warning.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(217,164,6,.5)}.efb.btn-warning.disabled,.efb.btn-warning:disabled{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-danger{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-danger:hover{color:#fff;background-color:#bb2d3b;border-color:#b02a37}.efb.btn-check:focus+.efb.btn-danger,.efb.btn-danger:focus{color:#fff;background-color:#bb2d3b;border-color:#b02a37;box-shadow:0 0 0 .25rem rgba(225,83,97,.5)}.efb.btn-check:active+.efb.btn-danger,.efb.btn-check:checked+.efb.btn-danger,.efb.btn-danger.active,.efb.btn-danger:active,.show>.efb.btn-danger.efb.dropdown-toggle{color:#fff;background-color:#b02a37;border-color:#a52834}.efb.btn-check:active+.efb.btn-danger:focus,.efb.btn-check:checked+.efb.btn-danger:focus,.efb.btn-danger.active:focus,.efb.btn-danger:active:focus,.show>.efb.btn-danger.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(225,83,97,.5)}.efb.btn-danger.disabled,.efb.btn-danger:disabled{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-light{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-light:hover{color:#000;background-color:#f9fafb;border-color:#f9fafb}.efb.btn-check:focus+.efb.btn-light,.efb.btn-light:focus{color:#000;background-color:#f9fafb;border-color:#f9fafb;box-shadow:0 0 0 .25rem rgba(211,212,213,.5)}.efb.btn-check:active+.efb.btn-light,.efb.btn-check:checked+.efb.btn-light,.efb.btn-light.active,.efb.btn-light:active,.show>.efb.btn-light.efb.dropdown-toggle{color:#000;background-color:#f9fafb;border-color:#f9fafb}.efb.btn-check:active+.efb.btn-light:focus,.efb.btn-check:checked+.efb.btn-light:focus,.efb.btn-light.active:focus,.efb.btn-light:active:focus,.show>.efb.btn-light.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(211,212,213,.5)}.efb.btn-light.disabled,.efb.btn-light:disabled{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-dark{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-dark:hover{color:#fff;background-color:#1c1f23;border-color:#1a1e21}.efb.btn-check:focus+.efb.btn-dark,.efb.btn-dark:focus{color:#fff;background-color:#1c1f23;border-color:#1a1e21;box-shadow:0 0 0 .25rem rgba(66,70,73,.5)}.efb.btn-check:active+.efb.btn-dark,.efb.btn-check:checked+.efb.btn-dark,.efb.btn-dark.active,.efb.btn-dark:active,.show>.efb.btn-dark.efb.dropdown-toggle{color:#fff;background-color:#1a1e21;border-color:#191c1f}.efb.btn-check:active+.efb.btn-dark:focus,.efb.btn-check:checked+.efb.btn-dark:focus,.efb.btn-dark.active:focus,.efb.btn-dark:active:focus,.show>.efb.btn-dark.efb.dropdown-toggle:focus{box-shadow:0 0 0 .25rem rgba(66,70,73,.5)}.efb.btn-dark.disabled,.efb.btn-dark:disabled{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-outline-primary{color:#0d6efd;border-color:#0d6efd}.efb.btn-outline-primary:hover{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-check:focus+.efb.btn-outline-primary,.efb.btn-outline-primary:focus{box-shadow:0 0 0 .25rem rgba(13,110,253,.5)}.efb.btn-check:active+.efb.btn-outline-primary,.efb.btn-check:checked+.efb.btn-outline-primary,.efb.btn-outline-primary.active,.efb.btn-outline-primary.efb.dropdown-toggle.show,.efb.btn-outline-primary:active{color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.btn-check:active+.efb.btn-outline-primary:focus,.efb.btn-check:checked+.efb.btn-outline-primary:focus,.efb.btn-outline-primary.active:focus,.efb.btn-outline-primary.efb.dropdown-toggle.show:focus,.efb.btn-outline-primary:active:focus{box-shadow:0 0 0 .25rem rgba(13,110,253,.5)}.efb.btn-outline-primary.disabled,.efb.btn-outline-primary:disabled{color:#0d6efd;background-color:transparent}.efb.btn-outline-secondary{color:#6c757d;border-color:#6c757d}.efb.btn-outline-secondary:hover{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-check:focus+.efb.btn-outline-secondary,.efb.btn-outline-secondary:focus{box-shadow:0 0 0 .25rem rgba(108,117,125,.5)}.efb.btn-check:active+.efb.btn-outline-secondary,.efb.btn-check:checked+.efb.btn-outline-secondary,.efb.btn-outline-secondary.active,.efb.btn-outline-secondary.efb.dropdown-toggle.show,.efb.btn-outline-secondary:active{color:#fff;background-color:#6c757d;border-color:#6c757d}.efb.btn-check:active+.efb.btn-outline-secondary:focus,.efb.btn-check:checked+.efb.btn-outline-secondary:focus,.efb.btn-outline-secondary.active:focus,.efb.btn-outline-secondary.efb.dropdown-toggle.show:focus,.efb.btn-outline-secondary:active:focus{box-shadow:0 0 0 .25rem rgba(108,117,125,.5)}.efb.btn-outline-secondary.disabled,.efb.btn-outline-secondary:disabled{color:#6c757d;background-color:transparent}.efb.btn-outline-success{color:#198754;border-color:#198754}.efb.btn-outline-success:hover{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-check:focus+.efb.btn-outline-success,.efb.btn-outline-success:focus{box-shadow:0 0 0 .25rem rgba(25,135,84,.5)}.efb.btn-check:active+.efb.btn-outline-success,.efb.btn-check:checked+.efb.btn-outline-success,.efb.btn-outline-success.active,.efb.btn-outline-success.efb.dropdown-toggle.show,.efb.btn-outline-success:active{color:#fff;background-color:#198754;border-color:#198754}.efb.btn-check:active+.efb.btn-outline-success:focus,.efb.btn-check:checked+.efb.btn-outline-success:focus,.efb.btn-outline-success.active:focus,.efb.btn-outline-success.efb.dropdown-toggle.show:focus,.efb.btn-outline-success:active:focus{box-shadow:0 0 0 .25rem rgba(25,135,84,.5)}.efb.btn-outline-success.disabled,.efb.btn-outline-success:disabled{color:#198754;background-color:transparent}.efb.btn-outline-info{color:#0dcaf0;border-color:#0dcaf0}.efb.btn-outline-info:hover{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-check:focus+.efb.btn-outline-info,.efb.btn-outline-info:focus{box-shadow:0 0 0 .25rem rgba(13,202,240,.5)}.efb.btn-check:active+.efb.btn-outline-info,.efb.btn-check:checked+.efb.btn-outline-info,.efb.btn-outline-info.active,.efb.btn-outline-info.efb.dropdown-toggle.show,.efb.btn-outline-info:active{color:#000;background-color:#0dcaf0;border-color:#0dcaf0}.efb.btn-check:active+.efb.btn-outline-info:focus,.efb.btn-check:checked+.efb.btn-outline-info:focus,.efb.btn-outline-info.active:focus,.efb.btn-outline-info.efb.dropdown-toggle.show:focus,.efb.btn-outline-info:active:focus{box-shadow:0 0 0 .25rem rgba(13,202,240,.5)}.efb.btn-outline-info.disabled,.efb.btn-outline-info:disabled{color:#0dcaf0;background-color:transparent}.efb.btn-outline-warning{color:#ffc107;border-color:#ffc107}.efb.btn-outline-warning:hover{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-check:focus+.efb.btn-outline-warning,.efb.btn-outline-warning:focus{box-shadow:0 0 0 .25rem rgba(255,193,7,.5)}.efb.btn-check:active+.efb.btn-outline-warning,.efb.btn-check:checked+.efb.btn-outline-warning,.efb.btn-outline-warning.active,.efb.btn-outline-warning.efb.dropdown-toggle.show,.efb.btn-outline-warning:active{color:#000;background-color:#ffc107;border-color:#ffc107}.efb.btn-check:active+.efb.btn-outline-warning:focus,.efb.btn-check:checked+.efb.btn-outline-warning:focus,.efb.btn-outline-warning.active:focus,.efb.btn-outline-warning.efb.dropdown-toggle.show:focus,.efb.btn-outline-warning:active:focus{box-shadow:0 0 0 .25rem rgba(255,193,7,.5)}.efb.btn-outline-warning.disabled,.efb.btn-outline-warning:disabled{color:#ffc107;background-color:transparent}.efb.btn-outline-danger{color:#dc3545;border-color:#dc3545}.efb.btn-outline-danger:hover{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-check:focus+.efb.btn-outline-danger,.efb.btn-outline-danger:focus{box-shadow:0 0 0 .25rem rgba(220,53,69,.5)}.efb.btn-check:active+.efb.btn-outline-danger,.efb.btn-check:checked+.efb.btn-outline-danger,.efb.btn-outline-danger.active,.efb.btn-outline-danger.efb.dropdown-toggle.show,.efb.btn-outline-danger:active{color:#fff;background-color:#dc3545;border-color:#dc3545}.efb.btn-check:active+.efb.btn-outline-danger:focus,.efb.btn-check:checked+.efb.btn-outline-danger:focus,.efb.btn-outline-danger.active:focus,.efb.btn-outline-danger.efb.dropdown-toggle.show:focus,.efb.btn-outline-danger:active:focus{box-shadow:0 0 0 .25rem rgba(220,53,69,.5)}.efb.btn-outline-danger.disabled,.efb.btn-outline-danger:disabled{color:#dc3545;background-color:transparent}.efb.btn-outline-light{color:#f8f9fa;border-color:#f8f9fa}.efb.btn-outline-light:hover{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-check:focus+.efb.btn-outline-light,.efb.btn-outline-light:focus{box-shadow:0 0 0 .25rem rgba(248,249,250,.5)}.efb.btn-check:active+.efb.btn-outline-light,.efb.btn-check:checked+.efb.btn-outline-light,.efb.btn-outline-light.active,.efb.btn-outline-light.efb.dropdown-toggle.show,.efb.btn-outline-light:active{color:#000;background-color:#f8f9fa;border-color:#f8f9fa}.efb.btn-check:active+.efb.btn-outline-light:focus,.efb.btn-check:checked+.efb.btn-outline-light:focus,.efb.btn-outline-light.active:focus,.efb.btn-outline-light.efb.dropdown-toggle.show:focus,.efb.btn-outline-light:active:focus{box-shadow:0 0 0 .25rem rgba(248,249,250,.5)}.efb.btn-outline-light.disabled,.efb.btn-outline-light:disabled{color:#f8f9fa;background-color:transparent}.efb.btn-outline-dark{color:#212529;border-color:#212529}.efb.btn-outline-dark:hover{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-check:focus+.efb.btn-outline-dark,.efb.btn-outline-dark:focus{box-shadow:0 0 0 .25rem rgba(33,37,41,.5)}.efb.btn-check:active+.efb.btn-outline-dark,.efb.btn-check:checked+.efb.btn-outline-dark,.efb.btn-outline-dark.active,.efb.btn-outline-dark.efb.dropdown-toggle.show,.efb.btn-outline-dark:active{color:#fff;background-color:#212529;border-color:#212529}.efb.btn-check:active+.efb.btn-outline-dark:focus,.efb.btn-check:checked+.efb.btn-outline-dark:focus,.efb.btn-outline-dark.active:focus,.efb.btn-outline-dark.efb.dropdown-toggle.show:focus,.efb.btn-outline-dark:active:focus{box-shadow:0 0 0 .25rem rgba(33,37,41,.5)}.efb.btn-outline-dark.disabled,.efb.btn-outline-dark:disabled{color:#212529;background-color:transparent}.efb.btn-link{font-weight:400;color:#0d6efd;text-decoration:underline}.efb.btn-link:hover{color:#0a58ca}.efb.btn-link.disabled,.efb.btn-link:disabled{color:#6c757d}.efb.btn-group-lg>.efb.btn,.efb.btn-lg{padding:.5rem 1rem;font-size:1.25rem;border-radius:.3rem}.efb.btn-group-sm>.efb.btn,.efb.btn-sm{padding:.2rem .3rem;font-size:.875rem;border-radius:.2rem}.efb.fade{transition:opacity .15s linear}@media (prefers-reduced-motion:reduce){.efb.fade{transition:none}}.efb.fade:not(.show){opacity:0}.efb.collapse:not(.show){display:none}.efb.collapsing{height:0;overflow:hidden;transition:height .35s ease}@media (prefers-reduced-motion:reduce){.efb.collapsing{transition:none}}.efb.dropdown,.efb.dropend,.efb.dropstart,.efb.dropup{position:relative}.efb.dropdown-toggle{white-space:nowrap}.efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:"";border-top:.3em solid;border-right:.3em solid transparent;border-bottom:0;border-left:.3em solid transparent}.efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropdown-menu{position:absolute;z-index:1000;display:none;min-width:10rem;padding:.5rem 0;margin:0;font-size:1rem;color:#212529;text-align:left;list-style:none;background-color:#fff;background-clip:padding-box;border:1px solid rgba(0,0,0,.15);border-radius:.25rem}.efb.dropdown-menu[data-bs-popper]{top:100%;left:0;margin-top:.125rem}.efb.dropdown-menu-start{--bs-position:start}.efb.dropdown-menu-start[data-bs-popper]{right:auto;left:0}.efb.dropdown-menu-end{--bs-position:end}.efb.dropdown-menu-end[data-bs-popper]{right:0;left:auto}.efb.dropup .efb.dropdown-menu[data-bs-popper]{top:auto;bottom:100%;margin-top:0;margin-bottom:.125rem}.efb.dropup .efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:"";border-top:0;border-right:.3em solid transparent;border-bottom:.3em solid;border-left:.3em solid transparent}.efb.dropup .efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropend .efb.dropdown-menu[data-bs-popper]{top:0;right:auto;left:100%;margin-top:0;margin-left:.125rem}.efb.dropend .efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:"";border-top:.3em solid transparent;border-right:0;border-bottom:.3em solid transparent;border-left:.3em solid}.efb.dropend .efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropend .efb.dropdown-toggle::after{vertical-align:0}.efb.dropstart .efb.dropdown-menu[data-bs-popper]{top:0;right:100%;left:auto;margin-top:0;margin-right:.125rem}.efb.dropstart .efb.dropdown-toggle::after{display:inline-block;margin-left:.255em;vertical-align:.255em;content:""}.efb.dropstart .efb.dropdown-toggle::after{display:none}.efb.dropstart .efb.dropdown-toggle::before{display:inline-block;margin-right:.255em;vertical-align:.255em;content:"";border-top:.3em solid transparent;border-right:.3em solid;border-bottom:.3em solid transparent}.efb.dropstart .efb.dropdown-toggle:empty::after{margin-left:0}.efb.dropstart .efb.dropdown-toggle::before{vertical-align:0}.efb.dropdown-divider{height:0;margin:.5rem 0;overflow:hidden;border-top:1px solid rgba(0,0,0,.15)}.efb.dropdown-item{display:block;width:100%;padding:.25rem 1rem;clear:both;font-weight:400;color:#212529;text-align:inherit;text-decoration:none;white-space:nowrap;background-color:transparent;border:0}.efb.dropdown-item:focus,.efb.dropdown-item:hover{color:#1e2125;background-color:#e9ecef}.efb.dropdown-item.active,.efb.dropdown-item:active{color:#fff;text-decoration:none;background-color:#0d6efd}.efb.dropdown-item.disabled,.efb.dropdown-item:disabled{color:#adb5bd;pointer-events:none;background-color:transparent}.efb.dropdown-menu.show{display:block}.efb.dropdown-header{display:block;padding:.5rem 1rem;margin-bottom:0;font-size:.875rem;color:#6c757d;white-space:nowrap}.efb.dropdown-item-text{display:block;padding:.25rem 1rem;color:#212529}.efb.dropdown-menu-dark{color:#dee2e6;background-color:#343a40;border-color:rgba(0,0,0,.15)}.efb.dropdown-menu-dark .efb.dropdown-item{color:#dee2e6}.efb.dropdown-menu-dark .efb.dropdown-item:focus,.efb.dropdown-menu-dark .efb.dropdown-item:hover{color:#fff;background-color:rgba(255,255,255,.15)}.efb.dropdown-menu-dark .efb.dropdown-item.active,.efb.dropdown-menu-dark .efb.dropdown-item:active{color:#fff;background-color:#0d6efd}.efb.dropdown-menu-dark .efb.dropdown-item.disabled,.efb.dropdown-menu-dark .efb.dropdown-item:disabled{color:#adb5bd}.efb.dropdown-menu-dark .efb.dropdown-divider{border-color:rgba(0,0,0,.15)}.efb.dropdown-menu-dark .efb.dropdown-item-text{color:#dee2e6}.efb.dropdown-menu-dark .efb.dropdown-header{color:#adb5bd}.efb.btn-group{position:relative;display:inline-flex;vertical-align:middle}.efb.btn-group>.efb.btn{position:relative;flex:1 1 auto}.efb.btn-group>.efb.btn-check:checked+.efb.btn,.efb.btn-group>.efb.btn-check:focus+.efb.btn,.efb.btn-group>.efb.btn.active,.efb.btn-group>.efb.btn:active,.efb.btn-group>.efb.btn:focus,.efb.btn-group>.efb.btn:hover{z-index:1}.efb.btn-toolbar{display:flex;flex-wrap:wrap;justify-content:flex-start}.efb.btn-toolbar .efb.input-group{width:auto}.efb.btn-group>.efb.btn-group:not(:first-child),.efb.btn-group>.efb.btn:not(:first-child){margin-left:-1px}.efb.btn-group>.efb.btn-group:not(:last-child)>.efb.btn,.efb.btn-group>.efb.btn:not(:last-child):not(.efb.dropdown-toggle){border-top-right-radius:0;border-bottom-right-radius:0}.efb.btn-group>.efb.btn-group:not(:first-child)>.efb.btn,.efb.btn-group>.efb.btn:nth-child(n+3),.efb.btn-group>:not(.efb.btn-check)+.efb.btn{border-top-left-radius:0;border-bottom-left-radius:0}.efb.dropdown-toggle-split{padding-right:.5625rem;padding-left:.5625rem}.efb.dropdown-toggle-split::after,.efb.dropend .efb.dropdown-toggle-split::after,.efb.dropup .efb.dropdown-toggle-split::after{margin-left:0}.efb.dropstart .efb.dropdown-toggle-split::before{margin-right:0}.efb.btn-group-sm>.efb.btn+.efb.dropdown-toggle-split,.efb.btn-sm+.efb.dropdown-toggle-split{padding-right:.375rem;padding-left:.375rem}.efb.btn-group-lg>.efb.btn+.efb.dropdown-toggle-split,.efb.btn-lg+.efb.dropdown-toggle-split{padding-right:.75rem;padding-left:.75rem}.efb.tab-content>.tab-pane{display:none}.efb.tab-content>.active{display:block}.efb.card{position:relative;display:flex;flex-direction:column;min-width:0;word-wrap:break-word;background-color:#fff;background-clip:border-box;border:1px solid rgba(0,0,0,.125);border-radius:.25rem}.efb.card>hr{margin-right:0;margin-left:0}.efb.card>.efb.list-group{border-top:inherit;border-bottom:inherit}.efb.card>.efb.list-group:first-child{border-top-width:0;border-top-left-radius:calc(.25rem - 1px);border-top-right-radius:calc(.25rem - 1px)}.card>.efb.list-group:last-child{border-bottom-width:0;border-bottom-right-radius:calc(.25rem - 1px);border-bottom-left-radius:calc(.25rem - 1px)}.efb.card>.efb.card-header+.efb.list-group,.efb.card>.efb.list-group+.efb.card-footer{border-top:0}.efb.card-body{flex:1 1 auto;padding:1rem 1rem}.efb.card-title{margin-bottom:.5rem}.efb.card-text:last-child{margin-bottom:0}.efb.card-header{padding:.5rem 1rem;margin-bottom:0;background-color:rgba(0,0,0,.03);border-bottom:1px solid rgba(0,0,0,.125)}.efb.card-header:first-child{border-radius:calc(.25rem - 1px) calc(.25rem - 1px) 0 0}.efb.card-footer{padding:.5rem 1rem;background-color:rgba(0,0,0,.03);border-top:1px solid rgba(0,0,0,.125)}.efb.card-footer:last-child{border-radius:0 0 calc(.25rem - 1px) calc(.25rem - 1px)}.efb.card-header-tabs{margin-right:-.5rem;margin-bottom:-.5rem;margin-left:-.5rem;border-bottom:0}.efb.card-header-pills{margin-right:-.5rem;margin-left:-.5rem}.efb.card-img-overlay{position:absolute;top:0;right:0;bottom:0;left:0;padding:1rem;border-radius:calc(.25rem - 1px)}.efb.card-img,.efb.card-img-bottom,.efb.card-img-top{width:100%}.efb.card-img,.efb.card-img-top{border-top-left-radius:calc(.25rem - 1px);border-top-right-radius:calc(.25rem - 1px)}.efb.card-img,.efb.card-img-bottom{border-bottom-right-radius:calc(.25rem - 1px);border-bottom-left-radius:calc(.25rem - 1px)}.efb.card-group>.card{margin-bottom:.75rem}@media (min-width:576px){.efb.card-group{display:flex;flex-flow:row wrap}.efb.card-group>.card{flex:1 0 0%;margin-bottom:0}.efb.card-group>.card+.card{margin-left:0;border-left:0}.efb.card-group>.card:not(:last-child){border-top-right-radius:0;border-bottom-right-radius:0}.efb.card-group>.card:not(:last-child) .efb.card-header,.efb.card-group>.card:not(:last-child) .efb.card-img-top{border-top-right-radius:0}.efb.card-group>.card:not(:last-child) .efb.card-footer,.efb.card-group>.card:not(:last-child) .efb.card-img-bottom{border-bottom-right-radius:0}.efb.card-group>.card:not(:first-child){border-top-left-radius:0;border-bottom-left-radius:0}.efb.card-group>.card:not(:first-child) .efb.card-header,.efb.card-group>.card:not(:first-child) .efb.card-img-top{border-top-left-radius:0}.efb.card-group>.card:not(:first-child) .efb.card-footer,.efb.card-group>.card:not(:first-child) .efb.card-img-bottom{border-bottom-left-radius:0}}.efb.page-link{position:relative;display:block;color:#0d6efd;text-decoration:none;background-color:#fff;border:1px solid #dee2e6;transition:color .15s ease-in-out,background-color .15s ease-in-out,border-color .15s ease-in-out,box-shadow .15s ease-in-out}@media (prefers-reduced-motion:reduce){.efb.page-link{transition:none}}.efb.page-link:hover{z-index:2;color:#0a58ca;background-color:#e9ecef;border-color:#dee2e6}.efb.page-link:focus{z-index:3;color:#0a58ca;background-color:#e9ecef;outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25)}.efb.page-item:not(:first-child) .efb.page-link{margin-left:-1px}.efb.page-item.active .efb.page-link{z-index:3;color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.page-item.disabled .efb.page-link{color:#6c757d;pointer-events:none;background-color:#fff;border-color:#dee2e6}.efb.page-link{padding:.375rem .75rem}.efb.page-item:first-child .efb.page-link{border-top-left-radius:.25rem;border-bottom-left-radius:.25rem}.efb.page-item:last-child .efb.page-link{border-top-right-radius:.25rem;border-bottom-right-radius:.25rem}.efb.pagination-lg .efb.page-link{padding:.75rem 1.5rem;font-size:1.25rem}.efb.pagination-lg .efb.page-item:first-child .efb.page-link{border-top-left-radius:.3rem;border-bottom-left-radius:.3rem}.efb.pagination-lg .efb.page-item:last-child .efb.page-link{border-top-right-radius:.3rem;border-bottom-right-radius:.3rem}.efb.pagination-sm .efb.page-link{padding:.25rem .5rem;font-size:.875rem}.efb.pagination-sm .efb.page-item:first-child .efb.page-link{border-top-left-radius:.2rem;border-bottom-left-radius:.2rem}.pagination-sm .efb.page-item:last-child .efb.page-link{border-top-right-radius:.2rem;border-bottom-right-radius:.2rem}.efb.badge{display:inline-block;padding:.35em .65em;font-size:.75em;font-weight:700;line-height:1;color:#fff;text-align:center;white-space:nowrap;vertical-align:baseline;border-radius:.25rem}.efb.badge:empty{display:none}.efb.btn .efb.badge{position:relative;top:-1px}.efb.alert{position:relative;padding:1rem 1rem;margin-bottom:1rem;border:1px solid transparent;border-radius:.25rem}.efb.alert-heading{color:inherit}.efb.alert-link{font-weight:700}.efb.alert-dismissible{padding-right:3rem}.efb.alert-dismissible .efb.btn-close{position:absolute;top:0;right:0;z-index:2;padding:1.25rem 1rem}.efb.alert-primary{color:#084298;background-color:#cfe2ff;border-color:#b6d4fe}.efb.alert-primary .efb.alert-link{color:#06357a}.efb.alert-secondary{color:#41464b;background-color:#e2e3e5;border-color:#d3d6d8}.efb.alert-secondary .efb.alert-link{color:#34383c}.efb.alert-success{color:#0f5132;background-color:#d1e7dd;border-color:#badbcc}.efb.alert-success .efb.alert-link{color:#0c4128}.efb.alert-info{color:#055160;background-color:#cff4fc;border-color:#b6effb}.efb.alert-info .efb.alert-link{color:#04414d}.efb.alert-warning{color:#664d03;background-color:#fff3cd;border-color:#ffecb5}.efb.alert-warning .efb.alert-link{color:#523e02}.efb.alert-danger{color:#842029;background-color:#f8d7da;border-color:#f5c2c7}.efb.alert-danger .efb.alert-link{color:#6a1a21}.efb.alert-light{color:#636464;background-color:#fefefe;border-color:#fdfdfe}.efb.alert-light .efb.alert-link{color:#4f5050}.efb.alert-dark{color:#141619;background-color:#d3d3d4;border-color:#bcbebf}.efb.alert-dark .efb.alert-link{color:#101214}@-webkit-keyframes progress-bar-stripes{0%{background-position-x:1rem}}@keyframes progress-bar-stripes{0%{background-position-x:1rem}}.efb.progress{display:flex;height:1rem;overflow:hidden;font-size:.75rem;background-color:#e9ecef;border-radius:.25rem}.efb.progress-bar{display:flex;flex-direction:column;justify-content:center;overflow:hidden;color:#fff;text-align:center;white-space:nowrap;background-color:#0d6efd;transition:width .6s ease}@media (prefers-reduced-motion:reduce){.efb.progress-bar{transition:none}}.efb.progress-bar-striped{background-image:linear-gradient(45deg,rgba(255,255,255,.15) 25%,transparent 25%,transparent 50%,rgba(255,255,255,.15) 50%,rgba(255,255,255,.15) 75%,transparent 75%,transparent)!important;background-size:1rem 1rem}.efb.progress-bar-animated{-webkit-animation:1s linear infinite progress-bar-stripes;animation:1s linear infinite progress-bar-stripes}@media (prefers-reduced-motion:reduce){.efb.progress-bar-animated{-webkit-animation:none;animation:none}}.efb.list-group{display:flex;flex-direction:column;padding-left:0;margin-bottom:0;border-radius:.25rem}.efb.list-group-numbered{list-style-type:none;counter-reset:section}.efb.list-group-numbered>li::before{content:counters(section,".") ". ";counter-increment:section}.efb.list-group-item-action{width:100%;color:#495057;text-align:inherit}.efb.list-group-item-action:focus,.efb.list-group-item-action:hover{z-index:1;color:#495057;text-decoration:none;background-color:#f8f9fa}.efb.list-group-item-action:active{color:#212529;background-color:#e9ecef}.efb.list-group-item{position:relative;display:block;padding:.5rem 1rem;color:#212529;text-decoration:none;background-color:#fff;border:1px solid rgba(0,0,0,.125)}.efb.list-group-item:first-child{border-top-left-radius:inherit;border-top-right-radius:inherit}.efb.list-group-item:last-child{border-bottom-right-radius:inherit;border-bottom-left-radius:inherit}.efb.list-group-item.disabled,.efb.list-group-item:disabled{color:#6c757d;pointer-events:none;background-color:#fff}.efb.list-group-item.active{z-index:2;color:#fff;background-color:#0d6efd;border-color:#0d6efd}.efb.list-group-item+.efb.list-group-item{border-top-width:0}.efb.list-group-item+.efb.list-group-item.active{margin-top:-1px;border-top-width:1px}.efb.list-group-horizontal{flex-direction:row}.efb.list-group-horizontal>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}@media (min-width:576px){.efb.list-group-horizontal-sm{flex-direction:row}.efb.list-group-horizontal-sm>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-sm>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-sm>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-sm>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-sm>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:768px){.efb.list-group-horizontal-md{flex-direction:row}.efb.list-group-horizontal-md>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-md>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-md>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-md>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-md>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:992px){.efb.list-group-horizontal-lg{flex-direction:row}.efb.list-group-horizontal-lg>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-lg>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-lg>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-lg>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-lg>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:1200px){.efb.list-group-horizontal-xl{flex-direction:row}.efb.list-group-horizontal-xl>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-xl>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-xl>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-xl>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-xl>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}@media (min-width:1400px){.efb.list-group-horizontal-xxl{flex-direction:row}.efb.list-group-horizontal-xxl>.efb.list-group-item:first-child{border-bottom-left-radius:.25rem;border-top-right-radius:0}.efb.list-group-horizontal-xxl>.efb.list-group-item:last-child{border-top-right-radius:.25rem;border-bottom-left-radius:0}.efb.list-group-horizontal-xxl>.efb.list-group-item.active{margin-top:0}.efb.list-group-horizontal-xxl>.efb.list-group-item+.efb.list-group-item{border-top-width:1px;border-left-width:0}.efb.list-group-horizontal-xxl>.efb.list-group-item+.efb.list-group-item.active{margin-left:-1px;border-left-width:1px}}.efb.list-group-flush{border-radius:0}.efb.list-group-flush>.efb.list-group-item{border-width:0 0 1px}.efb.list-group-flush>.efb.list-group-item:last-child{border-bottom-width:0}.efb.list-group-item-primary{color:#084298;background-color:#cfe2ff}.efb.list-group-item-primary.efb.list-group-item-action:focus,.efb.list-group-item-primary.efb.list-group-item-action:hover{color:#084298;background-color:#bacbe6}.efb.list-group-item-primary.efb.list-group-item-action.active{color:#fff;background-color:#084298;border-color:#084298}.efb.list-group-item-secondary{color:#41464b;background-color:#e2e3e5}.efb.list-group-item-secondary.efb.list-group-item-action:focus,.efb.list-group-item-secondary.efb.list-group-item-action:hover{color:#41464b;background-color:#cbccce}.efb.list-group-item-secondary.efb.list-group-item-action.active{color:#fff;background-color:#41464b;border-color:#41464b}.efb.list-group-item-success{color:#0f5132;background-color:#d1e7dd}.efb.list-group-item-success.efb.list-group-item-action:focus,.efb.list-group-item-success.efb.list-group-item-action:hover{color:#0f5132;background-color:#bcd0c7}.efb.list-group-item-success.efb.list-group-item-action.active{color:#fff;background-color:#0f5132;border-color:#0f5132}.efb.list-group-item-info{color:#055160;background-color:#cff4fc}.efb.list-group-item-info.efb.list-group-item-action:focus,.efb.list-group-item-info.efb.list-group-item-action:hover{color:#055160;background-color:#badce3}.efb.list-group-item-info.efb.list-group-item-action.active{color:#fff;background-color:#055160;border-color:#055160}.efb.list-group-item-warning{color:#664d03;background-color:#fff3cd}.efb.list-group-item-warning.efb.list-group-item-action:focus,.efb.list-group-item-warning.efb.list-group-item-action:hover{color:#664d03;background-color:#e6dbb9}.efb.list-group-item-warning.efb.list-group-item-action.active{color:#fff;background-color:#664d03;border-color:#664d03}.efb.list-group-item-danger{color:#842029;background-color:#f8d7da}.efb.list-group-item-danger.efb.list-group-item-action:focus,.efb.list-group-item-danger.efb.list-group-item-action:hover{color:#842029;background-color:#dfc2c4}.efb.list-group-item-danger.efb.list-group-item-action.active{color:#fff;background-color:#842029;border-color:#842029}.efb.list-group-item-light{color:#636464;background-color:#fefefe}.efb.list-group-item-light.efb.list-group-item-action:focus,.efb.list-group-item-light.efb.list-group-item-action:hover{color:#636464;background-color:#e5e5e5}.efb.list-group-item-light.efb.list-group-item-action.active{color:#fff;background-color:#636464;border-color:#636464}.efb.list-group-item-dark{color:#141619;background-color:#d3d3d4}.efb.list-group-item-dark.efb.list-group-item-action:focus,.efb.list-group-item-dark.efb.list-group-item-action:hover{color:#141619;background-color:#bebebf}.efb.list-group-item-dark.efb.list-group-item-action.active{color:#fff;background-color:#141619;border-color:#141619}.efb.btn-close{box-sizing:content-box;width:1em;height:1em;padding:.25em .25em;color:#000;background:transparent url("data:image/svg+xml,%3csvg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 16 16\' fill=\'%23000\'%3e%3cpath d=\'M.293.293a1 1 0 011.414 0L8 6.586 14.293.293a1 1 0 111.414 1.414L9.414 8l6.293 6.293a1 1 0 01-1.414 1.414L8 9.414l-6.293 6.293a1 1 0 01-1.414-1.414L6.586 8 .293 1.707a1 1 0 010-1.414z\'/%3e%3c/svg%3e") center/1em auto no-repeat;border:0;border-radius:.25rem;opacity:.5}.efb.btn-close:hover{color:#000;text-decoration:none;opacity:.75}.efb.btn-close:focus{outline:0;box-shadow:0 0 0 .25rem rgba(13,110,253,.25);opacity:1}.efb.btn-close.disabled,.efb.btn-close:disabled{pointer-events:none;-webkit-user-select:none;-moz-user-select:none;user-select:none;opacity:.25}.efb.btn-close-white{filter:invert(1) grayscale(100%) brightness(200%)}.efb.modal{position:fixed;top:0;left:0;z-index:1060;display:none;width:100%;height:100%;overflow-x:hidden;overflow-y:auto;outline:0}.efb.modal-dialog{position:relative;width:auto;margin:.5rem;pointer-events:none}.efb.modal.efb.fade .efb.modal-dialog{transition:transform .3s ease-out;transform:translate(0,-50px)}@media (prefers-reduced-motion:reduce){.efb.modal.efb.fade .efb.modal-dialog{transition:none}}.efb.modal.show .modal-dialog{transform:none}.efb.modal.modal-static .efb.modal-dialog{transform:scale(1.02)}.efb.modal-dialog-scrollable{height:calc(100% - 1rem)}.efb.modal-dialog-scrollable .efb.modal-content{max-height:100%;overflow:hidden}.efb.modal-dialog-scrollable .efb.modal-body{overflow-y:auto}.efb.modal-dialog-centered{display:flex;align-items:center;min-height:calc(100% - 1rem)}.efb.modal-content{position:relative;display:flex;flex-direction:column;width:100%;pointer-events:auto;background-color:#fff;background-clip:padding-box;border:1px solid rgba(0,0,0,.2);border-radius:.3rem;outline:0}.efb.modal-backdrop{position:fixed;top:0;left:0;z-index:1040;width:100vw;height:100vh;background-color:#000}.efb.modal-backdrop.efb.fade{opacity:0}.efb.modal-backdrop.show{opacity:.5}.efb.modal-header{display:flex;flex-shrink:0;align-items:center;justify-content:space-between;padding:1rem 1rem;border-bottom:1px solid #dee2e6;border-top-left-radius:calc(.3rem - 1px);border-top-right-radius:calc(.3rem - 1px)}.efb.modal-header .efb.btn-close{padding:.5rem .5rem;margin:-.5rem -.5rem -.5rem auto}.efb.modal-title{margin-bottom:0;line-height:1.5}.efb.modal-body{position:relative;flex:1 1 auto;padding:1rem}.efb.modal-footer{display:flex;flex-wrap:wrap;flex-shrink:0;align-items:center;justify-content:flex-end;padding:.75rem;border-top:1px solid #dee2e6;border-bottom-right-radius:calc(.3rem - 1px);border-bottom-left-radius:calc(.3rem - 1px)}.efb.modal-footer>*{margin:.25rem}@media (min-width:576px){.efb.modal-dialog{max-width:500px;margin:1.75rem auto}.efb.modal-dialog-scrollable{height:calc(100% - 3.5rem)}.efb.modal-dialog-centered{min-height:calc(100% - 3.5rem)}.efb.modal-sm{max-width:300px}}.efb.modal-content{height:100%;border:0;border-radius:0}.efb.modal-header{border-radius:0}.efb.modal-body{overflow-y:auto}.efb.modal-footer{border-radius:0}.efb.tooltip{position:absolute;z-index:1080;display:block;margin:0;font-family:inherit;font-style:normal;font-weight:400;line-height:1.5;text-align:left;text-align:start;text-decoration:none;text-shadow:none;text-transform:none;letter-spacing:normal;word-break:normal;word-spacing:normal;white-space:normal;line-break:auto;font-size:.875rem;word-wrap:break-word;opacity:0}.efb.tooltip.show{opacity:.9}.efb.tooltip .efb.tooltip-arrow{position:absolute;display:block;width:.8rem;height:.4rem}.efb.tooltip .efb.tooltip-arrow::before{position:absolute;content:"";border-color:transparent;border-style:solid}.efb.bs-tooltip-auto[data-popper-placement^=top],.efb.bs-tooltip-top{padding:.4rem 0}.efb.bs-tooltip-auto[data-popper-placement^=top] .efb.tooltip-arrow,.efb.bs-tooltip-top .efb.tooltip-arrow{bottom:0}.efb.bs-tooltip-auto[data-popper-placement^=top] .efb.tooltip-arrow::before,.efb.bs-tooltip-top .efb.tooltip-arrow::before{top:-1px;border-width:.4rem .4rem 0;border-top-color:#000}.efb.bs-tooltip-auto[data-popper-placement^=right],.efb.bs-tooltip-end{padding:0 .4rem}.efb.bs-tooltip-auto[data-popper-placement^=right] .efb.tooltip-arrow,.efb.bs-tooltip-end .efb.tooltip-arrow{left:0;width:.4rem;height:.8rem}.efb.bs-tooltip-auto[data-popper-placement^=right] .efb.tooltip-arrow::before,.efb.bs-tooltip-end .efb.tooltip-arrow::before{right:-1px;border-width:.4rem .4rem .4rem 0;border-right-color:#000}.efb.bs-tooltip-auto[data-popper-placement^=bottom],.efb.bs-tooltip-bottom{padding:.4rem 0}.efb.bs-tooltip-auto[data-popper-placement^=bottom] .efb.tooltip-arrow,.efb.bs-tooltip-bottom .efb.tooltip-arrow{top:0}.efb.bs-tooltip-auto[data-popper-placement^=bottom] .efb.tooltip-arrow::before,.efb.bs-tooltip-bottom .efb.tooltip-arrow::before{bottom:-1px;border-width:0 .4rem .4rem;border-bottom-color:#000}.efb.bs-tooltip-auto[data-popper-placement^=left],.efb.bs-tooltip-start{padding:0 .4rem}.efb.bs-tooltip-auto[data-popper-placement^=left] .efb.tooltip-arrow,.efb.bs-tooltip-start .efb.tooltip-arrow{right:0;width:.4rem;height:.8rem}.efb.bs-tooltip-auto[data-popper-placement^=left] .efb.tooltip-arrow::before,.efb.bs-tooltip-start .efb.tooltip-arrow::before{left:-1px;border-width:.4rem 0 .4rem .4rem;border-left-color:#000}.efb.tooltip-inner{max-width:200px;padding:.25rem .5rem;color:#fff;text-align:center;background-color:#000;border-radius:.25rem}.efb.clearfix::after{display:block;clear:both;content:""}.efb.stretched-link::after{position:absolute;top:0;right:0;bottom:0;left:0;z-index:1;content:""}.efb.text-truncate{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.efb.align-baseline{vertical-align:baseline!important}.efb.align-top{vertical-align:top!important}.efb.align-middle{vertical-align:middle!important}.efb.align-bottom{vertical-align:bottom!important}.efb.align-text-bottom{vertical-align:text-bottom!important}.efb.align-text-top{vertical-align:text-top!important}.efb.float-start{float:left!important}.efb.float-end{float:right!important}.efb.float-none{float:none!important}.efb.overflow-auto{overflow:auto!important}.efb.overflow-hidden{overflow:hidden!important}.efb.overflow-visible{overflow:visible!important}.efb.overflow-scroll{overflow:scroll!important}.efb.d-inline{display:inline!important}.efb.d-inline-block{display:inline-block!important}.efb.d-block{display:block!important}.efb.d-grid{display:grid!important}.efb.d-flex{display:flex!important}.efb.d-inline-flex{display:inline-flex!important}.efb.d-none{display:none!important}.efb.shadow{box-shadow:0 .5rem 1rem rgba(0,0,0,.15)!important}.efb.shadow-sm{box-shadow:0 .125rem .25rem rgba(0,0,0,.075)!important}.efb.shadow-lg{box-shadow:0 1rem 3rem rgba(0,0,0,.175)!important}.efb.shadow-none{box-shadow:none!important}.efb.position-static{position:static!important}.efb.position-relative{position:relative!important}.efb.position-absolute{position:absolute!important}.efb.position-fixed{position:fixed!important}.efb.position-sticky{position:-webkit-sticky!important;position:sticky!important}.efb.top-0{top:0!important}.efb.top-50{top:50%!important}.efb.top-100{top:100%!important}.efb.bottom-0{bottom:0!important}.efb.bottom-50{bottom:50%!important}.efb.bottom-100{bottom:100%!important}.efb.start-0{left:0!important}.efb.start-50{left:50%!important}.efb.start-100{left:100%!important}.efb.end-0{right:0!important}.efb.end-50{right:50%!important}.efb.end-100{right:100%!important}.efb.translate-middle{transform:translate(-50%,-50%)!important}.efb.translate-middle-x{transform:translateX(-50%)!important}.efb.translate-middle-y{transform:translateY(-50%)!important}.efb.border{border:1px solid #dee2e6!important}.efb.border-0{border:0!important}.efb.border-top{border-top:1px solid #dee2e6!important}.efb.border-top-0{border-top:0!important}.efb.border-end{border-right:1px solid #dee2e6!important}.efb.border-end-0{border-right:0!important}.efb.border-bottom{border-bottom:1px solid #dee2e6!important}.efb.border-bottom-0{border-bottom:0!important}.efb.border-start{border-left:1px solid #dee2e6!important}.efb.border-start-0{border-left:0!important}.efb.border-primary{border-color:#0d6efd!important}.efb.border-secondary{border-color:#6c757d!important}.efb.border-success{border-color:#198754!important}.efb.border-info{border-color:#0dcaf0!important}.efb.border-warning{border-color:#ffc107!important}.efb.border-danger{border-color:#dc3545!important}.efb.border-light{border-color:#f8f9fa!important}.efb.border-dark{border-color:#212529!important}.efb.border-white{border-color:#fff!important}.efb.border-1{border-width:1px!important}.efb.border-2{border-width:2px!important}.efb.border-3{border-width:3px!important}.efb.border-4{border-width:4px!important}.efb.border-5{border-width:5px!important}.efb.w-25{width:25%!important}.efb.w-50{width:50%!important}.efb.w-75{width:75%!important}.efb.w-100{width:100%!important}.efb.w-auto{width:auto!important}.efb.mw-100{max-width:100%!important}.efb.vw-100{width:100vw!important}.efb.min-vw-100{min-width:100vw!important}.efb.h-25{height:25%!important}.efb.h-50{height:50%!important}.efb.h-75{height:75%!important}.efb.h-100{height:100%!important}.efb.h-auto{height:auto!important}.efb.mh-100{max-height:100%!important}.efb.vh-100{height:100vh!important}.efb.min-vh-100{min-height:100vh!important}.efb.flex-fill{flex:1 1 auto!important}.efb.flex-row{flex-direction:row!important}.efb.flex-column{flex-direction:column!important}.efb.flex-row-reverse{flex-direction:row-reverse!important}.efb.flex-column-reverse{flex-direction:column-reverse!important}.efb.flex-grow-0{flex-grow:0!important}.efb.flex-grow-1{flex-grow:1!important}.efb.flex-shrink-0{flex-shrink:0!important}.efb.flex-shrink-1{flex-shrink:1!important}.efb.flex-wrap{flex-wrap:wrap!important}.efb.flex-nowrap{flex-wrap:nowrap!important}.efb.flex-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.justify-content-start{justify-content:flex-start!important}.efb.justify-content-end{justify-content:flex-end!important}.efb.justify-content-center{justify-content:center!important}.efb.justify-content-between{justify-content:space-between!important}.efb.justify-content-around{justify-content:space-around!important}.efb.justify-content-evenly{justify-content:space-evenly!important}.efb.align-items-start{align-items:flex-start!important}.efb.align-items-end{align-items:flex-end!important}.efb.align-items-center{align-items:center!important}.efb.align-items-baseline{align-items:baseline!important}.efb.align-items-stretch{align-items:stretch!important}.efb.m-0{margin:0!important}.efb.m-1{margin:.25rem!important}.efb.m-2{margin:.5rem!important}.efb.m-3{margin:1rem!important}.efb.m-4{margin:1.5rem!important}.efb.m-5{margin:3rem!important}.efb.m-auto{margin:auto!important}.efb.mx-0{margin-right:0!important;margin-left:0!important}.efb.mx-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-0{margin-top:0!important;margin-bottom:0!important}.efb.my-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-0{margin-top:0!important}.efb.mt-1{margin-top:.25rem!important}.efb.mt-2{margin-top:.5rem!important}.efb.mt-3{margin-top:1rem!important}.efb.mt-4{margin-top:1.5rem!important}.efb.mt-5{margin-top:3rem!important}.efb.mt-auto{margin-top:auto!important}.efb.me-0{margin-right:0!important}.efb.me-1{margin-right:.25rem!important}.efb.me-2{margin-right:.5rem!important}.efb.me-3{margin-right:1rem!important}.efb.me-4{margin-right:1.5rem!important}.efb.me-5{margin-right:3rem!important}.efb.me-auto{margin-right:auto!important}.efb.mb-0{margin-bottom:0!important}.efb.mb-1{margin-bottom:.25rem!important}.efb.mb-2{margin-bottom:.5rem!important}.efb.mb-3{margin-bottom:1rem!important}.efb.mb-4{margin-bottom:1.5rem!important}.efb.mb-5{margin-bottom:3rem!important}.efb.mb-auto{margin-bottom:auto!important}.efb.ms-0{margin-left:0!important}.efb.ms-1{margin-left:.25rem!important}.efb.ms-2{margin-left:.5rem!important}.efb.ms-3{margin-left:1rem!important}.efb.ms-4{margin-left:1.5rem!important}.efb.ms-5{margin-left:3rem!important}.efb.ms-auto{margin-left:auto!important}.efb.p-0{padding:0!important}.efb.p-1{padding:.25rem!important}.efb.p-2{padding:.5rem!important}.efb.p-3{padding:1rem!important}.efb.p-4{padding:1.5rem!important}.efb.p-5{padding:3rem!important}.efb.px-0{padding-right:0!important;padding-left:0!important}.efb.px-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-0{padding-top:0!important;padding-bottom:0!important}.efb.py-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-0{padding-top:0!important}.efb.pt-1{padding-top:.25rem!important}.efb.pt-2{padding-top:.5rem!important}.efb.pt-3{padding-top:1rem!important}.efb.pt-4{padding-top:1.5rem!important}.efb.pt-5{padding-top:3rem!important}.efb.pe-0{padding-right:0!important}.efb.pe-1{padding-right:.25rem!important}.efb.pe-2{padding-right:.5rem!important}.efb.pe-3{padding-right:1rem!important}.efb.pe-4{padding-right:1.5rem!important}.efb.pe-5{padding-right:3rem!important}.efb.pb-0{padding-bottom:0!important}.efb.pb-1{padding-bottom:.25rem!important}.efb.pb-2{padding-bottom:.5rem!important}.efb.pb-3{padding-bottom:1rem!important}.efb.pb-4{padding-bottom:1.5rem!important}.efb.pb-5{padding-bottom:3rem!important}.efb.ps-0{padding-left:0!important}.efb.ps-1{padding-left:.25rem!important}.efb.ps-2{padding-left:.5rem!important}.efb.ps-3{padding-left:1rem!important}.efb.ps-4{padding-left:1.5rem!important}.efb.ps-5{padding-left:3rem!important}.efb.font-monospace{font-family:var(--bs-font-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace)!important}.efb.fst-italic{font-style:italic!important}.efb.fst-normal{font-style:normal!important}.efb.fw-light{font-weight:300!important}.efb.fw-lighter{font-weight:lighter!important}.efb.fw-normal{font-weight:400!important}.efb.fw-bold{font-weight:700!important}.efb.fw-bolder{font-weight:bolder!important}.efb.lh-1{line-height:1!important}.efb.lh-sm{line-height:1.25!important}.efb.lh-base{line-height:1.5!important}.efb.lh-lg{line-height:2!important}.efb.text-start{text-align:left!important}.efb.text-end{text-align:right!important}.efb.text-center{text-align:center!important}.efb.text-decoration-none{text-decoration:none!important}.efb.text-decoration-underline{text-decoration:underline!important}.efb.text-decoration-line-through{text-decoration:line-through!important}.efb.text-lowercase{text-transform:lowercase!important}.efb.text-uppercase{text-transform:uppercase!important}.efb.text-capitalize{text-transform:capitalize!important}.efb.text-wrap{white-space:normal!important}.efb.text-nowrap{white-space:nowrap!important}.efb.text-break{word-wrap:break-word!important;word-break:break-word!important}.efb.text-primary{color:#0d6efd!important}.efb.text-secondary{color:#6c757d!important}.efb.text-success{color:#198754!important}.efb.text-info{color:#0dcaf0!important}.efb.text-warning{color:#ffc107!important}.efb.text-danger{color:#dc3545!important}.efb.text-light{color:#f8f9fa!important}.efb.text-dark{color:#212529!important}.efb.text-white{color:#fff!important}.efb.text-body{color:#212529!important}.efb.text-muted{color:#6c757d!important}.efb.text-black-50{color:rgba(0,0,0,.5)!important}.efb.text-white-50{color:rgba(255,255,255,.5)!important}.efb.text-reset{color:inherit!important}.efb.bg-primary{background-color:#0d6efd!important}.efb.bg-secondary{background-color:#6c757d!important}.efb.bg-success{background-color:#198754!important}.efb.bg-info{background-color:#0dcaf0!important}.efb.bg-warning{background-color:#ffc107!important}.efb.bg-danger{background-color:#dc3545!important}.efb.bg-light{background-color:#f8f9fa!important}.efb.bg-dark{background-color:#212529!important}.efb.bg-body{background-color:#fff!important}.efb.bg-white{background-color:#fff!important}.efb.bg-transparent{background-color:transparent!important}.efb.bg-gradient{background-image:var(--bs-gradient)!important}.efb.user-select-all{-webkit-user-select:all!important;-moz-user-select:all!important;user-select:all!important}.efb.user-select-auto{-webkit-user-select:auto!important;-moz-user-select:auto!important;user-select:auto!important}.efb.user-select-none{-webkit-user-select:none!important;-moz-user-select:none!important;user-select:none!important}.efb.pe-none{pointer-events:none!important}.efb.pe-auto{pointer-events:auto!important}.efb.rounded{border-radius:.25rem!important}.efb.rounded-0{border-radius:0!important}.efb.rounded-1{border-radius:.2rem!important}.efb.rounded-2{border-radius:.25rem!important}.efb.rounded-3{border-radius:.3rem!important}.efb.rounded-circle{border-radius:50%!important}.efb.rounded-pill{border-radius:50rem!important}.efb.rounded-top{border-top-left-radius:.25rem!important;border-top-right-radius:.25rem!important}.efb.rounded-end{border-top-right-radius:.25rem!important;border-bottom-right-radius:.25rem!important}.efb.rounded-bottom{border-bottom-right-radius:.25rem!important;border-bottom-left-radius:.25rem!important}.efb.rounded-start{border-bottom-left-radius:.25rem!important;border-top-left-radius:.25rem!important}.efb.visible{visibility:visible!important}.efb.invisible{visibility:hidden!important}@media (min-width:576px){.efb.float-sm-start{float:left!important}.efb.float-sm-end{float:right!important}.efb.float-sm-none{float:none!important}.efb.d-sm-inline{display:inline!important}.efb.d-sm-inline-block{display:inline-block!important}.efb.d-sm-block{display:block!important}.efb.d-sm-grid{display:grid!important}.efb.d-sm-flex{display:flex!important}.efb.d-sm-inline-flex{display:inline-flex!important}.efb.d-sm-none{display:none!important}.efb.flex-sm-fill{flex:1 1 auto!important}.efb.flex-sm-row{flex-direction:row!important}.efb.flex-sm-column{flex-direction:column!important}.efb.flex-sm-row-reverse{flex-direction:row-reverse!important}.efb.flex-sm-column-reverse{flex-direction:column-reverse!important}.efb.flex-sm-grow-0{flex-grow:0!important}.efb.flex-sm-grow-1{flex-grow:1!important}.efb.flex-sm-shrink-0{flex-shrink:0!important}.efb.flex-sm-shrink-1{flex-shrink:1!important}.efb.flex-sm-wrap{flex-wrap:wrap!important}.efb.flex-sm-nowrap{flex-wrap:nowrap!important}.efb.flex-sm-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.justify-content-sm-start{justify-content:flex-start!important}.efb.justify-content-sm-end{justify-content:flex-end!important}.efb.justify-content-sm-center{justify-content:center!important}.efb.justify-content-sm-between{justify-content:space-between!important}.efb.justify-content-sm-around{justify-content:space-around!important}.efb.justify-content-sm-evenly{justify-content:space-evenly!important}.efb.align-items-sm-start{align-items:flex-start!important}.efb.align-items-sm-end{align-items:flex-end!important}.efb.align-items-sm-center{align-items:center!important}.efb.align-items-sm-baseline{align-items:baseline!important}.efb.align-items-sm-stretch{align-items:stretch!important}.efb.m-sm-0{margin:0!important}.efb.m-sm-1{margin:.25rem!important}.efb.m-sm-2{margin:.5rem!important}.efb.m-sm-3{margin:1rem!important}.efb.m-sm-4{margin:1.5rem!important}.efb.m-sm-5{margin:3rem!important}.efb.m-sm-auto{margin:auto!important}.efb.mx-sm-0{margin-right:0!important;margin-left:0!important}.efb.mx-sm-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-sm-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-sm-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-sm-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-sm-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-sm-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-sm-0{margin-top:0!important;margin-bottom:0!important}.efb.my-sm-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-sm-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-sm-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-sm-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-sm-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-sm-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-sm-0{margin-top:0!important}.efb.mt-sm-1{margin-top:.25rem!important}.efb.mt-sm-2{margin-top:.5rem!important}.efb.mt-sm-3{margin-top:1rem!important}.efb.mt-sm-4{margin-top:1.5rem!important}.efb.mt-sm-5{margin-top:3rem!important}.efb.mt-sm-auto{margin-top:auto!important}.efb.me-sm-0{margin-right:0!important}.efb.me-sm-1{margin-right:.25rem!important}.efb.me-sm-2{margin-right:.5rem!important}.efb.me-sm-3{margin-right:1rem!important}.efb.me-sm-4{margin-right:1.5rem!important}.efb.me-sm-5{margin-right:3rem!important}.efb.me-sm-auto{margin-right:auto!important}.efb.mb-sm-0{margin-bottom:0!important}.efb.mb-sm-1{margin-bottom:.25rem!important}.efb.mb-sm-2{margin-bottom:.5rem!important}.efb.mb-sm-3{margin-bottom:1rem!important}.efb.mb-sm-4{margin-bottom:1.5rem!important}.efb.mb-sm-5{margin-bottom:3rem!important}.efb.mb-sm-auto{margin-bottom:auto!important}.efb.ms-sm-0{margin-left:0!important}.efb.ms-sm-1{margin-left:.25rem!important}.efb.ms-sm-2{margin-left:.5rem!important}.efb.ms-sm-3{margin-left:1rem!important}.efb.ms-sm-4{margin-left:1.5rem!important}.efb.ms-sm-5{margin-left:3rem!important}.efb.ms-sm-auto{margin-left:auto!important}.efb.p-sm-0{padding:0!important}.efb.p-sm-1{padding:.25rem!important}.efb.p-sm-2{padding:.5rem!important}.efb.p-sm-3{padding:1rem!important}.efb.p-sm-4{padding:1.5rem!important}.efb.p-sm-5{padding:3rem!important}.efb.px-sm-0{padding-right:0!important;padding-left:0!important}.efb.px-sm-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-sm-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-sm-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-sm-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-sm-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-sm-0{padding-top:0!important;padding-bottom:0!important}.efb.py-sm-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-sm-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-sm-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-sm-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-sm-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-sm-0{padding-top:0!important}.efb.pt-sm-1{padding-top:.25rem!important}.efb.pt-sm-2{padding-top:.5rem!important}.efb.pt-sm-3{padding-top:1rem!important}.efb.pt-sm-4{padding-top:1.5rem!important}.efb.pt-sm-5{padding-top:3rem!important}.efb.pe-sm-0{padding-right:0!important}.efb.pe-sm-1{padding-right:.25rem!important}.efb.pe-sm-2{padding-right:.5rem!important}.efb.pe-sm-3{padding-right:1rem!important}.efb.pe-sm-4{padding-right:1.5rem!important}.efb.pe-sm-5{padding-right:3rem!important}.efb.pb-sm-0{padding-bottom:0!important}.efb.pb-sm-1{padding-bottom:.25rem!important}.efb.pb-sm-2{padding-bottom:.5rem!important}.efb.pb-sm-3{padding-bottom:1rem!important}.efb.pb-sm-4{padding-bottom:1.5rem!important}.efb.pb-sm-5{padding-bottom:3rem!important}.efb.ps-sm-0{padding-left:0!important}.efb.ps-sm-1{padding-left:.25rem!important}.efb.ps-sm-2{padding-left:.5rem!important}.efb.ps-sm-3{padding-left:1rem!important}.efb.ps-sm-4{padding-left:1.5rem!important}.efb.ps-sm-5{padding-left:3rem!important}.efb.text-sm-start{text-align:left!important}.efb.text-sm-end{text-align:right!important}.efb.text-sm-center{text-align:center!important}}@media (min-width:768px){.efb.float-md-start{float:left!important}.efb.float-md-end{float:right!important}.efb.float-md-none{float:none!important}.efb.d-md-inline{display:inline!important}.efb.d-md-inline-block{display:inline-block!important}.efb.d-md-block{display:block!important}.efb.d-md-grid{display:grid!important}.efb.d-md-flex{display:flex!important}.efb.d-md-inline-flex{display:inline-flex!important}.efb.d-md-none{display:none!important}.efb.flex-md-fill{flex:1 1 auto!important}.efb.flex-md-row{flex-direction:row!important}.efb.flex-md-column{flex-direction:column!important}.efb.flex-md-row-reverse{flex-direction:row-reverse!important}.efb.flex-md-column-reverse{flex-direction:column-reverse!important}.efb.flex-md-grow-0{flex-grow:0!important}.efb.flex-md-grow-1{flex-grow:1!important}.efb.flex-md-shrink-0{flex-shrink:0!important}.efb.flex-md-shrink-1{flex-shrink:1!important}.efb.flex-md-wrap{flex-wrap:wrap!important}.efb.flex-md-nowrap{flex-wrap:nowrap!important}.efb.flex-md-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.justify-content-md-start{justify-content:flex-start!important}.efb.justify-content-md-end{justify-content:flex-end!important}.efb.justify-content-md-center{justify-content:center!important}.efb.justify-content-md-between{justify-content:space-between!important}.efb.justify-content-md-around{justify-content:space-around!important}.efb.justify-content-md-evenly{justify-content:space-evenly!important}.efb.align-items-md-start{align-items:flex-start!important}.efb.align-items-md-end{align-items:flex-end!important}.efb.align-items-md-center{align-items:center!important}.efb.align-items-md-baseline{align-items:baseline!important}.efb.align-items-md-stretch{align-items:stretch!important}.efb.order-md-first{order:-1!important}.efb.order-md-0{order:0!important}.efb.order-md-1{order:1!important}.efb.order-md-2{order:2!important}.efb.order-md-3{order:3!important}.efb.order-md-4{order:4!important}.efb.order-md-5{order:5!important}.efb.order-md-last{order:6!important}.efb.m-md-0{margin:0!important}.efb.m-md-1{margin:.25rem!important}.efb.m-md-2{margin:.5rem!important}.efb.m-md-3{margin:1rem!important}.efb.m-md-4{margin:1.5rem!important}.efb.m-md-5{margin:3rem!important}.efb.m-md-auto{margin:auto!important}.efb.mx-md-0{margin-right:0!important;margin-left:0!important}.efb.mx-md-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-md-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-md-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-md-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-md-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-md-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-md-0{margin-top:0!important;margin-bottom:0!important}.efb.my-md-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-md-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-md-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-md-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-md-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-md-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-md-0{margin-top:0!important}.efb.mt-md-1{margin-top:.25rem!important}.efb.mt-md-2{margin-top:.5rem!important}.efb.mt-md-3{margin-top:1rem!important}.efb.mt-md-4{margin-top:1.5rem!important}.efb.mt-md-5{margin-top:3rem!important}.efb.mt-md-auto{margin-top:auto!important}.efb.me-md-0{margin-right:0!important}.efb.me-md-1{margin-right:.25rem!important}.efb.me-md-2{margin-right:.5rem!important}.efb.me-md-3{margin-right:1rem!important}.efb.me-md-4{margin-right:1.5rem!important}.efb.me-md-5{margin-right:3rem!important}.efb.me-md-auto{margin-right:auto!important}.efb.mb-md-0{margin-bottom:0!important}.efb.mb-md-1{margin-bottom:.25rem!important}.efb.mb-md-2{margin-bottom:.5rem!important}.efb.mb-md-3{margin-bottom:1rem!important}.efb.mb-md-4{margin-bottom:1.5rem!important}.efb.mb-md-5{margin-bottom:3rem!important}.efb.mb-md-auto{margin-bottom:auto!important}.efb.ms-md-0{margin-left:0!important}.efb.ms-md-1{margin-left:.25rem!important}.efb.ms-md-2{margin-left:.5rem!important}.efb.ms-md-3{margin-left:1rem!important}.efb.ms-md-4{margin-left:1.5rem!important}.efb.ms-md-5{margin-left:3rem!important}.efb.ms-md-auto{margin-left:auto!important}.efb.p-md-0{padding:0!important}.efb.p-md-1{padding:.25rem!important}.efb.p-md-2{padding:.5rem!important}.efb.p-md-3{padding:1rem!important}.efb.p-md-4{padding:1.5rem!important}.efb.p-md-5{padding:3rem!important}.efb.px-md-0{padding-right:0!important;padding-left:0!important}.efb.px-md-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-md-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-md-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-md-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-md-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-md-0{padding-top:0!important;padding-bottom:0!important}.efb.py-md-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-md-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-md-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-md-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-md-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-md-0{padding-top:0!important}.efb.pt-md-1{padding-top:.25rem!important}.efb.pt-md-2{padding-top:.5rem!important}.efb.pt-md-3{padding-top:1rem!important}.efb.pt-md-4{padding-top:1.5rem!important}.efb.pt-md-5{padding-top:3rem!important}.efb.pe-md-0{padding-right:0!important}.efb.pe-md-1{padding-right:.25rem!important}.efb.pe-md-2{padding-right:.5rem!important}.efb.pe-md-3{padding-right:1rem!important}.efb.pe-md-4{padding-right:1.5rem!important}.efb.pe-md-5{padding-right:3rem!important}.efb.pb-md-0{padding-bottom:0!important}.efb.pb-md-1{padding-bottom:.25rem!important}.efb.pb-md-2{padding-bottom:.5rem!important}.efb.pb-md-3{padding-bottom:1rem!important}.efb.pb-md-4{padding-bottom:1.5rem!important}.efb.pb-md-5{padding-bottom:3rem!important}.efb.ps-md-0{padding-left:0!important}.efb.ps-md-1{padding-left:.25rem!important}.efb.ps-md-2{padding-left:.5rem!important}.efb.ps-md-3{padding-left:1rem!important}.efb.ps-md-4{padding-left:1.5rem!important}.efb.ps-md-5{padding-left:3rem!important}.efb.text-md-start{text-align:left!important}.efb.text-md-end{text-align:right!important}.efb.text-md-center{text-align:center!important}}@media (min-width:992px){.efb.float-lg-start{float:left!important}.efb.float-lg-end{float:right!important}.efb.float-lg-none{float:none!important}.efb.d-lg-inline{display:inline!important}.efb.d-lg-inline-block{display:inline-block!important}.efb.d-lg-block{display:block!important}.efb.d-lg-grid{display:grid!important}.efb.d-lg-flex{display:flex!important}.efb.d-lg-inline-flex{display:inline-flex!important}.efb.d-lg-none{display:none!important}.efb.flex-lg-fill{flex:1 1 auto!important}.efb.flex-lg-row{flex-direction:row!important}.efb.flex-lg-column{flex-direction:column!important}.efb.flex-lg-row-reverse{flex-direction:row-reverse!important}.efb.flex-lg-column-reverse{flex-direction:column-reverse!important}.efb.flex-lg-grow-0{flex-grow:0!important}.efb.flex-lg-grow-1{flex-grow:1!important}.efb.flex-lg-shrink-0{flex-shrink:0!important}.efb.flex-lg-shrink-1{flex-shrink:1!important}.efb.flex-lg-wrap{flex-wrap:wrap!important}.efb.flex-lg-nowrap{flex-wrap:nowrap!important}.efb.flex-lg-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.justify-content-lg-start{justify-content:flex-start!important}.efb.justify-content-lg-end{justify-content:flex-end!important}.efb.justify-content-lg-center{justify-content:center!important}.efb.justify-content-lg-between{justify-content:space-between!important}.efb.justify-content-lg-around{justify-content:space-around!important}.efb.justify-content-lg-evenly{justify-content:space-evenly!important}.efb.align-items-lg-start{align-items:flex-start!important}.efb.align-items-lg-end{align-items:flex-end!important}.efb.align-items-lg-center{align-items:center!important}.efb.align-items-lg-baseline{align-items:baseline!important}.efb.align-items-lg-stretch{align-items:stretch!important}.efb.order-lg-first{order:-1!important}.efb.order-lg-0{order:0!important}.efb.order-lg-1{order:1!important}.efb.order-lg-2{order:2!important}.efb.order-lg-3{order:3!important}.efb.order-lg-4{order:4!important}.efb.order-lg-5{order:5!important}.efb.order-lg-last{order:6!important}.efb.m-lg-0{margin:0!important}.efb.m-lg-1{margin:.25rem!important}.efb.m-lg-2{margin:.5rem!important}.efb.m-lg-3{margin:1rem!important}.efb.m-lg-4{margin:1.5rem!important}.efb.m-lg-5{margin:3rem!important}.efb.m-lg-auto{margin:auto!important}.efb.mx-lg-0{margin-right:0!important;margin-left:0!important}.efb.mx-lg-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-lg-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-lg-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-lg-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-lg-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-lg-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-lg-0{margin-top:0!important;margin-bottom:0!important}.efb.my-lg-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-lg-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-lg-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-lg-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-lg-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-lg-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-lg-0{margin-top:0!important}.efb.mt-lg-1{margin-top:.25rem!important}.efb.mt-lg-2{margin-top:.5rem!important}.efb.mt-lg-3{margin-top:1rem!important}.efb.mt-lg-4{margin-top:1.5rem!important}.efb.mt-lg-5{margin-top:3rem!important}.efb.mt-lg-auto{margin-top:auto!important}.efb.me-lg-0{margin-right:0!important}.efb.me-lg-1{margin-right:.25rem!important}.efb.me-lg-2{margin-right:.5rem!important}.efb.me-lg-3{margin-right:1rem!important}.efb.me-lg-4{margin-right:1.5rem!important}.efb.me-lg-5{margin-right:3rem!important}.efb.me-lg-auto{margin-right:auto!important}.efb.mb-lg-0{margin-bottom:0!important}.efb.mb-lg-1{margin-bottom:.25rem!important}.efb.mb-lg-2{margin-bottom:.5rem!important}.efb.mb-lg-3{margin-bottom:1rem!important}.efb.mb-lg-4{margin-bottom:1.5rem!important}.efb.mb-lg-5{margin-bottom:3rem!important}.efb.mb-lg-auto{margin-bottom:auto!important}.efb.ms-lg-0{margin-left:0!important}.efb.ms-lg-1{margin-left:.25rem!important}.efb.ms-lg-2{margin-left:.5rem!important}.efb.ms-lg-3{margin-left:1rem!important}.efb.ms-lg-4{margin-left:1.5rem!important}.efb.ms-lg-5{margin-left:3rem!important}.efb.ms-lg-auto{margin-left:auto!important}.efb.p-lg-0{padding:0!important}.efb.p-lg-1{padding:.25rem!important}.efb.p-lg-2{padding:.5rem!important}.efb.p-lg-3{padding:1rem!important}.efb.p-lg-4{padding:1.5rem!important}.efb.p-lg-5{padding:3rem!important}.efb.px-lg-0{padding-right:0!important;padding-left:0!important}.efb.px-lg-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-lg-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-lg-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-lg-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-lg-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-lg-0{padding-top:0!important;padding-bottom:0!important}.efb.py-lg-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-lg-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-lg-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-lg-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-lg-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-lg-0{padding-top:0!important}.efb.pt-lg-1{padding-top:.25rem!important}.efb.pt-lg-2{padding-top:.5rem!important}.efb.pt-lg-3{padding-top:1rem!important}.efb.pt-lg-4{padding-top:1.5rem!important}.efb.pt-lg-5{padding-top:3rem!important}.efb.pe-lg-0{padding-right:0!important}.efb.pe-lg-1{padding-right:.25rem!important}.efb.pe-lg-2{padding-right:.5rem!important}.efb.pe-lg-3{padding-right:1rem!important}.efb.pe-lg-4{padding-right:1.5rem!important}.efb.pe-lg-5{padding-right:3rem!important}.efb.pb-lg-0{padding-bottom:0!important}.efb.pb-lg-1{padding-bottom:.25rem!important}.efb.pb-lg-2{padding-bottom:.5rem!important}.efb.pb-lg-3{padding-bottom:1rem!important}.efb.pb-lg-4{padding-bottom:1.5rem!important}.efb.pb-lg-5{padding-bottom:3rem!important}.efb.ps-lg-0{padding-left:0!important}.efb.ps-lg-1{padding-left:.25rem!important}.efb.ps-lg-2{padding-left:.5rem!important}.efb.ps-lg-3{padding-left:1rem!important}.efb.ps-lg-4{padding-left:1.5rem!important}.efb.ps-lg-5{padding-left:3rem!important}.efb.text-lg-start{text-align:left!important}.efb.text-lg-end{text-align:right!important}.efb.text-lg-center{text-align:center!important}}@media (min-width:1200px){.efb.float-xl-start{float:left!important}.efb.float-xl-end{float:right!important}.efb.float-xl-none{float:none!important}.efb.d-xl-inline{display:inline!important}.efb.d-xl-inline-block{display:inline-block!important}.efb.d-xl-block{display:block!important}.efb.d-xl-grid{display:grid!important}.efb.d-xl-flex{display:flex!important}.efb.d-xl-inline-flex{display:inline-flex!important}.efb.d-xl-none{display:none!important}.efb.flex-xl-fill{flex:1 1 auto!important}.efb.flex-xl-row{flex-direction:row!important}.efb.flex-xl-column{flex-direction:column!important}.efb.flex-xl-row-reverse{flex-direction:row-reverse!important}.efb.flex-xl-column-reverse{flex-direction:column-reverse!important}.efb.flex-xl-grow-0{flex-grow:0!important}.efb.flex-xl-grow-1{flex-grow:1!important}.efb.flex-xl-shrink-0{flex-shrink:0!important}.efb.flex-xl-shrink-1{flex-shrink:1!important}.efb.flex-xl-wrap{flex-wrap:wrap!important}.efb.flex-xl-nowrap{flex-wrap:nowrap!important}.efb.flex-xl-wrap-reverse{flex-wrap:wrap-reverse!important}.efb.justify-content-xl-start{justify-content:flex-start!important}.efb.justify-content-xl-end{justify-content:flex-end!important}.efb.justify-content-xl-center{justify-content:center!important}.efb.justify-content-xl-between{justify-content:space-between!important}.efb.justify-content-xl-around{justify-content:space-around!important}.efb.justify-content-xl-evenly{justify-content:space-evenly!important}.efb.align-items-xl-start{align-items:flex-start!important}.efb.align-items-xl-end{align-items:flex-end!important}.efb.align-items-xl-center{align-items:center!important}.efb.align-items-xl-baseline{align-items:baseline!important}.efb.align-items-xl-stretch{align-items:stretch!important}.efb.order-xl-first{order:-1!important}.efb.order-xl-0{order:0!important}.efb.order-xl-1{order:1!important}.efb.order-xl-2{order:2!important}.efb.order-xl-3{order:3!important}.efb.order-xl-4{order:4!important}.efb.order-xl-5{order:5!important}.efb.order-xl-last{order:6!important}.efb.m-xl-0{margin:0!important}.efb.m-xl-1{margin:.25rem!important}.efb.m-xl-2{margin:.5rem!important}.efb.m-xl-3{margin:1rem!important}.efb.m-xl-4{margin:1.5rem!important}.efb.m-xl-5{margin:3rem!important}.efb.m-xl-auto{margin:auto!important}.efb.mx-xl-0{margin-right:0!important;margin-left:0!important}.efb.mx-xl-1{margin-right:.25rem!important;margin-left:.25rem!important}.efb.mx-xl-2{margin-right:.5rem!important;margin-left:.5rem!important}.efb.mx-xl-3{margin-right:1rem!important;margin-left:1rem!important}.efb.mx-xl-4{margin-right:1.5rem!important;margin-left:1.5rem!important}.efb.mx-xl-5{margin-right:3rem!important;margin-left:3rem!important}.efb.mx-xl-auto{margin-right:auto!important;margin-left:auto!important}.efb.my-xl-0{margin-top:0!important;margin-bottom:0!important}.efb.my-xl-1{margin-top:.25rem!important;margin-bottom:.25rem!important}.efb.my-xl-2{margin-top:.5rem!important;margin-bottom:.5rem!important}.efb.my-xl-3{margin-top:1rem!important;margin-bottom:1rem!important}.efb.my-xl-4{margin-top:1.5rem!important;margin-bottom:1.5rem!important}.efb.my-xl-5{margin-top:3rem!important;margin-bottom:3rem!important}.efb.my-xl-auto{margin-top:auto!important;margin-bottom:auto!important}.efb.mt-xl-0{margin-top:0!important}.efb.mt-xl-1{margin-top:.25rem!important}.efb.mt-xl-2{margin-top:.5rem!important}.efb.mt-xl-3{margin-top:1rem!important}.efb.mt-xl-4{margin-top:1.5rem!important}.efb.mt-xl-5{margin-top:3rem!important}.efb.mt-xl-auto{margin-top:auto!important}.efb.me-xl-0{margin-right:0!important}.efb.me-xl-1{margin-right:.25rem!important}.efb.me-xl-2{margin-right:.5rem!important}.efb.me-xl-3{margin-right:1rem!important}.efb.me-xl-4{margin-right:1.5rem!important}.efb.me-xl-5{margin-right:3rem!important}.efb.me-xl-auto{margin-right:auto!important}.efb.mb-xl-0{margin-bottom:0!important}.efb.mb-xl-1{margin-bottom:.25rem!important}.efb.mb-xl-2{margin-bottom:.5rem!important}.efb.mb-xl-3{margin-bottom:1rem!important}.efb.mb-xl-4{margin-bottom:1.5rem!important}.efb.mb-xl-5{margin-bottom:3rem!important}.efb.mb-xl-auto{margin-bottom:auto!important}.efb.ms-xl-0{margin-left:0!important}.efb.ms-xl-1{margin-left:.25rem!important}.efb.ms-xl-2{margin-left:.5rem!important}.efb.ms-xl-3{margin-left:1rem!important}.efb.ms-xl-4{margin-left:1.5rem!important}.efb.ms-xl-5{margin-left:3rem!important}.efb.ms-xl-auto{margin-left:auto!important}.efb.p-xl-0{padding:0!important}.efb.p-xl-1{padding:.25rem!important}.efb.p-xl-2{padding:.5rem!important}.efb.p-xl-3{padding:1rem!important}.efb.p-xl-4{padding:1.5rem!important}.efb.p-xl-5{padding:3rem!important}.efb.px-xl-0{padding-right:0!important;padding-left:0!important}.efb.px-xl-1{padding-right:.25rem!important;padding-left:.25rem!important}.efb.px-xl-2{padding-right:.5rem!important;padding-left:.5rem!important}.efb.px-xl-3{padding-right:1rem!important;padding-left:1rem!important}.efb.px-xl-4{padding-right:1.5rem!important;padding-left:1.5rem!important}.efb.px-xl-5{padding-right:3rem!important;padding-left:3rem!important}.efb.py-xl-0{padding-top:0!important;padding-bottom:0!important}.efb.py-xl-1{padding-top:.25rem!important;padding-bottom:.25rem!important}.efb.py-xl-2{padding-top:.5rem!important;padding-bottom:.5rem!important}.efb.py-xl-3{padding-top:1rem!important;padding-bottom:1rem!important}.efb.py-xl-4{padding-top:1.5rem!important;padding-bottom:1.5rem!important}.efb.py-xl-5{padding-top:3rem!important;padding-bottom:3rem!important}.efb.pt-xl-0{padding-top:0!important}.efb.pt-xl-1{padding-top:.25rem!important}.efb.pt-xl-2{padding-top:.5rem!important}.efb.pt-xl-3{padding-top:1rem!important}.efb.pt-xl-4{padding-top:1.5rem!important}.efb.pt-xl-5{padding-top:3rem!important}.efb.pe-xl-0{padding-right:0!important}.efb.pe-xl-1{padding-right:.25rem!important}.efb.pe-xl-2{padding-right:.5rem!important}.efb.pe-xl-3{padding-right:1rem!important}.efb.pe-xl-4{padding-right:1.5rem!important}.efb.pe-xl-5{padding-right:3rem!important}.efb.pb-xl-0{padding-bottom:0!important}.efb.pb-xl-1{padding-bottom:.25rem!important}.efb.pb-xl-2{padding-bottom:.5rem!important}.efb.pb-xl-3{padding-bottom:1rem!important}.efb.pb-xl-4{padding-bottom:1.5rem!important}.efb.pb-xl-5{padding-bottom:3rem!important}.efb.ps-xl-0{padding-left:0!important}.efb.ps-xl-1{padding-left:.25rem!important}.efb.ps-xl-2{padding-left:.5rem!important}.efb.ps-xl-3{padding-left:1rem!important}.efb.ps-xl-4{padding-left:1.5rem!important}.efb.ps-xl-5{padding-left:3rem!important}.efb.text-xl-start{text-align:left!important}.efb.text-xl-end{text-align:right!important}.efb.text-xl-center{text-align:center!important}}@media (min-width:1200px){}@media print{.efb.d-print-inline{display:inline!important}.efb.d-print-inline-block{display:inline-block!important}.efb.d-print-block{display:block!important}.efb.d-print-grid{display:grid!important}.efb.d-print-flex{display:flex!important}.efb.d-print-inline-flex{display:inline-flex!important}.efb.d-print-none{display:none!important}}label input[type="radio"].efb{visibility:hidden}
			</style>
			';
	}
	public function loading_icon_public_efb($classes,$pw ,$fil){
				 $svg = '
				 <style>
				 .efb.circlecontainer {
					display: flex;
					justify-content: space-around;
					height: 15px;
					width: 120px;
					align-items: flex-end;
				}
				.efb.circle {
					background-color: #abb8c3;
					border-radius: 50%;
					width: 15px;
					height: 15px;
					animation: pulseefb 1s linear infinite;
				}
				.efb.delay1 {
					animation-delay: 0.3s;
				}
				.sefb.delay2 {
					animation-delay: 0.6s;
				}
				@keyframes pulseefb {
					0% { transform: scale(1); }
					50% { transform: scale(0.6); }
					100% { transform: scale(1); }
				}
				 </style>
					<div class="efb circlecontainer m-0 p-0 align-bottom">
						<div class="efb circle"></div>
						<div class="efb circle delay1"></div>
						<div class="efb circle delay2"></div>
					</div>
				 ';
		return '
		<h3  class="efb fs-5" style="justify-content: center; align-items: center;  text-align: center;">'. $fil.' <br><span class="efb  text-center fs-7">'.$pw.'</span> </h3>
		';
	}

	public function cache_cleaner_Efb($page_id, $plugins = null) {
		$page_id = intval($page_id);

		if ($page_id <= 0) {
			return false;
		}

		$page_type = get_post_type($page_id);
		$page_url = get_permalink($page_id);
		$page_post = get_post($page_id);

		static $cache_handlers = null;

		if ($cache_handlers === null) {
			$cache_handlers = array(
				'litespeed-cache' => array(
					'check' => function() { return (defined('LSCWP_V') || defined('LSCWP_BASENAME')); },
					'clear' => function($p) { do_action('litespeed_purge_post', $p); }
				),
				'wp-rocket' => array(
					'check' => function() { return function_exists('rocket_clean_post'); },
					'clear' => function($p) { rocket_clean_post($p); }
				),
				'w3-total-cache' => array(
					'check' => function() { return function_exists('w3tc_flush_post'); },
					'clear' => function($p) { w3tc_flush_post($p); }
				),
				'wp-super-cache' => array(
					'check' => function() { return function_exists('wp_cache_post_change'); },
					'clear' => function($p) { $GLOBALS['super_cache_enabled'] = 1; wp_cache_post_change($p); }
				),
				'jetpack' => array(
					'check' => function() { return (class_exists('Jetpack') || defined('JETPACK__VERSION')); },
					'clear' => function($p) { return null; }
				),
				'jetpack-boost' => array(
					'check' => function() { return (class_exists('Automattic\\Jetpack_Boost\\Jetpack_Boost') || defined('JETPACK_BOOST_VERSION')); },
					'clear' => function($p) { return null; }
				),
				'wp-optimize' => array(
					'check' => function() { return class_exists('WPO_Page_Cache'); },
					'clear' => function($p) {
						try {
							if (method_exists('\WPO_Page_Cache', 'delete_single_post_cache')) {
								\WPO_Page_Cache::delete_single_post_cache($p);
							} else {
								do_action('wpo_purge_all');
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'wp-fastest-cache' => array(
					'check' => function() { return function_exists('wpfc_clear_post_cache_by_id'); },
					'clear' => function($p) { wpfc_clear_post_cache_by_id($p); }
				),
				'hummingbird-performance' => array(
					'check' => function() { return has_action('wphb_clear_page_cache'); },
					'clear' => function($p) { do_action('wphb_clear_page_cache', $p); }
				),
				'sg-optimizer' => array(
					'check' => function() { return (function_exists('sg_cachepress_purge_cache') || function_exists('sg_cachepress_purge_post') || class_exists('SiteGround_Optimizer\Supercacher\Supercacher')); },
					'clear' => function($p) {
						try {
							if (function_exists('sg_cachepress_purge_cache')) {
								sg_cachepress_purge_cache(get_permalink($p));
							} elseif (function_exists('sg_cachepress_purge_post')) {
								sg_cachepress_purge_post($p);
							} elseif (class_exists('SiteGround_Optimizer\Supercacher\Supercacher')) {
								\SiteGround_Optimizer\Supercacher\Supercacher::purge_cache();
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'breeze' => array(
					'check' => function() { return has_action('breeze_clear_all_cache'); },
					'clear' => function($p) { do_action('breeze_clear_all_cache'); }
				),
				'cache-enabler' => array(
					'check' => function() { return class_exists('Cache_Enabler'); },
					'clear' => function($p) {
						try {
							if (method_exists('\Cache_Enabler', 'clear_page_cache_by_post_id')) {
								\Cache_Enabler::clear_page_cache_by_post_id($p);
							} elseif (method_exists('\Cache_Enabler', 'clear_cache')) {
								\Cache_Enabler::clear_cache();
							} elseif (method_exists('\Cache_Enabler', 'clear_total_cache')) {
								\Cache_Enabler::clear_total_cache();
							}
						} catch (\Exception $e) {

						} catch (\Error $e) {

						}
					}
				),
				'swift-performance' => array(
					'check' => function() { return (class_exists('Swift_Performance_Cache') && method_exists('Swift_Performance_Cache', 'clear_all_cache')); },
					'clear' => function($p) {
						try {
							\Swift_Performance_Cache::clear_all_cache();
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'comet-cache' => array(
					'check' => function() { return (class_exists('comet_cache') || function_exists('comet_cache_clear_cache')); },
					'clear' => function($p) {
						try {
							if (class_exists('comet_cache') && method_exists('comet_cache', 'clear')) {
								\comet_cache::clear();
							} elseif (function_exists('comet_cache_clear_cache')) {
								comet_cache_clear_cache();
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'autoptimize' => array(
					'check' => function() { return class_exists('autoptimizeCache'); },
					'clear' => function($p) {
						try {

							add_filter('autoptimize_filter_js_exclude', function($exclude) {
								$efb_excludes = 'jquery.min-efb.js,core-efb.js';
								return $exclude ? $exclude . ',' . $efb_excludes : $efb_excludes;
							});
							\autoptimizeCache::clearall();
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'powered-cache' => array(
					'check' => function() { return function_exists('powered_cache_flush_page_cache'); },
					'clear' => function($p) { powered_cache_flush_page_cache($p); }
				),
				'hyper-cache' => array(
					'check' => function() { return function_exists('hyper_cache_flush'); },
					'clear' => function($p) { hyper_cache_flush(); }
				),
				'big-scoots-cache' => array(
					'check' => function() { return (class_exists('BigScoots_Cache') && method_exists('BigScoots_Cache', 'clear_cache')); },
					'clear' => function($p) {
						try {
							\BigScoots_Cache::clear_cache((int) $p);
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'speedycache' => array(
					'check' => function() { return class_exists('SpeedyCache\\Delete'); },
					'clear' => function($p) {
						try {
							\SpeedyCache\Delete::cache($p);
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'clear-cache-for-widgets' => array(
					'check' => function() { return function_exists('ccfm_clear_cache_for_me'); },
					'clear' => function($p) { ccfm_clear_cache_for_me(); }
				),
				'atec-cache-apcu' => array(
					'check' => function() { return (function_exists('atec_wpca_delete_page') && function_exists('atec_wpca_settings') && defined('ATEC_WPCA_APCU')); },
					'clear' => function($p) {
						try {
							$settings = atec_wpca_settings('cache');
							if ($settings) {
								$suffix = (isset($settings['salt']) ? $settings['salt'] : '') . '_p';
								atec_wpca_delete_page($suffix, $p);
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'atec-cache-info' => array(
					'check' => function() { return (function_exists('atec_wpca_delete_page') && function_exists('atec_wpca_settings') && !defined('ATEC_WPCA_APCU')); },
					'clear' => function($p) {
						try {
							$settings = atec_wpca_settings('cache');
							if ($settings) {
								$suffix = (isset($settings['salt']) ? $settings['salt'] : '') . '_p';
								atec_wpca_delete_page($suffix, $p);
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'wpspeed' => array(
					'check' => function() { return class_exists('WPSpeed\\Platform\\Cache'); },
					'clear' => function($p) {
						try {
							\WPSpeed\Platform\Cache::deleteCache();
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'flying-press' => array(
					'check' => function() { return (function_exists('flying_press_purge_post') || has_action('flying_press_purge_everything')); },
					'clear' => function($p) {
						if (function_exists('flying_press_purge_post')) {
							flying_press_purge_post($p);
						} elseif (has_action('flying_press_purge_everything')) {
							do_action('flying_press_purge_everything');
						}
					}
				),
			);
		}

		$dynamic_handlers = array(
			'wp-cloudflare-page-cache' => array(
				'check' => class_exists('SW_CLOUDFLARE_PAGECACHE'),
				'clear' => $page_url ? function($p) use ($page_url) { do_action('swcfpc_purge_cache', array($page_url)); } : null
			),
			'nitropack' => array(
				'check' => (function_exists('nitropack_sdk_purge') || function_exists('nitropack_clean_post_cache')),
				'clear' => function($p) use ($page_url, $page_post) {
					if (function_exists('nitropack_sdk_purge') && $page_url) {
						nitropack_sdk_purge($page_url);
					} elseif (function_exists('nitropack_clean_post_cache') && $page_post) {
						nitropack_clean_post_cache($page_post);
					}
				}
			),
			'wp-rest-cache' => array(
				'check' => class_exists('\\WP_REST_Cache_Plugin\\Includes\\Caching\\Caching'),
				'clear' => function($p) use ($page_type) {
					try {
						\WP_REST_Cache_Plugin\Includes\Caching\Caching::get_instance()->delete_related_caches($p, $page_type);
					} catch (\Exception $e) {
					} catch (\Error $e) {
					}
				}
			),
		);

		$active_plugins = array();

		/* Stored folder slugs whose purge handler is keyed under another name.
		 * Without this, a stored sg-cachepress / swift-performance-lite entry
		 * fills $active_plugins with a slug no handler matches and the
		 * probing fallback below never runs, so nothing is purged. */
		$slug_aliases = array(
			'sg-cachepress' => 'sg-optimizer',
			'swift-performance-lite' => 'swift-performance',
		);

		if ($plugins !== null) {
			$cache_plugins = json_decode($plugins);
			if (!empty($cache_plugins) && is_array($cache_plugins)) {
				foreach ($cache_plugins as $plugin) {
					if (isset($plugin->slug)) {
						$slug = isset($slug_aliases[$plugin->slug]) ? $slug_aliases[$plugin->slug] : $plugin->slug;
						$active_plugins[$slug] = true;
					}
				}
			}
		}

		if (empty($active_plugins)) {

			foreach ($cache_handlers as $slug => $handler) {
				if ($handler['check']()) {
					$active_plugins[$slug] = true;
				}
			}

			foreach ($dynamic_handlers as $slug => $handler) {
				if ($handler['check'] && $handler['clear']) {
					$active_plugins[$slug] = true;
				}
			}
		}

		if (empty($active_plugins)) {

			return false;
		}

		$cleared = 0;
		$failed = 0;

		foreach ($active_plugins as $slug => $val) {

			if (isset($cache_handlers[$slug]) && is_callable($cache_handlers[$slug]['check']) && $cache_handlers[$slug]['check']()) {
				if (is_callable($cache_handlers[$slug]['clear'])) {
					try {
						$result = $cache_handlers[$slug]['clear']($page_id);
						if ($result === null) {

							$failed++;
						} else {
							$cleared++;
						}
					} catch (Exception $e) {
						$failed++;
					}
				} else {
					$failed++;
				}
			}

			elseif (isset($dynamic_handlers[$slug]) && $dynamic_handlers[$slug]['check'] && is_callable($dynamic_handlers[$slug]['clear'])) {
				try {
					$result = $dynamic_handlers[$slug]['clear']($page_id);
					if ($result === null) {
						$failed++;
					} else {
						$cleared++;
					}
				} catch (Exception $e) {
					$failed++;
				}
			} else {
				$failed++;
			}
		}

		if ($cleared > 0) {

			return true;
		}

		return null;
	}

	public function comper_version_efb($v){
		if(version_compare(EMSFB_PLUGIN_VERSION,$v)!=0 ){
			$efbFunction =  get_efbFunction();
			$efbFunction->setting_version_efb_update('null' ,$this->pro_efb );
		}
	}

	public function form_preview_efb(){

		if (  check_ajax_referer('wp_rest', 'nonce') != 1) {
			die();
		}

		// Form preview is a builder-only action (it creates/overwrites a draft
		// page). Gate it with the same custom capability used by the rest of the
		// form builder (see class-Emsfb-create.php), so a low-privileged logged-in
		// user holding a valid wp_rest nonce cannot create/overwrite pages.
		if ( ! current_user_can('Emsfb') ) {
			wp_send_json_error( array( 'm' => esc_html__( 'You are not allowed to do this.', 'easy-form-builder' ) ), 403 );
		}
		$new_page_id = 0;

		$current_user = get_current_user_id();
		if(!isset($_POST['id'])) return;
		$id = sanitize_text_field($_POST['id']);

		$r = 'preview@'. str_replace([' ', '[', ']', '='], '', $id);
		$r = strtolower($r);

		$v = get_option($r);

		if($v != false ){
			 wp_update_post(array(
				'ID'             => $v,
				'post_content'   => ' '.$id.' ',
				'post_status'    => 'draft',
			));
			$new_page_id =$v;
		}else{

			$new_page_id = wp_insert_post(array(
				'post_title'     => esc_html__('Form Preview', 'easy-form-builder'),
				'post_type'      => 'page',
				'post_name'      => 'easy-form-builder-preview',
				'post_content'   => ' '.$id.' ',
				'post_status'    => 'draft',
				'post_author'    => $current_user,
			));
			$v ='preview@'. str_replace([' ', '[', ']', '='], '', $id);
			$v = strtolower($v);
			update_option( $v, $new_page_id);

			$args = [$new_page_id,$v];

			wp_schedule_single_event(time() + 86400, 'delete_preview_page_efb', array($args));
		}
		$preview_url = get_preview_post_link($new_page_id);
		$response = array( 'success' => true, 'data' => $preview_url , 'page_id' => $new_page_id);
		wp_send_json_success($response, 200);
	}
	function delete_preview_page_efb($args) {
		$page_id = $args[0];
		$id = $args[1];
		$post = get_post($page_id);
		if (isset($post) && $post->post_status == 'draft') wp_delete_post($page_id, true);
		delete_option($id);
	}
	function genrate_sacure_code_admin_email($track){
		/* No nested named function here: this method runs once per outgoing
		 * email, and a second declaration in the same request is a fatal
		 * "Cannot redeclare" (admin email + conditional department email). */
		if(isset($this->setting->email_key)){
		}else{
			/* $this->setting may be a partial/failed decode at this point; the old
			 * code re-persisted it as the newest settings row, silently wiping the
			 * saved payment keys. Reload the healed copy before touching storage. */
			if ( ! is_object( $this->setting ) || ! isset( $this->setting->emailSupporter ) ) {
				$healed = get_setting_Emsfb( 'decoded' );
				if ( is_object( $healed ) ) {
					$this->setting = $healed;
				}
			}
			if ( isset( $this->setting->email_key ) ) {
				return md5( $track . $this->setting->email_key );
			}

			/* Reuse a key issued while settings were unreadable, so codes in
			 * already-sent emails keep verifying. */
			$stored = get_option( 'emsfb_email_key', '' );
			$rand = $stored !== '' ? $stored : substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'), 0, 10);

			if ( is_object( $this->setting ) && isset( $this->setting->emailSupporter ) ) {
				$this->setting->email_key = $rand;
				$efbFunction = $this->efbFunction !== null ? $this->efbFunction : get_efbFunction();
				$efbFunction->set_setting_Emsfb(
					wp_json_encode( $this->setting, JSON_UNESCAPED_UNICODE ),
					$this->setting->emailSupporter
				);
			} else {
				/* Settings are unreadable: keep the key in its own option instead of
				 * persisting a partial settings row over the real one. */
				if ( $stored === '' ) {
					update_option( 'emsfb_email_key', $rand );
				}
				if ( ! is_object( $this->setting ) ) {
					$this->setting = new \stdClass();
				}
				$this->setting->email_key = $rand;
			}
		}
		return md5($track . $this->setting->email_key);
	}

	/* Use the shared decoder so all settings readers preserve JSON escapes. */
	public function decode_settings_json_efb( $raw ) {
		$decoded = \emsfb_json_decode_efb($raw);
		return is_object( $decoded ) ? $decoded : null;
	}

	/** F14: rows in the storage format of a submission (efb_encode_rows_for_storage_efb), for an administrator's edit. */
	public function encode_rows_efb($rows) {
		return $this->efb_encode_rows_for_storage_efb($rows);
	}

	/** F14: the submit's "required fields are present" check, for an administrator's edit. */
	public function required_check_efb($form_fields_array, $rows) {
		return $this->validate_required_fields_present_efb($form_fields_array, $rows, true);
	}

	/**
	 * F14-E: the per-field checks of a submission (moved here unchanged from get_form_public_efb(), which calls it),
	 * so an administrator's edit of an entry goes through the same rules (Entries::update). For each field of the
	 * form, the answer rows of that field: the type branch (sanitizing, the saved option's text and price, numbers,
	 * dates, files, signatures, maps …), filter_attributes_by_type_efb(), then the F03 field rules gate.
	 *
	 * $ctx: email_recipients, sms, phone_numbers (the notification lists the e-mail / mobile branches add to),
	 * form_condition ('booking'), upload_ctx (F07 ownership), request_data, raw_passwords, ignored (fields hidden by
	 * Conditional Logic), admin_edit (an administrator's edit: see the guards below).
	 *
	 * @return array is_valid (0|1), ok, rows (validated, in form order), m, field_id, email_recipients, sms, phone_numbers.
	 */
	public function validate_rows_efb(array $form_fields_array, array $submitted_values, array $ctx = array()) {
		$is_valid = 1;
		$error_message = '';
		$error_field_id = '';
		$validated_items = array();
		$validated_item = null;
		$email_recipients = isset($ctx['email_recipients']) && is_array($ctx['email_recipients']) ? $ctx['email_recipients'] : array();
		$sms_notification_enabled = isset($ctx['sms']) ? $ctx['sms'] : 0;
		$phone_numbers = isset($ctx['phone_numbers']) && is_array($ctx['phone_numbers']) ? $ctx['phone_numbers'] : array(array(), array());
		$form_condition = isset($ctx['form_condition']) ? $ctx['form_condition'] : '';
		$upload_ctx_efb = isset($ctx['upload_ctx']) && is_array($ctx['upload_ctx']) ? $ctx['upload_ctx'] : array('form_id' => (int) $this->id, 'buckets' => array(), 'exclude_track' => '');
		$request_data = isset($ctx['request_data']) && is_array($ctx['request_data']) ? $ctx['request_data'] : array();
		$raw_passwords_efb = isset($ctx['raw_passwords']) && is_array($ctx['raw_passwords']) ? $ctx['raw_passwords'] : array();
		if (isset($ctx['ignored']) && is_array($ctx['ignored'])) $_ignored_set = $ctx['ignored'];
		$this->validate_admin_edit_efb = !empty($ctx['admin_edit']);
		foreach ($form_fields_array as $key => $f) {
			$validated_item = null;
			$still_processing = true;
			if ($key < 2 && !isset($f['id_'])){ continue;}
			if ($is_valid == 0) {break;}
			/* F07: an upload field answers with one row per file. Its rows are checked
			 * together (ownership, count, minimum, total); a field Conditional Logic hid
			 * is not checked (its rows are dropped below). */
			if (isset($f['type']) && in_array($f['type'], array('file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder'), true)) {
				if (isset($_ignored_set) && isset($f['id_']) && isset($_ignored_set[$f['id_']])) continue;
				$up_efb = $this->validate_upload_field_efb($f, $submitted_values, $upload_ctx_efb);
				if (!$up_efb['ok']) {
					$is_valid = 0;
					$error_message = $up_efb['m'];
					$error_field_id = $up_efb['field_id'];
					$this->upload_code_efb = $up_efb['code'];
					break;
				}
				foreach ($up_efb['items'] as $up_item_efb) {
					$up_item_efb['type'] = $this->stored_row_type_efb($up_item_efb, $f, $form_fields_array);
					$up_item_efb['name'] = $this->stored_row_name_efb($up_item_efb, $f, $form_fields_array);
					array_push($validated_items, $up_item_efb);
				}
				$this->upload_files_efb = array_merge($this->upload_files_efb, $up_efb['files']);
				$error_message = '';
				$error_field_id = '';
				continue;
			}
			$it = array_filter($submitted_values, function ($item) use ($f, $key, &$is_valid, &$email_recipients, &$validated_item, &$form_fields_array, &$still_processing, &$error_message, &$error_field_id, $form_condition, &$sms_notification_enabled, &$phone_numbers) {
				if ($still_processing == false) {
					return;
				}
				$item = $this->normalize_submitted_row_efb($item, isset($f['type']) ? $f['type'] : '');
				$item_value_len = is_array($item['value'] ?? null) ? count($item['value']) : strlen((string) ($item['value'] ?? ''));
				// F14: an administrator may fill a field the form shows disabled (spec §8.4-3).
				if (!$this->validate_admin_edit_efb && ((isset($f['disabled']) == true &&  $f['disabled'] == 1  && isset($f['hidden']) == false)
						|| (isset($f['disabled']) == true && $f['disabled'] == 1 && isset($f['hidden']) == true && $f['hidden'] == false))
					&& ($item['id_'] == $f['id_'] || $f['id_'] == $item['id_'])
					&& $item_value_len > 1
				) {
					$is_valid = 0;
					$still_processing = false;
					// Name the field, so the visitor is not shown an empty error.
					if (isset($f['name']) && isset($this->lanText['mnvvXXX_'])) {
						$error_message = str_replace('%s', "<b>" . esc_html($f['name']) . "</b>", $this->lanText['mnvvXXX_']);
						$error_field_id = isset($f['id_']) ? $f['id_'] : '';
					}
					return;
				}
				$t = strpos(strtolower($item['type']), 'checkbox');
				if (
					isset($f['id_']) && isset($item['id_']) && ($f['id_'] == $item['id_']
						||  gettype($t) == "integer" && isset($item['id_ob']) && $f['id_'] == $item['id_ob'])
					|| (($f['type'] == "persiaPay" || $f['type'] == "persiapay" || $f['type'] == "payment") && $form_fields_array[0]['type'] == 'payment')
					|| ($item['type'] == 'r_matrix' && isset($item['id_ob']) && $f['id_'] == $item['id_ob'])
				) {
					if (isset($f['name'])) {
						$error_message = $this->lanText['mnvvXXX_'];
						$error_message = str_replace('%s', "<b>" . $f['name'] . "</b>", $error_message);
						$error_field_id = isset($f['id_']) ? $f['id_'] : '';
					}
					// PAY00: a framework gateway field. Its only row is the donation amount the
					// visitor chose; the amount itself is checked by Pricing on payments/create.
					if (isset($f['type']) && is_string($f['type']) && class_exists('\\Emsfb\\Payments\\Registry') && \Emsfb\Payments\Registry::is_field_type($f['type'])) {
						$item = $this->filter_attributes_by_type_efb($item, $f['type']);
						$validated_item = is_array($item) ? \Emsfb\Payments\Field::submitted_row($item, $f) : null;
						$is_valid = ($validated_item !== null || !is_array($item) || !isset($item['value']) || (string) $item['value'] === '') ? 1 : 0;
						$still_processing = false;
						return;
					}
					switch ($f['type']) {
						case 'repeater':
							// F09: the group's own row: its number of rows, already checked and set by Repeater::expand().
							$item = $this->filter_attributes_by_type_efb($item, 'repeater');
							$item['value'] = (string) absint(is_scalar($item['value'] ?? '') ? $item['value'] : 0);
							$validated_item = $item;
							$is_valid = 1;
							$still_processing = false;
							break;
						case 'email':
							$is_valid = 0;
							if (isset($item['value'])) {
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$item['value'] = sanitize_email(self::normalize_email_input_efb($item['value']));
								$is_valid = 1;
								$validated_item = $item;
								$l = strlen($item['value']);
								if (!filter_var($item['value'], FILTER_VALIDATE_EMAIL)) {
									$error_message = str_replace('%s', $f['name'], $error_message);
									$is_valid = 0;
								}

								$e_ar = isset($form_fields_array[0]['email_send_type']) ? $form_fields_array[0]['email_send_type'] : false;
								// F03 §18.1: mlen "0" or "" (the builder's empty Max) means no limit, as the renderers read it.
								if ((isset($f['milen']) && (int) $f['milen'] > $l) || (isset($f['mlen']) && (int) $f['mlen'] > 0 && (int) $f['mlen'] < $l)) {
									$is_valid = 0;
								}
								if (isset($f['noti']) == true && intval($f['noti']) == 1)  $this->email_list_efb($email_recipients, 1, $item['value'], $e_ar);

							}
							$still_processing = false;
							break;
						case "date":
							$is_valid = 0;
							if (isset($item['value'])) {
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$item['value'] = sanitize_text_field($item['value']);
								$v = explode("-", $item['value']);
								if (count($v) == 3 && checkdate($v[1], $v[2], $v[0])) {
									$is_valid = 1;
									$validated_item = $item;
									$current_date = function_exists('wp_date') ? wp_date('Y-m-d') : gmdate('Y-m-d'); // the site's today (Formbuilder's min date says the same)
									if (isset($f['milen']) && $f['milen'] != '') {
										$f['milen'] = intval($f['milen']) == 1 ? $current_date : $f['milen'];
										if ($f['milen'] != '' && (strtotime($f['milen']) > strtotime($item['value']) || strtotime($f['milen']) > strtotime($item['value']))) {
											$is_valid = 0;
										}
									}
									if (isset($f['mlen']) && $f['mlen'] != '') {
										$f['mlen'] = intval($f['mlen']) == 1 ? $current_date : $f['mlen'];
										if ($f['mlen'] != '' && (strtotime($f['mlen']) < strtotime($item['value']) || strtotime($f['mlen']) < strtotime($item['value']))) {
											$is_valid = 0;
										}
									}
								} else {
									$validated_item = "";
									$is_valid = 0;
								}
							}
							$still_processing = false;
							break;
						case 'url':
							$is_valid = 0;
							if (isset($item['value'])) {
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$raw_url = is_string($item['value']) ? trim($item['value']) : '';
								$item['value'] = sanitize_url($raw_url);
								$is_valid = 1;
								/* The browser accepts only http(s) addresses with a dotted
								 * host; sanitize_url() turns plain text into
								 * "http://not%20a%20url", which used to be stored. */
								if ($raw_url !== '') {
									$url_host = wp_parse_url($item['value'], PHP_URL_HOST);
									if (!preg_match('#^https?://#i', $raw_url) || !is_string($url_host) || strpos($url_host, '.') === false) {
										$is_valid = 0;
									}
								}
								$l = strlen($item['value']);
								// F03 §18.1: mlen "0" or "" (the builder's empty Max) means no limit, as the renderers read it.
								if ((isset($f['milen']) && (int) $f['milen'] > $l) || (isset($f['mlen']) && (int) $f['mlen'] > 0 && (int) $f['mlen'] < $l)) {
									$is_valid = 0;
								}
							}

							$validated_item = $item;
							$still_processing = false;
							break;
						case 'mobile':
							$is_valid = 0;
							if (isset($item['value'])) {
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$item['value'] = sanitize_text_field($item['value']);
								$is_valid = 0;
								// Persian/Arabic digits and direction marks (pages cached before the
								// browser started converting them) would reach the SMS gateway as is.
								$item['value'] = preg_replace('/\s+/', '', self::normalize_phone_input_efb($item['value']));
								if (isset($f['smsnoti']) && intval($f['smsnoti']) == 1) {
									$sms_notification_enabled = 1;
									array_push($phone_numbers[1], $item['value']);
								}
								$l = isset($f['c_n']) && count($f['c_n']) >= 1 ? $f['c_n'] : ['all'];
								array_filter($l, function ($no) use ($item, &$is_valid) {
									$pos = strrpos($item['value'], '+');
									if ($pos !== false) {
										$item['value'] = substr($item['value'], $pos);
									}

									$v = strpos($item['value'], '+' . $no);
									if (strpos($item['value'], '+' . $no) === 0 || $no == 'all') $is_valid = 1;
								});
							}
							$validated_item = $item;
							$still_processing = false;
							break;
						case 'radio':
						case 'payRadio':
						case 'chlRadio':
						case 'imgRadio':
							$is_valid = 0;
							// F05: the "Other" choice ({field}_oth): plain text, length-limited, never priced; refused when the field has none.
							if (class_exists('\\Emsfb\\Choices') && \Emsfb\Choices::is_other_row($f, $item)) {
								$oth_efb = \Emsfb\Choices::other_row($f, $item, $this->lanText);
								$is_valid = $oth_efb['ok'] ? 1 : 0;
								$validated_item = $oth_efb['row'];
								if (!$oth_efb['ok']) { $error_message = $oth_efb['m']; $error_field_id = (string) $f['id_']; $this->choices_code_efb = $oth_efb['code']; }
								$still_processing = false;
								break;
							}
							if (isset($item['value'])) {
								/* The saved field decides the row's kind. The price and
								 * image lookups below key on it, and so does the attribute
								 * allow-list, so a browser-supplied type must not steer
								 * either. */
								$item['type'] = $f['type'];
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$item['value'] = sanitize_text_field($item['value']);
								$radio_parent_efb = (string) $f['id_'];
								array_filter($form_fields_array, function ($fr, $ki) use (&$item, &$validated_item, &$is_valid, &$form_fields_array, $form_condition, &$error_message, $radio_parent_efb, $f) {
									// F05: the chosen option must be one of this field's own options (an option id of another field was accepted).
									if (isset($fr['id_']) && isset($item['id_ob']) && $fr['id_'] == $item['id_ob'] && (string) ($fr['parent'] ?? '') === $radio_parent_efb) {
										$item['value'] = $fr['value'];
										$is_valid = 1;
										/* strpos() finds "pay" at offset 0 of "payRadio", and
										 * 0 != false is false - so the saved price was never
										 * applied and the browser's price (admitted by the
										 * payRadio allow-list) was stored instead. */
										if (strpos($item['type'], 'pay') !== false) {
											if (isset($fr['price'])) { $item['price'] = $fr['price']; } else { unset($item['price']); }
										}
										$t = strpos($item['type'], 'img');
										if (isset($fr['src'])) {
											$item['src'] = $fr['src'];
											$item['sub_value'] = $fr['sub_value'];
										}
										if ($form_condition == 'booking') {
											// SPLIT §9.1: the frozen expiry check of a booking choice (efb_choice_option_state: the Booking add-on may decide).
											$opt_st_efb = $this->choice_option_state_efb($fr, $f);
											if (!$opt_st_efb['open']) {
												$is_valid = 0;
												$error_message = $opt_st_efb['m'];
											}
											// F05: the capacity (mlen) is taken atomically in insert_message_db() (\Emsfb\Stock), not counted here.
										}
										$validated_item = $item;
										return;
									}
								}, ARRAY_FILTER_USE_BOTH);
							}
							$still_processing = false;
							break;
						case 'switch':
							$is_valid = 0;
							if (isset($item['value'])) {
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$item['value'] = sanitize_text_field($item['value']);
								array_filter($form_fields_array, function ($fr) use ($item, &$validated_item, &$is_valid) {
									if (isset($fr['id_']) && isset($item['id_']) && $fr['id_'] == $item['id_']) {
										$item['value'] = $item['value'] == '1' ?   $fr['on'] : $fr['off'];
										$validated_item = $item;
										$is_valid = 1;
										return;
									}
								});
							}
							$still_processing = false;
							break;
						case 'option':
							$is_valid = 0;
							if (isset($item['value'])) {
								/* An option row belongs to the checkbox-family field named
								 * by its id_. Store it under that field's saved type: the
								 * viewer groups on it, the email prices on it, and a
								 * browser that names some other type must not pick the
								 * render branch. A row whose parent is not a checkbox
								 * field is not an option answer at all. */
								$option_parent_type = $this->parent_field_type_efb($item['id_'] ?? null, $form_fields_array);
								if ($option_parent_type === '' || strpos(strtolower($option_parent_type), 'checkbox') === false) {
									$validated_item = null;
									$still_processing = false;
									break;
								}
								$item['type'] = $option_parent_type;
								$item['value'] = sanitize_text_field($item['value']);
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								/* The 'option' allow-list admits price and qty for the
								 * priced and free-text checkbox kinds. On any other parent a
								 * browser-supplied price is not overwritten below and would
								 * be summed into the viewer's "total paid"; qty is only ever
								 * typed into a chlCheckBox's companion input. */
								if (is_array($item)) {
									if (stripos($option_parent_type, 'pay') === false) unset($item['price']);
									if (stripos($option_parent_type, 'chl') === false) unset($item['qty']);
								}
								/* F05: the option must belong to the field the row names
								 * (an option id of another field was stored under this one). */
								if (((isset($f['id_']) && isset($item['id_ob']) && $f['id_'] == $item['id_ob'])
									|| (isset($f['id_']) && isset($item['id_']) && $f['type'] == "chlCheckBox"  && $f['id_'] == $item['id_ob']))
									&& (!isset($f['parent']) || (string) $f['parent'] === (string) ($item['id_'] ?? ''))
								) {
									/* The saved option's own text, as for radio: the browser's
									 * label is only a claim, and any text sent with a real
									 * option id used to be stored as the answer. */
									$item['value'] = isset($f['value']) && is_string($f['value']) ? $f['value'] : $this->sanitize_value_efb($item['value'],'option');
									$validated_item = $item;
									$is_valid = 1;
									$t = strpos($item['type'], 'pay');
									if (gettype($t) != 'boolean') {
										$item['price'] = $f['price'];
									}
									if ($form_condition == 'booking') {
										// SPLIT §9.1: the frozen expiry check (efb_choice_option_state: the Booking add-on may decide).
										// The option row, and its field (the checkbox the option belongs to), as in the other branches.
										$opt_parent_efb = array();
										foreach ($form_fields_array as $pf_efb) { if (is_array($pf_efb) && isset($pf_efb['id_'], $f['parent']) && (string) $pf_efb['id_'] === (string) $f['parent']) { $opt_parent_efb = $pf_efb; break; } }
										$opt_st_efb = $this->choice_option_state_efb($f, $opt_parent_efb);
										if (!$opt_st_efb['open']) {
											$is_valid = 0;
											$error_message = $opt_st_efb['m'];
										}
										// F05: the capacity (mlen) is taken atomically in insert_message_db() (\Emsfb\Stock).
									}
								}
							}
							$still_processing = false;
							break;
						case 'r_matrix':
							$is_valid = 0;
							$item['value'] = sanitize_text_field($item['value']);
							$item = $this->filter_attributes_by_type_efb($item,$f['type']);
							/* A loose comparison let "3 anything" through as a score. */
							if (!is_array($item) || !is_string($item['value'] ?? null) || preg_match('/^[1-5]$/', trim($item['value'])) !== 1) {
								$m =  $this->lanText['somethingWentWrongPleaseRefresh'] . '<br>' . esc_html__('Error Code', 'easy-form-builder') . ': 600';
								$response = array('success' => false, 'm' => $m);
								wp_send_json_success($response, 200);
							}
							$is_valid = 1;
							$item['name'] = $f['value'];
							$item['label'] = "";
							foreach ($form_fields_array as $k => $v) {
								if ($v['type'] == 'table_matrix' && $v['id_'] == $item['id_']) {
									$item['label'] = $v['name'];
									break;
								}
							}
							$validated_item = $item;
							$still_processing = false;
							break;
						case 'pointr5':
							$is_valid = 0;
							if (isset($item['value']) && is_numeric($item['value'])) {
								$item['value'] = intval(sanitize_text_field($item['value']));
								$item = $this->filter_attributes_by_type_efb($item, $f['type']);

								if ($item['value'] >= 1 && $item['value'] <= 5) {
									$is_valid = 1;
									$validated_item = $item;
								}
							}
							$still_processing = false;
							break;
						case 'pointr10':
							$is_valid = 0;
							if (isset($item['value']) && is_numeric($item['value'])) {
								$item['value'] = intval(sanitize_text_field($item['value']));
								$item = $this->filter_attributes_by_type_efb($item, $f['type']);

								if ($item['value'] >= 0 && $item['value'] <= 10) {
									$is_valid = 1;
									$validated_item = $item;
								}
							}
							$still_processing = false;
							break;
						case 'rating':
							$is_valid = 0;
							if (isset($item['value']) && is_numeric($item['value'])) {
								$item['value'] = intval(sanitize_text_field($item['value']));
								$item = $this->filter_attributes_by_type_efb($item, $f['type']);

								if ($item['value'] >= 1 && $item['value'] <= 5) {
									$is_valid = 1;
									$validated_item = $item;
								}
							}
							$still_processing = false;
							break;
						case 'multiselect':
							$is_valid = 0;
							if (isset($item['value'])) {
								$item['value'] = sanitize_text_field($item['value']);
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$validated_item = null;
								$rs = explode("@efb!", $item['value']);
								array_filter($form_fields_array, function ($fr) use ($item, &$validated_item, $rs) {
									// "&amp;" in a template option vs the "&" the browser sends
									foreach ($rs as $k => $v) {
										if (isset($item['type'])  && $fr['type'] == "option" && isset($fr['value']) && isset($v) && $this->same_option_text_efb($fr['value'], $v) &&  $fr['parent'] == $item['id_']) {
											$validated_item == null ? $validated_item = $v . '@efb!' : $validated_item = $validated_item . $v . '@efb!';
										}
									}
								});
								if ($validated_item != null) $is_valid = 1;
								$item['value'] = $validated_item;
								$validated_item = $item;
								// F05: minSelect / maxSelect on the server too (only the minimum was checked, in the page).
								if ($is_valid == 1 && class_exists('\\Emsfb\\Choices')) {
									$ms_lim_efb = \Emsfb\Choices::limit_check($f, count(array_filter(explode('@efb!', (string) $item['value']), 'strlen')), $this->lanText);
									if ($ms_lim_efb) { $is_valid = 0; $error_message = $ms_lim_efb['m']; $error_field_id = $ms_lim_efb['field_id']; $this->choices_code_efb = $ms_lim_efb['code']; $validated_item = null; }
								}
							}
							$still_processing = false;
							break;
						case 'select':
						case 'paySelect':
							$is_valid = 0;
							if (isset($item['value'])) {
								$item['value'] = sanitize_text_field($item['value']);
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								array_filter($form_fields_array, function ($fr, $ki) use ($item, &$validated_item, &$is_valid, &$form_fields_array, $form_condition, &$error_message, $f) {
									if (isset($item['type'])  && $fr['type'] == "option" && isset($fr['value']) && isset($item['value']) && $this->same_option_text_efb($fr['value'], $item['value']) &&  $fr['parent'] == $item['id_']) {
										$is_valid = 1;
										$item['value'] = $fr['value'];
										// PAY-2: the stored price.
										if ($f['type'] === 'paySelect' && isset($fr['price'])) $item['price'] = $fr['price'];
										$validated_item = $item;
										$still_processing = false;
										if ($form_condition == 'booking') {
											// SPLIT §9.1: the frozen expiry check of a booking choice (efb_choice_option_state: the Booking add-on may decide).
											$opt_st_efb = $this->choice_option_state_efb($fr, $f);
											if (!$opt_st_efb['open']) {
												$is_valid = 0;
												$error_message = $opt_st_efb['m'];
											}
											// F05: the capacity (mlen) is taken atomically in insert_message_db() (\Emsfb\Stock).
										}
										return;
									}
								}, ARRAY_FILTER_USE_BOTH);
							}
							$still_processing = false;
							break;
						case 'ranking':
							// F05-G: an order of the saved choices (all, or the first rank_top), no repeats; value and ov rebuilt here.
							$is_valid = 0;
							if (class_exists('\\Emsfb\\Choices')) {
								$item = $this->filter_attributes_by_type_efb($item, 'ranking');
								$rk_efb = is_array($item) ? \Emsfb\Choices::ranking_row($f, $item, $form_fields_array, $this->lanText) : array('ok' => false, 'row' => null, 'm' => '', 'code' => 'efb_choice_ranking');
								$is_valid = $rk_efb['ok'] ? 1 : 0;
								$validated_item = $rk_efb['row'];
								if (!$rk_efb['ok']) { $error_message = $rk_efb['m']; $error_field_id = (string) $f['id_']; $this->choices_code_efb = $rk_efb['code']; }
							}
							$still_processing = false;
							break;
						case 'stateProvince':
						case 'statePro':
						case 'conturyList':
						case 'country':
						case 'city':
						case 'cityList':
							$is_valid = 0;
							if (isset($item['value'])) {
								$is_valid = 1;
								$item['value']= sanitize_text_field($item['value']);
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$validated_item = $item;
							}
							$still_processing = false;
							break;
						case 'sample':
							/* Was stored verbatim — no sanitising, no attribute
							 * filtering, and the browser-supplied type kept — so a
							 * submission to a sample field persisted raw. Put it through
							 * the same allow-list every other field uses and pin the type
							 * to the saved field, so nothing untrusted survives here. */
							if (isset($item['value']) && is_string($item['value'])) {
								$item['value'] = sanitize_text_field($item['value']);
							}
							$item = $this->filter_attributes_by_type_efb($item, $f['type']);
							if (is_array($item)) { $item['type'] = $f['type']; }
							$validated_item = $item;
							$still_processing = false;
							break;
						case 'persiaPay':
						case 'persiapay':
						case 'payment':
							if ($form_fields_array[0]['type'] == 'payment') {
								$item['amount'] = sanitize_text_field($item['amount'] ?? '');
								$item['id_'] = sanitize_text_field($item['id_'] ?? '');
								$item['name'] = sanitize_text_field($item['name'] ?? '');
								if (isset($item['value']) && is_string($item['value'])) {
									$item['value'] = sanitize_text_field($item['value']);
								}
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);

								$validated_item = $item;
								$still_processing = false;
								$is_valid = 1;
							} else {
								$is_valid = 0;
							}
							break;
						case 'file':
						case 'dadfile':
						case 'audio_recorder':
						case 'video_recorder':
						case 'screen_recorder':
							$d = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) :'';
							$item = $this->filter_attributes_by_type_efb($item,$f['type']);
							/* The server determines the kind from the saved form. Do not
							 * retain a browser-supplied MIME/type in the response row. */
							$item['type'] = $f['type'];
							if (isset($item['url']) && strlen($item['url']) > 5) {
								$is_valid = 0;
								$ar = ['http://www.' . $d, 'https://www.' . $d, 'http://' . $d, 'https://' . $d];
								$s = 0;
								foreach ($ar as  $r) {
									$c = strpos($item['url'], $r);
									if (gettype($c) != 'boolean' && $c == 0) {
										$s = 1;
									}
								}
							$upload_validation = $s == 1 ? $this->validate_submitted_upload_url_efb($item['url'], $f) : false;
							if ($upload_validation === true) {
									$item['url'] = sanitize_url($item['url']);
									/* The client always sends the "@file@" marker here and
									 * every reader (viewer, email, CSV) recognises an upload
									 * by it. It was the one attribute of this row stored
									 * verbatim, so pin it rather than carry a free string. */
									$item['value'] = '@file@';
									$validated_item = $item;
									$is_valid = 1;
								} else {
									$item = null;
									$validated_item = null;
									$is_valid = 0;
									/* Name the field holding the rejected file. The
									 * attribution recorded before this switch belongs to
									 * whichever field matched last, so leaving it in place
									 * reported the problem against a neighbouring field. */
									$error_field_id = isset($f['id_']) ? $f['id_'] : '';
									$error_message = is_string($upload_validation) && $upload_validation !== ''
										? $upload_validation
										: \Emsfb\Upload_Guard::type_message();
								}
							} else {
								/* The row names this upload field and carries something other
								 * than the seeded default, but no usable URL - the upload never
								 * completed. Leaving $is_valid untouched here let it inherit the
								 * previous field's success, so the file was dropped without
								 * a word and whichever field failed next took the blame.
								 * Untouched placeholders never reach this branch: they are
								 * removed by strip_untouched_upload_rows_efb() up front. */
								$item = null;
								$validated_item = null;
								$is_valid = 0;
								$error_field_id = isset($f['id_']) ? $f['id_'] : '';
								$error_message = isset($this->lanText['mnvvXXX_']) && isset($f['name'])
									? str_replace('%s', '<b>' . $f['name'] . '</b>', $this->lanText['mnvvXXX_'])
									: \Emsfb\Upload_Guard::type_message();
							}
							$still_processing = false;
							break;
						case 'esign':
							$is_valid = 0;
							/* A signature is a canvas-exported PNG data URL and nothing
							 * else. The prefix check on its own let a value like
							 * "data:image/png;base64,<img onerror=...>" through, because
							 * the tail was never decoded or validated.
							 * canonical_esign_value_efb() decodes the tail, confirms the
							 * bytes are a real PNG image and hands back a re-encoded
							 * data URL, so only bytes the server produced are stored. */
							$esign_value = isset($item['value']) ? $this->canonical_esign_value_efb($item['value']) : '';
							if ($esign_value !== '') {
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								// F10-E: sig_mode / sig_text / sig_font only on a field that allows typing (a forged "type" on a draw-only field is dropped).
								if (is_array($item)) $item = $this->esign_row_efb($item, $f);
								if (is_array($item)) {
									$item['value'] = $esign_value;
									/* The kind of a stored row is decided by the saved field,
									 * never by the browser. Mirrors the upload branch and
									 * closes the esign->r_matrix render type-confusion: the
									 * admin viewer dispatches on this type. */
									$item['type'] = $f['type'];
									$validated_item = $item;
									$is_valid = 1;
								}
							}
							$still_processing = false;
							break;
						case 'blanks':
							// F10 phase 2: the Fill in the Blanks add-on checks the answers (efb_blanks_row): a row, or a message.
							$fib_efb = apply_filters('efb_blanks_row', null, $item, $f, $this->lanText);
							$is_valid = is_array($fib_efb) ? 1 : 0;
							$validated_item = $is_valid ? $fib_efb : null;
							if (is_string($fib_efb)) { $error_message = $fib_efb; $error_field_id = (string) $f['id_']; }
							$still_processing = false;
							break;
						case 'maps':
							/* filter_attributes_by_type_efb skips the 'value' key for
							 * every type, so a marker's address rode into storage
							 * completely raw — only lat/lng were ever validated.
							 * Sanitize it here, the same way every other free-text
							 * value in this switch is hardened. Also build
							 * $validated_item from the filtered $item (as the other
							 * cases do) instead of the pre-filter copy, so the
							 * sanitized address actually reaches storage. */
							$is_valid = 1;
							$c = 0;
							$item = $this->filter_attributes_by_type_efb($item,$f['type']);
							$markers = array();
							foreach ((is_array($item['value'] ?? null) ? $item['value'] : array()) as $value) {
								$c += 1;
								if (!is_array($value) || !isset($value['lat'], $value['lng']) || !is_scalar($value['lat']) || !is_scalar($value['lng'])
									|| is_numeric($value['lat']) == false || is_numeric($value['lng']) == false) {
									$is_valid = 0;
									continue;
								}
								/* A marker is exactly lat, lng and address; anything else
								 * the browser attached is dropped rather than stored. */
								$markers[] = array(
									'lat'     => $value['lat'],
									'lng'     => $value['lng'],
									'address' => isset($value['address']) && is_scalar($value['address']) ? sanitize_text_field((string) $value['address']) : '',
								);
							}
							$item['value'] = $markers;
							$validated_item = $is_valid ? $item : null;
							if ($c != $f['mark']) {
								$is_valid = 0;
								$validated_item = null;
								$error_message = $this->lanText['mnvvXXX_'];
								$error_message = str_replace('%s', "<b>" . $f['name'] . "</b>", $error_message);
							}
							$still_processing = false;
							break;
						case 'color':
							$is_valid = 0;
							$item = $this->filter_attributes_by_type_efb($item,$f['type']);
							/* The value lands in a style attribute (viewer and email), so
							 * it has to be exactly the #rrggbb an <input type="color">
							 * produces. "starts with # and is 7 long" still let six
							 * arbitrary characters through, and measured them before
							 * checking the value was a string at all. */
							if (isset($item['value']) && is_string($item['value']) && preg_match('/^#[0-9a-fA-F]{6}$/', $item['value']) === 1) {
								$item['value'] = strtolower($item['value']);
								$is_valid = 1;
								$validated_item = $item;
							}
							$still_processing = false;
							break;
						case 'range':
						case 'number':
						case 'prcfld':
							$is_valid = 0;
							/* F04: a number or slider is read with local digits and separators, and a field with the
							 * F04 keys is checked for decimals, step and its limits as decimals (Calc::check_row());
							 * an old field keeps today's rule and today's stored text. */
							if ($f['type'] !== 'prcfld' && class_exists('\\Emsfb\\Calc')) {
								$num_efb = \Emsfb\Calc::check_row($f, is_array($item) ? $item : array(), $this->lanText, isset($form_fields_array[0]) ? $form_fields_array[0] : null);
								if ($num_efb['ok']) {
									$num_efb['row']['value'] = sanitize_text_field((string) $num_efb['row']['value']);
									$validated_item = $this->filter_attributes_by_type_efb($num_efb['row'], $f['type']);
									$is_valid = is_array($validated_item) ? 1 : 0;
									// The display of an F04 number (e-mail, viewer): the server's own, never the browser's.
									if (is_array($validated_item)) $validated_item = \Emsfb\Calc::with_display($validated_item, $f, isset($form_fields_array[0]) ? $form_fields_array[0] : null);
								} else {
									$error_message = $num_efb['m'];
									$error_field_id = isset($f['id_']) ? $f['id_'] : '';
									$this->num_code_efb = $num_efb['code'];
								}
								$still_processing = false;
								break;
							}
							/* SPLIT §6.4 (open question 1, approved by owner 2026-11-14): without the Numbers & Calculations
							 * add-on a plain number still reads Persian, Arabic-Indic and full-width digits (a fix F04
							 * brought, kept in core), so "۱۲" is the number 12 and not a refusal. */
							if ($f['type'] === 'number' && isset($item['value']) && is_string($item['value']) && class_exists('\\Emsfb\\Masks')) {
								$item['value'] = str_replace("\u{066B}", '.', \Emsfb\Masks::normalize_digits(trim($item['value'])));
							}
							if (isset($item['value']) && is_numeric($item['value'])) {
								$item['value'] = sanitize_text_field($item['value']);
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$is_valid = 1;
								$validated_item = $item;
								/* Min and Max of a number, price or range input are the
								 * lowest and highest value, as the builder labels them and
								 * the browser checks them; comparing the digit count
								 * refused every value of an "Age 18-99" field. A Max of 0
								 * means no maximum, as in the browser. */
								$number = (float) $item['value'];
								if (isset($f['milen']) && is_numeric($f['milen']) && $number < (float) $f['milen']) {
									$is_valid = 0;
								} else if (isset($f['mlen']) && is_numeric($f['mlen']) && (float) $f['mlen'] != 0 && $number > (float) $f['mlen']) {
									$is_valid = 0;
								}
							}
							$still_processing = false;
							break;
						case 'calc':
							// F04: what the browser says a calc field is never kept; the server computes every result
							// after this loop (Calc::submit_rows()) from the checked answers.
							$is_valid = 1;
							$validated_item = null;
							$still_processing = false;
							break;
						case 'hiddenField':
							// F08: the value was rebuilt by smart_hidden_rows_efb() (server tags) or cleaned
							// (visitor tags); field tags are resolved after this loop from the checked answers.
							$item = $this->filter_attributes_by_type_efb($item, 'hiddenField');
							$is_valid = is_array($item) ? 1 : 0;
							if (is_array($item)) $item['value'] = \Emsfb\Smart_Tags::clean_value(sanitize_text_field(isset($item['value']) && is_scalar($item['value']) ? (string) $item['value'] : ''));
							$validated_item = $item;
							$still_processing = false;
							break;
						case 'advdate':
							// F06: the server is the judge of every rule (today in the field's zone), and
							// rebuilds cal / local / disp / tz / mode / v from the canonical value.
							$adv_efb = $this->advdate_check_efb($f, $item);
							$is_valid = $adv_efb['ok'] ? 1 : 0;
							$validated_item = $adv_efb['row'];
							if (!$adv_efb['ok']) {
								$error_message = $adv_efb['m'];
								$error_field_id = isset($f['id_']) ? $f['id_'] : '';
							}
							$still_processing = false;
							break;
						case 'pdate':
						case 'ardate':
							// A typed Jalali/Hijri date was stored as any text (free
							// text, mixed digits), and reached email, SMS and Sheets.
							$is_valid = 0;
							if (isset($item['value']) && is_scalar($item['value'])) {
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								$raw_date = trim(sanitize_text_field((string) $item['value']));
								if ($raw_date === '') {
									$item['value'] = '';
									$is_valid = 1;
								} else {
									$date_value = self::normalize_typed_date_efb($raw_date, $f['type'] === 'pdate' ? 'jalali' : 'hijri');
									if ($date_value !== null) {
										$item['value'] = $date_value;
										$is_valid = 1;
									} elseif (empty($f['required']) || (string) $f['required'] === '0') {
										// An optional date nobody can read (an old cached page, a
										// value filled in by another script) is dropped instead of
										// refusing the whole submission over it.
										$item['value'] = '';
										$is_valid = 1;
									}
								}
							}
							$validated_item = $item;
							$still_processing = false;
							break;
						case 'textarea':
							/* F10-C: a rich textarea's answer is HTML: the allow-list (wp_kses), a raw size cap, the
							 * field's milen / mlen on its text (the browser counts the same), fmt = html written here.
							 * Any other textarea goes on to default: exactly as before. */
							if (class_exists('\\Emsfb\\Layout') && \Emsfb\Layout::rich_on($f) && isset($item['value'])) {
								$is_valid = 0;
								list($rich_ok_efb, $rich_html_efb, , $rich_code_efb) = \Emsfb\Layout::rich_check($item['value'], $f);
								if (!$rich_ok_efb) {
									$len_custom_efb = class_exists('\Emsfb\Field_Rules') ? array(\Emsfb\Field_Rules::custom_msg($f, 'minlen'), \Emsfb\Field_Rules::custom_msg($f, 'maxlen')) : array(null, null);
									if ($rich_code_efb === 'min') {
										$error_message = $len_custom_efb[0] !== null ? $len_custom_efb[0] : strtr($this->lanText['ptrnMmm_'], array('%1$s' => '<b>' . esc_html($f['name']) . '</b>', '%2$s' => '<b>' . (int) $f['milen'] . '</b>'));
									} elseif ($rich_code_efb === 'max') {
										$error_message = $len_custom_efb[1] !== null ? $len_custom_efb[1] : strtr($this->lanText['ptrnMmx_'], array('%1$s' => '<b>' . esc_html($f['name']) . '</b>', '%2$s' => '<b>' . (int) $f['mlen'] . '</b>'));
									} else {
										$error_message = str_replace('%s', '<b>' . esc_html($f['name']) . '</b>', $this->lanText['mnvvXXX_']);
									}
									$error_field_id = isset($f['id_']) ? $f['id_'] : '';
									$still_processing = false;
									break;
								}
								$item = $this->filter_attributes_by_type_efb($item, $f['type']);
								if (is_array($item)) {
									$item['value'] = $rich_html_efb;
									$item['fmt'] = 'html';
									$is_valid = 1;
								}
								$validated_item = $item;
								$still_processing = false;
								break;
							}
							// no break: a plain textarea is checked by default, as before F10.
						default:
							$is_valid = 0;
							$t	= strtolower($item['type']);
							$t = strpos(strtolower($f['type']), 'checkbox');
							$b = strpos(strtolower($f['type']), 'chlcheckbox');
							// F05: the "Other" row of a checkbox field (the option rows are checked in case 'option').
							if (gettype($t) == "integer" && class_exists('\\Emsfb\\Choices') && \Emsfb\Choices::is_other_row($f, $item)) {
								$oth_efb = \Emsfb\Choices::other_row($f, $item, $this->lanText);
								$is_valid = $oth_efb['ok'] ? 1 : 0;
								$validated_item = $oth_efb['row'];
								if (!$oth_efb['ok']) { $error_message = $oth_efb['m']; $error_field_id = (string) $f['id_']; $this->choices_code_efb = $oth_efb['code']; $still_processing = false; }
								break;
							}
							if (gettype($t) == "integer" || (isset($f['type']) && $f['type'] == 'table_matrix')) {
								$is_valid = 1;
								break;
							}
							if (isset($item['value'])) {
								$is_valid = 1;
								$item['value'] = sanitize_text_field($item['value']);
								$item = $this->filter_attributes_by_type_efb($item,$f['type']);
								// Mask gate: replaces the length-only check for masked fields (F01).
								if (!empty($f['mask_preset']) && is_array($item) && class_exists('\\Emsfb\\Masks')) {
									$mask_res_efb = \Emsfb\Masks::check_field($f, (string) $item['value']); // normalize -> validate -> stored value
									if (empty($mask_res_efb['legacy'])) {
										if (!$mask_res_efb['ok']) {
											$is_valid = 0;
											$error_message = \Emsfb\Masks::message($mask_res_efb['code'], $f, $this->lanText);
											// F03: msg_format, the owner's message for every format code of the mask.
											if (class_exists('\Emsfb\Field_Rules') && ($fmt_custom_efb = \Emsfb\Field_Rules::custom_msg($f, 'format')) !== null) { $error_message = $fmt_custom_efb; $this->field_rules_code_efb = 'format'; }
											$error_field_id = isset($f['id_']) ? $f['id_'] : '';
										} else {
											$item['value'] = $mask_res_efb['stored'];
										}
										$validated_item = $item;
										$still_processing = false;
										break;
									}
									// Unknown preset (other catalog version) or broken custom mask: the old length rules below.
								}
								// End mask gate.
								// F03 §18.3: a textarea newline arrives as "@n#" and counts as one character, as in the browser.
								$l = mb_strlen(str_replace(array("\r\n", '@n#'), "\n", (string) $item['value']), 'UTF-8');
								$min_len = isset($f['milen']) ? (int) $f['milen'] : 0;
								$max_len = isset($f['mlen']) ? (int) $f['mlen'] : 0;

								// F03: the owner's own length messages (msg_minlen / msg_maxlen) win over the defaults.
								$len_custom_efb = class_exists('\Emsfb\Field_Rules') ? array(\Emsfb\Field_Rules::custom_msg($f, 'minlen'), \Emsfb\Field_Rules::custom_msg($f, 'maxlen')) : array(null, null);
								// A field with F03 rules says it in the browser's words (tvMinLen_ / tvMaxLen_).
								if (class_exists('\Emsfb\Field_Rules') && \Emsfb\Field_Rules::has_rules($f)) {
									if ($len_custom_efb[0] === null) $len_custom_efb[0] = \Emsfb\Field_Rules::msg($f, 'minlen', 'tvMinLen_', $this->lanText, $min_len);
									if ($len_custom_efb[1] === null) $len_custom_efb[1] = \Emsfb\Field_Rules::msg($f, 'maxlen', 'tvMaxLen_', $this->lanText, $max_len);
								}
								if ($min_len > 0 && $l < $min_len) {
									if (class_exists('\Emsfb\Field_Rules') && ($len_custom_efb[0] !== null || \Emsfb\Field_Rules::has_rules($f))) $this->field_rules_code_efb = 'minlen';
									$error_message = $len_custom_efb[0] !== null ? $len_custom_efb[0] : strtr($this->lanText['ptrnMmm_'], [
										'%1$s' => "<b>" . $f['name'] . "</b>",
										'%2$s' => "<b>" . $min_len . "</b>",
									]);
									$is_valid = 0;
								} else if ($max_len > 0 && $l > $max_len) {
									if (class_exists('\Emsfb\Field_Rules') && ($len_custom_efb[1] !== null || \Emsfb\Field_Rules::has_rules($f))) $this->field_rules_code_efb = 'maxlen';
									$error_message = $len_custom_efb[1] !== null ? $len_custom_efb[1] : strtr($this->lanText['ptrnMmx_'], [
										'%1$s' => "<b>" . $f['name'] . "</b>",
										'%2$s' => "<b>" . $max_len . "</b>",
									]);
									$is_valid = 0;
								}
							}
							$validated_item = $item;
							$still_processing = false;
							break;
					}
				}
			});
			// Field rules gate (F03): one point after the type branch, for every submit endpoint.
			if ($is_valid == 1 && is_array($validated_item) && class_exists('\Emsfb\Field_Rules')
				&& !(isset($_ignored_set) && isset($_ignored_set[$f['id_'] ?? ''])) && \Emsfb\Field_Rules::has_rules($f)) {
				// F14: an administrator's edit checks unique values itself, against the other entries (Entries::update).
				$rules_ctx_efb = $this->field_rules_ctx_efb($form_fields_array, $submitted_values);
				if ($this->validate_admin_edit_efb) $rules_ctx_efb['no_db'] = true;
				// F10-C: the rules of a rich answer (words, length, pattern, unique) read its text; the HTML is kept.
				$rich_keep_efb = isset($validated_item['fmt']) && $validated_item['fmt'] === 'html' && class_exists('\\Emsfb\\Layout') ? $validated_item['value'] : null;
				if ($rich_keep_efb !== null) $validated_item['value'] = \Emsfb\Layout::rich_plain($rich_keep_efb);
				$rules_res_efb = \Emsfb\Field_Rules::check($f, $validated_item, $request_data, $raw_passwords_efb, $this->lanText, $rules_ctx_efb);
				if ($rich_keep_efb !== null) { $validated_item['value'] = $rich_keep_efb; if (!empty($rules_res_efb['ok']) && is_array($rules_res_efb['item'])) $rules_res_efb['item']['value'] = $rich_keep_efb; }
				if (!$rules_res_efb['ok']) {
					$is_valid = 0;
					$error_message = $rules_res_efb['m'];
					// A visitor testing values (unique refusals over the limit) is not told which field.
					$error_field_id = empty($rules_res_efb['hide']) ? ($f['id_'] ?? '') : '';
					$this->field_rules_code_efb = empty($rules_res_efb['hide']) ? (string) $rules_res_efb['code'] : '';
					$validated_item = null;
				} else {
					$validated_item = $rules_res_efb['item'];
					if (!empty($rules_res_efb['unique'])) $this->unique_pending_efb[] = $rules_res_efb['unique'];
				}
			}
			// End field rules gate.
			// F17: a part of a name or address (Address_Schemes::check_row()): its shape, digits made Latin, a fixed list's
			// options; the row gets grp / part / cmp / sch (the stored structure, written here from the saved field).
			if ($is_valid == 1 && is_array($validated_item) && !empty($f['cmp_grp']) && class_exists('\\Emsfb\\Address_Schemes')
				&& !(isset($_ignored_set) && isset($_ignored_set[$f['id_'] ?? '']))) {
				$na_res_efb = \Emsfb\Address_Schemes::check_row($f, $validated_item, $form_fields_array, is_array($this->lanText) ? $this->lanText : array(), is_array($submitted_values) ? $submitted_values : array());
				if (!$na_res_efb['ok']) {
					$is_valid = 0;
					$error_message = $na_res_efb['m'];
					$error_field_id = $f['id_'] ?? '';
					$this->field_rules_code_efb = $na_res_efb['code'];
					$validated_item = null;
				} else {
					$validated_item = $na_res_efb['item'];
				}
			}
			/* This field came through clean, so drop the provisional error
			 * text recorded while it was being checked. It was only ever a
			 * placeholder, and keeping it meant a later failure that sets no
			 * message of its own - an empty submission, most of all - was
			 * reported against this field instead of the real one. */
			if ($is_valid == 1) {
				$error_message  = '';
				$error_field_id = '';
			}
			// A row the type filter rejected comes back as false; it is not
			// visitor data and every later step expects an array.
			if (isset($validated_item) && is_array($validated_item)) {
				$validated_item['type'] = $this->stored_row_type_efb($validated_item, $f, $form_fields_array);
				$validated_item['name'] = $this->stored_row_name_efb($validated_item, $f, $form_fields_array);
				array_push($validated_items, $validated_item);
			};
		}
		$this->validate_admin_edit_efb = false;
		/* SEC-04 (owner decision 6, BUGS-FOUND 21): a password field's answer served its checks above (required, length,
		 * F03 strength and confirmation through raw_passwords) and goes no further: the stored row, the e-mails, the
		 * exports, the integrations and the logs get the mask, never the password. Register and login forms do not
		 * come here (their own branch). */
		foreach ($validated_items as &$pw_row_efb) {
			if (is_array($pw_row_efb) && ($pw_row_efb['type'] ?? '') === 'password' && isset($pw_row_efb['value']) && $pw_row_efb['value'] !== '') $pw_row_efb['value'] = self::PASSWORD_MASK_EFB;
		}
		unset($pw_row_efb);
		// F17: the group rules (Saudi "short address or full address") and each group's display line (na_full).
		if ($is_valid == 1 && class_exists('\\Emsfb\\Address_Schemes') && \Emsfb\Address_Schemes::form_has_groups($form_fields_array)) {
			$na_fin_efb = \Emsfb\Address_Schemes::finish_rows($form_fields_array, $validated_items, is_array($this->lanText) ? $this->lanText : array(), '', isset($ctx['ignored']) && is_array($ctx['ignored']) ? $ctx['ignored'] : array());
			if (!$na_fin_efb['ok']) {
				$is_valid = 0;
				$error_message = $na_fin_efb['m'];
				$error_field_id = $na_fin_efb['field_id'];
				$this->field_rules_code_efb = $na_fin_efb['code'];
			}
			$validated_items = $na_fin_efb['rows'];
		}
		return array(
			'is_valid' => $is_valid, 'ok' => $is_valid == 1, 'rows' => $validated_items, 'm' => $error_message, 'field_id' => $error_field_id,
			'email_recipients' => $email_recipients, 'sms' => $sms_notification_enabled, 'phone_numbers' => $phone_numbers,
		);
	}

	/**
	 * Encode validated rows for storage in emsfb_msg_.content.
	 *
	 * The stored string escapes its structural quotes as \" and every reader
	 * (the response viewer, the entries list, the PHP readers) strips ALL
	 * backslashes before json_decode. A literal double quote inside a value
	 * would survive that strip as a bare " and break the whole record, so it
	 * is carried as the @efb@dq# marker the viewers and emails already decode -
	 * exactly what the form client does for its own values.
	 *
	 * @param array|object $rows Validated rows.
	 * @return string The content to store.
	 */
	private function efb_encode_rows_for_storage_efb( $rows ) {
		$walk = function ( &$v ) use ( &$walk ) {
			if ( is_array( $v ) ) {
				foreach ( $v as &$child ) { $walk( $child ); }
				unset( $child );
			} elseif ( is_object( $v ) ) {
				foreach ( get_object_vars( $v ) as $k => $child ) { $walk( $child ); $v->$k = $child; }
			} elseif ( is_string( $v ) ) {
				$v = str_replace( '"', '@efb@dq#', $v );
			}
		};
		$walk( $rows );
		$json = json_encode( $rows, JSON_UNESCAPED_UNICODE );
		return str_replace( '"', '\\"', is_string( $json ) ? $json : '' );
	}

	/**
	 * Decode a client-sent JSON payload string into rows.
	 *
	 * The bundled clients send values as typed, so a double quote arrives
	 * JSON-escaped (\"). Decoding the payload as sent is therefore tried first;
	 * legacy quote escaping is decoded only as a fallback for an older or
	 * page-cached client. Returns null when neither form is the expected shape.
	 *
	 * @param mixed $raw   The raw payload (expected: a JSON string).
	 * @param bool  $assoc Whether to decode objects as associative arrays.
	 * @return array|object|null
	 */
	private function efb_decode_client_rows_efb( $raw, $assoc = true ) {
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$out = json_decode( $raw, $assoc );
		if ( ! is_array( $out ) && ! is_object( $out ) ) {
			$out = \emsfb_json_decode_efb($raw, $assoc);
		}
		return ( is_array( $out ) || is_object( $out ) ) ? $out : null;
	}


	private function sanitize_value_efb($value, $key) {
		switch ($key) {
			case 'email':
				return sanitize_email($value);
			case 'url':
				return sanitize_url($value);
			default:
				return sanitize_text_field($value) ;
		}
	}

	private function filter_and_sanitize_attributes_efb($item, $allowed_attributes_efb) {
		return array_filter($item, function($key) use ($allowed_attributes_efb) {
			return isset($allowed_attributes_efb[$key]);
		}, ARRAY_FILTER_USE_KEY);
	}

	/**
	 * Upload-style field types whose row can exist without the visitor having
	 * supplied anything. Kept in one place because both the placeholder filter
	 * and the required-field check have to agree on the list.
	 */
	private static function upload_row_types_efb() {
		return ['file', 'dadfile', 'esign', 'audio_recorder', 'video_recorder', 'screen_recorder', 'image', 'document', 'media', 'allformat', 'zip'];
	}

	/**
	 * True when a row is the untouched placeholder the form client seeds for an
	 * upload field, rather than something the visitor actually attached.
	 *
	 * core-efb.js pushes { value: "@file@", url: "", state: 0 } for every file /
	 * drag-and-drop / recorder / signature field as soon as the form renders, and
	 * endMessage_emsFormBuilder_view() posts whatever is left in that list at
	 * submit time. A completed upload replaces the row with one carrying a real
	 * url (and no state), so "no usable url and still the seeded value" is what
	 * separates the default from the visitor's data - the same rule
	 * is_required_value_filled_efb() already applies on the client.
	 */
	private function is_untouched_upload_row_efb($row) {
		if (!is_array($row)) return false;
		$value = $row['value'] ?? '';
		if (!is_string($value)) return false;
		$type = strtolower((string) ($row['type'] ?? ''));
		if (!in_array($type, self::upload_row_types_efb(), true) && $value !== '@file@') return false;
		// An in-flight (1) or rejected (3) upload is a real user action; only the
		// seeded default (0, or a row that never carried the flag) is ignorable.
		if (isset($row['state']) && (int) $row['state'] !== 0) return false;
		// Any url at all means something was attempted for this field. A bogus one
		// still has to be reported rather than quietly dropped, so only a blank
		// url - what the client seeds - qualifies as untouched.
		$url = isset($row['url']) && is_string($row['url']) ? trim($row['url']) : '';
		if ($url !== '') return false;

		return $value === '' || $value === '@file@';
	}

	/**
	 * Removes every seeded upload placeholder from a submission.
	 *
	 * @see is_untouched_upload_row_efb()
	 */
	private function strip_untouched_upload_rows_efb($submitted_values) {
		if (!is_array($submitted_values) || empty($submitted_values)) return $submitted_values;

		$kept = [];
		$removed = false;
		foreach ($submitted_values as $key => $row) {
			if ($this->is_untouched_upload_row_efb($row)) { $removed = true; continue; }
			$kept[$key] = $row;
		}
		if (!$removed) return $submitted_values;

		/* Only a plain list gets renumbered. get_form_public_efb() reads
		 * $submitted_values['logout'] and ['recovery'] by name, so a keyed
		 * payload has to keep its keys or those branches stop matching. */
		$is_list = array_keys($submitted_values) === range(0, count($submitted_values) - 1);

		return $is_list ? array_values($kept) : $kept;
	}

	/**
	 * Confirms every required field has a value in $submitted_values.
	 *
	 * The per-field loop in get_form_public_efb() only validates the FORMAT of
	 * values that arrived in the request — if a required field is absent from
	 * $submitted_values entirely (e.g. JS validation was bypassed), that loop
	 * never iterates for it and the missing field passes silently. This runs
	 * before that loop for every ordinary submission so the existing
	 * "fill required fields" message is actually enforced server-side.
	 */
	/**
	 * Field types Formbuilder::addNewElement_efb() replaces with the plan notice
	 * when the site's plan does not include them. Such a field is never shown,
	 * so it cannot be filled in. Keep in step with the "$pro ? ... :
	 * public_pro_message_efb()" branches there.
	 */
	private static function plan_locked_field_types_efb() {
		return array('pdate', 'ardate', 'mobile', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder',
			'esign', 'maps', 'stateprovince', 'statepro', 'city', 'citylist', 'html', 'link', 'yesno',
			'pointr5', 'pointr10', 'smartcr', 'table_matrix', 'prcfld', 'ttlprc', 'stripe', 'ranking', 'calc', 'repeater');
	}

	private function validate_required_fields_present_efb($form_fields_array, $submitted_values, $is_pro = true) {
		// F04: calc is computed by the server after the field loop (Calc::submit_rows() checks a required one).
		// F09: a repeater group's rows are checked by Repeater::expand() (its children arrive here as copies per row).
		static $structural_types = ['form', 'step', 'option', 'submit', 'r_matrix', 'buttonnav', 'payment', 'stripe', 'paypal', 'persiapay', 'prcfld', 'calc', 'repeater', 'section', 'pdfview'];
		/* A Pro field on a site that moved to Free shows the plan notice
		 * instead of the input, so "required" can never be met and every
		 * submission was refused. Not shown means not required. */
		$plan_locked = $is_pro ? array() : self::plan_locked_field_types_efb();
		static $checkbox_types = ['checkbox', 'paycheckbox', 'chlcheckbox'];
		static $radio_types = ['radio', 'payradio', 'imgradio', 'chlradio'];
		$file_types = self::upload_row_types_efb();

		$submitted_ids = [];
		foreach ((array) $submitted_values as $row) {
			/* id_ is used as an array key below; a non-scalar one is not a
			 * field reference at all and would fatal with "Illegal offset". */
			if (!is_array($row) || empty($row['id_']) || !is_scalar($row['id_'])) continue;
			$type = strtolower((string) (is_scalar($row['type'] ?? null) ? $row['type'] : ''));
			$value = $row['value'] ?? '';
			if (in_array($type, $checkbox_types, true) && !empty($row['id_ob'])) {
				$submitted_ids[$row['id_']] = true;
			} elseif ((in_array($type, $radio_types, true) || $type === 'yesno') && !empty($row['id_ob'])) {
				$submitted_ids[$row['id_']] = true;
			} elseif (in_array($type, $file_types, true)) {
				/* "@file@" is the client's placeholder for "this is an upload
				 * field", not evidence that a file arrived - only a usable url
				 * or a real value (an esign data URI, say) counts as filled. */
				$has_url = isset($row['url']) && is_string($row['url']) && strlen(trim($row['url'])) > 5;
				$has_value = is_string($value) ? ($value !== '' && $value !== '@file@') : !empty($value);
				if ($has_url || $has_value) $submitted_ids[$row['id_']] = true;
			} elseif (is_array($value) ? !empty($value) : (is_string($value) ? trim($value) !== '' : $value !== null)) {
				$submitted_ids[$row['id_']] = true;
			}
		}

		foreach ($form_fields_array as $position => $field) {
			if ($position < 1 || !is_array($field) || empty($field['id_'])) continue;
			$type = strtolower((string) ($field['type'] ?? ''));
			if (in_array($type, $structural_types, true)) continue;
			if (in_array($type, $plan_locked, true)) continue;
			$required = $field['required'] ?? false;
			$is_required = $required === true || $required === 1 || $required === '1' || $required === 'true';
			if ($is_required && !isset($submitted_ids[$field['id_']])) {
				return ['valid' => false, 'missing_field' => $field['id_'], 'missing_name' => $field['name'] ?? $field['id_']];
			}
		}

		return ['valid' => true, 'missing_field' => null, 'missing_name' => null];
	}

	/**
	 * Coerce a submitted row to the shapes the validator switch below reads.
	 *
	 * A row is attacker-shaped JSON. Every key the switch compares, measures or
	 * sanitizes is handled as a string - except a maps value, which is a list of
	 * markers - yet nothing enforced that, so an array where a string was
	 * expected reached strlen()/strtolower()/sanitize_email() and fataled the
	 * request before any field-level check could reject it. Scalars become
	 * strings; arrays and objects collapse to '' so they fail validation the
	 * same way an empty value does. null is left alone so isset() semantics in
	 * the branches are unchanged.
	 */
	/**
	 * F11-E/F: one saved-answers row cleaned exactly like a submitted row (the keys a type may carry,
	 * scalars only). false = drop it.
	 */
	public function draft_clean_row_efb($item, $field_type) {
		if (!is_array($item)) return false;
		$row = $this->normalize_submitted_row_efb($item, $field_type);
		$row = $this->filter_attributes_by_type_efb($row, $field_type);
		return is_array($row) ? $row : false;
	}

	private function normalize_submitted_row_efb($item, $field_type) {
		if (!is_array($item)) {
			return array('id_' => '', 'id_ob' => '', 'type' => '', 'name' => '', 'amount' => '');
		}
		$to_string = function ($v) {
			if (is_array($v) || is_object($v)) return '';
			if (is_bool($v)) return $v ? '1' : '';
			return (string) $v;
		};
		foreach (array('id_', 'id_ob', 'type', 'name', 'amount', 'url', 'qty', 'price') as $k) {
			if (array_key_exists($k, $item) && $item[$k] !== null && !is_string($item[$k])) {
				$item[$k] = $to_string($item[$k]);
			}
		}
		if (array_key_exists('value', $item) && $item['value'] !== null) {
			if ($field_type === 'maps') {
				if (!is_array($item['value'])) $item['value'] = array();
			} elseif (!is_string($item['value'])) {
				$item['value'] = $to_string($item['value']);
			}
		}
		return $item;
	}

	/**
	 * Saved type of the field a row names as its parent, or '' when no such
	 * field exists in the form structure.
	 */
	private function parent_field_type_efb($parent_id, $fields) {
		if ($parent_id === null || $parent_id === '' || !is_array($fields)) return '';
		foreach ($fields as $candidate) {
			if (is_array($candidate) && isset($candidate['id_'], $candidate['type']) && (string) $candidate['id_'] === (string) $parent_id) {
				return (string) $candidate['type'];
			}
		}
		return '';
	}

	/**
	 * The type a validated row is stored under.
	 *
	 * The response viewer, the notification email and the CSV export all pick a
	 * render branch from this value, so it has to come from the saved form and
	 * never from the browser: a text answer submitted as type "color" landed in
	 * a style attribute, one submitted as "esign" in an <img src>. For an option
	 * row the saved field is the option itself, so the owning checkbox-family
	 * field supplies the type - that is what the bundled client sends and what
	 * the readers group on. The payment catch-all is left alone: it stores
	 * whichever row reaches it first under that row's own kind.
	 */
	private function stored_row_type_efb($row, $field, $fields) {
		$saved = isset($field['type']) ? (string) $field['type'] : '';
		$browser = isset($row['type']) ? (string) $row['type'] : '';
		if ($saved === '' || in_array($saved, array('payment', 'persiaPay', 'persiapay'), true)) return $browser;
		if ($saved !== 'option') return $saved;
		$parent = $this->parent_field_type_efb(isset($row['id_']) ? $row['id_'] : (isset($field['parent']) ? $field['parent'] : null), $fields);
		if ($parent !== '') return $parent;
		return in_array($browser, array('checkbox', 'payCheckbox', 'chlCheckBox', 'trmCheckbox'), true) ? $browser : 'checkbox';
	}

	/**
	 * The stored form of a submitted signature, or '' when the value is not one.
	 *
	 * A Signature field's value is the PNG data URL the bundled canvas exports
	 * and nothing else. The value is rebuilt from scratch:
	 *   - it must be a string starting with exactly "data:image/png;base64,";
	 *   - the tail must be non-empty, strict base64 and decode cleanly;
	 *   - the decoded bytes must carry the PNG signature and parse as a PNG
	 *     image with real dimensions.
	 * The decoded bytes are then re-encoded under the canonical prefix, so the
	 * stored value is only ever bytes the server checked, never the browser's
	 * string. Readers (response viewer, email, export) can rely on this value
	 * being safe for an <img src>.
	 */
	private function canonical_esign_value_efb($value) {
		$prefix = 'data:image/png;base64,';
		if (!is_string($value) || strpos($value, $prefix) !== 0) return '';
		$b64 = substr($value, strlen($prefix));
		// F10 phase 2: at most 1.5 MB of PNG (a drawing board is larger than a signature).
		if ($b64 === '' || strlen($b64) > 2097152 || preg_match('/^[A-Za-z0-9+\/]+={0,2}$/', $b64) !== 1) return '';
		$bin = base64_decode($b64, true);
		if (!is_string($bin) || strlen($bin) < 24 || strncmp($bin, "\x89PNG\r\n\x1a\n", 8) !== 0) return '';
		/* Walk the chunks: IHDR first, IEND last and at the very end, every
		 * chunk's CRC intact. A header check alone accepts the PNG magic
		 * followed by arbitrary bytes. */
		$len = strlen($bin);
		$pos = 8;
		$first = true;
		$ended = false;
		while ($pos + 12 <= $len) {
			$chunk = unpack('Nlength', substr($bin, $pos, 4));
			$chunk_len = $chunk['length'];
			if ($chunk_len < 0 || $chunk_len > $len - $pos - 12) return '';
			$chunk_type = substr($bin, $pos + 4, 4);
			if (preg_match('/^[A-Za-z]{4}$/', $chunk_type) !== 1) return '';
			if ($first && ($chunk_type !== 'IHDR' || $chunk_len !== 13)) return '';
			/* hash('crc32b') is the PNG/zlib CRC as a hex string, so the
			 * comparison is the same on 32- and 64-bit PHP. */
			if (hash('crc32b', $chunk_type . substr($bin, $pos + 8, $chunk_len)) !== bin2hex(substr($bin, $pos + 8 + $chunk_len, 4))) return '';
			$pos += 12 + $chunk_len;
			$first = false;
			if ($chunk_type === 'IEND') { $ended = true; break; }
		}
		if (!$ended || $pos !== $len) return '';
		if (function_exists('getimagesizefromstring')) {
			$info = @getimagesizefromstring($bin);
			if (!is_array($info) || !isset($info[0], $info[1], $info[2])
				|| (int) $info[2] !== IMAGETYPE_PNG || (int) $info[0] < 1 || (int) $info[1] < 1) {
				return '';
			}
		}
		return $prefix . base64_encode($bin);
	}

	/**
	 * Whether an absolute http(s) URL points at this site.
	 *
	 * Compares the parsed host (and port) with the host of this request and of
	 * home_url(), allowing the www./bare variant of either. A prefix test on
	 * the whole string accepted "https://example.com.evil.tld/" and
	 * "https://example.com@evil.tld/".
	 */
	private function is_same_site_url_efb($url) {
		if (!is_string($url) || $url === '' || preg_match('/[\x00-\x20\\\\]/', $url)) return false;
		$parts = function_exists('wp_parse_url') ? wp_parse_url($url) : parse_url($url); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- outside WordPress only
		if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) return false;
		$scheme = strtolower($parts['scheme']);
		if ($scheme !== 'http' && $scheme !== 'https') return false;
		if (isset($parts['user']) || isset($parts['pass'])) return false;
		$host = rtrim(strtolower($parts['host']), '.');
		$port = isset($parts['port']) ? (int) $parts['port'] : 0;
		if ($port === ($scheme === 'https' ? 443 : 80)) $port = 0;

		$allowed = array();
		$add = function ($authority) use (&$allowed) {
			$authority = strtolower(trim((string) $authority));
			if ($authority === '') return;
			$h = $authority;
			$p = 0;
			if (preg_match('/^(\[[0-9a-f:.]+\])(?::(\d+))?$/', $authority, $m)) {
				$h = $m[1];
				$p = isset($m[2]) ? (int) $m[2] : 0;
			} elseif (preg_match('/^([^:]+):(\d+)$/', $authority, $m)) {
				$h = $m[1];
				$p = (int) $m[2];
			}
			if ($p === 80 || $p === 443) $p = 0;
			$h = rtrim($h, '.');
			if ($h === '') return;
			$bare = strpos($h, 'www.') === 0 ? substr($h, 4) : $h;
			$allowed[$bare . '|' . $p] = true;
			$allowed['www.' . $bare . '|' . $p] = true;
		};
		if (isset($_SERVER['HTTP_HOST'])) $add(sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])));
		if (function_exists('home_url')) {
			$home = function_exists('wp_parse_url') ? wp_parse_url(home_url()) : parse_url(home_url()); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- outside WordPress only
			if (is_array($home) && !empty($home['host'])) {
				$add($home['host'] . (isset($home['port']) ? ':' . $home['port'] : ''));
			}
		}
		if (isset($allowed[$host . '|' . $port])) return true;
		/* A proxy that serves the site on another port but forwards neither
		 * the port in Host nor in the site address: same host, so accept it,
		 * as the old check did. A different host is still refused. */
		return $port !== 0 && isset($allowed[$host . '|0']);
	}

	/**
	 * A row that skipped the per-field validator (a register form's answers): string shapes, the field's attribute
	 * allow-list, a sanitized value (markers for a map, a checked signature) and the saved field's type - never the
	 * browser's, and never a price on a row that is not a priced kind. (PAY-OUT step 3: the legacy payment's final
	 * submit no longer needs it; it stores the rows the submit's own checks validated.)
	 */
	private function sanitize_submitted_row_efb($item, $field) {
		if (!is_array($item) || !is_array($field)) return null;
		$type = isset($field['type']) ? (string) $field['type'] : '';
		$item = $this->normalize_submitted_row_efb($item, $type);
		$clean = $this->filter_attributes_by_type_efb($item, $type);
		if (!is_array($clean)) return null;
		if ($type === 'esign') {
			/* Same rule as the main validator: a signature row carries a
			 * checked, re-encoded PNG data URL or it is not stored at all.
			 * sanitize_text_field() below would not reject markup-free junk
			 * such as a quote-laden string, so do not let it reach that. */
			$esign_value = isset($clean['value']) ? $this->canonical_esign_value_efb($clean['value']) : '';
			if ($esign_value === '') return null;
			$clean['value'] = $esign_value;
			$clean = $this->esign_row_efb($clean, $field);
		} elseif (isset($clean['value'])) {
			if (is_array($clean['value'])) {
				$markers = array();
				foreach ($clean['value'] as $m) {
					if (is_array($m) && isset($m['lat'], $m['lng']) && is_scalar($m['lat']) && is_scalar($m['lng']) && is_numeric($m['lat']) && is_numeric($m['lng'])) {
						$markers[] = array(
							'lat'     => $m['lat'],
							'lng'     => $m['lng'],
							'address' => isset($m['address']) && is_scalar($m['address']) ? sanitize_text_field((string) $m['address']) : '',
						);
					}
				}
				$clean['value'] = $markers;
			} else {
				$clean['value'] = sanitize_text_field((string) $clean['value']);
			}
		}
		if (stripos($type, 'pay') === false) unset($clean['price']);
		$clean['type'] = $type !== '' ? $type : (isset($clean['type']) ? (string) $clean['type'] : '');
		return $clean;
	}

	/**
	 * Rows of a register submission as they may be stored.
	 *
	 * Register forms do not pass through the per-field validator. Keep only
	 * rows that answer a field of the saved form, never a password field, each
	 * reduced to that field's attribute allow-list with a sanitized value and
	 * the saved field's type. Upload
	 * rows keep their URL only when it is a real upload for that field.
	 */
	private function sanitize_account_form_rows_efb($submitted_values, $fields, $page_url) {
		$by_id = array();
		foreach ((array) $fields as $field) {
			if (is_array($field) && isset($field['id_']) && is_scalar($field['id_']) && (string) $field['id_'] !== '') {
				$by_id[(string) $field['id_']] = $field;
			}
		}
		$upload_types = self::upload_row_types_efb();
		$rows = array();
		$seen = array();
		foreach ((array) $submitted_values as $item) {
			if (!is_array($item) || !isset($item['id_']) || !is_scalar($item['id_'])) continue;
			$id = (string) $item['id_'];
			if (!isset($by_id[$id])) continue;
			$field = $by_id[$id];
			$type = isset($field['type']) ? (string) $field['type'] : '';
			if ($type === 'password' || in_array($id, array('passwordRegisterEFB', 'repasswordRegisterEFB', 'passwordlogin'), true)) continue;
			$key = $id . '|' . (isset($item['id_ob']) && is_scalar($item['id_ob']) ? (string) $item['id_ob'] : '');
			if (isset($seen[$key])) continue;
			$clean = $this->sanitize_submitted_row_efb($item, $field);
			if (!is_array($clean)) continue;
			if (in_array($type, $upload_types, true) && $type !== 'esign') {
				$url = isset($clean['url']) ? (string) $clean['url'] : '';
				if ($url === '' || $this->validate_submitted_upload_url_efb($url, $field) !== true) continue;
				$clean['url'] = sanitize_url($url);
				$clean['value'] = '@file@';
			}
			if (isset($field['name']) && is_scalar($field['name'])) $clean['name'] = sanitize_text_field((string) $field['name']);
			$seen[$key] = true;
			$rows[] = $clean;
		}
		/* Register/login forms skip the page-URL check the other form types
		 * get, so only keep a link that points at this site. */
		$link = (is_string($page_url) && $this->is_same_site_url_efb($page_url)) ? $page_url : (function_exists('home_url') ? home_url('/') : '');
		$rows[] = array('type' => 'w_link', 'value' => $link, 'amount' => -1);
		return $rows;
	}

	/**
	 * The label a validated row is stored under.
	 *
	 * Like the type, it comes from the saved form: the bundled client sends the
	 * field's own name (an option row sends its parent field's), but a crafted
	 * request could send any text, which then became the label in the response
	 * viewer, the notification email and the CSV header. Matrix rows keep the
	 * label the validator gave them; the payment catch-all is left alone.
	 */
	private function stored_row_name_efb($row, $field, $fields) {
		$current = isset($row['name']) && is_scalar($row['name']) ? (string) $row['name'] : '';
		$saved_type = isset($field['type']) ? (string) $field['type'] : '';
		if ($saved_type === '' || $saved_type === 'r_matrix' || in_array($saved_type, array('payment', 'persiaPay', 'persiapay'), true)) return $current;
		$source = $field;
		if ($saved_type === 'option') {
			$parent_id = isset($row['id_']) ? $row['id_'] : (isset($field['parent']) ? $field['parent'] : null);
			$source = null;
			foreach ((array) $fields as $candidate) {
				if (is_array($candidate) && isset($candidate['id_']) && $parent_id !== null && (string) $candidate['id_'] === (string) $parent_id) { $source = $candidate; break; }
			}
		}
		if (is_array($source) && isset($source['name']) && is_scalar($source['name']) && trim((string) $source['name']) !== '') {
			return sanitize_text_field((string) $source['name']);
		}
		return $current;
	}


	private function filter_attributes_by_type_efb($data,$type) {
		static $allowed_attributes_efb = ['id_' => true, 'name' => true, 'id_ob' => true, 'amount' => true, 'type' => true, 'value' => true, 'session' => true ,'form_id'=>true];
		static $attribute_map_efb = [
			'email' => true, 'date' => true, 'url' => true, 'mobile' => true, 'radio' => true,
			'payRadio' => ['price' => true], 'chlRadio' => ['src' => true, 'sub_value' => true],
			'chlCheckBox'=>['qty'=>true],
			'imgRadio' => ['src' => true, 'sub_value' => true], 'switch' => true,
			'option' => ['price' => true,'qty'=>true], 'r_matrix' => ['label' => true],'postalcode'=>true,
			'multiselect' => true, 'select' => true, 'paySelect' => true,
			'stateProvince' => true, 'statePro' => true, 'conturyList' => true,
			'country' => true, 'city' => true, 'cityList' => true, 'sample' => true,
			'persiapay' => ['amount' => true], 'persiaPay' => ['amount' => true],'ardate'=>true,'pdate'=>true ,'textarea'=>true,
			/* F06: the server recomputes every key but cal (the calendar used) and tz (a visitor-zone field). */
			'advdate' => ['cal' => true, 'local' => true, 'disp' => true, 'tz' => true, 'mode' => true, 'v' => true, 'time' => true, 'utc' => true, 'approx' => true, 'iso' => true, 'loc' => true],
			'payment' => ['amount' => true], 'file' => ['url' => true, 'fsz' => true, 'fnm' => true], 'address_line'=>true,
			'dadfile' => ['url' => true, 'fsz' => true, 'fnm' => true],
			/* F10-E: a typed signature's name, its mode and font; Layout::sig_attrs() keeps them only on a field that allows typing. */
			'esign' => ['sig_mode' => true, 'sig_text' => true, 'sig_font' => true], 'maps' => true,
			'audio_recorder' => ['url' => true, 'recording_duration' => true], 'video_recorder' => ['url' => true, 'recording_duration' => true], 'screen_recorder' => ['url' => true, 'recording_duration' => true],
			'color' => true, 'range' => ['lo' => true, 'hi' => true], 'number' => true, 'prcfld' => true,
			'checkbox' => true, 'table_matrix' => true, 'trmCheckbox' => true,
			'ttlprc' => true, 'smartcr' => true, 'pointr5' => true,'tel'=>true,
			'pointr10' => true, 'zarinPal' => true, 'stripe' => ['amount' => true],
			'yesNo' => true, 'payMultiselect' => true, 'rating' => true, 'text'=>true, 'password'=>true,
			/* F08: the server rebuilds the value (Smart_Tags::hidden_value) before this filter sees the row. */
			'hiddenField' => true,
			/* F05: a ranking sends the choice ids in order; value and ov are rebuilt by Choices::ranking_row(). ov and
			 * other are never taken from a browser on any type (the server writes them: Choices::add_ov(), other_row()). */
			'ranking' => ['ids' => true],
			/* F04: a calc row is the server's own (Calc::submit_rows()); a two-handle slider sends lo and hi beside "lo..hi". */
			'calc' => true,
			/* F09: the group's own row (its number of rows); rg / ri are written by the server (Repeater::fold()). */
			'repeater' => true,
			'blanks' => true, // S21: a draft keeps the answers (a submit checks them through efb_blanks_row)
		];

			// PAY00: a registered gateway field (its row carries the donation amount in value).
			if (!isset($attribute_map_efb[$type]) && is_string($type) && class_exists('\\Emsfb\\Payments\\Registry') && \Emsfb\Payments\Registry::is_field_type($type)) {
				$attribute_map_efb[$type] = true;
			}
			if (isset($attribute_map_efb[$type])) {
				$allowed_attributes_efb_type = is_array($attribute_map_efb[$type]) ?  array_replace($allowed_attributes_efb, $attribute_map_efb[$type]) :$allowed_attributes_efb;

				$sanitized_item = $this->filter_and_sanitize_attributes_efb($data, $allowed_attributes_efb_type);
				foreach ($sanitized_item as $key => $value) {
					if ($key !== 'value') {
						$sanitized_item[$key] = $this->sanitize_value_efb($value, $key);
					}
				}
				return $sanitized_item;
			}

		return false;
	}

	public function fun_present_others_action_efb($state, $username, $sid,$fid){

		$this->efbFunction = get_efbFunction();
		$texts =['sxnlex','uraatn'];
		$lan =$this->efbFunction->text_efb($texts);
		/* Nested named helpers must not be redeclared if this method runs
		 * twice in one request — same fatal class as the old Emsfb\g() in
		 * the email path (Cannot redeclare). */
		if (!function_exists('Emsfb\\Js_')) {
		function Js_() {
			return "<script>if (window.location.href.indexOf('?') !== -1) {
			var newUrl = window.location.href.split('?')[0];
			window.history.pushState({}, document.title, newUrl);
		    }</script>";
		}
		}
		if (!function_exists('Emsfb\\Js_setpassword')) {
		function Js_setpassword(){
			return "<script>
			const efb_url = '".get_rest_url(null)."Emsfb/v1/forms/recovery/efb_set_password';
			const efb_nonce = '".wp_create_nonce('wp_rest')."';

			const eyeOpenSvg = '<path d=\"M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z\"/><path d=\"M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0\"/>';
			const eyeClosedSvg = '<path d=\"M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z\"/><path d=\"M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829\"/><path d=\"M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.708 12 12z\"/>';

			document.addEventListener('click', function(e) {
				if (e.target && (e.target.id === 'togglePasswordEfb' || e.target.closest('#togglePasswordEfb'))) {
					const passwordInput = document.getElementById('passwordefb');
					const icon = document.getElementById('togglePasswordIcon');
					if (passwordInput.type === 'password') {
						passwordInput.type = 'text';
						icon.innerHTML = eyeClosedSvg;
					} else {
						passwordInput.type = 'password';
						icon.innerHTML = eyeOpenSvg;
					}
				}
			});

			document.addEventListener('click', function(e) {
				if (e.target) {
					if (e.target.id=='submitnewpass' || e.target.closest('#submitnewpass')) {
						let password = document.getElementById('passwordefb').value;
						let alert = document.getElementById('alert-efb');
						if (password.length < 8) {
							alert.innerHTML = '".esc_html__("The Password Must Contain At Least 8 Characters!" , 'easy-form-builder')."';
							return;
						}else if (!password.match(/[a-z]/g)) {
							alert.innerHTML = '".esc_html__("The Password Must Contain At Least 1 Lowercase Letter!" , 'easy-form-builder')."';
							return;
						}else if (!password.match(/[A-Z]/g)) {
							alert.innerHTML = '".esc_html__("The Password Must Contain At Least 1 Capital Letter!" , 'easy-form-builder').
							"';
							return;
						}else if (!password.match(/[0-9]/g)) {
							alert.innerHTML = '".esc_html__("The Password Must Contain At Least 1 Number!" , 'easy-form-builder')."';
							return;
						}else{
							alert.innerHTML = '';
						}
						const st = document.getElementById('stefb').value;
						const fid = document.getElementById('fidfb').value;
						let body_efb_rpass = document.getElementById('body_efb_rpass');

						const data = {
							action: 'efb_set_password',
							password: password,
							st: st,
							fid: fid
						};

						body_efb_rpass.innerHTML = '<div class=\"efb text-center p-4\"><i class=\"efb bi-hourglass-split fs-1 text-primary\"></i><p class=\"efb mt-2\">".esc_html__("Please Wait" , 'easy-form-builder')."</p></div>';
						fetch(efb_url, {
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': efb_nonce,
							},
							body: JSON.stringify(data)
						}) .then(response => response.json())
						.then(data => {
							if (data.success) {
								body_efb_rpass.innerHTML = data.data;
							} else {
								body_efb_rpass.innerHTML = data.data;
							}
						});
					}
				}
			});
			</script>";
		}
		}
		if (!function_exists('Emsfb\\create_content_setpassword')) {
		function create_content_setpassword($st,$fid){
			$html = '<div class="efb card efb my-3 efb p-4" id="body_efb_rpass" style="max-width: 400px; margin: 0 auto;">

					<!-- Header with icon -->
					<div class="efb text-center mb-4">
						<div class="efb mb-3">
							<i class="efb bi-key-fill fs-1 text-primary"></i>
						</div>
						<h5 class="efb card-title efb text-center mb-1">'.esc_html__("Create New Password", "easy-form-builder").'</h5>
						<p class="efb text-muted fs-7">'.esc_html__("Create a secure password for your account", "easy-form-builder").'</p>
					</div>

					<!-- Password field with eye toggle -->
					<div class="efb mb-3 efb">
						<label for="passwordefb" class="efb form-label fs-7 m-0">
							<i class="efb bi-lock me-1"></i>'.esc_html__("New Password", "easy-form-builder").'
						</label>
						<div class="efb input-group">
							<input type="password" class="efb form-control border border-dark rounded-start-2 border-end-0" id="passwordefb" name="password" placeholder="'.esc_html__("Enter your new password", "easy-form-builder").'">
							<button class="efb btn btn-outline-dark border-start-0 rounded-end-2" type="button" id="togglePasswordEfb">
								<svg id="togglePasswordIcon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
									<path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
									<path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
								</svg>
							</button>
						</div>
					</div>

					<input type="hidden" name="stefb" id="stefb" value="'.esc_attr($st).'">
					<input type="hidden" name="fidfb" id="fidfb" value="'.esc_attr($fid).'">

					<p class="efb text-danger efb fs-7" id="alert-efb"></p>

					<button type="button" class="efb btn efb w-100 rounded-2 btn-dark h-d-efb" id="submitnewpass">
						<i class="efb bi-check-lg me-2"></i>'.esc_html__("Set Password", "easy-form-builder").'
					</button>
				</div>
					' .Js_() . Js_setpassword() ;
				return $html;

		}
		}
		if (!function_exists('Emsfb\\recovery_')) {
		function recovery_($lan,$username,$st,$fid){
			return create_content_setpassword($st,$fid);
		}
		}

		if (!function_exists('Emsfb\\register_')) {
		function register_( $lan,$username){
			$user = get_user_by('login', $username);

			if ($user) {

				$user_id = $user->ID;
				$user->set_role('subscriber');
				delete_user_meta($user_id, 'efb_pending_verification');
			}
			return '<p text-align: center;">'.$lan['uraatn'].'</p>' . Js_();
		}
		}
		if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
		if (empty($sid) || strlen($sid) < 32) {
			$this->efbFunction->send_email_noti_sid_plugins_efb('userActionEvent');
			return '<p style="color:#ff4b93;text-align: center;">'.$lan['sxnlex'].'</p>'.Js_();
		}
		$table_name = $this->db->prefix . 'emsfb_temp_links';
		$sql = $this->db->prepare("SELECT * FROM $table_name WHERE code = %s", $sid);
		$row = $this->db->get_row($sql);
		if ($row) {
			$created_at = strtotime($row->created_at);
			$now = strtotime(current_time('mysql'));
			$diff = $now - $created_at;
			if ($diff < 86400 && $row->username == $username && $row->status_ == $state) {
				$st = $state == 1 ? 'register' : 'recovery';
				if($state==1){
					$this->efbFunction->efb_code_validate_update($sid, $st, 0);
					$this->db->delete($table_name, ['id' => (int) $row->id], ['%d']);
					return register_( $lan,$username);
				}else if($state==0){
					$this->public_scripts_and_css_head('css');
					return recovery_($lan,$username,$sid,$fid);
				}
				return;
			}
		}

			$m= esc_html__('error', 'easy-form-builder') . ': R404';
			return '<p style="color:#ff4b93;text-align: center;">'.$m.'</p>';

	}

	private function generate_temp_link_token_efb($table_name) {
		do {
			if (function_exists('wp_generate_password')) {
				$token = wp_generate_password(32, false, false);
			} else {
				$token = bin2hex(random_bytes(16));
			}
			$exists = $this->db->get_var($this->db->prepare(
				"SELECT id FROM $table_name WHERE code = %s LIMIT 1",
				$token
			));
		} while ($exists);

		return $token;
	}


	/**
	 * Prepare data for registration verification or password recovery email
	 *
	 * Creates verification code, stores in database, and returns data for email sending.
	 * The actual email content is generated by email_template_efb in class-email-handler.php
	 *
	 * @param int    $userid   User ID
	 * @param string $username Username
	 * @param string $email    User email
	 * @param int    $fid      Form ID
	 * @param string $type_    Type: 'register' or 'recovery'
	 * @param int    $page_id  Page ID for the verification/recovery page
	 * @return array Array with 'url' (verification/recovery URL) and 'username'
	 */
	public function fun_get_content_email_register_recovery_efb($userid, $username, $email, $fid, $type_, $page_id) {
		if (empty($this->db)) {
			global $wpdb;
			$this->db = $wpdb;
		}

		$table_name = $this->db->prefix . 'emsfb_temp_links';
		$ip = !empty($this->ip) ? $this->ip : \Emsfb\Privacy::store_ip($this->get_ip_address(), $fid);

		$sid = $this->generate_temp_link_token_efb($table_name);
		$status_ = ($type_ === 'register') ? 1 : 0;

		$data = [
			'username'   => $username,
			'created_at' => current_time('mysql'),
			'code'       => $sid,
			'ip_address' => $ip,
			'status_'    => $status_,
		];

		$this->db->insert($table_name, $data, ['%s', '%s', '%s', '%s', '%d']);

		$url = add_query_arg([
			'sc'       => $sid,
			'state'    => $status_,
			'username' => rawurlencode($username),
			'fid'      => $fid,
		], get_permalink($page_id));

		return [
			'url'      => $url,
			'username' => $username,
			'type'     => $type_,
		];
	}

	public function set_password_efb_api(){

		$raw_input = emsfb_read_file_efb('php://input');
		$data = is_string($raw_input) ? json_decode($raw_input, true) : null;
		if (!is_array($data)) {
			return new WP_REST_Response(array('success' => false, 'data' => esc_html__('Error! Please try again later.', 'easy-form-builder')), 400);
		}

		$st = sanitize_text_field($data['st'] ?? '');
		$fid = sanitize_text_field($data['fid'] ?? '');
		$this->efbFunction = get_efbFunction();

		// As typed: sanitize_text_field() changed passwords containing "<",
		// "%41" or runs of spaces, so the new password did not work afterwards.
		$password = isset($data['password']) && is_string($data['password']) ? $data['password'] : '';
		if ($st === '' || strlen($st) < 32 || $fid === '' || $password === '') {
			return new WP_REST_Response(array('success' => false, 'data' => esc_html__('Error! Please try again later.', 'easy-form-builder')), 400);
		}
		// The page enforces this in the browser only; the endpoint accepted "a".
		$password_error = $this->password_policy_error_efb($password);
		if ($password_error !== null) {
			return new WP_REST_Response(array('success' => false, 'data' => $password_error), 400);
		}
		if(empty($this->db)){
            global $wpdb;
            $this->db = $wpdb;
        }
		$table_name = $this->db->prefix . 'emsfb_temp_links';
		$sql = $this->db->prepare("SELECT * FROM $table_name WHERE code = %s AND status_ = %d", $st, 0);
		$row = $this->db->get_row($sql);
		if ($row) {
			$created_at = strtotime($row->created_at);
			$now = strtotime(current_time('mysql'));
			$diff = $now - $created_at;
			if ($diff < 86400 && $row->status_ == 0) {
				$user = get_user_by('login', $row->username);
				if ($user) {
					// Slashed like wp-login.php's reset, so the same password logs in there.
					wp_set_password(wp_slash($password), $user->ID);
					$this->efbFunction->efb_code_validate_update($st, 'recovery', 1);
					$this->db->delete($table_name, ['id' => (int) $row->id], ['%d']);
					return new WP_REST_Response(array('success' => true, 'data' => esc_html__('Password has been changed successfully!', 'easy-form-builder')));
				}
			}
		}
		return new WP_REST_Response(array('success' => false, 'data' => esc_html__('Error! Please try again later.', 'easy-form-builder')));
	}

	public function ColorNameToHexEfbOfElEfb($v, $n) {

		$color_map = [
			"primary" => '#0d6efd',
			"success" => '#198754',
			"secondary" => '#6c757d',
			"danger" => '#ff455f',
			"warning" => '#e9c31a',
			"info" => '#31d2f2',
			"light" => '#fbfbfb',
			"darkb" => '#202a8d',
			"labelEfb" => '#898aa9',
			"d" => '#83859f',
			"pinkEfb" => '#ff4b93',
			"white" => '#ffffff',
			"dark" => '#212529',
			"muted" => '#777777'
		];

		$id_map = [
			"label" => "style_label_color",
			"description" => "style_message_text_color",
			"el" => "style_el_text_color",
			"btn" => "style_btn_text_color",
			"icon" => "style_icon_color",
			"border" => "style_border_color"
		];

		$id = isset($id_map[$n]) ? $id_map[$n] : null;

		if (isset($color_map[$v])) {
			$r = $color_map[$v];
		} else {
			$len = strlen('colorDEfb-');
			if (strpos($v, 'colorDEfb') !== false) {
				$r = "#" . substr($v, $len);
			} else {
				$r = '';
			}
		}
		return $r;
	}

	/** F08: the cacheable smart-tag context of a page (zone offset, site, host post). */
	private function smart_page_block_efb($page_id) {
		$out = array('tz_offset' => 0, 'site' => array('name' => '', 'url' => ''), 'post' => array('id' => '', 'title' => '', 'url' => '', 'type' => ''));
		if (!class_exists('\\Emsfb\\Smart_Tags')) return $out;
		$out['tz_offset'] = \Emsfb\Smart_Tags::site_offset(time());
		$out['site'] = \Emsfb\Smart_Tags::site();
		$po = $page_id ? get_post((int) $page_id) : null;
		if ($po && is_post_publicly_viewable($po) && empty($po->post_password)) {
			$out['post'] = array('id' => (string) $po->ID, 'title' => wp_strip_all_tags(get_the_title($po)), 'url' => (string) get_permalink($po), 'type' => (string) $po->post_type);
		}
		return $out;
	}

	private function ajax_object_efm_efb($ar_core ,$values ,$typeOfForm ,$state ,$lang,$poster ,$img ,$pro ,$page_builder ,$is_user ,$username,$lanText){
		$page_id = get_the_ID();
		$json_settings= get_setting_Emsfb('pub')[0];
		$pub_settings = get_setting_Emsfb('pub')[1];
		$values =  preg_replace('/"email":"[^"]*"/', '"email":""', $values);
		/* PERF-01: the form's JSON is printed once. ajax_value_forms carries every form of the page; ajax_value (the last
		 * one, read for its CAPTCHA flag) names it with '@vf' and core-efb.js takes it from there. */
		$last_vf_efb = $this->value_forms ? end($this->value_forms) : null;
		if (is_array($last_vf_efb) && (int) ($last_vf_efb['id'] ?? 0) === (int) $this->id && is_string($last_vf_efb['form_structer'] ?? null) && $last_vf_efb['form_structer'] !== '') $values = '@vf';
		$ar_core = array_merge($ar_core , array(
			'ajax_value_forms' =>$this->value_forms,
			'ajax_value' =>$values,
			'type' => $typeOfForm,
			'id' => $this->id,
			'form_id' => $this->id,
			'sid' => $ar_core['sid'],
			'state' => $state,
			'language' => $lang,
			'form_setting' =>  $this->pub_stting,

			'poster'=> $poster,
			'rtl' => is_rtl(),
			'text' =>$lanText ,
			'pro'=> $pro ? 1 : 0,
			'package_type' => (int) get_option('emsfb_pro', 2),
			'wp_lan'=>get_locale(),
			'location'=> "",
			'v_efb'=>EMSFB_PLUGIN_VERSION,

			'images' => $img,
			'zone_area'=>self::geo_base_url_efb(), // SEC-02: the bundled lists when the release has them
			// SEC-02: the response box font for the response viewer's own redraw ('' = none or not bundled).
			'resp_font_css' => (($lf_efb = self::local_font_css_efb($pub_settings['respFontFamily'] ?? '')) ? $lf_efb[0] . '?ver=' . $lf_efb[1] : ''),
			'root_url'=>home_url('/'),
			'rest_url'=>get_rest_url(null),
			'page_id'=> $page_id,
			'page_builder'=>$page_builder,
			'is_user'=> $is_user,
			'user_name' => $username,
			'admin_sc' => isset($_GET['sc']) ? sanitize_text_field(wp_unslash($_GET['sc'])) : '',
			'nonce' => wp_create_nonce('wp_rest'),
			// F11: whether this site's plan saves drafts / partial answers (the server checks again).
			'f11' => class_exists('\\Emsfb\\Form_Gate') ? array('drafts' => \Emsfb\Form_Gate::plan_ok('drafts'), 'partials' => \Emsfb\Form_Gate::plan_ok('partials')) : array('drafts' => false, 'partials' => false),
			'upload_max' => function_exists('wp_max_upload_size') ? (int) floor(wp_max_upload_size() / MB_IN_BYTES) : 0,
			/* F08: what smart tags need on this page and is the same for every visitor of it (cacheable):
			 * the site's zone offset for {date:…}, the site and the host post. Nothing about the visitor:
			 * user:* comes from forms/session/prepare, ip and uid exist on the server only. */
			'smart' => $this->smart_page_block_efb($page_id),
			/* Conditional-logic runtime env (source: 'user'). core-efb.js replaces
			 * efb_var with this object on a form page, so it must carry the same
			 * user_state as the efb_var localized above, or every "logged in" and
			 * "role" condition sees a guest. Public-safe role slugs only. */
			'user_state' => array(
				'logged_in' => is_user_logged_in(),
				'roles' => is_user_logged_in() ? array_values((array) wp_get_current_user()->roles) : array(),
			),

			'respPrimary' => $pub_settings['respPrimary'] ?? '#3644d2',
			'respPrimaryDark' => $pub_settings['respPrimaryDark'] ?? '#202a8d',
			'respAccent' => $pub_settings['respAccent'] ?? '#ffc107',
			'respText' => $pub_settings['respText'] ?? '#1a1a2e',
			'respTextMuted' => $pub_settings['respTextMuted'] ?? '#657096',
			'respBgCard' => $pub_settings['respBgCard'] ?? '#ffffff',
			'respBgMeta' => $pub_settings['respBgMeta'] ?? '#f6f7fb',
			'respBgTrack' => $pub_settings['respBgTrack'] ?? '#ffffff',
			'respBgResp' => $pub_settings['respBgResp'] ?? '#f8f9fd',
			'respBgEditor' => $pub_settings['respBgEditor'] ?? '#ffffff',
			'respEditorText' => $pub_settings['respEditorText'] ?? '#1a1a2e',
			'respEditorPh' => $pub_settings['respEditorPh'] ?? '#a0aec0',
			'respBtnText' => $pub_settings['respBtnText'] ?? '#ffffff',
			'respFontFamily' => $pub_settings['respFontFamily'] ?? 'inherit',
			'respFontSize' => $pub_settings['respFontSize'] ?? '0.9rem',
			'respCustomFont' => $pub_settings['respCustomFont'] ?? '',
		) );

		/* F01: catalog entries of the presets on this page only (no examples, metadata or sources).
		 * Regexes reach the browser only from the plugin's own catalog file. */
		if (!empty($this->mask_ids_efb) && class_exists('\\Emsfb\\Masks')) {
			$masks_efb = \Emsfb\Masks::runtime_subset($this->mask_ids_efb, function_exists('determine_locale') ? determine_locale() : get_locale());
			if (!empty($masks_efb)) {
				$ar_core['masks'] = $masks_efb;
			}
		}

		/* F02: whether each code channel can deliver now (the server checks again; no provider name). */
		if ($this->verify_page_efb && class_exists('\\Emsfb\\Verification')) {
			$ar_core['verify'] = array('email' => \Emsfb\Verification::channel_ready('email'), 'sms' => \Emsfb\Verification::channel_ready('sms'));
		}
		/* F03: which parts of the field rules this site's plan honours (the server checks again). */
		if (class_exists('\\Emsfb\\Field_Rules')) {
			$ar_core['field_rules'] = \Emsfb\Field_Rules::client_config();
		}

		/* The plugin lists are for the administrator's diagnosis only; they used
		 * to be sent to every visitor (cache_plugins_public). Only real page
		 * caches are named: Jetpack, Autoptimize and the like never keep a copy
		 * of a page, so blaming them was a false alarm. */
		if (is_user_logged_in() && current_user_can('manage_options')) {
			$page_caches = $this->page_cache_plugins_efb();
			if (!empty($page_caches)) {
				$ar_core['cache_plugins'] = wp_json_encode($page_caches);
			}
			// Whether this page told the cache plugins not to store it (Cache_Compat::bypass()).
			$ar_core['cache_bypassed'] = class_exists('\\Emsfb\\Cache_Compat') && !\Emsfb\Cache_Compat::can_cache(true) ? 1 : 0;

			$security_plugins = get_option('emsfb_security_plugins','0');
			if ($security_plugins !== '0' && !empty($security_plugins)) {
				$ar_core['security_plugins'] = $security_plugins;
			}
		}
		/* PERF-01: each form of the page called this, and wp_localize_script() appends: the page printed one
		 * ajax_object_efm per form, each with every form so far. The one before is dropped; the last holds them all. */
		$scripts_efb = function_exists('wp_scripts') ? wp_scripts() : null;
		if ($scripts_efb && is_string($data_efb = $scripts_efb->get_data('Emsfb-core_js', 'data')) && strpos($data_efb, 'var ajax_object_efm = ') !== false) {
			$scripts_efb->add_data('Emsfb-core_js', 'data', implode("\n", array_filter(explode("\n", $data_efb), function ($l) { return strpos($l, 'var ajax_object_efm = ') !== 0; })));
		}
		wp_localize_script( 'Emsfb-core_js', 'ajax_object_efm',$ar_core);
	}

	/**
	 * Active page-caching plugins from the stored list, without the ones that
	 * never store a page (\Emsfb::NOT_PAGE_CACHE_SLUGS, a global class). Read-only: it does
	 * not rebuild the list (that needs get_plugins()).
	 *
	 * @return array[] Each: name, version, slug.
	 */
	private function page_cache_plugins_efb() {
		$raw = get_option('emsfb_cache_plugins', '0');
		if (!is_string($raw) || $raw === '' || $raw === '0') return array();
		$list = json_decode($raw, true);
		if (!is_array($list)) return array();
		$skip = defined('Emsfb::NOT_PAGE_CACHE_SLUGS') ? \Emsfb::NOT_PAGE_CACHE_SLUGS : array('jetpack', 'autoptimize', 'clear-cache-for-widgets', 'atec-cache-info');
		$out = array();
		foreach ($list as $p) {
			if (!is_array($p) || empty($p['name'])) continue;
			if (in_array((string) ($p['slug'] ?? ''), $skip, true)) continue;
			$out[] = array('name' => (string) $p['name'], 'version' => (string) ($p['version'] ?? ''), 'slug' => (string) ($p['slug'] ?? ''));
		}
		return $out;
	}

	public function email_list_efb( &$email_user , $pointer , $email , $state_array){
			$state_array= true;

			if(empty($email)){
			 return false;
			}
			if(!isset($email_user[$pointer])) $email_user[$pointer] = $state_array ? [] : '';
			if($state_array){
				if (strpos($email, ',') !== false){
					$emails = explode(',', $email);
					foreach ($emails as $email_) {
						/* Owners type "a@x.com, b@x.com"; the space kept the second
						 * address from ever receiving the notification. */
						$email_ = trim($email_);
						if ($email_ === '') continue;
						if(!in_array($email_, $email_user[$pointer])){ array_push($email_user[$pointer] ,$email_); }
					}
					return true;
				}else{
					$email = trim($email);
					if(!in_array($email, $email_user[$pointer])){ array_push($email_user[$pointer] ,$email); return true;}
				}
			}else{

				$pos = strpos($email_user[$pointer],$email);
				if($pos===false){
					!empty($email_user[$pointer]) ? $email_user[$pointer] .= ' , '.$email : $email_user[$pointer] =$email;
					return true;
				}
			}
		}

	/**
	 * What the notification email carries: "msg" (submitted content and link),
	 * "just_msg" (content only) or "cc" (confirmation code and link). A form
	 * saved before the choice existed, or never changed, gets "msg".
	 */
	public function efb_email_noti_type_efb($formObj) {
		$type = (is_array($formObj) && isset($formObj[0]['email_noti_type']) && is_string($formObj[0]['email_noti_type']))
			? $formObj[0]['email_noti_type']
			: '';
		$type = in_array($type, ['msg', 'just_msg', 'cc'], true) ? $type : 'msg';
		// F13: "code and link only" has nothing to link to when entries are not stored;
		// the email carries the content instead.
		if ($type === 'cc' && class_exists('\\Emsfb\\Privacy') && \Emsfb\Privacy::nostore(0, $formObj)) {
			$type = 'msg';
		}
		return $type;
	}

	/**
	 * Whether the form owner picked the email content themselves. The builder
	 * stores email_noti_type only when the owner changes the select, so a form
	 * without it is running on the default.
	 */
	public function efb_email_noti_type_chosen_efb($formObj) {
		return is_array($formObj) && isset($formObj[0]['email_noti_type'])
			&& in_array($formObj[0]['email_noti_type'], ['msg', 'just_msg', 'cc'], true);
	}

	/**
	 * An email address as the visitor meant it. Persian and Arabic keyboards
	 * type their own digits, RTL keyboards and pasting add invisible direction
	 * marks, and some layouts give a fullwidth at sign or a Persian decimal
	 * separator for the dot. All of these made a correct Gmail address fail
	 * as "not valid". Mirrors efb_normalize_email_efb() in core-efb.js.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed The cleaned string, or the value unchanged if not a string.
	 */
	/**
	 * A phone number with Persian/Arabic-Indic digits mapped to 0-9 and invisible
	 * direction marks removed; spaces, dashes and the leading + are left alone.
	 *
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	public static function normalize_phone_input_efb($value) {
		if (!is_string($value) || '' === $value) {
			return $value;
		}
		$value = strtr($value, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
		));
		$clean = preg_replace('/[\x{00A0}\x{061C}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', $value);
		return is_string($clean) ? trim($clean) : trim($value);
	}

	/**
	 * A Jalali or Hijri date as YYYY-MM-DD with ASCII digits, or null when the
	 * text is not a date. Persian/Arabic digits, "/" or "." and unpadded parts
	 * are accepted (older entries and admin defaults use them). Mirrors
	 * efb_typed_date_efb() in core-efb.js.
	 *
	 * @param string $value Raw value.
	 * @param string $kind  'jalali' or 'hijri'.
	 * @return string|null
	 */
	public static function normalize_typed_date_efb($value, $kind) {
		$value = self::normalize_phone_input_efb((string) $value);
		$value = preg_replace('/\s+/u', '', (string) $value);
		$value = str_replace(array('/', '.'), '-', (string) $value);
		if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m)) {
			return null;
		}
		$month = (int) $m[2];
		$day   = (int) $m[3];
		if ($month < 1 || $month > 12 || $day < 1) {
			return null;
		}
		$max = 31;
		if ('jalali' === $kind) {
			$max = $month <= 6 ? 31 : 30;
		} elseif ('hijri' === $kind) {
			$max = 30;
		}
		if ($day > $max) {
			return null;
		}
		return sprintf('%04d-%02d-%02d', (int) $m[1], $month, $day);
	}

	/**
	 * PUB-02 (BUGS-FOUND 143): whether the stored form JSON asks for the Conditional Logic runtime in the browser:
	 * row 0's `logic` flag ("1", 1 or true), or at least one rule in `logic_rules` (a form from AutoPilot, an import or
	 * form.update may carry rules without the flag). The stored JSON is slash-escaped (`\"logic_rules\"`), a decoded
	 * copy is not, so both spellings match.
	 */
	public static function form_json_has_logic_efb($json) {
		return is_string($json) && preg_match('/\\\\?"logic\\\\?"\s*:\s*(?:\\\\?"1\\\\?"|true\b|1\b)|\\\\?"logic_rules\\\\?"\s*:\s*\[\s*\{/', $json) === 1;
	}

	/** wp_strip_all_tags(), and PHP's own outside WordPress (the unit tests load this class alone). */
	public static function strip_tags_efb($s) {
		return function_exists('wp_strip_all_tags') ? wp_strip_all_tags((string) $s) : strip_tags((string) $s); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- outside WordPress only
	}

	public static function normalize_email_input_efb($value) {
		if (!is_string($value) || '' === $value) {
			return $value;
		}
		$value = strtr($value, array(
			'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
			'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
			'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
			'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			"\u{FF20}" => '@', "\u{FF0E}" => '.', "\u{3002}" => '.', "\u{066B}" => '.', "\u{06D4}" => '.',
		));
		$clean = preg_replace('/[\x{00A0}\x{061C}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', $value);
		if (is_string($clean)) {
			$value = $clean;
		}
		return trim($value);
	}

	/**
	 * The visitor's address for the owner's Reply-To: the field the form names
	 * as the visitor's email (email_to) when it holds a valid address, else the
	 * first email field that does. A form asking for a friend's address before
	 * the visitor's own used to reply to the friend.
	 */
	private function efb_submitter_email_efb($values, $preferred_id = '') {
		if (!is_array($values)) {
			return '';
		}
		if (is_scalar($preferred_id) && (string) $preferred_id !== '') {
			foreach ($values as $row) {
				if (is_array($row) && isset($row['id_'], $row['value']) && (string) $row['id_'] === (string) $preferred_id && is_string($row['value'])) {
					$email = sanitize_email(trim($row['value']));
					if ('' !== $email && is_email($email)) {
						return $email;
					}
				}
			}
		}
		foreach ($values as $row) {
			if (is_array($row) && isset($row['type'], $row['value']) && 'email' === $row['type'] && is_string($row['value'])) {
				$email = sanitize_email(trim($row['value']));
				if ('' !== $email && is_email($email)) {
					return $email;
				}
			}
		}
		return '';
	}

	public function email_status_efb($formObj,$valobj,$check){

			$msg_content='null';
			$msg_type ='traking_link';
			$msg_sub = 'null';
			// The owner's Reply-To for this submission: the visitor's own address.
			$this->owner_reply_to_efb = $this->efb_submitter_email_efb($valobj, isset($formObj[0]['email_to']) ? $formObj[0]['email_to'] : '');
			// A form that never chose sends the submitted content and the link:
			// an email that only says "log in to read it" looks like a broken
			// plugin. "cc" (code and link only) stays for forms that chose it.
			$noti_type = $this->efb_email_noti_type_efb($formObj);

			if($noti_type=='msg' || $noti_type=='just_msg'){

				if($noti_type=='msg'){

					$msg_content_ = $this->email_get_content_efb($valobj ,$check);
					$msg_content = str_replace("\"","'",$msg_content_);
					$msg_type = 'message_link';
				}else if ($noti_type=='cc'){

					$msg_type ='traking_link';
					$msg_sub = 'null';
				}else{

					$msg_content_ = $this->email_get_content_efb($valobj ,$check);
					$msg_content = str_replace("\"","'",$msg_content_);
					$msg_type = 'just_message';
				}

			}
			if(isset($formObj[0]["email_sub"]) && $formObj[0]["email_sub"]!=''){
				$msg_sub = $formObj[0]["email_sub"];
			}
			// The visitor's own copy carries the submitted content only when the
			// owner chose that. On the default, content goes to the owner alone:
			// otherwise anybody could make the site email any text they like to
			// any address they type into the form.
			$visitor_type = ($this->efb_email_noti_type_chosen_efb($formObj) && $noti_type !== 'cc')
				? $msg_type
				: 'traking_link';
			$this->efb_trace('email.status', [
				'noti_type'   => $formObj[0]['email_noti_type'] ?? null,
				'track'       => $check,
				'rows_in'     => is_array($valobj) ? count($valobj) : gettype($valobj),
				'msg_type'    => $msg_type,
				'content_len' => is_string($msg_content) ? strlen($msg_content) : gettype($msg_content),
				'content_text'=> is_string($msg_content) && $msg_content !== 'null' ? mb_substr(trim(self::strip_tags_efb($msg_content)), 0, 300) : '',
			]);
			return ['subject'=>$msg_sub,'content'=>$msg_content,'type'=>$msg_type,'visitor_type'=>$visitor_type];
	}

	/* ------------------------------------------------------------------ PAY00 payment framework */

	/**
	 * POST Emsfb/v1/payments/create: the form submit of a form with a framework gateway field.
	 * The body is the normal submit body (value, id, sid, type 'payment', …) plus
	 * pay = {field_id, attempt_key, method, expected_minor, page_url, locale}. Everything the
	 * normal submit checks runs (session, logic, every field, Human Shield); then
	 * payment_framework_create_efb() stores the entry as pending payment and starts the payment.
	 */
	public function payment_create_api_efb($request) {
		$data = $request->get_json_params();
		$pay = is_array($data) && isset($data['pay']) && is_array($data['pay']) ? $data['pay'] : null;
		if (!$pay || !class_exists('\\Emsfb\\Payments\\Service')) {
			wp_send_json_error(array('code' => 'efb_invalid_payload', 'm' => __('Invalid form request.', 'easy-form-builder')), 400);
		}
		// Card-testing guard: payment attempts per visitor and per form.
		$form_bucket = 'pcf' . (isset($data['id']) && is_scalar($data['id']) ? (int) $data['id'] : 0);
		if (!\Emsfb\Payments\Service::rate_ok('pc', (int) apply_filters('efb_payment_create_per_minute', 10)) || !$this->pay_form_rate_ok_efb($form_bucket, 30)) {
			wp_send_json_error(array('code' => 'efb_rate_limited', 'm' => __('Too many payment attempts. Please wait a minute and try again.', 'easy-form-builder')), 429);
		}
		$scalar = function ($k) use ($pay) { return isset($pay[$k]) && is_scalar($pay[$k]) ? (string) $pay[$k] : ''; };
		$this->pay_create_efb = array(
			'field_id'       => sanitize_text_field($scalar('field_id')),
			'attempt_key'    => strtolower(sanitize_text_field($scalar('attempt_key'))),
			'method'         => sanitize_key($scalar('method')),
			'expected_minor' => isset($pay['expected_minor']) && is_numeric($pay['expected_minor']) ? (int) $pay['expected_minor'] : null,
			'page_url'       => esc_url_raw($scalar('page_url')),
			'locale'         => sanitize_text_field($scalar('locale')),
			// The gateway adapter's opaque token (prepare()): checked by shape only, never stored or logged.
			'client_token'   => \Emsfb\Payments\Service::client_token($scalar('client_token')),
			'client_data'    => isset($pay['client_data']) && is_array($pay['client_data']) ? \Emsfb\Payments\Service::client_data($pay['client_data']) : array(),
		);
		return $this->get_form_public_efb($request);
	}

	/**
	 * POST Emsfb/v1/payments/quote (F10-A): the amount the review page shows for a payment-framework form. The
	 * request is the one payments/create gets (the answers, the session); every answer goes through the submit's
	 * own checks (get_form_public_efb), then Service::quote() answers {success, quote: {total_minor, currency,
	 * amount}}. Nothing is stored, no captcha or one-time code is spent, no provider is called.
	 */
	public function payment_quote_api_efb($request) {
		$data = $request->get_json_params();
		if (!is_array($data) || !class_exists('\\Emsfb\\Payments\\Service')) {
			wp_send_json_error(array('code' => 'efb_invalid_payload', 'm' => __('Invalid form request.', 'easy-form-builder')), 400);
		}
		if (!\Emsfb\Payments\Service::rate_ok('pq', (int) apply_filters('efb_payment_quote_per_minute', 30))) {
			wp_send_json_error(array('code' => 'efb_rate_limited', 'm' => __('Too many payment attempts. Please wait a minute and try again.', 'easy-form-builder')), 429);
		}
		// Only a payment form has an amount; the stored form's type is checked against this one on the way.
		if (!isset($data['type']) || $data['type'] !== 'payment') {
			wp_send_json_success(array('success' => false, 'code' => 'pay_unavailable', 'm' => __('Online payment for this form is not available right now. Please try again later or contact the site.', 'easy-form-builder')), 200);
		}
		$pay = isset($data['pay']) && is_array($data['pay']) ? $data['pay'] : array();
		$this->pay_quote_efb = array(
			'field_id' => isset($pay['field_id']) && is_scalar($pay['field_id']) ? sanitize_text_field((string) $pay['field_id']) : '',
			'locale'   => isset($pay['locale']) && is_scalar($pay['locale']) ? sanitize_text_field((string) $pay['locale']) : '',
		);
		return $this->get_form_public_efb($request);
	}

	/** The quote answer of payments/quote, once the answers passed the submit's checks (the payment is not started). */
	private function payment_quote_answer_efb($form_fields_array, $validated_items, $request_data) {
		$ctx = is_array($this->pay_quote_efb) ? $this->pay_quote_efb : array();
		$res = \Emsfb\Payments\Service::quote(array(
			'form_id'  => isset($request_data['id']) ? intval($request_data['id']) : 0,
			'form'     => is_array($form_fields_array) ? $form_fields_array : array(),
			'rows'     => is_array($validated_items) ? array_values(array_filter($validated_items, function ($r) { return is_array($r) && ($r['type'] ?? '') !== 'w_link'; })) : array(),
			'field_id' => isset($ctx['field_id']) ? $ctx['field_id'] : '',
			'locale'   => isset($ctx['locale']) ? $ctx['locale'] : '',
		));
		if (!headers_sent()) nocache_headers();
		wp_send_json_success($res, 200);
	}

	private function pay_form_rate_ok_efb($bucket, $limit) {
		$key = 'efb_pmt_rl_' . $bucket . '_' . gmdate('YmdHi');
		$n = (int) get_transient($key);
		if ($n >= $limit) return false;
		set_transient($key, $n + 1, 70);
		return true;
	}

	/** Called from the submit handler's "payment" case for payments/create (see above). */
	private function payment_framework_create_efb($form_fields_array, $validated_items, $request_data, $session_id, $url, $style_trackingCode) {
		$ctx = $this->pay_create_efb;
		$form_id = intval($request_data['id']);
		$this->id = $form_id;
		$payer_email = '';
		$email_to = isset($form_fields_array[0]['email_to']) ? $form_fields_array[0]['email_to'] : '';
		foreach ($validated_items as $it) {
			if (is_array($it) && isset($it['id_'], $it['value']) && $email_to !== '' && $it['id_'] == $email_to && is_string($it['value']) && is_email($it['value'])) $payer_email = $it['value'];
		}
		$store_entry = function ($rows) use ($style_trackingCode, $form_id) {
			$this->value = $this->efb_encode_rows_for_storage_efb($rows);
			$track = $this->insert_message_db(2, false, $style_trackingCode);
			$table = $this->db->prefix . 'emsfb_msg_';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
			$msg_id = (int) $this->db->get_var($this->db->prepare("SELECT msg_id FROM `{$table}` WHERE track = %s AND form_id = %d ORDER BY msg_id DESC LIMIT 1", $track, $form_id));
			return array('track' => $track, 'msg_id' => $msg_id);
		};
		$res = \Emsfb\Payments\Service::create(array(
			'form_id'        => $form_id,
			'form'           => $form_fields_array,
			'rows'           => $validated_items,
			'field_id'       => $ctx['field_id'],
			'attempt_key'    => $ctx['attempt_key'],
			'method'         => $ctx['method'],
			'expected_minor' => $ctx['expected_minor'],
			'page_url'       => $ctx['page_url'] !== '' ? $ctx['page_url'] : $url,
			'locale'         => $ctx['locale'],
			'ip'             => $this->ip,
			'payer_email'    => $payer_email,
			'client_token'   => isset($ctx['client_token']) ? $ctx['client_token'] : '',
			'client_data'    => isset($ctx['client_data']) ? $ctx['client_data'] : array(),
			'description'    => (isset($request_data['name']) && is_scalar($request_data['name']) ? sanitize_text_field($request_data['name']) : ''),
			'store_entry'    => $store_entry,
		));
		$fresh = !empty($res['success']) && empty($res['replay']);
		$track = isset($res['track']) ? (string) $res['track'] : '';
		if ($fresh && $track !== '') {
			$this->efbFunction->efb_code_validate_update($session_id, 'pay', $track);
		}
		$answer = $res;
		unset($answer['track'], $answer['msg_id']); // the confirmation code is shown once the payment is confirmed
		$this->efb_send_json_and_continue($answer, 200);
		if ($fresh && isset($res['pay']['uid'])) {
			$p = \Emsfb\Payments\Store::find_by_uid($res['pay']['uid']);
			if ($p) {
				$rows = $this->pay_entry_rows_efb($p);
				$this->run_payment_actions_efb($p, 'submit', $rows, $form_fields_array);
			}
		}
	}

	private function pay_entry_rows_efb($p) {
		if (empty($p['msg_id'])) return array();
		$table = $this->db->prefix . 'emsfb_msg_';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		$raw = $this->db->get_var($this->db->prepare("SELECT content FROM `{$table}` WHERE msg_id = %d", (int) $p['msg_id']));
		$rows = \Emsfb\Payments\Service::decode_content($raw);
		return is_array($rows) ? $rows : array();
	}

	/**
	 * efb_payment_run_actions: the notifications of a payment form at one moment, 'submit' (the
	 * payment was created, the entry is pending) or 'paid' (finalize, once). Each channel runs at
	 * the moment row 0 asks for (pay_act_admin_mail, pay_act_user_mail, pay_act_sms, pay_act_tlg,
	 * pay_act_gs, pay_act_wh: paid by default, submit, or both). Runs without a browser (webhook,
	 * cron), so recipients come from the stored form, the settings and the stored rows.
	 */
	public function run_payment_actions_efb($p, $when, $rows, $form) {
		if (!is_array($p) || !is_array($form) || empty($form[0]) || !is_array($rows)) return;
		if (!class_exists('\\Emsfb\\Payments\\Field')) return;
		$form0 = $form[0];
		$on = function ($key) use ($form0, $when) {
			$t = \Emsfb\Payments\Field::action_timing($form0, $key);
			return $t === $when || $t === 'both';
		};
		$this->id = (int) $p['form_id'];
		if (empty($this->efbFunction)) $this->efbFunction = get_efbFunction();
		if (empty($this->lanText)) {
			$this->lanText = $this->efbFunction->text_efb(array('somethingWentWrongPleaseRefresh', 'payment', 'clcdetls', 'vmgs', 'youRecivedNewMessage', 'WeRecivedUrM', 'thankRegistering', 'welcome', 'thankSubscribing', 'thankDonePoll', 'thankFillForm', 'trackNo', 'msgdml', 'newMessageReceived', 'response', 'fform', 'msgSndBut', 'smsWPN', 'sentBy', 'done', 'surveyResults', 'responses'));
		}
		$track = (string) $p['track'];
		$link = (string) $p['return_to'];
		$is_pro = in_array((int) get_option('emsfb_pro'), array(1, 3), true);
		$settings = $this->get_submission_settings_efb($settings_source);
		$plain = array_values(array_filter($rows, function ($r) {
			$t = is_array($r) ? (string) ($r['type'] ?? '') : '';
			return $t !== 'payment' && $t !== 'w_link';
		}));

		$channels = array();
		if ($on('pay_act_tlg')) $channels[] = 'telegram';
		if ($on('pay_act_gs')) $channels[] = 'googlesheet';
		if ($on('pay_act_wh')) $channels[] = 'webhook';
		if ($channels) {
			$this->efb_intgrate_with_3rd_party_services_efb($track, $plain, $form, $when === 'paid' ? 'payment' : 'payment_pending', array('enriched_submitted_values' => array_values($rows), 'channels' => $channels));
		}

		if ($on('pay_act_sms') && isset($form0['smsnoti']) && (string) $form0['smsnoti'] === '1') {
			$phones = array(array(), array());
			if (is_array($settings) && isset($settings['sms_config']) && $settings['sms_config'] === 'wpsms' && !empty($settings['phnNo']) && is_string($settings['phnNo'])) $phones[0] = explode(',', $settings['phnNo']);
			foreach ($plain as $r) {
				if (!is_array($r) || ($r['type'] ?? '') !== 'mobile') continue;
				foreach ($form as $f) {
					if (is_array($f) && isset($f['id_']) && $f['id_'] === ($r['id_'] ?? null) && isset($f['smsnoti']) && (string) $f['smsnoti'] === '1') $phones[1][] = (string) $r['value'];
				}
			}
			$this->send_optional_sms_efb($this->id, $phones, $link, 'fform', 'wpsms', $track);
		}

		$admin = $on('pay_act_admin_mail');
		$user = $on('pay_act_user_mail');
		if (($admin || $user) && emsfb_is_email_sending_enabled_efb($settings)) {
			$to = array(array(), array());
			if ($admin) {
				if (!empty($form0['email']) && is_string($form0['email'])) $this->email_list_efb($to, 0, $form0['email'], true);
				if (is_array($settings) && !empty($settings['emailSupporter'])) $this->email_list_efb($to, 0, $settings['emailSupporter'], true);
			}
			if ($user) {
				$fields = array();
				foreach ($form as $f) if (is_array($f) && isset($f['id_'])) $fields[$f['id_']] = $f;
				foreach ($plain as $r) {
					if (!is_array($r) || ($r['type'] ?? '') !== 'email' || !isset($r['value']) || !is_string($r['value']) || !is_email($r['value'])) continue;
					$fid = $r['id_'] ?? '';
					$is_to = isset($form0['email_to']) && $form0['email_to'] === $fid;
					$noti = isset($fields[$fid]['noti']) && (int) $fields[$fid]['noti'] === 1;
					if ($is_to || $noti) $this->email_list_efb($to, 1, $r['value'], true);
				}
			}
			if (is_array($settings) && isset($settings['femail']) && is_email($settings['femail'])) $to[2] = $settings['femail'];
			if (!empty($to[0]) || !empty($to[1])) {
				$has_track = isset($form0['trackingCode']) && in_array($form0['trackingCode'], array(true, 1, '1', 'true'), true);
				$status_email = $this->email_status_efb($form, $rows, $track);
				$state = array('newMessage', $has_track ? 'notiToUserFormFilled_TrackingCode' : 'notiToUserFormFilled', $status_email['type'], $status_email['visitor_type']);
				$subject = $status_email['subject'];
				// Test mode: the owner can tell a test payment from a real one at a glance.
				if (($p['mode'] ?? 'test') !== 'live' && is_string($subject) && $subject !== 'null' && $subject !== '') $subject = '[TEST] ' . $subject;
				$this->send_email_Emsfb_($to, $track, $is_pro, $state, $link, $status_email['content'], $subject);
			}
		}
	}

	/**
	 * F14-G: the notification of a stored entry once more, from the stored rows and the current form, through
	 * the submit's own mail path (email_status_efb() → send_email_Emsfb_()). $target:
	 *  - original: as the submit sent it: the form's notification rules evaluated again on the stored values (a
	 *    matching rule replaces the owner's copy, as on submit), else the form's address; and the visitor's copy
	 *    to the e-mail field the form sends to (email_to);
	 *  - admin / visitor: only that copy;
	 *  - custom: the owner's template to the given (already checked) addresses, without the owner's reply link
	 *    (sc), which only the owner's own copy carries.
	 * Smart tags resolve from the entry (its answers, its stored IP, its date and page link), never from the
	 * administrator who resends. Uploads are not attached again. Returns ['ok', 'count' (addresses tried),
	 * 'failed' (wp_mail failures), 'code'].
	 */
	public function resend_entry_notification_efb($msg_id, $target, array $emails = array()) {
		global $wpdb;
		if (empty($this->db)) $this->db = $wpdb;
		$e = $wpdb->get_row($wpdb->prepare("SELECT msg_id, form_id, track, content, ip, date FROM {$wpdb->prefix}emsfb_msg_ WHERE msg_id = %d", (int) $msg_id), ARRAY_A); // phpcs:ignore
		if (!$e) return array('ok' => false, 'code' => 'efb_not_found', 'count' => 0, 'failed' => 0);
		$this->prepare_validation_efb((int) $e['form_id']);
		$settings = $this->get_submission_settings_efb($settings_source);
		if (!emsfb_is_email_sending_enabled_efb($settings)) return array('ok' => false, 'code' => 'efb_mail_off', 'count' => 0, 'failed' => 0);
		$rows = class_exists('\\Emsfb\\Privacy') ? \Emsfb\Privacy::decode_content((string) $e['content']) : null;
		$f = $this->get_form_data_efb((int) $e['form_id'], array('form_structer', 'form_type'));
		$form = $f && isset($f->form_structer) ? \emsfb_json_decode_efb(\emsfb_json_normalize_efb($f->form_structer), true) : null;
		if (!is_array($rows) || !is_array($form) || empty($form[0]) || !is_array($form[0])) return array('ok' => false, 'code' => 'efb_not_found', 'count' => 0, 'failed' => 0);
		$form0 = $form[0];
		$track = (string) $e['track'];
		$link = '';
		$plain = array();
		foreach ($rows as $r) {
			if (!is_array($r)) continue;
			if (($r['type'] ?? '') === 'w_link') { if (isset($r['value']) && is_string($r['value']) && $this->is_same_site_url_efb($r['value'])) $link = $r['value']; continue; }
			$plain[] = $r;
		}
		if ($link === '') $link = home_url('/');
		// F08: the entry's own context (no request, no cookies, no current user).
		$this->smart_ctx_efb = null;
		if (class_exists('\\Emsfb\\Smart_Tags')) {
			$ctx = \Emsfb\Smart_Tags::submit_context($form, (int) $e['form_id'], array('url' => $link, 'ip' => (string) $e['ip'], 'query' => array(), 'cookies' => array()));
			$ctx['user'] = null;
			$ctx['uid'] = function () { return ''; };
			$ts = strtotime((string) $e['date']);
			if ($ts) { $ctx['now'] = $ts - \Emsfb\Smart_Tags::site_offset($ts); $ctx['tz'] = \Emsfb\Smart_Tags::site_offset($ctx['now']); }
			$ctx['values'] = \Emsfb\Smart_Tags::values_of($plain, $ctx['fields']);
			$ctx['ovals'] = \Emsfb\Smart_Tags::ovals_of($plain);
			$ctx['entry'] = array('track' => $track);
			$this->smart_ctx_efb = $ctx;
		}
		$this->upload_files_efb = array();
		$status_email = $this->email_status_efb($form, $plain, $track);
		$has_track = isset($form0['trackingCode']) && in_array($form0['trackingCode'], array(true, 1, '1', 'true'), true);
		$state = array('newMessage', $has_track ? 'notiToUserFormFilled_TrackingCode' : 'notiToUserFormFilled', $status_email['type'], $status_email['visitor_type']);
		$is_pro = (bool) $this->pro_efb;
		$to = array(array(), array());
		$visitor = '';
		$email_to = isset($form0['email_to']) && is_scalar($form0['email_to']) ? (string) $form0['email_to'] : '';
		foreach ($plain as $r) {
			if ($email_to !== '' && isset($r['id_'], $r['value']) && is_string($r['value']) && (string) $r['id_'] === $email_to) {
				$c = sanitize_email(str_replace('@efb@dq#', '"', $r['value']));
				if ($c !== '' && is_email($c)) $visitor = $c;
				break;
			}
		}
		$count = 0;
		$failed = 0;
		$on_fail = function () use (&$failed) { $failed++; };
		$on_send = function ($args) use (&$count) { if (is_array($args) && isset($args['to'])) $count += count(array_filter((array) $args['to'])); return $args; };
		add_action('wp_mail_failed', $on_fail);
		add_filter('wp_mail', $on_send, 1);
		if ($target === 'custom') {
			$to[0] = array_values($emails);
			$to[1] = '';
			if (isset($settings['femail']) && is_email($settings['femail'])) $to[2] = $settings['femail'];
			if ($to[0]) $this->send_email_Emsfb_($to, $track, $is_pro, array('newMessage', 'newMessage', $status_email['type'], $status_email['visitor_type']), '', $status_email['content'], $status_email['subject']);
		} else {
			$matched = 0;
			if ($target === 'original') {
				$has_rules = isset($form0['notification_rules']) && is_array($form0['notification_rules']) && count($this->efb_conditional_sorted_rules($form0['notification_rules'])) > 0;
				if ($has_rules) $matched = $this->process_conditional_notification_rules($form, $plain, $track, $is_pro, $link, $status_email);
			}
			if (($target === 'original' && $matched === 0) || $target === 'admin') {
				if (!empty($form0['email']) && is_string($form0['email'])) $this->email_list_efb($to, 0, $form0['email'], true);
				if ($target === 'admin' && empty($to[0]) && is_array($settings) && !empty($settings['emailSupporter']) && is_string($settings['emailSupporter'])) $this->email_list_efb($to, 0, $settings['emailSupporter'], true);
			}
			if (($target === 'original' || $target === 'visitor') && $visitor !== '') $this->email_list_efb($to, 1, $visitor, true);
			if (isset($settings['femail']) && is_email($settings['femail'])) $to[2] = $settings['femail'];
			if (!empty($to[0]) || !empty($to[1])) {
				if (empty($to[0])) $to[0] = '';
				if (empty($to[1])) $to[1] = '';
				$this->send_email_Emsfb_($to, $track, $is_pro, $state, $link, $status_email['content'], $status_email['subject']);
			}
		}
		remove_filter('wp_mail', $on_send, 1);
		remove_action('wp_mail_failed', $on_fail);
		$this->smart_ctx_efb = null;
		if ($count === 0) return array('ok' => false, 'code' => 'efb_resend_none', 'count' => 0, 'failed' => 0);
		return array('ok' => $failed === 0, 'code' => $failed ? 'efb_resend_failed' : '', 'count' => $count, 'failed' => $failed);
	}


	/**
	 * A select/multiselect answer matches its saved option. Template options
	 * are stored HTML-escaped ("Accounting &amp; Sell question") while the
	 * browser sends the text ("&"), so the Support template refused two of
	 * its three default options.
	 */
	private function same_option_text_efb($saved, $sent) {
		if (!is_scalar($saved) || !is_scalar($sent)) return false;
		return wp_specialchars_decode((string) $saved, ENT_QUOTES) === wp_specialchars_decode((string) $sent, ENT_QUOTES);
	}
	public function dedupe_by_id_and_ob_efb(array $rows): array {
    $seen = [];
    $out  = [];

    foreach ($rows as $row) {
        $id  = isset($row['id_'])   && is_scalar($row['id_'])   ? (string)$row['id_']   : '';
        $ob  = isset($row['id_ob']) && is_scalar($row['id_ob']) ? (string)$row['id_ob'] : '';

        if ($id === '' && $ob === '') {
            $out[] = $row;
            continue;
        }

        // F09: rows of a repeater group differ by ri (no ri = '': the key of every other row is as before).
        $ri  = isset($row['ri']) && is_scalar($row['ri']) ? (string)$row['ri'] : '';
        $key = $id . '|' . $ob . ($ri !== '' ? '|' . $ri : '');

        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $out[] = $row;
        }
    }

    return $out;
}

	public function fix_elementor_ultimate_DEPRECATED() {
		if (!is_admin()) {
			?>
			<script>

			(function() {
				'use strict';

				window.elementorFrontendConfig = window.elementorFrontendConfig || {};
				window.elementorFrontendConfig.tools = window.elementorFrontendConfig.tools || {};
				window.elementorFrontendConfig.settings = window.elementorFrontendConfig.settings || {};

				window.elementorFrontendConfig.tools.hash = window.elementorFrontendConfig.tools.hash || {};
				window.elementorFrontendConfig.tools.ajax = window.elementorFrontendConfig.tools.ajax || {};

				var originalConfig = window.elementorFrontendConfig;
				Object.defineProperty(window, 'elementorFrontendConfig', {
					get: function() {
						return originalConfig;
					},
					set: function(value) {
						if (value && typeof value === 'object') {
							value.tools = value.tools || {};
							value.settings = value.settings || {};
						}
						originalConfig = value;
					}
				});

			})();
			</script>
			<?php
		}
	}

	public function fix_elementor_monkey_patch_DEPRECATED() {
		if (!is_admin()) {
			?>
			<script>

			(function() {
				'use strict';

				function patchElementor() {

					window.elementorFrontendConfig = window.elementorFrontendConfig || {};
					window.elementorFrontendConfig.tools = window.elementorFrontendConfig.tools || {};
					window.elementorFrontendConfig.settings = window.elementorFrontendConfig.settings || {};

					if (typeof window.elementorFrontend !== 'undefined') {
						var originalInit = window.elementorFrontend.init;
						window.elementorFrontend.init = function() {
							this.config = this.config || window.elementorFrontendConfig;
							this.config.tools = this.config.tools || {};
							this.config.settings = this.config.settings || {};
							return originalInit.apply(this, arguments);
						};
					}

					if (typeof window.elementorFrontend !== 'undefined' && window.elementorFrontend.initOnReadyComponents) {
						var originalInitOnReady = window.elementorFrontend.initOnReadyComponents;
						window.elementorFrontend.initOnReadyComponents = function() {
							this.config = this.config || window.elementorFrontendConfig;
							this.config.tools = this.config.tools || {};
							this.config.settings = this.config.settings || {};
							return originalInitOnReady.apply(this, arguments);
						};
					}
				}

				patchElementor();

				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', patchElementor);
				}

				window.addEventListener('load', patchElementor);

			})();
			</script>
			<?php
		}
	}

	public function fix_elementor_direct_DEPRECATED() {
		if (!is_admin()) {
			?>
			<script>

			(function() {
				'use strict';

				function emergencyFix() {

					window.elementorFrontendConfig = window.elementorFrontendConfig || {};
					window.elementorFrontendConfig.tools = window.elementorFrontendConfig.tools || {};
					window.elementorFrontendConfig.settings = window.elementorFrontendConfig.settings || {};

					if (typeof window.elementorFrontend === 'object' && window.elementorFrontend) {
						window.elementorFrontend.config = window.elementorFrontend.config || window.elementorFrontendConfig;
						if (window.elementorFrontend.config) {
							window.elementorFrontend.config.tools = window.elementorFrontend.config.tools || {};
							window.elementorFrontend.config.settings = window.elementorFrontend.config.settings || {};
						}
					}

					if (typeof window.elementorFrontend === 'object' &&
					    window.elementorFrontend &&
					    typeof window.elementorFrontend.init === 'function' &&
					    !window.elementorFrontend.initialized) {
						try {
							window.elementorFrontend.initialized = true;
						} catch (e) {
							console.log('EFB: Emergency fix attempt completed');
						}
					}
				}

				emergencyFix();

				setTimeout(emergencyFix, 100);
				setTimeout(emergencyFix, 500);

			})();
			</script>
			<?php
		}
	}

	private function efb_get_survey_results_data($form_id, $formObj) {
		global $wpdb;

		if (is_array($formObj)) {
			foreach ($formObj as $idx => $field) {
				$ftype = $field['type'] ?? 'NO_TYPE';
				$fid = $field['id_'] ?? 'NO_ID';
				$fname = $field['name'] ?? 'NO_NAME';
				$showInPublic = isset($field['showInPublicResults']) ? $field['showInPublicResults'] : 'NOT_SET';
			}
		}

		$table_name = $wpdb->prefix . 'emsfb_msg_';
		// F14: spam and trash do not count in the results. The table is $wpdb->prefix's; active_sql() is a fixed clause.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare("SELECT content FROM $table_name WHERE form_id = %d" . (class_exists('\\Emsfb\\Entries') ? \Emsfb\Entries::active_sql() : ''), $form_id);

		$messages = $wpdb->get_results($query); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared just above

		if ($wpdb->last_error) {
		}

		if (empty($messages)) {
			return [];
		}

		$test_content = \emsfb_json_normalize_efb($messages[0]->content);
		$test_decode = json_decode($test_content, true);
		if (is_array($test_decode)) {
			foreach ($test_decode as $ti => $titem) {
				$tid = $titem['id_'] ?? 'NO_ID';
				$ttype = $titem['type'] ?? 'NO_TYPE';
				$tval = $titem['value'] ?? 'NO_VALUE';
				$tname = $titem['name'] ?? 'NO_NAME';
				$tidob = $titem['id_ob'] ?? 'NO_ID_OB';
			}
		}

		$field_categories = [
			'radio' => 'choice',
			'checkbox' => 'choice',
			'select' => 'choice',
			'multiselect' => 'choice',
			'payRadio' => 'choice',
			'payCheckbox' => 'choice',
			'paySelect' => 'choice',
			'yesNo' => 'choice',
			'switch' => 'choice',
			'range' => 'scale',
			'rating' => 'scale',
			'pointr5' => 'scale',
			'pointr10' => 'nps',
			'table_matrix' => 'matrix',
			'r_matrix' => 'matrix',
			'text' => 'text',
			'email' => 'text',
			'textarea' => 'text',
			'number' => 'numeric',
			'date' => 'date',
			'pdate' => 'date',
			'ardate' => 'date',
			'ranking' => 'ranking'
		];

		$public_fields = [];
		$skipped_fields_no_show = 0;
		$skipped_fields_no_category = 0;

		// Backward compatibility: older survey forms may not have per-field visibility flags.
		$has_public_visibility_config = false;
		foreach ($formObj as $field) {
			if (isset($field['showInPublicResults'])) {
				$has_public_visibility_config = true;
				break;
			}
		}

		foreach ($formObj as $field) {
			$ftype = $field['type'] ?? 'NO_TYPE';
			$fid = $field['id_'] ?? 'NO_ID';
			$field_type = $field['type'] ?? '';

			$show_in_public = isset($field['showInPublicResults']) ? intval($field['showInPublicResults']) : null;
			$should_include_field = ($show_in_public === 1);

			if ($show_in_public === null && !$has_public_visibility_config) {
				$should_include_field = isset($field_categories[$field_type]) && !in_array($field_type, ['step', 'option', 'r_matrix'], true);
			}

			if ($should_include_field) {
				if (!isset($field_categories[$field_type])) {
					$skipped_fields_no_category++;
					continue;
				}

				$field_id = $field['id_'];
				$category = $field_categories[$field_type];

				$public_fields[$field_id] = [
					'id' => $field_id,
					'name' => $field['name'] ?? $field_id,
					'type' => $field_type,
					'category' => $category,
					'options' => [],
					'values' => []
				];

				if ($category === 'choice') {
					if ($field_type === 'yesNo') {
						$btn1 = $field['button_1_text'] ?? 'Yes';
						$btn2 = $field['button_2_text'] ?? 'No';
						$public_fields[$field_id]['options'][$btn1] = ['value' => $btn1, 'count' => 0];
						$public_fields[$field_id]['options'][$btn2] = ['value' => $btn2, 'count' => 0];
					} elseif ($field_type === 'switch') {
						$on = $field['on'] ?? 'On';
						$off = $field['off'] ?? 'Off';
						$public_fields[$field_id]['options'][$on] = ['value' => $on, 'count' => 0];
						$public_fields[$field_id]['options'][$off] = ['value' => $off, 'count' => 0];
					} else {
						$opt_count = 0;
						foreach ($formObj as $option) {
							if (isset($option['type']) && $option['type'] === 'option'
								&& isset($option['parent']) && $option['parent'] === $field_id) {
								$opt_value = $option['value'] ?? '';
								$public_fields[$field_id]['options'][$opt_value] = [
									'id' => $option['id_'] ?? '',
									'value' => $opt_value,
									'count' => 0
								];
								$opt_count++;
							}
						}
						if ($opt_count === 0) {
						}
					}
				}
				elseif ($category === 'scale' && $field_type === 'pointr5') {
					for ($i = 1; $i <= 5; $i++) {
						$public_fields[$field_id]['options'][$i] = ['value' => $i, 'count' => 0];
					}
				}
				elseif ($category === 'nps') {
					for ($i = 0; $i <= 10; $i++) {
						$public_fields[$field_id]['options'][$i] = ['value' => $i, 'count' => 0];
					}
				}
				elseif ($field_type === 'rating') {
					for ($i = 1; $i <= 5; $i++) {
						$public_fields[$field_id]['options'][$i] = ['value' => $i, 'count' => 0];
					}
				}
				elseif ($field_type === 'range') {
					$public_fields[$field_id]['min'] = $field['milen'] ?? 0;
					$public_fields[$field_id]['max'] = $field['mlen'] ?? 100;
				}
				elseif ($category === 'matrix') {
					$row_count = 0;
					foreach ($formObj as $row) {
						if (isset($row['type']) && $row['type'] === 'r_matrix'
							&& isset($row['parent']) && $row['parent'] === $field_id) {
							$public_fields[$field_id]['rows'][$row['id_']] = [
								'name' => $row['value'] ?? '',
								'scores' => []
							];
							$row_count++;
						}
					}
				}
			} else {
				$skipped_fields_no_show++;
			}
		}

		if (empty($public_fields)) {
			return [];
		}

		$msg_index = 0;
		$total_items_processed = 0;
		$total_items_matched = 0;
		$total_items_skipped_no_id = 0;
		$total_items_skipped_no_field = 0;
		$total_items_skipped_empty = 0;
		$decode_failures = 0;

		foreach ($messages as $message) {
			$content = \emsfb_json_normalize_efb($message->content);
			$data = json_decode($content, true);
			if (!is_array($data)) {
				$decode_failures++;
				if ($msg_index < 3) {
				}
				$msg_index++;
				continue;
			}

			if ($msg_index < 3) {
			}

			foreach ($data as $item) {
				$total_items_processed++;

				if (!isset($item['id_'])) {
					$total_items_skipped_no_id++;
					continue;
				}

				$field_id = $item['id_'];
				$item_type = $item['type'] ?? '';

				if ($item_type === 'r_matrix') {

					$row_id = $item['id_ob'] ?? null;
					$matrix_parent_id = $item['id_'] ?? null;
					$found_parent = false;

					if ($msg_index < 3) {
					}

					if ($row_id) {
						foreach ($public_fields as $pf_id => $pf) {
							if ($pf['category'] === 'matrix' && isset($pf['rows'][$row_id])) {
								$value = intval($item['value'] ?? 0);
								$public_fields[$pf_id]['rows'][$row_id]['scores'][] = $value;
								$found_parent = true;
								$total_items_matched++;
								if ($msg_index < 3) {
								}
								break;
							}
						}
					}

					if (!$found_parent && $matrix_parent_id && isset($public_fields[$matrix_parent_id]) && $public_fields[$matrix_parent_id]['category'] === 'matrix') {

						$item_name = $item['name'] ?? '';
						$matched_row = false;
						foreach ($public_fields[$matrix_parent_id]['rows'] as $rid => $rdata) {
							if ($rdata['name'] === $item_name) {

								$value = intval($item['value'] ?? 0);
								$public_fields[$matrix_parent_id]['rows'][$rid]['scores'][] = $value;
								$found_parent = true;
								$total_items_matched++;
								$matched_row = true;
								if ($msg_index < 3) {
								}
								break;
							}
						}
						if (!$matched_row && $msg_index < 3) {
						}
					}

					if (!$found_parent && $msg_index < 3) {
					}
					continue;
				}

				if (!isset($public_fields[$field_id])) {
					$total_items_skipped_no_field++;
					if ($msg_index < 3) {
					}
					continue;
				}

				$field = &$public_fields[$field_id];
				$value = $item['value'] ?? '';

				if (empty($value) && $value !== '0' && $value !== 0) {
					$total_items_skipped_empty++;
					if ($msg_index < 3) {
					}
					continue;
				}

				$total_items_matched++;

				if ($msg_index < 3) {
				}

				switch ($field['category']) {
					case 'choice':
						if (strpos($value, '@efb!') !== false) {
							$values = array_filter(explode('@efb!', $value));
						} else {
							$values = [$value];
						}
						foreach ($values as $val) {
							$val = trim($val);
							if (isset($field['options'][$val])) {
								$field['options'][$val]['count']++;
								if ($msg_index < 3) {
								}
							} else {
								if ($msg_index < 3) {
								}
							}
						}
						break;

					case 'scale':
					case 'nps':
						$score = intval($value);
						if (isset($field['options'][$score])) {
							$field['options'][$score]['count']++;
						}
						$field['values'][] = $score;
						if ($msg_index < 3) {
						}
						break;

					case 'numeric':
						$field['values'][] = floatval($value);
						break;
					case 'ranking':
						$field['values'][] = $item;
						break;

					case 'text':
						$field['values'][] = mb_strlen($value);
						break;

					case 'date':
						$field['values'][] = $value;
						break;
				}
			}
			$msg_index++;
		}

		unset($field);

		foreach ($public_fields as $fid => $fdata) {
			if (!empty($fdata['options'])) {
				foreach ($fdata['options'] as $okey => $oval) {
				}
			}
			if (!empty($fdata['values'])) {
			}
			if (isset($fdata['rows'])) {
				foreach ($fdata['rows'] as $rid => $rdata) {
				}
			}
		}

		$results = [];
		foreach ($public_fields as $field_id => $field) {
			$result = [
				'field_id' => $field_id,
				'field_name' => $field['name'],
				'field_type' => $field['type'],
				'category' => $field['category']
			];

			switch ($field['category']) {
				case 'ranking': // P2: average rank and Borda points (Choices::ranking_stats)
					foreach ($formObj as $rf) if (($rf['id_'] ?? '') === $field_id) $result = array_merge($result, \Emsfb\Choices::ranking_stats($rf, $formObj, $field['values']));
					break;
				case 'choice':
					$labels = [];
					$data = [];
					$total = 0;
					foreach ($field['options'] as $opt_value => $option) {
						$labels[] = strval($opt_value);
						$data[] = $option['count'];
						$total += $option['count'];
					}
					$result['labels'] = $labels;
					$result['data'] = $data;
					$result['total'] = $total;
					$result['chart_type'] = 'bar';
					break;

				case 'scale':
					$values = $field['values'] ?? [];
					$avg = count($values) > 0 ? round(array_sum($values) / count($values), 2) : 0;

					if ($field['type'] === 'range') {

						$min_val = intval($field['min'] ?? 0);
						$max_val = intval($field['max'] ?? 100);
						$range_span = $max_val - $min_val;
						$bin_count = min(10, max(1, $range_span));
						$bin_size = ceil($range_span / $bin_count);

						$labels = [];
						$data = [];
						for ($i = 0; $i < $bin_count; $i++) {
							$bin_start = $min_val + ($i * $bin_size);
							$bin_end = min($bin_start + $bin_size, $max_val);
							$labels[] = $bin_start . '-' . $bin_end;
							$count = 0;
							foreach ($values as $v) {
								if ($i === $bin_count - 1) {

									if ($v >= $bin_start && $v <= $bin_end) $count++;
								} else {
									if ($v >= $bin_start && $v < $bin_end) $count++;
								}
							}
							$data[] = $count;
						}

						$result['labels'] = $labels;
						$result['data'] = $data;
						$result['total'] = count($values);
						$result['average'] = $avg;
						$result['min_value'] = count($values) > 0 ? min($values) : 0;
						$result['max_value'] = count($values) > 0 ? max($values) : 0;
						$result['chart_type'] = 'bar';
					} else {

						$labels = [];
						$data = [];
						$total = 0;
						foreach ($field['options'] as $score => $option) {
							$labels[] = strval($score);
							$data[] = $option['count'];
							$total += $option['count'];
						}

						$result['labels'] = $labels;
						$result['data'] = $data;
						$result['total'] = $total;
						$result['average'] = $avg;
						$result['chart_type'] = 'bar';
					}
					break;

				case 'nps':
					$labels = [];
					$data = [];
					$detractors = 0;
					$passives = 0;
					$promoters = 0;
					$total = 0;

					foreach ($field['options'] as $score => $option) {
						$labels[] = strval($score);
						$data[] = $option['count'];
						$total += $option['count'];

						if ($score <= 6) $detractors += $option['count'];
						elseif ($score <= 8) $passives += $option['count'];
						else $promoters += $option['count'];
					}

					$nps_score = $total > 0 ? round((($promoters - $detractors) / $total) * 100) : 0;

					$result['labels'] = $labels;
					$result['data'] = $data;
					$result['total'] = $total;
					$result['nps_score'] = $nps_score;
					$result['detractors'] = $detractors;
					$result['passives'] = $passives;
					$result['promoters'] = $promoters;
					$result['chart_type'] = 'nps';
					break;

				case 'matrix':
					$rows = [];
					foreach ($field['rows'] ?? [] as $row_id => $row) {
						$scores = $row['scores'] ?? [];
						$avg = count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : 0;
						$rows[] = [
							'name' => $row['name'],
							'average' => $avg,
							'count' => count($scores)
						];
					}
					$result['rows'] = $rows;
					$result['chart_type'] = 'matrix';
					break;

				case 'numeric':
					$values = $field['values'] ?? [];
					$count = count($values);
					if ($count > 0) {
						$result['count'] = $count;
						$result['average'] = round(array_sum($values) / $count, 2);
						$result['min'] = min($values);
						$result['max'] = max($values);
						$result['sum'] = array_sum($values);
					} else {
						$result['count'] = 0;
						$result['average'] = 0;
						$result['min'] = 0;
						$result['max'] = 0;
						$result['sum'] = 0;
					}
					$result['chart_type'] = 'stats';
					break;

				case 'text':
					$values = $field['values'] ?? [];
					$count = count($values);
					$result['count'] = $count;
					$result['avg_length'] = $count > 0 ? round(array_sum($values) / $count) : 0;
					$result['chart_type'] = 'stats';
					break;

				case 'date':
					$values = $field['values'] ?? [];
					$result['count'] = count($values);
					$by_month = [];
					foreach ($values as $date) {
						$month = substr($date, 0, 7);
						$by_month[$month] = ($by_month[$month] ?? 0) + 1;
					}
					ksort($by_month);
					$result['labels'] = array_keys($by_month);
					$result['data'] = array_values($by_month);
					$result['chart_type'] = 'bar';
					break;
			}

			$result['n'] = count($messages); // the entries that count: poll-chart-efb.js "Responses: n"
			$results[] = $result;
		}

		return $results;
	}

	/** Optional notification channels must not interrupt primary form processing. */
	private function run_optional_notification_efb($channel, callable $callback) {
		try {
			$result = $callback();
			if ($result === false || is_wp_error($result)) {
				$reason = 'Optional channel reported failure';
				if ($channel === 'sms' && isset($this->efbFunction) && is_object($this->efbFunction) && !empty($this->efbFunction->last_sms_error_efb)) {
					// The gateway's own words (no credit, invalid number, ...).
					$reason = 'SMS gateway: ' . $this->efbFunction->last_sms_error_efb;
				} elseif (is_wp_error($result)) {
					$reason = $result->get_error_message();
				}
				$this->efb_trace('notification.failed', ['channel' => $channel, 'form_id' => intval($this->id), 'reason' => $reason]);
				return false;
			}
			return $result;
		} catch (\Throwable $error) {
			$this->efb_trace('notification.failed', ['channel' => $channel, 'form_id' => intval($this->id), 'reason' => 'Optional channel threw an error', 'error_type' => get_class($error)]);
			return false;
		}
	}

	private function send_optional_sms_efb(...$args) {
		return $this->run_optional_notification_efb('sms', function () use ($args) {
			return $this->efbFunction->sms_ready_for_send_efb(...$args) === true;
		});
	}

	private function efb_intgrate_with_3rd_party_services_efb($track_code, $submitted_values, $form_fields_array, $event_type = 'form_submit', $integration_args = []) {
		return $this->run_optional_notification_efb('integrations', function () use ($track_code, $submitted_values, $form_fields_array, $event_type, $integration_args) {
			return $this->dispatch_optional_integrations_efb($track_code, $submitted_values, $form_fields_array, $event_type, $integration_args);
		});
	}

	private function dispatch_optional_integrations_efb($track_code, $submitted_values, $form_fields_array, $event_type = 'form_submit', $integration_args = []) {

		$integration_args = is_array($integration_args) ? $integration_args : [];
		// No integration ever receives a password: a webhook rule on a register
		// or login form sent the typed password to its endpoint.
		$strip_passwords = static function ($rows) {
			if (!is_array($rows)) return $rows;
			return array_values(array_filter($rows, function ($row) {
				if (!is_array($row)) return true;
				$type = strtolower((string) ($row['type'] ?? ''));
				$id   = (string) ($row['id_'] ?? '');
				return $type !== 'password' && !in_array($id, array('passwordlogin', 'passwordRegisterEFB', 'repasswordRegisterEFB'), true);
			}));
		};
		$submitted_values = $strip_passwords($submitted_values);
		if (isset($integration_args['enriched_submitted_values'])) {
			$integration_args['enriched_submitted_values'] = $strip_passwords($integration_args['enriched_submitted_values']);
		}

		$context = [
			'track_code'       => $track_code,
			'form_id'          => intval($this->id),
			'page_url'         => isset($_SERVER['HTTP_REFERER']) ? sanitize_url(wp_unslash($_SERVER['HTTP_REFERER'])) : get_site_url(),
			'event_type'       => $event_type,
			'submitted_values' => $submitted_values,
			'form_fields'      => $form_fields_array,
		];
		if (isset($integration_args['enriched_submitted_values']) && is_array($integration_args['enriched_submitted_values'])) {
			$context['enriched_submitted_values'] = array_values($integration_args['enriched_submitted_values']);
			$context['submitted_values_raw'] = $context['submitted_values'];
			$context['integration_values'] = $context['enriched_submitted_values'];
			$context['integration_value_map'] = $this->efb_conditional_values_map($form_fields_array, $context['integration_values']);
		}
		// Human Shield (or any other guard) may veto costly side effects per
		// channel before an integration receives the event. Keep Telegram here
		// as well: its handler eventually sends a remote API request and must
		// not bypass the shared stop-loss/low-score gate.
		$shield_context = array(
			'event'         => $event_type,
			'form_id'       => intval($this->id),
			'tracking_code' => $track_code,
			'recipients'    => array(),
			'source'        => 'efb_intgrate_with_3rd_party_services_efb',
		);

		// The gate spends one unit of the channel's daily stop-loss per question,
		// so it is asked only when this submission really has something to send:
		// otherwise busy forms without a webhook, Telegram or Google Sheets set up
		// use up the budget of the forms that have one.
		// The webhook channel is asked at most once per submission; the
		// conditional webhook rules and the efb_after_form_integration listeners
		// share that decision.
		$webhooks_allowed = null;
		$allow_webhooks = function () use ( &$webhooks_allowed, $shield_context ) {
			if ( null === $webhooks_allowed ) {
				$webhooks_allowed = (bool) apply_filters( 'efb_shield_allow_side_effect', true, array_merge( $shield_context, array( 'channel' => 'webhook' ) ) );
			}
			return $webhooks_allowed;
		};

		// PAY00: a payment form may send each channel at another time (pay_act_*); without
		// 'channels' every channel runs, as before.
		$only = isset($integration_args['channels']) && is_array($integration_args['channels']) ? $integration_args['channels'] : null;
		$want = function ($ch) use ($only) { return $only === null || in_array($ch, $only, true); };

		$context['conditional_webhooks'] = !$want('webhook') ? [] : $this->run_optional_notification_efb('conditional_webhooks', function () use ($form_fields_array, $submitted_values, $track_code, $event_type, $context, $allow_webhooks) {
			return $this->process_conditional_webhook_rules($form_fields_array, $submitted_values, $track_code, $event_type, $context, $allow_webhooks);
		});
		if (!is_array($context['conditional_webhooks'])) { $context['conditional_webhooks'] = []; }

		if ( $want('telegram') && $this->efb_side_effect_has_work_efb( 'telegram', 'efb_3rd_party_telegram_notify', $context ) && apply_filters( 'efb_shield_allow_side_effect', true, array_merge( $shield_context, array( 'channel' => 'telegram' ) ) ) ) {
			$this->run_optional_notification_efb('telegram', function () use ($context) { do_action('efb_3rd_party_telegram_notify', $context); });
		}

		if ( $want('googlesheet') && $this->efb_side_effect_has_work_efb( 'googlesheet', 'efb_3rd_party_google_sheet_sync', $context ) && apply_filters( 'efb_shield_allow_side_effect', true, array_merge( $shield_context, array( 'channel' => 'googlesheet' ) ) ) ) {
			$this->run_optional_notification_efb('googlesheet', function () use ($context) { do_action('efb_3rd_party_google_sheet_sync', $context); });
		}

		if ( $want('webhook') && $this->efb_side_effect_has_work_efb( 'webhook', 'efb_after_form_integration', $context ) && $allow_webhooks() ) {
			$this->run_optional_notification_efb('webhook', function () use ($context) { do_action('efb_after_form_integration', $context); });
		}

	}

	/**
	 * Whether an integration has anything to send for this event.
	 *
	 * An integration that knows it will send nothing for this form (Telegram
	 * notifications off, no Google Sheet linked) answers false through the
	 * efb_shield_side_effect_has_work filter, so no stop-loss unit is spent on
	 * it. An integration that does not answer (an older add-on) keeps being
	 * treated as having work, which is how every event was counted before.
	 *
	 * @param string $channel Side-effect channel (telegram, googlesheet, webhook).
	 * @param string $hook    Action the integration listens on.
	 * @param array  $context Integration context passed to that action.
	 * @return bool
	 */
	private function efb_side_effect_has_work_efb( $channel, $hook, $context ) {
		if ( ! has_action( $hook ) ) {
			return false;
		}
		$has_work = apply_filters( 'efb_shield_side_effect_has_work', null, $channel, $context );
		return null === $has_work ? true : (bool) $has_work;
	}

}
new _Public();
