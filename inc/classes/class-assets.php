<?php
/**
 * Handles enqueuing of styles and scripts for the KTB Product plugin
 *
 * @package KTB_Product
 * @since 1.0.0
 */

namespace KTB_PRODUCT\Inc;

use KTB_PRODUCT\Inc\Traits\Singleton;

class Assets
{
    use Singleton;

    protected function __construct()
    {
        $this->set_hooks();
    }

    protected function set_hooks()
    {
       
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets'], 15);
    }

    /**
     * Enqueue all necessary frontend styles and scripts
     */
    public function enqueue_frontend_assets()
    {
        // 1. Main plugin stylesheet (style.css in plugin root - optional)
        if (file_exists(KTB_PRODUCT_DIR . 'style.css')) {
            wp_enqueue_style(
                'ktb-product-style',
                KTB_PRODUCT_URI . 'style.css',
                [],
                filemtime(KTB_PRODUCT_DIR . 'style.css'),
                'all'
            );
        }

        // 2. Main plugin CSS (assets/css/main.css)
        wp_enqueue_style(
            'ktb-product-main',
            KTB_PRODUCT_URI . 'assets/css/main.css',
            [],                           // no dependencies
            KTB_PRODUCT_VERSION,          // better than filemtime for cache busting in production
            'all'
        );
        
        wp_enqueue_style(
            'ktb-product-products',
            KTB_PRODUCT_URI . 'assets/css/products.css',
            ['ktb-product-main'],
            KTB_PRODUCT_VERSION,
            'all'
        );
    }
}