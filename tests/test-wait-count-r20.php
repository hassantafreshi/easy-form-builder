<?php
/**
 * QA r20 U1 (r19 critic, item 2; round-20 default; decision 22): a wait the visitor reads ("no more codes today, try
 * again tomorrow, in 21 h 30 min", "try again in 4 min", the resend countdown of an hour or more) never loses its
 * number in a language whose plural forms do. Round 18 said the units with WordPress' own words in the form of the
 * count 2, for every count, and Arabic's dual "ساعتين" has no number in it: 21 h 30 min read "(ساعتين دقيقتان)".
 * Now the form of the REAL count (as human_time_diff() says it), and the phrase itself holds the number ("%s ساعة"),
 * so nothing drops it. The values are pinned for ar, fa_IR, he_IL and en_US, in PHP (Verification::duration()) and in
 * the browser's twin (EFBVerify.fmtWait() with window.efb_vrf_units), byte for byte.
 *
 * WordPress' units ("%s hour" / "%s minute", wp-content/languages/<locale>.l10n.php of WordPress 6.9 from
 * WordPress.org) and the plugin's phrases ("Confirmation Code", "Rate limit exceeded…", the WordPress.org ar and
 * he_IL packs; fa_IR from languages/) are copied below as they are, with each language's own plural rule. The browser
 * test tests/test-visitor-phrases-r20.js checks the same values on a site with the real packs installed.
 *
 * Run: php tests/test-wait-count-r20.php
 */
$self = __FILE__;
$root = dirname( __DIR__ );

// ---------------------------------------------------------------------------------------------------- the fixtures
$GLOBALS['efb_wp'] = array(
	// nplurals=6; plural=(n == 0) ? 0 : ((n == 1) ? 1 : ((n == 2) ? 2 : ((n % 100 >= 3 && n % 100 <= 10) ? 3 : ((n % 100 >= 11 && n % 100 <= 99) ? 4 : 5))));
	'ar'    => array(
		'rule' => function ( $n ) { return 0 === $n ? 0 : ( 1 === $n ? 1 : ( 2 === $n ? 2 : ( $n % 100 >= 3 && $n % 100 <= 10 ? 3 : ( $n % 100 >= 11 && $n % 100 <= 99 ? 4 : 5 ) ) ) ); },
		'%s hour'   => array( '%s ساعة', 'ساعة واحدة', 'ساعتين', '%s ساعات', '%s ساعة', '%s ساعة' ),
		'%s minute' => array( '%s دقيقة', 'دقيقة واحدة', 'دقيقتان', '%s دقائق', '%s دقيقة', '%s دقيقة' ),
	),
	// nplurals=2; plural=n != 1;
	'he_IL' => array(
		'rule' => function ( $n ) { return 1 !== $n ? 1 : 0; },
		'%s hour'   => array( 'שעה %s', '%s שעות' ),
		'%s minute' => array( 'דקה%s', '%s דקות' ),
	),
	// nplurals=1; plural=0;
	'fa_IR' => array(
		'rule' => function ( $n ) { return 0; },
		'%s hour'   => array( '%s ساعت' ),
		'%s minute' => array( '%s دقیقه' ),
	),
);
$GLOBALS['efb_pack'] = array(
	'ar'    => array( 'Confirmation Code' => 'رمز التأكيد', 'Rate limit exceeded. Please try again later.' => 'تم تجاوز تقييد المعدل. يرجى المحاولة مرة أخرى لاحقاً.', 'Too many requests. Please try again shortly.' => 'طلبات كثيرة جدًا. يُرجى المحاولة مرة أخرى بعد قليل.' ),
	'he_IL' => array( 'Confirmation Code' => 'קוד אישור', 'Rate limit exceeded. Please try again later.' => 'חריגה ממגבלת הקצב. נא לנסות שוב מאוחר יותר.', 'Too many requests. Please try again shortly.' => 'יותר מדי בקשות. נא לנסות שנית בעוד זמן קצר.' ),
	'fa_IR' => array(),
);
$po = (string) file_get_contents( $root . '/languages/easy-form-builder-fa_IR.po' );
preg_match_all( '/\nmsgid "((?:[^"\\\\]|\\\\.)*)"\n(?:msgid_plural "(?:[^"\\\\]|\\\\.)*"\n)?msgstr(?:\[0\])? "((?:[^"\\\\]|\\\\.)*)"/', $po, $mm, PREG_SET_ORDER );
foreach ( $mm as $m ) { if ( '' !== $m[2] ) $GLOBALS['efb_pack']['fa_IR'][ stripcslashes( $m[1] ) ] = stripcslashes( $m[2] ); }

// ---------------------------------------------------------------------- a child: one language, fresh static caches
if ( isset( $argv[1] ) && 0 === strpos( $argv[1], '--child=' ) ) {
	$GLOBALS['efb_loc'] = substr( $argv[1], 8 );
	$GLOBALS['efb_nopack'] = ! empty( $argv[2] ) && '--no-pack' === $argv[2];
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'EMSFB_PLUGIN_DIRECTORY', $root . '/' );
	define( 'EMSFB_PLUGIN_VERSION', '4.3.2' );
	function determine_locale() { return $GLOBALS['efb_loc']; }
	function get_locale() { return $GLOBALS['efb_loc']; }
	function __( $t, $d = 'default' ) {
		$l = $GLOBALS['efb_loc'];
		if ( 'easy-form-builder' !== $d || $GLOBALS['efb_nopack'] ) return $t;
		return isset( $GLOBALS['efb_pack'][ $l ][ $t ] ) ? $GLOBALS['efb_pack'][ $l ][ $t ] : $t;
	}
	function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
	function esc_html__( $t, $d = 'default' ) { return esc_html( __( $t, $d ) ); }
	function wp_specialchars_decode( $t, $q = ENT_NOQUOTES ) { return htmlspecialchars_decode( (string) $t, $q ); }
	function apply_filters( $h, $v ) { return $v; }
	/** WordPress' "default" domain as loaded for the screen's language: its plural rule picks the form. */
	class Efb_Wp_Translations_Fixture {
		public function translate( $s ) { return $s; }
		public function translate_plural( $s, $p, $n ) {
			$l = $GLOBALS['efb_loc'];
			if ( ! isset( $GLOBALS['efb_wp'][ $l ][ $s ] ) ) return 1 === (int) $n ? $s : $p;
			$f = $GLOBALS['efb_wp'][ $l ][ $s ];
			$i = (int) call_user_func( $GLOBALS['efb_wp'][ $l ]['rule'], (int) $n );
			return isset( $f[ $i ] ) ? $f[ $i ] : $f[0];
		}
	}
	function get_translations_for_domain( $d ) { return new Efb_Wp_Translations_Fixture(); }
	// The phrase system as text_efb() builds these keys (functions.php): the pack's words, else emsfb_vrf_phrase_efb().
	$GLOBALS['efb_en'] = array( 'vrfMin' => '%s min', 'vrfHMin' => '%1$s h %2$s min', 'vrfLimitDay' => 'You have received the most codes allowed for today. Please try again tomorrow, in %s.', 'vrfLimit' => 'Too many code requests. Please try again in %s.' );
	class Efb_Text_Fixture {
		public function text_efb( $keys ) {
			$o = array();
			foreach ( (array) $keys as $k ) { if ( isset( $GLOBALS['efb_en'][ $k ] ) ) $o[ $k ] = emsfb_vrf_phrase_efb( $k, esc_html__( $GLOBALS['efb_en'][ $k ], 'easy-form-builder' ) ); }
			return $o;
		}
	}
	function get_efbFunction() { return new Efb_Text_Fixture(); }
	require_once $root . '/includes/functions.php';
	require_once $root . '/includes/class-Emsfb-form-gate.php';
	require_once $root . '/includes/class-Emsfb-verification.php';
	$out = array( 'units' => function_exists( 'emsfb_wait_units_efb' ) ? emsfb_wait_units_efb() : null, 'hm' => \Emsfb\Verification::t( 'vrfHMin' ), 'mn' => \Emsfb\Verification::t( 'vrfMin' ), 'dur' => array() );
	foreach ( array( 60, 120, 240, 600, 660, 3540, 3600, 3660, 7320, 11100, 39600, 77400, 86400 ) as $s ) $out['dur'][ $s ] = \Emsfb\Verification::duration( $s );
	$out['day'] = \Emsfb\Verification::limit_text( array( 'limit' => 'day', 'retry_after' => 77400 ) );
	$out['wait'] = \Emsfb\Verification::limit_text( array( 'limit' => 'wait', 'retry_after' => 240 ) );
	echo json_encode( $out, JSON_UNESCAPED_UNICODE );
	exit( 0 );
}

// -------------------------------------------------------------------------------------------------------- the test
$pass = 0; $fail = 0;
function t( $name, $ok, $info = '' ) { global $pass, $fail; if ( $ok ) { $pass++; echo "[PASS] {$name}\n"; } else { $fail++; echo "[FAIL] {$name}" . ( '' !== $info ? "\n       " . ( is_string( $info ) ? $info : json_encode( $info, JSON_UNESCAPED_UNICODE ) ) : '' ) . "\n"; } }
$child = function ( $loc, $nopack = false ) use ( $self ) {
	$o = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $self ) . ' ' . escapeshellarg( '--child=' . $loc ) . ( $nopack ? ' --no-pack' : '' ) . ' 2>&1' );
	$j = json_decode( (string) $o, true );
	if ( ! is_array( $j ) ) { t( "set-up: the {$loc} child ran", false, (string) $o ); return null; }
	return $j;
};
// The browser's twin: EFBVerify.fmtWait(sec, vrfHMin, vrfMin, window.efb_vrf_units) in the page's digits.
$js = function ( $loc, array $c, array $secs ) use ( $root ) {
	$src = 'const V=require(' . json_encode( $root . '/public/assets/js/verify-efb.js' ) . ');const c=' . json_encode( $c, JSON_UNESCAPED_UNICODE ) . ';const o={};'
		. 'for(const s of ' . json_encode( $secs ) . ')o[s]=V.localDigits(V.fmtWait(s,c.hm,c.mn,c.units),' . json_encode( $loc ) . ');process.stdout.write(JSON.stringify(o));';
	$f = tempnam( sys_get_temp_dir(), 'efbw' ) . '.js';
	file_put_contents( $f, $src );
	$o = shell_exec( 'node ' . escapeshellarg( $f ) . ' 2>&1' );
	@unlink( $f );
	return json_decode( (string) $o, true );
};

$PIN = array(
	// Arabic (WordPress.org core + plugin packs): the form of each count; "ساعتين" / "دقيقة واحدة" name their count.
	'ar' => array(
		77400 => '٢١ ساعة ٣٠ دقيقة', 240 => '٤ دقائق', 600 => '١٠ دقائق', 660 => '١١ دقيقة', 60 => 'دقيقة واحدة', 120 => 'دقيقتان',
		3540 => '٥٩ دقيقة', 3600 => 'ساعة واحدة', 3660 => 'ساعة واحدة دقيقة واحدة', 7320 => 'ساعتين دقيقتان', 11100 => '٣ ساعات ٥ دقائق', 39600 => '١١ ساعة', 86400 => '٢٤ ساعة',
	),
	'fa_IR' => array( 77400 => '۲۱ ساعت ۳۰ دقیقه', 240 => '۴ دقیقه', 60 => '۱ دقیقه', 120 => '۲ دقیقه', 3600 => '۱ ساعت', 7320 => '۲ ساعت ۲ دقیقه', 86400 => '۲۴ ساعت' ),
	// Hebrew: WordPress' "דקה%s" keeps a space between the word and the number.
	'he_IL' => array( 77400 => '21 שעות 30 דקות', 240 => '4 דקות', 60 => 'דקה 1', 120 => '2 דקות', 3600 => 'שעה 1', 7320 => '2 שעות 2 דקות', 86400 => '24 שעות' ),
	'en_US' => array( 77400 => '21 h 30 min', 240 => '4 min', 60 => '1 min', 3600 => '1 h 0 min', 7320 => '2 h 2 min', 86400 => '24 h 0 min' ),
);
$NAMED = array( 'ar' => array( 'h' => array( 1 => 'ساعة واحدة', 2 => 'ساعتين' ), 'm' => array( 1 => 'دقيقة واحدة', 2 => 'دقيقتان' ) ) );
$DIGITS = function ( $n, $loc ) { $b = 0 === strpos( $loc, 'fa' ) ? 0x06F0 : ( 'ar' === $loc ? 0x0660 : 0 ); return $b ? preg_replace_callback( '/[0-9]/', function ( $d ) use ( $b ) { return mb_chr( $b + (int) $d[0], 'UTF-8' ); }, (string) $n ) : (string) $n; };
foreach ( $PIN as $loc => $want ) {
	$r = $child( $loc );
	if ( ! $r ) continue;
	foreach ( $want as $s => $w ) {
		$got = isset( $r['dur'][ $s ] ) ? $r['dur'][ $s ] : null;
		t( "{$loc} {$s} s reads \"{$w}\"", $got === $w, array( 'got' => $got ) );
	}
	if ( 'en_US' !== $loc ) {
		// every count is in the text: its number in the page's digits, or (Arabic 1 and 2) a word that names that count
		$lost = array();
		foreach ( $r['dur'] as $s => $got ) {
			$m = max( 1, (int) ceil( $s / 60 ) );
			$parts = $m >= 60 ? array( 'h' => intdiv( $m, 60 ), 'm' => $m % 60 ) : array( 'm' => $m );
			foreach ( $parts as $u => $n ) {
				if ( 'm' === $u && 0 === $n && $m >= 60 ) continue; // "ساعتين", not "ساعتين ٠ دقيقة"
				$say = isset( $NAMED[ $loc ][ $u ][ $n ] ) ? $NAMED[ $loc ][ $u ][ $n ] : $DIGITS( $n, $loc );
				if ( ! preg_match( '/(^|[^0-9٠-٩۰-۹])' . preg_quote( $say, '/' ) . '($|[^0-9٠-٩۰-۹])/u', $got ) ) $lost[ $s ] = $got;
			}
		}
		t( "{$loc}: no wait loses its number (13 waits from 1 min to 24 h)", ! $lost, $lost );
	}
	// The JS twin: same phrases, same units, same text.
	$j = $js( $loc, array( 'hm' => html_entity_decode( $r['hm'], ENT_QUOTES, 'UTF-8' ), 'mn' => html_entity_decode( $r['mn'], ENT_QUOTES, 'UTF-8' ), 'units' => $r['units'] ), array_keys( $r['dur'] ) );
	$diff = array();
	foreach ( $r['dur'] as $s => $p ) { if ( ! is_array( $j ) || ! isset( $j[ $s ] ) || $j[ $s ] !== $p ) $diff[ $s ] = array( 'php' => $p, 'js' => is_array( $j ) && isset( $j[ $s ] ) ? $j[ $s ] : $j ); }
	t( "{$loc}: the browser's countdown says the same as the server (fmtWait with efb_vrf_units, 13 waits)", ! $diff, $diff );
	if ( 'ar' === $loc ) {
		t( 'ar: "no more codes today" says the real time ("… (٢١ ساعة ٣٠ دقيقة)"), not "(ساعتين دقيقتان)"', 'تم تجاوز تقييد المعدل. يرجى المحاولة مرة أخرى لاحقاً. (٢١ ساعة ٣٠ دقيقة)' === $r['day'], $r['day'] );
		t( 'ar: the short wait says the real minutes ("… (٤ دقائق)")', 'طلبات كثيرة جدًا. يُرجى المحاولة مرة أخرى بعد قليل. (٤ دقائق)' === $r['wait'], $r['wait'] );
		t( 'ar: the phrases hold the number themselves (count outside the plural), so even without the units table nothing is lost', false !== strpos( (string) $r['mn'], '%s' ) && false !== strpos( (string) $r['hm'], '%1$s' ) && false !== strpos( (string) $r['hm'], '%2$s' ), array( $r['hm'], $r['mn'] ) );
		t( 'ar: the units table has only the counts whose form differs (1, 2, 3–10) and no form without its count elsewhere', is_array( $r['units'] ) && array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 ) === array_map( 'intval', array_keys( (array) $r['units']['mx'] ) ), $r['units'] );
	}
	if ( 'he_IL' === $loc ) {
		t( 'he_IL: "no more codes today" says the real time', 'חריגה ממגבלת הקצב. נא לנסות שוב מאוחר יותר. (21 שעות 30 דקות)' === $r['day'], $r['day'] );
	}
	if ( 'fa_IR' === $loc ) {
		t( 'fa_IR: "no more codes today" says the real time ("… (۲۱ ساعت ۳۰ دقیقه)")', 'تعداد درخواست‌ها از حد مجاز فراتر رفت. لطفاً بعداً دوباره تلاش کنید. (۲۱ ساعت ۳۰ دقیقه)' === $r['day'], $r['day'] );
	}
	if ( 'en_US' === $loc ) {
		t( 'en_US: the sentences exactly as before', 'You have received the most codes allowed for today. Please try again tomorrow, in 21 h 30 min.' === $r['day'] && 'Too many code requests. Please try again in 4 min.' === $r['wait'] && null === $r['units'], $r );
	}
}
// Arabic WordPress without the plugin's Arabic pack: the English sentence whole (no Arabic unit inside it), as before.
$r = $child( 'ar', true );
if ( $r ) t( 'ar without the plugin\'s pack: English units in the page\'s digits, no units table ("٢١ h ٣٠ min")', '٢١ h ٣٠ min' === $r['dur'][77400] && '٤ min' === $r['dur'][240] && null === $r['units'], $r['dur'] );

// The page gets the units (Verification::page_texts()) and the countdown passes them (verify-efb.js).
$v = (string) file_get_contents( $root . '/includes/class-Emsfb-verification.php' );
$vj = (string) file_get_contents( $root . '/public/assets/js/verify-efb.js' );
t( 'page_texts() prints window.efb_vrf_units next to window.efb_vrf_text', false !== strpos( $v, 'window.efb_vrf_units=' ) );
t( 'the resend countdown passes window.efb_vrf_units to fmtTime()', (bool) preg_match( "/fmtTime\(left, T\('vrfHMin'[^)]*\), T\('vrfMin'[^)]*\), root\.efb_vrf_units\)/", $vj ) );

echo "\nRESULTS: {$pass} passed, {$fail} failed\n";
exit( $fail ? 1 : 0 );
