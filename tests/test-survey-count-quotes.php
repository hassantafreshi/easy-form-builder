<?php
/**
 * Survey results: an answer with a straight double quote is stored with a marker for the quote and was then never
 * found among the options, so the visitor saw an empty chart. The real function of the public class, on stored rows.
 * Run: php tests/test-survey-count-quotes.php   (CORE_PUB = another copy of class-Emsfb-public.php)
 */
$src = file_get_contents( getenv( 'CORE_PUB' ) ?: __DIR__ . '/../includes/class-Emsfb-public.php' );
$a   = strpos( $src, 'private function efb_get_survey_results_data(' );
$b   = strpos( $src, "\n\t}\n", $a );
if ( false === $a || false === $b ) { echo "[FAIL] the function was not found\nRESULTS: 0 passed, 1 failed\n"; exit( 1 ); }
function emsfb_json_normalize_efb( $s ) { return $s; }
eval( 'class Survey_Efb { ' . str_replace( 'private function', 'public function', substr( $src, $a, $b - $a + 3 ) ) . ' }' );
$passed = 0; $failed = 0;
function t( $name, $actual, $expected ) {
	global $passed, $failed;
	if ( $actual === $expected ) { echo "[PASS] $name\n"; $passed++; return; }
	echo "[FAIL] $name: expected " . json_encode( $expected ) . ', got ' . json_encode( $actual ) . "\n"; $failed++;
}
class Db_Efb {
	public $prefix = 'wp_', $last_error = '', $rows = array();
	public function prepare( $q ) { return $q; }
	public function get_results() { return $this->rows; }
}
$wpdb = new Db_Efb();
$opts = function ( $p, $list ) { $o = array(); foreach ( $list as $i => $v ) $o[] = array( 'type' => 'option', 'id_' => "$p$i", 'parent' => $p, 'value' => $v ); return $o; };
$form = array_merge(
	array( array( 'type' => 'survey' ), array( 'id_' => 'r', 'type' => 'radio', 'name' => 'Size', 'showInPublicResults' => true ), array( 'id_' => 'm', 'type' => 'multiselect', 'name' => 'More', 'showInPublicResults' => true ), array( 'id_' => 'x', 'type' => 'table_matrix', 'name' => 'Rate', 'showInPublicResults' => true ) ),
	$opts( 'r', array( 'Screen 5"', "It's <5 & more", 'خوب' ) ), $opts( 'm', array( 'A 1"', 'B', 'C "x"' ) ),
	array( array( 'type' => 'r_matrix', 'id_' => 'x1', 'parent' => 'x', 'value' => 'The 5" model' ) ) );
// Stored as the plugin stores a sent row: every quote inside a value is @efb@dq#.
$q     = function ( $s ) { return str_replace( '"', '@efb@dq#', $s ); };
$entry = function ( $r, $m ) use ( $q ) { return (object) array( 'content' => json_encode( array( array( 'id_' => 'r', 'type' => 'radio', 'value' => $q( $r ) ), array( 'id_' => 'm', 'type' => 'multiselect', 'value' => $q( $m ) ), array( 'id_' => 'x', 'type' => 'r_matrix', 'name' => $q( 'The 5" model' ), 'value' => '4' ) ), JSON_UNESCAPED_UNICODE ) ); };
$wpdb->rows = array( $entry( 'Screen 5"', 'A 1"@efb!C "x"@efb!' ), $entry( 'Screen 5"', 'B@efb!' ), $entry( "It's <5 & more", 'A 1"@efb!' ), $entry( 'خوب', 'C "x"@efb!' ) );
$out = array();
foreach ( ( new Survey_Efb() )->efb_get_survey_results_data( 1, $form ) as $r ) $out[ $r['field_id'] ] = $r;
t( 'one choice: an option with a double quote is counted', $out['r']['data'] ?? null, array( 2, 1, 1 ) );
t( 'its label is the plain text', $out['r']['labels'][0] ?? null, 'Screen 5"' );
t( 'several choices: options with quotes are counted, each one', $out['m']['data'] ?? null, array( 2, 1, 2 ) );
t( 'the total is the number of picked options', $out['m']['total'] ?? null, 5 );
t( 'a matrix row whose name has a quote keeps its scores', strpos( json_encode( $out['x'] ?? null ), '4' ) !== false, true );
echo "\nRESULTS: $passed passed, $failed failed\n";
exit( $failed ? 1 : 0 );
