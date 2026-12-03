<?php
if (!defined('ABSPATH')) exit;

final class PGG_Home_Search_Terms {
    /** Each group is one search word. Spellings within a group are alternatives. */
    public static function for_query($query) {
        // Leave explicit WordPress phrase and exclusion syntax to native search.
        if (preg_match('/"|(?:^|\s)-[\p{L}\p{N}]/u', $query)) return array();
        if (!preg_match_all('/[\p{L}\p{N}]+/u', $query, $parts)) return array();

        $words = array();
        foreach ($parts[0] as $part) {
            $word = strtr(strtolower($part), array('ي'=>'ی', 'ى'=>'ی', 'ك'=>'ک'));
            // Both «غذا خشک» and «غذای خشک» should match a food title.
            if ($word === 'غذای') $word = 'غذا';
            $words[$word] = true;
        }
        if (count($words) > 8) return array();

        $groups = array();
        foreach (array_keys($words) as $word) {
            $word = (string) $word;
            $groups[] = array_values(array_unique(array(
                $word,
                strtr($word, array('ی'=>'ي')),
                strtr($word, array('ک'=>'ك')),
                strtr($word, array('ی'=>'ي', 'ک'=>'ك')),
            )));
        }
        return $groups;
    }

    /** SQL for every word to occur somewhere in one product title, in any order. */
    public static function title_sql($groups, $column) {
        return self::word_sql($groups, $column, '');
    }

    /** Every word must match the title or a brand actually assigned to this product. */
    public static function catalog_sql($groups, $posts_table) {
        global $wpdb;
        $brand_where = '';
        $tables = array($wpdb->term_relationships ?? '', $wpdb->term_taxonomy ?? '', $wpdb->terms ?? '', $posts_table);
        if (class_exists('PGG_Home_Brand') && !array_filter($tables, static function ($table) {
            return !preg_match('/^[a-zA-Z0-9_]+$/D', $table);
        })) {
            list($relationships, $taxonomies, $terms) = $tables;
            $holders = implode(',', array_fill(0, count(PGG_Home_Brand::TAXONOMIES), '%s'));
            $brand_where = "SELECT 1 FROM {$relationships} pgg_sbr
                INNER JOIN {$taxonomies} pgg_sbx ON pgg_sbx.term_taxonomy_id = pgg_sbr.term_taxonomy_id
                INNER JOIN {$terms} pgg_sbt ON pgg_sbt.term_id = pgg_sbx.term_id
                WHERE pgg_sbr.object_id = {$posts_table}.ID AND pgg_sbx.taxonomy IN ($holders)";
        }
        return self::word_sql($groups, $posts_table . '.post_title', $brand_where);
    }

    private static function word_sql($groups, $column, $brand_where) {
        if (!$groups || !preg_match('/^[a-zA-Z0-9_]+\.[a-zA-Z0-9_]+$/D', $column)) return '';
        global $wpdb;
        $clauses = $values = array();
        foreach ($groups as $variants) {
            if (!$variants) continue;
            $patterns = array();
            foreach ($variants as $word) {
                $patterns[] = '%' . $wpdb->esc_like($word) . '%';
            }
            $alternatives = array_fill(0, count($patterns), $column . ' LIKE %s');
            $values = array_merge($values, $patterns);
            // Very short terms and numbers should only match the title.
            if ($brand_where && preg_match('/^.{3,}$/us', $variants[0]) && preg_match('/\p{L}/u', $variants[0])) {
                $brand_matches = implode(' OR ', array_fill(0, count($patterns), 'pgg_sbt.name LIKE %s'));
                $alternatives[] = "EXISTS ($brand_where AND ($brand_matches))";
                $values = array_merge($values, PGG_Home_Brand::TAXONOMIES, $patterns);
            }
            $clauses[] = '(' . implode(' OR ', $alternatives) . ')';
        }
        return $clauses ? $wpdb->prepare(implode(' AND ', $clauses), $values) : '';
    }
}
