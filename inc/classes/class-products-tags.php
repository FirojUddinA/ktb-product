<?php
/**
 * Product Tags Shortcode
 *
 * Displays semicolon-separated keywords/meta values as styled tags
 * for the current product (or any post) using the shortcode [product_tags]
 *
 * @package     KTB_Product
 * @version     1.0.0
 * @since       1.0.0
 */

namespace KTB_PRODUCT\Inc;

use KTB_PRODUCT\Inc\Traits\Singleton;

class Products_Tags
{
    use Singleton;

    protected function __construct()
    {
        $this->set_hooks();
    }

    protected function set_hooks()
    {
        add_shortcode('product_tags', [$this, 'render_product_tags']);
    }

    /**
     * Shortcode: [product_tags field="product_seo_keywords" sep="," before="" after=""]
     *
     * Displays semicolon-separated values from a post meta field as nice tags
     *
     * @param array $atts Shortcode attributes
     * @return string HTML output
     */
    public function render_product_tags($atts = []): string
    {
        $atts = shortcode_atts([
            'field'   => 'product_seo_keywords',    // meta key to read
            'post_id' => get_the_ID(),              // defaults to current post
            'before'  => '',
            'after'   => '',
            'sep'     => '',                        // separator between tags (default: none/space)
            'style'   => 'pills',                   // pills | comma | plain
        ], $atts, 'product_tags');

        // Validate post ID
        $post_id = absint($atts['post_id']);
        if ($post_id <= 0 || !get_post($post_id)) {
            return '';
        }

        $tags_value = get_post_meta($post_id, $atts['field'], true);
        $tags = [];
        if (!empty($tags_value) && is_string($tags_value)) {
            $tags = array_map('trim', explode(';', $tags_value));
            $tags = array_filter($tags); // remove empty
        }
      
        // ── Get categories (will appear first in pills style) ───────────
        $cats_value = get_post_meta($post_id, 'product_category', true);

        $cats = [];
        if (!empty($cats_value) && is_string($cats_value)) {
            $cats = array_map('trim', explode(';', $cats_value));
            $cats = array_filter($cats);
        }

        // Combine: categories first, then tags
        $items = array_merge($cats, $tags);

        
        if (empty($items)) {
            return '';
        }

        // Build output based on style
        if ($atts['style'] === 'comma') {
            $output = implode(', ', $items);
        } elseif ($atts['style'] === 'plain') {
            $output = implode($atts['sep'] ?: ' ', $items);
        } else {
            // Default: nice pill-style tags
            $output = '<div class="ktb-semicolon-tags-list">';            
            foreach ($items as $item) {
                $output .= '<p class="ktb-semicolon-tag ss">' . esc_html($item) . '</p>';
            }
            $output .= '</div>';
        }

        // Wrap with before/after if provided
        return $atts['before'] . $output . $atts['after'];
    }
}