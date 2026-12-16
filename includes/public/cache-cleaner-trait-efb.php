<?php
// _Public::cache_cleaner_Efb(), moved from class-Emsfb-public.php (G0-1).
namespace Emsfb;
defined('ABSPATH') || exit;
trait Public_Cache_Cleaner {
	public function cache_cleaner_Efb($page_id, $plugins = null) {
		$page_id = intval($page_id);

		if ($page_id <= 0) {
			return false;
		}

		$page_type = get_post_type($page_id);
		$page_url = get_permalink($page_id);
		$page_post = get_post($page_id);

		static $cache_handlers = null;

		if ($cache_handlers === null) {
			$cache_handlers = array(
				'litespeed-cache' => array(
					'check' => function() { return (defined('LSCWP_V') || defined('LSCWP_BASENAME')); },
					'clear' => function($p) { do_action('litespeed_purge_post', $p); }
				),
				'wp-rocket' => array(
					'check' => function() { return function_exists('rocket_clean_post'); },
					'clear' => function($p) { rocket_clean_post($p); }
				),
				'w3-total-cache' => array(
					'check' => function() { return function_exists('w3tc_flush_post'); },
					'clear' => function($p) { w3tc_flush_post($p); }
				),
				'wp-super-cache' => array(
					'check' => function() { return function_exists('wp_cache_post_change'); },
					'clear' => function($p) { $GLOBALS['super_cache_enabled'] = 1; wp_cache_post_change($p); }
				),
				'jetpack' => array(
					'check' => function() { return (class_exists('Jetpack') || defined('JETPACK__VERSION')); },
					'clear' => function($p) { return null; }
				),
				'jetpack-boost' => array(
					'check' => function() { return (class_exists('Automattic\\Jetpack_Boost\\Jetpack_Boost') || defined('JETPACK_BOOST_VERSION')); },
					'clear' => function($p) { return null; }
				),
				'wp-optimize' => array(
					'check' => function() { return class_exists('WPO_Page_Cache'); },
					'clear' => function($p) {
						try {
							if (method_exists('\WPO_Page_Cache', 'delete_single_post_cache')) {
								\WPO_Page_Cache::delete_single_post_cache($p);
							} else {
								do_action('wpo_purge_all');
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'wp-fastest-cache' => array(
					'check' => function() { return function_exists('wpfc_clear_post_cache_by_id'); },
					'clear' => function($p) { wpfc_clear_post_cache_by_id($p); }
				),
				'hummingbird-performance' => array(
					'check' => function() { return has_action('wphb_clear_page_cache'); },
					'clear' => function($p) { do_action('wphb_clear_page_cache', $p); }
				),
				'sg-optimizer' => array(
					'check' => function() { return (function_exists('sg_cachepress_purge_cache') || function_exists('sg_cachepress_purge_post') || class_exists('SiteGround_Optimizer\Supercacher\Supercacher')); },
					'clear' => function($p) {
						try {
							if (function_exists('sg_cachepress_purge_cache')) {
								sg_cachepress_purge_cache(get_permalink($p));
							} elseif (function_exists('sg_cachepress_purge_post')) {
								sg_cachepress_purge_post($p);
							} elseif (class_exists('SiteGround_Optimizer\Supercacher\Supercacher')) {
								\SiteGround_Optimizer\Supercacher\Supercacher::purge_cache();
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'breeze' => array(
					'check' => function() { return has_action('breeze_clear_all_cache'); },
					'clear' => function($p) { do_action('breeze_clear_all_cache'); }
				),
				'cache-enabler' => array(
					'check' => function() { return class_exists('Cache_Enabler'); },
					'clear' => function($p) {
						try {
							if (method_exists('\Cache_Enabler', 'clear_page_cache_by_post_id')) {
								\Cache_Enabler::clear_page_cache_by_post_id($p);
							} elseif (method_exists('\Cache_Enabler', 'clear_cache')) {
								\Cache_Enabler::clear_cache();
							} elseif (method_exists('\Cache_Enabler', 'clear_total_cache')) {
								\Cache_Enabler::clear_total_cache();
							}
						} catch (\Exception $e) {

						} catch (\Error $e) {

						}
					}
				),
				'swift-performance' => array(
					'check' => function() { return (class_exists('Swift_Performance_Cache') && method_exists('Swift_Performance_Cache', 'clear_all_cache')); },
					'clear' => function($p) {
						try {
							\Swift_Performance_Cache::clear_all_cache();
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'comet-cache' => array(
					'check' => function() { return (class_exists('comet_cache') || function_exists('comet_cache_clear_cache')); },
					'clear' => function($p) {
						try {
							if (class_exists('comet_cache') && method_exists('comet_cache', 'clear')) {
								\comet_cache::clear();
							} elseif (function_exists('comet_cache_clear_cache')) {
								comet_cache_clear_cache();
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'autoptimize' => array(
					'check' => function() { return class_exists('autoptimizeCache'); },
					'clear' => function($p) {
						try {

							add_filter('autoptimize_filter_js_exclude', function($exclude) {
								$efb_excludes = 'jquery.min-efb.js,core-efb.js';
								return $exclude ? $exclude . ',' . $efb_excludes : $efb_excludes;
							});
							\autoptimizeCache::clearall();
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'powered-cache' => array(
					'check' => function() { return function_exists('powered_cache_flush_page_cache'); },
					'clear' => function($p) { powered_cache_flush_page_cache($p); }
				),
				'hyper-cache' => array(
					'check' => function() { return function_exists('hyper_cache_flush'); },
					'clear' => function($p) { hyper_cache_flush(); }
				),
				'big-scoots-cache' => array(
					'check' => function() { return (class_exists('BigScoots_Cache') && method_exists('BigScoots_Cache', 'clear_cache')); },
					'clear' => function($p) {
						try {
							\BigScoots_Cache::clear_cache((int) $p);
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'speedycache' => array(
					'check' => function() { return class_exists('SpeedyCache\\Delete'); },
					'clear' => function($p) {
						try {
							\SpeedyCache\Delete::cache($p);
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'clear-cache-for-widgets' => array(
					'check' => function() { return function_exists('ccfm_clear_cache_for_me'); },
					'clear' => function($p) { ccfm_clear_cache_for_me(); }
				),
				'atec-cache-apcu' => array(
					'check' => function() { return (function_exists('atec_wpca_delete_page') && function_exists('atec_wpca_settings') && defined('ATEC_WPCA_APCU')); },
					'clear' => function($p) {
						try {
							$settings = atec_wpca_settings('cache');
							if ($settings) {
								$suffix = (isset($settings['salt']) ? $settings['salt'] : '') . '_p';
								atec_wpca_delete_page($suffix, $p);
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'atec-cache-info' => array(
					'check' => function() { return (function_exists('atec_wpca_delete_page') && function_exists('atec_wpca_settings') && !defined('ATEC_WPCA_APCU')); },
					'clear' => function($p) {
						try {
							$settings = atec_wpca_settings('cache');
							if ($settings) {
								$suffix = (isset($settings['salt']) ? $settings['salt'] : '') . '_p';
								atec_wpca_delete_page($suffix, $p);
							}
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'wpspeed' => array(
					'check' => function() { return class_exists('WPSpeed\\Platform\\Cache'); },
					'clear' => function($p) {
						try {
							\WPSpeed\Platform\Cache::deleteCache();
						} catch (\Exception $e) {
						} catch (\Error $e) {
						}
					}
				),
				'flying-press' => array(
					'check' => function() { return (function_exists('flying_press_purge_post') || has_action('flying_press_purge_everything')); },
					'clear' => function($p) {
						if (function_exists('flying_press_purge_post')) {
							flying_press_purge_post($p);
						} elseif (has_action('flying_press_purge_everything')) {
							do_action('flying_press_purge_everything');
						}
					}
				),
			);
		}

		$dynamic_handlers = array(
			'wp-cloudflare-page-cache' => array(
				'check' => class_exists('SW_CLOUDFLARE_PAGECACHE'),
				'clear' => $page_url ? function($p) use ($page_url) { do_action('swcfpc_purge_cache', array($page_url)); } : null
			),
			'nitropack' => array(
				'check' => (function_exists('nitropack_sdk_purge') || function_exists('nitropack_clean_post_cache')),
				'clear' => function($p) use ($page_url, $page_post) {
					if (function_exists('nitropack_sdk_purge') && $page_url) {
						nitropack_sdk_purge($page_url);
					} elseif (function_exists('nitropack_clean_post_cache') && $page_post) {
						nitropack_clean_post_cache($page_post);
					}
				}
			),
			'wp-rest-cache' => array(
				'check' => class_exists('\\WP_REST_Cache_Plugin\\Includes\\Caching\\Caching'),
				'clear' => function($p) use ($page_type) {
					try {
						\WP_REST_Cache_Plugin\Includes\Caching\Caching::get_instance()->delete_related_caches($p, $page_type);
					} catch (\Exception $e) {
					} catch (\Error $e) {
					}
				}
			),
		);

		$active_plugins = array();

		/* Stored folder slugs whose purge handler is keyed under another name.
		 * Without this, a stored sg-cachepress / swift-performance-lite entry
		 * fills $active_plugins with a slug no handler matches and the
		 * probing fallback below never runs, so nothing is purged. */
		$slug_aliases = array(
			'sg-cachepress' => 'sg-optimizer',
			'swift-performance-lite' => 'swift-performance',
		);

		if ($plugins !== null) {
			$cache_plugins = json_decode($plugins);
			if (!empty($cache_plugins) && is_array($cache_plugins)) {
				foreach ($cache_plugins as $plugin) {
					if (isset($plugin->slug)) {
						$slug = isset($slug_aliases[$plugin->slug]) ? $slug_aliases[$plugin->slug] : $plugin->slug;
						$active_plugins[$slug] = true;
					}
				}
			}
		}

		if (empty($active_plugins)) {

			foreach ($cache_handlers as $slug => $handler) {
				if ($handler['check']()) {
					$active_plugins[$slug] = true;
				}
			}

			foreach ($dynamic_handlers as $slug => $handler) {
				if ($handler['check'] && $handler['clear']) {
					$active_plugins[$slug] = true;
				}
			}
		}

		if (empty($active_plugins)) {

			return false;
		}

		$cleared = 0;
		$failed = 0;

		foreach ($active_plugins as $slug => $val) {

			if (isset($cache_handlers[$slug]) && is_callable($cache_handlers[$slug]['check']) && $cache_handlers[$slug]['check']()) {
				if (is_callable($cache_handlers[$slug]['clear'])) {
					try {
						$result = $cache_handlers[$slug]['clear']($page_id);
						if ($result === null) {

							$failed++;
						} else {
							$cleared++;
						}
					} catch (Exception $e) {
						$failed++;
					}
				} else {
					$failed++;
				}
			}

			elseif (isset($dynamic_handlers[$slug]) && $dynamic_handlers[$slug]['check'] && is_callable($dynamic_handlers[$slug]['clear'])) {
				try {
					$result = $dynamic_handlers[$slug]['clear']($page_id);
					if ($result === null) {
						$failed++;
					} else {
						$cleared++;
					}
				} catch (Exception $e) {
					$failed++;
				}
			} else {
				$failed++;
			}
		}

		if ($cleared > 0) {

			return true;
		}

		return null;
	}
}
