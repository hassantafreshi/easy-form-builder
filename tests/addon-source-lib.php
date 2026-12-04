<?php
/**
 * Where a core test reads an add-on's source (P2 final-escape r2).
 *
 * Order: the env variable the test names (e.g. EFB_GOOGLESHEET_DIR), then vendor/<addon> next to this core.
 * No machine path is hard-coded. When that folder is a git checkout that is only BEHIND its origin/dev4 for the
 * add-on (an old checkout with no local change to it), the test reads origin/dev4's copy instead, so the result
 * never depends on how up to date the local add-ons checkout is. Local changes (commits ahead or edits) are tested
 * as they are.
 *
 * efb_t_addon_source('googlesheet', 'EFB_GOOGLESHEET_DIR', 'class-Emsfb-googlesheet.php')
 *   → array('path' => readable file, 'from' => description) or null when the add-on is not there.
 */
if (!function_exists('efb_t_addon_source')) {
	function efb_t_addon_source($addon, $env, $rel) {
		$dir = $env !== '' ? (string) getenv($env) : '';
		if ($dir !== '') {
			return is_readable($dir . '/' . $rel) ? array('path' => $dir . '/' . $rel, 'from' => $env) : null;
		}
		$dir = realpath(__DIR__ . '/../vendor/' . $addon);
		if ($dir === false || !is_readable($dir . '/' . $rel)) return null;
		$file = $dir . '/' . $rel;
		$cwd = $dir;
		$git = function ($args) use (&$cwd) {
			$out = array(); $code = 1;
			@exec('git -C ' . escapeshellarg($cwd) . ' ' . $args . ' 2>/dev/null', $out, $code);
			return $code === 0 ? implode("\n", $out) : null;
		};
		$top = $git('rev-parse --show-toplevel');
		if ($top === null || $top === '') return array('path' => $file, 'from' => 'vendor/' . $addon);
		$cwd = $top; // pathspecs below are relative to the top of the checkout
		$sub = ltrim(substr($dir, strlen($top)), '/');
		$behind = $git('rev-list --count HEAD..origin/dev4 -- ' . escapeshellarg($sub));
		$ahead = $git('rev-list --count origin/dev4..HEAD -- ' . escapeshellarg($sub));
		$dirty = $git('status --porcelain -- ' . escapeshellarg($sub));
		if ($behind !== null && (int) $behind > 0 && $ahead === '0' && $dirty === '') {
			$blob = $git('show ' . escapeshellarg('origin/dev4:' . ($sub !== '' ? $sub . '/' : '') . $rel));
			if ($blob !== null) {
				$tmp = sys_get_temp_dir() . '/efb-addon-src-' . md5($top . $sub . $rel) . '-' . basename($rel);
				file_put_contents($tmp, $blob . "\n");
				return array('path' => $tmp, 'from' => "origin/dev4 (the local checkout is $behind commit(s) behind for $sub/)");
			}
		}
		return array('path' => $file, 'from' => 'vendor/' . $addon);
	}
}
