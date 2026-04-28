<?php
/**
 * Main Plugin Class
 *
 * @package KTB_Product
 */

namespace KTB_PRODUCT\Inc;

use KTB_PRODUCT\Inc\Traits\Singleton;

class KTB_Product {
    use Singleton;

    protected function __construct() {
        // Load all feature classes
        Assets::get_instance();
        Manufacturer::get_instance();               // if still needed
        Products::get_instance();
        Manufacturers_Title::get_instance();
        Manufacturers_Prod::get_instance();
        Products_Tags::get_instance();           // if you have it

        $this->setup_hooks();
    }

    protected function setup_hooks() {
        // Add any global plugin hooks here if needed
    }
}