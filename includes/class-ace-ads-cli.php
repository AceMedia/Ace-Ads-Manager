<?php
/**
 * WP-CLI: migrate hand-pasted offer markup to Ad blocks.
 *
 *   wp ace-ads find --pattern=<text> [--regex] [--post-type=<type>] [--format=<format>]
 *       Read-only. Lists every post whose content contains the pattern, with match counts.
 *
 *   wp ace-ads replace --pattern=<text> (--with=<text> | --ad=<id> --slot=<slot>) [--regex] [--post-type=<type>] [--ids=<csv>] [--yes]
 *       Replaces each match with plain text, or with an Ad block referencing one ad.
 *       Dry run unless --yes. Runs under one Ace Revisions batch id when that plugin is active.
 *
 *   wp ace-ads preview-url <id> [--url=<page>] [--hours=<n>] [--market=<uk|row>] [--slot=<slug>]
 *       Signed link that shows one ad (draft or live) in its rule slots, uncached, unindexed and untracked.
 *   wp ace-ads live [<setup> --end=<date> [--start=<date>] [--exclude=<ids>] | --stop]
 *       Puts a saved setup live for every visitor between two dates, or takes it down.
 *
 * @package Ace_Ads_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Ace_Ads_CLI {

    private function matches( array $assoc ): array {
        global $wpdb;
        if ( empty( $assoc['pattern'] ) ) {
            WP_CLI::error( 'Pass --pattern=<text>.' );
        }
        $pattern   = (string) $assoc['pattern'];
        $regex     = ! empty( $assoc['regex'] );
        $post_type = $assoc['post-type'] ?? 'post';
        $where     = $wpdb->prepare( 'post_type = %s AND post_status NOT IN ("trash","auto-draft")', $post_type );
        if ( ! empty( $assoc['ids'] ) ) {
            $ids    = implode( ',', array_map( 'intval', explode( ',', $assoc['ids'] ) ) );
            $where .= " AND ID IN ({$ids})";
        }
        $where .= $regex
            ? $wpdb->prepare( ' AND post_content REGEXP %s', $pattern )
            : $wpdb->prepare( ' AND post_content LIKE %s', '%' . $wpdb->esc_like( $pattern ) . '%' );

        $rows = $wpdb->get_results( "SELECT ID, post_title, post_content, post_status FROM {$wpdb->posts} WHERE {$where} ORDER BY ID DESC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $out  = [];
        foreach ( $rows as $row ) {
            $count = $regex ? preg_match_all( '/' . str_replace( '/', '\/', $pattern ) . '/u', $row->post_content ) : substr_count( $row->post_content, $pattern );
            if ( $count ) {
                $out[] = [ 'ID' => (int) $row->ID, 'status' => $row->post_status, 'title' => $row->post_title, 'matches' => (int) $count, 'content' => $row->post_content ];
            }
        }
        return [ $out, $pattern, $regex ];
    }

    /**
     * List posts containing a pattern. Read-only.
     */
    public function find( array $args, array $assoc ): void {
        [ $rows ] = $this->matches( $assoc );
        WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, [ 'ID', 'status', 'title', 'matches' ] );
        WP_CLI::log( sprintf( '%d posts, %d matches.', count( $rows ), array_sum( array_column( $rows, 'matches' ) ) ) );
    }

    /**
     * Replace a pattern with text or an Ad block. Dry run unless --yes.
     */
    public function replace( array $args, array $assoc ): void {
        [ $rows, $pattern, $regex ] = $this->matches( $assoc );
        if ( isset( $assoc['ad'] ) ) {
            $ad_id = (int) $assoc['ad'];
            if ( Ace_Ads_Manager::POST_TYPE !== get_post_type( $ad_id ) ) {
                WP_CLI::error( "Ad {$ad_id} not found." );
            }
            $slot        = sanitize_key( $assoc['slot'] ?? 'in-content' );
            $replacement = sprintf( '<!-- wp:ace-ads/slot {"slot":"%s","adId":%d} /-->', $slot, $ad_id );
        } elseif ( isset( $assoc['with'] ) ) {
            $replacement = (string) $assoc['with'];
        } else {
            WP_CLI::error( 'Pass --with=<text> or --ad=<id>.' );
        }
        $apply = ! empty( $assoc['yes'] );
        if ( $apply && class_exists( 'Ace_Revisions' ) ) {
            Ace_Revisions::set_batch( 'ads_replace_' . gmdate( 'Ymd_His' ) );
        }
        $touched = 0;
        foreach ( $rows as $row ) {
            $new = $regex
                ? preg_replace( '/' . str_replace( '/', '\/', $pattern ) . '/u', $replacement, $row['content'] )
                : str_replace( $pattern, $replacement, $row['content'] );
            if ( $new === $row['content'] ) {
                continue;
            }
            WP_CLI::log( sprintf( '%s #%d "%s" (%d matches)', $apply ? 'Updating' : 'Would update', $row['ID'], $row['title'], $row['matches'] ) );
            if ( $apply ) {
                $result = wp_update_post( [ 'ID' => $row['ID'], 'post_content' => $new ], true );
                if ( is_wp_error( $result ) ) {
                    WP_CLI::warning( "#{$row['ID']}: " . $result->get_error_message() );
                    continue;
                }
            }
            $touched++;
        }
        WP_CLI::success( sprintf( '%s %d posts.', $apply ? 'Updated' : 'Would update', $touched ) . ( $apply ? '' : ' Re-run with --yes to apply.' ) );
    }

    /**
     * Print a signed preview link for one ad.
     *
     * @subcommand preview-url
     */
    public function preview_url( array $args, array $assoc ): void {
        $id = (int) ( $args[0] ?? 0 );
        if ( ! $id || Ace_Ads_Manager::POST_TYPE !== get_post_type( $id ) ) {
            WP_CLI::error( 'Pass an ad id.' );
        }
        $hours = max( 1, min( 24 * 30, (int) ( $assoc['hours'] ?? 24 ) ) );
        WP_CLI::line( Ace_Ads_Creative::preview_url( $id, (string) ( $assoc['url'] ?? '' ), $hours * HOUR_IN_SECONDS, (string) ( $assoc['market'] ?? '' ), (string) ( $assoc['slot'] ?? '' ) ) );
    }

    /**
     * Put a saved setup live for every visitor between two dates (site time), take it down, or
     * show what is live. Going live publishes the setup's draft ads.
     *
     * ## OPTIONS
     *
     * [<setup>]
     * : Setup id to put live.
     *
     * [--end=<date>]
     * : Last minute it shows, e.g. 2027-01-01T23:59.
     *
     * [--start=<date>]
     * : First minute it shows. Now when omitted.
     *
     * [--exclude=<ids>]
     * : Comma separated post or page IDs that never show it.
     *
     * [--stop]
     * : Take the live setup down now.
     */
    public function live( array $args, array $assoc ): void {
        if ( isset( $assoc['stop'] ) ) {
            Ace_Ads_Live::stop();
            WP_CLI::success( 'Nothing is live.' );
            return;
        }
        if ( isset( $args[0] ) ) {
            $done = Ace_Ads_Live::go( sanitize_key( $args[0] ), (string) ( $assoc['start'] ?? '' ), (string) ( $assoc['end'] ?? '' ), explode( ',', (string) ( $assoc['exclude'] ?? '' ) ) );
            if ( is_wp_error( $done ) ) {
                WP_CLI::error( $done );
            }
        }
        $config = Ace_Ads_Live::config();
        WP_CLI::line( $config ? (string) wp_json_encode( $config + [ 'showing' => null !== Ace_Ads_Live::setup() ] ) : 'Nothing is live.' );
    }
}
