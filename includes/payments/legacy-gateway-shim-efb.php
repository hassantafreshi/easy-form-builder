<?php
/**
 * The server pricing and the keys of Stripe, PayPal and Persia Pay left core for their add-ons (legacy_gateway contract
 * 2). These members of core's public class stay one more release, so an older add-on is never fatal: each says so with
 * _doing_it_wrong() and hands over to the add-on (efb_legacy_server_price(), efb_legacy_payment_key) or tells the visitor
 * that the payment is not available now (pay_addon_update; nothing is charged). Remove in the next major version.
 *
 * @package Emsfb
 */

namespace Emsfb\Payments;

if (!defined('ABSPATH')) {
	exit;
}

trait Legacy_Gateway_Shim {

	/** @deprecated PAY-OUT: the Stripe and PayPal add-ons price their own orders; use efb_legacy_server_price(). */
	public function fun_validation_pay_elements_efb($val_, $fs_) {
		self::legacy_shim_notice_efb(__FUNCTION__, 'efb_legacy_server_price()');
		return efb_legacy_server_price($val_, $fs_, array('form_id' => (int) $this->id));
	}

	/** @deprecated PAY-OUT: each add-on keeps its own keys (its settings screen); answered by the filter efb_legacy_payment_key. */
	public function resolve_payment_key_efb($setting, $key) {
		self::legacy_shim_notice_efb(__FUNCTION__, 'its own keys (filter efb_legacy_payment_key)');
		$v = function_exists('apply_filters') ? apply_filters('efb_legacy_payment_key', null, (string) $key) : null;
		return is_string($v) && $v !== '' ? $v : 'null';
	}

	/**
	 * The answers an older Stripe, PayPal or Persia Pay order is priced from (efb_legacy_order_rows()). A field that counts for the
	 * price and that the visitor cannot change has the owner's value, whatever a request sends for it or leaves out; a
	 * required price without an answer is asked for by name. What an honest page sends is priced as it is.
	 *
	 * @param array $request the request: id, and url or query (rules and values that read the page's address).
	 * @return array{0: array, 1: array|null} the rows, and the answer for the visitor when one is missing.
	 */
	public function legacy_order_rows_efb($rows, $form, $request) {
		$fid = (int) ($request['id'] ?? $this->id);
		$request = array('id' => $fid) + $request;
		$this->prepare_validation_efb($fid);
		$str = static function ($v) { return is_scalar($v) ? (string) $v : ''; };
		$type = $price = array();
		foreach ($form as $i => $f) if ($i > 0 && is_array($f) && is_scalar($f['id_'] ?? null)) {
			$type[(string) $f['id_']] = (string) ($f['type'] ?? '');
			if (($f['type'] ?? '') === 'option' && is_numeric($f['price'] ?? null)) $price[(string) ($f['parent'] ?? '')][(string) $f['id_']] = array((float) $f['price'], trim((string) ($f['value'] ?? '')));
		}
		$mine = static function ($r) use ($fid) { return !is_numeric($r['form_id'] ?? null) || (int) $r['form_id'] < 1 || (int) $r['form_id'] === $fid; };
		$rows = array_values(array_filter($rows, 'is_array'));
		foreach ($rows as $i => $r) {
			$t = is_scalar($r['id_'] ?? null) ? $type[(string) $r['id_']] ?? '' : '';
			if (preg_match('/^(prcfld|pay(Radio|Checkbox|Select|Multiselect))$/', $t)) $rows[$i]['type'] = $t; // the add-ons read the price by the type of the row
			// A choice nobody made.
			if (strpos($t, 'pay') === 0 && empty($r['ids']) && trim($str($r['value'] ?? '')) === '' && !isset($price[(string) $r['id_']][$str($r['id_ob'] ?? '')])) unset($rows[$i]);
		}
		// Fields that not every visitor sees: a page from a cache may be without them.
		$seen = $form;
		if (class_exists('\\Emsfb\\Layout') && \Emsfb\Layout::has_vis($form)) foreach (array(false, true) as $public) $seen = \Emsfb\Layout::filter_submission($seen, array(), null, $public)[0];
		if (class_exists('\\Emsfb\\Look_Up')) { // Auto-Populate: a closed price is what the server's own look-up says
			list($seen, $rows, $again) = \Emsfb\Look_Up::settle($seen, $rows, $fid);
			if ($again) return array($rows, array('success' => false, 'code' => 'efb_look_up', 'm' => $this->look_up_wait_efb()));
		}
		// The page's address, for the rules and the values that read it.
		$url = is_string($request['url'] ?? null) ? $request['url'] : (string) wp_get_raw_referer();
		$query = array();
		parse_str(substr((string) (is_string($request['query'] ?? null) ? $request['query'] : wp_parse_url($url, PHP_URL_QUERY)), 0, 2000), $query);
		$this->efb_request_query_efb = $query;
		$env = static function ($e) use ($query) { return is_array($e) ? array('query' => $query) + $e : $e; };
		$own = $this->readonly_rows_efb($seen, $rows, $request);
		add_filter('efb_logic_environment', $env);
		$l = apply_filters('efb_logic_prepare_submission', array('is_conditional' => false), $seen, \efb_paid_state_rows(class_exists('\\Emsfb\\Calc') ? \Emsfb\Calc::logic_rows($seen, $own) : $own, $seen));
		$logic = empty($l['is_conditional']) ? array() : (array) ($l['logic_result'] ?? array());
		$ids = static function ($k) use ($logic) { return array_fill_keys(array_map('strval', array_filter((array) ($logic[$k] ?? array()), 'is_scalar')), true); };
		$skip = $ids('ignored_fields');
		$written = $ids('written_fields');
		foreach ($seen as $i => $f) {
			$id = is_array($f) && is_scalar($f['id_'] ?? null) ? (string) $f['id_'] : '';
			if ($i < 1 || $id === '') continue;
			foreach (array('enabled_fields' => array('disabled' => '0'), 'disabled_fields' => array('disabled' => '1'), 'optional_fields' => array('required' => '0'), 'required_fields' => array('required' => '1'), 'written_fields' => array('readonly' => '0')) as $k => $set) if (isset($ids($k)[$id])) $seen[$i] = $set + $seen[$i];
		}
		if ($skip && class_exists('\\Emsfb\\Layout')) list($seen, $skip) = \Emsfb\Layout::expand_hidden_sections($seen, $skip);
		if ($written) $own = $this->readonly_rows_efb($seen, $rows, $request); // one that a rule writes holds the rule's value
		$rows = $own;
		// What a look-up of an older Auto-Populate add-on put into a field is not known here: it stays as it was sent.
		$open = array_map('strval', array_keys($skip));
		if (!$this->pro_efb) $open = array_merge($open, array_map('strval', array_keys($type, 'prcfld', true))); // the page has a notice there, no price
		if (empty($seen[0]['_lk']) && \efbFunction::form_uses_autofill_efb($form[0] ?? array())) foreach ($rows as $r) if (($r['type'] ?? '') === 'prcfld' ? is_numeric($r['price'] ?? null) && $r['price'] > 0 : strpos($str($r['type'] ?? ''), 'pay') !== 0 && $str($r['value'] ?? '') !== '') $open[] = $str($r['id_'] ?? '');
		// As the add-ons add it up; never an error.
		$sum = static function ($list) use ($form, $price, $mine, $str) {
			$list = array_values(array_filter($list, $mine));
			list($list) = \Emsfb\Builder_Api::apply_server_prices($list, $form);
			$n = 0.0;
			foreach ($list as $r) {
				$o = is_scalar($r['id_'] ?? null) ? $price[(string) $r['id_']] ?? array() : array();
				if (($r['type'] ?? '') === 'prcfld') $n += is_numeric($r['price'] ?? null) ? max(0, (float) $r['price']) : 0;
				elseif (($r['type'] ?? '') === 'payMultiselect') {
					$pick = array_filter(explode(',', $str($r['ids'] ?? '')), 'strlen');
					$text = array_map('trim', explode('@efb!', $str($r['value'] ?? '')));
					foreach ($o as $id => $x) if ($pick ? in_array((string) $id, $pick, true) : in_array($x[1], $text, true)) $n += $x[0];
				} elseif (is_scalar($r['id_ob'] ?? null)) $n += $o[(string) $r['id_ob']][0] ?? 0;
			}
			$c = Pricing::computed_items($form, $list);
			return $n + array_sum(array_column($c['items'] ?? array(), 'value'));
		};
		$rows = $this->closed_rows_efb($seen, $rows, $request, $open, $logic, $sum);
		remove_filter('efb_logic_environment', $env);
		// A calculation that is a price, when the request has none: its result.
		foreach (Pricing::computed_items($form, array_values(array_filter($rows, $mine)))['items'] ?? array() as $c) {
			if (!in_array($c['id'], array_map(static function ($r) { return is_scalar($r['id_'] ?? null) ? (string) $r['id_'] : ''; }, $rows), true)) $rows[] = array('id_' => $c['id'], 'id_ob' => $c['id'] . '_', 'name' => $c['label'], 'type' => 'calc', 'value' => $c['value'], 'price' => $c['value'], 'amount' => '0', 'session' => '', 'form_id' => (string) $fid);
		}
		return array($rows, $this->legacy_price_missing_efb($seen, array_values(array_filter($rows, $mine)), $skip + $written, !empty($logic)));
	}

	/** The first required answer the price needs that is not there, on a step up to the one with the payment, as the answer for the visitor; else null. */
	private function legacy_price_missing_efb($form, $rows, $skip, $rules) {
		$on = static function ($f, $k) { return in_array($f[$k] ?? '', array(true, 1, '1', 'true'), true); };
		$used = '';
		$last = 0;
		foreach ($form as $f) {
			if (($f['type'] ?? '') === 'calc' && $on($f, 'calc_as_price')) $used .= $f['formula'] ?? '';
			// ... and what a rule reads that writes a price field: left out, that rule would not apply.
			if (($f['type'] ?? '') === 'prcfld' && is_scalar($f['id_'] ?? null)) foreach ((array) ($form[0]['logic_rules'] ?? array()) as $r) if (preg_match('/"target":"' . preg_quote((string) $f['id_'], '/') . '"/', $r = (string) wp_json_encode($r))) $used .= $r;
			if (preg_match('/^(stripe|paypal|persiapay|zarinpal)$/i', $f['type'] ?? '')) $last = max($last, (int) ($f['step'] ?? 0));
		}
		$ask = array($form[0] ?? array());
		foreach ($form as $i => $f) {
			$id = $i > 0 && is_scalar($f['id_'] ?? null) ? (string) $f['id_'] : '';
			$is = preg_match('/^(prcfld|pay(Radio|Checkbox|Select|Multiselect))$/', $f['type'] ?? '');
			if ($id === '' || isset($skip[$id]) || !$on($f, 'required') || $on($f, 'disabled') || (!$rules && $on($f, 'hidden')) || !empty($f['group']) || ($f['type'] === 'prcfld' && !$this->pro_efb) || ($last && (int) ($f['step'] ?? 0) > $last)
				|| (!$is && !preg_match('/(\{(field:)?|"(field_id|value)":")' . preg_quote($id, '/') . '[.}"]/', $used))) continue;
			$ask[] = array('type' => $f['type'] === 'prcfld' ? 'number' : $f['type']) + $f;
		}
		foreach ($rows as $i => $r) if (($r['type'] ?? '') === 'prcfld' && ($r['value'] ?? '') === '') $rows[$i]['value'] = $r['price'] ?? '';
		$no = $this->validate_required_fields_present_efb($ask, $rows, (bool) $this->pro_efb);
		if (!empty($no['valid'])) return null;
		$m = null;
		foreach ($ask as $f) if (class_exists('\\Emsfb\\Field_Rules') && ($f['id_'] ?? '') === $no['missing_field']) $m = \Emsfb\Field_Rules::required_msg($f);
		$name = trim(wp_strip_all_tags((string) $no['missing_name']));
		return array('success' => false, 'code' => 'pay_field_missing', 'field_id' => (string) $no['missing_field'],
			'm' => $m !== null ? $m : esc_html($name) . ($name === '' ? '' : (preg_match('/[?!.:؟]$/u', $name) ? ' ' : ': ')) . esc_html($this->lanText['enterTheValueThisField'] ?? 'This field is required.'));
	}

	/* The REST callbacks an add-on from before SPLIT registers on core's class: answered with pay_addon_update. */
	public function pay_stripe_sub_Emsfb_api($r = null) { $this->legacy_route_update_efb('AdnSPF', __FUNCTION__); }
	public function pay_stripe_confirm_Emsfb_api($r = null) { $this->legacy_route_update_efb('AdnSPF', __FUNCTION__); }
	public function get_stripe_public_key_Emsfb_api($r = null) { $this->legacy_route_update_efb('AdnSPF', __FUNCTION__); }
	public function pay_paypal_sub_Emsfb_api($r = null) { $this->legacy_route_update_efb('AdnPAP', __FUNCTION__); }
	public function pay_paypal_capture_Emsfb_api($r = null) { $this->legacy_route_update_efb('AdnPAP', __FUNCTION__); }
	public function pay_paypal_subscription_activate_Emsfb_api($r = null) { $this->legacy_route_update_efb('AdnPAP', __FUNCTION__); }
	public function pay_persia_sub_Emsfb_api($r = null) { $this->legacy_route_update_efb('AdnPPF', __FUNCTION__); }

	private function legacy_route_update_efb($code, $fn) {
		self::legacy_shim_notice_efb($fn, 'its own REST routes');
		// For the visitor; the owner reads "Update ..." in the builder, on the Add-ons page and in place of the field.
		wp_send_json_success(array('success' => false, 'code' => 'pay_addon_update', 'addon' => $code, 'm' => esc_html__('Online payment for this form is not available right now. Please try again later or contact the site.', 'easy-form-builder')), 200);
	}

	public static function legacy_shim_notice_efb($fn, $instead) {
		if (function_exists('_doing_it_wrong')) {
			_doing_it_wrong('Emsfb\_Public::' . esc_html($fn), esc_html(sprintf('Part of the deprecated legacy_gateway contract, removed in the next major version of Easy Form Builder: the add-on uses %s. Update the add-on.', $instead)), '4.4.0');
		}
	}
}
