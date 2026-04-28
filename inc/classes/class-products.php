<?php
/**
 * Products List Shortcode & AJAX Loader
 *
 * All fixes applied:
 *  1. flush_cache() physically deletes stale transients — no orphaned rows in wp_options
 *  2. before_delete_post + post type check — no longer fires on revisions/autosaves
 *  3. Cache covers ALL pages with no search (was only page 1)
 *  4. FULLTEXT search on (post_title, post_content) — covers all 5+ languages
 *       post_title    = original language product name
 *       post_content  = plain-text translations in all languages (hidden from frontend)
 *  5. FIX: Index detection uses SHOW INDEX instead of information_schema.STATISTICS
 *     — information_schema is restricted on many shared hosting environments and
 *       always returned 0, forcing every search to use the slow LIKE fallback
 *       even though the index existed. SHOW INDEX works on all hosting types.
 *  6. Cache TTL 1 hour
 *  7. update_post_meta_cache + update_post_term_cache prevent N+1 queries
 *
 * Required index (already on your server):
 *   ALTER TABLE wp_posts ADD FULLTEXT INDEX ft_product_search (post_title, post_content)
 *
 * @package KTB_Product
 */

namespace KTB_PRODUCT\Inc;

use KTB_PRODUCT\Inc\Traits\Singleton;

class Products {
    use Singleton;

    private const CACHE_PREFIX   = 'ktb_products_';
    private const CACHE_LIFETIME = HOUR_IN_SECONDS;

    protected function __construct() {
        $this->set_hooks();
    }

    protected function set_hooks(): void {
        add_shortcode( 'products_list', [ $this, 'render_products_shortcode' ] );

        add_action( 'wp_ajax_ktb_load_more_products',        [ $this, 'ajax_load_more_products' ] );
        add_action( 'wp_ajax_nopriv_ktb_load_more_products', [ $this, 'ajax_load_more_products' ] );

        // Only flush when a 'produkte' post is saved or deleted — not on every
        // revision, autosave, attachment, or menu item WordPress deletes internally
        add_action( 'save_post_produkte', [ $this, 'flush_cache' ] );
        add_action( 'before_delete_post', [ $this, 'maybe_flush_cache_on_delete' ] );
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Cache helpers
    // ─────────────────────────────────────────────────────────────────────

    private function cache_key( int $page, int $per_page, string $search, string $lang ): string {
        $raw = $page . '|' . $per_page . '|' . $search . '|' . $lang;
        return self::CACHE_PREFIX . md5( $raw );
    }

    public function maybe_flush_cache_on_delete( int $post_id ): void {
        if ( get_post_type( $post_id ) === 'produkte' ) {
            $this->flush_cache();
        }
    }

    /**
     * Physically DELETE all stale transients from wp_options.
     * The old version-counter approach left thousands of orphaned rows forever,
     * bloating the wp_options autoload set and slowing every page load.
     */
    public function flush_cache(): void {
        global $wpdb;

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options}
                 WHERE option_name LIKE %s
                    OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_'         . self::CACHE_PREFIX ) . '%',
                $wpdb->esc_like( '_transient_timeout_' . self::CACHE_PREFIX ) . '%'
            )
        );
    }

    // ─────────────────────────────────────────────────────────────────────
    //  FULLTEXT index detection — uses SHOW INDEX (works on all hosting)
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Checks whether the ft_product_search FULLTEXT index exists on wp_posts.
     *
     * FIX: Uses SHOW INDEX instead of information_schema.STATISTICS.
     * information_schema is restricted on many shared hosting environments —
     * it always returned 0 (index not found) even when the index was present,
     * causing every search to fall back to the slow LIKE query.
     * SHOW INDEX reads directly from the table and works on all hosting types.
     *
     * Result cached in WP object cache for 1 day — indexes never change at runtime.
     */
    private function fulltext_index_exists(): bool {
        global $wpdb;

        $exists = wp_cache_get( 'ktb_ft_product_index_exists' );

        if ( $exists === false ) {
            // SHOW INDEX works on all hosting — no information_schema permission needed
            $rows = $wpdb->get_results(
                "SHOW INDEX FROM {$wpdb->posts} WHERE Key_name = 'ft_product_search'"
            );
            $exists = ! empty( $rows ) ? 1 : 0;

            // Cache for 1 day — indexes never change at runtime
            wp_cache_set( 'ktb_ft_product_index_exists', $exists, '', DAY_IN_SECONDS );
        }

        return (bool) $exists;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Shortcode render
    // ─────────────────────────────────────────────────────────────────────

    public function render_products_shortcode( $atts ): string {
        $atts = shortcode_atts( [
            'heading'          => __( 'Produkte', 'ktb-product' ),
            'read_more'        => __( 'Mehr erfahren', 'ktb-product' ),
            'load_more_text'   => __( 'Mehr laden', 'ktb-product' ),
            'no_post'          => __( 'Keine Produkte gefunden.', 'ktb-product' ),
            'placeholder_text' => __( 'Produkt suchen...', 'ktb-product' ),
            'posts_per_page'   => 10,
        ], $atts, 'products_list' );

        $posts_per_page = max( 1, (int) $atts['posts_per_page'] );

        wp_enqueue_style(
            'ktb-products-style',
            KTB_PRODUCT_URI . 'assets/css/products.css',
            [],
            KTB_PRODUCT_VERSION ?? '1.0.0'
        );

        wp_enqueue_script(
            'ktb-products-script',
            KTB_PRODUCT_URI . 'assets/js/products.js',
            [ 'jquery' ],
            KTB_PRODUCT_VERSION ?? '1.0.0',
            true
        );

        wp_localize_script( 'ktb-products-script', 'ktbProductsAjax', [
            'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
            'currentLang'   => function_exists( 'TRP_Language_Switcher' ) ? ( $GLOBALS['TRP_LANGUAGE'] ?? '' ) : '',
            'nonce'         => wp_create_nonce( 'ktb_load_more_products_nonce' ),
            'postsPerPage'  => $posts_per_page,
            'readMoreText'  => esc_html( $atts['read_more'] ),
            'loadMoreText'  => esc_html( $atts['load_more_text'] ),
            'noResultsText' => esc_html( $atts['no_post'] ),
            'loadingText'   => __( 'Lade...', 'ktb-product' ),
        ] );

        ob_start();
        ?>
        <div class="ktb-products-container product_list">
            <div class="ktb-products-heading-wrapper">
                <?php if ( ! empty( $atts['heading'] ) ) : ?>
                    <h2 class="ktb-products-heading"><?php echo esc_html( $atts['heading'] ); ?></h2>
                <?php endif; ?>

                <div class="ktb-products-search">
                    <input type="text"
                           id="ktb-products-search-input"
                           class="ktb-products-search-input"
                           placeholder="<?php echo esc_attr( $atts['placeholder_text'] ); ?>"
                           autocomplete="off">
                    <button id="ktb-products-reset-btn" style="display:none;">
                        <span class="line-one"></span>
                        <span class="line-two"></span>
                    </button>
                </div>
            </div>

            <div class="ktb-products-grid" id="ktb-products-grid">
                <!-- Products loaded via AJAX -->
            </div>

            <!-- Skeleton Template -->
            <template id="ktb-skeleton-template">
                <a class="product-card product-card-sk skeleton">
                    <div class="product-manufacturer skeleton-line" style="width: 140px;"></div>
                    <h3 class="product-title skeleton-line" style="width: 80%;"></h3>
                    <div class="product-excerpt">
                        <div class="skeleton-line" style="width: 95%; margin-bottom: 8px;"></div>
                        <div class="skeleton-line" style="width: 70%; margin-bottom: 8px;"></div>
                        <div class="skeleton-line" style="width: 85%;"></div>
                    </div>
                    <p class="read_more skeleton-line" style="width: 120px; border-radius: 20px;"></p>
                </a>
            </template>

            <div class="ktb-products-load-more" id="ktb-products-load-more" style="display:none;">
                <button id="ktb-load-more-btn" class="ktb-load-more-button">
                    <?php echo esc_html( $atts['load_more_text'] ); ?>
                </button>
            </div>

            <div class="ktb-products-no-results" id="ktb-products-no-results" style="display:none;">
                <p><?php echo esc_html( $atts['no_post'] ); ?></p>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    // ─────────────────────────────────────────────────────────────────────
    //  AJAX handler
    // ─────────────────────────────────────────────────────────────────────

    public function ajax_load_more_products(): void {
        check_ajax_referer( 'ktb_load_more_products_nonce', 'nonce' );

        if ( ! empty( $_POST['lang'] ) && class_exists( 'TRP_Translate_Press' ) ) {
            $GLOBALS['TRP_LANGUAGE'] = sanitize_text_field( $_POST['lang'] );
        }

        $page           = max( 1, (int) ( $_POST['page']           ?? 1 ) );
        $posts_per_page = max( 1, (int) ( $_POST['posts_per_page'] ?? 10 ) );
        $search         = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
        $lang           = isset( $_POST['lang'] )   ? sanitize_text_field( $_POST['lang'] )   : '';
        $read_more_text = isset( $_POST['read_more'] )
            ? sanitize_text_field( $_POST['read_more'] )
            : __( 'Mehr erfahren', 'ktb-product' );

        // Cache all pages with no active search
        $use_cache = empty( $search );
        $cache_key = $this->cache_key( $page, $posts_per_page, $search, $lang );

        if ( $use_cache ) {
            $cached = get_transient( $cache_key );
            if ( $cached !== false ) {
                wp_send_json_success( $cached );
                return;
            }
        }

        // ── Build query args ─────────────────────────────────────────────
        $args = [
            'post_type'              => 'produkte',
            'post_status'            => 'publish',
            'posts_per_page'         => $posts_per_page,
            'paged'                  => $page,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => true,
        ];

        // ── Search: FULLTEXT (fast, multilanguage) or LIKE fallback ─────
        if ( $search !== '' ) {
            $post_ids = $this->fulltext_post_ids( $search, $posts_per_page, $page );

            if ( $post_ids === null ) {
                // Index not found — fall back to WP native search
                $args['s'] = $search;
            } elseif ( empty( $post_ids ) ) {
                // No matches found
                wp_send_json_success( [
                    'html'           => '',
                    'products_count' => 0,
                    'has_more'       => false,
                    'total_found'    => 0,
                ] );
                return;
            } else {
                $args['post__in']       = $post_ids;
                $args['orderby']        = 'post__in'; // preserve relevance rank
                $args['posts_per_page'] = count( $post_ids );
            }
        }

        $query          = new \WP_Query( $args );
        $html           = '';
        $products_count = 0;

        if ( $query->have_posts() ) {
            while ( $query->have_posts() ) {
                $query->the_post();
                $products_count++;

                $manufacturers = get_the_terms( get_the_ID(), 'hersteller' );
                $manu_names    = ( $manufacturers && ! is_wp_error( $manufacturers ) )
                    ? wp_list_pluck( $manufacturers, 'name' )
                    : [];
                $manu_str      = $manu_names ? esc_html( implode( ', ', $manu_names ) ) : '—';

                $raw_excerpt = get_the_excerpt() ?: get_the_content();
                $excerpt     = esc_html( wp_trim_words( $raw_excerpt, 20, '...' ) );

                $html .= '<a class="product-card" href="' . esc_url( get_permalink() ) . '">';
                $html .= '<div class="product-manufacturer">' . $manu_str . '</div>';
                $html .= '<h3 class="product-title">' . esc_html( get_the_title() ) . '</h3>';
                $html .= '<div class="product-excerpt">' . $excerpt . '</div>';
                $html .= '<p class="read_more">' . esc_html( $read_more_text ) . '</p>';
                $html .= '</a>';
            }
        }

        wp_reset_postdata();

        $has_more    = $query->max_num_pages > $page;
        $total_found = (int) $query->found_posts;

        $response = [
            'html'           => $html,
            'products_count' => $products_count,
            'has_more'       => $has_more,
            'total_found'    => $total_found,
        ];

        if ( $use_cache ) {
            set_transient( $cache_key, $response, self::CACHE_LIFETIME );
        }

        wp_send_json_success( $response );
    }

    // ─────────────────────────────────────────────────────────────────────
    //  FULLTEXT search helper
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Returns matching post IDs using FULLTEXT index across post_title AND post_content.
     *
     * post_title   = original language product name
     * post_content = plain-text translations in all languages (hidden from frontend)
     *
     * Returns NULL if the index does not exist (caller falls back to WP native search).
     *
     * @return int[]|null  int[] = results (may be empty); null = index missing
     */
    private function fulltext_post_ids( string $search, int $per_page, int $page ): ?array {
        global $wpdb;

        if ( ! $this->fulltext_index_exists() ) {
            return null;
        }

        $offset = ( $page - 1 ) * $per_page;

        // Prefix wildcard (*) so "bosch" matches "Bosch GmbH", "Bosch Tools" etc.
        // MATCH covers both post_title (original) and post_content (all translations)
        $ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT p.ID
             FROM {$wpdb->posts} p
             WHERE p.post_type   = 'produkte'
               AND p.post_status = 'publish'
               AND MATCH(p.post_title, p.post_content) AGAINST (%s IN BOOLEAN MODE)
             ORDER BY MATCH(p.post_title, p.post_content) AGAINST (%s IN BOOLEAN MODE) DESC
             LIMIT %d OFFSET %d",
            $search . '*',
            $search . '*',
            $per_page,
            $offset
        ) );

        return array_map( 'intval', $ids ?: [] );
    }
}