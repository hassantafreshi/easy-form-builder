<?php
/**
 * A repeater group marked "required" (Repeater::expand() with need_answer, as a submission calls it): one field of one of
 * its rows needs an answer.
 *  - empty rows are refused with efb_rpt_required at the group, one answer in any row is enough;
 *  - what is no answer of the visitor does not count: a computed field, a row beyond the count, a field a rule hides,
 *    a switch that is off, an upload without a file, an answer without its row;
 *  - never asked for: a group a rule hides, a group whose fields nobody can fill (hidden or disabled by the owner,
 *    locked by the plan, hidden by a rule), a group that is not required, any caller that is no submission.
 *
 * Run: php tests/test-repeater-required.php
 */
define( 'ABSPATH', '/' );
function apply_filters( $h, $v ) { return $v; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html__( $s ) { return esc_html( $s ); }
function __( $s ) { return $s; }
require __DIR__ . '/../includes/class-Emsfb-repeater.php';
$passed = 0; $failed = 0;
function t( $name, $got, $want ) { global $passed, $failed; if ( $got === $want ) { $passed++; echo "PASS {$name}\n"; } else { $failed++; echo "FAIL {$name}\n  got:  " . json_encode( $got ) . "\n  want: " . json_encode( $want ) . "\n"; } }
function form( $group = array(), $child = array() ) {
	$f = array( array( 'type' => 'form' ), array( 'type' => 'step', 'id_' => '1', 'step' => '1' ),
		$group + array( 'id_' => 'g', 'type' => 'repeater', 'name' => 'Guests <b>', 'required' => '1', 'min_rows' => '1', 'max_rows' => '5' ) );
	foreach ( array( 'n' => 'text', 'c' => 'calc', 's' => 'switch', 'd' => 'file', 'k' => 'checkbox' ) as $id => $type ) $f[] = $child + array( 'id_' => $id, 'type' => $type, 'name' => $id, 'group' => 'g' );
	$f[] = array( 'id_' => 'k1', 'type' => 'option', 'parent' => 'k', 'value' => 'A' );
	return $f;
}
function row( $id, $type, $value, $ri = '0', $more = array() ) { return $more + array( 'id_' => $id, 'type' => $type, 'value' => $value, 'rg' => 'g', 'ri' => $ri ); }
function code( $form, $rows, $opts = array(), $n = '2' ) {
	$x = \Emsfb\Repeater::expand( $form, array_merge( array( array( 'id_' => 'g', 'type' => 'repeater', 'value' => $n ) ), $rows ), $opts + array( 'need_answer' => true ) );
	return $x['ok'] ? 'ok' : $x['error']['code'] . '@' . $x['error']['field_id'];
}
$no = 'efb_rpt_required@g';
t( 'empty rows', code( form(), array() ), $no );
t( 'one answer, in the second row', code( form(), array( row( 'n', 'text', 'Ann', '1' ) ) ), 'ok' );
t( 'a ticked box is an answer', code( form(), array( row( 'k', 'checkbox', 'A', '0', array( 'id_ob' => 'k1' ) ) ) ), 'ok' );
t( 'a stored file is an answer, a placeholder is none', array( code( form(), array( row( 'd', 'file', '@file@', '0', array( 'url' => 'https://site.test/a.png' ) ) ) ), code( form(), array( row( 'd', 'file', '@file@' ) ) ) ), array( 'ok', $no ) );
t( 'spaces, an empty list and a switch that is off are none', code( form(), array( row( 'n', 'text', '  ' ), row( 'n', 'text', array(), '1' ), row( 's', 'switch', '0' ) ) ), $no );
t( 'a computed field is none', code( form(), array( row( 'c', 'calc', '12' ) ) ), $no );
t( 'a row beyond the count, without its number or with a bad one is none', code( form(), array( row( 'n', 'text', 'x', '7' ), array( 'id_' => 'n', 'type' => 'text', 'value' => 'x' ), row( 'n', 'text', 'x', '0x' ) ) ), $no );
t( 'the copy named by hand is none', code( form(), array( array( 'id_' => 'n_r0', 'type' => 'text', 'value' => 'x' ) ) ), $no );
t( 'an answer a rule hides is none', array( code( form(), array( row( 'n', 'text', 'x' ) ), array( 'ignored' => array( 'n' => true ) ) ), code( form(), array( row( 'n', 'text', 'x' ) ), array( 'ignored_rows' => array( 'n' => array( 0 ) ) ) ) ), array( $no, $no ) );
t( 'a group a rule hides is not asked for', code( form(), array(), array( 'ignored' => array( 'g' => true ) ) ), 'ok' );
t( 'fields nobody can fill: hidden, disabled, hidden by a rule, locked by the plan', array( code( form( array(), array( 'hidden' => '1' ) ), array() ), code( form( array(), array( 'disabled' => '1' ) ), array() ),
	code( form(), array(), array( 'ignored' => array_flip( array( 'n', 's', 'd', 'k' ) ) ) ), code( form(), array(), array( 'locked' => array( 'text', 'switch', 'file', 'checkbox' ) ) ) ), array( 'ok', 'ok', 'ok', 'ok' ) );
t( 'a group that is not required', code( form( array( 'required' => '0' ) ), array() ), 'ok' );
t( 'only a submission asks (the calculation and the entries screen do not)', \Emsfb\Repeater::expand( form(), array( array( 'id_' => 'g', 'type' => 'repeater', 'value' => '1' ) ) )['ok'], true );
$x = \Emsfb\Repeater::expand( form(), array(  array( 'id_' => 'g', 'type' => 'repeater', 'value' => '1' ) ), array( 'need_answer' => true, 'lanText' => array( 'mnvvXXX_' => 'Please enter valid value for the %s field.' ) ) );
t( 'the sentence names the group, its name escaped', $x['error']['m'], 'Please enter valid value for the <b><bdi>Guests &lt;b&gt;</bdi></b> field.' );
echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit( $failed ? 1 : 0 );
