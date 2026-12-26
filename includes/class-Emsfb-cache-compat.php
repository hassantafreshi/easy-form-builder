<?php
namespace Emsfb;

defined('ABSPATH') || exit;

/** Owns only EFB's page classification; never overwrites an administrator's rules. */
class Cache_Compat {
    const META = '_emsfb_dynamic_page_v1';
    // v2: rescan once so pages built with the WPBakery / Visual Composer elements are found.
    const SCAN = 'emsfb_cache_scan_v2';
    const LSCWP_REPAIR = 'emsfb_lscwp_exc_repaired_v1';
    private static $dynamic = false;
    private static $ids = array();
    private static $canonical = array();

    public static function register() {
        add_action('wp', array(__CLASS__, 'current_page'), 0);
        add_action('wp_after_insert_post', array(__CLASS__, 'saved'), 100, 2); // COMP-01: WordPress 5.6+ (the minimum is 6.3)
        foreach (array('added_post_meta', 'updated_post_meta', 'deleted_post_meta') as $hook) {
            add_action($hook, array(__CLASS__, 'metadata'), 100, 4);
        }
        add_action('before_delete_post', array(__CLASS__, 'deleted'));
        add_action('admin_init', array(__CLASS__, 'scan'));
        add_action(self::SCAN, array(__CLASS__, 'scan'));
        add_action('activated_plugin', array(__CLASS__, 'rescan'));
        add_action('update_option_permalink_structure', array(__CLASS__, 'rescan'));
        add_filter('rocket_cache_reject_uri', array(__CLASS__, 'rocket_paths'));
        // LiteSpeed needs no URI rule: it stores a page only when PHP marks it cacheable,
        // and bypass() marks form pages through litespeed_control_set_nocache. Filtering
        // its stored "Do Not Cache URIs" (a JSON string) broke the administrator's own
        // rules and was written back on the next LiteSpeed settings save.
        add_filter('litespeed_buffer_finalize', array(__CLASS__, 'litespeed_buffer'), 19);
        add_action('admin_init', array(__CLASS__, 'repair_litespeed_exclusions'));
        // These callbacks preserve another component's decision to bypass caching.
        add_filter('wpo_can_cache_page', array(__CLASS__, 'can_cache'), 999);
        add_filter('do_createsupercache', array(__CLASS__, 'can_cache'), 999);
        add_filter('autoptimize_filter_noptimize', array(__CLASS__, 'skip_optimization'), 999);
        add_filter('cache_enabler_bypass_cache', array(__CLASS__, 'skip_optimization'), 999);
        add_filter('jetpack_boost_cache_request_cacheable', array(__CLASS__, 'can_cache'), 999);
        add_filter('sgo_exclude_urls_from_cache', array(__CLASS__, 'relative_paths'));
        // Breeze honours DONOTCACHEPAGE. Its page exclusion option is left alone: Breeze
        // saves the filtered value back on every page save.
        // Not jetpack_boost_render_blocking_js_exclude_handles: Boost would keep EFB's files in
        // place but still move their wp_localize_script data (efb_var, ajax_object_efm) to the
        // end of the page. Unpinned, Boost moves the files and their data together, in order.
        foreach (array('sgo_js_async_exclude','sgo_javascript_combine_exclude') as $hook) add_filter($hook, array(__CLASS__, 'exclude_handles'));
        add_filter('js_do_concat', array(__CLASS__, 'concat'), 999, 2);
        add_filter('script_loader_tag', array(__CLASS__, 'script_tag'), 999, 3);
        add_filter('script_loader_src', array(__CLASS__, 'asset_src'), 1, 2);
        add_filter('wpo_minify_exclude_contents', array(__CLASS__, 'skip_optimization'), 999);
        add_filter('w3tc_minify_enable', array(__CLASS__, 'can_cache'), 999);
        add_filter('wpacu_filter_scripts_list_unload', array(__CLASS__, 'keep_scripts'), 999);
    }

    public static function contains($content, $seen = array(), $depth = 0) {
        if (!is_string($content) || $depth > 12) return false;
        // efb_wpbakery_form / efb_vc_form: EFB's own WPBakery and Visual Composer elements.
        // F20-core P18: an add-on's shortcodes join the list (the customer portal's [efb_portal]).
        $tags = (array) apply_filters('emsfb_cache_shortcodes', array('EMS_Form_Builder', 'ems_form_builder', 'Easy_Form_Builder_confirmation_code_finder', 'efb_wpbakery_form', 'efb_vc_form'));
        foreach ($tags as $tag) {
            if (!is_string($tag) || $tag === '') continue;
            if (has_shortcode($content, $tag)) return true;
        }
        foreach (parse_blocks($content) as $block) {
            if (self::block_contains($block, $seen, $depth)) return true;
        }
        return false;
    }

    private static function block_contains($block, $seen, $depth) {
        if ($depth > 12) return false;
        if (($block['blockName'] ?? '') === 'easy-form-builder/form' && !empty($block['attrs']['formId'])) return true;
        if (($block['blockName'] ?? '') === 'core/block' && !empty($block['attrs']['ref'])) {
            $id = (int) $block['attrs']['ref'];
            if (!isset($seen[$id])) {
                $seen[$id] = true;
                $post = get_post($id);
                if ($post && self::contains($post->post_content, $seen, $depth + 1)) return true;
            }
        }
        foreach ($block['innerBlocks'] ?? array() as $inner) {
            if (self::block_contains($inner, $seen, $depth + 1)) return true;
        }
        return false;
    }

    private static function elementor_contains($data, $depth = 0) {
        if (!is_array($data) || $depth > 30) return false;
        if (($data['widgetType'] ?? '') === 'emsfb_form') return true;
        foreach ($data as $value) {
            if (is_array($value) && self::elementor_contains($value, $depth + 1)) return true;
            if (is_string($value) && strpos($value, '[') !== false && self::contains($value)) return true;
        }
        return false;
    }

    public static function post_contains($post) {
        if (!$post instanceof \WP_Post) return false;
        if (self::contains($post->post_content)) return true;
        return self::elementor_contains(json_decode((string) get_post_meta($post->ID, '_elementor_data', true), true));
    }

    public static function current_page() {
        if (is_admin() || !is_singular()) return;
        $post = get_queried_object();
        if (self::post_contains($post) && self::wants_bypass('singular', $post->ID, true)) self::bypass();
    }

    /**
     * Called by the renderer once a form or response box is really printed.
     *
     * Only these renders take the page out of page caches and optimizers:
     * 'render'   a form inside the queried post's own content (page builders that keep
     *            their layout outside post_content, so current_page() missed it);
     * 'session'  a form whose add-on scripts still read the page-embedded efb_var.sid
     *            (Stripe, PayPal, PersiaPay/Zarinpal, Autofill);
     * 'track', 'state'  visitor-specific views opened from a link;
     * 'vis'      a form with a field shown only to signed-in visitors, guests or some roles (F10-D); when a
     *            site keeps it cacheable anyway, the page holds only the fields every visitor sees;
     * 'recovery' the temporary add-on repair screen.
     * A form in a widget, footer, template part or popup leaves the page cacheable:
     * request-health-efb.js fetches a fresh nonce and session for it (EFBRuntime.prepare).
     */
    public static function render_bypass($form_id = 0, $context = 'render') {
        if (self::$dynamic) return;
        $default = $context === 'render' ? self::is_main_content() : true;
        if (self::wants_bypass($context, $form_id, $default)) self::bypass();
    }

    /**
     * The shortcode or block is being expanded in the_content of the queried singular post.
     * Not in_the_loop(): WordPress 6.4+ renders a whole block template, footer part
     * included, inside the main loop, and older versions render post content outside it.
     */
    private static function is_main_content() {
        if (is_admin() || !is_singular() || !doing_filter('the_content')) return false;
        $queried = (int) get_queried_object_id();
        return $queried > 0 && (int) get_the_ID() === $queried;
    }

    /**
     * Filter 'emsfb_cache_bypass' (bool $bypass, string $context, int $id): true keeps
     * the page out of page caches and optimizers, false leaves it cacheable. $context is
     * 'singular' ($id = post ID; the post content holds a form) or one of the
     * render_bypass() contexts ($id = form ID).
     */
    private static function wants_bypass($context, $id, $default) {
        return (bool) apply_filters('emsfb_cache_bypass', (bool) $default, (string) $context, (int) $id);
    }

    public static function bypass() {
        self::$dynamic = true;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        if (!defined('DONOTMINIFY')) define('DONOTMINIFY', true);
        // LiteSpeed checks this before guest optimization and URI exclusions.
        if (!defined('LITESPEED_NO_PAGEOPTM')) define('LITESPEED_NO_PAGEOPTM', true);
        if (!headers_sent()) {
            nocache_headers();
            header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
            // Cloudflare APO follows this header; its plugin sets it to "cache" for guests on init.
            header('cf-edge-cache: no-cache');
        }
        self::invoke('do_action', array('litespeed_control_set_nocache', 'Easy Form Builder interactive form or response box'));
        if (function_exists('wpfc_exclude_current_page')) self::invoke('wpfc_exclude_current_page');
    }

    /** Whether this request's page was taken out of page caches (bypass() ran). */
    public static function is_dynamic() { return self::$dynamic; }

    public static function can_cache($allowed) { return self::$dynamic ? false : $allowed; }
    public static function skip_optimization($skip) { return self::$dynamic ? true : $skip; }

    public static function metadata($meta_id, $post_id, $key, $value) {
        if ($key === '_elementor_data') self::saved($post_id, get_post($post_id));
    }

    public static function saved($id, $post) {
        if (!$post instanceof \WP_Post || wp_is_post_revision($id) || wp_is_post_autosave($id)) return;
        if ($post->post_type === 'wp_block') { self::rescan(); return; }
        if (!is_post_type_viewable($post->post_type)) return;
        $old = get_post_meta($id, self::META, true);
        $url = $post->post_status === 'publish' && self::post_contains($post) ? get_permalink($id) : '';
        if ($url) update_post_meta($id, self::META, esc_url_raw($url));
        else delete_post_meta($id, self::META);
        self::$ids = array();
        if ($old || $url) {
            self::purge($id, array_filter(array($old, $url)));
            self::refresh_config();
        }
    }

    public static function deleted($id) {
        if (get_post_type($id) === 'wp_block') self::rescan();
        $url = get_post_meta($id, self::META, true);
        if (!$url) return;
        delete_post_meta($id, self::META);
        self::$ids = array();
        self::purge($id, array($url));
        self::refresh_config();
    }

    public static function page_ids() {
        $blog = get_current_blog_id();
        // Cache plugins read options while plugins are still loading, before
        // WP_Rewrite and custom post types exist. Do not run WP_Query here.
        global $wpdb;
        if (!isset(self::$ids[$blog])) {
            $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT p.ID,m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_status='publish' AND m.meta_key=%s ORDER BY p.ID", self::META));
            self::$ids[$blog]=array();self::$canonical[$blog]=array();
            foreach ($rows as $row) {
                self::$ids[$blog][]=(int)$row->ID;
                if (is_string($row->meta_value) && $row->meta_value !== '') self::$canonical[$blog][(int)$row->ID]=$row->meta_value;
            }
        }
        return self::$ids[$blog];
    }

    public static function urls() {
        // One bounded-to-marked-pages query, including during plugin bootstrap.
        self::page_ids();
        $urls = array();
        foreach (self::$canonical[get_current_blog_id()] as $id => $url) {
            // Same opt-out as the request-time check in current_page().
            if (self::wants_bypass('singular', $id, true)) $urls[] = $url;
        }
        return array_values(array_unique($urls));
    }

    /**
     * F18: purge every page marked as holding a form, e.g. after a plan change, so a cached
     * copy does not keep the "field unavailable" message or miss the Free Plus credit.
     * Returns the number of pages purged. Failures of a cache adapter are swallowed by invoke().
     */
    public static function purge_marked_pages() {
        $ids = self::page_ids();
        $blog = get_current_blog_id();
        foreach ($ids as $id) {
            $url = isset(self::$canonical[$blog][$id]) ? self::$canonical[$blog][$id] : '';
            self::purge($id, $url !== '' ? array($url) : array());
        }
        if ($ids) self::refresh_config();
        return count($ids);
    }

    public static function rocket_paths($paths) {
        $paths = (array) $paths;
        foreach (self::urls() as $url) {
            $path = wp_parse_url($url, PHP_URL_PATH);
            // Query based permalinks are handled by the request-time guard.
            if ($path && !wp_parse_url($url, PHP_URL_QUERY)) $paths[] = preg_quote($path, '#');
        }
        return array_values(array_unique((array) $paths));
    }

    public static function relative_paths($paths) {
        $paths = (array)$paths;
        $home = untrailingslashit(home_url());
        foreach (self::urls() as $url) {
            if (strpos($url, $home . '/') === 0) $paths[] = substr($url, strlen($home));
        }
        return array_values(array_unique($paths));
    }

    public static function exclude_handles($handles) {
        global $wp_scripts;
        $handles = (array)$handles;
        if (!$wp_scripts instanceof \WP_Scripts) return $handles;
        $critical = array();
        // Only what this page prints: a script that is merely registered (the block's editor script, on every request) would
        // mark WordPress's own wp-hooks, wp-i18n ... on pages without a form. On a form page every form script counts at once.
        $used = array_flip(array_merge($wp_scripts->queue, $wp_scripts->to_do, $wp_scripts->done));
        foreach ($wp_scripts->registered as $handle => $script) {
            if (!is_string($script->src) || strpos($script->src, EMSFB_PLUGIN_URL) !== 0) continue;
            if (isset($used[$handle]) || (self::$dynamic && strpos($script->src, '/page-builders/') === false)) $critical[] = $handle;
        }
        if (self::$dynamic || wp_script_is('efb-main-js','enqueued')) $critical = array_merge($critical, array('jquery','jquery-core','jquery-migrate','stripe-js'));
        // F12 / F12b: the CAPTCHA services' own scripts (Google; every add-on provider's efb-cp-<id>): an optimizer that
        // delays or combines them leaves the widget empty and the form unsendable.
        foreach (array_keys($wp_scripts->registered) as $cap_handle) {
            if ($cap_handle === 'efb-recaptcha' || strpos((string) $cap_handle, 'efb-cp-') === 0) $critical[] = $cap_handle;
        }
        $seen = array();
        while ($critical) {
            $handle = array_pop($critical);
            if (isset($seen[$handle])) continue;
            $seen[$handle] = true;
            if (isset($wp_scripts->registered[$handle])) $critical = array_merge($critical, $wp_scripts->registered[$handle]->deps);
        }
        return array_values(array_unique(array_merge($handles, array_keys($seen))));
    }

    /** exclude_handles() for one printed script: worked out again only when the page's scripts changed since the last one. */
    private static function is_own_handle($handle) {
        global $wp_scripts;
        static $key = null, $own = array();
        if (!$wp_scripts instanceof \WP_Scripts) return false;
        $used = array_flip(array_merge($wp_scripts->queue, $wp_scripts->to_do, $wp_scripts->done, array($handle)));
        ksort($used);
        $now = array(array_keys($used), count($wp_scripts->registered), self::$dynamic);
        if ($now !== $key) { $key = $now; $own = array_flip(self::exclude_handles(array())); }
        return isset($own[$handle]);
    }

    public static function concat($allowed, $handle) {
        return self::is_own_handle($handle) ? false : $allowed;
    }

    public static function keep_scripts($unload) {
        return array_values(array_diff((array)$unload, self::exclude_handles(array())));
    }

    public static function script_tag($tag, $handle, $src) {
        if (!is_string($tag) || stripos($tag, '<script') === false || !self::is_own_handle($handle)) return $tag;
        // Every <script> of the handle (translations, before, file, after) gets the same
        // attributes, so optimizers that honour them keep the group together and in order.
        // No data-cfasync opt-out: Cloudflare Rocket Loader would then run these files
        // ahead of their wp_localize_script data and of a <head> jQuery, which it still
        // defers. WordPress before 6.4 prints that data with no filter to mark it.
        $attributes = array('data-no-optimize' => '1', 'data-no-defer' => '1', 'data-wpacu-skip' => '1');
        if (!class_exists('WP_HTML_Tag_Processor')) return self::mark_scripts($tag, $attributes); // WordPress < 6.2
        $processor = new \WP_HTML_Tag_Processor($tag);
        while ($processor->next_tag('script')) {
            foreach ($attributes as $name => $value) $processor->set_attribute($name, $value);
        }
        return $processor->get_updated_html();
    }

    private static function mark_scripts($tag, $attributes) {
        $marked = preg_replace_callback('/<script\b[^>]*>/i', static function ($open) use ($attributes) {
            $add = '';
            foreach ($attributes as $name => $value) {
                if (!preg_match('/\s' . preg_quote($name, '/') . '\s*=/i', $open[0])) $add .= ' ' . $name . '="' . $value . '"';
            }
            return '<script' . $add . substr($open[0], 7);
        }, $tag);
        return is_string($marked) ? $marked : $tag;
    }

    /**
     * LiteSpeed reads its JS defer/delay exclusions on init, before a widget, footer or
     * popup form has enqueued anything, so a jQuery printed in <head> could be deferred
     * or delayed while EFB's own scripts (data-no-defer) run at once without it. Runs on
     * the finished page just before LiteSpeed's optimizer (priority 20).
     */
    public static function litespeed_buffer($html) {
        if (!is_string($html) || strpos($html, 'Emsfb-core_js-js') === false) return $html;
        $marked = preg_replace('/<script\b(?![^>]*\bdata-no-defer\b)(?=[^>]*\bid\s*=\s*["\']jquery-(?:core|migrate)-js["\'])/i', '<script data-no-defer="1"', $html);
        return is_string($marked) ? $marked : $html;
    }

    public static function asset_src($src,$handle) {
        $files=array('stripe_js'=>'vendor/stripe/assets/js/stripe_pay-efb.js','Emsfb-list_form-efb-js'=>'includes/admin/assets/js/list_form-efb.js','efb-request-health'=>'public/assets/js/request-health-efb.js');
        if (!isset($files[$handle]) || !is_string($src) || strpos($src,EMSFB_PLUGIN_URL)!==0) return $src;
        $path=EMSFB_PLUGIN_DIRECTORY.$files[$handle];
        return is_readable($path) ? add_query_arg('ver',(string)filemtime($path),$src) : $src;
    }

    private static function purge($id, $urls) {
        self::invoke('do_action', array('litespeed_purge_post', $id));
        foreach (array('wpfc_clear_post_cache_by_id','wp_cache_post_change','rocket_clean_post','w3tc_flush_post') as $callback) {
            if (function_exists($callback)) self::invoke($callback,array($id));
        }
        self::invoke('do_action', array('purge_post_cache', $id)); // Breeze public purge hook.
        // LiteSpeed: litespeed_purge_post above covers every URL tagged with the post;
        // litespeed_purge_url would only add one admin notice per page during scan().
        foreach (array_unique($urls) as $url) {
            self::invoke('do_action',array('cache_enabler_clear_page_cache_by_url',$url));
            foreach (array(array('WPO_Page_Cache','delete_cache_by_url'),array('SpeedyCache\\Delete','url')) as $callback) {
                if (is_callable($callback)) self::invoke($callback,array($url));
            }
            if (function_exists('rocket_clean_files')) self::invoke('rocket_clean_files',array(array($url)));
            if (is_callable(array('SiteGround_Optimizer\\Supercacher\\Supercacher','purge_cache_request'))) self::invoke(array('SiteGround_Optimizer\\Supercacher\\Supercacher','purge_cache_request'),array($url,false));
            $boost='Automattic\\Jetpack_Boost\\Modules\\Optimizations\\Page_Cache\\Pre_WordPress\\Boost_Cache';
            if (class_exists($boost,false)) {
                self::invoke(static function()use($boost,$url){if(!$boost::is_loaded())return;$cache=new $boost();$cache->delete_page($url);});
            }
        }
    }

    private static function refresh_config() {
        if (function_exists('rocket_generate_config_file')) self::invoke('rocket_generate_config_file');
    }

    private static function invoke($callback,$args=array()) {
        try {
            $result=call_user_func_array($callback,$args);
            if (!is_wp_error($result)) return;
        } catch (\Throwable $error) {
            // A cache adapter failure must not break publication or form rendering.
        }
        if (class_exists('Emsfb\\Request_Health')) Request_Health::record('cache',500,'server','cache_adapter_failed');
    }

    /**
     * One-time repair for sites that ran a 4.3.1 pre-release with LiteSpeed Cache and then
     * saved LiteSpeed's settings: "Do Not Cache URIs" may hold the administrator's list as
     * one JSON string element, nested once more per save. Only elements that themselves
     * decode to a JSON list of strings are unpacked; every other element is kept exactly
     * as it is, and a list without such an element is never written.
     */
    public static function repair_litespeed_exclusions() {
        if (!current_user_can('manage_options') || get_option(self::LSCWP_REPAIR)) return;
        update_option(self::LSCWP_REPAIR, 1);
        $raw = get_option('litespeed.conf.cache-exc', null);
        if (!is_string($raw) || strpos($raw, '[') === false) return;
        $list = json_decode($raw, true);
        if (!is_array($list) || array_values($list) !== $list) return;
        $changed = false;
        $flat = self::unpack_exclusions($list, 0, $changed);
        if (!$changed) return;
        $seen = array(); $clean = array();
        foreach ($flat as $item) {
            // A repeated rule changes nothing in LiteSpeed's matching; drop the copies.
            if (is_string($item)) { if (isset($seen[$item])) continue; $seen[$item] = true; }
            $clean[] = $item;
        }
        update_option('litespeed.conf.cache-exc', wp_json_encode($clean));
    }

    private static function unpack_exclusions($items, $depth, &$changed) {
        $flat = array();
        foreach ($items as $item) {
            if (is_string($item) && $depth < 8) {
                $trimmed = trim($item);
                $inner = $trimmed !== '' && $trimmed[0] === '[' ? json_decode($trimmed, true) : null;
                if (is_array($inner) && array_values($inner) === $inner && count(array_filter($inner, 'is_string')) === count($inner)) {
                    $changed = true;
                    $flat = array_merge($flat, self::unpack_exclusions($inner, $depth + 1, $changed));
                    continue;
                }
            }
            $flat[] = $item;
        }
        return $flat;
    }

    public static function rescan() {
        self::$ids = array();
        delete_option(self::SCAN);
        if (!wp_next_scheduled(self::SCAN)) wp_schedule_single_event(time() + 5, self::SCAN);
    }

    /** Bounded migration for previously published pages; no full-site purge. */
    public static function scan() {
        $cursor = get_option(self::SCAN, 0);
        if ($cursor === 'done') return;
        global $wpdb;
        $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' ORDER BY ID LIMIT 50", (int) $cursor));
        foreach ($ids as $id) {
            $post = get_post($id);
            if ($post && is_post_type_viewable($post->post_type)) self::saved((int) $id, $post);
        }
        update_option(self::SCAN, count($ids) < 50 ? 'done' : (int) end($ids), false);
        if (count($ids) === 50 && !wp_next_scheduled(self::SCAN)) wp_schedule_single_event(time() + 10, self::SCAN);
    }
}
