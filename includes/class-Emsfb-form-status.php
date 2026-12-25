<?php
/**
 * AI-4 (docs/autopilot-integration.md "AI builder core APIs"): a form can be a draft — made (by an assistant, an
 * import) but not shown to visitors yet.
 *
 * Stored in the existing column emsfb_form.status (every site has it: Install::upgrade_schema() adds it since 3.9.x):
 * 2 = draft; every other value (1, NULL, the 0 some old versions wrote) = published, so no form changes when this
 * ships and no migration is needed. A draft's shortcode, block and widgets give visitors nothing (an empty string, no
 * scripts), its session prepare answers "Form not found." to them; the plugin's admins see the form with a notice
 * above it ("Draft: visitors do not see this form yet") so they can try it. The forms list marks it and has Publish.
 *
 *   Form_Status::get($id) → 'draft' | 'published' | null    Form_Status::set($id, 'draft'|'published') → true | WP_Error
 *   Form_Package::import($pkg, ['status' => 'draft']), Form_Package::publish($id)
 *   REST POST Emsfb/v1/admin/forms/{id}/publish (and /status {status}), admin-ajax efb_form_publish (the list's button)
 *   action efb_form_status_changed ($form_id, $new, $old)
 */
namespace Emsfb;

defined('ABSPATH') || exit;

class Form_Status {

	const VERSION = 1;
	const DRAFT = 2;
	const CACHE = 'efb_draft_forms';

	private static $drafts = null;
	private static $column = null;

	public static function register() {
		if (!function_exists('add_action')) return;
		add_action('rest_api_init', array(__CLASS__, 'routes'));
		add_action('wp_ajax_efb_form_publish', array(__CLASS__, 'ajax_publish'));
		add_action('efb_form_deleted', array(__CLASS__, 'flush'));
		add_filter('efb_capabilities', array(__CLASS__, 'capabilities'), 35, 2);
		add_filter('efb_admin_localize_vars', array(__CLASS__, 'builder_vars'));
	}

	private static function err($code, $msg, $status) {
		return class_exists('\\WP_Error') ? new \WP_Error($code, $msg, array('status' => $status)) : array('error' => $code, 'message' => $msg, 'status' => $status);
	}

	/** Whether this site's form table has the status column (it does since 3.9.x; checked once per request). */
	public static function column_ready() {
		if (self::$column !== null) return self::$column;
		$ok = function_exists('get_transient') ? get_transient('emsfb_tables_ok') : false; // PERF-02: Emsfb::ensure_tables_efb() checked it
		if (is_array($ok) && !empty($ok['form_status'])) return self::$column = true;
		global $wpdb;
		$t = $wpdb->prefix . 'emsfb_form';
		self::$column = (bool) $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM `{$t}` LIKE %s", 'status')); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from $wpdb->prefix
		return self::$column;
	}

	public static function flush() {
		self::$drafts = null;
		if (function_exists('wp_cache_delete')) wp_cache_delete(self::CACHE, 'emsfb');
	}

	/** The ids of the draft forms (one small query per request, kept in the object cache). @return array<int, int> */
	public static function draft_ids() {
		if (self::$drafts !== null) return self::$drafts;
		$ids = function_exists('wp_cache_get') ? wp_cache_get(self::CACHE, 'emsfb') : false;
		if (!is_array($ids)) {
			$ids = array();
			if (self::column_ready()) {
				global $wpdb;
				$ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT form_id FROM `{$wpdb->prefix}emsfb_form` WHERE status = %d", self::DRAFT))); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
			if (function_exists('wp_cache_set')) wp_cache_set(self::CACHE, $ids, 'emsfb', 3600);
		}
		self::$drafts = $ids;
		return $ids;
	}

	public static function is_draft($form_id) {
		return (int) $form_id > 0 && in_array((int) $form_id, self::draft_ids(), true);
	}

	/** 'draft' | 'published', or null when there is no such form. */
	public static function get($form_id) {
		global $wpdb;
		$n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", (int) $form_id)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ($n < 1) return null;
		return self::is_draft($form_id) ? 'draft' : 'published';
	}

	/** The plugin's admins (who build forms) see a draft; nobody else does. */
	public static function viewer_is_admin() {
		$fn = function_exists('get_efbFunction') ? get_efbFunction() : null;
		if ($fn && method_exists($fn, 'user_permission_efb_admin_dashboard')) return (bool) $fn->user_permission_efb_admin_dashboard();
		return function_exists('current_user_can') && current_user_can('manage_options');
	}

	/** A draft is hidden from this viewer (the shortcode, the block, the session prepare). */
	public static function hidden_for_viewer($form_id) {
		return self::is_draft($form_id) && !self::viewer_is_admin();
	}

	/**
	 * Whether a request sent to a form is refused because the form is a draft; the plugin's admins try theirs. $open: it
	 * comes from a page that was opened while visitors saw the form (its runtime token says so), and its entry is still
	 * taken; a draft register form makes no account even then.
	 */
	public static function refuses($form_id, $type, $open = false) {
		return self::hidden_for_viewer($form_id) && (!$open || $type === 'register');
	}

	/**
	 * The shortcode's gate: null (not a draft: render as always), '' (a visitor: nothing at all) or the admin's notice
	 * (shown above the form).
	 */
	public static function render_note($form_id) {
		if (!self::is_draft($form_id)) return null;
		if (!self::viewer_is_admin()) return '';
		$url = function_exists('admin_url') ? admin_url('admin.php?page=Emsfb') : 'admin.php?page=Emsfb';
		/* translators: shown above a draft form to the site's administrators only; "Easy Form Builder › Forms" is the admin menu */
		$t = __('Draft: visitors do not see this form yet. Publish it in Easy Form Builder › Forms when it is ready.', 'easy-form-builder');
		return '<div class="efb efb-draft-note" role="note" dir="auto" style="margin:0 0 12px;padding:10px 14px;border:1px dashed #c7a600;border-radius:8px;background:#fffbe6;color:#5c4a00;font-size:14px;line-height:1.5">'
			. esc_html($t) . ' <a href="' . esc_url($url) . '">' . esc_html__('Open the forms list', 'easy-form-builder') . '</a></div>';
	}

	/**
	 * QA round 2 (g1-C): the least a form structure needs to be saved or drawn. A tampered save of [[]] or [{}] passed
	 * the first check (row 0 only had to be an array) and the form's page died with HTTP 500 (property_exists() on an
	 * array). A structure is a list of rows; every row is a field object (a non-empty key => value map, or a decoded
	 * object) with a non-empty text "type"; row 0 (the form's settings) is one too.
	 * $strict false (drawing a stored form, readable()): only row 0 must be such a row and the others arrays, so a form
	 * an older version stored with an odd row is still drawn as before; a save is always strict.
	 *
	 * @param mixed $rows The decoded structure (json_decode, as arrays or objects).
	 */
	public static function rows_ok($rows, $strict = true) {
		if (!is_array($rows) || $rows === array() || array_keys($rows) !== range(0, count($rows) - 1)) return false;
		foreach ($rows as $i => $r) {
			if (is_object($r)) $r = get_object_vars($r);
			if (!is_array($r)) return false;
			if (!$strict && $i > 0) continue;
			if ($r === array() || array_keys($r) === range(0, count($r) - 1)) return false;
			if (!isset($r['type']) || !is_string($r['type']) || trim($r['type']) === '') return false;
		}
		return true;
	}

	/**
	 * QA round 3 (C-1): an older stored form can hold rows without a usable "type" (an empty row [], {"name":…} with
	 * no type). Such a form is still drawn (readable() skips them), but the strict save check refused every Save of
	 * it. A Save now drops those rows (they can never be drawn) and keeps the rest; row 0 (the form's settings) is
	 * never dropped, so a structure whose row 0 is unusable is still refused by rows_ok().
	 *
	 * @param mixed $rows The decoded structure.
	 * @return array array($rows, $dropped): $rows unchanged when it is not a list (rows_ok() refuses it), else the
	 *               list without the unusable rows after row 0 (re-indexed); $dropped = how many were removed.
	 */
	public static function drop_broken_rows($rows) {
		if (!is_array($rows) || $rows === array() || array_keys($rows) !== range(0, count($rows) - 1)) return array($rows, 0);
		$out = array(); $dropped = 0;
		foreach ($rows as $i => $r) {
			if ($i === 0 || self::rows_ok(array($r))) { $out[] = $r; continue; }
			$dropped++;
		}
		return array($out, $dropped);
	}

	/** C-1: the owner's sentence after a Save dropped $n rows; $kept: the form as it was is in Versions. */
	public static function rows_removed_text($n, $kept) {
		$n = max(1, (int) $n);
		$num = function_exists('number_format_i18n') ? number_format_i18n($n) : (string) $n;
		/* translators: %s: how many rows were removed. Shown after the builder's Save of an older form that held rows without a field type (they can never be shown to visitors) */
		$t = function_exists('_n') ? _n('%s empty or broken row was removed from this form; visitors never saw it.', '%s empty or broken rows were removed from this form; visitors never saw them.', $n, 'easy-form-builder') : ($n === 1 ? '%s empty or broken row was removed from this form; visitors never saw it.' : '%s empty or broken rows were removed from this form; visitors never saw them.');
		$t = sprintf($t, $num);
		if ($kept) {
			/* translators: follows the sentence about removed rows; "Versions" is the builder's button of the form's earlier versions */
			$t .= ' ' . (function_exists('__') ? __('The previous version is kept in Versions.', 'easy-form-builder') : 'The previous version is kept in Versions.');
		}
		return $t;
	}

	/** g1-C: whether a stored form_structer (the escaped text in the table) can be drawn. */
	public static function readable($raw) {
		if (!is_string($raw) || $raw === '') return false;
		$fs = function_exists('emsfb_json_normalize_efb') ? \emsfb_json_normalize_efb($raw) : $raw;
		return self::rows_ok(json_decode($fs, true), false);
	}

	/**
	 * g1-C: what the builder gets when the owner opens (edit pencil) a form whose stored fields cannot be read. The edit
	 * pencil did nothing for such a form, so the admins' hint ("open it and save it again, or restore an earlier
	 * version") could not be followed. The builder now opens with an empty form of the same name and type (never saved
	 * by itself), a banner saying so, and, when the form has a readable saved version, a one-click "Restore the last
	 * saved version" (the builder's own restore: loaded unsaved, kept only when the owner clicks Save).
	 *
	 * @return array|null The get_form_id_Emsfb answer (without success / id), or null when there is no such form.
	 */
	public static function unreadable_edit($form_id) {
		global $wpdb;
		$form_id = (int) $form_id;
		if ($form_id < 1 || !isset($wpdb)) return null;
		$row = $wpdb->get_row($wpdb->prepare("SELECT form_name, form_type FROM `{$wpdb->prefix}emsfb_form` WHERE form_id = %d", $form_id));
		if (!$row) return null;
		$type = preg_match('/^[a-z_]{1,20}$/', (string) $row->form_type) ? (string) $row->form_type : 'form';
		$rows = array(
			array('type' => $type, 'steps' => 1, 'formName' => (string) $row->form_name, 'EfbVersion' => 2),
			array('id_' => '1', 'type' => 'step', 'dataId' => '1', 'classes' => '', 'id' => '1', 'name' => '', 'icon' => 'bi-ui-checks-grid', 'step' => 1, 'amount' => 1, 'EfbVersion' => 2, 'message' => '', 'label_text_size' => 'fs-5', 'el_text_size' => 'fs-5', 'label_text_color' => 'text-darkb', 'el_text_color' => 'text-labelEfb', 'message_text_color' => 'text-muted', 'icon_color' => 'text-darkb', 'visible' => 1),
		);
		$restore = null;
		if (class_exists('\\Emsfb\\Revisions')) {
			foreach (Revisions::list_for_form($form_id) as $rv) {
				$full = Revisions::get($rv['rev_id']);
				if ($full && self::rows_ok($full['rows'])) { $restore = array('rev_id' => (int) $rv['rev_id'], 'date' => (string) $rv['date'], 'iso' => (string) $rv['iso']); break; }
			}
		}
		/* translators: a banner at the top of the form builder; the form's saved fields could not be read, so the builder shows an empty form */
		$m = __('The saved fields of this form cannot be read, so the builder shows an empty form. Nothing has been changed yet: the form stays as it is until you click Save.', 'easy-form-builder');
		/* translators: the banner's second sentence when an earlier version of the form is kept */
		$m2 = __('You can bring back the last version that was saved correctly.', 'easy-form-builder');
		/* translators: the banner's second sentence when no earlier version of the form is kept */
		$m3 = __('No earlier version of this form is kept. Add its fields again and click Save, or delete the form in the forms list.', 'easy-form-builder');
		return array(
			'ajax_value' => function_exists('wp_json_encode') ? wp_json_encode($rows, JSON_UNESCAPED_UNICODE) : json_encode($rows, JSON_UNESCAPED_UNICODE),
			'unreadable' => array(
				'm' => esc_html($m) , 'm2' => esc_html($restore ? $m2 : $m3), 'restore' => $restore,
				// The date sits in a <bdi>: a local date (Persian digits) inside an untranslated English label keeps its order.
				/* translators: the button in the banner of a form whose fields cannot be read; %s: the date of that version */
				'btn' => $restore ? str_replace('{efb_d}', '<bdi style="white-space:nowrap">' . esc_html($restore['date']) . '</bdi>', esc_html(sprintf(__('Restore the last saved version (%s)', 'easy-form-builder'), '{efb_d}'))) : '',
			),
			'base_hash' => '',
		);
	}

	/**
	 * QA g1-6: what the shortcode shows instead of a form whose stored structure is empty or cannot be read (it died with
	 * count(): null before): a plain sentence for visitors, and for the plugin's admins why and where to fix it.
	 */
	public static function unreadable_note($form_id) {
		/* translators: shown on a page instead of a form that cannot be shown (its stored fields cannot be read) */
		$h = '<p style="margin:0">' . esc_html__('This form is not available right now.', 'easy-form-builder') . '</p>';
		if (self::viewer_is_admin()) {
			/* translators: shown only to the site's administrators under "This form is not available right now."; %d: the form's number */
			$h .= '<p style="margin:6px 0 0;font-size:13px">' . esc_html(sprintf(__('Admins only: the saved fields of form %d cannot be read. Open it in Easy Form Builder and save it again, or restore an earlier version.', 'easy-form-builder'), (int) $form_id))
				. ' <a href="' . esc_url(function_exists('admin_url') ? admin_url('admin.php?page=Emsfb') : 'admin.php?page=Emsfb') . '">' . esc_html__('Open the forms list', 'easy-form-builder') . '</a></p>';
		}
		return '<div class="efb efb-form-unavailable" role="status" dir="auto" style="margin:0 0 12px;padding:12px 14px;border:1px solid #d0d7de;border-radius:8px;background:#f6f8fa;color:#1f2328;font-size:15px;line-height:1.5">' . $h . '</div>';
	}

	/**
	 * Draft or publish a form (the plugin's admins). Fires efb_form_status_changed. @return true|\WP_Error
	 */
	public static function set($form_id, $status) {
		$form_id = (int) $form_id;
		if (!self::viewer_is_admin()) return self::err('package_forbidden', 'You are not allowed to do this.', 403);
		if (!in_array($status, array('draft', 'published'), true)) return self::err('status_invalid', 'The status is draft or published.', 400);
		$old = self::get($form_id);
		if ($old === null) return self::err('package_form_missing', 'The form was not found.', 404);
		if (!self::column_ready()) return self::err('status_unavailable', 'This site cannot keep a form as a draft (its form table has no status column).', 503);
		if ($old === $status) return true;
		global $wpdb;
		$r = $wpdb->update($wpdb->prefix . 'emsfb_form', array('status' => $status === 'draft' ? self::DRAFT : 1), array('form_id' => $form_id), array('%d'), array('%d'));
		if ($r === false) return self::err('package_not_saved', 'The status could not be saved.', 500);
		self::flush();
		if (function_exists('do_action')) do_action('efb_form_status_changed', $form_id, $status, $old);
		return true;
	}

	public static function publish($form_id) {
		return self::set($form_id, 'published');
	}

	/** The forms list: efb_list_form() rows get draft = 1 for drafts (the old status column is not exposed). */
	public static function mark_list($rows) {
		if (!is_array($rows)) return $rows;
		$d = array_flip(self::draft_ids());
		foreach ($rows as $r) if (is_object($r) && isset($r->form_id) && isset($d[(int) $r->form_id])) $r->draft = 1;
		return $rows;
	}

	/** The list's Publish button (admin-ajax, nonce wp_rest). */
	public static function ajax_publish() {
		if (!check_ajax_referer('wp_rest', 'nonce', false) || !self::viewer_is_admin()) wp_send_json_success(array('success' => false, 'code' => 'package_forbidden', 'm' => __('You are not allowed to do this.', 'easy-form-builder')), 200);
		$id = isset($_POST['id']) ? absint(wp_unslash($_POST['id'])) : 0;
		$r = self::publish($id);
		if (is_wp_error($r)) wp_send_json_success(array('success' => false, 'code' => $r->get_error_code(), 'm' => $r->get_error_message()), 200);
		wp_send_json_success(array('success' => true, 'id' => $id, 'status' => 'published', 'm' => __('Published: visitors see this form now.', 'easy-form-builder')), 200);
	}

	public static function routes() {
		if (!function_exists('register_rest_route')) return;
		$perm = function () { return function_exists('get_current_user_id') && get_current_user_id() > 0 && self::viewer_is_admin(); };
		$answer = function ($id, $r) {
			if (is_wp_error($r)) return $r;
			return rest_ensure_response(array('form_id' => (int) $id, 'status' => self::get($id)));
		};
		register_rest_route('Emsfb/v1', '/admin/forms/(?P<id>\d+)/publish', array('methods' => 'POST', 'permission_callback' => $perm,
			'callback' => function ($req) use ($answer) { return $answer((int) $req['id'], self::publish((int) $req['id'])); }));
		register_rest_route('Emsfb/v1', '/admin/forms/(?P<id>\d+)/status', array('methods' => 'POST', 'permission_callback' => $perm,
			'callback' => function ($req) use ($answer) { return $answer((int) $req['id'], self::set((int) $req['id'], (string) $req->get_param('status'))); }));
	}

	/** The forms list's phrases (efb_var.form_status). */
	public static function builder_vars($vars) {
		if (!is_array($vars)) return $vars;
		$vars['form_status'] = array('v' => self::VERSION,
			/* translators: the badge of a form that is not shown to visitors yet (the forms list) */
			'draft' => __('Draft', 'easy-form-builder'),
			/* translators: the button that shows a draft form to visitors (the forms list) */
			'publish' => __('Publish', 'easy-form-builder'),
			'draftTip' => __('Visitors do not see a draft. Publish it when it is ready.', 'easy-form-builder'));
		return $vars;
	}

	public static function capabilities($out, $args = array()) {
		if (!is_array($out)) return $out;
		$rest = function ($p) { return function_exists('rest_url') ? rest_url('Emsfb/v1/admin/forms/{id}/' . $p) : '/wp-json/Emsfb/v1/admin/forms/{id}/' . $p; };
		$out['form_status'] = array('v' => self::VERSION, 'spec' => 'AI-4', 'values' => array('published', 'draft'), 'ready' => self::column_ready(),
			'import' => 'Form_Package::import($package, {status: "draft"})', 'publish' => array('php' => 'Form_Package::publish($form_id)', 'rest' => array('POST', $rest('publish')), 'ui' => 'the forms list (Publish)'),
			'set' => array('php' => 'Form_Status::set($form_id, "draft"|"published")', 'rest' => array('POST', $rest('status'))),
			'visitor' => 'nothing (shortcode, block, widgets); the session prepare answers efb_form_missing', 'admin' => 'the form with a draft notice',
			'action' => 'efb_form_status_changed', 'stored' => 'emsfb_form.status = 2 (other values: published)');
		return $out;
	}
}
