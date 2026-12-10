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
 * - Preview: signed links show one ad (draft or live) in its rule slots without caching,
 *   indexing or tracking. Make one with `wp ace-ads preview-url <id>`.
 *
 * @package Ace_Ads_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Ace_Ads_Creative {

    const MODE = 'creative';

    /** Ad id being previewed through a signed link, 0 when none. */
    private static $preview = 0;

    /** Market forced by a preview link ('uk' or 'row'), '' to detect. */
    private static $preview_market = '';

    /** Slot a preview is limited to, '' for every slot the ad has a rule for. */
    private static $preview_only = '';

    /** Skin markup resolved in body_class, printed at wp_body_open. */
    private static $skin_html = null;

    private static $market_script = false;

    public function __construct() {
        add_action( 'template_redirect', [ __CLASS__, 'start_preview' ], 0 );
        add_filter( 'render_block_core/template-part', [ __CLASS__, 'after_header' ], 20, 2 );
        add_filter( 'body_class', [ __CLASS__, 'body_class' ] );
        add_action( 'wp_body_open', [ __CLASS__, 'print_skin' ], 5 );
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
        $copy = (string) apply_filters( 'the_content', $ad->post_content );

        $copy = self::above_fold( $slot ) ? self::eager_images( $copy ) : $copy;

        $html  = self::css_for( $ad->ID );
        $html .= '<aside class="' . esc_attr( implode( ' ', $classes ) ) . '" data-ace-ad="' . (int) $ad->ID . '" data-ace-slot="' . esc_attr( $slot ) . '" data-ace-rule="' . (int) ( $context['rule_index'] ?? -1 ) . '"';
        $html .= $market ? ' data-ace-market="' . esc_attr( $market ) . '"' : '';
        $html .= ' aria-label="' . esc_attr__( 'Advertisement', 'ace-ads-manager' ) . '">';
        $html .= '<div class="ace-ad__creative">' . $copy . '</div>'; // Block content, rendered as post content is.
        if ( $link ) {
            $label = trim( wp_strip_all_tags( get_the_title( $ad ) ) );
            if ( $target ) {
                /* translators: %s: ad title. */
                $label = sprintf( __( '%s (opens in a new tab)', 'ace-ads-manager' ), $label );
            }
            $html .= '<a class="ace-ad__creative-link" href="' . esc_url( $link ) . '" rel="' . esc_attr( $rel ) . '"' . $target . ' aria-label="' . esc_attr( $label ) . '"></a>';
        }
        $html .= '</aside>';
        if ( false !== strpos( (string) get_post_meta( $ad->ID, Ace_Ads_Manager::META_CSS, true ), 'ace-ad--anim' ) ) {
            $html .= '<script>' . self::anim_boot() . '</script>';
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
        if ( $to === $ad_id || Ace_Ads_Manager::POST_TYPE !== get_post_type( $to ) || ! ( Ace_Ads_Manager::is_live( $to ) || self::$preview ) ) {
            return $full;
        }
        $slim = Ace_Ads_Render::ad( $to, $slot, array_merge( $context, [ 'no_collapse' => true ] ) );
        if ( '' === $slim ) {
            return $full;
        }
        $key = $ad_id . '-' . $to;
        $id  = 'ace-ad-collapsible-' . $key;
        self::enqueue_collapse();
        return '<div class="ace-ad-collapsible" id="' . esc_attr( $id ) . '" data-ace-collapse="' . esc_attr( $key ) . '">'
            . '<div class="ace-ad-collapsible__full">' . $full . '</div>'
            . '<div class="ace-ad-collapsible__slim">' . $slim . '</div>'
            . '<button type="button" class="ace-ad-collapsible__toggle" aria-expanded="true" aria-controls="' . esc_attr( $id ) . '"'
            . ' data-label-collapse="' . esc_attr__( 'Make this advert smaller', 'ace-ads-manager' ) . '"'
            . ' data-label-expand="' . esc_attr__( 'Show the full advert', 'ace-ads-manager' ) . '"'
            . ' aria-label="' . esc_attr__( 'Make this advert smaller', 'ace-ads-manager' ) . '"><span aria-hidden="true"></span></button>'
            . '</div>'
            . '<script>' . self::collapse_boot() . '</script>';
    }

    /**
     * Animated creatives: their CSS keys entrance animations on .ace-ad--anim.is-inview. This runs
     * straight after the ad, before paint: it only opts the ad in where motion is welcome and an
     * observer exists, so without it (or with reduced motion) the creative simply shows, still.
     */
    private static function anim_boot(): string {
        return "(function(w){var s=document.currentScript,a=s&&s.previousElementSibling;if(!a||!('IntersectionObserver' in w)||(w.matchMedia&&w.matchMedia('(prefers-reduced-motion: reduce)').matches))return;a.classList.add('ace-ad--anim');new IntersectionObserver(function(es,o){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('is-inview');o.unobserve(e.target)}})},{threshold:.2}).observe(a)})(window);";
    }

    /** Applies a remembered choice synchronously, right after the markup it changes. */
    private static function collapse_boot(): string {
        return "(function(w){var s=document.currentScript,e=s&&s.previousElementSibling;if(!e)return;try{if(localStorage.getItem('ace_ads_collapsed_'+e.getAttribute('data-ace-collapse'))==='1'){e.classList.add('is-collapsed');var b=e.querySelector('.ace-ad-collapsible__toggle');b.setAttribute('aria-expanded','false');b.setAttribute('aria-label',b.getAttribute('data-label-expand'))}}catch(x){}})(window);";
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

    public static function after_header( $html, $block ) {
        static $done = false;
        $slot = sanitize_key( (string) Ace_Ads_Manager_Settings::get( 'header_slot', '' ) );
        $html = self::skin_reveal( $html, $block );
        if ( $done || '' === $slot || is_admin() || 'header' !== ( $block['attrs']['slug'] ?? '' ) || '' === trim( (string) $html ) ) {
            return $html;
        }
        $done = true;
        return $html . self::slot( $slot );
    }

    /** A transparent band after the header, so the top of a page skin shows above the content. */
    public static function skin_reveal( $html, $block ) {
        static $done = false;
        if ( $done || 'header' !== ( $block['attrs']['slug'] ?? '' ) || '' === self::skin_html() || 'header' !== ( $block['attrs']['slug'] ?? '' ) || '' === trim( (string) $html ) ) {
            return $html;
        }
        $done = true;
        return $html . '<div class="ace-ads-skin-reveal" aria-hidden="true"></div>';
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
        return $classes;
    }

    public static function print_skin(): void {
        if ( '' !== self::skin_html() ) {
            $vars = '--ace-ads-skin-top:' . self::css_length( (string) Ace_Ads_Manager_Settings::get( 'skin_top', '' ), '0px' )
                . ';--ace-ads-skin-left:' . self::css_length( (string) Ace_Ads_Manager_Settings::get( 'skin_left', '' ), '0px' )
                . ';--ace-ads-skin-reveal:' . self::css_length( (string) Ace_Ads_Manager_Settings::get( 'skin_reveal', '' ), 'clamp(160px, 22vw, 400px)' );
            echo '<style id="ace-ads-skin-vars">body.ace-ads-has-skin{' . esc_html( $vars ) . '}</style>';
            echo '<div class="ace-ads-skin">' . self::$skin_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in Ace_Ads_Render::ad().
        }
    }

    public static function slot( string $slot ): string {
        return Ace_Ads_Render::slot( $slot );
    }

    /** The previewed ad's markup when it has a rule for $slot, else null. */
    public static function preview_slot( string $slot, array $block_context = [] ): ?string {
        if ( ! self::$preview || ( self::$preview_only && self::$preview_only !== $slot ) ) {
            return null;
        }
        foreach ( (array) get_post_meta( self::$preview, Ace_Ads_Manager::META_RULES, true ) as $i => $rule ) {
            if ( $slot === ( $rule['slot'] ?? '' ) ) {
                $context               = Ace_Ads_Render::context_for( $slot, $block_context );
                $context['rule_index'] = (int) $i;
                return Ace_Ads_Render::ad( self::$preview, $slot, $context );
            }
        }
        return null;
    }

    // ---------------------------------------------------------------- preview

    public static function preview_ad(): int {
        return self::$preview;
    }

    public static function sign( int $ad_id, int $expires ): string {
        return substr( hash_hmac( 'sha256', $ad_id . '|' . $expires, wp_salt( 'auth' ) . 'ace-ads-preview' ), 0, 32 );
    }

    public static function preview_url( int $ad_id, string $url = '', int $ttl = DAY_IN_SECONDS, string $market = '', string $slot = '' ): string {
        $expires = time() + max( 60, $ttl );
        $args    = [
            'ace_ads_preview' => $ad_id,
            'ace_ads_expires' => $expires,
            'ace_ads_sig'     => self::sign( $ad_id, $expires ),
        ];
        if ( in_array( $market, [ 'uk', 'row' ], true ) ) {
            $args['ace_ads_market'] = $market;
        }
        if ( '' !== sanitize_key( $slot ) ) {
            $args['ace_ads_slot'] = sanitize_key( $slot );
        }
        return add_query_arg( $args, $url ?: home_url( '/' ) );
    }

    public static function start_preview(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- signed link, verified below.
        if ( empty( $_GET['ace_ads_preview'] ) || ! is_scalar( $_GET['ace_ads_preview'] ) ) {
            return;
        }
        $ad_id   = absint( $_GET['ace_ads_preview'] );
        $expires = isset( $_GET['ace_ads_expires'] ) && is_scalar( $_GET['ace_ads_expires'] ) ? absint( $_GET['ace_ads_expires'] ) : 0;
        $sig     = isset( $_GET['ace_ads_sig'] ) && is_scalar( $_GET['ace_ads_sig'] ) ? sanitize_key( wp_unslash( $_GET['ace_ads_sig'] ) ) : '';
        $market  = isset( $_GET['ace_ads_market'] ) && is_scalar( $_GET['ace_ads_market'] ) ? sanitize_key( wp_unslash( $_GET['ace_ads_market'] ) ) : '';
        $only    = isset( $_GET['ace_ads_slot'] ) && is_scalar( $_GET['ace_ads_slot'] ) ? sanitize_key( wp_unslash( $_GET['ace_ads_slot'] ) ) : '';
        // phpcs:enable
        $signed = $expires >= time() && hash_equals( self::sign( $ad_id, $expires ), $sig );
        if ( ! $ad_id || Ace_Ads_Manager::POST_TYPE !== get_post_type( $ad_id ) || ! ( $signed || current_user_can( 'edit_post', $ad_id ) ) ) {
            return;
        }
        self::$preview        = $ad_id;
        self::$preview_only   = $only;
        self::$preview_market = in_array( $market, [ 'uk', 'row' ], true ) ? $market : '';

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
    }
}
