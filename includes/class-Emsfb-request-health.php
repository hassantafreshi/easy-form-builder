<?php
namespace Emsfb;

defined('ABSPATH') || exit;

/** Bounded diagnostics. Browser observations are never proof of a server failure. */
class Request_Health {
    private static $active = '';
    private static $saved = false;
    private static $reserve = '';
    const OPTION = 'emsfb_request_health_v1';
    const ACTION = 'efb_request_health';
    const DISMISS = 'efb_request_health_dismiss';
    const ACK = 'emsfb_request_health_ack';
    const ROUTES = array(
        '/Emsfb/v1/forms/message/add' => 'form',
        '/Emsfb/v1/forms/response/get' => 'tracker',
        '/Emsfb/v1/forms/response/add' => 'reply',
        '/Emsfb/v1/forms/file/upload' => 'upload',
        '/Emsfb/v1/files/signed' => 'download',
        '/Emsfb/v1/nonce/refresh' => 'refresh',
        '/Emsfb/v1/forms/session/prepare' => 'prepare',
        '/Emsfb/v1/forms/operation/status' => 'status',
        '/Emsfb/v1/forms/response/session' => 'ticket_session',
        '/EmsfbShield/v1/challenge' => 'shield',
        '/EmsfbShield/v1/attest' => 'shield',
        '/Emsfb/v1/forms/payment/stripe/card/add' => 'payment',
        '/Emsfb/v1/forms/payment/stripe/confirm' => 'payment',
        '/Emsfb/v1/forms/payment/persia/add' => 'payment',
    );

    public static function register() {
        foreach (array('rocket_delay_js_exclusions','rocket_exclude_defer_js','rocket_exclude_js','litespeed_optimize_js_excludes','litespeed_optm_js_defer_exc','litespeed_optm_gm_js_exc') as $filter) {
            add_filter($filter,array(__CLASS__,'exclude_scripts'));
        }
        add_filter('autoptimize_filter_js_exclude',static function ($list) {
            // Autoptimize also accepts pattern => '' | 'async' | 'remove' arrays, which its
            // own "async JS" option and other plugins return through this filter.
            if (is_array($list)) {
                foreach (self::script_patterns() as $pattern) if (!isset($list[$pattern])) $list[$pattern]='';
                return $list;
            }
            return self::pattern_csv($list);
        });
        add_filter('breeze_filter_js_exclude',static function ($list) {
            return self::pattern_csv(is_array($list) ? implode(',',$list) : $list);
        });
        add_filter('rest_pre_dispatch', array(__CLASS__,'track_request'), 1, 3);
        register_shutdown_function(array(__CLASS__,'fatal'));
        // A theme or a plugin that prints text or a PHP message around the answer of a route of ours: it goes, and the status and headers can still be sent.
        if (preg_match('~/Emsfb\w*/v1/~', rawurldecode((string) ($_SERVER['REQUEST_URI'] ?? '')))) {
            if (ob_get_length()) @ob_clean(); // printed before the plugin was loaded, held by PHP's output_buffering
            ob_start();
            $level = ob_get_level();
            add_filter('rest_pre_serve_request', static function ($served) use ($level) {
                while (!$served && ob_get_level() > $level && @ob_end_clean());
                if (!$served && ob_get_level() === $level) ob_clean();
                return $served;
            }, 0);
            // The answer is complete: out with it, and nothing after it.
            add_action('shutdown', static function () use ($level) {
                while (ob_get_level() >= $level && @ob_end_flush());
                ob_start('__return_empty_string');
            }, PHP_INT_MIN);
        }
        foreach (array('set_replyMessage_id_Emsfb'=>'admin_reply','get_all_response_id_Emsfb'=>'admin_tracker') as $action=>$operation) {
            add_action('wp_ajax_'.$action,static function () use ($operation) { self::$active=$operation; self::$saved=false; self::$reserve=str_repeat('x',65536); },0);
        }
        add_action('wp_ajax_' . self::ACTION, array(__CLASS__, 'ajax'));
        add_action('wp_ajax_nopriv_' . self::ACTION, array(__CLASS__, 'ajax'));
        add_action('wp_ajax_' . self::DISMISS, array(__CLASS__, 'dismiss'));
        add_filter('rest_post_dispatch', array(__CLASS__, 'observe'), 20, 3);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue'), 100);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue'), 100);
        add_action('wp_footer', array(__CLASS__, 'enqueue'), 1);
        // A popup or footer form rendered after wp_footer priority 1 is printed with the footer
        // scripts; it needs EFBRuntime as much as a form in the content does.
        add_action('wp_print_footer_scripts', array(__CLASS__, 'enqueue'), 1);
        add_action('admin_print_footer_scripts', array(__CLASS__, 'enqueue'), 1);
        add_action('check_ajax_referer', array(__CLASS__, 'observe_ajax_nonce'), 10, 2);
        // UX-01: one notice at a time on the plugin's screens (Emsfb\Notices); on other screens as before.
        if (!class_exists('\\Emsfb\\Notices') && is_readable(__DIR__ . '/class-Emsfb-notices.php')) require_once __DIR__ . '/class-Emsfb-notices.php';
        if (class_exists('\\Emsfb\\Notices')) Notices::add('request_health', array('render' => array(__CLASS__, 'notice'), 'priority' => 80, 'screens' => 'admin'));
        else add_action('admin_notices', array(__CLASS__, 'notice'));
    }

    /**
     * What an optimizer leaves alone, all of it or nothing: a script that runs at once while one it needs waits for the first
     * touch leaves the form locked. The plugin's folder names every file of the plugin and its add-ons, minified or not; the
     * page's own list adds what they need besides (jQuery, a CAPTCHA service) and every handle's inline data.
     */
    private static function script_patterns() {
        $patterns=array('/'.basename(EMSFB_PLUGIN_URL).'/','js.stripe.com','efb_request_health','var efb_','window.efb_','window.EFB_','var ajax_object_efm','var EFBHumanShield','sitekye_emsFormBuilder','efb_loading_ui_','//efbJs');
        foreach (Cache_Compat::exclude_handles(array()) as $handle) {
            $script=wp_scripts()->registered[$handle] ?? null;
            if (!$script) continue;
            if ($script->extra) $patterns[]=$handle.'-js-';
            $path=is_string($script->src) ? (string)wp_parse_url($script->src,PHP_URL_PATH) : '';
            if ($path!=='' && strpos($path,$patterns[0])===false && strpos($path,',')===false) $patterns[]=$path;
        }
        return $patterns;
    }

    private static function pattern_csv($list) {
        $items = is_scalar($list) ? array_filter(array_map('trim', explode(',', (string) $list)), 'strlen') : array();
        return implode(',', array_unique(array_merge($items, self::script_patterns())));
    }

    public static function exclude_scripts($list) {
        return array_values(array_unique(array_merge((array)$list,self::script_patterns())));
    }

    public static function track_request($result,$server,$request) {
        if (isset(self::ROUTES[$request->get_route()])) {
            self::$active=self::ROUTES[$request->get_route()]; self::$saved=false; self::$reserve=str_repeat('x',65536);
        }
        return $result;
    }

    public static function mark_saved() { self::$saved=true; }

    public static function fatal() {
        $error=error_get_last(); self::$reserve='';
        if (!self::$active || !$error || !in_array($error['type'],array(E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR),true)) return;
        self::record(self::$active,500,'server',self::$saved ? 'saved_then_error' : 'server_fatal');
    }

    public static function enqueue() {
        if (!wp_script_is('efb-main-js', 'enqueued') && !wp_script_is('Emsfb-core-js', 'enqueued')) return;
        if (wp_script_is('efb-request-health', 'enqueued')) return;
        // Public forms can enqueue their assets during shortcode rendering, after this hook.
        wp_enqueue_script('efb-request-health', EMSFB_PLUGIN_URL . 'public/assets/js/request-health-efb.js', array(), EMSFB_PLUGIN_VERSION, true);
        wp_localize_script('efb-request-health', 'efb_request_health', array('url' => admin_url('admin-ajax.php'), 'rest_url'=>rest_url('Emsfb/v1/'),'unknown_message'=>__('We could not confirm whether your request was saved. Your input has been kept. Avoid sending it again with different details until its status is checked.', 'easy-form-builder'),'payment_pending_message'=>__('Your card may have been charged, but the payment status could not be confirmed. Do not pay again. Keep this page open and contact the site administrator.', 'easy-form-builder')));
    }

    /**
     * A theme may draw a widget area after WordPress printed the footer scripts (a side panel on wp_footer at 9999): a form
     * made there had no styles and no scripts and stayed in its loading state. They are printed after everything else.
     */
    public static function late_form() {
        static $on = false;
        if ($on || !did_action('wp_print_footer_scripts') || is_admin()) return;
        $on = true;
        if (doing_action('wp_footer')) add_action('wp_footer', array(__CLASS__, 'print_late'), PHP_INT_MAX);
        add_action('shutdown', array(__CLASS__, 'print_late'), 0); // the theme draws it after wp_footer
    }

    public static function print_late() {
        static $done = false;
        if ($done) return;
        $done = true;
        self::enqueue();
        if (class_exists('\\Emsfb\\Verification')) Verification::page_texts();
        // The page's other form printed the script already: only its data, which now holds every form, is printed again.
        if (wp_script_is('Emsfb-core_js', 'done')) wp_scripts()->print_extra_script('Emsfb-core_js');
        print_late_styles();
        print_footer_scripts();
    }

    private static function origin($url) {
        $p = wp_parse_url($url);
        if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) return '';
        $scheme = strtolower($p['scheme']);
        $port = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . strtolower($p['host']) . ':' . $port;
    }

    public static function same_origin() {
        if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] === 'cross-site') return false;
        $url = isset($_SERVER['HTTP_ORIGIN']) ? wp_unslash($_SERVER['HTTP_ORIGIN']) : (isset($_SERVER['HTTP_REFERER']) ? wp_unslash($_SERVER['HTTP_REFERER']) : '');
        if (!is_string($url)) return false;
        // A no-referrer policy can suppress Referer on same-origin GET refreshes.
        // Sec-Fetch-Site is browser-controlled; an explicit conflicting Origin still wins.
        if ($url === '') return ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin';
        $origin = self::origin($url);
        if ($origin === '') return false;
        $own = array(self::origin(home_url()), self::origin(site_url()));
        if (in_array($origin, $own, true)) return true;
        // The site opened with "www." when its address has none, or the other way round: the page's own host, and this very
        // request must have been sent to that host too (same origin). A page of one host asking the other stays refused.
        $host = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST']) ? wp_unslash($_SERVER['HTTP_HOST']) : '';
        $bare = static function ($o) { return str_replace('://www.', '://', $o); };
        return self::origin(strtok($origin, ':') . '://' . $host) === $origin && in_array($bare($origin), array_map($bare, $own), true);
    }

    public static function ajax() {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !self::same_origin()) wp_send_json_error(array(), 403);
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) wp_send_json_error(array(), 413);
        if (!self::allow('ajax', 20)) wp_send_json_error(array(), 429);
        $phase = isset($_POST['phase']) && is_string($_POST['phase']) ? wp_unslash($_POST['phase']) : '';
        if ($phase === 'token') {
            wp_send_json_success(array('token' => wp_create_nonce(self::ACTION)));
        }
        if ($phase !== 'report') wp_send_json_error(array(), 400);
        // Fresh AJAX token, not the nonce embedded in cached form markup.
        if (!isset($_POST['token']) || !is_string($_POST['token']) || strlen($_POST['token']) > 128 || !check_ajax_referer(self::ACTION, 'token', false)) wp_send_json_error(array(), 403);
        $operation = isset($_POST['operation']) && is_string($_POST['operation']) ? wp_unslash($_POST['operation']) : '';
        $status = isset($_POST['status']) && is_scalar($_POST['status']) ? (int) $_POST['status'] : -1;
        // 'verify' (F02): only the browser reports it, for 5xx and network failures; its 4xx (a wrong
        // code, a limit) are the visitor's answers, not health problems, so the route is not in ROUTES.
        $operations = array_merge(array_values(self::ROUTES), array('admin_reply', 'admin_tracker', 'verify'));
        if (!in_array($operation, $operations, true) || ($status !== 0 && ($status < 400 || $status > 599))) wp_send_json_error(array(), 400);
        self::record($operation, $status, 'browser', 'unconfirmed');
        wp_send_json_success(array());
    }

    private static function allow($kind, $limit) {
        // Deliberately ignore spoofable forwarded headers. This limits reports, never submissions.
        $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        $key = 'efb_rh_' . md5($kind . '|' . $ip . '|' . gmdate('YmdHi'));
        $count = (int) get_transient($key);
        $global_key = 'efb_rh_global_' . $kind . '_' . gmdate('YmdHi');
        $global_count = (int) get_transient($global_key);
        if ($count >= $limit || $global_count >= 120) return false;
        set_transient($key, $count + 1, 120);
        set_transient($global_key, $global_count + 1, 120);
        return true;
    }

    public static function observe($response, $server, $request) {
        $route = $request->get_route();
        if (!isset(self::ROUTES[$route])) return $response;
        $status = $response->get_status();
        if ($status < 400 || !self::allow('server', 12)) return $response;
        $data = $response->get_data();
        $code = is_array($data) && isset($data['code']) && is_string($data['code']) ? $data['code'] : '';
        $reason = in_array($code, array('rest_cookie_invalid_nonce', 'efb_nonce_expired', 'efb_nonce_missing'), true) ? 'nonce' : ($status === 429 ? 'rate_limit' : 'request_rejected');
        self::record(self::ROUTES[$route], $status, 'server', $reason);
        return $response;
    }

    public static function observe_ajax_nonce($action, $result) {
        if ($result !== false || $action !== 'wp_rest') return;
        $ajax = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
        $operations = array('set_replyMessage_id_Emsfb' => 'admin_reply', 'get_all_response_id_Emsfb' => 'admin_tracker');
        if (isset($operations[$ajax]) && self::allow('server', 12)) self::record($operations[$ajax], 403, 'server', 'nonce');
    }

    public static function record($operation, $status, $source, $reason) {
        try { self::persist($operation,$status,$source,$reason); } catch (\Throwable $error) {}
    }

    private static function persist($operation, $status, $source, $reason) {
        // Best effort: diagnostics must never block or break a form operation.
        $lock = self::OPTION . '_lock';
        $now = time();
        $owner = $now . ':' . wp_generate_uuid4();
        global $wpdb;
        $acquired=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s)",$lock,$owner,'off'));
        wp_cache_delete($lock,'options'); wp_cache_delete('notoptions','options');
        if ($acquired!==1) {
            $old_owner = get_option($lock);
            if ((int) $old_owner < $now - 30) self::unlock($old_owner);
            return;
        }
        try {
            $rows = get_option(self::OPTION, array());
            if (!is_array($rows)) $rows = array();
            $rows = array_filter($rows, static function ($row) use ($now) { return is_array($row) && ($row['last'] ?? 0) > $now - 7 * DAY_IN_SECONDS; });
            $key = $source . ':' . $operation . ':' . $status . ':' . $reason;
            $old = isset($rows[$key]) ? $rows[$key] : array();
            $rows[$key] = array('operation' => $operation, 'status' => (int) $status, 'source' => $source, 'reason' => $reason, 'first' => $old['first'] ?? $now, 'last' => $now, 'count' => min(99999, ($old['count'] ?? 0) + 1));
            uasort($rows, static function ($a, $b) { return $b['last'] <=> $a['last']; });
            /* Still 32 rows, but server rows are kept first: browser reports
             * come from an unauthenticated endpoint, and evicting purely by age
             * let a stream of them push a real server failure out of the
             * notice. Browser rows fill whatever room is left, newest first. */
            $server_rows = array_filter($rows, static function ($row) { return ($row['source'] ?? '') === 'server'; });
            $other_rows  = array_diff_key($rows, $server_rows);
            $server_rows = array_slice($server_rows, 0, 32, true);
            $rows = $server_rows + array_slice($other_rows, 0, 32 - count($server_rows), true);
            uasort($rows, static function ($a, $b) { return $b['last'] <=> $a['last']; });
            update_option(self::OPTION, $rows, false);
        } catch (\Throwable $error) {
            // Logging must not replace the operation's actual response.
        } finally {
            self::unlock($owner);
        }
    }

    private static function unlock($owner) {
        global $wpdb;
        $lock = self::OPTION . '_lock';
        // A delayed writer must never release a newer writer's lock.
        $wpdb->delete($wpdb->options, array('option_name' => $lock, 'option_value' => (string) $owner), array('%s', '%s'));
        wp_cache_delete($lock, 'options');
    }

    private static function recent_rows() {
        $rows = get_option(self::OPTION, array());
        if (!is_array($rows)) return array();
        $cutoff = time() - 7 * DAY_IN_SECONDS;
        return array_filter($rows, static function ($row) use ($cutoff) { return is_array($row) && (int) ($row['last'] ?? 0) > $cutoff; });
    }

    /**
     * Whether a row means a request may really have failed on this server.
     * Browser reports (anyone can send them), nonce/permission refusals, rate
     * limits and refusals any visitor can provoke with a public nonce (such as
     * payment_record_mismatch) stay diagnostics only.
     */
    public static function needs_attention($row) {
        if (!is_array($row) || ($row['source'] ?? '') !== 'server') return false;
        $status = (int) ($row['status'] ?? 0);
        $reason = (string) ($row['reason'] ?? '');
        $attention = $status >= 500
            || in_array($reason, array('server_fatal', 'saved_then_error', 'storage_failed', 'cache_adapter_failed'), true)
            || substr($reason, -15) === '_storage_failed'
            || (strpos($reason, 'gateway_') === 0 && in_array($status, array(401, 403), true));
        return (bool) apply_filters('efb_request_health_needs_attention', $attention, $row);
    }

    private static function newest_attention() {
        $newest = 0;
        foreach (self::recent_rows() as $row) {
            if (self::needs_attention($row)) $newest = max($newest, (int) $row['last']);
        }
        return $newest;
    }

    /** UX-01: a payment request failing on the server (not a browser report) is the one case of an error notice. */
    public static function payments_failing() {
        foreach (self::recent_rows() as $row) {
            if (self::needs_attention($row) && (($row['operation'] ?? '') === 'payment' || strpos((string) ($row['reason'] ?? ''), 'gateway_') === 0)) return true;
        }
        return false;
    }

    private static function efb_screen() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return $screen && isset($screen->id) && stripos((string) $screen->id, 'emsfb') !== false;
    }

    public static function notice() {
        if (!current_user_can('manage_options')) return;
        $rows = self::recent_rows();
        $newest = self::newest_attention();
        // Dismissed per user and per site; only a newer qualifying failure shows it again.
        if (!$newest || $newest <= (int) get_user_option(self::ACK)) return;
        // The 'efb' class keeps EFB screens (admin-efb.js removes foreign notices) from deleting it. UX-01: "error" only
        // while payment requests fail on the server; any other failure is a warning.
        echo '<div class="efb notice ' . (self::payments_failing() ? 'notice-error' : 'notice-warning') . ' is-dismissible efb-request-health-notice" data-last="' . esc_attr($newest) . '" data-nonce="' . esc_attr(wp_create_nonce(self::DISMISS)) . '"><p style="unicode-bidi:plaintext"><strong>' . esc_html__('Easy Form Builder: request failures detected', 'easy-form-builder') . '</strong></p><p style="unicode-bidi:plaintext">';
        echo esc_html__('The server recorded an error that may have affected a form submission, reply, upload or payment. Compare recent entries and payments with the time of the error.', 'easy-form-builder');
        if (!self::efb_screen()) {
            echo ' <a href="' . esc_url(admin_url('admin.php?page=Emsfb')) . '">' . esc_html__('View the details in Easy Form Builder', 'easy-form-builder') . '</a></p>';
        } else {
            // A11Y-01: a 24 px target on every screen (admin-efb.css is not loaded outside the plugin's screens).
            echo '</p><details><summary style="min-height:24px;line-height:24px;cursor:pointer;unicode-bidi:plaintext">' . esc_html__('View diagnostic details (last 7 days)', 'easy-form-builder') . '</summary><p style="unicode-bidi:plaintext">';
            echo esc_html__('A form, response box or upload request encountered an error. Some requests may have recovered automatically; counts are not lost submissions. Browser reports are unverified; a 403 alone does not prove a cache or firewall problem. Submission status may be unknown.', 'easy-form-builder') . '</p><ul>';
            foreach ($rows as $row) {
                $attention = self::needs_attention($row);
                // A diagnostic line (codes, an HTTP status, a date): left to right in every language.
                echo '<li dir="ltr">' . ($attention ? '<strong>' : '') . esc_html(sprintf('%s | HTTP %d | %s | %s | %d | %s', $row['operation'] ?? '', (int) ($row['status'] ?? 0), $row['source'] ?? '', $row['reason'] ?? '', (int) ($row['count'] ?? 0), wp_date('Y-m-d H:i:s', (int) $row['last']))) . ($attention ? '</strong>' : '') . '</li>';
            }
            echo '</ul><p style="unicode-bidi:plaintext">' . esc_html__('For nonce errors, check whether token refresh is reachable. For unconfirmed 403 responses, correlate the timestamp with security/CDN logs. Do not disable security protections based only on a browser report.', 'easy-form-builder') . '</p></details>';
        }
        echo '</div>';
        ?>
        <script>
        (function(){
            var n = document.querySelector('.efb-request-health-notice');
            if (!n || !window.fetch || !window.URLSearchParams) { return; }
            n.addEventListener('click', function(e){
                if (!e.target || !e.target.closest || !e.target.closest('.notice-dismiss')) { return; }
                fetch('<?php echo esc_js(admin_url('admin-ajax.php')); ?>', {
                    method: 'POST', credentials: 'same-origin',
                    body: new URLSearchParams({action: '<?php echo esc_js(self::DISMISS); ?>', nonce: n.getAttribute('data-nonce'), last: n.getAttribute('data-last')})
                }).catch(function(){});
            });
        })();
        </script>
        <?php
    }

    public static function dismiss() {
        if (!check_ajax_referer(self::DISMISS, 'nonce', false) || !current_user_can('manage_options')) wp_send_json_error(array(), 403);
        $last = isset($_POST['last']) && is_scalar($_POST['last']) ? absint(wp_unslash($_POST['last'])) : 0;
        // Never acknowledge a failure the notice did not show.
        $last = min($last, self::newest_attention());
        $user = get_current_user_id();
        if ($last > (int) get_user_option(self::ACK, $user)) update_user_option($user, self::ACK, $last);
        wp_send_json_success(array());
    }
}
