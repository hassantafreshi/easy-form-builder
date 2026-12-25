<?php
/**
 * Not a test. A test that copies the test site's files and then changes or deletes the copy's data (deactivate, delete
 * the plugin, scrub the entries) must own the copy's database as well (QA r21, decision 23). A SQLite site keeps its
 * database in wp-content, so the copy has its own; a MySQL / MariaDB copy still reads the SITE's database through its
 * wp-config.php: the test then dropped the site's forms and entries.
 *
 *   if ($why = efb_site_copy_own_db($copy, 'wp_efb')) { … say why, stop … }
 *
 * On MySQL the site's tables are cloned under a prefix of the copy, in the same database, and dropped again when the
 * test calls efb_site_copy_drop() (those of a killed run: by a later start, after six hours). Nothing is changed before the copy's own
 * wp-load.php says that its database, wp-content and uploads are its own; else the reason is returned.
 *
 * @param string   $copy The copy's folder (its real path).
 * @param callable $wp   Runs WP-CLI in the copy: function (string $args): array(int $code, string $output).
 * @return string '' when the copy is safe to change, else why it is not.
 */
function efb_site_copy_own_db($copy, callable $wp) {
	$copy = rtrim((string) realpath($copy), '/');
	$file = dirname($copy) . '/copy-db-' . getmypid() . '.php';
	$run = function ($code) use ($wp, $file) {
		file_put_contents($file, "<?php\n" . $code);
		list(, $o) = $wp('--skip-plugins eval-file ' . escapeshellarg($file));
		@unlink($file);
		return preg_match('/^EFB-COPY (.*)$/m', $o, $m) ? (array) json_decode($m[1], true) : array('error' => trim($o));
	};
	$ask = 'global $wpdb; $u = wp_upload_dir(null, false); $f = defined("FQDB") ? FQDB : (defined("DB_PATH") ? DB_PATH : ""); $s = defined("SQLITE_DB_DROPIN_VERSION") || defined("SQLITE_DRIVER_VERSION") || stripos((string) @file_get_contents(WP_CONTENT_DIR . "/db.php"), "sqlite") !== false;'
		. ' echo "\nEFB-COPY ", json_encode(array("root" => realpath(ABSPATH), "content" => realpath(WP_CONTENT_DIR), "plugins" => realpath(WP_PLUGIN_DIR) ?: "", "uploads" => realpath($u["basedir"]) ?: "", "sqlite" => $s, "file" => $f ? (realpath($f) ?: $f) : "", "prefix" => $wpdb->prefix, "multi" => is_multisite())), "\n";';
	$in = function ($p) use ($copy) { return $p === $copy || strpos((string) $p, $copy . '/') === 0; };
	$at = $run($ask);
	if (!isset($at['prefix'])) return 'the copy does not answer: ' . substr((string) ($at['error'] ?? ''), 0, 300);
	foreach (array('root', 'content', 'plugins', 'uploads') as $k) if ($at[$k] !== '' && !$in($at[$k])) return "the copy uses the site's own {$k} folder ({$at[$k]})";
	if ($at['sqlite']) return $in($at['file']) ? '' : "the copy uses the site's own database ({$at['file']})";
	if ($at['multi']) return 'a network of sites on MySQL is not copied';

	$new = 'zcopy' . bin2hex(random_bytes(4)) . '_'; // not efb…: the plugin's own names begin so
	$drop = function ($where) use ($run) {
		return $run('global $wpdb; foreach ($wpdb->get_col("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND ' . $where . '") as $t) if (preg_match("/^zcopy[0-9a-f]{8}_/", $t)) $wpdb->query("DROP TABLE IF EXISTS `$t`"); echo "\nEFB-COPY {}\n";');
	};
	$drop("TABLE_NAME LIKE 'zcopy%' AND CREATE_TIME < NOW() - INTERVAL 6 HOUR");
	$GLOBALS['efb_site_copy_drop'] = function () use ($drop, $new) { $drop("TABLE_NAME LIKE '{$new}%'"); };
	$r = $run('global $wpdb; $old = $wpdb->prefix; $new = ' . var_export($new, true) . '; $n = 0; $bad = array();'
		. ' foreach ($wpdb->get_col($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($old) . "%")) as $t) { if (strpos($t, "zcopy") === 0) continue; $c = $new . substr($t, strlen($old)); if (false === $wpdb->query("CREATE TABLE `$c` LIKE `$t`") || false === $wpdb->query("INSERT INTO `$c` SELECT * FROM `$t`")) $bad[] = $t . ": " . $wpdb->last_error; else $n++; }'
		. ' $wpdb->query($wpdb->prepare("UPDATE `{$new}options` SET option_name = %s WHERE option_name = %s", $new . "user_roles", $old . "user_roles"));'
		. ' $wpdb->query($wpdb->prepare("UPDATE `{$new}usermeta` SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d)) WHERE meta_key LIKE %s", $new, strlen($old) + 1, $wpdb->esc_like($old) . "%"));'
		. ' echo "\nEFB-COPY ", json_encode(array("n" => $n, "bad" => $bad)), "\n";');
	if (empty($r['n']) || !empty($r['bad'])) return 'the site\'s tables could not be cloned for the copy: ' . substr(json_encode($r), 0, 300);
	$cfg = $copy . '/wp-config.php'; // the copy's file; a site whose wp-config.php lies one folder up is not copied with it
	if (!is_file($cfg)) return 'the copy has no wp-config.php of its own';
	file_put_contents($cfg, preg_replace('/^[ \t]*\$table_prefix\s*=.*$/m', '$table_prefix = \'' . $new . '\';', (string) file_get_contents($cfg), 1));
	$at = $run($ask);
	return ($at['prefix'] ?? '') === $new ? '' : "the copy did not take its own table prefix (it reads {$at['prefix']})";
}

/** Drops the copy's tables; a test calls it at its end, before it removes the copy's folder. */
function efb_site_copy_drop() {
	if (isset($GLOBALS['efb_site_copy_drop'])) $GLOBALS['efb_site_copy_drop']();
	unset($GLOBALS['efb_site_copy_drop']);
}
