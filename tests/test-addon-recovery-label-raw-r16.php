<?php
/**
 * QA r16 V2 (regression from the r15 recovery card, decision 22): the add-on recovery card's Missing list and its
 * "could not be restored right now: …" line read "Numbers &amp; Calculations" (and "Address &amp; Postal").
 * get_addon_recovery_label_efb() returned esc_html__() text; the card's script (efbRecoverCheck_efb, the r14
 * failure path) writes the names with textContent, so the entity showed as typed.
 *
 * The label is now the raw translated name; every place that prints it as HTML escapes it there (esc_html), and the
 * JSON the card's script reads carries the plain name.
 *  1. the method, run with WordPress-like escaping (esc_html__ escapes, __ does not): "Numbers & Calculations";
 *  2. every HTML use of the label in functions.php is escaped where it is printed;
 *  3. the card's script writes names with textContent only (no innerHTML with a name).
 *
 * Run: php tests/test-addon-recovery-label-raw-r16.php
 */
$pass = 0; $fail = 0;
function t( $name, $actual, $expected ) {
	global $pass, $fail;
	if ( $actual === $expected ) { $pass++; echo "[PASS] {$name}\n"; }
	else { $fail++; echo "[FAIL] {$name}\n  expected: " . json_encode( $expected ) . "\n  actual:   " . json_encode( $actual ) . "\n"; }
}
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $s, $d = '' ) { return esc_html( $s ); }
function __( $s, $d = '' ) { return $s; }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }

$src = file_get_contents( __DIR__ . '/../includes/functions.php' );
$at  = strpos( $src, 'public function get_addon_recovery_label_efb(' );
$end = strpos( $src, "\n\t}\n", $at );
$body = $at !== false && $end !== false ? substr( $src, $at, $end - $at + 3 ) : '';
t( 'get_addon_recovery_label_efb() found', '' !== $body, true );
eval( 'class Efb_Label_R16 { public function addon_catalog_loaded_efb() {} ' . $body . ' }' );
$fn = new Efb_Label_R16();
t( 'Numbers & Calculations: the plain name, no &amp;', $fn->get_addon_recovery_label_efb( 'AdnCLC' ), 'Numbers & Calculations' );
t( 'Address & Postal: the plain name', $fn->get_addon_recovery_label_efb( 'AdnADR' ), 'Address & Postal' );
t( 'Mollie payments unchanged', $fn->get_addon_recovery_label_efb( 'AdnMOL' ), 'Mollie payments' );
t( 'the JSON the card reads (queue / status) carries "&", not "&amp;"', json_encode( array( 'l' => $fn->get_addon_recovery_label_efb( 'AdnCLC' ) ) ), '{"l":"Numbers & Calculations"}' );
t( 'printed as HTML it is escaped once: "Numbers &amp; Calculations"', esc_html( $fn->get_addon_recovery_label_efb( 'AdnCLC' ) ), 'Numbers &amp; Calculations' );
t( 'the label phrases keep their translator comments', substr_count( $body, '/* translators:' ) >= 15, true );

// 2. Every HTML use of the label is escaped where it is printed.
$html_uses = array(
	"esc_html( \$this->get_addon_recovery_label_efb( \$addon_key ) ) . ': '",
	"esc_html( implode( ', ', \$missing_labels ) )",
	// QA r17 V2: the whole failure line is raw text now and escaped where printed (esc_html( $first_status )).
	"sprintf( \$t['failed'], implode( ', ', \$failed_labels ) )",
	"<?php echo esc_html( \$first_status ); ?>",
	"<?php echo esc_html( \$this->get_addon_recovery_label_efb( \$addon_key ) ); ?>",
	"esc_html( \$name )",
	"esc_html(\$name)",
);
foreach ( $html_uses as $u ) t( 'printed escaped: ' . $u, false !== strpos( $src, $u ), true );
t( 'no label is printed without escaping', 0 === preg_match( '/echo\s+\$this->get_addon_recovery_label_efb/', $src ), true );

// 3. The card's script writes names with textContent.
t( 'the Missing list is written with textContent', false !== strpos( $src, "miss.textContent = missing.map(function (m) { return m.l; }).join(', ');" ), true );
t( 'the failed line is written with textContent', false !== strpos( $src, "status.textContent = (d.failed && d.failed.length) ? String(cfg.t.failed).replace('%s', d.failed.join(', ')) : '';" ), true );

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
