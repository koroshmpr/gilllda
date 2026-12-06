<?php
/**
 * Data for the product-categories sheet (template-parts/product/category-modal.php).
 *
 * Top-level, non-empty product categories (the default "uncategorized" one excluded) with
 * link, product count, up to 8 non-empty sub-categories and an image:
 *   1. the category thumbnail (`thumbnail_id` term meta), else
 *   2. the featured image of the newest in-stock product in it (any stock status as a last try).
 *
 * The modal is printed on every page, so the result is cached in one transient and flushed
 * whenever a product, its stock or a product category changes.
 */

if (!defined('ABSPATH')) {
    exit;
}

const GL_CAT_MENU_KEY = 'gl_cat_menu_v1';

/** Image payload of an attachment for the category sheet, or null. */
function gl_cat_menu_image($attachment_id) {
    $attachment_id = absint($attachment_id);
    if (!$attachment_id) {
        return null;
    }
    $src = wp_get_attachment_image_src($attachment_id, 'woocommerce_thumbnail');
    if (!$src || empty($src[0])) {
        return null;
    }
    return [
        'src'    => $src[0],
        'w'      => (int) $src[1],
        'h'      => (int) $src[2],
        'srcset' => (string) wp_get_attachment_image_srcset($attachment_id, 'woocommerce_thumbnail'),
    ];
}

/** Featured image id of a representative product of a category (newest in stock first). */
function gl_cat_menu_fallback_image_id($term) {
    if (!function_exists('wc_get_products')) {
        return 0;
    }
    $base = [
        'status'     => 'publish',
        'limit'      => 3,
        'orderby'    => 'date',
        'order'      => 'DESC',
        'category'   => [$term->slug],
        'visibility' => 'catalog',
        'return'     => 'ids',
    ];
    foreach ([['stock_status' => 'instock'], []] as $extra) {
        foreach (wc_get_products($base + $extra) as $product_id) {
            $thumb = get_post_thumbnail_id($product_id);
            if ($thumb) {
                return (int) $thumb;
            }
        }
    }
    return 0;
}

/**
 * Categories for the sheet.
 *
 * @return array<int, array{id:int, name:string, url:string, count:int, img:?array, subs:array}>
 */
function gl_cat_menu_items() {
    $cached = get_transient(GL_CAT_MENU_KEY);
    if (is_array($cached)) {
        return $cached;
    }

    $exclude = array_filter([absint(get_option('default_product_cat'))]);
    $terms   = get_terms([
        'taxonomy'   => 'product_cat',
        'parent'     => 0,
        'hide_empty' => true,
        'pad_counts' => true,
        'exclude'    => $exclude,
    ]);

    $items = [];
    if (!is_wp_error($terms)) {
        foreach ($terms as $term) {
            if ('uncategorized' === $term->slug || (int) $term->count < 1) {
                continue;
            }
            $url = get_term_link($term);
            if (is_wp_error($url)) {
                continue;
            }

            $img = gl_cat_menu_image(get_term_meta($term->term_id, 'thumbnail_id', true));
            if (!$img) {
                $img = gl_cat_menu_image(gl_cat_menu_fallback_image_id($term));
            }

            $subs     = [];
            $children = get_terms([
                'taxonomy'   => 'product_cat',
                'parent'     => $term->term_id,
                'hide_empty' => true,
                'number'     => 8,
            ]);
            if (!is_wp_error($children)) {
                foreach ($children as $child) {
                    $child_url = get_term_link($child);
                    if (!is_wp_error($child_url)) {
                        $subs[] = ['id' => (int) $child->term_id, 'name' => $child->name, 'url' => $child_url];
                    }
                }
            }

            $items[] = [
                'id'    => (int) $term->term_id,
                'name'  => $term->name,
                'url'   => $url,
                'count' => (int) $term->count,
                'img'   => $img,
                'subs'  => $subs,
            ];
        }
    }

    set_transient(GL_CAT_MENU_KEY, $items, 12 * HOUR_IN_SECONDS);
    return $items;
}

function gl_cat_menu_flush() {
    delete_transient(GL_CAT_MENU_KEY);
}
foreach ([
    'save_post_product',
    'woocommerce_update_product',
    'woocommerce_delete_product_transients',
    'woocommerce_product_set_stock_status',
    'woocommerce_variation_set_stock_status',
    'created_product_cat',
    'edited_product_cat',
    'delete_product_cat',
    'update_option_permalink_structure',
    'update_option_woocommerce_permalinks',
] as $gl_hook) {
    add_action($gl_hook, 'gl_cat_menu_flush');
}
unset($gl_hook);

// Category images and term order are term meta: flush when they change.
add_action('updated_term_meta', 'gl_cat_menu_flush_meta', 10, 3);
add_action('added_term_meta', 'gl_cat_menu_flush_meta', 10, 3);
add_action('deleted_term_meta', 'gl_cat_menu_flush_meta', 10, 3);
function gl_cat_menu_flush_meta($meta_id, $term_id, $meta_key) {
    if (in_array($meta_key, ['thumbnail_id', 'order', 'product_count_product_cat'], true)) {
        gl_cat_menu_flush();
    }
}
