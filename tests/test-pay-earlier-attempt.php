<?php
/**
 * One form fill, one payment: before another attempt starts ("Try again", a new QR code, the form sent again) the
 * provider is asked what became of the earlier one.
 *  1 it was paid, or its money is under way: that result comes back, no new attempt;
 *  2 open and closed by the provider: a new attempt; open and it cannot be closed, or no answer: "wait", and only
 *    the visitor's second, deliberate step (sure) starts another one, the old one stays open and is still taken;
 *  3 payments/retry {close: 1}: "I have not paid, start again" without starting a payment yet;
 *  4 the form sent again (payments/create with pay.prev);
 *  5 back through the provider's cancel link: "left before paying" only when the provider has just said so;
 *  6 a return to an attempt that was closed here asks the provider too; an entry paid by another attempt says paid;
 *  7 a payment of another amount never reads "not charged";
 *  9 "Try again" in two tabs at once: the attempt being opened at the provider is waited for, never closed or lost;
 * 10 the page holds a failed attempt while a newer one is open: the answer names that one, and the way on;
 * 11 the entry and its mails are complete before another open attempt is closed at the provider;
 * 12 of several starts at the same moment one goes on: while the provider is asked, at a provider that cannot close an
 *    order, with several processes at once; a start whose request died holds nobody longer than two minutes, and one
 *    that wakes after that starts nothing beside the newer one, whose lock stays; a deadlock is not shown or logged;
 * 13 "sure" is about the attempt the visitor pressed on (and older ones), never about a newer one;
 * 14 an attempt that is being prepared: "please wait a moment" until it is open;
 * 15 the test gateway's own page takes no payment for an order that was closed;
 * 16 the answer of payments/create was lost and the visitor corrects something: the same key with other answers (e-mail,
 *    choice, amount, method, code) closes the first order and starts one for what he sent last; the same answers again
 *    get the first order; a first order that is paid is told, never paid twice.
 *
 * Run: php tests/test-pay-earlier-attempt.php
 */
define('ABSPATH', __DIR__ . '/');
$passed = 0; $failed = 0;
require __DIR__ . '/f11-test-db.php';
require_once __DIR__ . '/../includes/class-Emsfb-privacy.php';
require_once __DIR__ . '/../includes/class-Emsfb-rate-limit.php';
require_once __DIR__ . '/../includes/class-Emsfb-drafts.php';
$db = efb_pay_env();
if (isset($argv[1])) {
	// One of several processes: "Try again" at a moment they share. argv: database, uid, start, attempt key, provider's orders, seconds its clock is ahead
	$GLOBALS['wpdb'] = new EfbF11TestDb($argv[1]);
	Emsfb\Rate_Limit::reset_ready();
	Emsfb\Payments\Mock_Provider::save(json_decode(base64_decode($argv[5]), true));
	update_option('efb_mock_no_cancel', 1);
	update_option('emsfb_pmt_site_secret', str_repeat('ab', 32));
	$sig = Emsfb\Payments\Service::sign($argv[2], 'efbmock');
	if (!empty($argv[6])) Emsfb\Rate_Limit::$now = Emsfb\Payments\Store::$now = time() + (int) $argv[6];
	while (microtime(true) < (float) $argv[3]) usleep(200);
	$r = Emsfb\Payments\Service::retry(array('uid' => $argv[2], 'sig' => $sig, 'attempt_key' => $argv[4], 'sure' => 1));
	echo json_encode(array(!empty($r['success']), $r['code'] ?? '', $r['pay']['uid'] ?? ($r['ref']['uid'] ?? '')));
	exit(0);
}
use Emsfb\Payments\Service;
use Emsfb\Payments\Store;
use Emsfb\Payments\Mock_Provider;
$t = 'efb_pay_t';
$n = 0;
function ea_new($db) { $r = efb_pay_create($db); return Store::find_by_uid($r['pay']['uid']); }
function ea_key() { global $n; return sprintf('55555555-3333-4444-8555-%012d', ++$n); }
function ea_ref($p) { return array('uid' => $p['uid'], 'sig' => Service::sign($p['uid'], 'efbmock')); }
function ea_retry($p, $more = array()) { return Service::retry(ea_ref($p) + array('attempt_key' => ea_key()) + $more); }
function ea_post($body) { $GLOBALS['efb_transients'] = array(); $r = new WP_REST_Request('POST'); $r->set_body(json_encode($body)); return Service::handle_retry($r)->data['data']; }
function ea_close($p, $sure = 0) { return ea_post(ea_ref($p) + array('close' => 1, 'sure' => $sure)); }
function ea_return($p, $c = '') { $r = new WP_REST_Request('GET'); foreach (array('p' => $p['uid'], 's' => Service::sign($p['uid'], 'efbmock'), 'gateway' => 'efbmock') + ($c ? array('c' => '1') : array()) as $k => $v) $r->set_param($k, $v); $h = Service::handle_return($r); return is_array($h->headers) && isset($h->headers['Location']) ? $h->headers['Location'] : ''; }
function ea_status($p) { return Service::status_answer(Store::get($p['id']), 'status'); }
function ea_st($p) { return Store::get($p['id'])['status']; }
$down = function ($on) { update_option('efb_mock_provider_down', $on); };
$stuck = function ($on) { update_option('efb_mock_no_cancel', $on); };

/* ---- 1. paid or under way ---- */
$p = ea_new($db);
Service::refresh($p, 'status'); // the stored answer is fresh and says open
Mock_Provider::set_status($p['gateway_ref'], 'paid');
$r = ea_retry($p);
$t('1: paid in the meantime: Try again brings the result, no second payment', array(!empty($r['success']), $r['code'] ?? '', $r['state']['state'] ?? '', Store::count_by_msg($p['msg_id'])), array(false, 'pay_paid', 'paid', 1));
$t('1: ...the entry is complete', array(ea_st($p), !empty(Store::get($p['id'])['finalized_at'])), array('paid', true));
$r = ea_retry($p, array('sure' => 1));
$t('1: ...asked again, also with "sure": the same result', array($r['code'], $r['state']['state']), array('pay_paid', 'paid'));
foreach (array('processing', 'authorized') as $how) {
	$p = ea_new($db);
	Mock_Provider::set_status($p['gateway_ref'], $how);
	$r = ea_retry($p); $r2 = ea_retry($p, array('sure' => 1));
	$t("1: $how at the provider: wait, no way to start another one", array($r['code'], !empty($r['sure']), $r2['code'], !empty($r2['sure']), Store::count_by_msg($p['msg_id']), in_array(ea_st($p), array('pending', 'authorized'), true)), array('pay_wait', false, 'pay_wait', false, 1, true));
	$t("1: $how: the words never say \"not charged\"", array($r['m'] !== '', (bool) preg_match('/not (been )?charged|try again/i', $r['m'])), array(true, false));
}

/* ---- 2. open ---- */
$p = ea_new($db);
$r = ea_retry($p);
$t('2: open and closed by the provider: a new attempt at once', array($r['success'], ea_st($p), Mock_Provider::all()[$p['gateway_ref']]['status']), array(true, 'canceled', 'canceled'));
$stuck(1);
$p = ea_new($db);
$r = ea_retry($p);
$t('2: open and it cannot be closed: wait, the second step is offered, nothing changed', array($r['success'], $r['code'], $r['sure'], ea_st($p), Store::count_by_msg($p['msg_id'])), array(false, 'pay_wait', true, 'pending', 1));
$t('2: ...the words: do not pay again if you have paid', (bool) preg_match('/do not pay again/', $r['m']), true);
$r = ea_retry($p, array('sure' => 1));
$new = Store::find_by_uid($r['pay']['uid'] ?? '');
$t('2: the second step: a new attempt for the same entry; the old one is not called cancelled', array($r['success'], $new['msg_id'] ?? 0, ea_st($p)), array(true, $p['msg_id'], 'pending'));
Mock_Provider::set_status($p['gateway_ref'], 'paid');
$t('2: ...the old one is paid after all: its return takes it', array((bool) preg_match('/efb_pay=' . $p['uid'] . '/', ea_return($p)), ea_st($p), !empty(Store::get($p['id'])['finalized_at'])), array(true, 'paid', true));
$st = ea_status($new);
$t('2: ...and the page that waits for the newer one says paid', $st['state'], 'paid');
$r = ea_retry($new, array('sure' => 1));
$t('2: ...Try again there: the result, not "send the form again"', array($r['code'], $r['state']['state']), array('pay_paid', 'paid'));
$stuck(0);
$p = ea_new($db);
$down(1);
$r = ea_retry($p);
$t('2: the provider does not answer: wait, the second step is offered', array($r['code'], $r['sure'], ea_st($p)), array('pay_wait', true, 'pending'));
$r = ea_retry($p, array('sure' => 1));
$down(0);
$t('2: ...the second step lets the visitor go on (here the new attempt cannot start either); the old one stays open', array($r['code'] !== 'pay_wait', ea_st($p)), array(true, 'pending'));
$stuck(1);
$a = ea_new($db); $b = Store::find_by_uid(ea_retry($a, array('sure' => 1))['pay']['uid']);
Mock_Provider::set_status($a['gateway_ref'], 'paid');
$r = ea_retry($b, array('sure' => 1));
$t('2: every open attempt of the entry is asked, not only the last', array($r['code'], $r['state']['state'], ea_st($a)), array('pay_paid', 'paid', 'paid'));
$stuck(0);
$a = ea_new($db); $stuck(1); $b = Store::find_by_uid(ea_retry($a, array('sure' => 1))['pay']['uid']); $stuck(0);
Mock_Provider::set_status($b['gateway_ref'], 'paid'); Service::refresh($b, 'webhook');
$t('2: one is paid: the other open attempt of the entry is closed at the provider', array(ea_st($a), Mock_Provider::all()[$a['gateway_ref']]['status']), array('canceled', 'canceled'));

/* ---- 3. "I have not paid, start again" ---- */
$p = ea_new($db);
$r = ea_close($p);
$t('3: open: closed at the provider, no new attempt yet', array($r['success'], $r['closed'], $r['state']['state'], $r['state']['can_retry'], Store::count_by_msg($p['msg_id']), ea_st($p)), array(true, true, 'failed', true, 1, 'canceled'));
$t('3: ...then Try again works', ea_retry($p)['success'], true);
$p = ea_new($db); Service::refresh($p, 'status'); Mock_Provider::set_status($p['gateway_ref'], 'paid');
$r = ea_close($p);
$t('3: he had paid: the result', array($r['code'], $r['state']['state']), array('pay_paid', 'paid'));
$stuck(1);
$p = ea_new($db);
$r = ea_close($p); $r2 = ea_close($p, 1);
$t('3: cannot be closed: a second press; then the form is free and nobody says "not charged"', array($r['code'], $r['sure'], $r2['success'], $r2['closed'], $r2['state']['state'], ea_st($p)), array('pay_wait', true, true, false, 'pending', 'pending'));
$stuck(0);
$t('3: a wrong signature', ea_post(array('uid' => $p['uid'], 'sig' => str_repeat('0', 32), 'close' => 1))['code'], 'retry_unavailable');

/* ---- 4. the form sent again ---- */
$send = function ($p, $sure = 0) use ($db) {
	Service::$request_prev = ea_ref($p) + array('sure' => $sure); // Routes::pay_extras() takes it from the request
	$r = efb_pay_create($db, null, array('attempt_key' => ea_key(), 'form_id' => $p['form_id']));
	Service::$request_prev = null;
	return $r;
};
$p = ea_new($db); $entries = $db->count('wp_emsfb_msg_'); Service::refresh($p, 'status'); Mock_Provider::set_status($p['gateway_ref'], 'paid');
$r = $send($p);
$t('4: the earlier one was paid: its result, no entry and no payment is added', array($r['code'] ?? '', $r['state']['state'] ?? '', $db->count('wp_emsfb_msg_')), array('pay_paid', 'paid', $entries));
$stuck(1);
$p = ea_new($db); $entries = $db->count('wp_emsfb_msg_');
$r = $send($p); $r2 = $send($p, 1);
$t('4: still open: wait; with the second step the form is taken', array($r['code'] ?? '', $r['sure'] ?? null, $r2['success'], $db->count('wp_emsfb_msg_')), array('pay_wait', true, true, $entries + 1));
$stuck(0);
$p = ea_new($db);
$r = $send($p);
$t('4: open and closed by the provider: the form is taken', array($r['success'], ea_st($p)), array(true, 'canceled'));

/* ---- 5. the cancel link ---- */
$p = ea_new($db);
$t('5: the provider says open: "left before paying"', (bool) preg_match('/efb_pc=1/', ea_return($p, 1)), true);
$down(1);
$t('5: the provider cannot be asked: not', (bool) preg_match('/efb_pc=1/', ea_return($p, 1)), false);
$down(0);
Mock_Provider::set_status($p['gateway_ref'], 'processing');
$t('5: the money is under way: not', (bool) preg_match('/efb_pc=1/', ea_return($p, 1)), false);

/* ---- 6. an attempt that was closed here ---- */
$p = ea_new($db);
ea_close($p);
Mock_Provider::set_status($p['gateway_ref'], 'paid');
ea_return($p);
$t('6: a return to it asks the provider: paid', ea_st($p), 'paid');
$p = ea_new($db); ea_close($p);
$all = Mock_Provider::all(); $all[$p['gateway_ref']]['status'] = 'open'; Mock_Provider::save($all);
ea_return($p);
$t('6: ...open there: it stays closed here', ea_st($p), 'canceled');

/* ---- 7. another amount ---- */
$p = ea_new($db);
Mock_Provider::set_status($p['gateway_ref'], 'paid', '1.00');
Service::refresh($p, 'webhook');
$st = ea_status($p);
$t('7: the provider took another amount: not "not charged", no way to pay again', array((bool) preg_match('/not (been )?charged/i', $st['message']), (bool) preg_match('/do not pay again/i', $st['message']), $st['can_retry'], ea_retry($p)['code']), array(false, true, false, 'pay_wait'));

/* ---- 8. a subscription stays one ---- */
$db->query("UPDATE wp_emsfb_pmt_ SET kind = 'subscription' WHERE id = " . (int) ea_new($db)['id']);
$p = Store::get((int) $db->get_var('SELECT MAX(id) FROM wp_emsfb_pmt_'));
$q = json_decode($p['quote'], true);
$q['recurring'] = array('interval' => 'month', 'count' => 0, 'trial_days' => 0, 'setup_fee_minor' => 0, 'renewal_minor' => (int) $p['amount_minor'], 'coupon_mode' => 'first', 'label' => 'Monthly');
Store::update($p['id'], array('quote' => json_encode($q)));
$r = ea_retry($p);
$new = Store::find_by_uid($r['pay']['uid']);
$t('8: Try again on the first payment of a subscription starts the subscription, not one single payment', array($new['kind'], $new['gateway_sub_ref'] !== ''), array('subscription', true));

/* ---- 9. two tabs ---- */
// Runs $hook while the next order is being opened at the provider (another request of the same visitor).
$hook = null; $in = false;
add_filter('pre_http_request', function ($pre, $args, $url) use (&$hook, &$in) {
	if ($hook && !$in && ($args['method'] ?? '') === 'POST' && preg_match('#/v1/payments$#', $url)) { $in = true; $f = $hook; $hook = null; $f(); $in = false; }
	return $pre;
}, 1, 3);
$failed_one = function () use ($db) { $p = ea_new($db); Mock_Provider::set_status($p['gateway_ref'], 'failed'); Service::refresh($p, 'status'); return Store::get($p['id']); };
$order_of = function ($uid) { foreach (Mock_Provider::all() as $ref => $o) if (($o['metadata']['efb_uid'] ?? '') === $uid) return $ref; return ''; };
$p = $failed_one(); $b = $c = null;
$hook = function () use ($p, &$b, &$c) { $b = ea_retry($p); $c = ea_close($p, 1); };
$a = ea_retry($p);
$t('9: the first tab gets its payment page', array($a['success'], $a['pay']['status'] ?? ''), array(true, 'pending'));
$t('9: the second one waits, follows that payment, and has no "sure" yet', array($b['success'], $b['code'] ?? '', $b['sure'] ?? null, $b['busy'] ?? null, $b['ref'] ?? null, $b['state']['state'] ?? '', Store::count_by_msg($p['msg_id'])), array(false, 'pay_wait', false, false, array('uid' => $a['pay']['uid'], 'sig' => $a['pay']['sig']), 'pending', 2));
$t('9: ...also with "I have not paid, start again"', array($c['code'] ?? '', $c['sure'] ?? null), array('pay_wait', false));
$x = Store::find_by_uid($a['pay']['uid']);
$t('9: the provider\'s reference is stored', $x['gateway_ref'], $order_of($x['uid']));
Mock_Provider::set_status($order_of($x['uid']), 'paid');
ea_return($x);
$t('9: paid there: paid here, the entry is complete', array(ea_st($x), !empty(Store::get($x['id'])['finalized_at'])), array('paid', true));
// The attempt was ended here before the provider answered (a very slow one).
$p = $failed_one();
$hook = function () use ($p) { $x = Store::of_msg($p['msg_id']); $x = end($x); Store::transition($x['id'], 'pending'); Store::transition($x['id'], 'canceled'); };
$a = ea_retry($p); $x = Store::of_msg($p['msg_id']); $x = end($x); $ref = $order_of($x['uid']);
$t('9: ended here meanwhile: nobody is sent to the provider, the order is known and closed there', array($a['success'], isset($a['pay']), $x['gateway_ref'], Mock_Provider::all()[$ref]['status']), array(false, false, $ref, 'canceled'));
Mock_Provider::set_status($ref, 'paid'); ea_return($x);
$t('9: ...money that comes in all the same is taken', ea_st($x), 'paid');
// The earlier one is paid while the next one is being opened.
$stuck(1); $p = ea_new($db);
$hook = function () use ($p) { Mock_Provider::set_status($p['gateway_ref'], 'paid'); Service::refresh($p, 'webhook'); };
$a = ea_retry($p, array('sure' => 1));
$stuck(0);
$t('9: the earlier one is paid meanwhile: its result, no other payment page', array($a['success'], $a['code'] ?? '', $a['state']['state'] ?? ''), array(false, 'pay_paid', 'paid'));
// A request that ended before it knew the reference.
$p = $failed_one();
$x = Store::insert(array_merge(array_intersect_key($p, array_flip(array('form_id', 'field_id', 'msg_id', 'track', 'gateway', 'mode', 'amount_minor', 'currency', 'kind', 'quote', 'return_to', 'locale'))), array('attempt_key' => ea_key())));
$t('9: an attempt without a reference: a new one waits', ea_retry($p)['code'] ?? '', 'pay_wait');
$db->query("UPDATE wp_emsfb_pmt_ SET created_at = '" . Store::now(-200) . "' WHERE id = " . (int) $x['id']);
$t('9: ...minutes later nothing will come of it: the visitor goes on', array(ea_retry($p)['success'], ea_st($x)), array(true, 'canceled'));

/* ---- 10. the page holds a failed attempt, a newer one is open ---- */
$stuck(1);
$p = $failed_one(); $lost = Store::find_by_uid(ea_retry($p)['pay']['uid']); // its answer never reached the page
$r = ea_retry($p);
$t('10: the answer is about the open one, with the second step', array($r['code'], $r['sure'], $r['ref']['uid'] ?? '', $r['state']['state']), array('pay_wait', true, $lost['uid'], 'pending'));
$t('10: ...no "not charged"', (bool) preg_match('/not (been )?charged/i', $r['m'] . $r['state']['message']), false);
$again = $r['ref'] ?? ea_ref($p);
$t('10: ...the second step goes on', array(ea_post($again + array('close' => 1, 'sure' => 1))['success'], Service::retry($again + array('attempt_key' => ea_key(), 'sure' => 1))['success']), array(true, true));
$p = $failed_one(); $lost = Store::find_by_uid(ea_retry($p)['pay']['uid']);
Mock_Provider::set_status($lost['gateway_ref'], 'processing');
$r = ea_retry($p, array('sure' => 1));
$t('10: the newer one is under way: its state, no second step', array($r['code'], $r['sure'], $r['busy'] ?? null, $r['ref']['uid'] ?? '', $r['state']['state'], $r['state']['can_retry']), array('pay_wait', false, true, $lost['uid'], 'pending', false));

/* ---- 11. the entry first ---- */
$a = ea_new($db); $b = Store::find_by_uid(ea_retry($a, array('sure' => 1))['pay']['uid']); $stuck(0);
Mock_Provider::set_status($b['gateway_ref'], 'paid');
$seen = null;
add_action('efb_payment_status_changed', function ($p, $from, $to) use (&$seen, $a, $db) { if ((int) $p['id'] === (int) $a['id'] && $to === 'canceled') $seen = $db->get_var('SELECT read_ FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $a['msg_id']); }, 10, 3);
$at = array();
add_action('efb_payment_paid', function () use (&$at, $a) { $at[] = ea_st($a); });
Service::refresh($b, 'webhook');
$t('11: the other open attempt is closed once the entry is complete and its actions ran', array($at, (string) $seen, ea_st($a)), array(array('pending'), '0', 'canceled'));

/* ---- 12. several starts at the same moment ---- */
// Runs $ask while the provider is asked how the next order stands.
$ask = null;
add_filter('pre_http_request', function ($pre, $args, $url) use (&$ask) {
	if ($ask && ($args['method'] ?? '') === 'GET' && strpos($url, '/v1/payments/') !== false) { $f = $ask; $ask = null; $f(); }
	return $pre;
}, 1, 3);
$orders = function ($p) { $n = 0; foreach (Store::of_msg($p['msg_id']) as $x) if ($x['gateway_ref'] !== '' && Mock_Provider::all()[$x['gateway_ref']]['status'] === 'open') $n++; return $n; };
foreach (array('no way to close an order' => 1, 'an order can be closed' => 0) as $kind => $nc) {
	$p = ea_new($db); $b = null; $stuck($nc);
	$ask = function () use ($p, &$b) { $b = ea_retry($p, array('sure' => 1)); };
	$a = ea_retry($p, array('sure' => 1));
	$t("12: $kind: a second tab starts while the first one is asking the provider: it goes on", $b['success'], true);
	$t('12: ...the first one gets "wait" about that attempt, no page of its own', array($a['success'], $a['code'] ?? '', $a['sure'] ?? null, $a['ref']['uid'] ?? ''), array(false, 'pay_wait', false, $b['pay']['uid']));
	$t('12: ...two attempts, one new order', array(Store::count_by_msg($p['msg_id']), $orders($p)), array(2, 1 + $nc));
	Mock_Provider::set_status(Store::find_by_uid($b['pay']['uid'])['gateway_ref'], 'paid');
	Service::refresh(Store::find_by_uid($b['pay']['uid']), 'webhook');
	$t('12: ...it is paid: the first tab gets the result', array(ea_retry(($a['ref'] ?? array()) + $p)['code'], ea_status($p)['state']), array('pay_paid', 'paid'));
}
$p = ea_new($db); $stuck(1);
$ask = function () use ($p) { $x = Store::find_by_uid(ea_retry($p, array('sure' => 1))['pay']['uid']); Mock_Provider::set_status($x['gateway_ref'], 'paid'); Service::refresh($x, 'webhook'); };
$t('12: ...paid already: the result at once', ea_retry($p, array('sure' => 1))['code'], 'pay_paid');
$p = ea_new($db);
$ask = function () use ($p) { $x = Store::find_by_uid(ea_retry($p, array('sure' => 1))['pay']['uid']); Mock_Provider::set_status($x['gateway_ref'], 'failed'); Service::refresh($x, 'webhook'); };
$t('12: ...failed already: this one goes on', ea_retry($p, array('sure' => 1))['success'], true);
$stuck(0);

// Several processes, one database.
$file = sys_get_temp_dir() . '/efb-ea-' . getmypid() . '.sqlite';
register_shutdown_function(function () use ($file) { foreach (array('', '-journal', '-wal', '-shm') as $x) @unlink($file . $x); });
$mem = $db; $db = $GLOBALS['wpdb'] = new EfbF11TestDb($file);
$db->pdo->exec('PRAGMA synchronous = OFF');
foreach (array('wp_emsfb_msg_ (msg_id INTEGER PRIMARY KEY AUTOINCREMENT, form_id INTEGER, track TEXT, content TEXT, read_ INTEGER, read_date TEXT)', 'wp_emsfb_form (form_id INTEGER PRIMARY KEY AUTOINCREMENT, form_structer TEXT, form_type TEXT)') as $sql) $db->pdo->exec('CREATE TABLE ' . $sql);
$db->create_payment_tables();
$db->create_f11_tables();
Emsfb\Rate_Limit::reset_ready();
update_option('emsfb_pmt_site_secret', str_repeat('ab', 32));
$fresh = function () use ($db, $mem) {
	$db->insert('wp_emsfb_form', array('form_structer' => json_encode(efb_pay_form()), 'form_type' => 'payment')); $f = (int) $db->insert_id;
	$r = efb_pay_create($mem, null, array('form_id' => $f, 'store_entry' => function ($rows) use ($db, $f) { $db->insert('wp_emsfb_msg_', array('form_id' => $f, 'track' => 'T' . $f, 'content' => Service::encode_content($rows), 'read_' => 2)); return array('track' => 'T' . $f, 'msg_id' => (int) $db->insert_id); }));
	return Store::find_by_uid($r['pay']['uid']);
};
$won = array(); $same = true;
for ($round = 0; $round < 8; $round++) {
	$p = $fresh(); $at = microtime(true) + 0.6; $run = array(); $got = array();
	for ($i = 0; $i < 5; $i++) { $pipes = array(); $run[] = array(proc_open(array(PHP_BINARY, __FILE__, $file, $p['uid'], sprintf('%.4F', $at), ea_key(), base64_encode(json_encode(array($p['gateway_ref'] => Mock_Provider::all()[$p['gateway_ref']])))), array(1 => array('pipe', 'w')), $pipes), $pipes[1]); }
	foreach ($run as $x) { $got[] = json_decode(stream_get_contents($x[1]), true); proc_close($x[0]); }
	$won[] = count(array_filter($got, function ($g) { return $g && $g[0] === true; }));
	// The others: "wait", about the one that goes on.
	$one = array_values(array_unique(array_map(function ($g) { return $g[2] ?? '?'; }, $got)));
	if (count($one) !== 1 || Store::count_by_msg($p['msg_id']) !== 2) $same = array($got, Store::count_by_msg($p['msg_id']));
}
$t('12: five processes at once, eight times: one of them goes on every time', $won, array_fill(0, 8, 1));
$t('12: ...the others are told about that one; nothing else is stored', $same, true);

// A request that died in the middle of its start.
$p = $fresh(); Mock_Provider::set_status($p['gateway_ref'], 'failed'); Service::refresh($p, 'status');
$has = method_exists('Emsfb\Rate_Limit', 'lock') && Emsfb\Rate_Limit::lock('pst', $p['msg_id'], 120);
$r = ea_retry($p);
$t('12: a start that died: the next one is asked to wait a moment', array($has, $r['success'], $r['code'] ?? '', Store::count_by_msg($p['msg_id'])), array(true, false, 'in_progress', 1));
Emsfb\Rate_Limit::$now = Store::$now = time() + 121;
$t('12: ...two minutes later it goes on', ea_retry($p)['success'], true);
Emsfb\Rate_Limit::$now = Store::$now = null;
$p = $fresh(); Mock_Provider::set_status($p['gateway_ref'], 'failed'); Service::refresh($p, 'status');
$full = true;
add_filter('efb_payment_retry_gate', function ($r) use (&$full) { return $full ? array('code' => 'efb_form_full', 'm' => 'Full.') : $r; });
$r = ea_retry($p); $full = false; $ms = microtime(true); $r2 = ea_retry($p);
$t('12: a start that was refused (the form is full) holds nobody', array($r['code'] ?? '', $r2['success'], microtime(true) - $ms < 0.5), array('efb_form_full', true, true));
// A request that sleeps for more than two minutes in the middle of its start, and then wakes.
$b = null; $sleeps = false; $how = '';
add_filter('efb_payment_retry_gate', function ($r) use (&$p, $file, &$how, &$b, &$sleeps) {
	if (!$sleeps) return $r;
	$sleeps = false;
	$b = json_decode((string) shell_exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __FILE__, $file, $p['uid'], '0', ea_key(), base64_encode(json_encode(array($p['gateway_ref'] => Mock_Provider::all()[$p['gateway_ref']]))), '121')))), true);
	if ($how === 'paid') Store::transition(Store::find_by_uid($b[2])['id'], 'paid', array('finalized_at' => Store::now()));
	return $r;
});
foreach (array('open' => 'pay_wait', 'paid' => 'pay_paid') as $how => $code) {
	$p = $fresh(); Mock_Provider::set_status($p['gateway_ref'], 'failed'); Service::refresh($p, 'status');
	$sleeps = true;
	$r = ea_retry($p);
	$t("12: a start that sleeps for two minutes and wakes, another request has started one meanwhile ($how): told about that one, no second one", array($b[0] ?? null, $r['success'], $r['code'] ?? '', ($r['ref']['uid'] ?? $b[2]) === $b[2], Store::count_by_msg($p['msg_id'])), array(true, false, $code, true, 2));
}
$rl = 'Emsfb\Rate_Limit'; $mine = property_exists($rl, 'locks') ? new ReflectionProperty($rl, 'locks') : null; if ($mine && PHP_VERSION_ID < 80100) $mine->setAccessible(true);
$as = function ($f) use ($mine) { $was = $mine ? $mine->getValue() : null; if ($mine) $mine->setValue(null, array()); $r = $f(); if ($mine) $mine->setValue(null, $was); return $r; }; // another request
$has = $rl::lock('pst', 'own', 120);
$rl::$now = time() + 121; $over = $as(function () use ($rl) { return $rl::lock('pst', 'own', 120); });
$rl::unlock('pst', 'own'); // the first one wakes and lets go
$t('12: a lock that was taken over is not let go by its first holder', array($has, $over, $as(function () use ($rl) { return $rl::lock('pst', 'own', 120); })), array(true, true, false));
$rl::$now = time() + 242; $has = $rl::lock('pst', 'own', 120); $rl::unlock('pst', 'own'); $again = $as(function () use ($rl) { return $rl::lock('pst', 'own', 120); });
$t('12: ...its own is let go at once', array($has, $again), array(true, true));
$rl::$now = null;

// MariaDB may end one of several writes at the same moment with a deadlock: the caller asks again, nothing for the log.
$bad = new class($file) extends EfbF11TestDb {
	public $dead = 0;
	public function query($q) {
		if (!$this->dead || strpos($q, 'emsfb_vrfy_rl_') === false) return parent::query($q);
		$this->dead--; $this->last_error = 'Deadlock found when trying to get lock; try restarting transaction';
		if (!$this->suppressed) $this->shown[] = $this->last_error;
		return false;
	}
};
$GLOBALS['wpdb'] = $bad; $rl::reset_ready(); $got = array();
foreach (array(false, true) as $on) { $bad->suppressed = $on; $bad->dead = 2; $got[] = array($rl::lock('pst', "dl$on", 120), $bad->suppressed); }
$bad->suppressed = false;
$t('12: a deadlock: refused, neither shown nor logged; the setting for errors is as before', array($got, $bad->shown), array(array(array(false, false), array(false, true)), array()));
$t('12: ...the next try has it', $rl::lock('pst', 'dl', 120), true);
$bad->query('NOTHING'); $t('12: ...any other failed query is still shown', count($bad->shown), 1);

$db = $GLOBALS['wpdb'] = $mem; Emsfb\Rate_Limit::reset_ready();

/* ---- 13. "sure" ---- */
$stuck(1);
$a = ea_new($db); $b = Store::find_by_uid(ea_retry($a, array('sure' => 1))['pay']['uid']);
$r = ea_retry($a, array('sure' => 1)); // a page that still shows the first one
$t('13: "sure" about the first one, a newer one is open: asked about the newer one, nothing started', array($r['success'], $r['code'] ?? '', $r['sure'] ?? null, $r['ref']['uid'] ?? '', Store::count_by_msg($a['msg_id'])), array(false, 'pay_wait', true, $b['uid'], 2));
$r = ea_close($a, 1);
$t('13: ...the same for "I have not paid, start again"', array($r['success'], $r['ref']['uid'] ?? ''), array(false, $b['uid']));
$r = $send($a, 1);
$t('13: ...and for the form sent again', array($r['success'], $r['ref']['uid'] ?? ''), array(false, $b['uid']));
$r = ea_retry($b, array('sure' => 1));
$t('13: "sure" about the newer one: it goes on (the older one is not asked about a second time)', array($r['success'], Store::count_by_msg($a['msg_id'])), array(true, 3));
$stuck(0);

/* ---- 14. being prepared ---- */
$p = $failed_one(); $b = $c = $st = null;
$hook = function () use ($p, &$b, &$c, &$st) { $b = ea_retry($p); $c = ea_close($p, 1); $x = Store::find_by_uid($b['ref']['uid'] ?? ''); $st = $x ? ea_status($x) : array('message' => ''); };
$a = ea_retry($p);
$moment = 'Your payment is already being prepared. Please wait a moment.';
$t('14: "please wait a moment"; not "press again", not "charged"', array($b['m'], $c['m'], $st['message'], $st['opening'] ?? null), array($moment, $moment, $moment, true));
$t('14: ...once it is open that is over', array(isset(ea_status(Store::find_by_uid($a['pay']['uid']))['opening']), $b['state']['opening'] ?? null), array(false, true));
require_once __DIR__ . '/../includes/functions.php';
$src = file_get_contents(__DIR__ . '/../includes/payments/class-Emsfb-payment-service.php');
$fa = (include __DIR__ . '/../languages/easy-form-builder-fa_IR.l10n.php')['messages'];
$old = 'Still checking — please wait a moment…';
$t('14: until a language pack has it, a sentence it has says to wait a moment', array(isset($fa[$old]) || isset($fa[$moment]), emsfb_phrase_or_existing_efb($moment, $moment, array(array($fa[$old], $old)), '%1$s') !== '', substr_count($src, $old) === 2), array(true, true, true));

/* ---- 15. the test gateway's own page ---- */
$tok = function ($id) { $m = new ReflectionMethod(Mock_Provider::class, 'token'); $m->setAccessible(true); return $m->invoke(null, $id); };
$pay = function ($ref) use ($tok) { $r = new WP_REST_Request('POST'); foreach (array('id' => $ref, 't' => $tok($ref), 'outcome' => 'paid') as $k => $v) $r->set_param($k, $v); return Mock_Provider::checkout($r)->get_status(); };
$p = ea_new($db); ea_close($p);
$t('15: a closed order is refused and stays closed', array($pay($p['gateway_ref']), Mock_Provider::all()[$p['gateway_ref']]['status']), array(410, 'canceled'));
$p = ea_new($db);
$t('15: an open one is paid', array($pay($p['gateway_ref']), Mock_Provider::all()[$p['gateway_ref']]['status']), array(303, 'paid'));

/* ---- 16. the answer was lost, then something is corrected ---- */
$at = array(); // block 11's action writes there
$f16 = $db->add_form(efb_pay_form(), 'payment');
$answers = function ($mail, $choice) { return array(array('id_' => 'em', 'type' => 'email', 'value' => $mail), array('id_' => 'rad', 'id_ob' => $choice === 'Child' ? 'ro2' : 'ro1', 'type' => 'payRadio', 'value' => $choice, 'price' => '0.01'), array('type' => 'w_link', 'value' => 'https://site.example/pay-page/', 'amount' => -1)); };
$press = function ($key, $mail, $choice, $more = array()) use ($db, $answers, $f16) { return efb_pay_create($db, $answers($mail, $choice), $more + array('form_id' => $f16, 'attempt_key' => $key, 'payer_email' => $mail)); };
$stored = function ($p) use ($db) { $c = json_encode(Service::decode_content($db->get_var('SELECT content FROM wp_emsfb_msg_ WHERE msg_id = ' . (int) $p['msg_id']))); preg_match('/(typo|right)@/', $c, $m); return ($m[1] ?? '') . (strpos($c, 'Child') !== false ? ' Child' : ' Adult'); };
$row = function ($r) { return Store::find_by_uid($r['pay']['uid'] ?? ''); };
$k = ea_key(); $a = $row($press($k, 'typo@example.test', 'Adult')); $made = count(Mock_Provider::all());
$r = $press($k, 'typo@example.test', 'Adult');
$t('16: the same answers again: the first order, nothing new', array($r['pay']['uid'] ?? '', !empty($r['replay']), count(Mock_Provider::all()) - $made), array($a['uid'], true, 0));
$r = $press($k, 'right@example.test', 'Adult'); $b = $row($r) ?: $a;
$t('16: a corrected e-mail: a new order with it, the first one is closed at the provider', array($r['success'], $b['uid'] !== $a['uid'], $b['payer_email'], $stored($b), ea_st($a), Mock_Provider::all()[$a['gateway_ref']]['status']), array(true, true, 'right@example.test', 'right Adult', 'canceled', 'canceled'));
$t('16: ...the first entry is still there as it was', $stored($a), 'typo Adult');
$r = $press($k, 'right@example.test', 'Adult');
$t('16: ...that answer lost as well, the same again: the second order', array($r['pay']['uid'] ?? '', !empty($r['replay'])), array($b['uid'], true));
$r = $press($k, 'typo@example.test', 'Adult'); $c = $row($r) ?: $a;
$t('16: ...back to the first answers: a third order, the second one closed', array($r['success'], in_array($c['uid'], array($a['uid'], $b['uid']), true), $stored($c), ea_st($b)), array(true, false, 'typo Adult', 'canceled'));

$k = ea_key(); $a = $row($press($k, 'typo@example.test', 'Adult')); $want = 0;
$r = $press($k, 'typo@example.test', 'Child'); $b = $row($r) ?: $a;
$t('16: another choice: the new order has its amount and its answers', array($b['uid'] !== $a['uid'], $b['amount_minor'] !== $a['amount_minor'], $r['pay']['total_minor'] ?? 0, Mock_Provider::all()[$b['gateway_ref']]['amount']['value'], $stored($b), ea_st($a)), array(true, true, 1450, '14.50', 'typo Child', 'canceled'));
$k = ea_key(); $a = $row($press($k, 'typo@example.test', 'Adult'));
$n0 = Store::count_by_msg($a['msg_id']); $e0 = $db->count('wp_emsfb_msg_');
$r = $press($k, 'typo@example.test', 'Adult', array('expected_minor' => $a['amount_minor'] + 100));
$t('16: the page shows another amount than the first order: never that order', array($r['success'], $r['code'] ?? '', $db->count('wp_emsfb_msg_') - $e0), array(false, 'quote_changed', 0));
$k = ea_key(); $a = $row($press($k, 'typo@example.test', 'Adult')); $b = $row($press($k, 'typo@example.test', 'Adult', array('method' => 'card')));
$t('16: another method: a new order too', array($b['uid'] !== $a['uid'], ea_st($a)), array(true, 'canceled'));

$k = ea_key(); $a = $row($press($k, 'typo@example.test', 'Adult')); Service::refresh($a, 'status'); Mock_Provider::set_status($a['gateway_ref'], 'paid'); $made = count(Mock_Provider::all());
$r = $press($k, 'right@example.test', 'Child');
$t('16: the first order is paid: its result, no second order', array($r['success'], $r['code'] ?? '', $r['state']['state'] ?? '', count(Mock_Provider::all()) - $made), array(false, 'pay_paid', 'paid', 0));
$stuck(1);
$k = ea_key(); $a = $row($press($k, 'typo@example.test', 'Adult')); $r = $press($k, 'right@example.test', 'Child'); $b = $row($r) ?: $a;
$t('16: the provider cannot close it: nobody was sent there, so no question; it stays open and is still followed', array($r['success'], $b['uid'] !== $a['uid'], $stored($b), ea_st($a)), array(true, true, 'right Child', 'pending'));
Service::$request_prev = ea_ref($b); // this answer did arrive, the key is still the first one
$r = $press($k, 'typo@example.test', 'Adult'); Service::$request_prev = null;
$t('16: an order he was sent to is asked about as always', array($r['success'], $r['code'] ?? '', $r['sure'] ?? null, $r['ref']['uid'] ?? ''), array(false, 'pay_wait', true, $b['uid']));
$stuck(0);
$k = ea_key(); $r = null; $inner = null;
$hold = function ($ctx) use (&$inner, &$press, &$k) { if ($inner === null && $k) { $inner = array(); $inner = $press($k, 'right@example.test', 'Child'); } return $ctx; };
add_filter('efb_payment_create_args', $hold);
$e0 = $db->count('wp_emsfb_msg_'); $a = $row($press($k, 'typo@example.test', 'Adult'));
$t('16: the first request is still at the provider: a moment, nothing stored', array($inner['success'] ?? null, $inner['code'] ?? '', $db->count('wp_emsfb_msg_') - $e0), array(false, 'in_progress', 1));
$r = $press($k, 'right@example.test', 'Child'); $b = $row($r) ?: $a;
$t('16: ...then the new order', array($stored($b), ea_st($a)), array('right Child', 'canceled'));
$k = '';
$x = $db->get_var('SELECT quote FROM wp_emsfb_pmt_ WHERE id = ' . (int) $b['id']);
$t('16: the stored mark of the answers does not name them', array(strpos($x, 'right@') === false, preg_match('/"sent":"[0-9a-f]{32}"/', $x)), array(true, 1));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
