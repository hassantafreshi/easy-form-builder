<?php

namespace Emsfb;

defined('ABSPATH') || exit;
if (is_readable(__DIR__ . '/json-efb.php')) {
	require_once __DIR__ . '/json-efb.php';
}

/**
 * Single decision point for "may this file be written to disk, and may this
 * visitor write another one right now?".
 *
 * Before this class the same rules were copy-pasted into four handlers
 * (file_upload_api, the two file_upload_public methods, and the recorder path
 * helper) and had already drifted apart. Everything upload-related that is a
 * policy decision now lives here so the handlers only ask questions.
 *
 * Three independent layers, in the order they run:
 *
 *   1. SIZE     - a plugin-level ceiling that does not depend on php.ini. The
 *                 per-field "max_fsize" the form owner set in the builder is
 *                 authoritative; the host's own limit only lowers it further.
 *                 Previously this was enforced only in the browser, so the
 *                 field setting was advisory and a direct POST ignored it.
 *
 *   2. TYPE     - an extension allow-list joined to the real, sniffed MIME.
 *                 The old code trusted $_FILES['type'], which is just a header
 *                 the client sends, and paired it with a MIME allow-list broad
 *                 enough (text/plain) that a crafted payload could satisfy
 *                 both. The extension is now the primary key and the sniffed
 *                 MIME must match what that extension is allowed to contain.
 *                 The executable blocklist stays as a second, redundant net.
 *
 *   3. QUOTA    - how many files one visitor may push through in a window.
 *                 This is the part that works with no add-on installed. The
 *                 shape of the form sets the budget: a form is allowed its own
 *                 file-field count times a retry allowance, so a one-field
 *                 response box lands on 3 uploads and a four-field application
 *                 form lands on 12. Human Shield, when present, overrides the
 *                 numbers through the filters documented on each method.
 *
 * Everything a site owner might need to tune is a filter, so none of this
 * requires editing the plugin. See docs/uploads/ for the article version.
 */
class Upload_Guard {

    /** Rolling window for the per-visitor upload budget. */
    const DEFAULT_WINDOW_SECONDS = 3600;

    /** Uploads allowed per file field, i.e. the "changed my mind" allowance. */
    const DEFAULT_RETRY_ALLOWANCE = 3;

    /** On top of it, once for a whole form: a visitor records or chooses again until it is right, and the fourth take must
     *  not lock the form for an hour. Not added when a filter (the Human Shield setting) names another allowance. */
    const FORM_SPARE = 7;

    /** Fallback per-file ceiling in MB, matching the form builder's own default. */
    const DEFAULT_MAX_MB = 20;

    /** Transient prefix for the rolling upload counters. */
    const QUOTA_PREFIX = 'emsfb_uq_';

    /** F07 §7.5: ceiling of the derived per-session budget (slots × allowance), per window. */
    const DEFAULT_QUOTA_CAP = 60;

    /** F07: uploads one IP address may make per window, every form together. */
    const DEFAULT_IP_QUOTA = 200;

    /** F07: Rate_Limit scopes of the per-session budget, the per-IP ceiling and the ceiling of one ticket's visitors. */
    const QUOTA_SCOPE = 'upq';
    const QUOTA_IP_SCOPE = 'upip';
    const QUOTA_TICKET_SCOPE = 'uptk';

    /** Option holding files written but not yet attached to a submission. */
    const PENDING_OPTION = 'emsfb_pending_uploads';

    /**
     * A short-lived reservation for an attachment uploaded into a Response
     * Box.  Unlike the pending-upload ledger this is intentionally per-file:
     * it proves that the stored file belongs to one particular support ticket
     * when the reply is finally saved.
     */
    const RESPONSE_ATTACHMENT_PREFIX = 'emsfb_response_attachment_';

    /** File ownership survives nonce/token refresh, within the orphan grace period. */
    const RESPONSE_ATTACHMENT_TTL = 86400;

    /** Cron hook that sweeps abandoned uploads. */
    const CLEANUP_HOOK = 'emsfb_cleanup_orphan_uploads';

    /** How long an unclaimed file is kept before the sweeper may remove it. */
    const DEFAULT_ORPHAN_TTL = 86400;

    /** Hard ceiling on ledger size so a flood cannot grow the option unbounded. */
    const PENDING_MAX_ROWS = 500;

    /**
     * Extensions that must never reach disk regardless of content.
     *
     * This is the second layer, not the first: the allow-list in
     * allowed_extension_mimes() already refuses anything not named there. The
     * blocklist exists so that a form owner who adds a custom extension list to
     * a field still cannot open a hole, and so that a future allow-list entry
     * cannot silently re-admit something executable.
     *
     * "pht", "phtm", "phps" and "php-s" are the variants that were missing and
     * that some Apache configurations still hand to the PHP handler.
     *
     * @return string[] Lowercase extensions, no leading dot.
     */
    public static function blocked_extensions() {
        $blocked = array(
            // PHP and every handler-adjacent spelling of it.
            'php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
            'pht', 'phtm', 'phtml', 'phps', 'php-s', 'phar', 'inc', 'hphp',
            // Other server-side languages.
            'cgi', 'pl', 'py', 'rb', 'asp', 'aspx', 'ashx', 'asmx', 'jsp', 'jspx', 'cfm',
            // Shells and native executables.
            'sh', 'bash', 'zsh', 'bat', 'cmd', 'com', 'exe', 'dll', 'msi', 'scr', 'jar',
            // Server configuration.
            'htaccess', 'htpasswd', 'user.ini', 'ini',
            // Markup that executes in the visitor's browser on the site's origin.
            'shtml', 'shtm', 'stm', 'html', 'htm', 'xhtml', 'xht', 'svg', 'svgz', 'xml', 'xsl',
        );

        /**
         * Extensions refused by every upload handler.
         *
         * Filter to add site-specific extensions. Removing entries is possible
         * but is the one change here that can open a remote-code-execution
         * path, so treat the shipped list as a floor.
         *
         * @param string[] $blocked Lowercase extensions without a dot.
         */
        $blocked = apply_filters('emsfb_upload_blocked_extensions', $blocked);

        return array_map('strtolower', array_filter((array) $blocked, 'is_string'));
    }

    /**
     * Extension allow-list joined to the real MIME types that extension may
     * legitimately contain.
     *
     * This replaces the old "trust $_FILES['type']" check. The lookup is by
     * extension because the extension is what ends up on disk and what the web
     * server uses to pick a handler; the sniffed MIME then has to agree with
     * it. A .pdf whose bytes sniff as text/plain is refused here, where before
     * it passed because text/plain was globally allowed.
     *
     * An empty array as the value means "extension allowed, MIME not asserted"
     * and is deliberately used for the archive formats, whose sniffed type
     * varies too much between libmagic builds to pin down.
     *
     * @return array<string,string[]> extension => acceptable sniffed MIME types.
     */
    public static function allowed_extension_mimes() {
        $map = array(
            // Images.
            'jpg'  => array('image/jpeg'),
            'jpeg' => array('image/jpeg'),
            'png'  => array('image/png'),
            'gif'  => array('image/gif'),
            'webp' => array('image/webp'),
            'bmp'  => array('image/bmp', 'image/x-ms-bmp'),
            'heic' => array('image/heic', 'image/heif', 'application/octet-stream'),
            'heif' => array('image/heif', 'image/heic', 'application/octet-stream'),

            // Documents.
            'pdf'  => array('application/pdf'),
            'txt'  => array('text/plain'),
            'csv'  => array('text/plain', 'text/csv', 'application/csv'),
            'rtf'  => array('application/rtf', 'text/rtf'),
            'doc'  => array('application/msword', 'application/vnd.ms-office', 'application/x-ole-storage'),
            'docx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'),
            'dot'  => array('application/msword', 'application/vnd.ms-office'),
            // libmagic names a template, or a presentation with macros, after the document it is built like.
            'dotx' => array('application/vnd.openxmlformats-officedocument.wordprocessingml.template', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'),
            'xls'  => array('application/vnd.ms-excel', 'application/vnd.ms-office', 'application/x-ole-storage'),
            'xlsx' => array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'),
            'ppt'  => array('application/vnd.ms-powerpoint', 'application/vnd.ms-office', 'application/x-ole-storage'),
            'pptx' => array('application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'),
            'odt'  => array('application/vnd.oasis.opendocument.text', 'application/zip'),
            'ods'  => array('application/vnd.oasis.opendocument.spreadsheet', 'application/zip'),
            'odp'  => array('application/vnd.oasis.opendocument.presentation', 'application/zip'),

            // Audio.
            'mp3'  => array('audio/mpeg', 'audio/mp3', 'audio/mpg'),
            'wav'  => array('audio/wav', 'audio/x-wav', 'audio/wave'),
            'ogg'  => array('audio/ogg', 'application/ogg', 'video/ogg'),
            'oga'  => array('audio/ogg', 'application/ogg'),
            'm4a'  => array('audio/mp4', 'audio/x-m4a', 'video/mp4'),
            'aac'  => array('audio/aac', 'audio/x-aac', 'audio/x-hx-aac-adts', 'audio/mp4'),

            // Video.
            'mp4'  => array('video/mp4', 'audio/mp4'),
            'webm' => array('video/webm', 'audio/webm'),
            'mov'  => array('video/quicktime', 'video/mov'),
            'avi'  => array('video/x-msvideo', 'video/avi'),
            'mpeg' => array('video/mpeg'),
            'mpg'  => array('video/mpeg', 'video/mpg'),
            'mkv'  => array('video/x-matroska'),

            'pptm' => array('application/vnd.ms-powerpoint.presentation.macroEnabled.12', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'),

            // Archives. Sniffed type is build-dependent, so extension only.
            // The long tail here mirrors the "Zip" preset the form builder has
            // always offered; dropping any of it would reject files that used
            // to upload fine.
            'zip'   => array(),
            'rar'   => array(),
            '7z'    => array(),
            'gz'    => array(),
            'gzip'  => array(),
            'tgz'   => array(),
            'tar'   => array(),
            'bz'    => array(),
            'bz2'   => array(),
            'bzip'  => array(),
            'bzip2' => array(),
            'tbz'   => array(),
            'tbz2'  => array(),
            'tz'    => array(),
            'tz2'   => array(),
            'z'     => array(),
        );

        /**
         * Extensions the plugin will store, and the sniffed MIME types each may
         * hold. An empty array skips the MIME assertion for that extension.
         *
         * @param array<string,string[]> $map extension => MIME allow-list.
         */
        return apply_filters('emsfb_upload_allowed_extension_mimes', $map);
    }

    /**
     * Extensions behind each "Acceptable file types" preset in the builder.
     *
     * The dropdown offers All formats / Image / Media / Document / Zip, and
     * until now only the "Customize" option was enforced on the server: a
     * field set to "Document" would still store a .jpg, because the other
     * presets were checked in the browser only. These lists are the exact
     * server-side counterpart of filetype_efb in new-efb.js, so what the
     * browser refuses to offer, the server now also refuses to keep.
     *
     * "allformat" deliberately returns an empty list, meaning "do not narrow".
     * That is what the reply box on a tracked conversation uses: it has no
     * field definition of its own to read a preset from, so it falls through
     * to the global allow-list, exactly as its own client-side check does.
     *
     * @param string $preset Value stored in the field's `file` / `value` key.
     * @return string[] Extensions to narrow to; empty means no narrowing.
     */
    public static function preset_extensions($preset) {
        $preset = strtolower(trim((string) $preset));

        $presets = array(
            // Union of every other preset: no narrowing beyond the global list.
            'allformat' => array(),

            'image'    => array('png', 'jpg', 'jpeg', 'gif', 'webp', 'heic', 'heif'), // F07: webp (browsers and phones save it; sniffed as image/webp)

            'media'    => array('mp3', 'wav', 'ogg', 'oga', 'webm', 'm4a', 'aac',
                                'mp4', 'mkv', 'avi', 'mpeg', 'mpg', 'mov'),

            'document' => array('xlsx', 'xls', 'doc', 'docx', 'dot', 'dotx',
                                'ppt', 'pptx', 'pptm', 'txt', 'pdf', 'rtf',
                                'odt', 'ods', 'odp'),

            'zip'      => array('zip', 'rar', '7z', 'tar', 'gz', 'gzip', 'tgz',
                                'bz', 'bz2', 'bzip', 'bzip2', 'tbz', 'tbz2',
                                'tz', 'tz2', 'z'),
        );

        /**
         * Extensions each builder preset narrows an upload field to.
         *
         * An empty array for a preset disables narrowing for it. Note that the
         * executable blocklist still applies afterwards, so widening a preset
         * here cannot re-admit something dangerous.
         *
         * @param array<string,string[]> $presets preset name => extensions.
         */
        $presets = apply_filters('emsfb_upload_preset_extensions', $presets);

        if (!isset($presets[$preset])) {
            return array(); // Unknown or absent preset: do not narrow.
        }

        return array_map('strtolower', (array) $presets[$preset]);
    }

    /**
     * Resolve the extension list a single upload field narrows to.
     *
     * @param object|array|null $field    Field definition from the structure.
     * @param string            $source   'form' or 'response'.
     * @return string[] Empty means "global allow-list only".
     */
    public static function field_extensions($field, $source = 'form') {
        /* The reply box has no field definition. Its client-side check runs
         * against "allformat", so the server matches that by not narrowing.
         * Sites that want the reply box restricted can return a list here. */
        if ($source === 'response' || $field === null) {
            /**
             * Extensions accepted by the reply box on a tracked conversation.
             *
             * Empty (the default) means the global allow-list applies, which
             * matches the reply box's own client-side behaviour. Return a list
             * such as array('pdf','jpg','png') to restrict it.
             *
             * @param string[] $extensions Default empty.
             */
            return array_map('strtolower', (array) apply_filters('emsfb_upload_response_box_extensions', array()));
        }

        $get = function ($key) use ($field) {
            if (is_object($field) && isset($field->$key)) return $field->$key;
            if (is_array($field) && isset($field[$key])) return $field[$key];
            return null;
        };

        /* The builder writes the chosen preset to both `file` and `value`;
         * `file` is the one the settings panel binds to, so it wins. */
        $preset = $get('file');
        if ($preset === null || $preset === '') {
            $preset = $get('value');
        }
        $preset = strtolower(trim((string) $preset));

        if ($preset === 'customize') {
            $custom = $get('file_ctype');
            if (!is_string($custom) || trim($custom) === '') {
                return array();
            }
            $list = explode(',', strtolower(str_replace(' ', '', $custom)));
            return array_values(array_filter(array_map(function ($e) {
                return ltrim(trim($e), '.');
            }, $list), 'strlen'));
        }

        return self::preset_extensions($preset);
    }

    /**
     * @param string $filename Original or generated file name.
     * @return string Lowercase extension without the dot, '' when absent.
     */
    public static function extension_of($filename) {
        $extension = pathinfo((string) $filename, PATHINFO_EXTENSION);
        return strtolower((string) $extension);
    }

    /**
     * @param string $extension Lowercase extension without a dot.
     * @return bool
     */
    public static function is_blocked_extension($extension) {
        return in_array(strtolower((string) $extension), self::blocked_extensions(), true);
    }

    /**
     * Decide whether an extension/sniffed-MIME pair may be stored.
     *
     * @param string       $extension Lowercase extension without a dot.
     * @param string|false $real_mime Sniffed MIME, or false when unavailable.
     * @param string[]     $field_extensions Per-field custom extension list, if the
     *                                       form owner configured one.
     * @return bool
     */
    public static function is_allowed_type($extension, $real_mime, $field_extensions = array()) {
        $extension = strtolower((string) $extension);

        if ($extension === '' || self::is_blocked_extension($extension)) {
            return false;
        }

        /* A per-field extension list narrows the allow-list, it never widens
         * it: the form owner can say "only PDF here", not "also .pht here". */
        if (!empty($field_extensions)) {
            $field_extensions = array_map('strtolower', array_filter((array) $field_extensions, 'is_string'));
            if (!in_array($extension, $field_extensions, true)) {
                return false;
            }
        }

        $map = self::allowed_extension_mimes();
        if (!isset($map[$extension])) {
            return false;
        }

        $expected = (array) $map[$extension];
        if (empty($expected)) {
            return true; // Extension trusted on its own; see allowed_extension_mimes().
        }

        /* No libmagic on this host: the extension allow-list plus the blocklist
         * are all we have, and both already passed. Refusing here would break
         * uploads on minimal PHP builds for no gain, since the byte-level check
         * is exactly the layer that is missing. */
        if ($real_mime === false || $real_mime === null || $real_mime === '') {
            return true;
        }

        return in_array(strtolower((string) $real_mime), array_map('strtolower', $expected), true);
    }

    /**
     * Leading bytes each archive extension must start with.
     *
     * The archive formats skip the MIME assertion (libmagic names them too
     * differently between builds), so without this a renamed script or page
     * was stored under any of them. The signatures themselves do not vary.
     * tar has no leading signature; its "ustar" marker sits at offset 257.
     *
     * @return array<string,string[]> extension => accepted leading byte strings.
     */
    public static function archive_signatures() {
        $gzip  = array("\x1f\x8b");
        $bzip2 = array('BZh');
        $unix  = array("\x1f\x9d", "\x1f\xa0", "\x1f\x1e", "\x1f\x8b");

        return array(
            'zip'   => array("PK\x03\x04", "PK\x05\x06", "PK\x07\x08"),
            'rar'   => array("Rar!\x1a\x07"),
            '7z'    => array("7z\xbc\xaf\x27\x1c"),
            'gz'    => $gzip,
            'gzip'  => $gzip,
            'tgz'   => $gzip,
            'bz'    => $bzip2,
            'bz2'   => $bzip2,
            'bzip'  => $bzip2,
            'bzip2' => $bzip2,
            'tbz'   => $bzip2,
            'tbz2'  => $bzip2,
            'tz2'   => $bzip2,
            'tz'    => $unix,
            'z'     => $unix,
        );
    }

    /**
     * Content checks the extension and MIME layers cannot make.
     *
     * 1. An archive must really be that archive (leading signature, or the
     *    "ustar" marker for tar). Before this, the archive extensions were
     *    trusted on their own. A .heic / .heif must be that image format.
     * 2. No stored file may carry a PHP open tag. Such a file cannot run from
     *    the uploads folder on a normal host, but it is exactly what server
     *    malware scanners (ClamAV, Maldet, Imunify, Wordfence) look for, and a
     *    hit under uploads/ named efb-... points the site owner at this plugin.
     *    The tag must be followed by whitespace, so random bytes in a large
     *    binary practically never match.
     *
     * Read in chunks with an overlap, so a large video costs a few reads and
     * no more memory than one chunk.
     *
     * @param string $path      Absolute path to the file.
     * @param string $extension Lowercase extension without a dot.
     * @return bool true when the file may be kept.
     */
    public static function content_is_safe($path, $extension) {
        /**
         * Filter whether the content checks run at all.
         *
         * @param bool   $enabled   Default true.
         * @param string $extension Lowercase extension.
         */
        if (!apply_filters('emsfb_upload_content_check', true, $extension)) {
            return true;
        }

        // phpcs:disable WordPress.WP.AlternativeFunctions -- reads the uploaded file in 1 MB chunks (it can be large) to find PHP code
        $handle = @fopen($path, 'rb');
        if (!$handle) {
            return false;
        }

        $extension  = strtolower((string) $extension);
        $signatures = self::archive_signatures();
        $head       = (string) fread($handle, 512);

        if (isset($signatures[$extension])) {
            $matched = false;
            foreach ($signatures[$extension] as $signature) {
                if (strncmp($head, $signature, strlen($signature)) === 0) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                fclose($handle);
                return false;
            }
        } elseif (($extension === 'tar' && (substr($head, 257, 5) !== 'ustar' || preg_match('/^\s*</', $head)))
            /* A photo from a phone or camera starts with its "ftyp" box, which names an image brand. The MIME list
             * keeps octet-stream because an older libmagic does not know the format; this check decides instead. */
            || (in_array($extension, array('heic', 'heif'), true) && !preg_match('/^\0\0..ftyp(?:.{4})*?(?:he[iv]|mi[af]|MiH|msf|avc|avi|jp[eg])/s', $head))) {
            fclose($handle);
            return false;
        }

        $chunk_size = 1048576;
        $carry      = '';
        $buffer     = $head;
        while (true) {
            $window = $carry . $buffer;
            if (preg_match('/<\?php[\s]/i', $window)) {
                fclose($handle);
                return false;
            }
            if (feof($handle)) {
                break;
            }
            $carry  = substr($window, -5);
            $buffer = (string) fread($handle, $chunk_size);
            if ($buffer === '') {
                break;
            }
        }

        fclose($handle);
        return true;
        // phpcs:enable
    }

    /**
     * Read the real MIME type from the file's bytes.
     *
     * @param string $path Absolute path to the uploaded temp file.
     * @return string|false false when libmagic is unavailable or unreadable.
     */
    public static function sniff_mime($path) {
        if (!function_exists('emsfb_is_php_function_available_efb')
            || !emsfb_is_php_function_available_efb('finfo_open')) {
            return false;
        }

        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if (!$finfo) {
            return false;
        }

        $mime = @finfo_file($finfo, $path);
        @finfo_close($finfo);

        return is_string($mime) && $mime !== '' ? $mime : false;
    }

    /**
     * Per-file ceiling in bytes.
     *
     * The form owner's per-field setting wins, the host's limit can only lower
     * it, and a corrupted or hostile form structure cannot lift it above 1 GB.
     *
     * @param float|int|string|null $configured_mb Field's max_fsize, if any.
     * @param array                 $context       Upload context, passed to the filter.
     * @return int Bytes.
     */
    public static function max_bytes($configured_mb = null, $context = array()) {
        $mb = is_numeric($configured_mb) && (float) $configured_mb > 0
            ? (float) $configured_mb
            : self::DEFAULT_MAX_MB;

        $max_bytes = (int) min($mb * 1024 * 1024, 1024 * 1024 * 1024);

        $host_limit = function_exists('wp_max_upload_size') ? (int) wp_max_upload_size() : 0;
        if ($host_limit > 0) {
            $max_bytes = min($max_bytes, $host_limit);
        }

        /**
         * Final per-file byte ceiling.
         *
         * @param int   $max_bytes Bytes.
         * @param array $context   'source', 'form_id', 'field_id'.
         */
        return (int) apply_filters('emsfb_upload_max_bytes', $max_bytes, $context);
    }

    /**
     * Count the fields in a form that can produce an upload.
     *
     * The quota budget is derived from this, so a form that grew a second
     * attachment field automatically gets a bigger budget with no setting to
     * change.
     *
     * @param mixed $structure Decoded form structure, or the raw escaped string
     *                         exactly as it is stored in form_structer.
     * @return int Number of file/dadfile/recorder fields, minimum 0.
     */
    public static function count_upload_fields($structure) {
        /* F07 §7.5: the budget follows file slots, not fields. The old name stays
         * for Human Shield (tests/test-upload-guard-humanshield-bridge.php) and
         * answers the same slot count, so both limiters keep agreeing. */
        return self::count_upload_slots($structure);
    }

    /**
     * Number of files one field may hold (F07): max_files of a multi-file field
     * on a plan that includes it, 1 for everything else (recorders included).
     *
     * @param object|array $field
     * @return int
     */
    public static function field_slots($field) {
        if (class_exists('\\Emsfb\\Uploads')) {
            $config = Uploads::config($field);
            return max(1, (int) $config['max_files']);
        }
        return 1;
    }

    /**
     * File slots of a form: every upload field counts max(1, max_files).
     *
     * @param mixed $structure Decoded form structure, or the raw escaped string
     *                         exactly as it is stored in form_structer.
     * @return int Minimum 0.
     */
    public static function count_upload_slots($structure) {
        $types = array('file', 'dadfile', 'audio_recorder', 'video_recorder', 'screen_recorder');

        if (is_string($structure)) {
            $decoded = \emsfb_json_decode_efb($structure);
            if (!is_array($decoded)) {
                /* Undecodable structure: fall back to counting the type markers
                 * in the raw string so a stored-escaping quirk cannot collapse
                 * a legitimate multi-upload form to a budget of one. */
                $count = 0;
                foreach ($types as $type) {
                    $count += substr_count($structure, '"type":"' . $type . '"');
                    $count += substr_count($structure, '\"type\":\"' . $type . '\"');
                }
                return $count;
            }
            $structure = $decoded;
        }

        if (!is_array($structure)) {
            return 0;
        }

        // F09: a file field in a repeater group takes one file per row: as many slots as the group's maximum rows.
        $rpt_rows = array();
        if (class_exists('\\Emsfb\\Repeater') && Repeater::has_groups($structure)) {
            $groups = array();
            foreach ($structure as $i => $field) if ($i > 0 && Repeater::is_group($field)) { $g = is_object($field) ? $field->id_ : $field['id_']; $groups[(string) $g] = Repeater::limits($field)['max']; }
            foreach (Repeater::child_groups($structure) as $cid => $g) $rpt_rows[$cid] = isset($groups[$g]) ? $groups[$g] : 1;
        }
        $count = 0;
        foreach ($structure as $field) {
            $type = '';
            if (is_object($field) && isset($field->type)) {
                $type = (string) $field->type;
            } elseif (is_array($field) && isset($field['type'])) {
                $type = (string) $field['type'];
            }
            if (in_array($type, $types, true)) {
                $fid = is_object($field) ? (isset($field->id_) ? (string) $field->id_ : '') : (isset($field['id_']) ? (string) $field['id_'] : '');
                $count += isset($rpt_rows[$fid]) ? $rpt_rows[$fid] : self::field_slots($field);
            }
        }

        return $count;
    }

    /**
     * Upload-field count for a published form, read from its stored structure.
     *
     * Lives here rather than in the upload handler because the Human Shield
     * rate limiter needs the same number: a form with four attachment fields
     * must be allowed four uploads in quick succession, or a visitor filling it
     * in normally trips a per-minute cap sized for a one-field form.
     *
     * Cached per request and in the object cache, because a rate-limit check
     * runs on every upload request and must not cost a query each time.
     *
     * @param int $form_id Published form id.
     * @return int Number of file/dadfile/recorder fields, 0 when unknown.
     */
    public static function upload_field_count_for_form($form_id) {
        static $memo = array();

        $form_id = (int) $form_id;
        if ($form_id < 1) {
            return 0;
        }

        if (isset($memo[$form_id])) {
            return $memo[$form_id];
        }

        $cache_key = 'upload_fields:' . $form_id;
        $cached    = wp_cache_get($cache_key, 'emsfb');
        if (false !== $cached && is_numeric($cached)) {
            $memo[$form_id] = (int) $cached;
            return $memo[$form_id];
        }

        global $wpdb;
        $table = $wpdb->prefix . 'emsfb_form';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $structure = $wpdb->get_var($wpdb->prepare("SELECT form_structer FROM `{$table}` WHERE form_id = %d", $form_id));

        $count = self::count_upload_fields($structure);

        wp_cache_set($cache_key, $count, 'emsfb', 5 * MINUTE_IN_SECONDS);
        $memo[$form_id] = $count;

        return $count;
    }

    /**
     * How many uploads this visitor may make in one window.
     *
     * The budget is the form's own shape times a retry allowance, so it scales
     * with the form instead of being a number someone has to guess. A response
     * box has a single attachment slot and therefore lands on 3.
     *
     * @param array $context 'source' ('form'|'response'), 'form_id', 'fields', 'staff'.
     * @return int Minimum 1.
     */
    public static function quota_limit($context = array()) {
        $source = isset($context['source']) ? (string) $context['source'] : 'form';
        $fields = isset($context['fields']) ? (int) $context['fields'] : 0;

        /* The response box has exactly one attachment slot and no form
         * structure to count, so its field count is fixed at one. */
        if ($source === 'response' || $fields < 1) {
            $fields = 1;
        }

        /* Who answers entries works through many of them on one page: up to the cap. */
        if (!empty($context['staff'])) {
            $fields = max($fields, self::DEFAULT_QUOTA_CAP);
        }

        /**
         * Uploads allowed per file field before the window resets. Covers the
         * ordinary "picked the wrong file, uploaded again" case.
         *
         * @param int   $allowance Default 3.
         * @param array $context   Upload context.
         */
        $allowance = (int) apply_filters('emsfb_upload_retry_allowance', self::DEFAULT_RETRY_ALLOWANCE, $context);
        $allowance = max(1, $allowance);

        $limit = $fields * $allowance + ($source !== 'response' && $allowance === self::DEFAULT_RETRY_ALLOWANCE ? self::FORM_SPARE : 0);

        /* F07 §7.5: a form of many multi-file fields must not turn into a large
         * free budget; 60 an hour by default. The filter below still decides last. */
        $cap = (int) apply_filters('emsfb_upload_quota_cap', self::DEFAULT_QUOTA_CAP, $context);
        if ($cap > 0) {
            $limit = min($limit, max($cap, $allowance));
        }

        /**
         * Total uploads allowed per visitor per window.
         *
         * Human Shield overrides this from its own settings when the add-on is
         * active; with no add-on the derived value above applies.
         *
         * @param int   $limit   Derived budget.
         * @param array $context 'source', 'form_id', 'fields', 'key'.
         */
        $limit = (int) apply_filters('emsfb_upload_quota_limit', $limit, $context);

        return max(1, $limit);
    }

    /**
     * @param array $context Upload context.
     * @return int Window length in seconds.
     */
    public static function quota_window($context = array()) {
        /**
         * Length of the rolling upload window in seconds.
         *
         * @param int   $seconds Default 3600.
         * @param array $context Upload context.
         */
        $window = (int) apply_filters('emsfb_upload_quota_window', self::DEFAULT_WINDOW_SECONDS, $context);
        return max(60, $window);
    }

    /**
     * Bucket key for the rolling counter.
     *
     * Keyed on the visitor's session ('sid': only one this site gave out, see
     * build_upload_context_efb()); the form id joins the key so two different
     * forms on one page keep separate budgets. The IP is a last-resort
     * component only, because it is shared behind NAT and would otherwise let
     * one visitor exhaust an office.
     *
     * @param array $context Upload context.
     * @return string Transient key.
     */
    public static function quota_key($context = array()) {
        $parts = array(
            isset($context['nonce']) ? (string) $context['nonce'] : '',
            isset($context['sid']) ? (string) $context['sid'] : '',
            (string) (isset($context['form_id']) ? (int) $context['form_id'] : 0),
            isset($context['source']) ? (string) $context['source'] : 'form',
        );

        $identity = implode('|', $parts);

        /* Neither a nonce nor a session reached us. Rather than handing every
         * such request its own fresh budget, fall back to the IP so the
         * anonymous case is still bounded. */
        if (trim($parts[0]) === '' && trim($parts[1]) === '') {
            $identity .= '|ip:' . self::quota_ip($context);
        }

        return self::QUOTA_PREFIX . md5($identity);
    }

    /** The visitor's address as a per-IP quota key: IPv6 by its /64, so one subscriber gets one budget. */
    private static function quota_ip($context) {
        $ip = isset($context['ip']) ? (string) $context['ip'] : '';
        return $ip !== '' && class_exists('\\Emsfb\\Privacy') ? Privacy::limit_addr($ip) : $ip;
    }

    /**
     * Read the current counter without touching it.
     *
     * @param array $context Upload context.
     * @return int
     */
    public static function quota_used($context = array()) {
        if (self::quota_on_rate_limit()) {
            $v = Rate_Limit::peek(self::QUOTA_SCOPE, self::quota_key($context), self::quota_slot($context));
            return $v === null ? 0 : (int) $v;
        }
        $value = get_transient(self::quota_key($context));
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * F07: the counters live in the shared atomic table of F11 (Rate_Limit) when
     * it exists, so two parallel uploads cannot both take the last place; the
     * transient below is the fallback of a site whose table is missing.
     */
    public static function quota_on_rate_limit() {
        return class_exists('\\Emsfb\\Rate_Limit') && Rate_Limit::ready();
    }

    /** Fixed window number of the current hour (Rate_Limit slot). */
    public static function quota_slot($context = array()) {
        $window = self::quota_window($context);
        $now = class_exists('\\Emsfb\\Rate_Limit') ? Rate_Limit::time() : time();
        return (string) (int) floor($now / $window);
    }

    private static function quota_window_end($context = array()) {
        $window = self::quota_window($context);
        return gmdate('Y-m-d H:i:s', ((int) self::quota_slot($context) + 1) * $window + 60);
    }

    /** Uploads one address may make in one window, every form and session together. */
    public static function ip_quota_limit($context = array()) {
        /**
         * Per-IP upload ceiling per window (F07), over every form and session.
         *
         * @param int   $limit   Default 200.
         * @param array $context Upload context.
         */
        return max(1, (int) apply_filters('emsfb_upload_ip_quota_limit', self::DEFAULT_IP_QUOTA, $context));
    }

    /**
     * Take one place of the visitor's budget before the file is examined, atomically
     * (F07). Every counter of quota_counters() is taken, or none.
     * quota_release() gives it back when the file is then refused.
     *
     * @param array $context Upload context.
     * @return bool
     */
    public static function quota_reserve($context = array()) {
        if (!apply_filters('emsfb_upload_quota_enabled', true, $context)) {
            return true;
        }
        if (!self::quota_on_rate_limit()) {
            if (!self::quota_allows($context)) return false;
            self::quota_consume($context);
            return true;
        }
        self::$quota_hit = '';
        $slot = self::quota_slot($context);
        $end  = self::quota_window_end($context);
        $all  = self::quota_counters($context);
        foreach ($all as $i => $c) {
            if (Rate_Limit::reserve($c[0], $c[1], $slot, $end, $c[2])) continue;
            // Not counted although there was room: the database takes no writes, nobody sent too many files.
            self::$quota_hit = (int) Rate_Limit::peek($c[0], $c[1], $slot) < (int) $c[2] ? 'db' : $c[0];
            foreach (array_slice($all, 0, $i) as $d) Rate_Limit::release($d[0], $d[1], $slot);
            return false;
        }
        return true;
    }

    /** The scope of the counter that refused the last upload ('' = the visitor's own). */
    private static $quota_hit = '';

    /** What one upload is counted on, [scope, key, limit]: the session, the address, and a ticket's visitors (ten sessions' worth). */
    private static function quota_counters($context) {
        $limit = self::quota_limit($context);
        $all = array(array(self::QUOTA_SCOPE, self::quota_key($context), $limit));
        $ip = self::quota_ip($context);
        if ($ip !== '') $all[] = array(self::QUOTA_IP_SCOPE, $ip, self::ip_quota_limit($context));
        if (!empty($context['ticket'])) $all[] = array(self::QUOTA_TICKET_SCOPE, (string) (int) $context['ticket'], 10 * $limit);
        return $all;
    }

    /**
     * Give back a place taken by quota_reserve() (the file was refused or not stored).
     *
     * @param array $context Upload context.
     * @return void
     */
    public static function quota_release($context = array()) {
        if (!apply_filters('emsfb_upload_quota_enabled', true, $context)) {
            return;
        }
        if (!self::quota_on_rate_limit()) {
            $key  = self::quota_key($context);
            $used = self::quota_used($context);
            if ($used > 0) set_transient($key, $used - 1, self::quota_window($context));
            return;
        }
        $slot = self::quota_slot($context);
        foreach (self::quota_counters($context) as $c) Rate_Limit::release($c[0], $c[1], $slot);
    }

    /**
     * Record one upload against the visitor's budget.
     *
     * Called only after the file has actually been written, so a rejected file
     * never costs the visitor part of their allowance.
     *
     * @param array $context Upload context.
     * @return int The new count.
     */
    public static function quota_consume($context = array()) {
        if (self::quota_on_rate_limit()) {
            $bucket = Rate_Limit::bucket(self::QUOTA_SCOPE, self::quota_key($context), self::quota_slot($context));
            Rate_Limit::force_bucket($bucket, self::QUOTA_SCOPE, self::quota_window_end($context));
            return self::quota_used($context);
        }
        $key   = self::quota_key($context);
        $used  = self::quota_used($context);
        $used += 1;

        set_transient($key, $used, self::quota_window($context));

        return $used;
    }

    /**
     * Whether this visitor has budget left.
     *
     * @param array $context Upload context.
     * @return bool
     */
    public static function quota_allows($context = array()) {
        /**
         * Short-circuit the whole quota layer.
         *
         * @param bool  $enabled Default true.
         * @param array $context Upload context.
         */
        if (!apply_filters('emsfb_upload_quota_enabled', true, $context)) {
            return true;
        }

        return self::quota_used($context) < self::quota_limit($context);
    }

    /**
     * The message shown when the budget is spent.
     *
     * Phrased for the person who is trying to attach a CV, not for a log file:
     * it says what happened and when to try again.
     *
     * @param array $context Upload context.
     * @return string
     */
    public static function quota_message($context = array()) {
        if (self::$quota_hit === 'db') return esc_html__('Uploading is not available right now. Please try again.', 'easy-form-builder');
        // The counter starts again with the clock, not an hour after the first file: say how long that is.
        $window  = self::quota_window($context);
        $now     = class_exists('\\Emsfb\\Rate_Limit') ? Rate_Limit::time() : time();
        $minutes = max(1, (int) ceil((self::quota_on_rate_limit() ? $window - $now % $window : $window) / 60));

        /* Never the number of files of the field: a visitor who changed a file several times has one there, not many, and
         * the limit of an address or a conversation is shared with others. */
        $message = self::$quota_hit === self::QUOTA_IP_SCOPE
            /* translators: %d: number of minutes. */
            ? sprintf(_n('Many files were sent from your network. Please try again in %d minute.', 'Many files were sent from your network. Please try again in %d minutes.', $minutes, 'easy-form-builder'), $minutes)
            /* translators: %d: number of minutes. */
            : sprintf(_n('Too many files were sent here in a short time. Please try again in %d minute.', 'Too many files were sent here in a short time. Please try again in %d minutes.', $minutes, 'easy-form-builder'), $minutes);

        /**
         * Message shown to a visitor who has used up their upload allowance.
         *
         * @param string $message Ready-to-display sentence.
         * @param array  $context Upload context.
         */
        return apply_filters('emsfb_upload_quota_message', $message, $context);
    }

    /**
     * The message shown when a file is over the size ceiling.
     *
     * @param int $max_bytes Ceiling that was exceeded.
     * @return string
     */
    public static function size_message($max_bytes) {
        return sprintf(
            /* translators: %s: human-readable maximum file size, e.g. "8 MB". */
            esc_html__('This file is too large. The maximum size for this field is %s.', 'easy-form-builder'),
            function_exists('size_format') ? size_format((int) $max_bytes) : ((int) round($max_bytes / 1048576) . ' MB')
        );
    }

    /**
     * The message shown when the type is refused.
     *
     * @return string
     */
    public static function type_message() {
        return esc_html__('This file type is not accepted here. Please attach one of the file types listed on the field.', 'easy-form-builder');
    }

    /** The message shown when the server itself could not keep a file (a full disk, a folder it may not write). */
    public static function store_message() {
        return esc_html__('The website could not store the file. Please try again, or tell the site owner.', 'easy-form-builder');
    }

    /** Option: when an upload could last not be stored; Site Health tells the owner (cleared by the next stored file). */
    const STORE_FAILED_OPTION = 'emsfb_upload_store_failed';

    /** @param string $why '' when a file was stored. */
    public static function note_store($why) {
        $was = get_option(self::STORE_FAILED_OPTION, null);
        if ($why === '') { if ($was !== null) delete_option(self::STORE_FAILED_OPTION); return; }
        if (!is_array($was) || time() - (int) ($was['t'] ?? 0) > 60) update_option(self::STORE_FAILED_OPTION, array('t' => time(), 'why' => substr(wp_strip_all_tags((string) $why), 0, 300)), false);
    }

    /**
     * Length of an MP4 recording in seconds, 0 when it has none. A browser that records MP4 writes it in fragments
     * (moof) and leaves the length in the header 0, which WordPress' reader takes for "unknown": then the fragments'
     * own times are added up. Reads the boxes only, never the sound or picture data.
     */
    public static function mp4_length($path) {
        // phpcs:disable WordPress.WP.AlternativeFunctions -- seeks from box to box in an uploaded file that can be large
        $size = (int) @filesize($path);
        $h = $size > 8 ? @fopen($path, 'rb') : false;
        if (!$h) return 0;
        $u32 = static function ($s, $o) { return strlen($s) >= $o + 4 ? unpack('N', substr($s, $o, 4))[1] : 0; };
        $u64 = static function ($s, $o) use ($u32) { return $u32($s, $o) * 4294967296 + $u32($s, $o + 4); };
        // The boxes inside $s: [name, body].
        $boxes = static function ($s) use ($u32) {
            $out = array();
            for ($o = 0, $n = strlen($s); $o + 8 <= $n && count($out) < 5000;) {
                $len = $u32($s, $o);
                if ($len < 8) break;
                $out[] = array(substr($s, $o + 4, 4), substr($s, $o + 8, $len - 8));
                $o += $len;
            }
            return $out;
        };
        $length = 0;
        $scale = array(); $each = array(); $sum = array();
        for ($at = 0, $n = 0; $at + 8 <= $size && $n < 100000; $n++) {
            fseek($h, $at);
            $head = (string) fread($h, 16);
            $len = $u32($head, 0);
            $name = substr($head, 4, 4);
            $skip = 8;
            if ($len === 1) { $len = $u64($head, 8); $skip = 16; } elseif ($len === 0) $len = $size - $at;
            if ($len < $skip) break;
            if (($name === 'moov' || $name === 'moof') && $len <= 8388608) {
                fseek($h, $at + $skip);
                $body = (string) stream_get_contents($h, (int) $len - $skip);
                foreach ($boxes($body) as $b) {
                    if ($b[0] === 'mvhd') {
                        $v = ord($b[1][0] ?? "\0") === 1;
                        $movie = $u32($b[1], $v ? 20 : 12);
                        $dur = $v ? $u64($b[1], 24) : $u32($b[1], 16);
                        if ($movie > 0 && $dur < ($v ? 1.8e19 : 4294967295)) $length = max($length, $dur / $movie);
                    } elseif ($b[0] === 'trak') {
                        $id = 0;
                        foreach ($boxes($b[1]) as $t) {
                            if ($t[0] === 'tkhd') $id = $u32($t[1], ord($t[1][0] ?? "\0") === 1 ? 20 : 12);
                            elseif ($t[0] === 'mdia') foreach ($boxes($t[1]) as $m) if ($m[0] === 'mdhd') $scale[$id] = $u32($m[1], ord($m[1][0] ?? "\0") === 1 ? 20 : 12);
                        }
                    } elseif ($b[0] === 'mvex') {
                        foreach ($boxes($b[1]) as $t) if ($t[0] === 'trex') $each[$u32($t[1], 4)] = $u32($t[1], 12);
                    } elseif ($b[0] === 'traf') {
                        $id = 0; $one = 0; $from = null; $run = 0;
                        foreach ($boxes($b[1]) as $t) {
                            $flags = $u32($t[1], 0) & 0xffffff;
                            if ($t[0] === 'tfhd') {
                                $id = $u32($t[1], 4);
                                $one = $flags & 8 ? $u32($t[1], 8 + ($flags & 1 ? 8 : 0) + ($flags & 2 ? 4 : 0)) : ($each[$id] ?? 0);
                            } elseif ($t[0] === 'tfdt') {
                                $from = ord($t[1][0] ?? "\0") === 1 ? $u64($t[1], 4) : $u32($t[1], 4);
                            } elseif ($t[0] === 'trun') {
                                $samples = $u32($t[1], 4);
                                if (!($flags & 0x100)) { $run += $samples * $one; continue; }
                                $o = 8 + ($flags & 1 ? 4 : 0) + ($flags & 4 ? 4 : 0);
                                $step = 4 * (1 + (int) (bool) ($flags & 0x200) + (int) (bool) ($flags & 0x400) + (int) (bool) ($flags & 0x800));
                                for ($i = 0, $e = strlen($t[1]); $i < $samples && $o + 4 <= $e; $i++, $o += $step) $run += $u32($t[1], $o);
                            }
                        }
                        $sum[$id] = max($sum[$id] ?? 0, $from === null ? ($sum[$id] ?? 0) + $run : $from + $run);
                    }
                }
            }
            $at += $len;
        }
        fclose($h);
        foreach ($sum as $id => $ticks) if (!empty($scale[$id])) $length = max($length, $ticks / $scale[$id]);
        return $length;
        // phpcs:enable
    }

    /**
     * Run the size and type layers against one $_FILES entry.
     *
     * Quota is deliberately not checked here: it is checked before the file is
     * examined and consumed after it is stored, which keeps a rejected file
     * from spending the visitor's allowance.
     *
     * @param array $file    One $_FILES entry.
     * @param array $context 'max_mb', 'field_extensions', 'form_id', 'field_id', 'source'.
     * @return true|string true when acceptable, otherwise a ready-to-display message.
     */
    public static function validate_file($file, $context = array()) {
        $name = isset($file['name']) ? (string) $file['name'] : '';
        $tmp  = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
        $size = isset($file['size']) ? (int) $file['size'] : 0;
		$error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_OK;

		$max_bytes = self::max_bytes(
			isset($context['max_mb']) ? $context['max_mb'] : null,
			$context
		);

		/* PHP may reject an oversized multipart body before it creates a temp
		 * file. Translate that transport-level failure into the same useful,
		 * field-specific size message as a file we were able to inspect. */
		if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
			return self::size_message($max_bytes);
		}
		if ($error !== UPLOAD_ERR_OK) {
			return esc_html__('The file could not be read. Please try attaching it again.', 'easy-form-builder');
		}

        if ($tmp === '' || !is_uploaded_file($tmp) || !is_readable($tmp)) {
            return esc_html__('The file could not be read. Please try attaching it again.', 'easy-form-builder');
        }

        /* Trust the bytes on disk over the reported size, which is client data. */
        $actual = @filesize($tmp);
        if (is_int($actual) && $actual > 0) {
            $size = $actual;
        }

        if ($size < 1) {
            return esc_html__('This file appears to be empty. Please choose a different file.', 'easy-form-builder');
        }

        if ($size > $max_bytes) {
            return self::size_message($max_bytes);
        }

        $extension = self::extension_of($name);
        $real_mime = self::sniff_mime($tmp);
        $field_ext = isset($context['field_extensions']) ? (array) $context['field_extensions'] : array();

        if (!self::is_allowed_type($extension, $real_mime, $field_ext)) {
            return self::type_message();
        }

        if (!self::content_is_safe($tmp, $extension)) {
            return self::type_message();
        }

        return true;
    }

    /**
     * Re-validate a file that was already written by a previous upload
     * request. Final form submission is a separate request, so it must not
     * trust that the URL supplied by the browser was uploaded through the
     * intended form field.
     *
     * This deliberately mirrors validate_file(), apart from the
     * is_uploaded_file() assertion: a completed upload is no longer a PHP
     * temporary upload by the time the form is submitted.
     *
     * @param string $path     Absolute path to a stored upload.
     * @param string $filename Name whose extension is being validated.
     * @param array  $context  See validate_file().
     * @return true|string true when acceptable, otherwise a visitor-safe message.
     */
    public static function validate_stored_file($path, $filename = '', $context = array()) {
        $path = (string) $path;
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            return esc_html__('The uploaded file could not be verified. Please attach it again.', 'easy-form-builder');
        }

        $filename = $filename !== '' ? (string) $filename : basename($path);
        $size     = @filesize($path);
        if (!is_int($size) || $size < 1) {
            return esc_html__('This file appears to be empty. Please choose a different file.', 'easy-form-builder');
        }

        $max_bytes = self::max_bytes(
            isset($context['max_mb']) ? $context['max_mb'] : null,
            $context
        );

        if ($size > $max_bytes) {
            return self::size_message($max_bytes);
        }

        $extension = self::extension_of($filename);
        $real_mime = self::sniff_mime($path);
        $field_ext = isset($context['field_extensions']) ? (array) $context['field_extensions'] : array();

        if (!self::is_allowed_type($extension, $real_mime, $field_ext)) {
            return self::type_message();
        }

        if (!self::content_is_safe($path, $extension)) {
            return self::type_message();
        }

        return true;
    }

    /* ---
     * Response-box attachment reservations
     * --- */

    /**
     * Keep a response attachment tied to the ticket it was uploaded for.
     *
     * Uploading and sending a reply are separate HTTP requests.  A pending
     * ledger alone only tells us that the file exists; it cannot distinguish
     * an attachment uploaded for ticket A from one later pasted into ticket B.
     * This small, expiring reservation provides that missing binding.
     *
     * @param string $path       Stored path (or a generated file name).
     * @param int    $message_id Support message id.
     * @param string $track      Ticket tracking code.
     * @return bool
     */
    public static function reserve_response_attachment($path, $message_id, $track) {
        $basename   = wp_basename((string) $path);
        $message_id = absint($message_id);
        $track      = (string) $track;

        if ($basename === '' || $message_id < 1 || $track === '') {
            return false;
        }

        $record = array(
            'message_id' => $message_id,
            /* Never store a tracking code in a transient in clear text. */
            'track_hash' => hash('sha256', $track),
            'expires' => time() + min(self::RESPONSE_ATTACHMENT_TTL, max(3600,(int)apply_filters('emsfb_upload_orphan_ttl',self::DEFAULT_ORPHAN_TTL))),
        );
        $key=self::response_attachment_key($basename);
        // Ownership is durable; eviction of an object-cache transient must not orphan a valid file.
        return update_option($key,$record,false) || get_option($key) === $record;
    }

    /**
     * Check whether an attachment was uploaded for this exact ticket.
     *
     * @param string $name_or_url File name or URL.
     * @param int    $message_id  Support message id.
     * @param string $track       Ticket tracking code.
     * @return bool
     */
    public static function response_attachment_is_reserved($name_or_url, $message_id, $track) {
        $basename   = wp_basename((string) $name_or_url);
        $message_id = absint($message_id);
        $track      = (string) $track;
        if ($basename === '' || $message_id < 1 || $track === '') {
            return false;
        }

        $record = get_option(self::response_attachment_key($basename));
        if (!is_array($record)) $record = get_transient(self::response_attachment_key($basename)); // Existing uploads.
        if (!is_array($record) || !isset($record['message_id'], $record['track_hash'])) {
            return false;
        }
        if (isset($record['expires']) && (int)$record['expires'] < time()) return false;

        return (int) $record['message_id'] === $message_id
            && hash_equals((string) $record['track_hash'], hash('sha256', $track));
    }

    /**
     * Read attachment URLs from a decoded reply payload.
     *
     * Response Box files are the only `allformat` items in a reply.  Returning
     * false for a malformed item keeps both REST and dashboard save handlers
     * from accidentally accepting a hand-crafted attachment object.
     *
     * @param array|object $message Decoded reply payload.
     * @return string[]|false URLs, or false when an attachment is malformed.
     */
    public static function response_attachment_urls($message) {
        if (!is_array($message)) {
            return false;
        }

        $urls = array();
        foreach ($message as $item) {
            $type = is_object($item) && isset($item->type)
                ? (string) $item->type
                : (is_array($item) && isset($item['type']) ? (string) $item['type'] : '');
            if ($type !== 'allformat') {
                continue;
            }

            $url = is_object($item) && isset($item->url)
                ? $item->url
                : (is_array($item) && isset($item['url']) ? $item['url'] : '');
            if (!is_string($url) || $url === '') {
                return false;
            }
            $urls[] = $url;
        }

        return array_values(array_unique($urls));
    }

    /**
     * Remove reservations after their reply was successfully saved.
     *
     * @param string|string[] $names File names or URLs.
     * @return void
     */
    public static function release_response_attachment_reservations($names) {
        foreach ((array) $names as $name) {
            $basename = wp_basename((string) $name);
            if ($basename !== '') {
                delete_transient(self::response_attachment_key($basename));
                delete_option(self::response_attachment_key($basename));
            }
        }
    }

    /**
     * @param string $basename Plugin-generated filename.
     * @return string Transient key, independent of the original filename.
     */
    private static function response_attachment_key($basename) {
        return self::RESPONSE_ATTACHMENT_PREFIX . hash('sha256', wp_basename((string) $basename));
    }

    /* ---
     * Abandoned-upload sweeper
     * --- */

    /**
     * Note a file that has been written but not yet attached to a submission.
     *
     * An upload and the form submission that claims it are two separate
     * requests, and nothing guarantees the second one ever arrives. Without
     * this ledger those files stay on disk forever, which is what turns a
     * repeated upload into disk growth.
     *
     * @param string $path Absolute path to the stored file.
     * @return void
     */
    public static function track_pending_upload($path, $form_id = 0, $field_id = '') {
        $path = (string) $path;
        if ($path === '' || !file_exists($path)) {
            return;
        }

        $pending = get_option(self::PENDING_OPTION, array());
        if (!is_array($pending)) {
            $pending = array();
        }

        /* F07: "time|form|field" binds a file to the form field it was uploaded
         * into, so a submission without an upload token (a page cached before
         * F07) can still not attach it to another form or field. Readers that
         * cast the value to int still read the time. */
        $field_id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $field_id);
        $pending[wp_basename($path)] = ((int) $form_id > 0 || $field_id !== '')
            ? time() . '|' . (int) $form_id . '|' . $field_id
            : time();

        /* Keep only the newest rows. An overflowing ledger means uploads are
         * arriving faster than they are being claimed, and the oldest entries
         * are the ones the next sweep would have removed anyway. */
        if (count($pending) > self::PENDING_MAX_ROWS) {
            asort($pending);
            $pending = array_slice($pending, -self::PENDING_MAX_ROWS, null, true);
        }

        update_option(self::PENDING_OPTION, $pending, false);
    }

    /**
     * Drop ledger rows for files a submission has now claimed.
     *
     * @param string|string[] $names File names (or URLs) that were submitted.
     * @return void
     */
    public static function release_pending_uploads($names) {
        $pending = get_option(self::PENDING_OPTION, array());
        if (!is_array($pending) || empty($pending)) {
            return;
        }

        $changed = false;
        foreach ((array) $names as $name) {
            $base = wp_basename((string) $name);
            if ($base !== '' && isset($pending[$base])) {
                unset($pending[$base]);
                $changed = true;
            }
        }

        if ($changed) {
            update_option(self::PENDING_OPTION, $pending, false);
        }
    }

    /**
     * F12: a refused (spam) submission keeps none of its uploads. Deletes the files of $names that are still in
     * the pending ledger (no entry claimed them) and bound to $form_id (or to no form, before F07), and that no
     * entry or reply points at. Returns the number of files deleted.
     *
     * @param string[] $names   File names (or URLs) the submission sent.
     * @param int      $form_id The form of the submission.
     * @return int
     */
    public static function drop_pending_uploads($names, $form_id) {
        global $wpdb;
        $pending = get_option(self::PENDING_OPTION, array());
        if (!is_array($pending) || empty($pending)) return 0;
        $deleted = 0;
        $changed = false;
        foreach ((array) $names as $name) {
            $base = wp_basename((string) $name);
            if ($base === '' || !isset($pending[$base]) || !self::is_plugin_upload_name($base)) continue;
            $parts = explode('|', (string) $pending[$base]);
            $bound = isset($parts[1]) ? (int) $parts[1] : 0;
            if ($bound > 0 && $bound !== (int) $form_id) continue;
            $like = '%' . $wpdb->esc_like($base) . '%';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(1) FROM `{$wpdb->prefix}emsfb_msg_` WHERE content LIKE %s", $like)) > 0) continue;
            unset($pending[$base]);
            $changed = true;
            $real = self::locate_upload($base);
            if ($real === '') continue;
            self::delete_stored_file($real);
            if (!file_exists($real)) $deleted++;
        }
        if ($changed) update_option(self::PENDING_OPTION, $pending, false);
        return $deleted;
    }

    /**
     * The ledger row of one pending upload: [time, form_id, field_id], or null.
     * A row written before F07 has no binding (form 0, field '').
     *
     * @param string $basename
     * @return array|null
     */
    public static function pending_entry($basename) {
        $basename = wp_basename((string) $basename);
        $pending = get_option(self::PENDING_OPTION, array());
        if (!is_array($pending) || !isset($pending[$basename])) {
            return null;
        }
        $parts = explode('|', (string) $pending[$basename]);
        return array((int) $parts[0], isset($parts[1]) ? (int) $parts[1] : 0, isset($parts[2]) ? (string) $parts[2] : '');
    }

    /* ---
     * Upload tokens (F07 §7.1)
     * --- */

    /** Lifetime of an upload token: as long as the sweeper keeps an unclaimed file. */
    public static function token_ttl() {
        return max(3600, (int) apply_filters('emsfb_upload_orphan_ttl', self::DEFAULT_ORPHAN_TTL));
    }

    private static function token_key() {
        return function_exists('wp_salt') ? wp_salt('nonce') : 'efb-upload-token';
    }

    /**
     * Who an upload belongs to: the form session (sid) when there is one, else the address.
     * The same value must be reachable at submit time, which a refreshed nonce is not.
     */
    public static function token_bucket($sid, $ip = '') {
        $sid = trim((string) $sid);
        return $sid !== '' ? 'sid:' . $sid : 'ip:' . (string) $ip;
    }

    /**
     * Whose the files of a payment that leaves the page are (the older Persia Pay field): the visitor back from the bank
     * has a new session. The order $track of this form while it waits for its payment; '' for any other. The start of the
     * payment issues tokens of it for the files of its own page; the submit that completes the order can prove it.
     */
    public static function order_bucket($track, $form_id) {
        $order = is_scalar($track) && (string) $track !== '' && function_exists('efb_legacy_open_order') ? \efb_legacy_open_order(sanitize_text_field((string) $track), (int) $form_id) : null;
        return $order ? 'order:' . $order['track'] : '';
    }

    /**
     * Signed proof that this stored file was uploaded into this form field by this
     * session. Returned with every upload; never stored.
     *
     * @return string "<expiry>.<32 hex>"
     */
    public static function issue_upload_token($basename, $form_id, $field_id, $bucket, $exp = null) {
        $exp = $exp === null ? time() + self::token_ttl() : (int) $exp;
        $mac = hash_hmac('sha256', 'efb-ut-v1|' . wp_basename((string) $basename) . '|' . (int) $form_id . '|' . (string) $field_id . '|' . (string) $bucket . '|' . $exp, self::token_key());
        return $exp . '.' . substr($mac, 0, 32);
    }

    /**
     * @param string          $token
     * @param string          $basename
     * @param int             $form_id
     * @param string          $field_id
     * @param string|string[] $buckets  Every bucket the submitting request can prove.
     * @return bool
     */
    public static function verify_upload_token($token, $basename, $form_id, $field_id, $buckets) {
        if (!is_string($token) || !preg_match('/^([0-9]{9,11})\.([a-f0-9]{32})$/', $token, $m)) {
            return false;
        }
        $exp = (int) $m[1];
        if ($exp < time() || $exp > time() + self::token_ttl() + 60) {
            return false;
        }
        foreach ((array) $buckets as $bucket) {
            if (!is_string($bucket) || $bucket === '' || $bucket === 'sid:') continue;
            $want = self::issue_upload_token($basename, $form_id, $field_id, $bucket, $exp);
            if (hash_equals($want, $token)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a submission without a valid upload token is refused. On by default since 4.4.0 (owner decision 13,
     * QA4-004): every upload path of the plugin sends the token it was given (upload-efb.js for the file fields,
     * new-efb.js for recordings and the older single-file path; an older script through answer() below). The filter
     * emsfb_upload_require_token (false) brings back the 4.3.1 rule: a file without a token is then checked against
     * the pending ledger instead.
     */
    public static function require_token() {
        return (bool) apply_filters('emsfb_upload_require_token', true);
    }

    /**
     * A page opened before an update had a file refused: choosing the same file there again raises no event in the browser,
     * and its next Send has no row of it. Remembered for the session, so that Send is held once with a sentence.
     *
     * @param bool $refused true: remember it. false: was it so? (answered once)
     * @return bool
     */
    public static function refused_before($form_id, $field_id, $buckets, $refused) {
        if (empty($buckets)) return false;
        $key = 'emsfb_ufr_' . md5((int) $form_id . '|' . $field_id . '|' . reset($buckets));
        if ($refused) return set_transient($key, 1, HOUR_IN_SECONDS);
        return get_transient($key) && delete_transient($key);
    }

    /**
     * The answer of a form upload. A current script says that it keeps the token itself (ut=1). A page opened before
     * an update, or one whose script comes from a cache, keeps only the file's address and sends that back: for it the
     * token travels in the address's fragment (a browser never sends a fragment), and take_tokens() takes it out.
     *
     * @param array $answer With 'ut' and file.url.
     * @return array
     */
    public static function answer($answer) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the upload route has checked the request
        if (empty($_POST['ut']) && !empty($answer['ut']) && !empty($answer['file']['url'])) $answer['file']['url'] .= '#ut=' . $answer['ut'];
        return $answer;
    }

    /** The rows of a submission with the token of such an address in its place (ut) and the plain address left. */
    public static function take_tokens($rows) {
        $keep = self::require_token(); // off: the ledger decides, as for any row without a token
        foreach ($rows as $k => $row) {
            if (!is_array($row) || !isset($row['url']) || !is_string($row['url']) || !preg_match('~^([^?#]*/efb-(?:PLG|rec)-[^/?#]+)#ut=(.*)$~sD', $row['url'], $m)) continue;
            $rows[$k]['url'] = $m[1];
            if ($keep && empty($row['ut'])) $rows[$k]['ut'] = $m[2];
        }
        return $rows;
    }

    /**
     * Remove uploads that were never attached to anything.
     *
     * Deletion is deliberately conservative. A file is removed only when it is
     * older than the grace period, still sits in the uploads directory, carries
     * one of the plugin's own generated name prefixes, and cannot be found in
     * any stored submission or reply. Anything that fails one of those tests is
     * left alone and simply dropped from the ledger.
     *
     * @return int Number of files deleted.
     */
    public static function cleanup_orphan_uploads() {
        global $wpdb;
        // A crash after claiming a file may leave its reservation outside the pending ledger.
        $reservations=$wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT 500",$wpdb->esc_like(self::RESPONSE_ATTACHMENT_PREFIX).'%'));
        foreach ((array)$reservations as $reservation) {
            $record=maybe_unserialize($reservation->option_value);
            if (!is_array($record) || (int)($record['expires'] ?? 0)<time()) delete_option($reservation->option_name);
        }

        $pending = get_option(self::PENDING_OPTION, array());
        if (!is_array($pending) || empty($pending)) {
            return 0;
        }

        /**
         * Grace period, in seconds, before an unclaimed upload may be removed.
         *
         * @param int $ttl Default 86400 (24 hours).
         */
        $ttl = (int) apply_filters('emsfb_upload_orphan_ttl', self::DEFAULT_ORPHAN_TTL);
        $ttl = max(3600, $ttl);

        $uploads = wp_upload_dir();
        if (!empty($uploads['error']) || empty($uploads['basedir'])) {
            return 0;
        }

        $basedir = wp_normalize_path(trailingslashit($uploads['basedir']));
        $now     = time();
        $deleted = 0;
        $changed = false;

        $msg_table = $wpdb->prefix . 'emsfb_msg_';
        $rsp_table = $wpdb->prefix . 'emsfb_rsp_';

        foreach ($pending as $basename => $stored_at) {
            if (($now - (int) $stored_at) < $ttl) {
                continue;
            }

            unset($pending[$basename]);
            $changed = true;

            $basename = wp_basename((string) $basename);
			self::release_response_attachment_reservations(array($basename));

            /* Only ever touch names this plugin generated itself. */
            if (strpos($basename, 'efb-PLG-') !== 0 && strpos($basename, 'efb-rec-') !== 0) {
                continue;
            }

            /* wp_upload_bits() stores the file in uploads/YYYY/MM/ on a default
             * site; looking only at basedir/<name> never found it, so no orphan
             * was ever removed (BUGS-FOUND, F13-D). */
            $real = self::locate_upload($basename);
            if ($real === '') {
                continue;
            }

            /* Final safety net: never delete something a submission points at,
             * even if the ledger row was somehow not released. */
            $like = '%' . $wpdb->esc_like($basename) . '%';

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $in_msg = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(1) FROM `{$msg_table}` WHERE content LIKE %s", $like));
            if ($in_msg > 0) {
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $in_rsp = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(1) FROM `{$rsp_table}` WHERE content LIKE %s", $like));
            if ($in_rsp > 0) {
                continue;
            }

            self::delete_stored_file($real);

            if (!file_exists($real)) {
                $deleted++;
            }
        }

        if ($changed) {
            update_option(self::PENDING_OPTION, $pending, false);
        }

        return $deleted;
    }

    /* ---
     * Files of an entry (F13: purge, retention, WordPress erasure)
     * --- */

    /** A name this plugin generated for an upload: efb-PLG-<yymmdd>-<random>.<ext> or efb-rec-… */
    public static function is_plugin_upload_name($basename) {
        // "-1" is the suffix wp_unique_filename() adds when the name already exists.
        return (bool) preg_match('/^efb-(?:PLG|rec)-[0-9]{6}-[A-Za-z0-9]+(?:-[0-9]+)?\.[A-Za-z0-9]{1,10}$/', (string) $basename);
    }

    /** uploads basedir and baseurl, normalised; null when WordPress reports an error. */
    private static function upload_dirs() {
        $uploads = function_exists('wp_upload_dir') ? wp_upload_dir(null, false) : null;
        if (!is_array($uploads) || !empty($uploads['error']) || empty($uploads['basedir'])) {
            return null;
        }
        return array(
            'basedir' => wp_normalize_path(trailingslashit($uploads['basedir'])),
            'baseurl' => isset($uploads['baseurl']) ? trailingslashit((string) $uploads['baseurl']) : '',
        );
    }

    /** $path when it is a file inside the uploads folder with one of the plugin's names, else ''. */
    private static function contained_upload($path, $basedir) {
        // An uploads folder on a stream wrapper (s3://…, a storage plugin's) has no real path; "../" was refused before.
        if (function_exists('wp_is_stream') && wp_is_stream($basedir)) {
            return strpos($path, $basedir) === 0 && strpos($path, '..') === false && self::is_plugin_upload_name(wp_basename($path)) && is_file($path) ? $path : '';
        }
        $real = realpath($path);
        if ($real === false || !is_file($real)) {
            return '';
        }
        $real = wp_normalize_path($real);
        if (strpos($real, $basedir) !== 0 || !self::is_plugin_upload_name(wp_basename($real))) {
            return '';
        }
        return $real;
    }

    /**
     * The file a stored URL points at, or '' when it is not one of this plugin's
     * uploads inside the uploads folder. The site's upload URL (either scheme, or
     * protocol-relative) is replaced by the uploads folder, so the year/month
     * folder is kept; a URL of another host or a foreign name never resolves.
     *
     * @param string $url
     * @return string Absolute path or ''.
     */
    public static function path_from_url($url) {
        $url = trim((string) $url);
        $dirs = self::upload_dirs();
        if ($url === '' || $dirs === null || $dirs['baseurl'] === '') {
            return '';
        }
        $strip = function ($u) { return preg_replace('#^(?:https?:)?//#i', '', $u); };
        $rel_url = $strip(strtok($url, '?#'));
        $base = $strip($dirs['baseurl']);
        if (stripos($rel_url, $base) !== 0) {
            return '';
        }
        $rel = rawurldecode(substr($rel_url, strlen($base)));
        if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, "\0") !== false) {
            return '';
        }
        // F07: a private file's address names uploads/efb-private/…; the file may live elsewhere (filter).
        $rel = ltrim($rel, '/');
        if (class_exists('\\Emsfb\\Uploads') && strpos($rel, Uploads::PRIVATE_DIR . '/') === 0) {
            $pdir = Uploads::private_dir();
            return $pdir === '' ? '' : self::contained_upload($pdir . substr($rel, strlen(Uploads::PRIVATE_DIR) + 1), $pdir);
        }
        return self::contained_upload($dirs['basedir'] . $rel, $dirs['basedir']);
    }

    /** The address of a file inside the uploads folder, as WordPress gives it ('' for a file elsewhere). */
    public static function url_of($path) {
        $dirs = self::upload_dirs();
        $path = wp_normalize_path((string) $path);
        if ($dirs === null || $dirs['baseurl'] === '') return '';
        $pdir = class_exists('\\Emsfb\\Uploads') ? Uploads::private_dir() : '';
        if ($pdir !== '' && strpos($path, $pdir) === 0) return $dirs['baseurl'] . Uploads::PRIVATE_DIR . '/' . substr($path, strlen($pdir));
        return strpos($path, $dirs['basedir']) === 0 ? $dirs['baseurl'] . substr($path, strlen($dirs['basedir'])) : '';
    }

    /**
     * Find one of the plugin's uploads by name: the uploads folder itself, then
     * its year/month folders (where wp_upload_bits() puts it by default). The
     * name holds only [A-Za-z0-9.-] (is_plugin_upload_name()), so it is safe in
     * the glob pattern.
     *
     * @param string $basename
     * @return string Absolute path or ''.
     */
    public static function locate_upload($basename) {
        $basename = wp_basename((string) $basename);
        $dirs = self::upload_dirs();
        if ($dirs === null || !self::is_plugin_upload_name($basename)) {
            return '';
        }
        $direct = self::contained_upload($dirs['basedir'] . $basename, $dirs['basedir']);
        if ($direct !== '') {
            return $direct;
        }
        foreach ((array) glob($dirs['basedir'] . '[0-9][0-9][0-9][0-9]/[0-9][0-9]/' . $basename) as $candidate) {
            $hit = self::contained_upload($candidate, $dirs['basedir']);
            if ($hit !== '') {
                return $hit;
            }
        }
        // F07: the private folder (uploads/efb-private/YYYY/MM, or where emsfb_private_upload_dir puts it).
        if (class_exists('\\Emsfb\\Uploads')) {
            $pdir = Uploads::private_dir();
            if ($pdir !== '') {
                foreach ((array) glob($pdir . '[0-9][0-9][0-9][0-9]/[0-9][0-9]/' . $basename) as $candidate) {
                    $hit = self::contained_upload($candidate, $pdir);
                    if ($hit !== '') {
                        return $hit;
                    }
                }
            }
        }
        return '';
    }

    /** Whether any stored entry or reply still names this upload. */
    public static function upload_is_referenced($basename, $exclude_track = '') {
        global $wpdb;
        $like = '%' . $wpdb->esc_like(wp_basename((string) $basename)) . '%';
        foreach (array('emsfb_msg_', 'emsfb_rsp_') as $t) {
            $table = $wpdb->prefix . $t;
            // F07: the legacy gateway follow-up rewrites its own pending entry, which may already name the file.
            if ($t === 'emsfb_msg_' && (string) $exclude_track !== '') {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(1) FROM `{$table}` WHERE content LIKE %s AND track <> %s", $like, (string) $exclude_track));
            } else {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $n = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(1) FROM `{$table}` WHERE content LIKE %s", $like));
            }
            if ($n > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove one stored upload: its Media Library attachment too when the file was
     * registered there (F07 file_store "media"), so no attachment is left without
     * its file.
     *
     * @param string $path Absolute path, already contained (path_from_url / locate_upload).
     * @return void
     */
    public static function delete_stored_file($path) {
        $path = (string) $path;
        if ($path === '') return;
        if (class_exists('\\Emsfb\\Uploads')) {
            $attachment = Uploads::attachment_for_path($path);
            if ($attachment > 0 && function_exists('wp_delete_attachment')) {
                wp_delete_attachment($attachment, true);
            }
        }
        if (file_exists($path) && function_exists('wp_delete_file')) {
            wp_delete_file($path);
        }
    }

    /**
     * Delete one of the plugin's uploads, by URL (preferred) or by name, unless
     * an entry or reply still points at it. Paths outside the uploads folder and
     * names the plugin did not generate are never touched.
     *
     * @param string $basename
     * @param string $url
     * @return bool True when the file was removed.
     */
    public static function delete_unreferenced_upload($basename, $url = '') {
        $basename = wp_basename((string) $basename);
        if (!self::is_plugin_upload_name($basename) || self::upload_is_referenced($basename)) {
            return false;
        }
        $path = $url !== '' ? self::path_from_url($url) : '';
        if ($path === '' || wp_basename($path) !== $basename) {
            $path = self::locate_upload($basename);
        }
        if ($path === '') {
            return false;
        }
        self::delete_stored_file($path);
        self::release_pending_uploads(array($basename));
        self::release_response_attachment_reservations(array($basename));
        return !file_exists($path);
    }

    /**
     * Bind the sweeper. Called once from Emsfb::includes().
     *
     * @return void
     */
    public static function register() {
        add_action(self::CLEANUP_HOOK, array(__CLASS__, 'cleanup_orphan_uploads'));

        if (!wp_next_scheduled(self::CLEANUP_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK);
        }
    }

    /**
     * Unbind the sweeper on deactivation.
     *
     * @return void
     */
    public static function unregister() {
        $timestamp = wp_next_scheduled(self::CLEANUP_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CLEANUP_HOOK);
        }
        wp_clear_scheduled_hook(self::CLEANUP_HOOK);
    }
}
