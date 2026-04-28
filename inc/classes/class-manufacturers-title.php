<?php
/**
 * Manufacturer Title & Metadata Shortcodes
 *
 * Provides shortcodes to display manufacturer information:
 * - First letter
 * - Product count
 * - Custom tags
 * - Short description & address (on single product pages)
 *
 * @package     KTB_Product
 * @version     1.0.0
 * @since       1.0.0
 */

namespace KTB_PRODUCT\Inc;

use KTB_PRODUCT\Inc\Traits\Singleton;

class Manufacturers_Title
{
    use Singleton;

    protected function __construct()
    {
        $this->set_hooks();
    }

    protected function set_hooks()
    {
        add_shortcode('mf_first_letter', [$this, 'first_letter']);
        add_shortcode('mf_count', [$this, 'post_count']);
        add_shortcode('manufacturer_tags', [$this, 'tags']);
        add_shortcode('current_url', [$this, 'shortcode_current_url']);
        
        add_shortcode('product_manufacturer_details', [$this, 'product_details']);
        add_shortcode('product_manufacturer_address', [$this, 'product_address']);
    }

    /**
     * Shortcode: [mf_first_letter]
     * Displays the first letter of the current manufacturer term name
     * (only works on manufacturer term archive pages)
     */
    public function first_letter(): string
    {
        if (!is_tax('hersteller')) {
            return '';
        }

        $term = get_queried_object();

        if (!$term instanceof \WP_Term) {
            return '';
        }

        $letter = mb_substr($term->name, 0, 1, 'UTF-8');

        return '<div class="manufacturer-first-letter">' . esc_html(mb_strtoupper($letter)) . '</div>';
    }

    /**
     * Shortcode: [mf_count]
     * Displays the number of products associated with the current manufacturer
     */
    public function post_count(): string
    {
        if (!is_tax('hersteller')) {
            return '';
        }

        $term = get_queried_object();

        if (!$term instanceof \WP_Term) {
            return '';
        }

        $count = (int) $term->count;

        return '<span class="manufacturer-post-count">' . number_format_i18n($count) ." product" . ($count !== 1 ? 's' : '');
    }

    /**
     * Shortcode: [manufacturer_tags style="list|comma" before="" after=""]
     * Displays semicolon-separated tags stored in term meta 'manufacturers_tags'
     */
    public function tags($atts = []): string
    {
        $term = get_queried_object();

        if (!$term instanceof \WP_Term || $term->taxonomy !== 'hersteller') {
            return '';
        }

        $tags_raw = get_term_meta($term->term_id, 'manufacturers_tags', true);
        if (empty($tags_raw)) {
            return '';
        }

        $tags = array_filter(array_map('trim', explode(';', $tags_raw)));

        if (empty($tags)) {
            return '';
        }

        $atts = shortcode_atts([
            'style'  => 'list',     // list | comma
            'before' => '',
            'after'  => '',
        ], $atts, 'manufacturer_tags');

        if ($atts['style'] === 'comma') {
            $output = implode(', ', $tags);
        } else {
            $items = '';
            foreach ($tags as $tag) {
                $items .= '<div class="ktb-semicolon-tag">' . esc_html($tag) . '</div>';
            }
            $output = '<div class="ktb-semicolon-tags-list">' . $items . '</div>';
        }

        return $atts['before'] . $output . $atts['after'];
    }

    /**
     * Shortcode: [product_manufacturer_details]
     * Displays short description of the product manufacturer (on single product page)
     */
    public function product_details(): string
    {
        if (!is_singular('produkte')) {
            return '';
        }

        $terms = get_the_terms(get_the_ID(), 'hersteller');

        if (!$terms || is_wp_error($terms) || empty($terms)) {
            return '';
        }

        // Use first manufacturer (assuming one-to-many or many-to-one relationship)
        $term = $terms[0];

        $short_description = get_term_meta($term->term_id, 'short_description', true);
        $short_description = trim((string) $short_description);

        if (empty($short_description)) {
            return '';
        }

        ob_start();
        ?>
        <div class="product-single-manufacturer-details">
            <div class="manufacturer-content">
                <p class="manufacturer-excerpt"><?php echo esc_html($short_description); ?></p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Shortcode: [product_manufacturer_address]
     * Displays address of the product manufacturer (on single product page)
     */
    public function product_address(): string
    {

        $terms = get_the_terms(get_the_ID(), 'hersteller');

        if (!$terms || is_wp_error($terms) || empty($terms)) {
            return '';
        }

        $term = $terms[0];

        $address = get_term_meta($term->term_id, 'manufacturers_address', true);
        $address = trim((string) $address);

        if (empty($address)) {
            return '';
        }

        ob_start();
        ?>
        <div class="product-single-manufacturer-address">
            <div class="manufacturer-content">
                <p class="manufacturer-address"><?php echo esc_html($address); ?></p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    function shortcode_current_url() {
        // Most reliable way in WordPress
        if ( ! function_exists('home_url') ) {
            return '';
        }

        $protocol = ( is_ssl() || (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ) 
            ? 'https' 
            : 'http';

        $current_url = $protocol . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

        // Optional: clean up double slashes and trailing slash issues
        $current_url = esc_url_raw($current_url);

        return $current_url;
    }
}