<?php

/**
 * Plugin Name: SEO Expert helper
 * Description: Lets SEO Expert read and change the meta title, meta description and canonical address of Yoast SEO or Rank Math through the
 *              WordPress REST API, with an old-value check so a change made in the meantime is never overwritten.
 * Version:     1.0.0
 *
 * Installation: copy this file to wp-content/mu-plugins/ (create the folder if needed). Must-use plugins load automatically.
 * Only users who can edit the post can read or change these values. Remove the file to switch it off.
 */
if (! defined('ABSPATH')) {
    exit;
}

/** The active SEO plugin and its meta keys. */
function seo_expert_helper_keys(): array
{
    if (defined('WPSEO_VERSION')) {
        return ['plugin' => 'yoast', 'title' => '_yoast_wpseo_title', 'description' => '_yoast_wpseo_metadesc', 'canonical' => '_yoast_wpseo_canonical'];
    }
    if (class_exists('RankMath')) {
        return ['plugin' => 'rankmath', 'title' => 'rank_math_title', 'description' => 'rank_math_description', 'canonical' => 'rank_math_canonical_url'];
    }

    return ['plugin' => 'none'];
}

add_action('rest_api_init', function () {
    // Marks the helper as installed (SEO Expert looks for this namespace).
    register_rest_route('seo-expert/v1', '/status', [
        'methods' => 'GET',
        'permission_callback' => fn () => current_user_can('edit_posts'),
        'callback' => fn () => ['plugin' => seo_expert_helper_keys()['plugin'], 'version' => '1.0.0'],
    ]);

    foreach (['post', 'page'] as $type) {
        register_rest_field($type, 'seo_expert', [
            'get_callback' => function ($post) {
                if (! current_user_can('edit_post', $post['id'])) {
                    return null;
                }
                $keys = seo_expert_helper_keys();
                $out = ['plugin' => $keys['plugin']];
                foreach (['title', 'description', 'canonical'] as $field) {
                    $out[$field] = isset($keys[$field]) ? (string) get_post_meta($post['id'], $keys[$field], true) : '';
                }

                return $out;
            },
            'update_callback' => function ($value, $post) {
                $keys = seo_expert_helper_keys();
                $field = is_array($value) ? (string) ($value['field'] ?? '') : '';
                if (! current_user_can('edit_post', $post->ID)) {
                    return new WP_Error('seo_expert_forbidden', 'You cannot edit this post.', ['status' => 403]);
                }
                if (! isset($keys[$field]) || $field === 'plugin') {
                    return new WP_Error('seo_expert_unsupported', 'This field is not supported with the active SEO plugin.', ['status' => 422]);
                }
                $current = (string) get_post_meta($post->ID, $keys[$field], true);
                if ($current !== (string) ($value['expected'] ?? '')) {
                    return new WP_Error('seo_expert_conflict', 'The value changed since it was read.', ['status' => 409]);
                }
                $new = (string) ($value['value'] ?? '');
                update_post_meta($post->ID, $keys[$field], $field === 'canonical' ? esc_url_raw($new) : sanitize_text_field($new));

                return true;
            },
            'schema' => ['type' => 'object', 'context' => ['edit']],
        ]);
    }
});
