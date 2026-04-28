<?php
/**
 * Manufacturer Grid with Search & Pagination - Sorted by Name ASC
 *
 * All fixes applied in this version:
 *
 *  CACHE FIXES:
 *  1. flush_cache() physically DELETES stale transients instead of bumping a
 *     version counter — eliminates orphaned rows piling up in wp_options
 *  2. versioned_key() removed — no longer needed
 *
 *  SEARCH FIXES (multilanguage):
 *  3. FULLTEXT search on BOTH wp_terms.name AND wp_term_taxonomy.description
 *     — name        = original language manufacturer name
 *     — description = plain-text dump of all translated names in 5+ languages
 *  4. FIX: Index detection uses SHOW INDEX instead of information_schema.STATISTICS
 *     — information_schema is restricted on many shared hosting environments and
 *       always returned 0, forcing every search to use the slow LIKE fallback
 *       even though the indexes existed. SHOW INDEX works on all hosting types.
 *  5. Relevance scoring: name match weighted 2×, description match 1×
 *
 *  PERFORMANCE FIXES (retained):
 *  6. SQL_CALC_FOUND_ROWS — single DB round-trip for data + total count
 *  7. update_termmeta_cache() batch priming — 1 query for all term meta
 *  8. No extra get_term() call inside loop
 *  9. Transient caching for all requests (1 hour TTL)
 * 10. Cache auto-invalidated on term create/edit/delete
 *
 * Required indexes (already on your server):
 *   ALTER TABLE wp_terms ADD FULLTEXT INDEX ft_term_name (name)
 *   ALTER TABLE wp_term_taxonomy ADD FULLTEXT INDEX ft_term_desc (description)
 *
 * @package Banana
 */

namespace KTB_PRODUCT\Inc;

use KTB_PRODUCT\Inc\Traits\Singleton;

class Manufacturer {
    use Singleton;

    private const SCRIPT_HANDLE  = 'ktb-manufacturers-grid';
    private const CACHE_PREFIX   = 'ktb_mfg_';
    private const CACHE_LIFETIME = HOUR_IN_SECONDS;

    protected function __construct() {
        $this->set_hooks();
    }

    protected function set_hooks(): void {
        add_shortcode( 'manufacturers_grid', [ $this, 'render_manufacturers_grid' ] );

        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );

        add_action( 'wp_ajax_ktb_manufacturers_search',        [ $this, 'ajax_search' ] );
        add_action( 'wp_ajax_nopriv_ktb_manufacturers_search', [ $this, 'ajax_search' ] );

        // Cache invalidation on taxonomy changes
        add_action( 'created_hersteller', [ $this, 'flush_cache' ] );
        add_action( 'edited_hersteller',  [ $this, 'flush_cache' ] );
        add_action( 'delete_hersteller',  [ $this, 'flush_cache' ] );
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Cache helpers
    // ─────────────────────────────────────────────────────────────────────

    private function cache_key( string $search, int $page, int $per_page ): string {
        $raw = $search . '|' . $page . '|' . $per_page;
        return self::CACHE_PREFIX . md5( $raw );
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
     * Returns true only when BOTH required FULLTEXT indexes exist:
     *   - ft_term_name on wp_terms.name
     *   - ft_term_desc on wp_term_taxonomy.description
     *
     * FIX: Uses SHOW INDEX instead of information_schema.STATISTICS.
     * information_schema is restricted on many shared hosting environments —
     * it always returned 0 (index not found) even when the indexes were present,
     * causing every search to fall back to the slow LIKE query.
     * SHOW INDEX reads directly from the table and works on all hosting types.
     *
     * Result cached in WP object cache for 1 day — indexes never change at runtime.
     */
    private function fulltext_indexes_exist(): bool {
        global $wpdb;

        $exists = wp_cache_get( 'ktb_ft_mfg_indexes_exist' );

        if ( $exists === false ) {
            // Check ft_term_name on wp_terms
            $name_rows = $wpdb->get_results(
                "SHOW INDEX FROM {$wpdb->terms} WHERE Key_name = 'ft_term_name'"
            );

            // Check ft_term_desc on wp_term_taxonomy
            $desc_rows = $wpdb->get_results(
                "SHOW INDEX FROM {$wpdb->term_taxonomy} WHERE Key_name = 'ft_term_desc'"
            );

            $exists = ( ! empty( $name_rows ) && ! empty( $desc_rows ) ) ? 1 : 0;

            // Cache for 1 day — indexes never change at runtime
            wp_cache_set( 'ktb_ft_mfg_indexes_exist', $exists, '', DAY_IN_SECONDS );
        }

        return (bool) $exists;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Asset enqueueing
    // ─────────────────────────────────────────────────────────────────────

    public function enqueue_assets(): void {
        global $post;

        if ( ! is_singular() || ! $post || ! has_shortcode( $post->post_content, 'manufacturers_grid' ) ) {
            return;
        }

        $this->enqueue_shortcode_assets();
    }

    private function enqueue_shortcode_assets(): void {
        if ( wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) ) {
            return;
        }

        wp_enqueue_style(
            'ktb-manufacturer-style',
            KTB_PRODUCT_URI . 'assets/css/main.css',
            [],
            KTB_PRODUCT_VERSION ?? '1.0.1'
        );

        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            KTB_PRODUCT_URI . 'assets/js/manufacturer-search.js',
            [ 'jquery' ],
            KTB_PRODUCT_VERSION ?? '1.1.0',
            true
        );

        wp_localize_script( self::SCRIPT_HANDLE, 'ktbManufacturers', [
            'ajaxurl'    => admin_url( 'admin-ajax.php' ),
            'nonce'      => wp_create_nonce( 'ktb_manufacturers_search_nonce' ),
            'no_results' => __( 'Es wurden keine Hersteller gefunden.', 'ktb-product' ),
        ] );
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Shortcode render
    // ─────────────────────────────────────────────────────────────────────

    public function render_manufacturers_grid( $atts ): string {
        $this->enqueue_shortcode_assets();

        $atts = shortcode_atts( [
            'per_page' => 12,
            'columns'  => 3,
        ], $atts, 'manufacturers_grid' );

        $per_page = max( 1, (int) $atts['per_page'] );
        $columns  = max( 1, min( 6, (int) $atts['columns'] ) );

        $data       = $this->get_manufacturers_data( '', 1, $per_page );
        $init_html  = $data['html'];
        $init_pages = $data['total_pages'];

        ob_start();
        ?>
        <div class="ktb-manufacturers-wrapper"
             style="--columns: <?php echo esc_attr( $columns ); ?>"
             data-per-page="<?php echo esc_attr( $per_page ); ?>">

            <div class="ktb-manufacturer-search-box-wraper">
                <div class="ktb-manufacturer-search-box ktb-products-search">
                    <input type="text"
                           id="ktb-manufacturers-search"
                           class="ktb-manufacturers-search-input"
                           placeholder="<?php esc_attr_e( 'Hersteller suchen...', 'ktb-product' ); ?>"
                           autocomplete="off">
                    <button id="ktb-manufacturers-reset-btn" style="display:none;">
                        <span class="line-one"></span>
                        <span class="line-two"></span>
                    </button>
                </div>
            </div>

            <div id="ktb-manufacturers-results" class="ktb-manufacturers-grid">
                <?php echo $init_html; ?>
            </div>

            <!-- Skeleton Template -->
            <template id="ktb-manufacturer-skeleton">
                <a href="#" class="ktb-manufacturer-card skeleton">
                    <div class="ktb-manufacturer-content">
                        <div class="ktb-manufacturer-content-head">
                            <h3 class="ktb-manufacturer-title skeleton-line" style="width:80%;"></h3>
                            <div class="ktb-manufacturer-desc">
                                <div class="ktb-manufacturer-desc-text skeleton-line" style="width:82%;"></div>
                                <div class="ktb-manufacturer-desc-text skeleton-line" style="width:65%;"></div>
                                <div class="ktb-manufacturer-desc-text skeleton-line" style="width:72%;"></div>
                            </div>
                        </div>
                        <span class="ktb-product-count skeleton-line" style="width:100px; border-radius:20px;"></span>
                    </div>
                    <div class="ktb-letter-badge skeleton-circle"></div>
                </a>
            </template>

            <div id="ktb-manufacturers-pagination" class="ktb-manufacturer-pagination">
                <?php echo $this->build_pagination_html( 1, $init_pages ); ?>
            </div>

        </div>
        <?php
        return ob_get_clean();
    }

    // ─────────────────────────────────────────────────────────────────────
    //  AJAX handler
    // ─────────────────────────────────────────────────────────────────────

    public function ajax_search(): void {
        check_ajax_referer( 'ktb_manufacturers_search_nonce', 'nonce' );

        $search   = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
        $page     = max( 1, (int) ( $_POST['page']     ?? 1 ) );
        $per_page = max( 1, min( 50, (int) ( $_POST['per_page'] ?? 12 ) ) );

        $data       = $this->get_manufacturers_data( $search, $page, $per_page );
        $pagination = $data['total_pages'] > 1
            ? $this->build_pagination_html( $page, $data['total_pages'] )
            : '';

        wp_send_json_success( [
            'html'        => $data['html'],
            'pagination'  => $data['has_results'] ? $pagination : '',
            'has_results' => $data['has_results'],
        ] );
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Core data method — cached, single DB round-trip
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Returns [ 'html', 'total_pages', 'total_terms', 'has_results' ]
     *
     * Search strategy (when $search is not empty):
     *   IF both FULLTEXT indexes exist (detected via SHOW INDEX):
     *     → Fast FULLTEXT query across name + description
     *     → Covers all 5+ languages stored in description
     *     → Relevance-ranked: name matches (×2) score higher than description matches
     *   IF indexes not found:
     *     → Falls back to LIKE '%...%' on name only (slower, original language only)
     */
    private function get_manufacturers_data( string $search, int $page, int $per_page ): array {
        $cache_key = $this->cache_key( $search, $page, $per_page );
        $cached    = get_transient( $cache_key );

        if ( $cached !== false ) {
            return $cached;
        }

        global $wpdb;

        $offset = ( $page - 1 ) * $per_page;

        if ( ! empty( $search ) ) {

            if ( $this->fulltext_indexes_exist() ) {

                // ── FULLTEXT path — fast, multilanguage ──────────────────
                // Searches t.name (original) + tt.description (all translations)
                // Name match weighted ×2 so exact name results always rank first
                $term    = $search . '*';
                $results = $wpdb->get_results( $wpdb->prepare(
                    "SELECT SQL_CALC_FOUND_ROWS
                            t.term_id,
                            t.name,
                            t.slug,
                            tt.count,
                            (
                                MATCH(t.name) AGAINST (%s IN BOOLEAN MODE) * 2
                                +
                                MATCH(tt.description) AGAINST (%s IN BOOLEAN MODE)
                            ) AS relevance_score
                     FROM {$wpdb->terms} t
                     INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
                     WHERE tt.taxonomy = 'hersteller'
                       AND tt.count > 0
                       AND (
                           MATCH(t.name)         AGAINST (%s IN BOOLEAN MODE)
                           OR
                           MATCH(tt.description) AGAINST (%s IN BOOLEAN MODE)
                       )
                     ORDER BY relevance_score DESC, t.name ASC
                     LIMIT %d OFFSET %d",
                    $term,      // score: MATCH name
                    $term,      // score: MATCH description
                    $term,      // WHERE: MATCH name
                    $term,      // WHERE: MATCH description
                    $per_page,
                    $offset
                ) );

            } else {

                // ── LIKE fallback — slower, original language only ────────
                $like    = '%' . $wpdb->esc_like( $search ) . '%';
                $results = $wpdb->get_results( $wpdb->prepare(
                    "SELECT SQL_CALC_FOUND_ROWS t.term_id, t.name, t.slug, tt.count
                     FROM {$wpdb->terms} t
                     INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
                     WHERE tt.taxonomy = 'hersteller'
                       AND tt.count > 0
                       AND t.name LIKE %s
                     ORDER BY t.name ASC
                     LIMIT %d OFFSET %d",
                    $like, $per_page, $offset
                ) );
            }

            $total_terms = (int) $wpdb->get_var( 'SELECT FOUND_ROWS()' );

        } else {

            // ── No-search path — get_terms() uses WP object cache ────────
            $results = get_terms( [
                'taxonomy'   => 'hersteller',
                'hide_empty' => true,
                'number'     => $per_page,
                'offset'     => $offset,
                'orderby'    => 'name',
                'order'      => 'ASC',
                'fields'     => 'all',
            ] );

            $total_terms = (int) wp_count_terms( [ 'taxonomy' => 'hersteller', 'hide_empty' => true ] );
        }

        // ── Build HTML ──────────────────────────────────────────────────
        $html        = '';
        $has_results = true;

        if ( empty( $results ) || is_wp_error( $results ) ) {
            $has_results = false;
            $html = '<p class="ktb-no-results">'
                  . esc_html__( 'Es wurden keine Hersteller gefunden.', 'ktb-product' )
                  . '</p>';
        } else {
            // Batch-prime the term meta cache — ONE query for ALL terms
            $term_ids = wp_list_pluck( $results, 'term_id' );
            update_termmeta_cache( $term_ids );

            foreach ( $results as $term ) {
                if ( ! isset( $term->term_id ) ) {
                    continue;
                }

                $name   = esc_html( $term->name );
                $url    = esc_url( get_term_link( (int) $term->term_id, 'hersteller' ) );

                // get_term_meta hits the primed cache — zero extra DB queries
                $desc   = (string) get_term_meta( $term->term_id, 'short_description', true );
                $desc   = $desc
                    ? esc_html( wp_trim_words( $desc, 20, '...' ) )
                    : esc_html__( 'No description available.', 'ktb-product' );

                $count  = (int) $term->count;
                $letter = esc_html( mb_strtoupper( mb_substr( $term->name, 0, 1 ) ) );
                $label  = $count === 1 ? 'Produkt' : 'Produkte';

                $html .= "<a href=\"{$url}\" class=\"ktb-manufacturer-card\">";
                $html .= "<div class=\"ktb-manufacturer-content\">";
                $html .= "<div class=\"ktb-manufacturer-content-head\">";
                $html .= "<h3 class=\"ktb-manufacturer-title\">{$name}</h3>";
                $html .= "<p class=\"ktb-manufacturer-desc\">{$desc}</p>";
                $html .= "</div>";
                $html .= "<span class=\"ktb-product-count\">{$count} {$label}</span>";
                $html .= "</div>";
                $html .= "<div class=\"ktb-letter-badge\">{$letter}</div>";
                $html .= "</a>\n";
            }
        }

        $total_pages = max( 1, (int) ceil( $total_terms / $per_page ) );

        $result = [
            'html'        => $html,
            'total_pages' => $total_pages,
            'total_terms' => $total_terms,
            'has_results' => $has_results,
        ];

        set_transient( $cache_key, $result, self::CACHE_LIFETIME );

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Pagination builder (pure HTML, no DB)
    // ─────────────────────────────────────────────────────────────────────

    private function build_pagination_html( int $current_page, int $total_pages ): string {
        if ( $total_pages <= 1 ) {
            return '';
        }

        $html = '<div class="ktb-manufacturer-pagination"><div class="ktb-pagination-links">';

        $prev_disabled = $current_page <= 1 ? ' disabled' : '';
        $prev_page     = max( 1, $current_page - 1 );
        $html .= '<a class="prev page-numbers' . $prev_disabled . '" href="#" data-page="' . $prev_page . '">'
               . '<i aria-hidden="true" class="icon icon-arrow-left"></i></a>';

        $html .= '<a class="page-numbers' . ( $current_page === 1 ? ' current' : '' ) . '" href="#" data-page="1">1</a>';

        if ( $current_page > 4 ) {
            $html .= '<span class="page-numbers dots">…</span>';
        }

        $start = max( 2, $current_page - 2 );
        $end   = min( $total_pages - 1, $current_page + 2 );

        if ( $current_page === 1 )            { $start = 2; $end = min( 4, $total_pages - 1 ); }
        if ( $current_page === $total_pages ) { $start = max( 2, $total_pages - 3 ); $end = $total_pages - 1; }

        for ( $i = $start; $i <= $end; $i++ ) {
            $html .= '<a class="page-numbers' . ( $i === $current_page ? ' current' : '' ) . '" href="#" data-page="' . $i . '">' . $i . '</a>';
        }

        if ( $current_page < $total_pages - 3 ) {
            $html .= '<span class="page-numbers dots">…</span>';
        }

        if ( $total_pages > 1 ) {
            $html .= '<a class="page-numbers' . ( $current_page === $total_pages ? ' current' : '' ) . '" href="#" data-page="' . $total_pages . '">' . $total_pages . '</a>';
        }

        $next_disabled = $current_page >= $total_pages ? ' disabled' : '';
        $next_page     = min( $total_pages, $current_page + 1 );
        $html .= '<a class="next page-numbers' . $next_disabled . '" href="#" data-page="' . $next_page . '">'
               . '<i aria-hidden="true" class="icon icon-arrow-right"></i></a>';

        $html .= '</div></div>';

        return $html;
    }
}