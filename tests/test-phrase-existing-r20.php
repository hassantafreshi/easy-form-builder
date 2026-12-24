<?php
/**
 * QA r20 U3 (r19 critic, item 6; round-20 default; decision 22): the existing-phrase fallbacks of round 19 keep the
 * meaning of the phrase they stand for, and read well in a right-to-left notice. Still only existing, already
 * translated phrases (emsfb_phrase_or_existing_efb()); no translation files. The plugin's real fa_IR translations
 * (languages/) are used, plus the phrases of the WordPress.org Arabic pack copied below.
 *  - the resend countdown reads as a wait before sending again ("ارسال کد (تلاش دوباره) — لطفاً صبر کنید: ۰:۵۸"), not
 *    "Send code (0:58)"; the button after it says "again" too;
 *  - "1 entry moved back from spam." says that the entry moved, from which tab to which ("پاسخ‌ها: ۱ — منتقل شد («Spam» ›
 *    «همه»)"), not only "Done: 1";
 *  - the "Verification code" label is "کد تأیید" (the existing "Confirmation Code", the words of its error line);
 *  - labels quoted in the held-spam and retry-queue notices («Sent too fast», «Not spam», «تلاش دوباره») are isolated
 *    (<bdi>) and kept on one line, and their counts use the page's digits (WordPress' number_format_i18n() keeps 0-9).
 *  en_US: every line exactly as before, byte for byte; ar without the plugin's Arabic: the English sentences whole.
 *
 * Run: php tests/test-phrase-existing-r20.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.3.2' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );

// The plugin's own fa_IR translations.
$GLOBALS['efb_po'] = array();
$po = file_get_contents( dirname( __DIR__ ) . '/languages/easy-form-builder-fa_IR.po' );
preg_match_all( '/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', $po, $mm, PREG_SET_ORDER );
foreach ( $mm as $m ) { if ( '' !== $m[2] ) $GLOBALS['efb_po'][ stripcslashes( $m[1] ) ] = stripcslashes( $m[2] ); }
// WordPress' own fa_IR ("default" domain, as an admin screen loads it): Site Health's late event, human_time_diff()'s units.
$GLOBALS['efb_wp'] = array(
	'fa_IR' => array( '%s hours' => '%s ساعت', '%s minutes' => '%s دقیقه', 'A scheduled event is late' => 'زمان‌بندی یک رویداد دیر شده است' ),
	'ar'    => array( '%s hours' => '%s ساعة', '%s minutes' => '%s دقائق', 'A scheduled event is late' => 'هناك حدث مجدول متأخر' ),
);
// The WordPress.org Arabic pack of the plugin (easy-form-builder-ar.po), as it is; off for "ar without the pack".
$GLOBALS['efb_arpack'] = false;
$GLOBALS['efb_ar'] = array(
	'Send' => 'إرسال', 'Code' => 'كود', 'Try again' => 'حاول مرة أخرى', 'Please Wait' => 'يُرجى الانتظار', 'Confirmation Code' => 'رمز التأكيد',
	'Responses' => 'الردود', 'Carried over' => 'نُقل', 'All' => 'الكل', 'Done' => 'تم', 'View' => 'عرض', 'Reason' => 'السبب', 'What you can do now' => 'ما يمكنك فعله الآن',
	'Spam risk' => 'احتمالية التصنيف كبريد مزعج', 'Everything is saved' => 'تم حفظ كل شيء', 'Delivery is taking longer than expected' => 'التسليم يستغرق وقتًا أطول من المتوقع',
);
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function get_locale() { return $GLOBALS['efb_loc']; }
function get_user_locale() { return $GLOBALS['efb_loc']; }
function wp_get_list_item_separator() { return 'fa_IR' === $GLOBALS['efb_loc'] ? '، ' : ', '; }
function __( $t, $d = 'default' ) {
	$l = $GLOBALS['efb_loc'];
	if ( 'default' === $d ) return isset( $GLOBALS['efb_wp'][ $l ][ $t ] ) ? $GLOBALS['efb_wp'][ $l ][ $t ] : $t;
	if ( 'ar' === $l && $GLOBALS['efb_arpack'] ) return isset( $GLOBALS['efb_ar'][ $t ] ) ? $GLOBALS['efb_ar'][ $t ] : $t;
	return 'fa_IR' === $l && isset( $GLOBALS['efb_po'][ $t ] ) ? $GLOBALS['efb_po'][ $t ] : $t;
}
function _n( $s, $p, $n, $d = 'default' ) { return __( 1 === (int) $n ? $s : $p, $d ); }
function _n_noop( $s, $p, $d = null ) { return array( 'singular' => $s, 'plural' => $p, 'domain' => $d, 'context' => null ); }
function translate_nooped_plural( $p, $n, $d = null ) { return _n( $p['singular'], $p['plural'], $n, $d ); }
class Efb_Wp_Translations_Stub {
	public function translate( $s ) { return __( $s, 'default' ); }
	public function translate_plural( $s, $p, $n ) { return __( 1 === (int) $n ? $s : $p, 'default' ); }
}
function get_translations_for_domain( $d ) { return new Efb_Wp_Translations_Stub(); }
function number_format_i18n( $n ) { return number_format( (float) $n ); } // WordPress keeps 0-9 in fa_IR and ar
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
function esc_attr( $t ) { return esc_html( $t ); }
function esc_js( $t ) { return addcslashes( (string) $t, "'\\\n" ); }
function esc_url( $u ) { return $u; }
function esc_url_raw( $u ) { return $u; }
$GLOBALS['efb_opts'] = array( 'emsfb_notify_q_db' => '1' );
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['efb_opts'] ) ? $GLOBALS['efb_opts'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['efb_opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['efb_opts'][ $k ] ); return true; }
function get_transient( $k ) { return false; }
function set_transient( $k, $v, $t = 0 ) { return true; }
function delete_transient( $k ) { return true; }
function apply_filters( $h, $v ) { return $v; }
function current_user_can( $c ) { return true; }
function get_current_user_id() { return 1; }
function get_user_meta( $u, $k, $s = false ) { return 0; }
function wp_create_nonce( $a = -1 ) { return 'nonce'; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_next_scheduled( $h ) { return 1; }
function wp_print_inline_script_tag( $js ) { echo '<script>' . $js . '</script>'; }
function get_setting_Emsfb( $m = 'decoded' ) { return (object) array(); }
function emsfb_is_email_sending_enabled_efb( $s = null ) { return false; }
function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
function wp_kses( $t, $a ) { return strip_tags( (string) $t ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) { return is_string( $v ) ? trim( strip_tags( $v ) ) : ''; }
// The phrase system: what text_efb() gives (an untranslated phrase comes back in English, as on a real fa site).
$GLOBALS['efb_custom'] = array();
$GLOBALS['efb_keys'] = array( 'entNotSpam' => 'Not spam', 'spamR_too_fast' => 'Sent too fast', 'spamReview' => 'Review', 'nqRetry' => 'Try again now', 'nqDismiss' => 'I have dealt with it' );
class Efb_Text_Stub { public function text_efb( $keys ) { $o = array(); foreach ( $keys as $k ) { if ( isset( $GLOBALS['efb_custom'][ $k ] ) ) $o[ $k ] = $GLOBALS['efb_custom'][ $k ]; elseif ( isset( $GLOBALS['efb_keys'][ $k ] ) ) $o[ $k ] = esc_html__( $GLOBALS['efb_keys'][ $k ], 'easy-form-builder' ); } return $o; } }
// As in the plugin: functions.php is loaded with the first get_efbFunction().
function get_efbFunction() { require_once dirname( __DIR__ ) . '/includes/functions.php'; return new Efb_Text_Stub(); }
$GLOBALS['efb_rows'] = array( 'failed' => array(), 'late' => array() );
class Efb_Wpdb_Stub {
	public $prefix = 'wp_';
	public function prepare( $q ) { return $q; }
	public function get_results( $q, $o = null ) {
		if ( false !== strpos( $q, "state = 'failed'" ) ) return $GLOBALS['efb_rows']['failed'];
		if ( false !== strpos( $q, "state = 'queued'" ) ) return $GLOBALS['efb_rows']['late'];
		return array();
	}
	public function get_row( $q ) { return (object) array( 'form_name' => 'Contact', 'form_type' => 'form' ); }
	public function get_var( $q ) { return null; }
}
$GLOBALS['wpdb'] = new Efb_Wpdb_Stub();
if ( ! isset( $argv[1] ) ) require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-form-gate.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-notify-queue.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-notices.php';
$GLOBALS['efb_held'] = array( array( 'form_id' => 5, 'n' => 3, 'top' => 9 ) );
eval( 'namespace Emsfb; class Spam { public static function held($since = 0) { return $GLOBALS["efb_held"]; } }' );
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-spam-notice.php';

// A child run: one notice on a page where nothing has loaded functions.php yet (the WordPress Dashboard).
if ( isset( $argv[1] ) ) {
	$GLOBALS['efb_rows'] = array( 'failed' => array( array( 'id' => 4, 'form_id' => 5, 'track' => 'EFX', 'channel' => 'email', 'dest' => 'owner@example.test', 'attempts' => 0, 'updated' => 1, 'last_error' => '' ) ), 'late' => array() );
	if ( 'held' === $argv[1] ) \Emsfb\Spam_Notice::render_held(); else \Emsfb\Notify_Queue::render_notice();
	echo "\nCHILD-OK\n";
	exit( 0 );
}

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
$fa = function ( $en ) { return $GLOBALS['efb_po'][ $en ]; };
$ar = function ( $en ) { return $GLOBALS['efb_ar'][ $en ]; };
$first_p = function ( $h ) { return preg_match( '#<p style="unicode-bidi:plaintext"[^>]*>(.*?)</p>#s', $h, $m ) ? $m[1] : ''; };
$plain = function ( $h ) { return html_entity_decode( strip_tags( preg_replace( '#<script>.*?</script>#s', '', $h ) ), ENT_QUOTES, 'UTF-8' ); };
$lab = function ( $s ) { return '<span style="white-space:nowrap">«<bdi>' . $s . '</bdi>»</span>'; };
$at = function ( $loc, $pack, $fn ) { $GLOBALS['efb_loc'] = $loc; $GLOBALS['efb_arpack'] = $pack; return $fn(); };

foreach ( array( 'Please Wait', 'Try again', 'Send', 'Code', 'Confirmation Code', 'Carried over', 'All', 'Responses' ) as $en ) {
	t( "set-up: \"{$en}\" has its Persian in languages/", isset( $GLOBALS['efb_po'][ $en ] ) && $GLOBALS['efb_po'][ $en ] !== $en );
}

// ---- the verification box
$vrf = function ( $k, $en ) { return html_entity_decode( emsfb_vrf_phrase_efb( $k, esc_html( __( $en, 'easy-form-builder' ) ) ), ENT_QUOTES, 'UTF-8' ); };
$EN = array( 'vrfCodeLabel' => 'Verification code', 'vrfResend' => 'Resend code', 'vrfResendIn' => 'Resend in %s' );
$W = array(
	'fa_IR' => array( 'vrfCodeLabel' => $fa( 'Confirmation Code' ), 'vrfResend' => $fa( 'Send' ) . ' ' . $fa( 'Code' ) . ' (' . $fa( 'Try again' ) . ')', 'vrfResendIn' => $fa( 'Send' ) . ' ' . $fa( 'Code' ) . ' (' . $fa( 'Try again' ) . ') — ' . $fa( 'Please Wait' ) . ': %s' ),
	'ar'    => array( 'vrfCodeLabel' => $ar( 'Confirmation Code' ), 'vrfResend' => $ar( 'Send' ) . ' ' . $ar( 'Code' ) . ' (' . $ar( 'Try again' ) . ')', 'vrfResendIn' => $ar( 'Send' ) . ' ' . $ar( 'Code' ) . ' (' . $ar( 'Try again' ) . ') — ' . $ar( 'Please Wait' ) . ': %s' ),
);
foreach ( $EN as $k => $en ) {
	foreach ( $W as $loc => $w ) {
		$got = $at( $loc, true, function () use ( $vrf, $k, $en ) { return $vrf( $k, $en ); } );
		t( "{$loc} \"{$en}\" reads \"{$w[$k]}\"", $got === $w[ $k ], $got );
	}
	t( "en \"{$en}\": as before", $en === $at( 'en_US', false, function () use ( $vrf, $k, $en ) { return $vrf( $k, $en ); } ) );
	t( "ar without the pack \"{$en}\": English whole", $en === $at( 'ar', false, function () use ( $vrf, $k, $en ) { return $vrf( $k, $en ); } ) );
}
$keep = $GLOBALS['efb_ar'];
unset( $GLOBALS['efb_ar']['Please Wait'] );
t( 'a pack without "Please Wait": the English phrase whole (never "Send code (0:58)", which says something else)', 'Resend in %s' === $at( 'ar', true, function () use ( $vrf ) { return $vrf( 'vrfResendIn', 'Resend in %s' ); } ) );
$GLOBALS['efb_ar'] = $keep;
t( 'the pack\'s (or the owner\'s) own label is kept', 'کد پیامک‌شده' === $at( 'fa_IR', false, function () { return emsfb_vrf_phrase_efb( 'vrfCodeLabel', 'کد پیامک‌شده' ); } ) );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/functions.php' );
t( 'the phrase system\'s vrfCodeLabel goes through emsfb_vrf_phrase_efb()', (bool) preg_match( '/"vrfCodeLabel" => \$state && isset\(\$ac->text->vrfCodeLabel\) \? \$ac->text->vrfCodeLabel : emsfb_vrf_phrase_efb\(\'vrfCodeLabel\'/', $src ) );

// ---- "1 entry moved back from spam."
$P = array( 'other' => esc_html( '%s entries moved back from spam.' ), 'one' => esc_html( '%s entry moved back from spam.' ), 'en' => 1 );
$mv = function () use ( $P ) { return emsfb_plural_or_existing_efb( 'entMarkedNotSpam', $P ); };
foreach ( array( 'fa_IR' => $fa, 'ar' => $ar ) as $loc => $x ) {
	$want = $x( 'Responses' ) . ': %s — ' . $x( 'Carried over' ) . ' («Spam» › «' . $x( 'All' ) . '»)';
	$o = $at( $loc, true, $mv );
	t( "{$loc} \"1 entry moved back from spam.\" reads \"{$want}\": moved, and from Spam", array( 'other' => esc_html( $want ) ) === $o, $o );
}
unset( $GLOBALS['efb_ar']['Carried over'] );
$o = $at( 'ar', true, $mv );
t( 'a pack without "Carried over" names the action done ("' . $ar( 'Done' ) . ': «Not spam» — ' . $ar( 'Responses' ) . ': %s")', array( 'other' => esc_html( $ar( 'Done' ) . ': «Not spam» — ' . $ar( 'Responses' ) . ': %s' ) ) === $o, $o );
$GLOBALS['efb_ar'] = $keep;
t( 'en "moved back from spam": as before', $P === $at( 'en_US', false, $mv ) );
t( 'ar without the pack: as before (English)', $P === $at( 'ar', false, $mv ) );

// ---- the held-spam notice
$held = function () { ob_start(); \Emsfb\Spam_Notice::render_held(); return (string) ob_get_clean(); };
$h = $at( 'fa_IR', false, $held );
$want = $fa( 'Spam risk' ) . ' — ' . $fa( 'Responses' ) . ': ۳. ' . $fa( 'Reason' ) . ': ' . $lab( 'Sent too fast' ) . '. ' . $fa( 'What you can do now' ) . ': ' . $lab( $fa( 'View' ) ) . ' › ' . $lab( 'Not spam' ) . '.';
t( 'fa held: the English labels are in <bdi> and kept on one line; the count is "۳"', $first_p( $h ) === $want, $first_p( $h ) );
$h = $at( 'ar', true, $held );
$want = $ar( 'Spam risk' ) . ' — ' . $ar( 'Responses' ) . ': ٣. ' . $ar( 'Reason' ) . ': ' . $lab( 'Sent too fast' ) . '. ' . $ar( 'What you can do now' ) . ': ' . $lab( $ar( 'View' ) ) . ' › ' . $lab( 'Not spam' ) . '.';
t( 'ar (pack) held: the same, the count is "٣"', $first_p( $h ) === $want, $first_p( $h ) );
$EN3 = '3 answers were held as possible spam: they were sent faster than the minimum time. Review them and choose Not spam to send their notifications.';
t( 'en held: byte for byte as before', $first_p( $at( 'en_US', false, $held ) ) === $EN3, $first_p( $at( 'en_US', false, $held ) ) );
t( 'ar without the pack held: the English sentence with its own digits', $first_p( $at( 'ar', false, $held ) ) === $EN3 );
$GLOBALS['efb_held'] = array( array( 'form_id' => 5, 'n' => 1200, 'top' => 9 ), array( 'form_id' => 6, 'n' => 1, 'top' => 8 ) );
$h = $plain( $at( 'fa_IR', false, $held ) );
t( 'fa held, two forms: the buttons\' counts use the page\'s digits too ("Contact (۱,۲۰۰)", "Contact (۱)")', false !== strpos( $h, 'Contact (۱,۲۰۰)' ) && false !== strpos( $h, 'Contact (۱)' ) && ! preg_match( '/[0-9]/', $h ), $h );
$h = $plain( $at( 'en_US', false, $held ) );
t( 'en held, two forms: as before ("Contact (1,200)")', false !== strpos( $h, 'Contact (1,200)' ) && false !== strpos( $h, '1,201 answers were held' ), $h );
$GLOBALS['efb_custom'] = array( 'entNotSpam' => 'این پاسخ هرزنامه نیست و باید به فهرست پاسخ‌ها برگردد' );
$h = $first_p( $at( 'fa_IR', false, $held ) );
t( 'a long label (an owner\'s own wording) may wrap: it never widens a phone\'s screen', false === strpos( $h, 'nowrap">«<bdi>این پاسخ' ) && false !== strpos( $h, '«<bdi>این پاسخ' ), $h );
$GLOBALS['efb_custom'] = array( 'entNotSpam' => '<b onclick="x">Nope</b>' );
$h = $first_p( $at( 'fa_IR', false, $held ) );
t( 'a label is escaped (an owner\'s own wording with markup)', false === strpos( $h, '<b onclick' ) && false !== strpos( $h, '&lt;b onclick' ), $h );
$GLOBALS['efb_custom'] = array();
$GLOBALS['efb_held'] = array( array( 'form_id' => 5, 'n' => 3, 'top' => 9 ) );

// ---- the retry queue
$job = function ( $id, $ch ) { return array( 'id' => $id, 'form_id' => 5, 'track' => 'EFX', 'channel' => $ch, 'dest' => $ch === 'webhook' ? 'https://hooks.example.test/a' : 'owner@example.test', 'attempts' => 0, 'updated' => 1, 'last_error' => '' ); };
$notice = function () { ob_start(); \Emsfb\Notify_Queue::render_notice(); return (string) ob_get_clean(); };
$GLOBALS['efb_rows'] = array( 'failed' => array(), 'late' => array( $job( 1, 'email' ), $job( 2, 'email' ) ) );
$h = $first_p( $at( 'fa_IR', false, $notice ) );
t( 'fa late: the count is "۲", the button it names in <bdi> on one line', 0 === strpos( $h, $fa( 'Delivery is taking longer than expected' ) . ': ۲. ' ) && false !== strpos( $h, $fa( 'What you can do now' ) . ': ' . $lab( $fa( 'Try again' ) ) . '.' ), $h );
$h = $first_p( $at( 'ar', true, $notice ) );
t( 'ar (pack) late: the count is "٢"', 0 === strpos( $h, $ar( 'Delivery is taking longer than expected' ) . ': ٢. ' ) && false !== strpos( $h, $lab( $ar( 'Try again' ) ) ), $h );
t( 'en late: byte for byte as before', $first_p( $at( 'en_US', false, $notice ) ) === '2 notifications have been waiting for more than an hour. Scheduled tasks (WP-Cron) on this site do not seem to run, so they were not sent. The entries are saved; you can send them now.', $first_p( $at( 'en_US', false, $notice ) ) );
$GLOBALS['efb_rows']['late'][] = $job( 3, 'webhook' );
$h = $first_p( $at( 'fa_IR', false, $notice ) );
t( 'fa late e-mail + webhook: the count is "۳"', false !== strpos( $h, '): ۳. ' ) && ! preg_match( '/[0-9]/', $plain( $h ) ), $h );
$GLOBALS['efb_rows'] = array( 'failed' => array( $job( 4, 'email' ) ), 'late' => array() );
$h = $first_p( $at( 'fa_IR', false, $notice ) );
t( 'fa failed: the count is "۱", the button it names on one line', 0 === strpos( $h, $fa( 'Not delivered' ) . ': ۱. ' ) && false !== strpos( $h, $lab( $fa( 'Try again' ) ) ), $h );
t( 'en failed: byte for byte as before', $first_p( $at( 'en_US', false, $notice ) ) === '1 notification could not be delivered, even after several tries. The entry is saved; you can try again or contact the person yourself.' );
$GLOBALS['efb_rows'] = array( 'failed' => array(), 'late' => array() );

foreach ( array( 'held' => 'پاسخ‌ها: ۳', 'queue' => 'تحویل نشده: ۱' ) as $k => $w ) {
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . $k . ' 2>&1' );
	t( "the {$k} notice first on a page (functions.php not loaded yet): no error", false !== strpos( $out, 'CHILD-OK' ) && false !== strpos( $out, $w ), substr( $out, 0, 300 ) );
}

// ---- the toast draws such labels the same way (entries-efb.js)
$ent = (string) file_get_contents( dirname( __DIR__ ) . '/includes/admin/assets/js/entries-efb.js' );
t( 'entries-efb.js: the toast keeps a quoted label in <bdi> on one line', (bool) preg_match( '/function toast\(text, undo\) \{[\s\S]{0,700}white-space:nowrap[\s\S]{0,60}<bdi>/', $ent ) );

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
