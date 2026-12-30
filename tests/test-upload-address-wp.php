<?php
/**
 * An uploaded file is found again when the form is sent, and what the server says about a file is true (real WordPress):
 *  A the address of the uploads folder differs from the page's: http in the settings and https on the page, a subdomain
 *    (upload_url_path), a storage or CDN plugin's address, an uploads folder on a stream wrapper: the file is accepted
 *    and the entry keeps an address of this site; a foreign address, another session's token, "../", another type of
 *    file and a file outside the uploads folder are still refused, and nothing foreign is ever stored;
 *  B the types the field lists and libmagic calls something else (.dotx, .pptm, .aac) are taken with real content only;
 *    an archive WordPress has no type for (.tgz) is stored, unless the site's own list leaves it out;
 *  C an upload the server cannot store: its own sentence, not "file type"; Site Health tells the owner until one is stored;
 *  D the length of MP4 recordings: with a header, in fragments, and none from a file that only looks like one.
 *
 * Needs a test site: EFB_WP_ROOT / EFB_WP_LOAD; [SKIP] otherwise. Run: php tests/test-upload-address-wp.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/wp-env.php';
$root = (string) (getenv('EFB_WP_ROOT') ?: getenv('EFB_E2E_SITE_DIR'));
$load = getenv('EFB_WP_LOAD') ?: ($root !== '' && strtolower($root) !== 'none' ? rtrim($root, '/') . '/wp-load.php' : '');
if (strtolower($root) === 'none' || $load === '' || !is_readable($load)) { echo "[SKIP] no WordPress test site (EFB_WP_ROOT)\nRESULTS: 0 passed, 0 failed\n"; exit(0); }
$_SERVER['HTTP_HOST'] = 'shop.example.test'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['REQUEST_URI'] = '/';
require $load;
require_once ABSPATH . 'wp-admin/includes/file.php';
use Emsfb\Upload_Guard as G;
$passed = 0; $failed = 0;
function t($n, $a, $e) { global $passed, $failed; if ($a === $e) { $passed++; echo "[PASS] $n\n"; return; } $failed++; echo "[FAIL] $n: expected " . var_export($e, true) . ', got ' . var_export($a, true) . "\n"; }
$files = array();
register_shutdown_function(function () use (&$files) { foreach ($files as $f) if (is_file($f)) unlink($f); delete_option(G::STORE_FAILED_OPTION); }); // only the files this run made

/* A */
$pub = new \Emsfb\_Public();
$call = new ReflectionMethod($pub, 'validate_upload_field_efb'); $call->setAccessible(true);
$ctx = array('form_id' => 7, 'buckets' => array('bucket-a'), 'exclude_track' => '');
$field = array('id_' => 'up', 'type' => 'file', 'name' => 'Paper', 'file' => 'document', 'value' => 'document', 'max_fsize' => '2');
$PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
$up = wp_upload_dir(null, false);
$make = function ($ext, $body) use (&$files) { $r = \Emsfb\Uploads::store_upload('efb-PLG-' . wp_date('ymd') . '-' . wp_generate_password(12, false, false) . '.' . $ext, $body, ''); if (!empty($r['file'])) $files[] = $r['file']; return $r; };
$send = function ($url, $name, $bucket = 'bucket-a', $f = null) use ($pub, $call, $ctx, $field) {
	$row = array('id_' => 'up', 'type' => 'file', 'name' => 'Paper', 'value' => '@file@', 'url' => $url, 'fnm' => 'My paper.pdf', 'ut' => G::issue_upload_token($name, 7, 'up', $bucket));
	$f = $f ?: $field;
	$r = $call->invoke($pub, $f, array($row), $ctx);
	return !empty($r['items']) && empty($r['m']) ? (string) $r['items'][0]['url'] : 'refused ' . ($r['code'] ?? '');
};
$r = $make('pdf', $PDF); $name = wp_basename($r['file']); $url = $r['url'];
$rel = substr($r['file'], strlen($up['basedir'])); $swap = function ($to) { return function ($d) use ($to) { $d['url'] = str_replace($d['baseurl'], $to, $d['url']); $d['baseurl'] = $to; return $d; }; };
$with = function ($base, $go) use ($swap) { $h = $swap($base); add_filter('upload_dir', $h); $x = $go(); remove_filter('upload_dir', $h); return $x; };
$bare = preg_replace('#^https?://#', '', $up['baseurl']);
t('the plain case', $send($url, $name), $url);
t('https page, http in the settings', $with('http://' . $bare, function () use ($send, $bare, $rel, $name) { return $send('https://' . $bare . $rel, $name); }), 'https://' . $bare . $rel);
t('uploads on a subdomain', $with('https://files.example.test/up', function () use ($send, $rel, $name) { return $send('https://files.example.test/up' . $rel, $name); }), 'https://files.example.test/up' . $rel);
t('a CDN plugin rewrote the address: the entry gets the site\'s own', $send('https://cdn.example.test/x' . $rel, $name), $url);
t('a foreign address of a file that does not exist', $send('https://evil.example.test/efb-PLG-261230-AAAAAAAAAAAA.pdf', 'efb-PLG-261230-AAAAAAAAAAAA.pdf'), 'refused not_owned');
t('another visitor\'s token', $send($url, $name, 'bucket-b'), 'refused not_owned');
t('a script scheme never comes out', strpos($send('javascript:alert(1)//' . $name, $name), 'javascript'), false);
t('"../" out of the uploads folder', $send($up['baseurl'] . '/../../wp-config.php', 'wp-config.php'), 'refused not_owned');
$bad = $make('pdf', '<?php echo 1; ?>');
t('a file whose content is not its type', $send($bad['url'], wp_basename($bad['file'])), 'refused invalid');
$img = array_merge($field, array('file' => 'image', 'value' => 'image'));
t('a type the field does not take', $send($url, $name, 'bucket-a', $img), 'refused invalid');
/* a storage plugin's stream wrapper: no real path, file functions work */
class EfbTestBucket { public $context; private $h; public static $dir;
	private static function p($u) { return self::$dir . substr($u, strlen('efbbucket://files')); }
	function stream_open($p, $m) { $this->h = @fopen(self::p($p), $m); return (bool) $this->h; } function stream_read($n) { return fread($this->h, $n); } function stream_eof() { return feof($this->h); } function stream_stat() { return fstat($this->h); }
	function stream_seek($o, $w) { return fseek($this->h, $o, $w) === 0; } function stream_tell() { return ftell($this->h); } function stream_close() { fclose($this->h); } function url_stat($p, $f) { return @stat(self::p($p)); } function stream_set_option() { return false; } }
stream_wrapper_register('efbbucket', 'EfbTestBucket'); EfbTestBucket::$dir = $up['basedir'];
$s3 = function ($d) { $d['basedir'] = 'efbbucket://files'; $d['baseurl'] = 'https://bucket.example.test'; return $d; };
add_filter('upload_dir', $s3);
t('an uploads folder on a stream wrapper', $send('https://bucket.example.test' . $rel, $name), 'https://bucket.example.test' . $rel);
t('… "../" there', $send('https://bucket.example.test/../x' . $rel, $name) === 'https://bucket.example.test/../x' . $rel, false);
remove_filter('upload_dir', $s3);

/* B */
$zip = function ($part) use (&$files) { $f = wp_tempnam('efb'); $files[] = $f; $z = new ZipArchive(); $z->open($f, ZipArchive::OVERWRITE); $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>'); $z->addFromString('_rels/.rels', '<x/>'); $z->addFromString($part, '<x/>'); $z->close(); return (string) file_get_contents($f); };
$val = function ($ext, $body, $preset) use (&$files) { $f = wp_tempnam('efb'); $files[] = $f; file_put_contents($f, $body); return G::validate_stored_file($f, 'x.' . $ext, array('source' => 'form', 'field_extensions' => G::field_extensions(array('type' => 'file', 'file' => $preset, 'value' => $preset), 'form'))) === true; };
if (class_exists('ZipArchive')) {
	t('.dotx and .pptm', array($val('dotx', $zip('word/document.xml'), 'document'), $val('pptm', $zip('ppt/presentation.xml'), 'document')), array(true, true));
}
$aac = str_repeat("\xFF\xF1\x50\x80\x02\x1F\xFC" . str_repeat("\x21", 9), 40);
t('.aac', $val('aac', $aac, 'media'), true);
t('PHP or HTML under those names', array($val('dotx', '<?php echo 1;', 'document'), $val('pptm', '<html><script>1</script></html>', 'document'), $val('aac', '<?php echo 1;', 'media'), $val('webp', '<svg onload=alert(1)>', 'image')), array(false, false, false, false));
$tgz = gzencode('x'); $r = $make('tgz', $tgz);
t('.tgz is stored', array($r['error'], is_file((string) $r['file'])), array('', true));
t('…and WordPress itself takes it no more than before', wp_check_filetype('a.tgz')['ext'], false);
$less = function ($m) { unset($m['tgz']); return $m; }; add_filter('upload_mimes', $less);
t('.tgz where the site\'s list leaves it out', $make('tgz', $tgz)['error'], 'type'); remove_filter('upload_mimes', $less);
t('a script is not', $make('php', '<?php')['error'], 'type');

/* C */
$tests = function () { return apply_filters('site_status_tests', array('direct' => array(), 'async' => array()))['direct']; };
G::note_store(''); t('nothing in Site Health while files are stored', isset($tests()['efb_upload_store']), false);
G::note_store('<b>Unable to create directory</b> uploads/2026/12. Is its parent directory writable by the server?');
$h = \Emsfb\Uploads::site_health_store();
t('a file that could not be stored: Site Health says so', array(isset($tests()['efb_upload_store']), $h['status'], strpos($h['description'], 'Unable to create directory uploads') !== false, strpos($h['description'], '<b>')), array(true, 'critical', true, false));
G::note_store(''); t('the next stored file clears it', isset($tests()['efb_upload_store']), false);
t('the visitor\'s sentence is not about the type', G::store_message() !== G::type_message() && stripos(G::store_message(), 'store') !== false, true);

/* D */
$box = function ($n, $b) { return pack('N', strlen($b) + 8) . $n . $b; };
$ftyp = $box('ftyp', 'iso5' . pack('N', 512) . 'iso5iso6mp41');
$mvhd = function ($len) use ($box) { return $box('mvhd', pack('NNNNN', 0, 0, 0, 1000, $len) . str_repeat("\0", 80)); };
$trak = $box('trak', $box('tkhd', pack('NNNN', 0, 0, 0, 1) . str_repeat("\0", 68)) . $box('mdia', $box('mdhd', pack('NNNNN', 0, 0, 0, 48000, 0) . "\0\0\0\0")));
$moof = function ($from, $n) use ($box) { return $box('moof', $box('mfhd', pack('NN', 0, 1)) . $box('traf', $box('tfhd', pack('NNN', 8, 1, 1024)) . $box('tfdt', pack('NN', 0, $from)) . $box('trun', pack('NN', 0, $n)))) . $box('mdat', str_repeat('x', 100)); };
$len = function ($body) use (&$files) { $f = wp_tempnam('efb'); $files[] = $f; file_put_contents($f, $body); return round(G::mp4_length($f), 2); };
t('MP4 with its length in the header', $len($ftyp . $box('moov', $mvhd(12500) . $trak) . $box('mdat', 'x')), 12.5);
t('MP4 in fragments (length 0 in the header)', $len($ftyp . $box('moov', $mvhd(0) . $trak) . $moof(0, 47) . $moof(48128, 94)), 3.01);
t('none in a file that is no MP4, is cut or lies about its boxes', array($len('hello'), $len($ftyp), $len($ftyp . pack('N', 4) . 'moov'), $len($ftyp . pack('N', 0x7fffffff) . 'moov' . 'x'), $len('')), array(0.0, 0.0, 0.0, 0.0, 0.0));

echo "\nRESULTS: {$passed} passed, {$failed} failed\n"; exit($failed ? 1 : 0);
