<?php
/**
 * HTML creatives: an ad whose block-editor content is the whole creative.
 *
 * - Render: the content is the ad, covered by one stretched link (the ad's Link field),
 *   so the creative can hold images, live text and any blocks without nested links.
 * - Placement: optional automatic slots after the header template part and as a fixed page
 *   skin, both set under Settings > Ads Manager > Slots.
 * - Markets: content marked .ace-ad-market--uk / .ace-ad-market--row is switched by the
 *   visitor's country (Cloudflare's same-origin /cdn-cgi/trace), client side, so the shared
 *   page cache never varies by visitor. Without the script the non-UK variant shows.
 * - Variants: an ad can list variants (slug|Label per line); the chosen one is a class,
 *   ace-ad--variant-{slug}, that the creative's CSS styles (e.g. a different background).
 * - Setups: a named combination of ads per slot, variants, market and collapsed state. A setup
 *   previews without caching, indexing or tracking, for anyone who can edit posts or anyone
 *   holding a signed demo link. A single-ad preview link is a setup of that ad's rule slots.
 *   Make links with `wp ace-ads preview-url <id>` or the admin bar's Ad setups panel.
 *
 * @package Ace_Ads_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Ace_Ads_Creative {

    const MODE = 'creative';

    /** Ad id being previewed through a single-ad link, 0 when none. */
    private static $preview = 0;

    /**
     * Active setup, or null: [ 'slots' => [ slug => ad id (0 = empty) ], 'variants' => [ ad id => slug ],
     * 'market' => ''|'uk'|'row', 'collapsed' => bool, 'name' => string ].
     */
    private static $setup = null;

    /** Whether the active setup is the one live for visitors (Ace_Ads_Live) rather than a preview. */
    private static $live = false;

    const SETUPS_OPTION = 'ace_ads_setups';

    /** Market forced by a preview link ('uk' or 'row'), '' to detect. */
    private static $preview_market = '';


    /** Skin markup resolved in body_class, printed at wp_body_open. */
    private static $skin_html = null;

    private static $market_script = false;

    public function __construct() {
        add_action( 'template_redirect', [ __CLASS__, 'start_preview' ], 0 );
        add_filter( 'render_block', [ __CLASS__, 'after_header' ], 20, 2 );
        add_filter( 'render_block_core/columns', [ __CLASS__, 'into_main_column' ], 20, 2 );
        add_filter( 'render_block_core/query-pagination', [ __CLASS__, 'above_load_more' ], 20, 2 );
        add_action( 'wp_footer', [ __CLASS__, 'print_under_boot' ], 5 );
        add_filter( 'the_content', [ __CLASS__, 'above_read_next' ], 999 ); // Last, so nothing else lands between the ad and Read next.
        add_filter( 'body_class', [ __CLASS__, 'body_class' ] );
        add_action( 'wp_body_open', [ __CLASS__, 'print_skin' ], 5 );
        add_action( 'wp_body_open', [ __CLASS__, 'print_strip' ], 6 );
        add_action( 'wp_body_open', [ __CLASS__, 'print_decorations' ], 7 ); // After the skin, so snow falls over it.
        add_filter( 'body_class', [ __CLASS__, 'decoration_classes' ] );
    }

    // ---------------------------------------------------------------- render

    public static function render( WP_Post $ad, string $slot, array $context, string $link, string $rel, string $target ): string {
        $market  = self::$preview_market;
        $classes = array_filter( [
            'ace-ad',
            'ace-ad--' . sanitize_html_class( $slot ?: 'inline' ),
            'ace-ad--image-' . self::MODE,
            (string) Ace_Ads_Manager_Settings::get( 'wrapper_class', '' ),
        ] );
        $variant = self::variant_for( $ad->ID );
        if ( '' !== $variant ) {
            $classes[] = 'ace-ad--variant-' . $variant;
        }
        $decorative = ! empty( $context['decorative'] );
        if ( $decorative ) {
            $link = '';
        }
        $copy = Ace_Ads_Render::content( $ad->post_content );

        $copy = self::above_fold( $slot ) ? self::eager_images( $copy ) : $copy;
        $copy = self::mark_links( $copy, $rel, $target );

        $html  = self::css_for( $ad->ID );
        $html .= '<aside class="' . esc_attr( implode( ' ', $classes ) ) . '" data-ace-ad="' . (int) $ad->ID . '" data-ace-slot="' . esc_attr( $slot ) . '" data-ace-rule="' . (int) ( $context['rule_index'] ?? -1 ) . '"';
        $html .= $market ? ' data-ace-market="' . esc_attr( $market ) . '"' : '';
        $html .= ' aria-label="' . esc_attr__( 'Advertisement', 'ace-ads-manager' ) . '">';
        $html .= '<div class="ace-ad__creative">' . $copy . '</div>'; // Block content, rendered as post content is.
        if ( $link ) {
            // The link text readers and search engines get: the ad's call to action, else its title.
            $label = trim( (string) get_post_meta( $ad->ID, Ace_Ads_Manager::META_CTA, true ) ) ?: trim( wp_strip_all_tags( get_the_title( $ad ) ) );
            if ( $target ) {
                /* translators: %s: the ad's call to action or title. */
                $label = sprintf( __( '%s (opens in a new tab)', 'ace-ads-manager' ), $label );
            }
            $html .= '<a class="ace-ad__creative-link" href="' . esc_url( $link ) . '" rel="' . esc_attr( $rel ) . '"' . $target . ' aria-label="' . esc_attr( $label ) . '"></a>';
        }
        if ( empty( $context['no_collapse'] ) && ! $decorative && self::above_fold( $slot ) && ! (int) get_post_meta( $ad->ID, Ace_Ads_Manager::META_COLLAPSE, true ) ) {
            $html .= self::snow_button();
        }
        $html .= '</aside>';
        if ( false !== strpos( (string) get_post_meta( $ad->ID, Ace_Ads_Manager::META_CSS, true ), 'ace-ad--anim' ) ) {
            $html .= '<script>' . self::anim_boot() . '</script>';
        }

        if ( self::decoration( 'snow' ) && self::above_fold( $slot ) ) {
            self::enqueue_effects();
        }
        if ( ! $market && false !== strpos( $copy, 'ace-ad-market--' ) ) {
            self::enqueue_market();
        }
        return $html;
    }

    // ---------------------------------------------------------------- creative CSS

    /** CSS stored with an ad: no markup, no way out of the style element. */
    public static function sanitise_css( $css ): string {
        $css = wp_check_invalid_utf8( (string) $css );
        $css = str_replace( [ '<', '>' ], [ '', '>' ], $css ); // '>' stays for child combinators; '<' cannot start a tag.
        return trim( preg_replace( '#/\*\s*</?style.*?\*/#is', '', $css ) );
    }

    /** The ad's CSS, once per page however many times the ad renders. */
    public static function css_for( int $ad_id ): string {
        static $printed = [];
        if ( isset( $printed[ $ad_id ] ) ) {
            return '';
        }
        $css = self::sanitise_css( (string) get_post_meta( $ad_id, Ace_Ads_Manager::META_CSS, true ) );
        if ( '' === $css ) {
            return '';
        }
        $printed[ $ad_id ] = true;
        return '<style id="ace-ad-css-' . (int) $ad_id . '">' . $css . '</style>'; // Sanitised above: no '<'.
    }

    /** Header and skin slots are above the fold: their images must not wait for lazy loading. */
    private static function above_fold( string $slot ): bool {
        $slot = sanitize_key( $slot );
        return '' !== $slot && in_array( $slot, [
            sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'header_slot', '' ) ),
            sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'skin_slot', '' ) ),
        ], true );
    }

    /**
     * Links inside a creative's blocks are ad links too: same rel as the ad's main link (paid
     * links stay nofollow sponsored unless the ad says otherwise), same new-tab choice. Links that
     * stay on the page (#anchors, javascript:) are left alone.
     */
    public static function mark_links( string $html, string $rel, string $target ): string {
        if ( false === stripos( $html, '<a' ) ) {
            return $html;
        }
        $tags = new WP_HTML_Tag_Processor( $html );
        while ( $tags->next_tag( 'a' ) ) {
            $href = trim( (string) $tags->get_attribute( 'href' ) );
            if ( '' === $href || '#' === $href[0] || 0 === stripos( $href, 'javascript:' ) ) {
                continue;
            }
            $tags->set_attribute( 'href', Ace_Ads_Render::link_url( $href ) );
            $own  = preg_split( '/\s+/', strtolower( trim( (string) $tags->get_attribute( 'rel' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
            $tags->set_attribute( 'rel', implode( ' ', array_unique( array_merge( $own, explode( ' ', $rel ) ) ) ) );
            if ( '' !== $target && null === $tags->get_attribute( 'target' ) ) {
                $tags->set_attribute( 'target', '_blank' );
            }
            $tags->set_attribute( 'data-ace-ad-link', '1' );
        }
        return $tags->get_updated_html();
    }

    private static function eager_images( string $html ): string {
        $tags = new WP_HTML_Tag_Processor( $html );
        while ( $tags->next_tag( 'img' ) ) {
            $tags->set_attribute( 'loading', 'eager' );
        }
        return $tags->get_updated_html();
    }

    // ---------------------------------------------------------------- collapsible

    /**
     * An ad with a "collapses to" ad: both render, a button swaps them and the visitor's choice is
     * remembered. A tiny inline script applies a remembered choice before paint, so nothing shifts.
     */
    public static function collapsible( int $ad_id, int $to, string $slot, array $context, string $full ): string {
        $placed = self::$setup && ! self::$live && in_array( $ad_id, array_map( 'intval', self::$setup['slots'] ), true );
        if ( $to === $ad_id || Ace_Ads_Manager::POST_TYPE !== get_post_type( $to ) || ! ( Ace_Ads_Manager::is_live( $to ) || $placed ) ) {
            return $full;
        }
        $slim = Ace_Ads_Render::ad( $to, $slot, array_merge( $context, [ 'no_collapse' => true ] ) );
        if ( '' === $slim ) {
            return $full;
        }
        $key = $ad_id . '-' . $to;
        $id  = 'ace-ad-collapsible-' . $key;
        self::enqueue_collapse();
        $start = self::$setup && ! empty( self::$setup['collapsed'] );
        return '<div class="ace-ad-collapsible' . ( $start ? ' is-collapsed' : '' ) . '" id="' . esc_attr( $id ) . '" data-ace-collapse="' . esc_attr( $key ) . '"' . ( self::$setup && ! self::$live ? ' data-ace-collapse-demo="1"' : '' ) . '>'
            . '<div class="ace-ad-collapsible__full">' . $full . '</div>'
            . '<div class="ace-ad-collapsible__slim">' . $slim . '</div>'
            . self::snow_button()
            . '<button type="button" class="ace-ad-collapsible__toggle" aria-expanded="' . ( $start ? 'false' : 'true' ) . '" aria-controls="' . esc_attr( $id ) . '"'
            . ' data-label-collapse="' . esc_attr__( 'Make this advert smaller', 'ace-ads-manager' ) . '"'
            . ' data-label-expand="' . esc_attr__( 'Show the full advert', 'ace-ads-manager' ) . '"'
            . ' aria-label="' . esc_attr( $start ? __( 'Show the full advert', 'ace-ads-manager' ) : __( 'Make this advert smaller', 'ace-ads-manager' ) ) . '"><span aria-hidden="true"></span></button>'
            . '</div>'
            . '<script>' . self::collapse_boot() . '</script>';
    }

    /**
     * Animated creatives: their CSS keys entrance animations on .ace-ad--anim.is-inview. This runs
     * straight after the ad, before paint: it only opts the ad in where motion is welcome and an
     * observer exists, so without it (or with reduced motion) the creative simply shows, still.
     */
    private static function anim_boot(): string {
        return "(function(w){var s=document.currentScript,a=s&&s.previousElementSibling;if(!a||!('IntersectionObserver' in w)||(w.matchMedia&&w.matchMedia('(prefers-reduced-motion: reduce)').matches)||w.aceReducedMotion===true||document.documentElement.classList.contains('ace-a11y-reduce-motion'))return;a.classList.add('ace-ad--anim');new IntersectionObserver(function(es,o){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('is-inview');o.unobserve(e.target)}})},{threshold:.2}).observe(a)})(window);";
    }

    /** Applies a remembered choice synchronously, right after the markup it changes. */
    private static function collapse_boot(): string {
        return "(function(w){var s=document.currentScript,e=s&&s.previousElementSibling;if(!e||e.hasAttribute('data-ace-collapse-demo'))return;try{if(localStorage.getItem('ace_ads_collapsed_'+e.getAttribute('data-ace-collapse'))==='1'){e.classList.add('is-collapsed');var b=e.querySelector('.ace-ad-collapsible__toggle');b.setAttribute('aria-expanded','false');b.setAttribute('aria-label',b.getAttribute('data-label-expand'))}}catch(x){}})(window);";
    }

    private static function enqueue_collapse(): void {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done       = true;
        $asset_file = ACE_ADS_PATH . 'build/collapse.asset.php';
        $asset      = file_exists( $asset_file ) ? include $asset_file : [ 'dependencies' => [], 'version' => ACE_ADS_VERSION ];
        wp_enqueue_script( 'ace-ads-collapse', ACE_ADS_URL . 'build/collapse.js', $asset['dependencies'] ?? [], $asset['version'] ?? ACE_ADS_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
    }

    private static function enqueue_market(): void {
        if ( self::$market_script ) {
            return;
        }
        self::$market_script = true;
        $asset_file = ACE_ADS_PATH . 'build/market.asset.php';
        $asset      = file_exists( $asset_file ) ? include $asset_file : [ 'dependencies' => [], 'version' => ACE_ADS_VERSION ];
        wp_enqueue_script( 'ace-ads-market', ACE_ADS_URL . 'build/market.js', $asset['dependencies'] ?? [], $asset['version'] ?? ACE_ADS_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
        wp_add_inline_script( 'ace-ads-market', 'window.ace_ads_market=' . wp_json_encode( [
            'trace' => esc_url_raw( (string) apply_filters( 'ace_ads_market_trace_url', home_url( '/cdn-cgi/trace' ) ) ),
            'uk'    => array_values( (array) apply_filters( 'ace_ads_uk_countries', [ 'GB', 'IM', 'JE', 'GG' ] ) ),
        ] ) . ';', 'before' );
    }

    // ---------------------------------------------------------------- automatic slots

    /**
     * Where the header slot (and a skin's reveal band) go: straight after the header template part,
     * or after a chosen block (e.g. a ticker under the header) on templates that contain it.
     */
    private static function is_anchor( array $block ): bool {
        static $after = null;
        if ( null === $after ) {
            $name  = trim( (string) Ace_Ads_Manager_Settings::get( 'header_slot_after', '' ) );
            $after = '';
            if ( preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $name ) ) {
                global $_wp_current_template_content;
                if ( is_string( $_wp_current_template_content ) && false !== strpos( $_wp_current_template_content, '<!-- wp:' . $name . ' ' ) || ( is_string( $_wp_current_template_content ) && false !== strpos( $_wp_current_template_content, '<!-- wp:' . $name . '/' ) ) ) {
                    $after = $name;
                }
            }
        }
        if ( '' !== $after ) {
            return $after === ( $block['blockName'] ?? '' );
        }
        return 'core/template-part' === ( $block['blockName'] ?? '' ) && 'header' === ( $block['attrs']['slug'] ?? '' );
    }

    public static function after_header( $html, $block ) {
        static $done = false;
        if ( $done || is_admin() || ! is_array( $block ) || ! self::is_anchor( $block ) || '' === trim( (string) $html ) ) {
            return $html;
        }
        $done = true;
        $out  = $html . self::lights_html();
        if ( '' !== self::skin_html() ) {
            // A transparent band, so the top of a page skin shows above the content.
            $out .= '<div class="ace-ads-skin-reveal" aria-hidden="true"></div>';
        }
        if ( self::column_mode() ) {
            return $out; // The ad goes into the main column instead (into_main_column()).
        }
        $slot = sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'header_slot', '' ) );
        $ad   = '' === $slot ? '' : self::slot( $slot );
        // Wrapped so the theme's block gap never opens a strip between the header (or ticker) and the ad.
        return '' === $ad ? $out : $out . '<div class="ace-ads-below-header">' . $ad . '</div>';
    }

    /**
     * Main-column mode: the header slot sits at the top of the main column of a layout that has a
     * sidebar column (class "sidebar"), so the sidebar starts level with it. Only when this page's
     * template or content has such a layout; otherwise the slot stays full width under the header.
     */
    private static function column_mode(): bool {
        static $on = null;
        if ( null !== $on ) {
            return $on;
        }
        $on = false;
        if ( 'column' !== (string) Ace_Ads_Manager_Settings::get( 'header_slot_mode', 'full' ) ) {
            return $on;
        }
        global $_wp_current_template_content;
        $markup = is_string( $_wp_current_template_content ) ? $_wp_current_template_content : '';
        $post   = is_singular() ? get_queried_object() : null;
        if ( $post instanceof WP_Post ) {
            $markup .= $post->post_content;
        }
        $on = (bool) preg_match( '/<!-- wp:column \{[^}]*"className":"[^"]*\bsidebar\b/', $markup );
        return $on;
    }

    public static function into_main_column( $html, $block ) {
        static $done = false;
        if ( $done || is_admin() || ! self::column_mode() || ! is_array( $block ) ) {
            return $html;
        }
        $has_sidebar = false;
        foreach ( (array) ( $block['innerBlocks'] ?? [] ) as $inner ) {
            if ( preg_match( '/\bsidebar\b/', (string) ( $inner['attrs']['className'] ?? '' ) ) ) {
                $has_sidebar = true;
            }
        }
        if ( ! $has_sidebar ) {
            return $html;
        }
        $tags = new WP_HTML_Tag_Processor( (string) $html );
        $at   = null;
        while ( $tags->next_tag( 'div' ) ) {
            $class = (string) $tags->get_attribute( 'class' );
            if ( preg_match( '/\bwp-block-column\b/', $class ) && ! preg_match( '/\bsidebar\b/', $class ) ) {
                $tags->set_bookmark( 'main' );
                $at = true;
                break;
            }
        }
        if ( ! $at ) {
            return $html;
        }
        $done = true;
        $slot = sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'header_slot', '' ) );
        $ad   = '' === $slot ? '' : self::slot( $slot );
        if ( '' === $ad ) {
            return $html;
        }
        // Insert straight after the main column's opening tag.
        $html = (string) $tags->get_updated_html();
        if ( ! preg_match( '/<div\b[^>]*\bwp-block-column\b(?![^>]*\bsidebar\b)[^>]*>/', $html, $m, PREG_OFFSET_CAPTURE ) ) {
            return $html;
        }
        $pos = $m[0][1] + strlen( $m[0][0] );
        return substr( $html, 0, $pos ) . '<div class="ace-ads-below-header ace-ads-below-header--column">' . $ad . '</div>' . substr( $html, $pos );
    }

    /** A CSS length from settings: numbers, units, var(), calc(), clamp(), min(), max() only. */
    public static function css_length( string $value, string $fallback ): string {
        $value = trim( $value );
        return ( '' !== $value && preg_match( '/^[a-z0-9\s().,%+*\/-]+$/i', $value ) && substr_count( $value, '(' ) === substr_count( $value, ')' ) ) ? $value : $fallback;
    }

    /** The skin's markup, resolved once. Block themes render the header before body_class runs. */
    private static function skin_html(): string {
        if ( null === self::$skin_html ) {
            $slot            = sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'skin_slot', '' ) );
            self::$skin_html = ( '' === $slot || is_admin() ) ? '' : self::slot( $slot );
        }
        return self::$skin_html;
    }

    public static function body_class( array $classes ): array {
        if ( '' !== self::skin_html() ) {
            $classes[] = 'ace-ads-has-skin';
        }
        // A setup is being previewed (demo link or preview): themes can scope preview-only layout to it.
        if ( self::$setup && ! self::$live ) {
            $classes[] = 'ace-ads-setup-active';
            if ( ! empty( self::$setup['id'] ) ) {
                $classes[] = 'ace-ads-setup-' . sanitize_html_class( (string) self::$setup['id'] );
            }
        }
        return $classes;
    }

    /** Offsets shared by the skin and the strip: below a fixed header, right of a fixed left nav. */
    private static function print_offsets(): void {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        $vars = '--ace-ads-skin-top:' . self::css_length( (string) Ace_Ads_Manager_Settings::get( 'skin_top', '' ), '0px' )
            . ';--ace-ads-skin-left:' . self::css_length( (string) Ace_Ads_Manager_Settings::get( 'skin_left', '' ), '0px' )
            . ';--ace-ads-skin-reveal:' . self::css_length( (string) Ace_Ads_Manager_Settings::get( 'skin_reveal', '' ), 'clamp(160px, 22vw, 400px)' );
        echo '<style id="ace-ads-skin-vars">body{' . esc_html( $vars ) . '}</style>';
    }

    public static function print_skin(): void {
        if ( '' !== self::skin_html() ) {
            self::print_offsets();
            echo '<div class="ace-ads-skin">' . self::$skin_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in Ace_Ads_Render::ad().
        }
    }

    /**
     * Strip slot: a decorative ad fixed just under the header (e.g. fairy lights). It has no link,
     * takes no clicks and is hidden from assistive technology.
     */
    public static function print_strip(): void {
        $slot = sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'strip_slot', '' ) );
        if ( '' === $slot || is_admin() ) {
            return;
        }
        $html = self::preview_slot( $slot, [], [ 'decorative' => true ] );
        if ( null === $html ) {
            $html = Ace_Ads_Render::slot( $slot, [], 0, [ 'decorative' => true ] );
        }
        if ( '' !== $html ) {
            self::print_offsets();
            echo '<div class="ace-ads-strip" aria-hidden="true" inert>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in Ace_Ads_Render::ad().
        }
    }

    public static function slot( string $slot ): string {
        return Ace_Ads_Render::slot( $slot );
    }

    // ---------------------------------------------------------------- seasonal decorations

    /** Whether a decoration ('lights' or 'snow') is on: the active setup decides, else the setting. */
    public static function decoration( string $which ): bool {
        if ( self::$setup && null !== ( self::$setup[ $which ] ?? null ) ) {
            return (bool) self::$setup[ $which ];
        }
        $key = [ 'settle' => 'deco_snow_settle', 'frost' => 'deco_frost' ][ $which ] ?? 'deco_' . $which;
        return (bool) Ace_Ads_Manager_Settings::get( $key, 0 );
    }

    /**
     * Lights fixed under the header and snow behind the content. Both decorative: inert, hidden from
     * assistive technology, no clicks. A remembered "no snow" choice applies before paint.
     */
    public static function print_decorations(): void {
        if ( is_admin() ) {
            return;
        }
        $lights = self::decoration( 'lights' ) ? (int) Ace_Ads_Manager_Settings::get( 'deco_lights_image', 0 ) : 0;
        $url    = $lights ? (string) wp_get_attachment_image_url( $lights, 'full' ) : '';
        $snow   = self::decoration( 'snow' );
        $bg     = self::page_background_style();
        if ( ! $url && ! $snow && '' === $bg ) {
            return;
        }
        self::print_offsets();
        if ( '' !== $bg ) { // Before the snow, so the flakes fall over it.
            $mod = Ace_Ads_Manager_Settings::get( 'deco_page_bg_fixed', 1 ) ? '' : ' ace-ads-page-bg--scrolls';
            echo '<div class="ace-ads-page-bg' . esc_attr( $mod ) . '" aria-hidden="true" inert style="' . esc_attr( $bg ) . '"></div>';
        }
        if ( $snow ) {
            echo '<script>try{if(localStorage.getItem("ace_ads_no_snow")==="1")document.documentElement.classList.add("ace-ads-no-snow")}catch(e){}</script>';
            echo '<div class="ace-ads-snow" aria-hidden="true" inert></div>';
            self::enqueue_effects();
        }
    }

    public static function decoration_classes( array $classes ): array {
        if ( ! is_admin() && self::decoration( 'snow' ) ) {
            $classes[] = 'ace-ads-has-snow';
        }
        if ( ! is_admin() && self::decoration( 'frost' ) && ( '' !== self::page_background_style() || '' !== self::skin_html() ) ) {
            $classes[] = 'ace-ads-frost';
        }
        if ( ! is_admin() && '' !== self::page_background_style() ) {
            $classes[] = 'ace-ads-has-page-bg';
        }
        return $classes;
    }

    /** The page background attachment ID: the active setup decides (0 = none), else the setting. */
    /** This page's kind for background rules: home, archive or single. */
    public static function page_kind(): string {
        if ( is_front_page() || is_home() ) {
            return 'home';
        }
        return is_singular() ? 'single' : 'archive';
    }

    /** The page kinds the background shows on: the active setup decides, else the setting. */
    public static function background_kinds(): array {
        $list = self::$setup && is_array( self::$setup['bg_on'] ?? null )
            ? self::$setup['bg_on']
            : array_map( 'trim', explode( ',', (string) Ace_Ads_Manager_Settings::get( 'deco_page_bg_on', 'home,archive,single' ) ) );
        return array_values( array_intersect( [ 'home', 'archive', 'single' ], $list ) );
    }

    /**
     * Above load more: the load_more_slot goes once per page straight before a post list's
     * pagination. With the Load More plugin that is its View more button (js-load-more-button);
     * appended pages come over AJAX and never repeat it.
     */
    public static function above_load_more( $html, $block ) {
        static $done = false;
        if ( $done || is_admin() || wp_doing_ajax() || '' === trim( (string) $html ) ) {
            return $html;
        }
        $slot = sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'load_more_slot', '' ) );
        if ( '' === $slot ) {
            return $html;
        }
        // With the Load More plugin active, only its own controls count: other paginations on the
        // page (a hidden previous/next pair, say) are skipped so the ad lands by the button.
        $load_more = function_exists( 'query_pagination_render_block' );
        if ( $load_more && false === strpos( (string) $html, 'js-load-more' ) ) {
            return $html;
        }
        $done = true;
        $ad   = self::slot( $slot );
        if ( '' === $ad ) {
            return $html;
        }
        $kind = $load_more ? ' ace-ads-above-load-more--button' : '';
        return '<div class="ace-ads-above-load-more' . $kind . '">' . $ad . '</div>' . $html;
    }

    /**
     * On single posts and pages the header slot can run up behind a strip above it (the
     * breadcrumbs, say): measured in the browser, since the gap depends on the theme and the width.
     */
    public static function print_under_boot(): void {
        $sel = trim( (string) Ace_Ads_Manager_Settings::get( 'header_slot_under', '' ) );
        if ( '' === $sel || is_admin() || ! is_singular() || ! Ace_Ads_Manager::has_work() ) {
            return;
        }
        $js = <<<'JS'
(function(s,q){function f(){var w=document.querySelector('.ace-ads-below-header'),u;try{u=document.querySelector(s)}catch(e){return}if(!w||!u||!w.querySelector('[data-ace-ad]'))return;w.style.removeProperty('margin-top');var b=u.getBoundingClientRect(),a=w.getBoundingClientRect().top;if(b.bottom>a+1){return}var m=parseFloat(getComputedStyle(w).marginTop)||0;w.style.setProperty('margin-top',(m-(a-b.top))+'px','important');w.style.setProperty('--ace-ads-inset-top',Math.round(b.height)+'px');u.classList.add('ace-ads-over-banner');var h=document.documentElement;h.classList.add('ace-ads-banner-under');h.style.setProperty('--ace-ads-banner-h',Math.round(w.getBoundingClientRect().height)+'px');if(q){try{var e=document.querySelector(q)}catch(x){}if(e){e.style.removeProperty('top');if(getComputedStyle(e).position==='static')e.style.position='relative';var d=w.getBoundingClientRect().bottom-e.getBoundingClientRect().top;if(d>0)e.style.setProperty('top',Math.round(d)+'px','important')}}}f();addEventListener('load',f);var t;addEventListener('resize',function(){clearTimeout(t);t=setTimeout(f,100)})})
JS;
        $push = trim( (string) Ace_Ads_Manager_Settings::get( 'header_slot_push', '' ) );
        wp_print_inline_script_tag( $js . '(' . wp_json_encode( $sel ) . ',' . wp_json_encode( $push ) . ');' );
    }

    /**
     * Single posts: the Load More plugin ends the article with a "Read next" block and then loads
     * the next post as the reader scrolls, so the slot goes straight above that block. Main post
     * only; posts appended over AJAX never repeat it.
     */
    public static function above_read_next( $content ) {
        static $done = false;
        if ( $done || is_admin() || wp_doing_ajax() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
            return $content;
        }
        $at = strpos( (string) $content, '<nav class="lm-read-next"' );
        $slot = sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'load_more_slot', '' ) );
        if ( '' === $slot ) {
            return $content;
        }
        if ( false === $at ) {
            // Older Load More (no Read next block): it still loads the next post after the article,
            // so the slot closes the article instead.
            if ( ! function_exists( 'query_pagination_render_block' ) || ! is_singular( 'post' ) ) {
                return $content;
            }
            $at = strlen( (string) $content );
        }
        $done = true;
        $ad   = self::slot( $slot );
        if ( '' === $ad ) {
            return $content;
        }
        return substr( $content, 0, $at ) . '<div class="ace-ads-above-load-more ace-ads-above-load-more--read-next">' . $ad . '</div>' . substr( $content, $at );
    }

    public static function page_background(): int {
        if ( ! in_array( self::page_kind(), self::background_kinds(), true ) ) {
            return 0;
        }
        if ( self::$setup && null !== ( self::$setup['page_bg'] ?? null ) ) {
            return absint( self::$setup['page_bg'] );
        }
        return absint( Ace_Ads_Manager_Settings::get( 'deco_page_bg', 0 ) );
    }

    /**
     * Inline custom properties for the page background, or '' when none shows. A skin is the
     * background while it shows, so the page background steps aside. A WebP sibling made by an
     * image optimiser (same path, extension swapped for .webp) is used when there is one. A plain
     * url(), not image-set(): a browser that cannot read image-set( type() ) inside a custom
     * property drops the whole background, colour included (Chrome before 113, Safari before 17).
     */
    public static function page_background_style(): string {
        static $style = null;
        if ( null !== $style ) {
            return $style;
        }
        $style = '';
        $id    = self::page_background();
        if ( ! $id || is_admin() || '' !== self::skin_html() ) {
            return $style;
        }
        $url = (string) wp_get_attachment_image_url( $id, 'full' );
        if ( '' === $url ) {
            return $style;
        }
        $image = 'url(' . esc_url( $url ) . ')';
        $file  = (string) get_attached_file( $id );
        $webp  = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file );
        if ( $webp !== $file && file_exists( $webp ) && file_exists( $file ) ) {
            $image = 'url(' . esc_url( preg_replace( '/\.(jpe?g|png)$/i', '.webp', $url ) ) . ')';
        }
        $style = '--ace-ads-page-bg:' . $image . ';--ace-ads-page-bg-pos:'
            . self::css_length( (string) Ace_Ads_Manager_Settings::get( 'deco_page_bg_position', '' ), '25% 40%' );
        return $style;
    }

    /** Snow amount: the active setup decides, else the setting. One of light, medium, heavy. */
    public static function snow_amount(): string {
        $amount = self::$setup['snow_amount'] ?? null;
        if ( null === $amount ) {
            $amount = (string) Ace_Ads_Manager_Settings::get( 'deco_snow_amount', 'medium' );
        }
        return in_array( $amount, [ 'light', 'medium', 'heavy' ], true ) ? $amount : 'medium';
    }

    /** Snow and the snow switch. Config: snow on, settling on, which slots get banner snow. */
    public static function enqueue_effects(): void {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done       = true;
        $asset_file = ACE_ADS_PATH . 'build/effects.asset.php';
        $asset      = file_exists( $asset_file ) ? include $asset_file : [ 'dependencies' => [], 'version' => ACE_ADS_VERSION ];
        wp_enqueue_script( 'ace-ads-effects', ACE_ADS_URL . 'build/effects.js', $asset['dependencies'] ?? [], $asset['version'] ?? ACE_ADS_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );
        wp_add_inline_script( 'ace-ads-effects', 'window.ace_ads_effects=' . wp_json_encode( [
            'snow'        => self::decoration( 'snow' ),
            'settle'      => self::decoration( 'settle' ),
            'amount'      => self::snow_amount(),
            'bannerSlots' => array_values( array_filter( [
                sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'header_slot', '' ) ),
                sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'skin_slot', '' ) ),
            ] ) ),
        ] ) . ';', 'before' );
    }

    /**
     * The fairy lights strip: in the page straight after the header (or the chosen block, e.g. a
     * ticker), overlapping what follows, then sticky under the fixed header as the page scrolls.
     * Decorative: inert and hidden from assistive technology. Glow and twinkle are opacity-only.
     */
    private static function lights_html(): string {
        if ( ! self::decoration( 'lights' ) ) {
            return '';
        }
        $id  = (int) Ace_Ads_Manager_Settings::get( 'deco_lights_image', 0 );
        $url = $id ? (string) wp_get_attachment_image_url( $id, 'full' ) : '';
        if ( '' === $url ) {
            return '';
        }
        $height = self::css_length( (string) Ace_Ads_Manager_Settings::get( 'deco_lights_height', '' ), 'clamp(12px, 1.1vw, 18px)' );
        $top    = self::css_length( (string) Ace_Ads_Manager_Settings::get( 'skin_top', '' ), '0px' );
        $style  = '--ace-ads-lights:url(' . esc_url_raw( $url ) . ');--ace-ads-lights-h:' . $height . ';--ace-ads-lights-top:' . $top;
        return '<div class="ace-ads-lights" aria-hidden="true" inert style="' . esc_attr( $style ) . '"></div>';
    }

    /** The "no snow" switch, offered beside an ad's other controls while snow is on. */
    public static function snow_button(): string {
        if ( ! self::decoration( 'snow' ) ) {
            return '';
        }
        return '<button type="button" class="ace-ad-snow-toggle" aria-pressed="false"'
            . ' data-label-off="' . esc_attr__( 'Turn the snow off', 'ace-ads-manager' ) . '"'
            . ' data-label-on="' . esc_attr__( 'Turn the snow back on', 'ace-ads-manager' ) . '"'
            . ' aria-label="' . esc_attr__( 'Turn the snow off', 'ace-ads-manager' ) . '"><span aria-hidden="true">❄</span></button>';
    }

    // ---------------------------------------------------------------- variants

    /** An ad's variants from its "slug|Label" lines: slug => label. */
    public static function variants( int $ad_id ): array {
        $out = [];
        foreach ( preg_split( '/\r\n|\r|\n/', (string) get_post_meta( $ad_id, Ace_Ads_Manager::META_VARIANTS, true ) ) as $line ) {
            $parts = array_map( 'trim', explode( '|', $line, 2 ) );
            $slug  = sanitize_key( $parts[0] );
            if ( '' !== $slug ) {
                $out[ $slug ] = $parts[1] ?? $slug;
            }
        }
        return $out;
    }

    /** The variant to show: the active setup's choice, else the ad's own, if the ad lists it. */
    public static function variant_for( int $ad_id ): string {
        $list   = self::variants( $ad_id );
        $chosen = self::$setup['variants'][ $ad_id ] ?? (string) get_post_meta( $ad_id, Ace_Ads_Manager::META_VARIANT, true );
        $chosen = sanitize_key( (string) $chosen );
        return isset( $list[ $chosen ] ) ? $chosen : '';
    }

    // ---------------------------------------------------------------- setups and previews

    /** The setup being previewed, or null. The one live for visitors is Ace_Ads_Live::setup(). */
    public static function active_setup(): ?array {
        return self::$live ? null : self::$setup;
    }

    public static function preview_ad(): int {
        return self::$preview;
    }

    /** The setup's ad for $slot rendered, '' when the setup empties it, null when it does not touch it. */
    public static function preview_slot( string $slot, array $block_context = [], array $extra = [] ): ?string {
        if ( ! self::$setup || ! array_key_exists( $slot, self::$setup['slots'] ) ) {
            return null;
        }
        $ad_id = (int) self::$setup['slots'][ $slot ];
        if ( ! $ad_id || Ace_Ads_Manager::POST_TYPE !== get_post_type( $ad_id ) ) {
            return '';
        }
        if ( self::$live && ! Ace_Ads_Manager::is_live( $ad_id ) ) {
            return ''; // Only previews show drafts and ads outside their dates.
        }
        $context               = array_merge( Ace_Ads_Render::context_for( $slot, $block_context ), $extra );
        $context['rule_index'] = -1;
        return Ace_Ads_Render::ad( $ad_id, $slot, $context );
    }

    /** Clean a setup from user input: known slots, real ads, listed variants. */
    public static function sanitise_setup( $raw ): array {
        $raw   = is_array( $raw ) ? $raw : [];
        $slots = [];
        $known = Ace_Ads_Manager::slots();
        foreach ( (array) ( $raw['slots'] ?? [] ) as $slug => $ad_id ) {
            if ( ! is_scalar( $ad_id ) ) {
                continue;
            }
            $slug  = sanitize_key( (string) $slug );
            $ad_id = absint( $ad_id );
            if ( isset( $known[ $slug ] ) && ( 0 === $ad_id || Ace_Ads_Manager::POST_TYPE === get_post_type( $ad_id ) ) ) {
                $slots[ $slug ] = $ad_id;
            }
        }
        $variants = [];
        foreach ( (array) ( $raw['variants'] ?? [] ) as $ad_id => $slug ) {
            if ( ! is_scalar( $slug ) ) {
                continue;
            }
            $ad_id = absint( $ad_id );
            $slug  = sanitize_key( (string) $slug );
            if ( $ad_id && isset( self::variants( $ad_id )[ $slug ] ) ) {
                $variants[ $ad_id ] = $slug;
            }
        }
        $market = is_scalar( $raw['market'] ?? '' ) ? sanitize_key( (string) ( $raw['market'] ?? '' ) ) : '';
        foreach ( [ 'id', 'name' ] as $k ) {
            if ( ! is_scalar( $raw[ $k ] ?? '' ) ) {
                $raw[ $k ] = '';
            }
        }
        // Page background: null = site setting, 0 = none, else an image attachment.
        $page_bg = null;
        if ( isset( $raw['page_bg'] ) && is_scalar( $raw['page_bg'] ) && '' !== $raw['page_bg'] ) {
            $page_bg = absint( $raw['page_bg'] );
            if ( $page_bg && ! wp_attachment_is_image( $page_bg ) ) {
                $page_bg = null;
            }
        }
        // Page kinds the background shows on: null = site setting.
        $bg_on = null;
        if ( isset( $raw['bg_on'] ) && is_array( $raw['bg_on'] ) ) {
            $bg_on = array_values( array_intersect( [ 'home', 'archive', 'single' ], array_map( 'sanitize_key', array_filter( $raw['bg_on'], 'is_scalar' ) ) ) );
        }
        $amount = isset( $raw['snow_amount'] ) && is_scalar( $raw['snow_amount'] ) ? sanitize_key( (string) $raw['snow_amount'] ) : '';
        return [
            'id'        => sanitize_key( (string) ( $raw['id'] ?? '' ) ),
            'name'      => sanitize_text_field( (string) ( $raw['name'] ?? '' ) ),
            'slots'     => $slots,
            'variants'  => $variants,
            'market'    => in_array( $market, [ 'uk', 'row' ], true ) ? $market : '',
            'collapsed' => ! empty( $raw['collapsed'] ),
            'lights'    => isset( $raw['lights'] ) && '' !== $raw['lights'] && null !== $raw['lights'] ? (bool) $raw['lights'] : null,
            'settle'    => isset( $raw['settle'] ) && '' !== $raw['settle'] && null !== $raw['settle'] ? (bool) $raw['settle'] : null,
            'frost'     => isset( $raw['frost'] ) && '' !== $raw['frost'] && null !== $raw['frost'] ? (bool) $raw['frost'] : null,
            'snow'      => isset( $raw['snow'] ) && '' !== $raw['snow'] && null !== $raw['snow'] ? (bool) $raw['snow'] : null,
            'page_bg'     => $page_bg,
            'bg_on'       => $bg_on,
            'snow_amount' => in_array( $amount, [ 'light', 'medium', 'heavy' ], true ) ? $amount : null,
        ];
    }

    /** Saved setups: id => setup. */
    public static function saved_setups(): array {
        $out = [];
        foreach ( (array) get_option( self::SETUPS_OPTION, [] ) as $setup ) {
            $setup = self::sanitise_setup( $setup );
            if ( '' !== $setup['id'] ) {
                $out[ $setup['id'] ] = $setup;
            }
        }
        return $out;
    }

    public static function save_setups( array $setups ): array {
        $clean = [];
        foreach ( $setups as $setup ) {
            $setup = self::sanitise_setup( $setup );
            if ( '' === $setup['id'] ) {
                $setup['id'] = sanitize_key( wp_generate_password( 8, false ) );
            }
            $clean[ $setup['id'] ] = $setup;
        }
        $was = get_option( self::SETUPS_OPTION, [] );
        update_option( self::SETUPS_OPTION, array_values( $clean ), false );
        if ( Ace_Ads_Live::config() && array_values( $clean ) !== $was ) {
            Ace_Ads_Live::refresh(); // The live setup may have changed.
        }
        return $clean;
    }

    public static function sign( $payload, int $expires ): string {
        return substr( hash_hmac( 'sha256', $payload . '|' . $expires, wp_salt( 'auth' ) . 'ace-ads-preview' ), 0, 32 );
    }

    private static function encode_setup( array $setup ): string {
        unset( $setup['id'], $setup['name'] );
        return rtrim( strtr( base64_encode( (string) wp_json_encode( $setup ) ), '+/', '-_' ), '=' );
    }

    /** A signed demo link for a setup: works for anyone, uncached, until it expires. */
    const DEMO_LINKS_OPTION = 'ace_ads_demo_links';

    /**
     * A short demo link for a setup that works for anyone until it expires, e.g.
     * `/?ad-demo=xmas-full-takeover-k3f9q2`: a readable name plus a random part, stored on the
     * site (the token holds no setup data, so it cannot be edited into another setup).
     */
    public static function demo_url( array $setup, string $url = '', int $ttl = WEEK_IN_SECONDS ): string {
        $setup = self::sanitise_setup( $setup );
        $links = self::demo_links();
        $name  = sanitize_title( '' !== $setup['id'] ? $setup['id'] : ( '' !== $setup['name'] ? $setup['name'] : 'ad-demo' ) );
        $name  = trim( substr( $name, 0, 40 ), '-' ) ?: 'ad-demo';
        do {
            $token = $name . '-' . strtolower( wp_generate_password( 6, false ) );
        } while ( isset( $links[ $token ] ) );
        $links[ $token ] = [ 'setup' => $setup, 'expires' => time() + max( 60, $ttl ) ];
        update_option( self::DEMO_LINKS_OPTION, $links, false );
        return add_query_arg( 'ad-demo', $token, $url ?: home_url( '/' ) );
    }

    /** Stored demo links (token => [ setup, expires ]), expired ones dropped. */
    public static function demo_links(): array {
        $links = (array) get_option( self::DEMO_LINKS_OPTION, [] );
        $live  = array_filter( $links, static function ( $link ) {
            return is_array( $link ) && (int) ( $link['expires'] ?? 0 ) >= time();
        } );
        if ( count( $live ) !== count( $links ) ) {
            update_option( self::DEMO_LINKS_OPTION, $live, false );
        }
        return $live;
    }

    /** A preview link for a setup for signed-in editors: no expiry, needs edit_posts. */
    public static function preview_link( array $setup, string $url = '' ): string {
        return add_query_arg( 'ace_ads_demo', self::encode_setup( self::sanitise_setup( $setup ) ), $url ?: home_url( '/' ) );
    }

    /** Single-ad link (kept for `wp ace-ads preview-url`): a setup of that ad's rule slots. */
    public static function preview_url( int $ad_id, string $url = '', int $ttl = DAY_IN_SECONDS, string $market = '', string $slot = '' ): string {
        return self::demo_url( self::setup_for_ad( $ad_id, $market, $slot ), $url, $ttl );
    }

    public static function setup_for_ad( int $ad_id, string $market = '', string $slot = '' ): array {
        $slots = [];
        foreach ( (array) get_post_meta( $ad_id, Ace_Ads_Manager::META_RULES, true ) as $rule ) {
            $rule_slot = (string) ( $rule['slot'] ?? '' );
            if ( '' !== $rule_slot && ( '' === $slot || $slot === $rule_slot ) ) {
                $slots[ $rule_slot ] = $ad_id;
            }
        }
        if ( '' !== $slot && ! $slots ) {
            $slots[ $slot ] = $ad_id;
        }
        return [ 'slots' => $slots, 'market' => $market ];
    }

    private static function query( string $key ): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview, verified by signature or capability.
        return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? (string) wp_unslash( $_GET[ $key ] ) : '';
    }

    public static function start_preview(): void {
        $setup   = null;
        $expires = absint( self::query( 'ace_ads_expires' ) );
        $sig     = sanitize_key( self::query( 'ace_ads_sig' ) );
        $editor  = current_user_can( 'edit_others_posts' ); // Unsigned previews show other people's drafts.

        $short = sanitize_title( self::query( 'ad-demo' ) );
        if ( '' !== $short ) {
            $link  = self::demo_links()[ $short ] ?? null;
            $setup = is_array( $link ) ? self::sanitise_setup( $link['setup'] ?? [] ) : null;
        } elseif ( '' !== self::query( 'ace_ads_demo' ) ) {
            $payload = preg_replace( '/[^A-Za-z0-9_-]/', '', self::query( 'ace_ads_demo' ) );
            $signed  = $expires >= time() && hash_equals( self::sign( $payload, $expires ), $sig );
            if ( $signed || $editor ) {
                $json    = base64_decode( strtr( $payload, '-_', '+/' ), true );
                $decoded = is_string( $json ) ? json_decode( $json, true ) : null;
                $setup   = is_array( $decoded ) && isset( $decoded['slots'] ) && is_array( $decoded['slots'] ) ? self::sanitise_setup( $decoded ) : null;
            }
        } elseif ( '' !== self::query( 'ace_ads_setup' ) && $editor ) {
            $setup = self::saved_setups()[ sanitize_key( self::query( 'ace_ads_setup' ) ) ] ?? null;
        } elseif ( '' !== self::query( 'ace_ads_preview' ) ) {
            // Links made before 0.6.0: ace_ads_preview=<id>, signed over the id.
            $ad_id  = absint( self::query( 'ace_ads_preview' ) );
            $signed = $expires >= time() && hash_equals( self::sign( (string) $ad_id, $expires ), $sig );
            if ( $ad_id && Ace_Ads_Manager::POST_TYPE === get_post_type( $ad_id ) && ( $signed || current_user_can( 'edit_post', $ad_id ) ) ) {
                $setup         = self::setup_for_ad( $ad_id, sanitize_key( self::query( 'ace_ads_market' ) ), sanitize_key( self::query( 'ace_ads_slot' ) ) );
                self::$preview = $ad_id;
            }
        }
        if ( ! $setup ) {
            // No preview: the live setup, if one is on. A normal page, so cached, indexed and tracked.
            self::$setup = Ace_Ads_Live::for_request();
            self::$live  = null !== self::$setup;
            return;
        }
        if ( ! self::$preview ) {
            self::$preview = (int) ( current( array_filter( array_map( 'intval', $setup['slots'] ) ) ) ?: 0 );
        }
        self::$setup          = self::sanitise_setup( $setup );
        self::$preview_market = self::$setup['market'];

        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        nocache_headers();
        header( 'Cache-Control: private, no-store, max-age=0', true );
        header( 'X-Robots-Tag: noindex, nofollow', true );
        add_filter( 'aceredis_block_cache_cacheable', '__return_false', PHP_INT_MAX );
        add_filter( 'wp_robots', 'wp_robots_no_robots' );
        // A preview is not an impression or a click.
        add_filter( 'ace_ads_setting', static function ( $value, $key ) {
            return in_array( $key, [ 'track_impressions', 'track_clicks' ], true ) ? false : $value;
        }, PHP_INT_MAX, 2 );
        do_action( 'ace_ads_preview_started', self::$setup );
    }
}
