<?php
/**
 * Responsible gambling mark render. $attributes, $content, $block are provided by core.
 *
 * Markup per docs/issues/247/CONTRACTS.md: on "auto" both images print with
 * market classes and market.js/CSS shows the right one.
 *
 * @package Ace_Ads_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$ace_rg_market = in_array( $attributes['market'] ?? 'auto', [ 'auto', 'uk', 'row' ], true ) ? $attributes['market'] : 'auto';
$ace_rg_align  = in_array( $attributes['align'] ?? 'left', [ 'left', 'center', 'right' ], true ) ? $attributes['align'] : 'left';

$ace_rg_images = [];
foreach ( [ 'row', 'uk' ] as $ace_rg_key ) {
    if ( 'auto' !== $ace_rg_market && $ace_rg_key !== $ace_rg_market ) {
        continue;
    }
    $ace_rg_id = (int) Ace_Ads_Manager_Settings::get( 'rg_' . $ace_rg_key . '_image', 0 );
    if ( $ace_rg_id <= 0 ) {
        continue;
    }
    $ace_rg_img = wp_get_attachment_image(
        $ace_rg_id,
        'full',
        false,
        [
            'alt'      => (string) Ace_Ads_Manager_Settings::get( 'rg_' . $ace_rg_key . '_alt', '' ),
            'class'    => 'auto' === $ace_rg_market ? 'ace-ad-market--' . $ace_rg_key : '',
            'loading'  => 'eager',
            'decoding' => 'async',
        ]
    );
    if ( $ace_rg_img ) {
        $ace_rg_images[] = $ace_rg_img;
    }
}

if ( ! $ace_rg_images ) {
    return;
}

$ace_rg_wrapper = get_block_wrapper_attributes( [ 'class' => 'ace-ads-rg ace-ads-rg--' . $ace_rg_align ] );
echo '<div ' . $ace_rg_wrapper . '>' . implode( '', $ace_rg_images ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-built attributes and wp_get_attachment_image output.
