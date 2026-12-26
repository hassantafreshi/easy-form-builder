<?php
/**
 * F10 phase 2 (§17.3): the PDF viewer (type pdfview) in the PHP renderer (Emsfb\Formbuilder) and its JS twin.
 *
 *  1  The markup: <object data type="application/pdf"> with the "Open the PDF" link inside it (a browser without a PDF
 *     viewer shows the link), the card for narrow screens, the download link (on by default, off with pdf_dl "0"),
 *     the height from pdf_height (300 / 450 / 600 / 800, else 600), an accessible name (the title, else "PDF
 *     document"); no answer input; title and description escaped.
 *  2  Only a PDF of this site: same host (http / https) or a path; another host, javascript:, data:, a protocol-
 *     relative address, an address that is not .pdf or that holds a quote: no viewer ("No PDF chosen yet").
 *     Review 2 S22: the site_url host, the upload base URL's host (wp_get_upload_dir()) and an attachment address
 *     WordPress resolves (attachment_url_to_postid, an offloaded library) count as this site; the builder's twin
 *     reads the same host list (efb_var.pdf_hosts) and accepts a PDF picked from the media library.
 *  3  Closing tags: a heading, a PDF viewer and a text field open and close the same number of <div>.
 *  4  The JS twin (efbLayoutPdfMarkup in layout-builder-efb.js) prints the same string; on the canvas (inert) it
 *     draws the card only (never loads the PDF) and its links are out of the tab order.
 *  5  No row is kept for it: validate_required_fields_present_efb treats it as structure even with required set.
 *
 * Run: php tests/test-pdfview-render.php
 */
$passed = 0;
$failed = 0;
function t($name, $actual, $expected) {
	global $passed, $failed;
	if ($actual === $expected) { echo "[PASS] {$name}\n"; $passed++; return; }
	echo "[FAIL] {$name}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
	$failed++;
}
if (!function_exists('get_locale')) { function get_locale() { return 'en_US'; } }
if (!function_exists('wp_parse_url')) { function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } }
if (!function_exists('home_url')) { function home_url($p = '') { return 'https://site.example' . $p; } }
// Review 2 S22: the admin works on www., the uploads sit on a media host, an offload plugin resolves its S3 address.
if (!function_exists('site_url')) { function site_url($p = '') { return 'https://www.site.example' . $p; } }
if (!function_exists('wp_get_upload_dir')) { function wp_get_upload_dir() { return array('baseurl' => 'https://media.site.example/wp-content/uploads'); } }
if (!function_exists('attachment_url_to_postid')) { function attachment_url_to_postid($u) { return $u === 'https://bucket.s3.example/2026/12/terms.pdf' ? 42 : 0; } }
require __DIR__ . '/field-rules-render-lib.php';
if (!class_exists('\\Emsfb\\Layout')) require_once __DIR__ . '/../includes/class-Emsfb-layout.php';
$TX = array('tfnapca' => 'Not available', 'thisFeatureAvailableFreePlusPro' => 'Free Plus', 'updateUrbrowser' => 'Update your browser', 'nothingSelected' => 'Nothing selected');

function efb_pdf_render(array $rows, $i, $fid = 7) {
	global $TX;
	$all = array((object) array('type' => 'form', 'steps' => 1, 'formName' => 'T'), (object) array('type' => 'step', 'id_' => '1', 'step' => '1', 'name' => 'S'));
	foreach ($rows as $r) $all[] = json_decode(json_encode($r));
	$fb = new \Emsfb\Formbuilder($all, true);
	$r = $fb->addNewElement_efb($i, $all[$i]->id_, $fid, $TX, true);
	return is_array($r) ? (string) $r[0] : (string) $r;
}
$pdf = function ($id, $extra = array()) { return array_merge(array('id_' => $id, 'dataId' => $id . '-id', 'type' => 'pdfview', 'elementId' => 'pdfview', 'name' => 'Terms of service', 'message' => '', 'step' => '1', 'amount' => '2', 'size' => '100', 'classes' => '', 'src' => 'https://site.example/wp-content/uploads/2026/12/terms.pdf', 'pdf_height' => '600', 'pdf_dl' => '1'), $extra); };
$src = 'https://site.example/wp-content/uploads/2026/12/terms.pdf';

/* 1 */
$h = efb_pdf_render(array($pdf('p1', array('message' => 'Read <b>all</b>', 'pdf_height' => '450'))), 2);
t('1 starts with a block element inside the field wrapper', (bool) preg_match('/^<!--startTag pdfview--><div class="efb my-1 mx-0 pdfview/', $h), true);
t('1 <object type="application/pdf"> with the link inside it, the height and the accessible name',
	strpos($h, '<object class="efb efb-pdf-obj fitvidsignore intrinsic-ignore rounded-3" data="' . $src . '" type="application/pdf" style="height:450px;min-height:450px" aria-label="Terms of service"><a class="efb btn efb-pdf-open" href="' . $src . '" target="_blank" rel="noopener">') !== false, true);
t('1 the card for narrow screens and the download link', strpos($h, '<div class="efb efb-pdf-card rounded-3">') !== false && strpos($h, '<a class="efb" href="' . $src . '" download>Download the PDF</a>') !== false, true);
t('1 no answer input; the description escaped', array(strpos($h, 'emsFormBuilder_v'), strpos($h, 'Read &lt;b&gt;all&lt;/b&gt;') !== false), array(false, true));
$h = efb_pdf_render(array($pdf('p2', array('pdf_dl' => '0', 'pdf_height' => '9999', 'name' => ''))), 2);
t('1 pdf_dl "0": no download link; a height not in the list is 600; no title: named "PDF document"', array(strpos($h, ' download>'), strpos($h, 'height:600px') !== false, strpos($h, 'aria-label="PDF document"') !== false, strpos($h, 'efb-pdf-title')), array(false, true, true, false));
$h = efb_pdf_render(array($pdf('p3', array('name' => 'A "q" <img src=x onerror=alert(1)>', 'classes' => 'a,b"><script>'))), 2);
t('1 a hostile title and class never become markup', strpos($h, '<img') === false && strpos($h, '<script') === false && strpos($h, 'A &quot;q&quot; &lt;img') !== false, true);

/* 2 */
$cases = array(
	'https://site.example/a/b.PDF' => true, 'http://SITE.example/x.pdf?ver=2' => true, '/wp-content/uploads/x.pdf' => true,
	'https://evil.example/x.pdf' => false, 'javascript:alert(1)//.pdf' => false, 'data:application/pdf;base64,AAAA.pdf' => false, '//evil.example/x.pdf' => false,
	'https://site.example/x.docx' => false, 'https://site.example/x".pdf' => false, 'ftp://site.example/x.pdf' => false, '' => false,
);
$got = array();
foreach ($cases as $u => $ok) $got[$u] = \Emsfb\Formbuilder::pdf_src_efb($u) !== '';
t('2 only a PDF of this site (same host or a path, http / https, .pdf)', $got, $cases);
$s22 = array('https://www.site.example/wp-content/uploads/t.pdf' => true, 'https://media.site.example/wp-content/uploads/2026/12/t.pdf' => true,
	'https://bucket.s3.example/2026/12/terms.pdf' => true, 'https://bucket.s3.example/2026/12/other.pdf' => false, 'https://evil.example/wp-content/uploads/t.pdf' => false);
$got = array();
foreach ($s22 as $u => $ok) $got[$u] = \Emsfb\Formbuilder::pdf_src_efb($u) !== '';
t('2 S22: the site_url host, the upload base host and a resolved attachment are this site; another host is not', $got, $s22);
$node = 'global.window = global; global.document = { createElement: () => ({}) }; global.location = { hostname: "www.site.example" }; global.efb_var = { pdf_hosts: ' . json_encode(\Emsfb\Layout::pdf_hosts()) . ' }; require(' . json_encode(__DIR__ . '/../includes/admin/assets/js/layout-builder-efb.js') . ');'
	. ' console.log(JSON.stringify(["https://media.site.example/u/t.pdf", "https://SITE.example/t.pdf", "https://www.site.example/t.pdf", "https://evil.example/t.pdf"].map((u) => efbLayoutPdfSrc(u) !== "")));';
t('2 S22: the builder\'s twin reads the same hosts (efb_var.pdf_hosts)', json_decode((string) shell_exec('node -e ' . escapeshellarg($node)), true), array(true, true, true, false));
$h = efb_pdf_render(array($pdf('p4', array('src' => 'https://evil.example/x.pdf'))), 2);
t('2 another site: no viewer, no link, "No PDF chosen yet"', array(strpos($h, '<object'), strpos($h, 'evil.example'), strpos($h, 'No PDF chosen yet.') !== false), array(false, false, true));

/* 3 */
$rows = array(
	array('id_' => 'h1', 'dataId' => 'h1-id', 'type' => 'heading', 'value' => 'Welcome', 'step' => '1', 'amount' => '2', 'classes' => '', 'el_text_size' => 'fs-4', 'el_text_color' => 'text-dark'),
	$pdf('p5'),
	efb_fr_field('t1', 'text', array('amount' => '4')),
);
$all = '';
foreach (array(2, 3, 4) as $i) $all .= efb_pdf_render($rows, $i);
t('3 a heading, a PDF viewer and a text field: as many <div> opened as closed', substr_count($all, '<div') - substr_count($all, '</div>'), 0);

/* 4 */
$vectors = array($pdf('a1'), $pdf('a2', array('message' => 'Note & <i>x</i>', 'pdf_dl' => '0', 'pdf_height' => '300', 'classes' => 'my,extra')), $pdf('a3', array('name' => "ب \"x\" 'y' <z>", 'pdf_dl' => '')),
	$pdf('a4', array('src' => '/wp-content/uploads/t.pdf', 'pdf_height' => '800')), $pdf('a5', array('src' => 'https://evil.example/t.pdf')), $pdf('a6', array('src' => '', 'name' => '')));
$php = array();
foreach ($vectors as $v) {
	$fb = new \Emsfb\Formbuilder(array((object) array('type' => 'form'), (object) array('type' => 'step', 'id_' => '1'), json_decode(json_encode($v))), true);
	$php[] = $fb->generate_pdfview_efb(json_decode(json_encode($v)), 7);
}
$node = 'global.window = global; global.document = { createElement: () => ({}) }; require(' . json_encode(__DIR__ . '/../includes/admin/assets/js/layout-builder-efb.js') . '); const v = JSON.parse(process.argv[1]);'
	. ' console.log(JSON.stringify({ page: v.map((r) => efbLayoutPdfMarkup(r, 7, false, "site.example")), canvas: efbLayoutPdfMarkup(v[0], 7, true, "site.example") }));';
$js = json_decode((string) shell_exec('node -e ' . escapeshellarg($node) . ' ' . escapeshellarg(json_encode($vectors))), true);
$same = 0;
foreach ($php as $k => $m) { if (isset($js['page'][$k]) && $js['page'][$k] === $m) $same++; else t("4 vector {$k}: JS = PHP", isset($js['page'][$k]) ? $js['page'][$k] : null, $m); }
t('4 the JS twin prints the PHP markup byte for byte (' . count($php) . ' rows)', $same, count($php));
$c = isset($js['canvas']) ? $js['canvas'] : '';
t('4 the canvas: the card only (no <object>, the PDF is not loaded), links out of the tab order', array(strpos($c, '<object'), strpos($c, 'efb-pdf-canvas') !== false, substr_count($c, 'tabindex="-1"')), array(false, true, 2));

/* 5 */
$pub = file_get_contents(__DIR__ . '/../includes/class-Emsfb-public.php');
t('5 pdfview is structure for the required check (never "required" without an input)', (bool) preg_match("/static \\\$structural_types = \[[^\]]*'pdfview'/", $pub), true);

echo "\nRESULTS: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
