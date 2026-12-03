<?php
/** Staging-only indexing and navigation safeguards. No saved settings are changed. */
if (!defined('ABSPATH')) exit;

final class PGG_Home_Environment {
    public static function is_staging() {
        $environment = function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';
        return in_array($environment, array('staging', 'development', 'local'), true);
    }
    public static function boot() {
        add_filter('wp_robots', array(__CLASS__, 'robots'), 99);
        add_filter('wpseo_robots_array', array(__CLASS__, 'seo_robots'), 99);
        add_filter('rank_math/frontend/robots', array(__CLASS__, 'seo_robots'), 99);
        add_filter('wp_headers', array(__CLASS__, 'headers'), 99);
        add_filter('nav_menu_link_attributes', array(__CLASS__, 'menu_link'), 20);
        add_filter('elementor/widget/render_content', array(__CLASS__, 'content_links'), 20);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'), 30);
    }
    public static function robots($robots) {
        if (!self::is_staging()) return $robots;
        unset($robots['index'], $robots['follow']);
        $robots['noindex'] = true;
        $robots['nofollow'] = true;
        return $robots;
    }
    public static function seo_robots($robots) {
        if (self::is_staging() && is_array($robots)) {
            $robots['index'] = 'noindex';
            $robots['follow'] = 'nofollow';
        }
        return $robots;
    }
    public static function headers($headers) {
        if (self::is_staging()) $headers['X-Robots-Tag'] = 'noindex, nofollow';
        return $headers;
    }
    public static function local_link($url) {
        if (!is_string($url) || !self::is_staging()) return $url;
        $host = strtolower(rtrim((string)wp_parse_url($url, PHP_URL_HOST), '.'));
        if (!in_array($host, PGG_Home_URL_Router::alias_hosts(), true)) return $url;
        return PGG_Home_URL_Router::resolve($url);
    }
    public static function menu_link($attributes) {
        if (isset($attributes['href'])) $attributes['href'] = self::local_link($attributes['href']);
        return $attributes;
    }
    public static function content_links($html) {
        if (!self::is_staging() || !is_string($html) || !PGG_Home_URL_Router::alias_hosts()) return $html;
        // WP 6.2+ gives exact HTML attribute handling. WP 6.1 uses the scoped
        // client fallback below, rather than a broad regex over widget markup.
        if (!class_exists('WP_HTML_Tag_Processor')) return $html;
        $tags = new WP_HTML_Tag_Processor($html);
        while ($tags->next_tag('A')) {
            $old = $tags->get_attribute('href');
            $next = self::local_link($old);
            if ($next !== $old) $tags->set_attribute('href', $next);
        }
        return $tags->get_updated_html();
    }
    public static function assets() {
        if (!self::is_staging()) return;
        $main = dirname(__DIR__) . '/pgg-home-builder.php';
        wp_enqueue_script('pgg-home-stage-links', plugins_url('assets/stage-links.js', $main), array(), PGG_Home_Builder::VERSION, true);
        wp_add_inline_script('pgg-home-stage-links', 'window.PGGHomeStageLinks=' . wp_json_encode(array('home'=>home_url('/'), 'hosts'=>PGG_Home_URL_Router::alias_hosts())) . ';', 'before');
    }
}
