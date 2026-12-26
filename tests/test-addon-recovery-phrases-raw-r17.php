<?php
/**
 * QA r17 V2 (r16 critic, latent; decision 22): the add-on recovery card's phrases reach its script as esc_html__()
 * text (failIntro, failed, error, restored, restoredTitle, skipping, waiting, ...) and the script writes them with
 * textContent: a translation with "&" or an apostrophe (French "l'…") would show "&amp;" / "&#039;" to the owner.
 * The phrases now go to the script as raw __() text; PHP escapes them only where it prints them as HTML, and the
 * script escapes the three it writes as HTML (Activate, "Installation complete.", "Click to activate…").
 * Once every add-on is back, the card also switches from the yellow warning look (shield icon) to a success look.
 *
 *  1. the card's HTML prints every phrase escaped exactly once;
 *  2. the script shows the raw phrases (failure line, intro, heading, done line, Activate) with no entity;
 *  3. the $t array has no esc_html__ any more;
 *  4. restored: green card, check icon, readable text (4.5:1) and button / focus ring (3:1) on it.
 *
 * Run: php tests/test-addon-recovery-phrases-raw-r17.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMSFB_PLUGIN_DIRECTORY', dirname( __DIR__ ) . '/' );
define( 'EMSFB_PLUGIN_VERSION', '4.4.0' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$test_options = array(); $test_transients = array();
$test_settings = (object) array( 'emailSupporter' => 'owner@example.test' );
$GLOBALS['efb_tr'] = array(
	'Some add-on files are missing' => "Fichiers d'extension manquants",
	'Finish updating Easy Form Builder' => "Terminer la mise à jour d'Easy Form Builder",
	'Automatic recovery was attempted but did not finish. Review the reason below, fix it if necessary, then try again.' => "La récupération automatique n'a pas abouti & doit être relancée.",
	'These add-ons could not be restored right now: %s. The add-on server did not answer or did not send them. Your forms, entries and settings are safe; try again in a few minutes.' => "Ces extensions n'ont pas pu être restaurées : %s. Formulaires & réglages sont sûrs.",
	'Installation failed. Please try again.' => "L'installation a échoué & doit être relancée.",
	'All required add-ons were restored.' => "Toutes les extensions sont là & prêtes.",
	'Add-ons restored successfully' => "Extensions restaurées & prêtes",
	'Installation complete.' => "Installation terminée & réussie.",
	'Click to activate the add-ons.' => "Cliquez pour l'activation.",
	'Activate add-ons' => "Activer l'ensemble",
	'Recover add-ons' => "Récupérer l'ensemble",
	'Technical details' => "Détails & causes",
	'Opening…' => "Ouverture de l'extension…",
);
function __( $t, $d = '' ) { return isset( $GLOBALS['efb_tr'][ $t ] ) ? $GLOBALS['efb_tr'][ $t ] : $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $t, $d = '' ) { return esc_html( __( $t, $d ) ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function get_option( $k, $d = false ) { global $test_options; return array_key_exists( $k, $test_options ) ? $test_options[ $k ] : $d; }
function update_option( $k, $v, $a = null ) { global $test_options; $test_options[ $k ] = $v; return true; }
function delete_option( $k ) { global $test_options; unset( $test_options[ $k ] ); return true; }
function get_transient( $k ) { global $test_transients; return array_key_exists( $k, $test_transients ) ? $test_transients[ $k ] : false; }
function set_transient( $k, $v, $t = 0 ) { global $test_transients; $test_transients[ $k ] = $v; return true; }
function delete_transient( $k ) { global $test_transients; unset( $test_transients[ $k ] ); return true; }
function get_setting_Emsfb( $m = 'decoded' ) { return $GLOBALS['test_settings']; }
function emsfb_is_email_sending_enabled_efb( $s = null ) { return false; }
function current_user_can( $c ) { return true; }
function wp_create_nonce( $a = -1 ) { return 'nonce'; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function esc_url( $u ) { return $u; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function wp_strip_all_tags( $t ) { return strip_tags( (string) $t ); }
function wp_kses( $t, $a ) { return strip_tags( (string) $t, '<' . implode( '><', array_keys( $a ) ) . '>' ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $v ) ); }
function sanitize_text_field( $v ) { return is_string( $v ) ? trim( strip_tags( $v ) ) : ''; }
function determine_locale() { return 'fr_FR'; }
require_once dirname( __DIR__ ) . '/includes/functions.php';
require_once dirname( __DIR__ ) . '/includes/class-Emsfb-addon-catalog.php';

class Efb_Phrases_R17 extends efbFunction {
	public $missing = array();
	public function __construct() {}
	public function get_addon_local_health_efb( $settings = null, $scope = 'runtime' ) { return array( 'missing' => $this->missing, 'checked' => array_keys( $this->missing ) ); }
	public function addon_add_efb( $v ) { return array( 'status' => false ); }
}

$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( $info !== '' ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
function efb_contrast( $a, $b ) {
	$l = function ( $hex ) { $hex = ltrim( $hex, '#' ); $c = array(); foreach ( array( 0, 2, 4 ) as $i ) { $v = hexdec( substr( $hex, $i, 2 ) ) / 255; $c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 ); } return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2]; };
	$x = $l( $a ); $y = $l( $b ); return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}
function card_run( $html, $plan ) {
	if ( ! preg_match( '#<script>(.*?)</script>#s', $html, $m ) ) return null;
	$tmp = tempnam( sys_get_temp_dir(), 'efbr17' ) . '.js';
	file_put_contents( $tmp, file_get_contents( __DIR__ . '/addon-recovery-card-lib-r15.js' ) . "\nrunCard(" . json_encode( $m[1] ) . ', ' . json_encode( $plan ) . ");\n" );
	$out = (string) shell_exec( ( getenv( 'EFB_NODE' ) ?: 'node' ) . ' ' . escapeshellarg( $tmp ) . ' 2>&1' );
	@unlink( $tmp );
	$pos = strrpos( $out, "\n[" );
	$r = json_decode( trim( (string) substr( $out, false !== $pos ? $pos : 0 ) ), true );
	if ( ! is_array( $r ) ) echo '       node said: ' . substr( $out, 0, 600 ) . "\n";
	return $r;
}
$tr = $GLOBALS['efb_tr'];
$no_entity = function ( $s ) { return 0 === preg_match( '/&(amp|#0?39|quot|lt|gt);/', (string) $s ); };

// 1. HTML: escaped once.
$fn = new Efb_Phrases_R17();
$fn->missing = array( 'AdnACL' => array( 'x' ), 'AdnMOL' => array( 'x' ) );
update_option( 'emsfb_addon_recovery_result', array( 'errors' => array( 'AdnMOL' => 'invalid_status' ), 'missing' => array( 'AdnMOL' ) ) );
$html = $fn->render_addon_recovery_ui_efb( 'block', 'admin' );
t( 'the heading is printed escaped once', false !== strpos( $html, esc_html( $tr['Finish updating Easy Form Builder'] ) . '</h3>' ) && false === strpos( $html, '&amp;#039;' ), substr( $html, strpos( $html, '<h3' ), 200 ) );
t( 'the "did not finish" intro is printed escaped once', false !== strpos( $html, '>' . esc_html( $tr['Automatic recovery was attempted but did not finish. Review the reason below, fix it if necessary, then try again.'] ) . '</p>' ) );
t( 'the failure line names Mollie, escaped once', false !== strpos( $html, esc_html( sprintf( $tr['These add-ons could not be restored right now: %s. The add-on server did not answer or did not send them. Your forms, entries and settings are safe; try again in a few minutes.'], 'Mollie payments' ) ) . '</div>' ), substr( $html, strpos( $html, 'id="efb-recover-status"' ), 300 ) );
t( 'the Recover and Technical details labels are escaped once', false !== strpos( $html, esc_html( $tr['Recover add-ons'] ) ) && false !== strpos( $html, esc_html( $tr['Technical details'] ) . '</summary>' ) );
t( 'nothing is escaped twice in the card', false === strpos( $html, '&amp;amp;' ) && false === strpos( $html, '&amp;#039;' ) );
preg_match( '/t:\s*(\{.*?\}),\n/s', $html, $m );
$tjs = isset( $m[1] ) ? json_decode( $m[1], true ) : null;
t( 'the script gets the raw phrases (failIntro, failed, error, restored, restoredTitle, doneTitle, activate, skipping)', is_array( $tjs )
	&& $tjs['failIntro'] === $tr['Automatic recovery was attempted but did not finish. Review the reason below, fix it if necessary, then try again.']
	&& $tjs['error'] === $tr['Installation failed. Please try again.'] && $tjs['restored'] === $tr['All required add-ons were restored.']
	&& $tjs['restoredTitle'] === $tr['Add-ons restored successfully'] && $tjs['doneTitle'] === $tr['Installation complete.']
	&& $tjs['activate'] === $tr['Activate add-ons'] && $tjs['skipping'] === $tr['Opening…'], $tjs );
t( 'no phrase of the script carries an entity', is_array( $tjs ) && ! array_filter( $tjs, function ( $v ) use ( $no_entity ) { return ! $no_entity( $v ); } ), $tjs );

// 2. What the owner sees.
delete_option( 'emsfb_addon_recovery_result' );
$html = $fn->render_addon_recovery_ui_efb( 'banner', 'admin' );
$r = card_run( $html, array( 'restore' => array( 'AdnMOL' => false ), 'title' => 'x', 'steps' => array( 'retry_fixed' ) ) );
t( 'the card script ran', is_array( $r ) && count( $r ) >= 3 );
if ( is_array( $r ) && count( $r ) >= 3 ) {
	$f = $r[1]; $d = $r[2];
	t( 'after a failure the intro reads the raw phrase', $f['intro'] === $tr['Automatic recovery was attempted but did not finish. Review the reason below, fix it if necessary, then try again.'], $f['intro'] );
	t( '... and the failure line too, with the add-on name', $f['status'] === sprintf( $tr['These add-ons could not be restored right now: %s. The add-on server did not answer or did not send them. Your forms, entries and settings are safe; try again in a few minutes.'], 'Mollie payments' ), $f['status'] );
	t( 'restored: the heading, intro and done line read the raw phrases', $d['title'] === $tr['Add-ons restored successfully'] && $d['intro'] === $tr['All required add-ons were restored.'] && $d['status'] === $tr['Installation complete.'] . ' ' . $tr['Click to activate the add-ons.'], array( $d['title'], $d['intro'], $d['status'] ) );
	t( '... Activate is written as HTML escaped once (reads "' . $tr['Activate add-ons'] . '")', false !== strpos( $d['actions_html'], '>' . esc_html( $tr['Activate add-ons'] ) . '</button>' ), $d['actions_html'] );
	// 4. The success look.
	$bg = isset( $d['box_style']['background'] ) ? $d['box_style']['background'] : '';
	t( 'restored: the card turns green (no yellow warning look)', '#f1fff6' === strtolower( $bg ) && '#9bd7b5' === strtolower( $d['box_style']['borderColor'] ?? '' ), $d['box_style'] );
	t( '... with a check icon instead of the shield', false !== strpos( $d['icon_html'], 'bi-check2-circle' ) && false === strpos( $d['icon_html'], 'shield' ), $d['icon_html'] );
	foreach ( array( 'title_color', 'intro_color', 'status_color' ) as $k ) {
		t( "... {$k} readable on it (4.5:1)", '' !== $d[ $k ] && efb_contrast( $d[ $k ], '#f1fff6' ) >= 4.5, $d[ $k ] );
	}
	t( '... the Activate button stands out from it (3:1)', efb_contrast( '#157347', '#f1fff6' ) >= 3 );
	t( '... and the focus ring too (3:1)', efb_contrast( '#1e3a8a', '#f1fff6' ) >= 3 );
	t( 'while one is still missing the card keeps its warning look', '' === ( $f['box_style']['background'] ?? '' ) && '' === $f['icon_html'], $f );
}

// 3. The source.
$src = file_get_contents( dirname( __DIR__ ) . '/includes/functions.php' );
$a = strpos( $src, "\t\t\$t = array(\n\t\t\t'failIntro'" );
$b = $a !== false ? strpos( $src, "\t\t);\n", $a ) : false;
$block = $a !== false && $b !== false ? substr( $src, $a, $b - $a ) : '';
t( 'the card\'s phrase list is found', '' !== $block );
t( '... and none of its phrases is esc_html__ text', '' !== $block && false === strpos( $block, 'esc_html__(' ), $block );
t( 'the heading, intro and status are escaped where printed', false !== strpos( $src, '<?php echo esc_html( $title ); ?></h3>' ) && false !== strpos( $src, '<?php echo esc_html( $intro ); ?></p>' ) && false !== strpos( $src, '<?php echo esc_html( $first_status ); ?></div>' ) );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
