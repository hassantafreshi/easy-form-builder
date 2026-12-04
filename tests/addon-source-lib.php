<?php
/**
 * Where a core test reads an add-on's source (twin of tests/addon-source-lib.js).
 *
 * Order: the env variable the test names (e.g. EFB_GOOGLESHEET_DIR), then vendor/<addon> next to this core; no
 * machine path and no branch name is hard-coded. The test always reads the add-on files that are INSTALLED there
 * (what ships from that checkout), never a copy from some branch: a stale add-on fails the test instead of a newer
 * copy passing in its place.
 *
 *  - When vendor/<addon> is a git checkout whose branch is behind its upstream (its @{u}, whatever branch that is;
 *    counted for the add-on folder only), 'warn' says so, and the test prints it as a [WARN] line next to the result.
 *  - EFB_ADDON_REF=<git ref> (e.g. origin/dev4, a release tag) reads that ref's blob of the file instead, byte for
 *    byte (written to a temporary file as git printed it), for a deliberate check of another branch.
 *
 * efb_t_addon_source('googlesheet', 'EFB_GOOGLESHEET_DIR', 'class-Emsfb-googlesheet.php')
 *   → array('path' => readable file, 'from' => description, 'warn' => '' or a sentence) or null when it is not there.
 */
if (!function_exists('efb_t_addon_source')) {
	function efb_t_addon_source($addon, $env, $rel) {
		$dir = $env !== '' ? (string) getenv($env) : '';
		if ($dir !== '') {
			return is_readable($dir . '/' . $rel) ? array('path' => $dir . '/' . $rel, 'from' => "$env ($dir/$rel)", 'warn' => '') : null;
		}
		$dir = realpath(__DIR__ . '/../vendor/' . $addon);
		if ($dir === false || !is_readable($dir . '/' . $rel)) return null;
		$file = $dir . '/' . $rel;
		/* Raw stdout of git (byte-exact), or null when git fails. */
		$git = function ($args) use ($dir) {
			$p = @proc_open(array_merge(array('git', '-C', $dir), $args), array(1 => array('pipe', 'w'), 2 => array('file', '/dev/null', 'w')), $pipes);
			if (!is_resource($p)) return null;
			$out = stream_get_contents($pipes[1]);
			fclose($pipes[1]);
			return proc_close($p) === 0 ? $out : null;
		};
		$top = trim((string) $git(array('rev-parse', '--show-toplevel')));
		$sub = $top !== '' ? ltrim(substr($dir, strlen($top)), '/') : '';
		$ref = (string) getenv('EFB_ADDON_REF');
		if ($ref !== '' && $top !== '') {
			$blob = $git(array('show', $ref . ':' . ($sub !== '' ? $sub . '/' : '') . $rel));
			if ($blob === null) return null;
			$tmp = sys_get_temp_dir() . '/efb-addon-src-' . md5($top . $sub . $rel . $ref) . '-' . basename($rel);
			file_put_contents($tmp, $blob);
			return array('path' => $tmp, 'from' => "$ref (EFB_ADDON_REF)", 'warn' => '');
		}
		$warn = '';
		if ($top !== '') {
			$up = trim((string) $git(array('rev-parse', '--abbrev-ref', '--symbolic-full-name', '@{u}')));
			$behind = $up !== '' ? (int) trim((string) $git(array('rev-list', '--count', 'HEAD..@{u}', '--', '.'))) : 0;
			if ($behind > 0) $warn = "the installed $addon add-on is $behind commit(s) behind $up ($dir): this run tests the installed, older files; update that checkout (or set EFB_ADDON_REF=$up) to test the newer code";
		}
		return array('path' => $file, 'from' => "vendor/$addon (installed files, $dir)", 'warn' => $warn);
	}
}
