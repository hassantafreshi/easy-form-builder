<?php
/**
 * QA r18 U2 (r17 critic, item 4; decision 22): phrases that a Persian visitor or owner still read in English, because
 * they are newer than the language pack. Through the phrase system they now fall back to existing, already translated
 * phrases (emsfb_phrase_or_existing_efb()) until the pack has the newer ones. No translation files. The plugin's real
 * fa_IR translations (languages/) are used, plus the five WordPress fa_IR strings named below.
 *  - Verification: "That code is not correct. %s attempts left.", "You have received the most codes allowed for
 *    today…", "Too many code requests…" and the "4 min" / "22 h 39 min" waits;
 *  - the visitor's thank-you texts stored in English ("Done", "Thank you", "Confirmation Code", …): the page gets
 *    their translations (emsfb_tnx_defaults_efb()); a text the owner wrote stays as written;
 *  - "N answers were held as possible spam" (and its Review button, and the "Possible spam" badge);
 *  - the retry-queue notice's late line names the right channel: the Persian "e-mail delivery" phrase only when
 *    every late job is an e-mail; a webhook says "Waiting for delivery" and names the channel, in every language;
 *  - en_US: everything exactly as before; ar (no plugin translation yet): the English sentences whole.
 *
 * Run: php tests/test-phrase-existing-r18.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.4.0' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );

// The plugin's own fa_IR translations.
$GLOBALS['efb_po'] = array();
$po = file_get_contents( dirname( __DIR__ ) . '/languages/easy-form-builder-fa_IR.po' );
preg_match_all( '/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', $po, $mm, PREG_SET_ORDER );
foreach ( $mm as $m ) { if ( '' !== $m[2] ) $GLOBALS['efb_po'][ stripcslashes( $m[1] ) ] = stripcslashes( $m[2] ); }
// WordPress' own fa_IR (front end, "default" domain): human_time_diff()'s units.
$GLOBALS['efb_wp'] = array( 'fa_IR' => array( '%s hours' => '%s ساعت', '%s minutes' => '%s دقیقه' ), 'ar' => array( '%s hours' => '%s ساعة', '%s minutes' => '%s دقائق' ) );
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function get_locale() { return $GLOBALS['efb_loc']; }
function wp_get_list_item_separator() { return 'fa_IR' === $GLOBALS['efb_loc'] ? '، ' : ', '; }
function __( $t, $d = 'default' ) {
	$l = $GLOBALS['efb_loc'];
	if ( 'default' === $d ) return isset( $GLOBALS['efb_wp'][ $l ][ $t ] ) ? $GLOBALS['efb_wp'][ $l ][ $t ] : $t;
	return 'fa_IR' === $l && isset( $GLOBALS['efb_po'][ $t ] ) ? $GLOBALS['efb_po'][ $t ] : $t;
}
function _n( $s, $p, $n, $d = 'default' ) { return __( 1 === (int) $n ? $s : $p, $d ); }
class Efb_Wp_Translations_Stub { public function translate_plural( $s, $p, $n ) { return __( 1 === (int) $n ? $s : $p, 'default' ); } }
function get_translations_for_domain( $d ) { return new Efb_Wp_Translations_Stub(); }
function number_format_i18n( $n ) { return 'fa_IR' === $GLOBALS['efb_loc'] ? strtr( (string) $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴' ) ) : (string) $n; }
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
$GLOBALS['efb_custom'] = array();
class Efb_Text_Stub { public function text_efb( $keys ) { $o = array(); foreach ( $keys as $k ) if ( isset( $GLOBALS['efb_custom'][ $k ] ) ) $o[ $k ] = $GLOBALS['efb_custom'][ $k ]; return $o; } }
function get_efbFunction() { return new Efb_Text_Stub(); }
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
require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-notify-queue.php';
// Spam::held() as the notice reads it: 3 answers of form 5.
eval( 'namespace Emsfb; class Spam { public static function held($since = 0) { return array(array("form_id" => 5, "n" => 3, "top" => 9)); } }' );
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-spam-notice.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
$fa = function ( $en ) { return $GLOBALS['efb_po'][ $en ]; };
$ok_fn = function_exists( 'emsfb_vrf_phrase_efb' ) && function_exists( 'emsfb_tnx_defaults_efb' );
t( 'set-up: the helpers exist (emsfb_vrf_phrase_efb, emsfb_tnx_defaults_efb)', $ok_fn );
$vrf = function ( $k, $en, $loc ) { $GLOBALS['efb_loc'] = $loc; return function_exists( 'emsfb_vrf_phrase_efb' ) ? emsfb_vrf_phrase_efb( $k, esc_html( __( $en, 'easy-form-builder' ) ) ) : esc_html( __( $en, 'easy-form-builder' ) ); };

// ---- Verification
$EN = array(
	'vrfWrong' => 'That code is not correct. %s attempts left.',
	'vrfLimitDay' => 'You have received the most codes allowed for today. Please try again tomorrow, in %s.',
	'vrfLimit' => 'Too many code requests. Please try again in %s.',
	'vrfMin' => '%s min',
	'vrfHMin' => '%1$s h %2$s min',
);
$w = $vrf( 'vrfWrong', $EN['vrfWrong'], 'fa_IR' );
// QA r19 U4: the number is said to be the most tries left ("(حداکثر %s)").
t( 'fa: wrong code in Persian ("کد تأیید نامعتبر است. تلاش دوباره (حداکثر %s)"), %s kept for the attempts left', $w === $fa( 'Invalid Confirmation Code.' ) . ' ' . $fa( 'Try again' ) . ' (' . $fa( 'Max' ) . ' %s)', $w );
$d = $vrf( 'vrfLimitDay', $EN['vrfLimitDay'], 'fa_IR' );
t( 'fa: no more codes today in Persian, %s kept for the time left', $d === $fa( 'Rate limit exceeded. Please try again later.' ) . ' (%s)', $d );
$l = $vrf( 'vrfLimit', $EN['vrfLimit'], 'fa_IR' );
t( 'fa: too many code requests in Persian, %s kept', $l === $fa( 'Too many requests. Please try again shortly.' ) . ' (%s)', $l );
$mn = $vrf( 'vrfMin', $EN['vrfMin'], 'fa_IR' );
$hm = $vrf( 'vrfHMin', $EN['vrfHMin'], 'fa_IR' );
t( 'fa: the waits in Persian ("%s دقیقه", "%1$s ساعت %2$s دقیقه")', $mn === '%s دقیقه' && $hm === '%1$s ساعت %2$s دقیقه', array( $mn, $hm ) );
t( 'fa: the whole day-limit line reads "... (۲۱ ساعت ۳۰ دقیقه)" once filled', str_replace( '%s', sprintf( $hm, '۲۱', '۳۰' ), $d ) === $fa( 'Rate limit exceeded. Please try again later.' ) . ' (۲۱ ساعت ۳۰ دقیقه)' );
foreach ( $EN as $k => $en ) {
	t( "en: {$k} exactly as before", $vrf( $k, $en, 'en_US' ) === esc_html( $en ) );
	t( "ar (no plugin translation yet): {$k} stays whole English (no Arabic unit inside an English sentence)", $vrf( $k, $en, 'ar' ) === esc_html( $en ), $vrf( $k, $en, 'ar' ) );
}
$GLOBALS['efb_loc'] = 'fa_IR';
t( 'fa: a phrase the pack translates is not touched', function_exists( 'emsfb_vrf_phrase_efb' ) && emsfb_vrf_phrase_efb( 'vrfWrong', 'متن خود مدیر %s' ) === 'متن خود مدیر %s' );

// ---- Thank-you texts stored in English
$GLOBALS['efb_loc'] = 'fa_IR';
$map = function_exists( 'emsfb_tnx_defaults_efb' ) ? emsfb_tnx_defaults_efb() : array();
t( 'fa: "Done", "Thank you", "Confirmation Code" have their Persian', isset( $map['Done'], $map['Thank you'], $map['Confirmation Code'] ) && $map['Done'] === $fa( 'Done' ) && $map['Thank you'] === $fa( 'Thank you' ) && $map['Confirmation Code'] === $fa( 'Confirmation Code' ), $map );
t( 'fa: the builder\'s own defaults too ("You\'re all done", escaped as the builder stores it, and "Thanks for filling out the form.")', isset( $map["You're all done"], $map['You&#039;re all done'], $map['Thanks for filling out the form.'] ) && $map['You&#039;re all done'] === esc_html( $fa( "You're all done" ) ), $map );
t( 'fa: only English defaults are in the map (a text the owner wrote is never replaced)', ! isset( $map['Thanks!'] ) && ! isset( $map[''] ) );
$GLOBALS['efb_loc'] = 'en_US';
t( 'en: no map (English forms as before)', function_exists( 'emsfb_tnx_defaults_efb' ) && array() === emsfb_tnx_defaults_efb() );
$GLOBALS['efb_loc'] = 'ar';
t( 'ar: no map while the plugin has no Arabic (the English texts stay whole)', function_exists( 'emsfb_tnx_defaults_efb' ) && array() === emsfb_tnx_defaults_efb() );

// ---- "N answers were held as possible spam"
$held = function ( $loc ) { $GLOBALS['efb_loc'] = $loc; ob_start(); \Emsfb\Spam_Notice::render_held(); return (string) ob_get_clean(); };
$h = $held( 'fa_IR' );
t( 'fa: the held notice reads in Persian ("خطر هرزنامه — پاسخ‌ها: ۳")', false !== strpos( $h, esc_html( $fa( 'Spam risk' ) . ' — ' . $fa( 'Responses' ) . ': ۳' ) ), $h );
t( 'fa: its button reads "' . $fa( 'View' ) . '"', false !== strpos( $h, '<bdi>' . esc_html( $fa( 'View' ) ) . '</bdi>' ), $h );
t( 'fa: no English sentence left in the held notice', false === strpos( $h, 'held as possible spam' ) && false === strpos( $h, '>Review<' ), $h );
$h = $held( 'en_US' );
t( 'en: the held notice as before', false !== strpos( $h, '3 answers were held as possible spam: they were sent faster than the minimum time.' ) && false !== strpos( $h, '<bdi>Review</bdi>' ), $h );
$h = $held( 'ar' );
t( 'ar: the English sentence whole', false !== strpos( $h, '3 answers were held as possible spam: they were sent faster than the minimum time.' ) );
$GLOBALS['efb_custom'] = array( 'spamReview' => 'بازبینی' );
t( 'the owner\'s own wording of the button is kept', false !== strpos( $held( 'fa_IR' ), '<bdi>بازبینی</bdi>' ) );
$GLOBALS['efb_custom'] = array();
if ( function_exists( 'emsfb_vrf_phrase_efb' ) ) {
	$GLOBALS['efb_loc'] = 'fa_IR';
	t( 'fa: the "Possible spam" badge reads "' . $fa( 'Spam risk' ) . '"', emsfb_vrf_phrase_efb( 'entPossSpam', 'Possible spam' ) === $fa( 'Spam risk' ) );
	$GLOBALS['efb_loc'] = 'en_US';
	t( 'en: the badge as before', emsfb_vrf_phrase_efb( 'entPossSpam', 'Possible spam' ) === 'Possible spam' );
}

// ---- Queue notice: the late line names the right channel
$notice = function ( $loc ) { $GLOBALS['efb_loc'] = $loc; ob_start(); \Emsfb\Notify_Queue::render_notice(); return (string) ob_get_clean(); };
$job = function ( $id, $ch ) { return array( 'id' => $id, 'form_id' => 5, 'track' => 'EF' . $id, 'channel' => $ch, 'dest' => $ch === 'webhook' ? 'https://hooks.example.test/a' : 'owner@example.test', 'attempts' => 0, 'updated' => 1, 'last_error' => '' ); };
$late_line = function ( $h ) { return preg_match( '/data-efb-nq-late="\d+">([^<]*)</', $h, $m ) ? html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) : ''; };
$GLOBALS['efb_rows'] = array( 'failed' => array(), 'late' => array( $job( 1, 'webhook' ) ) );
$line = $late_line( $notice( 'fa_IR' ) );
t( 'fa, a late webhook: the line does not say "e-mail delivery"', '' !== $line && false === strpos( $line, 'ایمیل' ), $line );
// QA r19 U1: the late line goes on with why and what to do (test-phrase-existing-r19.php); its start is checked here.
t( 'fa, a late webhook: "' . $fa( 'Waiting for Delivery' ) . ' (Webhook): ۱. …"', 0 === strpos( $line, $fa( 'Waiting for Delivery' ) . ' (Webhook): ۱. ' ) && false !== strpos( $line, $fa( 'Everything is saved' ) . '.' ), $line );
$GLOBALS['efb_rows']['late'] = array( $job( 1, 'webhook' ), $job( 2, 'email' ) );
$line = $late_line( $notice( 'fa_IR' ) );
t( 'fa, a late webhook and e-mail: both channels named', 0 === strpos( $line, $fa( 'Waiting for Delivery' ) . ' (' . $fa( 'Email' ) . '، Webhook): ۲. ' ) && false !== strpos( $line, $fa( 'Everything is saved' ) . '.' ), $line );
$GLOBALS['efb_rows']['late'] = array( $job( 2, 'email' ) );
$line = $late_line( $notice( 'fa_IR' ) );
t( 'fa, only late e-mails: the e-mail delivery line as before', 0 === strpos( $line, $fa( 'Delivery is taking longer than expected' ) . ': ۱. ' ) && false !== strpos( $line, $fa( 'Everything is saved' ) . '.' ), $line );
$GLOBALS['efb_rows']['late'] = array( $job( 1, 'webhook' ) );
$line = $late_line( $notice( 'en_US' ) );
t( 'en, a late webhook: the sentence as before (it names no channel; the list says Webhook)', 0 === strpos( $line, '1 notification has been waiting for more than an hour.' ), $line );
$line = $late_line( $notice( 'ar' ) );
t( 'ar, a late webhook: the English sentence whole', 0 === strpos( $line, '1 notification has been waiting for more than an hour.' ), $line );
$GLOBALS['efb_rows'] = array( 'failed' => array(), 'late' => array() );

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
