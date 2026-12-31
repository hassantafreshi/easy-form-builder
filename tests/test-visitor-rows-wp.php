<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * The visitor's answers as the server keeps them (_Public::validate_rows_efb() on a real WordPress, nothing is written):
 *  1 a Multiple Select with two choices of the same text: as many answers as were sent, never more;
 *  2 an e-mail address is stored as typed or refused at its field, never as another address;
 *  3 a web address in any alphabet, with [ ] | $ and in capitals is stored as sent, its length counts characters; what is
 *    no http(s) address is refused, and what is stored comes out as harmless text.
 *  4 a disabled field with a default: the entry holds the owner's default whatever the browser sent, nobody is refused.
 *  5 the titles of posts and other names WordPress writes with codes are choices like any other;
 *  6 a phone field with "allowed countries" takes the numbers of these countries, also where the country list has another code;
 *  7 a date outside the owner's limits, or of a year or day the calendar has not, is refused with a sentence that says which;
 *  8 a password is measured as it was typed; only dots of it are stored.
 *  9 a payment form with the older Persia Pay field: every answer once, also the payment's own row.
 * 10 no PHP notice for any field type, also when the row of the form has only an id, a type and a name (written by an
 *    assistant or an import); a switch without words of its own is stored as On / Off, as the page shows it.
 *
 * Run: php tests/test-visitor-rows-wp.php
 */
define('DOING_AJAX', true);
require_once __DIR__ . '/wp-env.php';
require efb_test_wp_load_or_skip();
$passed = 0; $failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
$pub = \Emsfb\_Public::$instance_efb ? \Emsfb\_Public::$instance_efb : new \Emsfb\_Public();
/** The checks of a submit: [ok, stored values, field named, sentence]. */
$run = static function (array $fields, array $rows, array $ctx = array()) use ($pub) {
	$pub->prepare_validation_efb(0);
	$form = array_merge(array(array('type' => 'form', 'steps' => 1, 'formName' => 'T', 'email_send_type' => false)), array(array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'S')), $fields);
	$r = $pub->validate_rows_efb($form, $rows, $ctx);
	return array($r['ok'], array_map(static function ($x) { return $x['value'] ?? null; }, $r['rows']), $r['field_id'], $r['m']);
};
$opt = static function ($id, $parent, $value) { return array('id_' => $id, 'type' => 'option', 'parent' => $parent, 'value' => $value); };

/* 1 Multiple Select, equal texts */
$ms = array(array('id_' => 'ms', 'type' => 'multiselect', 'name' => 'Colours', 'maxSelect' => 3, 'minSelect' => 0), $opt('m1', 'ms', 'Red'), $opt('m2', 'ms', 'Red'), $opt('m3', 'ms', 'Tea &amp; milk'));
$ans = static function ($v) { return array(array('id_' => 'ms', 'type' => 'multiselect', 'name' => 'Colours', 'id_ob' => 'ms', 'value' => $v)); };
foreach (array('two equal names' => 'Red@efb!Red@efb!', 'one of two equal names' => 'Red@efb!', 'an & as the browser sends it' => 'Red@efb!Tea & milk@efb!') as $n => $v) {
	$r = $run($ms, $ans($v));
	t("1 $n: kept as sent", array($r[0], $r[1]), array(true, array($v)));
}
$r = $run($ms, $ans('Red@efb!Green@efb!'));
t('1 a name that is no choice (any more): said at the field, never left out without a word', array($r[0], $r[2], strpos($r[3], 'no longer available') !== false), array(false, 'ms', true));
t('1 three equal names, two choices: two', $run($ms, $ans('Red@efb!Red@efb!Red@efb!'))[1], array('Red@efb!Red@efb!'));
t('1 only unknown names: refused at the field', array_slice($run($ms, $ans('Green@efb!')), 0, 3), array(false, array(), 'ms'));

/* 2 e-mail */
$one = static function ($type, $v, $x = array()) use ($run) { return $run(array(array('id_' => 'f', 'type' => $type, 'name' => 'Field') + $x), array(array('id_' => 'f', 'type' => $type, 'name' => 'Field', 'value' => $v))); };
foreach (array('mary@example.com', 'r&d@company.com', "o'neil+x@example.co.uk", 'mary@example.xn--p1ai') as $v) t("2 $v: stored as typed", array_slice($one('email', $v), 0, 2), array(true, array($v)));
t('2 Persian digits and direction marks: read as meant', $one('email', "\u{200E}mary۱۲@example.com ")[1], array('mary12@example.com'));
foreach (array('mary@-example.com', 'mary@example-.com', 'mary@müller.de', 'Mary <mary@example.com>', 'mary@example.com.', '.mary@example.com', "mary@example.com\nBcc: x@example.com", '<script>@example.com', 'mary') as $v) {
	$r = $one('email', $v);
	t('2 ' . json_encode($v, JSON_UNESCAPED_UNICODE) . ': refused at the field', array($r[0], $r[2]), array(false, 'f'));
}

/* 3 web address */
foreach (array('https://studio.photography', 'https://fa.wikipedia.org/wiki/سلام', 'https://müller.de', 'HTTPS://EXAMPLE.COM/Path', 'https://example.com/a[1]|b$c', 'https://example.com/a%22b%3Cc%3E') as $v) {
	$r = $one('url', $v);
	t("3 $v: stored as sent", array($r[0], strtolower((string) ($r[1][0] ?? ''))), array(true, strtr(strtolower($v), array('[' => '%5b', ']' => '%5d')))); // WordPress writes [ ] as codes
	$out = esc_html($r[1][0] ?? '') . '<a href="' . esc_url($r[1][0] ?? '') . '">';
	t('3 ... and harmless when it is shown', preg_match('/<(?!a href="[^"<>]*">)/', $out), 0);
}
t('3 the limit counts characters, not bytes', $one('url', 'https://a.ir/سلام', array('mlen' => 17))[0], true);
t('3 over the limit: refused', $one('url', 'https://a.ir/سلامم', array('mlen' => 17))[0], false);
foreach (array('javascript:alert(1)//a.b', 'JavaScript:alert(1)', 'data:text/html,<b>x</b>.y', 'vbscript:x.y', 'ftp://example.com', 'www.example.com', 'https://example', '//example.com') as $v) {
	$r = $one('url', $v);
	t("3 $v: refused at the field", array($r[0], $r[2]), array(false, 'f'));
}

/* 4 disabled with a default */
$off = static function ($type, $default, $sent, $x = array(), $ctx = array(), $options = array()) use ($run) {
	return array_slice($run(array_merge(array(array('id_' => 'f', 'type' => $type, 'name' => 'Event', 'disabled' => '1', 'value' => $default) + $x), $options), array((is_array($sent) ? $sent : array('value' => $sent)) + array('id_' => 'f', 'type' => $type, 'name' => 'Event', 'id_ob' => 'f_')), $ctx), 0, 2);
};
t('4 the default is sent: stored', $off('text', 'Spring party', 'Spring party'), array(true, array('Spring party')));
t('4 another value is sent: the default is stored', $off('text', 'Spring party', 'Autumn'), array(true, array('Spring party')));
t('4 one letter is sent (it came through before): the default', $off('text', 'Spring party', 'X'), array(true, array('Spring party')));
t('4 no default: a value never gets in', $off('text', '', 'Autumn'), array(true, array()));
t('4 a default its own rules refuse is left out and stops nobody', $off('email', 'not an address', 'evil@example.com'), array(true, array()));
t('4 markup in a sent value never gets in', $off('textarea', "a\nb", '<script>alert(1)</script>'), array(true, array('a@n#b')));
t('4 number', $off('number', '12', '99'), array(true, array('12')));
t('4 number written with a comma or Persian digits: the number the box shows', array($off('number', '12,5', '12.5'), $off('number', '۱۲', '12'), $off('range', '0', '7', array('milen' => '0', 'mlen' => '10'))), array(array(true, array('12.5')), array(true, array('12')), array(true, array('0'))));
t('4 hidden "0" counts as shown', $off('text', 'Spring party', 'Autumn', array('hidden' => 0)), array(true, array('Spring party')));
t('4 an administrator may still write there', $off('text', 'Spring party', 'Autumn', array(), array('admin_edit' => true)), array(true, array('Autumn')));
$oo = array($opt('o1', 'f', 'Red'), $opt('o2', 'f', 'Blue'));
t('4 list: the default choice', $off('select', 'o2', 'Red', array(), array(), $oo), array(true, array('Blue')));
t('4 radio: the default choice stays, another is dropped', array($off('radio', 'o2', array('value' => 'Blue', 'id_ob' => 'o2'), array(), array(), $oo), $off('radio', 'o2', array('value' => 'Red', 'id_ob' => 'o1'), array(), array(), $oo)), array(array(true, array('Blue')), array(true, array())));
t('4 multiple select', $off('multiselect', array('o1'), 'Red@efb!Blue@efb!', array('maxSelect' => 2, 'minSelect' => 0), array(), $oo), array(true, array('Red@efb!')));
t('4 a switch keeps its default only', array($off('switch', '1', '1'), $off('switch', '1', '0')), array(array(true, $off('switch', '1', '1')[1]), array(true, array())));

/* 5 choices from the site's content */
$titles = array("Children's painting", 'Choir - Tuesday 19:00 -- late', 'Table 2x3 "Window"', 'Drinks & snacks', 'Plain evening', 'A <b>bold</b> one', '&lt;script&gt;alert(1)&lt;/script&gt;');
$posts = array_map(static function ($t, $i) { return new WP_Post((object) array('ID' => 990000 + $i, 'post_title' => $t, 'post_status' => 'publish', 'post_type' => 'post', 'post_password' => '', 'filter' => 'raw')); }, $titles, array_keys($titles));
$give = static function () use ($posts) { return $posts; };
add_filter('posts_pre_query', $give);
foreach (array('select', 'multiselect') as $type) {
	$f = array('id_' => 'ev', 'type' => $type, 'name' => 'Event', 'dyn_src' => 'posts', 'dyn_post_type' => 'post');
	$items = \Emsfb\Choices::dynamic_build($f);
	t("5 $type: every post is a choice, one that is only a tag is none", count($items), count($titles) - 1);
	t("5 $type: no codes and no markup in the choices", preg_match('/&#|&[a-z]+;|[<>]/', implode('|', array_column($items, 'label'))), 0);
	$opts = array_map(static function ($i) use ($opt) { return $opt($i['id'], 'ev', $i['label']); }, $items);
	foreach ($items as $i) {
		$v = $i['label'] . ($type === 'multiselect' ? '@efb!' : '');
		t("5 $type: {$i['label']}", array_slice($run(array_merge(array($f), $opts), array(array('id_' => 'ev', 'type' => $type, 'name' => 'Event', 'value' => $v))), 0, 2), array(true, array($v)));
	}
}
remove_filter('posts_pre_query', $give);
t('5 a saved choice with a code: the sign the browser sends is the same', array_slice($run(array(array('id_' => 's', 'type' => 'select', 'name' => 'S'), $opt('s1', 's', 'Caf&eacute;&nbsp;&#8211; bar')), array(array('id_' => 's', 'type' => 'select', 'name' => 'S', 'value' => "Caf\u{e9}\u{a0}\u{2013} bar"))), 0, 1), array(true));
foreach (array('select', 'multiselect') as $type) {
	$end = $type === 'multiselect' ? '@efb!' : '';
	$pick = static function ($saved, $sent) use ($run, $opt, $type, $end) { return array_slice($run(array(array('id_' => 's', 'type' => $type, 'name' => 'S', 'dyn_src' => 'posts'), $opt('s1', 's', $saved)), array(array('id_' => 's', 'type' => $type, 'name' => 'S', 'value' => $sent . $end))), 0, 2); };
	t("5 $type: < and > of a choice, which the page sends as wide signs", array($pick('1 < 2', "1 \u{FF1C} 2")[0], $pick('3 > 2', "3 \u{FF1E} 2")[0], $pick('1 < 2', "1 \u{FF1C} 3")[0]), array(true, true, false));
	t("5 $type: a choice saved as \"Tea &amp;amp; Co\" is stored as text", array($pick('Tea &amp; Co', 'Tea & Co')[1], $pick('Tea &amp; Co', 'Tea &amp; Co')[1]), array(array('Tea & Co' . $end), array('Tea & Co' . $end)));
	t("5 $type: codes that would make markup stay codes", preg_match('/[<>]/', implode('', array_merge($pick('&lt;img src=x&gt;', '<img src=x>')[1], $pick('&lt;b&gt;x&lt;/b&gt;', '&lt;b&gt;x&lt;/b&gt;')[1], $pick('&amp;lt;b&amp;gt;', '&amp;lt;b&amp;gt;')[1]))), 0);
}
foreach (array('radio', 'checkbox') as $type) t("5 $type: \"Tea &amp;amp; Co\" is stored as text, markup codes stay codes", array($run(array(array('id_' => 's', 'type' => $type, 'name' => 'S'), $opt('s1', 's', 'Tea &amp; Co')), array(array('id_' => 's', 'type' => $type, 'name' => 'S', 'id_ob' => 's1', 'value' => 'x')))[1], $run(array(array('id_' => 's', 'type' => $type, 'name' => 'S'), $opt('s1', 's', '&lt;b&gt;x')), array(array('id_' => 's', 'type' => $type, 'name' => 'S', 'id_ob' => 's1', 'value' => 'x')))[1]), array(array('Tea & Co'), array('&lt;b&gt;x')));
$r = $run(array(array('id_' => 's', 'type' => 'select', 'name' => 'S'), $opt('s1', 's', 'Tea')), array(array('id_' => 's', 'type' => 'select', 'name' => 'S', 'value' => 'Coffee')));
t('5 a choice that is gone: refused, and the sentence says so', array($r[0], $r[2], strpos($r[3], 'no longer available') !== false), array(false, 's', true));

/* 6 allowed countries, as the builder stored them */
$phone = static function ($cc, $cn, $v) use ($one) { return $one('mobile', $v, array('c_c' => (array) $cc, 'c_n' => (array) $cn))[0]; };
foreach (array(array('gg', '441481', '+447781123456'), array('gg', '441481', '+441481256789'), array('ss', '249', '+211977123456'), array('as', '684', '+16847331234'), array('gp', '1671', '+590690001234'), array('yt', '269', '+262639012345'),
	array('sx', '721', '+17215205678'), array('va', '379', '+390669812345'), array('mf', '1758', '+590690001234'), array('do', '1809', '+18295550123'), array('do', '1809', '+18495550123'), array('do', '1809', '+18095550123'), array('pr', '1787', '+19395550123'), array('jm', '1876', '+16585550123'), array('fr', '33', '+33612345678')) as $x) t("6 {$x[0]} takes {$x[2]}", $phone($x[0], $x[1], $x[2]), true);
t('6 another country is still refused', array($phone('gg', '441481', '+442079460958'), $phone('ss', '249', '+249911234567'), $phone('do', '1809', '+12125550123'), $phone('fr', '33', '+447781123456')), array(false, false, false, false));
t('6 two countries: the other one keeps its own code', array($phone(array('ss', 'sd'), array('249', '249'), '+249911234567'), $phone(array('de', 'gg'), array('49', '441481'), '+4915112345678')), array(true, true));
t('6 no country chosen: any number', $phone(array(), array(), '+4915112345678'), true);

/* 7 dates */
$r = $one('date', '2026-05-30', array('milen' => '2026-06-01', 'mlen' => '2026-09-30'));
t('7 before the first day: the sentence names it', array($r[0], $r[2], strpos($r[3], wp_date(get_option('date_format'), strtotime('2026-06-01 12:00 UTC'))) !== false), array(false, 'f', true));
$r = $one('date', '2026-10-01', array('milen' => '2026-06-01', 'mlen' => '2026-09-30'));
t('7 after the last day: the sentence names it', array($r[0], strpos($r[3], wp_date(get_option('date_format'), strtotime('2026-09-30 12:00 UTC'))) !== false), array(false, true));
t('7 both limits themselves are fine', array($one('date', '2026-06-01', array('milen' => '2026-06-01'))[0], $one('date', '2026-09-30', array('mlen' => '2026-09-30'))[0]), array(true, true));
t('7 1 as limit is today', array($one('date', '2001-01-01', array('milen' => '1'))[0], $one('date', wp_date('Y-m-d'), array('milen' => '1', 'mlen' => '1'))[0]), array(false, true));
foreach (array('1403-12-30' => true, '1399/12/30' => true, '1405-12-29' => true, '1405-12-30' => false, '1406-12-30' => false, '2027-01-15' => false, '1405-07-31' => false) as $v => $ok) {
	$r = $one('pdate', $v);
	t("7 Persian $v: " . ($ok ? 'stored' : 'refused at the field'), $ok ? array($r[0], $r[1]) : array($r[0], $r[2]), $ok ? array(true, array(str_replace('/', '-', $v))) : array(false, 'f'));
}
t('7 Hijri 1448-01-30 stored, 2027-01-15 refused', array($one('ardate', '1448-01-30')[0], $one('ardate', '2027-01-15')[0]), array(true, false));

/* 8 password */
$pw = static function ($v) use ($run) { return $run(array(array('id_' => 'p', 'type' => 'password', 'name' => 'Password', 'milen' => 8, 'mlen' => 12)), array(array('id_' => 'p', 'type' => 'password', 'name' => 'Password', 'value' => $v)), array('raw_passwords' => array('f:p' => $v))); };
foreach (array('abcd<efg<12', '<<<<<<<<', 'a<b>c&d%41', '50%ab%cd9', 'Garden2026') as $v) { $r = $pw($v); t("8 $v: right length, only dots stored", array($r[0], $r[1]), array(true, array(\Emsfb\_Public::PASSWORD_MASK_EFB))); }
foreach (array('a<b>c' => false, 'abcdefghijklm' => false, '<<<<<<<<<<<<<' => false) as $v => $x) t("8 $v: refused", $pw($v)[0], false);

/* 9 the older Persia Pay field */
$pub->prepare_validation_efb(0);
$form = array(array('type' => 'payment', 'steps' => 1, 'formName' => 'T', 'currency' => 'IRR', 'getway' => 'persiaPay', 'email_send_type' => false), array('id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'S'),
	array('id_' => 'tx', 'type' => 'text', 'name' => 'Name'), array('id_' => 'pp', 'type' => 'persiaPay', 'name' => 'Pay'));
$tx = array('id_' => 'tx', 'type' => 'text', 'name' => 'Name', 'value' => 'Sara', 'amount' => 1);
$ids = static function ($rows) use ($pub, $form) { return array_column($pub->validate_rows_efb($form, $rows)['rows'], 'id_'); };
t('9 every answer once', $ids(array($tx)), array('tx'));
t('9 ... also the payment row', $ids(array(array('id_' => 'payment', 'type' => 'payment', 'name' => 'payment', 'amount' => 0, 'value' => '10'), $tx)), array('tx', 'payment'));

/* 10 a form whose rows hold only the least */
$seen = array(); $sent = 0;
set_error_handler(static function ($n, $m, $f, $l) use (&$seen) { $seen[] = basename($f) . ":$l $m"; return true; });
foreach (\Emsfb\Form_Package::known_types() as $ty) foreach (array('form', 'payment') as $kind) foreach (array('1', 'One', '2026-05-05') as $v) {
	if ($ty === 'r_matrix' && $v !== '1') continue; // an answer no page sends ends the request
	$pub->prepare_validation_efb(0); $sent++;
	$pub->validate_rows_efb(array(array('type' => $kind, 'steps' => 1), array('id_' => '1', 'type' => 'step'), array('id_' => 'q', 'type' => $ty, 'name' => 'Q'), $opt('o1', 'q', 'One')),
		array(array('id_' => 'q', 'type' => $ty, 'value' => $v, 'id_ob' => 'o1', 'name' => 'Q', 'amount' => '1')));
}
restore_error_handler();
t("10 no notice in $sent answers", array_values(array_unique($seen)), array());
$words = static function ($v, $own = array()) use ($run) { return $run(array(array('id_' => 's', 'type' => 'switch', 'name' => 'News') + $own), array(array('id_' => 's', 'type' => 'switch', 'name' => 'News', 'value' => $v)))[1]; };
t('10 a switch without words: On and Off are stored', array($words('1'), $words('0')), array(array(__('On', 'easy-form-builder')), array(__('Off', 'easy-form-builder'))));
t('10 a switch with words of its own keeps them', array($words('1', array('on' => 'Yes', 'off' => 'No')), $words('0', array('on' => 'Yes', 'off' => 'No'))), array(array('Yes'), array('No')));
$src = (string) file_get_contents(dirname(__DIR__) . '/includes/class-Emsfb-public.php');
t('10 a form without rules has an (empty) result of its rules: a free order reads it', preg_match('/\$efb_logic_result = \[\];[^\n]*\n\s*if \( ! empty\( \$_efb_logic_prepared\[/', $src), 1);

echo "\nRESULTS: $passed passed, $failed failed\n";
exit($failed ? 1 : 0);
