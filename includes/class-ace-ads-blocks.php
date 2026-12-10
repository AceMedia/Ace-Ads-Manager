<?php
/**
 * Ad-building blocks (responsible gambling mark, terms), block patterns for
 * the ace_ad post type and the Creative CSS preview in the editor canvas.
 *
 * @package Ace_Ads_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Ace_Ads_Blocks {

    const PATTERN_CATEGORY = 'ace-ads';

    public function __construct() {
        add_action( 'init', [ $this, 'register_blocks' ] );
        add_action( 'init', [ $this, 'register_patterns' ] );
        add_action( 'enqueue_block_editor_assets', [ $this, 'editor_config' ] );
        add_filter( 'block_editor_settings_all', [ $this, 'canvas_css' ], 10, 2 );
    }

    public function register_blocks(): void {
        foreach ( [ 'rg-mark', 'terms' ] as $name ) {
            $dir = ACE_ADS_PATH . 'build/blocks/' . $name;
            if ( file_exists( $dir . '/block.json' ) ) {
                register_block_type( $dir );
            }
        }
    }

    /**
     * Mark images for the editor preview of ace-ads/rg-mark.
     */
    public function editor_config(): void {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }
        $data = [
            'settings_url' => current_user_can( 'manage_options' ) ? admin_url( 'options-general.php?page=ace-ads-manager' ) : '',
        ];
        foreach ( [ 'row', 'uk' ] as $key ) {
            $id  = (int) Ace_Ads_Manager_Settings::get( 'rg_' . $key . '_image', 0 );
            $src = $id > 0 ? wp_get_attachment_image_src( $id, 'full' ) : false;
            $data[ $key ] = $src ? [
                'url'    => esc_url_raw( $src[0] ),
                'width'  => (int) $src[1],
                'height' => (int) $src[2],
                'alt'    => sanitize_text_field( (string) Ace_Ads_Manager_Settings::get( 'rg_' . $key . '_alt', '' ) ),
            ] : null;
        }
        wp_add_inline_script( 'ace-ads-rg-mark-editor-script', 'window.ace_ads_rg=' . wp_json_encode( $data ) . ';', 'before' );
    }

    /**
     * Print the ad's own Creative CSS into the editor canvas so its blocks lay out as on the site.
     *
     * @param array                   $settings Editor settings.
     * @param WP_Block_Editor_Context $context  Editor context.
     */
    public function canvas_css( array $settings, $context ): array {
        $post = $context->post ?? null;
        if ( ! $post instanceof WP_Post || Ace_Ads_Manager::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
            return $settings;
        }
        $css = Ace_Ads_Creative::sanitise_css( (string) get_post_meta( $post->ID, Ace_Ads_Manager::META_CSS, true ) );
        if ( '' !== $css ) {
            $settings['styles']   = $settings['styles'] ?? [];
            $settings['styles'][] = [ 'css' => $css, '__unstableType' => 'theme', 'isGlobalStyles' => false ];
        }
        return $settings;
    }

    public function register_patterns(): void {
        if ( ! function_exists( 'register_block_pattern' ) ) {
            return;
        }
        register_block_pattern_category( self::PATTERN_CATEGORY, [ 'label' => __( 'Ads', 'ace-ads-manager' ) ] );

        $legal = '<!-- wp:group {"className":"ace-ad-legal","layout":{"type":"default"}} -->'
            . '<div class="wp-block-group ace-ad-legal">'
            . '<!-- wp:ace-ads/rg-mark /-->'
            . '<!-- wp:ace-ads/terms -->'
            . '<p class="wp-block-ace-ads-terms ace-ads-terms">' . esc_html__( '18+ New customers only. Terms apply.', 'ace-ads-manager' ) . '</p>'
            . '<!-- /wp:ace-ads/terms -->'
            . '</div><!-- /wp:group -->';

        register_block_pattern( 'ace-ads/legal-footer', [
            'title'       => __( 'Legal footer', 'ace-ads-manager' ),
            'description' => __( 'Responsible gambling mark with the ad terms.', 'ace-ads-manager' ),
            'categories'  => [ self::PATTERN_CATEGORY ],
            'postTypes'   => [ Ace_Ads_Manager::POST_TYPE ],
            'content'     => $legal,
        ] );

        $layered = '<!-- wp:group {"className":"ace-ad-creative-name","layout":{"type":"default"}} -->'
            . '<div class="wp-block-group ace-ad-creative-name">'
            . '<!-- wp:group {"className":"ace-ad-frame","layout":{"type":"default"}} -->'
            . '<div class="wp-block-group ace-ad-frame">'
            . '<!-- wp:image {"className":"ace-ad-art"} -->'
            . '<figure class="wp-block-image ace-ad-art"><img alt=""/></figure>'
            . '<!-- /wp:image -->'
            . '<!-- wp:paragraph {"className":"ace-ad-headline"} -->'
            . '<p class="ace-ad-headline">' . esc_html__( 'Your headline offer', 'ace-ads-manager' ) . '</p>'
            . '<!-- /wp:paragraph -->'
            . $legal
            . '</div><!-- /wp:group -->'
            . '</div><!-- /wp:group -->';

        register_block_pattern( 'ace-ads/layered-creative', [
            'title'       => __( 'Layered creative (skeleton)', 'ace-ads-manager' ),
            'description' => __( 'Outer group to scope Creative CSS (rename ace-ad-creative-name), a frame, art, headline and the legal footer.', 'ace-ads-manager' ),
            'categories'  => [ self::PATTERN_CATEGORY ],
            'postTypes'   => [ Ace_Ads_Manager::POST_TYPE ],
            'content'     => $layered,
        ] );
    }
}
