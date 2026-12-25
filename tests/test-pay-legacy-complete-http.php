<?php
/**
 * The final submit of the older Stripe / PayPal / Persia Pay fields on a real WordPress (the e2e site): an entry waiting
 * for its payment is completed only by the gateway it was started with, as its own saved rows say, never by what the
 * request names; and it is completed once.
 *
 *  Z  Persia Pay: the bill waits until ZarinPal (stand-in) confirms the visitor's own authority, whatever gateway the
 *     request names (or none); then the entry holds the answers and the payment, once;
 *  S  Stripe: not paid = waits, whatever the request names; paid = completed, also when a cached page names nothing;
 *  F  a payment of another form is not completed through this one;
 *  P  an entry of a payment-framework gateway is completed by its own provider check only;
 *  L  Conditional Logic's "is paid": the saved order says it, not the request's rows (an answer shown once it is paid, a
 *     confirmation text);
 *  C  two waiting orders that carry one code (codes stored before they were checked): each is completed on its own, the
 *     answer and the mail name the code as it is stored, and each form's page reads its own entry with it;
 *  D  starting a payment follows the form's own rules, on each of the three routes: a draft and a members-only form take
 *     nothing from a guest; a page opened before the draft and a signed-in member go on; the amount of a draft is not
 *     quoted, whatever the request names.
 *
 * Run (under the e2e lock): source the e2e env; php tests/test-pay-legacy-complete-http.php
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
require __DIR__ . '/payout-mixed-lib.php';
$H = new EfbF11Http();
$H->fill = 4;
if ($why = $H->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$M = new EfbPayoutMixed($H);
if ($why = $M->unavailable()) { echo "[SKIP] {$why}\nRESULTS: 0 passed, 0 failed\n"; exit(0); }

// ZarinPal's v4 API for the older field (the add-on's own curl calls): an authority is paid when the test says so.
$H->temp_mu('efb-e2e-zp-legacy.php', <<<'PHP'
<?php
/* Local test site only: a stand-in for ZarinPal's request.json / verify.json, used by the older Persia Pay field.
 * In an eval: temp_mu() puts its own lines first, and a namespace must open its file. */
eval( <<<'ZP'
namespace Emsfb;
if ( ! function_exists( 'Emsfb\\curl_init' ) ) {
	function efb_zp_legacy( $s = null ) { if ( null !== $s ) update_option( 'efb_e2e_payout_zp', $s, false ); return get_option( 'efb_e2e_payout_zp', array() ); }
	function curl_init( $u = null ) { return (object) array( 'u' => (string) $u, 'b' => '' ); }
	function curl_setopt( $c, $o, $v ) { if ( \CURLOPT_POSTFIELDS === $o ) $c->b = (string) $v; return true; }
	function curl_error( $c ) { return ''; }
	function curl_close( $c ) {}
	function curl_exec( $c ) {
		$s = (array) efb_zp_legacy(); $b = (array) json_decode( $c->b, true );
		if ( strpos( $c->u, 'request.json' ) ) {
			$a = 'A' . str_pad( (string) wp_rand( 1, 999999999 ), 35, '0', STR_PAD_LEFT );
			$s[ $a ] = array( 'amount' => (int) $b['amount'], 'paid' => 0 );
			$s['last'] = $a;
			efb_zp_legacy( $s );
			return wp_json_encode( array( 'data' => array( 'code' => 100, 'message' => 'Success', 'authority' => $a ), 'errors' => array() ) );
		}
		$a = isset( $s[ $b['authority'] ?? '' ] ) && is_array( $s[ $b['authority'] ] ) ? $s[ $b['authority'] ] : null;
		if ( ! $a || ! $a['paid'] || $a['amount'] !== (int) $b['amount'] ) return wp_json_encode( array( 'data' => array(), 'errors' => array( 'code' => $a && $a['paid'] ? -50 : -51, 'message' => 'Session is not valid, session is not active paid try.' ) ) );
		return wp_json_encode( array( 'data' => array( 'code' => 100, 'message' => 'Paid', 'card_pan' => '603799******5292', 'ref_id' => 35234721 ), 'errors' => array() ) );
	}
	add_action( 'rest_api_init', function () {
		register_rest_route( 'efb-e2e/v1', 'zp-legacy', array( 'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function ( $r ) {
			if ( $r['of'] ) $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->prefix . 'emsfb_msg_', array( 'track' => (string) $r['code'] ), array( 'track' => (string) $r['of'] ) ); // two entries, one code
			$s = (array) efb_zp_legacy();
			$a = isset( $s['last'] ) ? $s['last'] : '';
			if ( $a !== '' && $r['pay'] ) { $s[ $a ]['paid'] = 1; efb_zp_legacy( $s ); }
			return array( 'authority' => $a );
		} ) );
	} );
}
ZP
);
PHP
);

// Without the stand-in the add-on would ask ZarinPal itself: stop here.
$zp = json_decode($H->http('POST', '/wp-json/efb-e2e/v1/zp-legacy', array('pay' => 0))['body'], true);
if (!is_array($zp) || !array_key_exists('authority', $zp)) { echo "[FAIL] the ZarinPal stand-in does not answer: nothing was run\nRESULTS: 0 passed, 1 failed\n"; exit(1); }

$H->ctl('plan', '3');
$M->ctl('mu');
foreach (array('AdnSPF', 'AdnPAP', 'AdnPPF', 'AdnSMF') as $code) $H->ctl('addon-flag', $code, '1');
$M->setup('new');
$M->ctl('fake', '1');
$M->ctl('keys', 'old');
$H->ctl('pay-mock', '1');
$H->ctl('pay-keys');
$H->ctl('mails', 'clear');
$A = new EfbF11Http();
$A->login(getenv('EFB_E2E_USER') ?: 'admin', getenv('EFB_E2E_PASS') ?: 'admin-pass-123');
$A->http('GET', '/wp-admin/admin.php?page=Emsfb', null, array(), false); // the add-ons move their keys on an admin request

$S = $M->ctl('legacy-form', 'stripe', 'PAY-OUT complete S');
$Z = $M->ctl('legacy-form', 'persiaPay', 'PAY-OUT complete Z');
$P = $H->ctl('pay-form', 'fixed', 'PAY-OUT complete P');
$rows = function ($F, $price) { return array(array('id_' => $F['email'], 'name' => 'Email', 'type' => 'email', 'value' => 'payer@example.test'), array('id_' => $F['radio'], 'id_ob' => $F['o1'], 'name' => 'Ticket', 'type' => 'payRadio', 'value' => 'Adult', 'price' => $price)); };
$start = function ($F, $price, $route) use ($H, $rows) {
	$H->fresh_jar();
	return EfbF11Http::answer($H->submit($F['form_id'], $rows($F, $price), array('type' => 'payment', 'name' => 'PAY-OUT complete'), null, $route));
};
$finish = function ($F, $price, $payid, array $extra) use ($H, $rows) {
	$H->fresh_jar();
	return EfbF11Http::answer($H->submit($F['form_id'], $rows($F, $price), array_merge(array('type' => 'payment', 'payid' => $payid, 'name' => 'PAY-OUT complete'), $extra)));
};
$entry = function ($F, $track) use ($H) { foreach ((array) $H->ctl('entries', (string) $F['form_id']) as $e) if ($e['track'] === $track) return $e; return array('read_' => '', 'content' => array()); };
$state = function ($F, $track, $r) use ($entry) { return array(!empty($r['success']), (string) $entry($F, $track)['read_']); };
$kinds = function ($e) { $o = array(); foreach ((array) $e['content'] as $r) if (is_array($r) && isset($r['type'])) $o[] = $r['type']; sort($o); return $o; };
$waits = array(false, '2');

/* ---------------------------------------------------------------- Z */
$add = $start($Z, '250000', 'forms/payment/persia/add');
$zt = (string) ($add['id'] ?? '');
$zp = json_decode($H->http('POST', '/wp-json/efb-e2e/v1/zp-legacy', array('pay' => 0))['body'], true);
t('Z the bill is started: a waiting entry', array(!empty($add['success']), strlen($zt) > 6, (string) $entry($Z, $zt)['read_'], strlen($zp['authority'] ?? '')), array(true, true, '2', 36));
foreach (array('stripe', 'paypal', 'zarinPal', 'efbmock', '', null) as $g) {
	$x = $g === null ? array() : array('payment' => $g);
	t('Z not paid, the request names ' . var_export($g, true) . ': the entry waits', $state($Z, $zt, $finish($Z, '250000', $zt, $x)), $waits);
}
t('Z not paid, the request names Persia Pay with its authority: the entry waits', $state($Z, $zt, $finish($Z, '250000', $zt, array('payment' => 'persiaPay', 'auth' => $zp['authority']))), $waits);
t('Z no notification was sent for it', count(array_filter((array) $H->ctl('mails'), function ($m) use ($zt) { return strpos(json_encode($m), $zt) !== false; })), 0);
$H->http('POST', '/wp-json/efb-e2e/v1/zp-legacy', array('pay' => 1));
$r = $finish($Z, '250000', $zt, array('payment' => 'persiaPay', 'auth' => $zp['authority']));
$e = $entry($Z, $zt);
$prow = array_values(array_filter((array) $e['content'], function ($x) { return is_array($x) && ($x['type'] ?? '') === 'payment'; }));
t('Z paid at ZarinPal: completed, the confirmation code back', array(!empty($r['success']), $r['track'] ?? '', (string) $e['read_']), array(true, $zt, '0'));
t('Z the entry holds the answer, the chosen price and one Persia Pay payment', array(in_array('email', $kinds($e), true), in_array('option_payment', $kinds($e), true), count($prow), $prow[0]['paymentGateway'] ?? '', $prow[0]['paymentIntent'] ?? ''), array(true, true, 1, 'persiaPay', $zp['authority']));
$r = $finish($Z, '250000', $zt, array('payment' => 'persiaPay', 'auth' => $zp['authority']));
t('Z the same payment is not used a second time', array(!empty($r['success']), $entry($Z, $zt)['raw'] ?? '-'), array(false, $e['raw'] ?? ''));

/* ---------------------------------------------------------------- S */
$M->ctl('mode', 'requires_payment_method');
$add = $start($S, '25', 'forms/payment/stripe/card/add');
$st = (string) ($add['id'] ?? '');
t('S the order is started: a waiting entry', array(!empty($add['success']), (string) $entry($S, $st)['read_']), array(true, '2'));
foreach (array('stripe', 'persiaPay', 'paypal') as $g) t("S not paid, the request names {$g}: the entry waits", $state($S, $st, $finish($S, '25', $st, array('payment' => $g))), $waits);

/* ---------------------------------------------------------------- F */
$M->ctl('mode', 'succeeded');
$r = $finish($Z, '250000', $st, array('payment' => 'stripe'));
t('F a paid order is not completed through another form', $state($S, $st, $r), $waits);
t('F the visitor reads what to do (no open payment for this form)', (bool) preg_match('/open payment|\x{067E}\x{0631}\x{062F}\x{0627}\x{062E}\x{062A} \x{062F}\x{0631} \x{0627}\x{0646}\x{062A}\x{0638}\x{0627}\x{0631}/u', (string) ($r['m'] ?? '')), true); // English, or Persian for an account in fa_IR

$r = $finish($S, '25', $st, array()); // an older cached page names no gateway
$e = $entry($S, $st);
t('S paid: completed, the confirmation code back', array(!empty($r['success']), $r['track'] ?? '', (string) $e['read_'], in_array('email', $kinds($e), true)), array(true, $st, '0', true));
t('S the owner and the visitor are told about the paid entry', count(array_filter((array) $H->ctl('mails'), function ($m) use ($st) { return strpos(json_encode($m), $st) !== false; })) >= 1, true);

/* ---------------------------------------------------------------- P */
$H->fresh_jar();
$prep = $H->prepare($P['form_id']);
$pr = isset($P['radio'], $P['o1']) ? $rows($P, '25') : array(array('id_' => $P['email'], 'name' => 'Email', 'type' => 'email', 'value' => 'payer@example.test'));
$c = EfbF11Http::answer($H->submit($P['form_id'], $pr, array('type' => 'payment', 'pay' => array('field_id' => $P['pf'] ?? ($P['pay'] ?? ''), 'attempt_key' => EfbF11Http::uuid(), 'method' => '', 'page_url' => $H->base . '/')), $prep, 'payments/create'));
$pe = (array) $H->ctl('entries', (string) $P['form_id']);
$pt = $pe ? (string) end($pe)['track'] : '';
t('P the framework payment is started: a waiting entry', array(!empty($c['success']), (string) $entry($P, $pt)['read_']), array(true, '2'));
foreach (array('stripe', 'persiaPay', 'efbmock') as $g) {
	$H->fresh_jar();
	$r = EfbF11Http::answer($H->submit($P['form_id'], $pr, array('type' => 'payment', 'payid' => $pt, 'payment' => $g, 'name' => 'PAY-OUT complete')));
	t("P the form submit does not complete it (the request names {$g})", $state($P, $pt, $r), $waits);
}

/* ---------------------------------------------------------------- C */
$C = $M->ctl('legacy-form', 'stripe', 'PAY-OUT complete C');
$H->ctl('f03-field', (string) $C['form_id'], $C['email'], 'unique=1');
$ct = (string) ($start($C, '25', 'forms/payment/stripe/card/add')['id'] ?? '');
$zo = (string) ($start($Z, '250000', 'forms/payment/persia/add')['id'] ?? '');
$zp = json_decode($H->http('POST', '/wp-json/efb-e2e/v1/zp-legacy', array('of' => $zo, 'code' => $ct))['body'], true);
$other = $entry($Z, $ct);
t('C two orders wait under one code', array((string) $entry($C, $ct)['read_'], (string) $other['read_']), array('2', '2'));
$H->ctl('mails', 'clear');
$r = $finish($C, '25', strtolower($ct), array()); // the database finds it in small letters too
$e = $entry($C, $ct);
t('C the paid one is completed, its code back', array(!empty($r['success']), $r['track'] ?? '', (string) $e['read_'], in_array('email', $kinds($e), true)), array(true, $ct, '0', true));
t('C no notification spells the code another way', strpos(json_encode($H->ctl('mails')), strtolower($ct)), false);
t('C the other one is as it was and still waits', array((string) $entry($Z, $ct)['read_'], $entry($Z, $ct)['raw'] ?? '-'), array('2', $other['raw'] ?? ''));
t('C the unique answer belongs to the completed entry', array_map('intval', array_column((array) ($H->ctl('f03-uniq', (string) $C['form_id'])['rows'] ?? array()), 'msg_id')), array((int) ($e['msg_id'] ?? 0)));
$H->http('POST', '/wp-json/efb-e2e/v1/zp-legacy', array('pay' => 1));
$r = $finish($Z, '250000', $ct, array('payment' => 'persiaPay', 'auth' => $zp['authority'] ?? ''));
t('C then the other one is completed too', array(!empty($r['success']), (string) $entry($Z, $ct)['read_'], in_array('email', $kinds($entry($Z, $ct)), true)), array(true, '0', true));
t('C ... and the first one keeps its answers', $entry($C, $ct)['raw'] ?? '-', $e['raw'] ?? '');
$read = function ($fid) use ($H, $ct) {
	$H->fresh_jar();
	$p = $H->prepare($fid)['json'];
	$g = EfbF11Http::answer($H->http('POST', '/wp-json/Emsfb/v1/forms/response/get', array('value' => $ct, 'name' => '', 'sid' => $p['sid'], 'id' => 0), array('X-WP-Nonce' => $p['nonce'], 'sid' => $p['sid'])));
	return empty($g['success']) ? $g : array((int) $g['id'], (int) ($g['value']['msg_id'] ?? 0));
};
$ids = array((int) $entry($C, $ct)['msg_id'], (int) $entry($Z, $ct)['msg_id']);
t('C each form\'s page reads its own entry; another form\'s page reads the first one', array($read($C['form_id']), $read($Z['form_id']), $read($S['form_id'])), array(array($ids[0], $ids[0]), array($ids[1], $ids[1]), array(min($ids), min($ids))));

/* ---------------------------------------------------------------- L */
$cond = function ($id, $cmp) { return array('type' => 'group', 'operator' => 'AND', 'items' => array(array('type' => 'condition', 'source' => 'field', 'field_id' => $id, 'compare' => $cmp, 'value' => ''))); };
$L = $M->ctl('legacy-form', 'stripe', 'PAY-OUT complete L');
$H->ctl('f14-form-key', (string) $L['form_id'], 'logic_rules', json_encode(array(array('id' => 'l1', 'name' => 'e-mail once paid', 'scope' => 'field', 'enabled' => true, 'priority' => 10, 'conditions' => $cond($L['radio'], 'is_paid'), 'actions' => array(array('type' => 'show_field', 'target' => $L['email']))))));
$paidrow = array('id_' => 'payment', 'type' => 'payment', 'name' => 'Payment', 'amount' => 0, 'value' => '25', 'status' => 'paid', 'payment_status' => 'paid', 'paymentIntent' => 'pi_1', 'paymentAmount' => 25, 'paymentGateway' => 'stripe');
$lt = (string) ($start($L, '25', 'forms/payment/stripe/card/add')['id'] ?? '');
$r = $finish($L, '25', $lt, array('payment' => 'stripe'));
$e = $entry($L, $lt);
t('L paid: the answer a rule shows once it is paid is stored with the entry', array(!empty($r['success']), (string) $e['read_'], in_array('email', $kinds($e), true)), array(true, '0', true));
$N = $H->ctl('f03-form', 'PAY-OUT complete N', json_encode(array(array('key' => 'nm', 'type' => 'text', 'name' => 'Name'))));
$H->ctl('f14-form-key', (string) $N['form_id'], 'confirmation_rules', json_encode(array(array('id' => 'c1', 'name' => 'paid', 'enabled' => true, 'priority' => 10, 'conditions' => $cond($N['ids']['nm'], 'is_paid'), 'action' => 'message', 'message' => 'Paid, thank you', 'url' => ''),
	array('id' => 'c2', 'name' => 'not paid', 'enabled' => true, 'priority' => 20, 'conditions' => $cond($N['ids']['nm'], 'is_not_paid'), 'action' => 'message', 'message' => 'Thank you', 'url' => ''))));
$said = array();
foreach (array(array(), array($paidrow), array(array('status' => 'paid', 'paymentIntent' => 'pi_1'))) as $i => $x) {
	$H->fresh_jar();
	$own = array('id_' => $N['ids']['nm'], 'name' => 'Name', 'type' => 'text', 'value' => 'Ann ' . $i);
	$r = EfbF11Http::answer($H->submit($N['form_id'], isset($x[0]['id_']) ? array($own, $x[0]) : array($own + ($x[0] ?? array())), array('type' => 'form', 'name' => 'PAY-OUT complete')));
	$said[] = array(!empty($r['success']), $r['conditional_message'] ?? '');
}
t('L without an order nothing is paid, whatever the rows say: sent, with the text for it', $said, array_fill(0, 3, array(true, 'Thank you')));

/* ---------------------------------------------------------------- D */
$M->ctl('gw-fake', '1');
$dl = array(); // the forms of this part
$draft = function ($fid, $st) use ($H) { shell_exec(implode(' ', array_map('escapeshellarg', array_merge(preg_split('/\s+/', trim($H->wpcli)), array('eval-file', __DIR__ . '/e2e-wp/ctl-ai.php', 'status', (string) $fid, $st, '--path=' . $H->site, '--allow-root')))) . ' 2>/dev/null'); };
$plain = array('runtime_token' => '', 'request_id' => '');
$U = $H->ctl('user', 'efb_pay_member', 'subscriber');
foreach (array('stripe' => array('stripe/card/add', '25'), 'paypal' => array('paypal/card/add', '25'), 'persiaPay' => array('persia/add', '250000')) as $gw => $g) {
	$go = function ($F, array $x, $prep) use ($H, $rows, $g) { return EfbF11Http::answer($H->submit($F['form_id'], $rows($F, $g[1]), $x + array('type' => 'payment', 'name' => 'PAY-OUT complete', 'paymentType' => 'charge', 'amount' => $g[1]), $prep, 'forms/payment/' . $g[0])); };
	$n = function ($F) use ($H) { return count((array) $H->ctl('entries', (string) $F['form_id'])); };
	$F = $M->ctl('legacy-form', $gw, "PAY-OUT complete D {$gw}");
	$V = $M->ctl('legacy-form', $gw, "PAY-OUT complete M {$gw}", 'stateForm=1');
	array_push($dl, $F['form_id'], $V['form_id']);
	$H->fresh_jar();
	$open = $H->prepare($F['form_id']);
	$draft($F['form_id'], 'draft');
	$r = $go($F, $plain, $H->prepare(0));
	t("D {$gw}, a draft: no payment for a visitor, \"not found\"", array(!empty($r['success']), $n($F), stripos((string) ($r['m'] ?? ''), 'not found') !== false), array(false, 0, true));
	$r = $go($F, array(), $open);
	t("D {$gw}, a page opened before the draft goes on", array(!empty($r['success']), $n($F)), array(true, 1));
	$draft($F['form_id'], 'published');
	$H->fresh_jar();
	$r = $go($V, $plain, $H->prepare(0));
	t("D {$gw}, a members-only form: a guest reads to log in", array(!empty($r['success']), $n($V), (bool) preg_match('/log in/i', (string) ($r['m'] ?? ''))), array(false, 0, true));
	$H->login($U['login'], $U['password']);
	$r = $go($V, array(), null);
	t("D {$gw}, ... a member pays", array(!empty($r['success']), $n($V)), array(true, 1));
	$H->fresh_jar();
}
$quote = function (array $x, $prep) use ($H, $P, $pr) { return EfbF11Http::answer($H->submit($P['form_id'], $pr, $x + array('type' => 'payment', 'pay' => array('field_id' => $P['pf'] ?? ($P['pay'] ?? ''))), $prep, 'payments/quote')); };
$H->fresh_jar();
$open = $H->prepare($P['form_id']);
$q = array(!empty($quote($plain, $H->prepare(0))['success']));
$draft($P['form_id'], 'draft');
foreach (array($plain, $plain + array('payid' => 'ABCDEFGHIJ')) as $x) $q[] = !empty($quote($x, $H->prepare(0))['success']);
$q[] = !empty($quote(array(), $open)['success']);
$draft($P['form_id'], 'published');
t('D the amount: a published form\'s, not a draft\'s, except on a page opened before', $q, array(true, false, false, true));

$M->restore();
$M->ctl('form-delete', ...array_merge($dl, array($S['form_id'], $Z['form_id'], $P['form_id'], $C['form_id'], $L['form_id'], $N['form_id'])));
$M->ctl('gw-fake', '0');
$M->ctl('fake', '0');
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
