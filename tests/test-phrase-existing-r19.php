<?php
/**
 * QA r19 U1, U2, U4 (r18 critic, item 4; decision 22): what a Persian owner or visitor still read in English, or read
 * in a Persian line that had lost half its meaning. Said with existing, already translated phrases
 * (emsfb_phrase_or_existing_efb()) until the language pack has the newer ones; no translation files. The plugin's real
 * fa_IR translations (languages/) are used, plus the few WordPress fa_IR strings named below.
 *  U1 - the held-spam notice says WHY (sent too fast; the label the owner sees on the entry) and WHAT TO DO (open
 *       the answers, then the "Not spam" button, as it is labelled on the Entries screen); the retry-queue notice
 *       says WHY a job is late (WordPress' own "A scheduled event is late", WP-Cron) and WHAT TO DO (its "Try
 *       again" button), and a failed job says what to do too;
 *  U2 - verification: "Send code", "Verify", "Resend code", "Resend in %s", "We emailed a %1$s-digit code to
 *       %2$s…"; "Remind me in 7 days"; "1 entry moved back from spam."; "Showing %1$s–%2$s of %3$s";
 *       "%s Toman";
 *  U4 - the wrong-code line says the number is the most tries left ("(حداکثر ۴)"), not just "(۴)".
 *  en_US: every line exactly as before; ar without the plugin's Arabic: the English sentences whole.
 *
 * Run: php tests/test-phrase-existing-r19.php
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
$GLOBALS['efb_loc'] = 'fa_IR';
function determine_locale() { return $GLOBALS['efb_loc']; }
function get_locale() { return $GLOBALS['efb_loc']; }
function get_user_locale() { return $GLOBALS['efb_loc']; }
function wp_get_list_item_separator() { return 'fa_IR' === $GLOBALS['efb_loc'] ? '، ' : ', '; }
function __( $t, $d = 'default' ) {
	$l = $GLOBALS['efb_loc'];
	if ( 'default' === $d ) return isset( $GLOBALS['efb_wp'][ $l ][ $t ] ) ? $GLOBALS['efb_wp'][ $l ][ $t ] : $t;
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
function number_format_i18n( $n ) { return 'fa_IR' === $GLOBALS['efb_loc'] ? strtr( (string) $n, array( '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹' ) ) : (string) $n; }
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
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-notices.php';
$GLOBALS['efb_held'] = array( array( 'form_id' => 5, 'n' => 3, 'top' => 9 ) );
eval( 'namespace Emsfb; class Spam { public static function held($since = 0) { return $GLOBALS["efb_held"]; } }' );
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-spam-notice.php';

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
$fa = function ( $en ) { return $GLOBALS['efb_po'][ $en ]; };
$WP_LATE = 'زمان‌بندی یک رویداد دیر شده است';
$plain = function ( $h ) { return html_entity_decode( strip_tags( preg_replace( '#<script\b.*?</script>#s', '', str_replace( '</p>', "</p>\n", $h ) ) ), ENT_QUOTES, 'UTF-8' ); };
$has = function ( $fn ) { return function_exists( $fn ); };
if ( ! function_exists( 'emsfb_plural_or_existing_efb' ) ) { function emsfb_plural_or_existing_efb( $k, $o ) { return $o; } $GLOBALS['efb_missing'][] = 'emsfb_plural_or_existing_efb'; }
if ( ! function_exists( 'emsfb_toman_phrase_efb' ) ) { function emsfb_toman_phrase_efb( $p ) { return $p; } $GLOBALS['efb_missing'][] = 'emsfb_toman_phrase_efb'; }

// The existing phrases this test builds on are really translated in the plugin's fa_IR file.
t( 'set-up: the helpers exist (emsfb_plural_or_existing_efb, emsfb_toman_phrase_efb)', empty( $GLOBALS['efb_missing'] ), isset( $GLOBALS['efb_missing'] ) ? $GLOBALS['efb_missing'] : '' );
foreach ( array( 'Reason', 'What you can do now', 'Try again', 'View', 'Spam risk', 'Responses', 'Everything is saved', 'Not delivered', 'Delivery is taking longer than expected', 'Waiting for Delivery', 'Invalid Confirmation Code.', 'Max', 'Send', 'Code', 'verify', 'The email has just been sent. If it is not in your inbox, check the spam folder.', 'Email', 'Remind me later', '%s days', 'Done', 'Total', 'Amount in Toman' ) as $en ) {
	t( "set-up: \"{$en}\" has its Persian in languages/", isset( $GLOBALS['efb_po'][ $en ] ) && $GLOBALS['efb_po'][ $en ] !== $en );
}

// ---- U1: held as possible spam
$held = function ( $loc ) { $GLOBALS['efb_loc'] = $loc; ob_start(); \Emsfb\Spam_Notice::render_held(); return (string) ob_get_clean(); };
$h = $plain( $held( 'fa_IR' ) );
t( 'U1 fa held: still starts "' . $fa( 'Spam risk' ) . ' — ' . $fa( 'Responses' ) . ': ۳"', false !== strpos( $h, $fa( 'Spam risk' ) . ' — ' . $fa( 'Responses' ) . ': ۳' ), $h );
t( 'U1 fa held: says WHY ("' . $fa( 'Reason' ) . ': «Sent too fast»", the label the entry carries)', false !== strpos( $h, $fa( 'Reason' ) . ': «Sent too fast»' ), $h );
t( 'U1 fa held: says WHAT TO DO ("' . $fa( 'What you can do now' ) . ': «' . $fa( 'View' ) . '» › «Not spam»")', false !== strpos( $h, $fa( 'What you can do now' ) . ': «' . $fa( 'View' ) . '» › «Not spam»' ), $h );
t( 'U1 fa held: no English sentence', false === strpos( $h, 'held as possible spam' ), $h );
$GLOBALS['efb_custom'] = array( 'entNotSpam' => 'هرزنامه نیست', 'spamR_too_fast' => 'ارسال خیلی سریع' );
$h = $plain( $held( 'fa_IR' ) );
t( 'U1 fa held: the labels follow the Entries screen (an owner\'s or a later pack\'s wording)', false !== strpos( $h, '«ارسال خیلی سریع»' ) && false !== strpos( $h, '» › «هرزنامه نیست»' ), $h );
$GLOBALS['efb_custom'] = array();
$GLOBALS['efb_held'] = array( array( 'form_id' => 5, 'n' => 2, 'top' => 9 ), array( 'form_id' => 6, 'n' => 1, 'top' => 8 ) );
$h = $plain( $held( 'fa_IR' ) );
t( 'U1 fa held, two forms (the buttons are the forms\' names): what to do names "Not spam" only', false !== strpos( $h, $fa( 'What you can do now' ) . ': «Not spam»' ) && false === strpos( $h, '«' . $fa( 'View' ) . '»' ), $h );
$GLOBALS['efb_held'] = array( array( 'form_id' => 5, 'n' => 3, 'top' => 9 ) );
$h = $plain( $held( 'en_US' ) );
t( 'U1 en held: exactly as before', false !== strpos( $h, '3 answers were held as possible spam: they were sent faster than the minimum time. Review them and choose Not spam to send their notifications.' ) && false === strpos( $h, '«' ), $h );
$h = $plain( $held( 'ar' ) );
t( 'U1 ar held (no plugin Arabic): the English sentence whole', false !== strpos( $h, '3 answers were held as possible spam: they were sent faster than the minimum time.' ) && false === strpos( $h, '«' ), $h );

// ---- U1: retry queue, late and failed
$notice = function ( $loc ) { $GLOBALS['efb_loc'] = $loc; ob_start(); \Emsfb\Notify_Queue::render_notice(); return (string) ob_get_clean(); };
$job = function ( $id, $ch ) { return array( 'id' => $id, 'form_id' => 5, 'track' => 'EF' . $id, 'channel' => $ch, 'dest' => $ch === 'webhook' ? 'https://hooks.example.test/a' : 'owner@example.test', 'attempts' => 0, 'updated' => 1, 'last_error' => '' ); };
$late_line = function ( $h ) { return preg_match( '/data-efb-nq-late="\d+">(.*?)<\/p>/s', $h, $m ) ? html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) : ''; };
$fail_line = function ( $h ) { return preg_match( '/<p style="unicode-bidi:plaintext">(.*?)<\/p>/s', $h, $m ) ? html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) : ''; };
$why = $fa( 'Reason' ) . ': ' . $WP_LATE . ' (WP-Cron).';
$todo = $fa( 'What you can do now' ) . ': «' . $fa( 'Try again' ) . '».';
$GLOBALS['efb_rows'] = array( 'failed' => array(), 'late' => array( $job( 2, 'email' ) ) );
$line = $late_line( $notice( 'fa_IR' ) );
t( 'U1 fa late e-mail: "' . $fa( 'Delivery is taking longer than expected' ) . ': ۱. … " says WHY (WordPress\' "A scheduled event is late", WP-Cron)', 0 === strpos( $line, $fa( 'Delivery is taking longer than expected' ) . ': ۱.' ) && false !== strpos( $line, $why ), $line );
t( 'U1 fa late e-mail: says the entry is saved and WHAT TO DO (the "' . $fa( 'Try again' ) . '" button)', false !== strpos( $line, $fa( 'Everything is saved' ) . '.' ) && false !== strpos( $line, $todo ), $line );
$GLOBALS['efb_rows']['late'] = array( $job( 1, 'webhook' ), $job( 2, 'email' ) );
$line = $late_line( $notice( 'fa_IR' ) );
t( 'U1 fa late webhook + e-mail: both channels named, with WHY and WHAT TO DO', 0 === strpos( $line, $fa( 'Waiting for Delivery' ) . ' (' . $fa( 'Email' ) . '، Webhook): ۲.' ) && false !== strpos( $line, $why ) && false !== strpos( $line, $todo ), $line );
$GLOBALS['efb_wp']['fa_IR']['A scheduled event is late'] = 'A scheduled event is late';
$line = $late_line( $notice( 'fa_IR' ) );
t( 'U1 fa late, WordPress without that phrase in Persian: WHY is still "' . $fa( 'Reason' ) . ': WP-Cron" (never an English sentence inside)', false !== strpos( $line, $fa( 'Reason' ) . ': WP-Cron.' ) && false === strpos( $line, 'scheduled' ), $line );
$GLOBALS['efb_wp']['fa_IR']['A scheduled event is late'] = $WP_LATE;
$line = $late_line( $notice( 'en_US' ) );
t( 'U1 en late: exactly as before', 0 === strpos( $line, '2 notifications have been waiting for more than an hour. Scheduled tasks (WP-Cron) on this site do not seem to run, so they were not sent. The entries are saved; you can send them now.' ) && false === strpos( $line, '«' ), $line );
t( 'U1 ar late (no plugin Arabic): the English sentence whole', 0 === strpos( $late_line( $notice( 'ar' ) ), '2 notifications have been waiting for more than an hour.' ) );
$GLOBALS['efb_rows'] = array( 'failed' => array( $job( 3, 'email' ) ), 'late' => array() );
$line = $fail_line( $notice( 'fa_IR' ) );
t( 'U1 fa failed: "' . $fa( 'Not delivered' ) . ': ۱. ' . $fa( 'Everything is saved' ) . '." and WHAT TO DO', 0 === strpos( $line, $fa( 'Not delivered' ) . ': ۱. ' . $fa( 'Everything is saved' ) . '.' ) && false !== strpos( $line, $todo ), $line );
t( 'U1 en failed: exactly as before', $fail_line( $notice( 'en_US' ) ) === '1 notification could not be delivered, even after several tries. The entry is saved; you can try again or contact the person yourself.' );
$GLOBALS['efb_rows'] = array( 'failed' => array(), 'late' => array() );

// ---- U2 / U4: verification, through the phrase system's fallback (emsfb_vrf_phrase_efb())
$vrf = function ( $k, $en, $loc ) { $GLOBALS['efb_loc'] = $loc; return emsfb_vrf_phrase_efb( $k, esc_html( __( $en, 'easy-form-builder' ) ) ); };
$EN = array(
	'vrfSend' => 'Send code',
	'vrfVerify' => 'Verify',
	'vrfResend' => 'Resend code',
	'vrfResendIn' => 'Resend in %s',
	'vrfSentEmail' => 'We emailed a %1$s-digit code to %2$s. Check your spam folder too.',
	'vrfWrong' => 'That code is not correct. %s attempts left.',
);
$W = array(
	'vrfSend' => $fa( 'Send' ) . ' ' . $fa( 'Code' ),
	'vrfVerify' => $fa( 'verify' ),
	// QA r20 U3: "again" is said, and the countdown reads as a wait (tests/test-phrase-existing-r20.php).
	'vrfResend' => $fa( 'Send' ) . ' ' . $fa( 'Code' ) . ' (' . $fa( 'Try again' ) . ')',
	'vrfResendIn' => $fa( 'Send' ) . ' ' . $fa( 'Code' ) . ' (' . $fa( 'Try again' ) . ') — ' . $fa( 'Please Wait' ) . ': %s',
	'vrfSentEmail' => $fa( 'The email has just been sent. If it is not in your inbox, check the spam folder.' ) . ' (' . $fa( 'Email' ) . ': %2$s)',
	'vrfWrong' => $fa( 'Invalid Confirmation Code.' ) . ' ' . $fa( 'Try again' ) . ' (' . $fa( 'Max' ) . ' %s)',
);
foreach ( $EN as $k => $en ) {
	$got = html_entity_decode( $vrf( $k, $en, 'fa_IR' ), ENT_QUOTES, 'UTF-8' );
	t( "U2 fa {$k}: \"{$W[$k]}\"", $got === $W[ $k ], $got );
	t( "U2 en {$k}: exactly as before", $vrf( $k, $en, 'en_US' ) === esc_html( $en ) );
	t( "U2 ar {$k} (no plugin Arabic): English whole", $vrf( $k, $en, 'ar' ) === esc_html( $en ) );
}
$GLOBALS['efb_loc'] = 'fa_IR';
t( 'U2 fa: a phrase the pack (or the owner) has is not touched', emsfb_vrf_phrase_efb( 'vrfSend', 'کد را بفرست' ) === 'کد را بفرست' );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/functions.php' );
foreach ( array( 'vrfSend', 'vrfVerify', 'vrfResend', 'vrfResendIn', 'vrfSentEmail', 'entShowingXY' ) as $k ) {
	t( "U2: the phrase system's {$k} goes through emsfb_vrf_phrase_efb()", (bool) preg_match( '/"' . $k . '" => \$state && isset\(\$ac->text->' . $k . '\) \? \$ac->text->' . $k . ' : emsfb_vrf_phrase_efb\(\'' . $k . '\'/', $src ) );
}

// ---- U2: entries list
$sh = function ( $loc ) { $GLOBALS['efb_loc'] = $loc; return emsfb_vrf_phrase_efb( 'entShowingXY', esc_html( __( 'Showing %1$s–%2$s of %3$s', 'easy-form-builder' ) ) ); };
t( 'U2 fa "Showing %1$s–%2$s of %3$s": "' . $fa( 'View' ) . ' %1$s–%2$s (' . $fa( 'Total' ) . ': %3$s)"', html_entity_decode( $sh( 'fa_IR' ), ENT_QUOTES, 'UTF-8' ) === $fa( 'View' ) . ' %1$s–%2$s (' . $fa( 'Total' ) . ': %3$s)', $sh( 'fa_IR' ) );
t( 'U2 en "Showing …": as before', $sh( 'en_US' ) === esc_html( 'Showing %1$s–%2$s of %3$s' ) );
$GLOBALS['efb_loc'] = 'fa_IR';
$p = array( 'singular' => '%s entry moved back from spam.', 'plural' => '%s entries moved back from spam.' );
$o = emsfb_plural_or_existing_efb( 'entMarkedNotSpam', array( 'other' => esc_html( $p['plural'] ), 'one' => esc_html( $p['singular'] ), 'en' => 1 ) );
// QA r20 U3: it says what happened (moved, from Spam to All), not only "Done".
$mv = $fa( 'Responses' ) . ': %s — ' . $fa( 'Carried over' ) . ' («Spam» › «' . $fa( 'All' ) . '»)';
t( 'U2 fa "1 entry moved back from spam.": "' . $mv . '" for every count', array( 'other' => esc_html( $mv ) ) === $o, $o );
$GLOBALS['efb_loc'] = 'en_US';
$o = emsfb_plural_or_existing_efb( 'entMarkedNotSpam', array( 'other' => esc_html( $p['plural'] ), 'one' => esc_html( $p['singular'] ), 'en' => 1 ) );
t( 'U2 en "moved back from spam": as before', $o === array( 'other' => esc_html( $p['plural'] ), 'one' => esc_html( $p['singular'] ), 'en' => 1 ), $o );
$fsrc = (string) file_get_contents( dirname( __DIR__ ) . '/includes/functions.php' );
t( 'U2: efbFunction::plural_efb() hands each phrase to emsfb_plural_or_existing_efb()', false !== strpos( $fsrc, '$out[$k] = emsfb_plural_or_existing_efb($k, $o);' ) );

// ---- U2: notice manager's "Remind me in 7 days"
$sn = function ( $loc ) { $GLOBALS['efb_loc'] = $loc; $x = \Emsfb\Notices::texts(); return $x['nmSnooze']; };
t( 'U2 fa "Remind me in 7 days": "' . $fa( 'Remind me later' ) . ' (۷ روز)"', $sn( 'fa_IR' ) === $fa( 'Remind me later' ) . ' (' . str_replace( '%s', '۷', $fa( '%s days' ) ) . ')', $sn( 'fa_IR' ) );
t( 'U2 en "Remind me in 7 days": as before', $sn( 'en_US' ) === 'Remind me in 7 days' );
t( 'U2 ar "Remind me in 7 days" (no plugin Arabic): as before', $sn( 'ar' ) === 'Remind me in 7 days' );

// ---- U2: "%s Toman"
$GLOBALS['efb_loc'] = 'fa_IR';
t( 'U2 fa "%s Toman": "' . $fa( 'Amount in Toman' ) . ': %s"', emsfb_toman_phrase_efb( '%s Toman' ) === $fa( 'Amount in Toman' ) . ': %s', emsfb_toman_phrase_efb( '%s Toman' ) );
t( 'U2 fa: a translated "%s Toman" (pack) is kept', emsfb_toman_phrase_efb( '%s تومان' ) === '%s تومان' );
$GLOBALS['efb_loc'] = 'en_US';
t( 'U2 en "%s Toman": as before', emsfb_toman_phrase_efb( '%s Toman' ) === '%s Toman' );
$fe = (string) file_get_contents( dirname( __DIR__ ) . '/includes/payments/class-Emsfb-payment-frontend.php' );
t( 'U2: the payment runtime gets the Toman phrase through emsfb_toman_phrase_efb()', false !== strpos( $fe, "emsfb_toman_phrase_efb(" ) );
$mo = (string) file_get_contents( dirname( __DIR__ ) . '/includes/payments/class-Emsfb-payment-money.php' );
t( 'U2: Money::format() (its PHP twin) too', false !== strpos( $mo, "emsfb_toman_phrase_efb(" ) );

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
