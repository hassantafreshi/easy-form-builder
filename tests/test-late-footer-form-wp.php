<?php
/**
 * A form a theme draws after the footer scripts (a side panel on wp_footer at priority 9999, or a widget area behind
 * wp_footer()) gets its styles, its scripts and its data, each once and after it; a page whose forms stand in the content
 * prints nothing more than before.
 *
 * On the real site, one process per page: php tests/test-late-footer-form-wp.php
 */
require_once __DIR__ . '/wp-env.php';
$wp_load = efb_test_wp_load();
if ( ! is_readable( $wp_load ) ) { echo "[SKIP] WordPress bootstrap was not found at {$wp_load}\n"; exit( 0 ); }
define( 'WP_USE_THEMES', false );
$_SERVER['HTTP_HOST'] = '127.0.0.1';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['REQUEST_URI'] = '/';
require_once $wp_load;
global $wpdb;
wp_set_current_user( 0 );

if ( isset( $argv[1] ) ) { // one page: <where> <id in the content or 0> <late id>
	list( , $where, $in, $late ) = $argv;
	$draw = function () use ( $late ) { echo '<aside>' . do_shortcode( '[EMS_Form_Builder id=' . (int) $late . ']' ) . '</aside>'; };
	if ( 'footer' === $where ) add_action( 'wp_footer', $draw, 9999 );
	$html = $in ? do_shortcode( '[EMS_Form_Builder id=' . (int) $in . ']' ) : '';
	echo '<html><head>'; wp_head(); echo '</head><body>' . $html; wp_footer();
	if ( 'after' === $where ) $draw();
	echo '</body></html>';
	exit;
}

$pass = 0; $fail = 0;
function t( $label, $ok, $detail = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$label}\n"; } else { $fail++; echo "[FAIL] {$label}" . ( '' !== $detail ? "\n       {$detail}" : '' ) . "\n"; } }
$mk = function ( $label ) use ( $wpdb ) {
	$look = array( 'label_text_color' => 'text-labelEfb', 'el_text_color' => 'text-labelEfb', 'el_border_color' => 'border-d', 'el_height' => 'h-d-efb', 'label_position' => 'up', 'classes' => '', 'message' => '', 'size' => '100' );
	$rows = array( array( 'type' => 'form', 'steps' => 1, 'formName' => $label, 'email' => '', 'trackingCode' => '1', 'EfbVersion' => 2, 'sendEmail' => '0', 'captcha' => '', 'stateForm' => 0, 'thank_you' => 'msg', 'button_single_text' => 'Send', 'button_color' => 'btn-primary', 'el_text_color' => 'text-white', 'icon' => 'bi-send', 'show_icon' => '1', 'button_Next_text' => 'Next', 'button_Previous_text' => 'Previous', 'button_Next_icon' => 'bi-chevron-right', 'button_Previous_icon' => 'bi-chevron-left', 'icon_color' => 'text-white', 'el_height' => 'h-d-efb', 'label_text_color' => 'text-darkb', 'message_text_color' => 'text-muted' ),
		array( 'id_' => '1', 'type' => 'step', 'step' => 1, 'name' => 'Step 1', 'amount' => 1, 'icon' => 'bi-ui-checks-grid', 'label_text_color' => 'text-darkb', 'message' => '' ),
		array( 'id_' => 'nm', 'dataId' => 'nm-id', 'type' => 'text', 'name' => $label . ' name', 'step' => 1, 'amount' => 2, 'required' => '0' ) + $look );
	$wpdb->insert( $wpdb->prefix . 'emsfb_form', array( 'form_name' => $label, 'form_structer' => str_replace( '"', '\\"', wp_json_encode( $rows ) ), 'form_email' => '', 'form_type' => 'form', 'form_created_by' => '1', 'form_access_by' => '' ) );
	return (int) $wpdb->insert_id;
};
$a = $mk( 'late-alpha' );
$b = $mk( 'late-beta' );
$page = function ( ...$args ) { return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $args ) ) . ' 2>/dev/null' ); };
$n = function ( $re, $h ) { return preg_match_all( $re, $h ); };
$css = '~<link[^>]+/includes/admin/assets/css/style-efb(\.min)?\.css~'; $core = '~<script[^>]+/public/assets/js/core-efb(\.min)?\.js~'; $data = '~var ajax_object_efm = ~';
$names = function ( $h ) { preg_match_all( '/var ajax_object_efm = (\{.*\});/', $h, $m ); $o = $m[1] ? json_decode( end( $m[1] ), true ) : null; return is_array( $o ) ? count( $o['ajax_value_forms'] ?? array() ) : 0; };

foreach ( array( 'footer' => 'on wp_footer at 9999', 'after' => 'behind wp_footer()' ) as $where => $say ) {
	$h = $page( $where, '0', $b );
	t( "a form drawn {$say}: the form is there", false !== strpos( $h, 'body_efb_' . $b ) );
	t( '... its style, its script and its data are printed, each once', array( 1, 1, 1, 1 ) === array( $n( $css, $h ), $n( $core, $h ), $n( $data, $h ), $names( $h ) ), wp_json_encode( array( $n( $css, $h ), $n( $core, $h ), $n( $data, $h ), $names( $h ) ) ) );
	t( '... after the form', strpos( $h, 'body_efb_' . $b ) < (int) strpos( $h, 'core-efb' . '.' ) );
	$h = $page( $where, $a, $b );
	t( "with a form in the content too: both are there, the script once, the last data holds both", false !== strpos( $h, 'body_efb_' . $a ) && false !== strpos( $h, 'body_efb_' . $b ) && 1 === $n( $core, $h ) && 1 === $n( $css, $h ) && 2 === $names( $h ), wp_json_encode( array( $n( $css, $h ), $n( $core, $h ), $names( $h ) ) ) );
}
$h = $page( 'none', $a, '0' );
t( 'a form in the content only: one script, one data, as before', 1 === $n( $core, $h ) && 1 === $n( $data, $h ) && 1 === $n( $css, $h ), wp_json_encode( array( $n( $css, $h ), $n( $core, $h ), $n( $data, $h ) ) ) );
$h = $page( 'none', '0', '0' );
t( 'a page without a form: nothing', 0 === $n( $core, $h ) && 0 === $n( $css, $h ) );

$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}emsfb_form WHERE form_id IN (%d,%d)", $a, $b ) );
echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
