<?php
/** Cross-worker leases for expensive public catalog work (also without Redis). */
if (!defined('ABSPATH')) exit;

final class PGG_Home_Work_Lock {
    public static function acquire_catalog_slot() {
        global $wpdb;
        // Connection-scoped locks leave no rows in wp_options and never queue a worker.
        $database = defined('DB_NAME') ? DB_NAME : '';
        $prefix = 'pgg_hb_catalog_' . md5($database . ':' . $wpdb->options) . '_';
        $cases = array();
        for ($slot = 0; $slot < 4; $slot++) {
            $name = $prefix . $slot;
            $cases[] = $wpdb->prepare('WHEN GET_LOCK(%s, 0) = 1 THEN %s', $name, $name);
        }
        // CASE stops at the first acquired slot, with one round trip even when full.
        $lease = $wpdb->get_var('SELECT CASE ' . implode(' ', $cases) . " ELSE '' END");
        return is_string($lease) && strpos($lease, $prefix) === 0 ? $lease : false;
    }

    public static function release_catalog_slot($lease) {
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lease));
    }

    public static function acquire($scope, $seconds = 120) {
        global $wpdb;
        $key = 'pgg_hb_work_' . md5($scope);
        $value = (time() + $seconds) . ':' . wp_generate_uuid4();
        // A unique option_name provides an atomic INSERT across PHP workers.
        // Delete only expired leases, never another worker's current ownership.
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
            $key, time()
        ));
        wp_cache_delete($key, 'options');
        if (!add_option($key, $value, '', false)) return false;
        return array($key, $value);
    }

    public static function release($lease) {
        if (!$lease) return;
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            $lease[0], $lease[1]
        ));
        wp_cache_delete($lease[0], 'options');
    }
}
