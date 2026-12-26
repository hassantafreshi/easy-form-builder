<?php
/**
 * Not a test. HTTP helpers for the F11 tests against a real WordPress (the e2e site of
 * tests/e2e-wp, README there): forms are seeded through WP-CLI (tests/e2e-wp/ctl.php), then the
 * test speaks to the site exactly as a browser would — the page, forms/session/prepare,
 * forms/message/add, payments/create, the draft routes — with its own cookie jar.
 *
 * Environment (the e2e suite's): EFB_E2E_URL (default http://127.0.0.1:8088), EFB_E2E_WPCLI,
 * EFB_E2E_SITE_DIR. Without them, or when the site does not answer, the test prints [SKIP].
 * These tests write to that site (forms, entries, counters): run them under the e2e lock.
 */

// QA r21 T1: the command line processes this test starts are a test's own (tests/e2e-wp/mu-plugins/efb-e2e-0guard.php).
putenv('EFB_E2E_HELPER=1');

class EfbF11Http {
	public $base;
	public $wpcli;
	public $site;
	public $jar;
	public $root;
	private static $kept = false;
	/** false: this process is no test run (the keep guards play the owner): it does not keep the site by itself. */
	public $auto = true;

	public function __construct() {
		$this->base = rtrim(getenv('EFB_E2E_URL') ?: 'http://127.0.0.1:8088', '/');
		$this->wpcli = getenv('EFB_E2E_WPCLI') ?: 'wp';
		$this->site = getenv('EFB_E2E_SITE_DIR') ?: '';
		$this->root = dirname(__DIR__);
		$this->jar = sys_get_temp_dir() . '/efb-f11-jar-' . getmypid() . '-' . mt_rand(1000, 9999);
	}

	/** null when the site can be used, else the reason to skip. */
	public function unavailable() {
		if ($this->site === '' || !is_dir($this->site)) return 'EFB_E2E_SITE_DIR is not set (see tests/e2e-wp/README.md)';
		$r = $this->http('GET', '/wp-json/', null, array(), false);
		if ($r['status'] < 200 || $r['status'] >= 500) return 'the site at ' . $this->base . ' does not answer';
		return null;
	}

	public function ctl($cmd, ...$args) {
		if (strpos((string) $cmd, 'site-') !== 0) $this->auto_keep();
		$parts = array_merge(preg_split('/\s+/', trim($this->wpcli)), array('eval-file', $this->root . '/tests/e2e-wp/ctl.php', $cmd), array_map('strval', $args), array('--path=' . $this->site, '--allow-root'));
		$line = implode(' ', array_map('escapeshellarg', $parts)) . ' 2>/dev/null';
		$out = shell_exec($line);
		$lines = array_values(array_filter(explode("\n", (string) $out), 'strlen'));
		$last = $lines ? end($lines) : '';
		return json_decode($last, true);
	}

	/**
	 * QA r20 T4 (decision 23 on test sites): every run that changes the site keeps it, from its first helper call or its
	 * first request that is not a GET on: the settings row, the plan, the licence state, the language and the request
	 * diagnostics go back when the run ends (QA r17 T4 kept the language only), and the forms, entries, pages and accounts its helper calls made go with it.
	 * A test that changes more names calls keep_site() itself, before anything else.
	 */
	public function auto_keep() {
		if (!$this->auto || self::$kept || getenv('EFB_E2E_KEEP_PID') || $this->site === '') return;
		self::$kept = true;
		try { $this->keep_site(array('WPLANG', 'usermeta:locale')); } catch (\Throwable $e) { echo "(the site could not be kept: {$e->getMessage()})\n"; }
	}

	/**
	 * QA r14 T3 (decision 23 on test sites): the owner's settings as stored now, and put back exactly at the end of
	 * the run (also after a failure or an exception). $extra: more option names the test sets (removed again when
	 * they did not exist; a name ending in % is a pattern). Returns the snapshot (see restore_site()).
	 * QA r15 T3: also when the run is stopped: Ctrl-C, SIGTERM (the suite's timeout) and SIGHUP end it through exit,
	 * so the shutdown function runs; after a kill -9 the snapshot stays kept on the site (ctl site-keep) and the next
	 * test that keeps the site puts it back first.
	 * QA r17 T4: $only keeps only the names in $extra (not the settings row, the plan or the mail recorder).
	 */
	public function keep_site(array $extra = array(), $only = false) {
		$pid = getmypid();
		self::$kept = true; // QA r20 T4
		$snap = $this->ctl('site-keep', (string) $pid, implode(',', array_merge($only ? array('!only') : array(), $extra)));
		if (!is_array($snap) || !array_key_exists('options', $snap)) throw new RuntimeException('site-keep failed');
		foreach ((array) ($snap['report'] ?? array()) as $line) echo $line, "\n"; // QA r16 T3/T4: what a stopped run had left
		putenv('EFB_E2E_KEEP_PID=' . $pid); // QA r16 T4: each ctl call records how this run left the site
		register_shutdown_function(function () use ($pid) {
			if (getmypid() !== $pid) return;
			$r = $this->ctl('site-release', (string) $pid);
			foreach ((array) ($r['refused'] ?? array()) as $line) echo $line, "\n"; // QA r21 T1: a real provider was asked, no stand-in answered
		});
		if (function_exists('pcntl_signal') && function_exists('pcntl_async_signals')) {
			pcntl_async_signals(true);
			foreach (array(SIGINT, SIGTERM, SIGHUP) as $sig) pcntl_signal($sig, function ($s) { echo "\n(stopped by signal {$s}: the site's settings are put back)\n"; exit(128 + $s); });
		}
		return $snap;
	}

	/**
	 * QA r17 T4 (decision 23 on test sites): writes a temporary mu-plugin of this run at $path (in the site's mu-plugins)
	 * and records it first (wp-content/efb-e2e-made/<file>.json: this process, its start time, the file's sha1, like
	 * wp-env.js captureMail), so that if the run is killed the next start, or any later ctl call, removes it while it is
	 * still exactly what was written. It is also removed when this process ends. Returns the bytes written, or false.
	 */
	public function temp_mu($path, $src) {
		// QA r21 T1 (a test run is a guest on the site): the file is there for this run's own processes only
		// (tests/e2e-wp/mu-plugins/efb-e2e-0guard.php); for the owner and for visitors it returns at its first line.
		// A namespace or declare() of its own may not come after another line, and such a file would stop the whole site: it runs in an eval.
		if (preg_match('/^<\?php\s/', $src) && strpos($src, 'efb_e2e_guest_free') === false) {
			if (preg_match('/^\s*(namespace|declare)\b/m', $src)) $src = "<?php\neval( '?>' . base64_decode( '" . base64_encode($src) . "' ) );\n";
			$src = preg_replace('/^<\?php[ \t]*\r?\n?/', "<?php\nif ( ! function_exists( 'efb_e2e_guest_free' ) && is_readable( __DIR__ . '/efb-e2e-0guard.php' ) ) require_once __DIR__ . '/efb-e2e-0guard.php';\n"
				. "if ( ! function_exists( 'efb_e2e_guest_free' ) || ! efb_e2e_guest_free() ) return; // QA r21 T1: a test run's own processes only\n", $src, 1);
		}
		$lint = tempnam(sys_get_temp_dir(), 'efb-mu-');
		file_put_contents($lint, $src);
		exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($lint) . ' 2>&1', $why, $bad);
		@unlink($lint);
		if ($bad) throw new RuntimeException('temp_mu: PHP does not accept ' . basename($path) . ', it would stop the site for everybody: ' . implode(' ', $why));
		$mu = rtrim($this->site, '/') . '/wp-content/mu-plugins';
		$made = rtrim($this->site, '/') . '/wp-content/efb-e2e-made';
		$file = $mu . '/' . basename($path);
		$rec = $made . '/' . basename($path) . '.json';
		$pid = getmypid();
		$start = null;
		$st = @file_get_contents("/proc/{$pid}/stat");
		if ($st !== false) { $f = explode(' ', substr($st, strrpos($st, ')') + 2)); $start = isset($f[19]) ? (string) $f[19] : null; }
		@mkdir($mu, 0777, true);
		@mkdir($made, 0777, true);
		file_put_contents($rec, json_encode(array('file' => basename($path), 'kind' => 'temp', 'pid' => $pid, 'start' => $start, 't' => microtime(true), 'sha1' => sha1($src))));
		register_shutdown_function(function () use ($file, $rec, $made, $pid, $src) {
			if (getmypid() !== $pid) return;
			if (is_file($file) && sha1_file($file) === sha1($src)) @unlink($file);
			@unlink($rec);
			@rmdir($made);
		});
		$t = $file . '.' . $pid . '.tmp'; // in one step: a visitor never loads half a file
		return strlen($src) === file_put_contents($t, $src) && rename($t, $file) ? strlen($src) : false;
	}

	/**
	 * A test that names its visitors with X-Forwarded-For stands behind the site's own proxy: the owner declares it
	 * (filter efb_trusted_proxies), since a private address is no longer trusted by itself. For this run only.
	 */
	public function declare_proxy() {
		static $done = false;
		if ($done || $this->site === '') return;
		$done = true;
		$this->temp_mu('efb-f11-proxy-' . getmypid() . '.php', "<?php add_filter('efb_trusted_proxies', function (\$l) { return array_merge((array) \$l, array('127.0.0.0/8', '::1')); });\n");
	}

	/** Put a keep_site() snapshot back; true when the stored values are again what they were. */
	public function restore_site(array $snap) {
		$f = tempnam(sys_get_temp_dir(), 'efb-snap-');
		file_put_contents($f, json_encode($snap));
		$r = $this->ctl('site-restore', $f);
		@unlink($f);
		return is_array($r) && !empty($r['same']);
	}

	/** The header that marks a request as this run's (QA r21 T1/T2), for a test that builds its own curl handle. */
	public static function mark() {
		return 'X-EFB-E2E-Run: ' . (int) getenv('EFB_E2E_KEEP_PID');
	}

	public function fresh_jar() {
		@unlink($this->jar);
		$this->jar = sys_get_temp_dir() . '/efb-f11-jar-' . getmypid() . '-' . mt_rand(1000, 9999);
	}

	/** Headers every request gets too, until the test empties it again. */
	public $extra = array();

	/** @return array{status:int, json:mixed, body:string, headers:string} */
	public function http($method, $path, $body = null, array $headers = array(), $json = true, $jar = null) {
		if (!in_array(strtoupper($method), array('GET', 'HEAD', 'OPTIONS'), true)) $this->auto_keep();
		$headers += $this->extra;
		if (isset($headers['X-Forwarded-For'])) $this->declare_proxy();
		$ch = curl_init($this->base . $path);
		$h = array('Origin: ' . $this->base, 'Referer: ' . $this->base . '/');
		// QA r18 T1: the request carries this run's mark, so after a kill the site refuses it instead of counting its change as the owner's.
		// QA r21 T1/T2: the mark is also what makes a request the run's at all: the helpers' switches and the mail capture are
		// there only for marked requests, and a request without it is the owner's or a visitor's (efb-e2e-0guard.php).
		if (getenv('EFB_E2E_KEEP_PID') && !isset($headers['X-EFB-E2E-Run'])) $h[] = self::mark();
		foreach ($headers as $k => $v) $h[] = $k . ': ' . $v;
		if ($body !== null) {
			if ($json) { $h[] = 'Content-Type: application/json'; $body = is_string($body) ? $body : json_encode($body); }
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
		}
		curl_setopt_array($ch, array(CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $h,
			CURLOPT_COOKIEJAR => $jar ?: $this->jar, CURLOPT_COOKIEFILE => $jar ?: $this->jar, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => false));
		$raw = curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
		curl_close($ch);
		$raw = (string) $raw;
		$b = substr($raw, $hs);
		return array('status' => $status, 'json' => json_decode($b, true), 'body' => $b, 'headers' => substr($raw, 0, $hs));
	}

	public function page($fid) {
		$p = $this->ctl('page', (string) $fid);
		return parse_url($p['url'], PHP_URL_PATH) . (parse_url($p['url'], PHP_URL_QUERY) ? '?' . parse_url($p['url'], PHP_URL_QUERY) : '');
	}

	public function prepare($fid, $token = '') {
		return $this->http('POST', '/wp-json/Emsfb/v1/forms/session/prepare', array('form_id' => (int) $fid, 'runtime_token' => $token));
	}

	public static function uuid() {
		$b = random_bytes(16);
		$b[6] = chr((ord($b[6]) & 15) | 64);
		$b[8] = chr((ord($b[8]) & 63) | 128);
		$h = bin2hex($b);
		return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
	}

	/** Seconds a person takes to fill the form (a site's "minimum time" refuses a faster send, a payment always). */
	public $fill = 0;

	/** A submit as core-efb.js sends it, with a fresh session. $rows = list of answer rows. */
	public function submit($fid, array $rows, array $extra = array(), $prep = null, $route = 'forms/message/add') {
		$prep = $prep ?: $this->prepare($fid);
		if ($this->fill) usleep((int) ($this->fill * 1000000));
		$p = is_array($prep['json']) ? $prep['json'] : array();
		$nonce = isset($p['nonce']) ? $p['nonce'] : '';
		$sid = isset($p['sid']) ? $p['sid'] : '';
		foreach ($rows as $i => $r) $rows[$i] = array_merge(array('form_id' => (int) $fid, 'amount' => $i + 2), $r);
		$body = array_merge(array('id' => (int) $fid, 'type' => 'form', 'sid' => $sid, 'runtime_token' => isset($p['runtime_token']) ? $p['runtime_token'] : '', 'request_id' => self::uuid(), 'name' => 'F11 form', 'url' => $this->base . '/', 'page_id' => 0, 'value' => json_encode($rows)), $extra);
		return $this->http('POST', '/wp-json/Emsfb/v1/' . $route, $body, array('X-WP-Nonce' => $nonce, 'sid' => $sid, 'form-id' => (string) $fid));
	}

	/** The in-band answer of the submit route (wp_send_json_success / _error). */
	public static function answer($r) {
		$j = $r['json'];
		return is_array($j) && isset($j['data']) && is_array($j['data']) ? $j['data'] : (is_array($j) ? $j : array());
	}

	public function login($user, $pass) {
		$this->http('GET', '/wp-login.php', null, array(), false);
		$r = $this->http('POST', '/wp-login.php', http_build_query(array('log' => $user, 'pwd' => $pass, 'wp-submit' => 'Log In', 'testcookie' => '1')), array('Content-Type' => 'application/x-www-form-urlencoded', 'Cookie' => 'wordpress_test_cookie=WP%20Cookie%20check'), false);
		// The plugin gives the administrator its capabilities on the first admin request; the next one has them.
		if ($r['status'] === 302) $this->http('GET', '/wp-admin/admin-ajax.php?action=rest-nonce', null, array(), false);
		return $r['status'] === 302;
	}

	public function __destruct() { @unlink($this->jar); }
}
