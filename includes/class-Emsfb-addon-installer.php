<?php
/**
 * QA3-002: an add-on's package in vendor/: unzipped into a staging folder, then moved into place in one rename (an
 * outdated folder is moved aside, and put back when the new one cannot take its place); the opcode cache is told
 * (QA-4's fatal from stale cached files). remove_folder() serves Remove. A linked folder (a development checkout) is
 * never replaced or deleted.
 *
 * @package EasyFormBuilder
 */

namespace Emsfb;

if (!defined('ABSPATH')) {
	exit;
}

class Addon_Installer {

	/**
	 * Unzip $zip (one top folder named $folder) into $vendor_dir, replacing the folder already there in one step.
	 *
	 * @param string $zip        The downloaded package.
	 * @param string $vendor_dir The plugin's vendor/ folder.
	 * @param string $folder     The add-on's folder (stripe, paypal, …).
	 * @param string $temp_dir   A working folder on the same disk (the plugin's temp/).
	 * @return true|\WP_Error
	 */
	public static function install_zip($zip, $vendor_dir, $folder, $temp_dir) {
		$folder = (string) $folder;
		if (!preg_match('/^[a-z0-9_-]{1,40}$/', $folder)) {
			return new \WP_Error('addon_folder_invalid', esc_html__('Cannot install the add-on: its package name is not valid.', 'easy-form-builder'));
		}
		$vendor_dir = rtrim(wp_normalize_path((string) $vendor_dir), '/') . '/';
		$temp_dir   = rtrim(wp_normalize_path((string) $temp_dir), '/') . '/';
		$target     = $vendor_dir . $folder;
		if (is_link($target)) {
			return true; // A development checkout: never replaced (see the class comment).
		}
		if (!is_dir($temp_dir)) {
			wp_mkdir_p($temp_dir);
		}
		$stage = $temp_dir . 'stage-' . $folder . '-' . wp_generate_password(8, false, false) . '/';
		if (!wp_mkdir_p($stage)) {
			return new \WP_Error('addon_stage_failed', esc_html__('Cannot install the add-on: the plugin cannot write to its own temp folder.', 'easy-form-builder'));
		}
		$unzipped = unzip_file($zip, $stage);
		if (is_wp_error($unzipped)) {
			self::rrmdir(rtrim($stage, '/'));
			return new \WP_Error('unzip_failed', esc_html__('Cannot install add-ons of Easy Form Builder because the plugin is not able to unzip files', 'easy-form-builder') . ' (' . $unzipped->get_error_message() . ')');
		}
		$new = $stage . $folder;
		if (!is_dir($new) || is_link($new)) {
			self::rrmdir(rtrim($stage, '/'));
			/* translators: %s: the folder name an add-on package must hold (for example stripe) */
			return new \WP_Error('addon_package_invalid', sprintf(esc_html__('Cannot install the add-on: the downloaded package does not hold its folder "%s".', 'easy-form-builder'), $folder));
		}
		$old = '';
		if (file_exists($target)) {
			$old = $temp_dir . 'old-' . $folder . '-' . wp_generate_password(8, false, false);
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- one atomic move on the same disk; WP_Filesystem may need FTP details here
			if (!@rename($target, $old)) {
				self::rrmdir(rtrim($stage, '/'));
				return new \WP_Error('addon_replace_failed', esc_html__('Cannot update the add-on: its current folder cannot be moved. Check that the web server may write to the plugin\'s vendor folder.', 'easy-form-builder'));
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- see above
		if (!@rename($new, $target)) {
			if ($old !== '') {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- put the add-on back as it was
				@rename($old, $target);
			}
			self::rrmdir(rtrim($stage, '/'));
			return new \WP_Error('addon_replace_failed', esc_html__('Cannot install the add-on: its new folder cannot be moved into place. Check that the web server may write to the plugin\'s vendor folder.', 'easy-form-builder'));
		}
		if ($old !== '') {
			self::rrmdir($old);
		}
		self::rrmdir(rtrim($stage, '/'));
		self::invalidate_opcache($target);
		return true;
	}

	/**
	 * Download an add-on package from $url (its folder is the file's name: …/stripe.zip → stripe) and install it with
	 * install_zip(). The one download path of the Add-ons page and the recovery after an update.
	 *
	 * @return true|\WP_Error
	 */
	public static function download_and_install($url) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$folder = substr((string) $url, strrpos((string) $url, '/') + 1, -4);
		$tmp = download_url($url);
		if (is_wp_error($tmp)) {
			$tmp = download_url($url, 300, true);
		}
		if (is_wp_error($tmp)) {
			return new \WP_Error('download_failed', esc_html__('Cannot install add-ons of Easy Form Builder because the plugin is not able to download files', 'easy-form-builder') . ' (' . $tmp->get_error_message() . ')');
		}
		WP_Filesystem();
		$dir = EMSFB_PLUGIN_DIRECTORY;
		$r = self::install_zip($tmp, $dir . 'vendor/', $folder, $dir . 'temp/');
		wp_delete_file($tmp);
		if (is_wp_error($r)) {
			return $r;
		}
		// Keep only the add-on language files of locales this site uses (never throws, never changes the result).
		if (!function_exists('emsfb_prune_addon_languages_efb') && function_exists('get_efbFunction')) {
			get_efbFunction();
		}
		if (function_exists('emsfb_prune_addon_languages_efb')) {
			emsfb_prune_addon_languages_efb();
		}
		return true;
	}

	/**
	 * Delete an add-on's folder (Remove on the Add-ons page). A link is left alone (see the class comment).
	 *
	 * @return bool Whether the folder is gone (true when there was none).
	 */
	public static function remove_folder($vendor_dir, $folder, $temp_dir = '') {
		$r = self::remove_addon_folder($vendor_dir, $folder, $temp_dir);
		return $r['state'] === 'gone';
	}

	/**
	 * QA round 2 (g1-A): Remove in one step. Deleting the files in place could stop half way (one file the web server
	 * may not delete): the rest was gone, the add-on stayed on, and the next admin view downloaded the released add-on
	 * over the owner's folder. Now the whole folder is first moved into $temp_dir (same disk, one rename, move_out()):
	 * when that move fails nothing was touched. Once it succeeded the add-on is out of vendor/; the caller switches it
	 * off, then deletes the moved copy (purge_moved()). A copy that cannot be deleted stays in $temp_dir and is
	 * reported, never put back or downloaded again.
	 *
	 * @return array{state:string,leftover:string} state: gone (no folder left in vendor/ or temp/), leftover (out of
	 *         vendor/, but the moved copy at `leftover` could not be deleted), failed (nothing changed), linked (a
	 *         development checkout, left in place), invalid (not an add-on folder name).
	 */
	public static function remove_addon_folder($vendor_dir, $folder, $temp_dir = '') {
		$m = self::move_out($vendor_dir, $folder, $temp_dir);
		if ($m['state'] !== 'moved') {
			return array('state' => $m['state'], 'leftover' => '');
		}
		return self::purge_moved($m['moved']) ? array('state' => 'gone', 'leftover' => '') : array('state' => 'leftover', 'leftover' => $m['moved']);
	}

	/**
	 * Move vendor/$folder into $temp_dir in one rename (default temp dir: the plugin's temp/, next to vendor/).
	 *
	 * @return array{state:string,moved:string} state: moved (now at `moved`), gone (there was no folder), failed
	 *         (nothing changed), linked, invalid.
	 */
	public static function move_out($vendor_dir, $folder, $temp_dir = '') {
		$folder = (string) $folder;
		if (!preg_match('/^[a-z0-9_-]{1,40}$/', $folder)) {
			return array('state' => 'invalid', 'moved' => '');
		}
		$vendor_dir = rtrim(wp_normalize_path((string) $vendor_dir), '/') . '/';
		$target = $vendor_dir . $folder;
		if (is_link($target)) {
			return array('state' => 'linked', 'moved' => '');
		}
		if (!file_exists($target)) {
			return array('state' => 'gone', 'moved' => '');
		}
		$temp_dir = (string) $temp_dir === '' ? dirname(rtrim($vendor_dir, '/')) . '/temp/' : rtrim(wp_normalize_path((string) $temp_dir), '/') . '/';
		if (!is_dir($temp_dir) && !(function_exists('wp_mkdir_p') ? wp_mkdir_p($temp_dir) : @mkdir($temp_dir, 0755, true))) {
			return array('state' => 'failed', 'moved' => '');
		}
		self::invalidate_opcache($target);
		$moved = $temp_dir . 'removed-' . $folder . '-' . self::rand_suffix();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- one atomic move on the same disk; WP_Filesystem may need FTP details here
		if (!@rename($target, $moved)) {
			clearstatcache();
			return array('state' => 'failed', 'moved' => '');
		}
		clearstatcache();
		return array('state' => 'moved', 'moved' => $moved);
	}

	/** Delete a folder move_out() made. @return bool whether it is gone. */
	public static function purge_moved($moved) {
		$moved = (string) $moved;
		if ($moved === '' || strpos(basename($moved), 'removed-') !== 0) {
			return false;
		}
		self::rrmdir($moved);
		clearstatcache();
		return !file_exists($moved);
	}

	private static function rand_suffix() {
		return function_exists('wp_generate_password') ? wp_generate_password(8, false, false) : substr(bin2hex(random_bytes(6)), 0, 8);
	}

	/**
	 * Tell PHP's opcode cache that the files under $dir changed (wp_opcache_invalidate_directory(), WordPress 5.5+).
	 * That function lists the folder through the global $wp_filesystem: Remove reached it without WP_Filesystem() and
	 * died with "Call to a member function dirlist() on null". It is set up here when it can be, else the files are
	 * walked directly.
	 */
	public static function invalidate_opcache($dir) {
		global $wp_filesystem;
		clearstatcache();
		if (!is_object($wp_filesystem) && function_exists('WP_Filesystem')) {
			WP_Filesystem(); // false when the site needs FTP details: the direct walk below is used then
		}
		if (function_exists('wp_opcache_invalidate_directory') && is_object($wp_filesystem)) {
			wp_opcache_invalidate_directory((string) $dir);
			return;
		}
		if (!function_exists('opcache_invalidate') || !is_dir($dir)) {
			return;
		}
		$it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
		foreach ($it as $f) {
			if ($f->isFile() && substr($f->getFilename(), -4) === '.php') {
				@opcache_invalidate($f->getPathname(), true);
			}
		}
	}

	/** Delete a folder and what it holds; a link is removed, never followed. */
	private static function rrmdir($dir) {
		if (is_link($dir) || is_file($dir)) {
			wp_delete_file($dir);
			return;
		}
		if (!is_dir($dir)) {
			return;
		}
		foreach ((array) scandir($dir) as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			$path = $dir . '/' . $item;
			if (is_dir($path) && !is_link($path)) {
				self::rrmdir($path);
			} else { // a file, or a link (removed itself, never followed)
				wp_delete_file($path);
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WP_Filesystem may need FTP details here
		@rmdir($dir);
	}
}
