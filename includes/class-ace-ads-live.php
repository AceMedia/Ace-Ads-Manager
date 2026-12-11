<?php
/**
 * Puts a saved setup live for every visitor between two dates: its ads, lights, snow and page
 * background together, exactly as previewed. One setup at a time. At the end date it all comes
 * down together and the ads this class published go back to draft.
 *
 * @package Ace_Ads_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Ace_Ads_Live {

    /** [ 'id' => setup id, 'start' => 'Y-m-dTH:i'|'', 'end' => 'Y-m-dTH:i', 'exclude' => [ post ids ], 'published' => [ ad ids ], 'shown' => bool (pages refreshed since it started) ]. */
    const OPTION     = 'ace_ads_live_setup';
    const START_HOOK = 'ace_ads_live_start';
    const END_HOOK   = 'ace_ads_live_end';

    public static function register(): void {
        // The events make it prompt; init makes it certain, since a single event can be lost when
        // two processes save the cron list at once. Any uncached request catches up.
        add_action( self::START_HOOK, [ __CLASS__, 'sync' ] );
        add_action( self::END_HOOK, [ __CLASS__, 'sync' ] );
        add_action( 'init', [ __CLASS__, 'sync' ], 99 );
        // Cached blocks can hold an ad (above load more sits inside a post list), so their key
        // follows what is live: a change of setup or window never replays the old copy.
        add_filter( 'aceredis_block_cache_vary', static function ( $vary ) {
            $setup = self::setup();
            if ( $setup ) {
                $vary[] = 'ace-ads-live:' . md5( (string) wp_json_encode( $setup ) ) . ':' . Ace_Ads_Manager::version();
            }
            return $vary;
        } );
    }

    /** The stored choice, live now or not, or null. */
    public static function config(): ?array {
        $config = get_option( self::OPTION );
        if ( ! is_array( $config ) || empty( $config['id'] ) || empty( $config['end'] ) ) {
            return null;
        }
        return array_merge( [ 'start' => '', 'exclude' => [], 'published' => [], 'shown' => true ], $config );
    }

    /** The setup visitors see right now, or null outside its dates. */
    public static function setup(): ?array {
        $config = self::config();
        if ( ! $config || time() > self::stamp( $config['end'] ) || ( $config['start'] && time() < self::stamp( $config['start'] ) ) ) {
            return null;
        }
        $setup = Ace_Ads_Creative::saved_setups()[ $config['id'] ] ?? null;
        if ( $setup ) {
            $setup['market'] = ''; // Always by visitor: a forced market is for previews.
        }
        return $setup;
    }

    /** The setup for this request: emptied on excluded posts and pages. */
    public static function for_request(): ?array {
        $setup = self::setup();
        if ( ! $setup || is_feed() || is_robots() || is_embed() ) {
            return null;
        }
        if ( is_singular() && in_array( (int) get_queried_object_id(), array_map( 'intval', (array) self::config()['exclude'] ), true ) ) {
            $setup['slots']   = array_fill_keys( array_keys( $setup['slots'] ), 0 );
            $setup['page_bg'] = 0;
            foreach ( [ 'lights', 'snow', 'settle', 'frost' ] as $key ) {
                $setup[ $key ] = false;
            }
        }
        return $setup;
    }

    /** A site-time 'Y-m-dTH:i' as a timestamp. */
    private static function stamp( string $date ): int {
        return (int) get_gmt_from_date( str_replace( 'T', ' ', $date ) . ':00', 'U' );
    }

    public static function clean_date( string $date ): string {
        $date = str_replace( ' ', 'T', trim( $date ) );
        $made = DateTime::createFromFormat( 'Y-m-d\TH:i', $date, wp_timezone() );
        return $made && $made->format( 'Y-m-d\TH:i' ) === $date ? $date : '';
    }

    /** Every ad a setup shows, with the ads those collapse to. */
    private static function ads_of( array $setup ): array {
        $ids = array_filter( array_map( 'intval', $setup['slots'] ) );
        foreach ( $ids as $id ) {
            $ids[] = (int) get_post_meta( $id, Ace_Ads_Manager::META_COLLAPSE, true );
        }
        return array_values( array_unique( array_filter( $ids, static fn( $id ) => $id && Ace_Ads_Manager::POST_TYPE === get_post_type( $id ) ) ) );
    }

    /**
     * Put a setup live. Publishes its draft ads and gives all of its ads the same dates.
     *
     * @return true|WP_Error
     */
    public static function go( string $id, string $start, string $end, array $exclude = [] ) {
        $setup = Ace_Ads_Creative::saved_setups()[ $id ] ?? null;
        if ( ! $setup ) {
            return new WP_Error( 'ace_ads_live_setup', __( 'That setup no longer exists.', 'ace-ads-manager' ) );
        }
        $from = '' === trim( $start ) ? '' : self::clean_date( $start );
        $to   = self::clean_date( $end );
        if ( '' === $to || ( '' !== trim( $start ) && '' === $from ) || self::stamp( $to ) <= time() || ( $from && self::stamp( $from ) >= self::stamp( $to ) ) ) {
            return new WP_Error( 'ace_ads_live_dates', __( 'Give an end date in the future, after the start.', 'ace-ads-manager' ) );
        }
        $was       = self::config();
        $ads       = self::ads_of( $setup );
        $published = $was ? array_map( 'intval', $was['published'] ) : [];
        self::unpublish( array_diff( $published, $ads ) ); // The last setup's ads, where this one does not use them.
        $published = array_values( array_intersect( $published, $ads ) );
        foreach ( $ads as $ad_id ) {
            update_post_meta( $ad_id, Ace_Ads_Manager::META_START, $from );
            update_post_meta( $ad_id, Ace_Ads_Manager::META_END, $to );
            if ( 'publish' !== get_post_status( $ad_id ) ) {
                wp_publish_post( $ad_id ); // Status only: saving the content again would filter the creative.
                $published[] = $ad_id;
            }
        }
        update_option( self::OPTION, [
            'id'        => $setup['id'],
            'start'     => $from,
            'end'       => $to,
            'exclude'   => array_values( array_unique( array_filter( array_map( 'absint', $exclude ) ) ) ),
            'published' => array_values( array_unique( $published ) ),
            'shown'     => ! $from || self::stamp( $from ) <= time(),
        ] );
        wp_clear_scheduled_hook( self::START_HOOK );
        wp_clear_scheduled_hook( self::END_HOOK );
        if ( $from && self::stamp( $from ) > time() ) {
            wp_schedule_single_event( self::stamp( $from ) + 1, self::START_HOOK );
        }
        wp_schedule_single_event( self::stamp( $to ) + 1, self::END_HOOK );
        self::refresh();
        return true;
    }

    /** Take the live setup down now. */
    public static function stop(): void {
        $config = self::config();
        wp_clear_scheduled_hook( self::START_HOOK );
        wp_clear_scheduled_hook( self::END_HOOK );
        if ( ! $config || ! delete_option( self::OPTION ) ) {
            return; // Nothing live, or another request got here first.
        }
        self::unpublish( array_map( 'intval', $config['published'] ) );
        self::refresh();
    }

    /** Catch up with the dates: take an ended setup down, refresh pages when one has started. */
    public static function sync(): void {
        $config = self::config();
        if ( ! $config ) {
            return;
        }
        if ( time() > self::stamp( $config['end'] ) ) {
            self::stop();
        } elseif ( ! $config['shown'] && time() >= self::stamp( $config['start'] ) ) {
            $config['shown'] = true;
            if ( update_option( self::OPTION, $config ) ) {
                self::refresh();
            }
        }
    }

    private static function unpublish( array $ids ): void {
        global $wpdb;
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( ! $post || Ace_Ads_Manager::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
                continue;
            }
            // Status only, as above: this runs from cron, where a full save would filter the creative.
            $wpdb->update( $wpdb->posts, [ 'post_status' => 'draft' ], [ 'ID' => $id ] );
            clean_post_cache( $id );
            wp_transition_post_status( 'draft', 'publish', get_post( $id ) );
        }
    }

    /**
     * What visitors see has changed: retire cached ads, clear the busiest cached pages so they
     * change at once, and mark the rest stale. With Ace Redis Cache a stale page is refreshed in
     * the background when next visited, so the site is never rebuilt all at once. Other page
     * caches can listen to ace_ads_live_changed.
     */
    public static function refresh(): void {
        Ace_Ads_Manager::instance()->bump_version();
        $cache = class_exists( 'AceRedisCacheBootstrap' ) ? AceRedisCacheBootstrap::getInstance()->get_plugin() : null;
        if ( $cache && is_callable( [ $cache, 'soft_purge_page_cache' ] ) ) {
            $cache->soft_purge_page_cache( true );
        }
        if ( $cache && is_callable( [ $cache, 'purge_url' ] ) ) {
            foreach ( self::busy_urls() as $url ) {
                $cache->purge_url( $url );
            }
        }
        do_action( 'ace_ads_live_changed', self::setup() );
    }

    /** The home page, the biggest categories and the latest posts: what most visitors open. */
    private static function busy_urls(): array {
        $urls = [ home_url( '/' ) ];
        if ( get_option( 'page_for_posts' ) ) {
            $urls[] = get_permalink( (int) get_option( 'page_for_posts' ) );
        }
        $terms = get_terms( [ 'taxonomy' => 'category', 'orderby' => 'count', 'order' => 'DESC', 'number' => 30 ] );
        foreach ( is_array( $terms ) ? $terms : [] as $term ) {
            $urls[] = get_term_link( $term );
        }
        foreach ( get_posts( [ 'numberposts' => 60, 'fields' => 'ids' ] ) as $post_id ) {
            $urls[] = get_permalink( $post_id );
        }
        /** Page addresses cleared at once when a setup goes up or comes down. */
        return array_unique( array_filter( (array) apply_filters( 'ace_ads_live_refresh_urls', $urls ), 'is_string' ) );
    }
}
