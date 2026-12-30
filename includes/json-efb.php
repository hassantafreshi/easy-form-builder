<?php
defined('ABSPATH') || exit;

/**
 * Decode JSON without destroying escapes inside values.
 * Older EFB writers escaped every quote once more before storing JSON.
 * Reverse that quote-only layer only after ordinary JSON decoding fails.
 * WordPress request slashes should be removed with wp_unslash at the boundary.
 * No database migration or mutation is performed here.
 *
 * Guarded so an add-on compatibility shim loaded first can never cause a redeclaration.
 */
if (!function_exists('emsfb_json_valid_string_efb')) {
    function emsfb_json_valid_string_efb($raw) {
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        // Some exported legacy records start with a UTF-8 byte-order mark.
        // Remove only the prefix; BOM characters inside field values are data.
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
            $raw = substr($raw, 3);
        }
        json_decode($raw);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $raw;
        }
        // Repair only a recognizably escaped legacy envelope. Invalid escapes
        // inside an ordinary record must not be silently removed as "repair".
        $first_quote = strpos($raw, '"');
        if ($first_quote === false || $first_quote === 0 || $raw[$first_quote - 1] !== '\\') {
            return null;
        }
        $candidate = $raw;
        for ($i = 0; $i < 5; $i++) {
            $next = preg_replace('/\\\\(?=")/', '', $candidate);
            if ($next === $candidate) { break; }
            $candidate = $next;
            json_decode($candidate);
            if (json_last_error() === JSON_ERROR_NONE) { return $candidate; }
        }
        // Compatibility for older fully slashed payloads, independently of the
        // quote-only candidate so neither repair compounds the other.
        $candidate = $raw;
        for ($i = 0; $i < 5; $i++) {
            $next = stripslashes($candidate);
            if ($next === $candidate) { break; }
            $candidate = $next;
            json_decode($candidate);
            if (json_last_error() === JSON_ERROR_NONE) { return $candidate; }
        }
        return null;
    }
}

if (!function_exists('emsfb_json_decode_efb')) {
    function emsfb_json_decode_efb($raw, $assoc = false) {
        $candidate = emsfb_json_valid_string_efb($raw);
        return $candidate === null ? null : json_decode($candidate, $assoc);
    }
}

/** Valid JSON text, preserving number precision and the original encoding. */
if (!function_exists('emsfb_json_normalize_efb')) {
    function emsfb_json_normalize_efb($raw) {
        $candidate = emsfb_json_valid_string_efb($raw);
        return $candidate === null ? $raw : $candidate;
    }
}

/**
 * The text as this table takes it. A table with another character set than ours (utf8mb3 or latin1, after an import)
 * refuses emoji or turns letters into "?": it gets utf8mb4 back first, which keeps every row as it reads now. Where that
 * is not possible (no right to, over 100 MB) the characters it has no place for are stored as their HTML codes; $max: the
 * room of a short column (a name), whole codes only.
 */
if (!function_exists('emsfb_text_for_table_efb')) {
    function emsfb_text_for_table_efb($table, $text, $column = 'content', $max = 0) {
        global $wpdb;
        if (!is_string($text) || !preg_match('/[^\x00-\x7F]/', $text) || ($wpdb->charset ?? '') !== 'utf8mb4') return $text;
        $name = $wpdb->prefix . $table;
        $set = $wpdb->get_col_charset($name, $column); // what insert() itself reads, kept for the request
        if (!is_string($set) || !in_array($set, array('utf8', 'utf8mb3', 'latin1'), true) || ($set !== 'latin1' && !preg_match('/[\x{10000}-\x{10FFFF}]/u', $text))) return $text;
        $len = $wpdb->get_var($wpdb->prepare('SELECT DATA_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $name));
        if ($len !== null && (int) $len < 100 * MB_IN_BYTES && $wpdb->query($wpdb->prepare('ALTER TABLE %i CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $name)) !== false) {
            foreach (array('pre_get_table_charset', 'pre_get_col_charset') as $hook) add_filter($hook, static function ($v, $t) use ($name) { return strtolower((string) $t) === strtolower($name) ? 'utf8mb4' : $v; }, 10, 2);
            return $text;
        }
        $text = function_exists('mb_encode_numericentity') ? mb_encode_numericentity($text, array($set === 'latin1' ? 0x80 : 0x10000, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8') : wp_encode_emoji($text);
        while ($max > 0 && strlen($text) > $max) $text = preg_replace('/(?:&#[x0-9a-f]+;|.)$/iu', '', $text);
        return $text;
    }
}

/** Signs stored as HTML codes because the table had no place for them (above), read back; never < > & or a quote. */
if (!function_exists('emsfb_codes_to_text_efb')) {
    function emsfb_codes_to_text_efb($s) {
        return strpos((string) $s, '&#') === false ? (string) $s : (string) preg_replace_callback('/&#(?:\d{3,7}|x[0-9a-f]{2,6});/i', static function ($m) { $c = html_entity_decode($m[0], ENT_NOQUOTES | ENT_HTML5, 'UTF-8'); return strlen($c) > 1 && $c !== $m[0] ? $c : $m[0]; }, (string) $s);
    }
}

/**
 * One line / several lines of text a visitor or an owner typed: sanitize_text_field() / sanitize_textarea_field() with one
 * difference, a percent sign stays what it is. WordPress takes every "%" with two hex characters out ("30%de descuento",
 * "caf%C3%A9.html"). Tags, control characters and invalid UTF-8 go as before; the text is escaped where it is printed. Not
 * for a value that is URL-decoded afterwards. During the cleaning a private character stands behind each "%".
 */
if (!function_exists('efb_text_field')) {
    function efb_text_field($v, $lines = false) {
        if (!is_scalar($v)) { return ''; }
        $mark = "\xEE\x83\xB1"; // U+E0F1
        $v = str_replace('%', '%' . $mark, (string) $v);
        return str_replace('%' . $mark, '%', $lines ? sanitize_textarea_field($v) : sanitize_text_field($v));
    }
}

/**
 * The CSS classes an owner wrote for a field, for a class attribute (print it with esc_attr()): separated by spaces or
 * commas, without the signs that end an attribute or a rule. Twin: efb_css_classes_efb() (admin-efb.js).
 */
if (!function_exists('efb_css_classes')) {
    function efb_css_classes($v) {
        if (!is_scalar($v)) { return ''; }
        $v = html_entity_decode((string) $v, ENT_QUOTES, 'UTF-8');
        return trim(preg_replace(array('/["\'<>&`=\\\\{};\x00-\x08\x0E-\x1F\x7F]/', '/[\s,]+/'), array('', ' '), $v));
    }
}

/**
 * The design keys of a form's rows (colours, sizes, alignment, icons, heights), a field's limits, id and type are plain
 * names and numbers: only the characters such a value can hold stay. Extra classes keep their text, escaped. Owner texts
 * and the ids of choices (an owner may rename them) are not touched: they are escaped where they are printed.
 * $rows: arrays or objects; ordinary rows come back as they are ($changed false).
 */
if (!function_exists('emsfb_row_attrs_efb')) {
    function emsfb_row_attrs_efb($rows, &$changed = false) {
        $changed = false;
        if (!is_array($rows)) { return $rows; }
        $clean = function ($k, $v, $choice) {
            if (!$choice && ($k === 'lat' || $k === 'lng' || $k === 'zoom') && is_string($v) && $v !== '' && !is_numeric($v)) { return (string) json_encode((float) $v); } // a map's centre
            if (!is_string($v) || !preg_match('/["\'<>`\\\\{};&\x00-\x1F\x7F]/', $v)) { return $v; }
            if ($k === 'classes') { return str_replace(array('"', "'", '<', '>', '`'), array('&quot;', '&#039;', '&lt;', '&gt;', '&#096;'), $v); }
            if ($choice ? $k === 'parent' : in_array($k, array('id_', 'dataId', 'type', 'elementId', 'upg_elid'), true)) { return preg_replace('/["\'<>`\\\\{};&()=\x00-\x20\x7F]/', '', $v); }
            return preg_match('/(?:color|align|size|height|style|icon|position|corner)$|^(?:clrdon\w+|mlen|milen|step|steps|amount|currency|loading_type|loadingType|thank_you|prv_days|cmp_grp|record_quality|max_duration|paymentmethod)$/D', $k) ? preg_replace('/["\'<>`\\\\{};&\x00-\x1F\x7F]/', '', $v) : $v;
        };
        foreach ($rows as $n => $row) {
            if (!is_array($row) && !is_object($row)) { continue; }
            $type = is_array($row) ? ($row['type'] ?? '') : ($row->type ?? '');
            $new = array();
            foreach ($row as $k => $v) {
                $c = $clean($k, $v, $type === 'option' || $type === 'r_matrix');
                if ($k === 'thank_you_message' && (is_array($v) || is_object($v))) {
                    $c = is_object($v) ? clone $v : $v;
                    foreach ($c as $k2 => $v2) {
                        if (is_array($c)) { $c[$k2] = $clean($k2, $v2, true); } else { $c->$k2 = $clean($k2, $v2, true); }
                    }
                    if ($c == $v) { $c = $v; }
                }
                if ($c !== $v) { $new[$k] = $c; }
            }
            foreach ($new as $k => $c) {
                $changed = true;
                if (is_array($row)) { $rows[$n][$k] = $c; } else { $row->$k = $c; }
            }
        }
        return $rows;
    }
}

/** The same for a stored structure: the very same text when nothing had to change. */
if (!function_exists('emsfb_row_attrs_json_efb')) {
    function emsfb_row_attrs_json_efb($raw) {
        $plain = emsfb_json_valid_string_efb($raw);
        $rows = $plain === null ? null : json_decode($plain);
        $rows = emsfb_row_attrs_efb($rows, $changed);
        $out = $changed ? json_encode($rows, JSON_UNESCAPED_UNICODE) : false;
        return $out === false ? $raw : ($plain === $raw ? $out : str_replace('"', '\\"', $out));
    }
}
