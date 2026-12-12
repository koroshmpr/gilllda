<?php
/**
 * Author page (author.php): 9 posts first, then «مقاله‌های بیشتر» loads the next 9 over admin-ajax
 * (no /page/N/ URLs are linked). Stats are cached per author for 12 hours.
 *
 * @package bluebox
 */

defined('ABSPATH') || exit;

const GL_AUTHOR_PER_PAGE = 9;

add_action('pre_get_posts', function ($q) {
    if (!is_admin() && $q->is_main_query() && $q->is_author()) {
        $q->set('posts_per_page', GL_AUTHOR_PER_PAGE);
        $q->set('post_type', 'post');
        $q->set('ignore_sticky_posts', true);
    }
});

/** Author stats: posts, total reading minutes, views, top categories (cached 12h, flushed on save). */
function gl_author_stats($author_id) {
    $author_id = (int) $author_id;
    $key       = 'gl_author_stats_' . $author_id;
    $stats     = get_transient($key);
    if (is_array($stats)) {
        return $stats;
    }
    $ids   = get_posts(['post_type' => 'post', 'post_status' => 'publish', 'author' => $author_id, 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true]);
    $mins  = 0;
    $views = 0;
    $cats  = [];
    foreach ($ids as $id) {
        $mins  += function_exists('gl_reading_minutes') ? (int) gl_reading_minutes($id) : 0;
        $views += (int) get_post_meta($id, 'post_views', true);
        foreach (wp_get_post_categories($id) as $c) {
            $cats[$c] = ($cats[$c] ?? 0) + 1;
        }
    }
    arsort($cats);
    $stats = ['posts' => count($ids), 'minutes' => $mins, 'views' => $views, 'cats' => array_slice(array_keys($cats), 0, 6)];
    set_transient($key, $stats, 12 * HOUR_IN_SECONDS);
    return $stats;
}

add_action('save_post_post', function ($id, $post) {
    delete_transient('gl_author_stats_' . (int) $post->post_author);
}, 10, 2);

/** Cards HTML for one page of an author's posts. */
function gl_author_cards_html($author_id, $page) {
    $q = new WP_Query([
        'post_type'           => 'post',
        'post_status'         => 'publish',
        'author'              => (int) $author_id,
        'posts_per_page'      => GL_AUTHOR_PER_PAGE,
        'paged'               => max(1, (int) $page),
        'ignore_sticky_posts' => true,
    ]);
    ob_start();
    while ($q->have_posts()) {
        $q->the_post();
        get_template_part('template-parts/blog/mag-card', null, ['d' => $q->current_post % 3]);
    }
    wp_reset_postdata();
    return ['html' => ob_get_clean(), 'more' => $page < (int) $q->max_num_pages];
}

/** Public, read-only: next page of an author's published posts. */
function gl_author_more_ajax() {
    $author = absint($_GET['author'] ?? 0);
    $page   = absint($_GET['page'] ?? 0);
    if (!$author || $page < 2 || $page > 200 || !get_userdata($author)) {
        wp_send_json_error(null, 400);
    }
    wp_send_json_success(gl_author_cards_html($author, $page));
}
add_action('wp_ajax_gl_author_more', 'gl_author_more_ajax');
add_action('wp_ajax_nopriv_gl_author_more', 'gl_author_more_ajax');
