<?php
/**
 * Settings store for Ace Ads Manager.
 *
 * One option (ace_ads_options), one schema, one sanitiser. The settings page
 * renders from the same schema: tabs → sections (fieldsets) → fields.
 *
 * @package Ace_Ads_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Ace_Ads_Manager_Settings {

    /** @var array|null Per-request cache of the merged options; cleared on update(). */
    private static $cache = null;

    const OPTION = 'ace_ads_options';

    /**
     * Field schema keyed by option key.
     * type: checkbox | text | textarea | number | post_types | taxonomies | select
     * tab / section place the field on the settings page.
     */
    public static function fields(): array {
        $fields = [
            'slots' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "textarea",
                'label' => "Named slots",
                'help' => "One slot per line as slug|Label. The Ad block and placement rules pick from this list.",
                'default' => "top|Top\nin-content|In content\nsidebar|Sidebar\nbottom|Bottom",
                'rows' => 5,
            ],
            'header_slot' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Slot placed after the site header",
                'help' => "A slug from the list above, shown full width directly below the header template part on every page. Empty turns it off.",
                'default' => "",
            ],
            'skin_slot' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Page skin slot",
                'help' => "A slug from the list above, shown as a fixed background behind the whole page (visible wherever the theme leaves the page background clear). Empty turns it off.",
                'default' => "",
            ],
            'header_slot_after' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Place the header slot after this block",
                'help' => "A block name such as bet-api/bet-ticker. On templates that contain it, the header slot (and a skin's reveal band) go straight after it instead of straight after the header. Empty: after the header.",
                'default' => "",
            ],
            'header_slot_under' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "On posts and pages, run the header slot up behind",
                'help' => "A CSS selector for a strip that sits above the header slot on single posts and pages, such as the breadcrumbs. The ad's background runs up behind it, and the ad pads its content and buttons by the strip's height (the --ace-ads-inset-top custom property). Empty turns it off.",
                'default' => "",
            ],
            'header_slot_push' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Move this below the run-behind header slot",
                'help' => "Optional, with the option above: a CSS selector for a picture the ad would otherwise cover, such as a post's blurred featured image header. It is moved down to start at the bottom of the ad, without changing the page flow. Empty leaves it.",
                'default' => "",
            ],
            'header_slot_mode' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "select",
                'label' => "Header slot width",
                'options' => [ 'full' => 'Full width under the header', 'column' => 'Top of the main column (beside the sidebar)' ],
                'help' => "Main column: on layouts with a sidebar column the ad sits above the main content and the sidebar starts level with it; elsewhere it stays full width.",
                'default' => "full",
            ],
            'load_more_slot' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Slot above load more",
                'help' => "A slug from the list above, shown once per page just above a post list's pagination. When the Load More plugin is active that is its View more button, and on single posts its Read next block at the end of the article (before the next post loads); otherwise it is the ordinary page numbers. Empty turns it off.",
                'default' => "",
            ],
            'strip_slot' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Strip slot (fixed under the header)",
                'help' => "A slug from the list above, shown as a decorative strip fixed just below the header (uses the skin offsets). No link, no clicks. Empty turns it off.",
                'default' => "",
            ],
            'skin_top' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Page skin: top offset",
                'help' => "CSS length the skin starts below, usually the fixed header height, e.g. var(--header-height, 60px).",
                'default' => "",
            ],
            'skin_left' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Page skin: left offset",
                'help' => "CSS length for a fixed left navigation, e.g. var(--left-nav-width, 0px).",
                'default' => "",
            ],
            'skin_reveal' => [
                'tab' => "slots",
                'section' => "slots-list",
                'type' => "text",
                'label' => "Page skin: reveal height",
                'help' => "Transparent band after the header where the top of the skin shows. A creative can set --ace-ads-skin-reveal itself. Default clamp(160px, 22vw, 400px).",
                'default' => "",
            ],
            'deco_lights' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "checkbox",
                'label' => "Fairy lights fixed under the header",
                'help' => "A seasonal strip across the top of every page, under the header. Decorative: no link, no clicks.",
                'default' => 0,
            ],
            'deco_lights_image' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "number",
                'label' => "Lights image (attachment ID)",
                'help' => "A wide transparent strip that repeats across the page.",
                'default' => 0,
                'min' => 0,
                'max' => 999999999,
            ],
            'deco_lights_height' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "text",
                'label' => "Lights height",
                'help' => "CSS length. Smaller is crisper and fits more bulbs across the page. Default clamp(12px, 1.1vw, 18px).",
                'default' => "clamp(12px, 1.1vw, 18px)",
            ],
            'deco_snow' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "checkbox",
                'label' => "Falling snow behind the page",
                'help' => "Light snow over the page background (and any skin), behind the content. Visitors can switch it off from the button on the top ad; it stays still for anyone who prefers reduced motion.",
                'default' => 0,
            ],
            'deco_frost' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "checkbox",
                'label' => "Frosted content over a page background or skin",
                'help' => "The picture shows across the whole page and the content sits on see-through, blurred panels (cards, sidebar items, footer). Off: the content keeps the page colour and the picture shows around it.",
                'default' => 0,
            ],
            'deco_snow_settle' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "checkbox",
                'label' => "Snow settles along the bottom of top ads",
                'help' => "Flakes falling in the header and skin ads gather into a small drift that slowly melts.",
                'default' => 0,
            ],
            'deco_snow_amount' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "select",
                'label' => "Snow amount",
                'help' => "How many flakes fall. A setup can choose its own.",
                'default' => "medium",
                'options' => [ 'light' => "Light", 'medium' => "Medium", 'heavy' => "Heavy" ],
            ],
            'deco_page_bg' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "number",
                'label' => "Page background (attachment ID)",
                'help' => "A seasonal picture behind the whole site, shown around the content (header band and side gutters). 0 for none. A skin ad replaces it while it shows.",
                'default' => 0,
                'min' => 0,
                'max' => 999999999,
            ],
            'deco_page_bg_on' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "text",
                'label' => "Page background shows on",
                'help' => "Comma separated: home (front page and posts page), archive (categories, tags, search and the rest), single (posts and pages). The frosted content follows the background. Setups can choose their own.",
                'default' => "home,archive,single",
            ],
            'deco_page_bg_position' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "text",
                'label' => "Page background position",
                'help' => "CSS background-position, e.g. 25% 40% or center top. Default 25% 40%.",
                'default' => "25% 40%",
            ],
            'deco_page_bg_fixed' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "checkbox",
                'label' => "Page background stays put while scrolling",
                'help' => "Untick to let it scroll away with the page.",
                'default' => 1,
            ],
            'deco_page_bg_choices' => [
                'tab' => "slots",
                'section' => "slots-deco",
                'type' => "text",
                'label' => "Page backgrounds offered in setups",
                'help' => "Comma-separated attachment IDs for the Ad setups panel. Empty offers images titled \"Xmas takeover 247: …\" with bg or background in the title.",
                'default' => "",
            ],
            'rg_row_image' => [
                'tab' => "slots",
                'section' => "slots-rg",
                'type' => "number",
                'label' => "Responsible gambling mark: default (attachment ID)",
                'help' => "Shown by the Responsible gambling block to everyone outside the UK, and to everyone when the market is unknown (e.g. GAMBLINGCARE.ie).",
                'default' => 0,
                'min' => 0,
                'max' => 999999999,
            ],
            'rg_row_alt' => [
                'tab' => "slots",
                'section' => "slots-rg",
                'type' => "text",
                'label' => "Default mark: alt text",
                'default' => "18+ GAMBLINGCARE.ie",
            ],
            'rg_uk_image' => [
                'tab' => "slots",
                'section' => "slots-rg",
                'type' => "number",
                'label' => "Responsible gambling mark: UK (attachment ID)",
                'help' => "Shown instead to visitors in the UK (e.g. 18+ GambleAware).",
                'default' => 0,
                'min' => 0,
                'max' => 999999999,
            ],
            'rg_uk_alt' => [
                'tab' => "slots",
                'section' => "slots-rg",
                'type' => "text",
                'label' => "UK mark: alt text",
                'default' => "18+ GambleAware",
            ],
            'in_content_post_types' => [
                'tab' => "slots",
                'section' => "slots-incontent",
                'type' => "post_types",
                'label' => "Inject the in-content slot on these post types",
                'help' => "Singular views only. Leave empty to disable automatic injection.",
            ],
            'in_content_paragraphs' => [
                'tab' => "slots",
                'section' => "slots-incontent",
                'type' => "number",
                'label' => "Default position (after N paragraphs)",
                'help' => "A rule can override this per ad.",
                'default' => 3,
                'min' => 1,
                'max' => 50,
            ],
            'in_content_min_paragraphs' => [
                'tab' => "slots",
                'section' => "slots-incontent",
                'type' => "number",
                'label' => "Minimum paragraphs before injecting",
                'help' => "Shorter posts get no automatic in-content ad.",
                'default' => 4,
                'min' => 1,
                'max' => 100,
            ],
            'wrapper_class' => [
                'tab' => "rendering",
                'section' => "rendering-markup",
                'type' => "text",
                'label' => "Extra wrapper class",
                'help' => "Added to every rendered ad.",
                'default' => "",
            ],
            'cta_label' => [
                'tab' => "rendering",
                'section' => "rendering-markup",
                'type' => "text",
                'label' => "Default call to action label",
                'help' => "Used when an ad has no label of its own.",
                'default' => "Claim offer",
            ],
            'nofollow' => [
                'tab' => "rendering",
                'section' => "rendering-links",
                'type' => "checkbox",
                'label' => "Add rel=\"nofollow sponsored\" to ad links",
                'help' => "Recommended for paid placements. Individual ads can opt out.",
                'default' => 1,
            ],
            'new_tab' => [
                'tab' => "rendering",
                'section' => "rendering-links",
                'type' => "checkbox",
                'label' => "Open ad links in a new tab",
                'default' => 1,
            ],
            'track_impressions' => [
                'tab' => "tracking",
                'section' => "tracking-events",
                'type' => "checkbox",
                'label' => "Record impressions and viewable impressions",
                'default' => 1,
            ],
            'track_clicks' => [
                'tab' => "tracking",
                'section' => "tracking-events",
                'type' => "checkbox",
                'label' => "Record clicks",
                'help' => "Also fires the ace_ads_click action for site-level attribution.",
                'default' => 1,
            ],
            'link_params' => [
                'tab' => "tracking",
                'section' => "tracking-links",
                'type' => "text",
                'label' => "Add to ad links",
                'help' => "Query parameters added to every link in an ad that goes to one of the sites below, e.g. rfr=5301014 for a referrer code or utm_source=news&utm_medium=display. A parameter the link already has is left as it is.",
                'default' => "",
            ],
            'link_params_hosts' => [
                'tab' => "tracking",
                'section' => "tracking-links",
                'type' => "text",
                'label' => "Only for links to",
                'help' => "Comma separated domains; their subdomains count too (paddypower.com covers promos.paddypower.com). Empty: every outside link.",
                'default' => "",
            ],
            'ga_events' => [
                'tab' => "tracking",
                'section' => "tracking-links",
                'type' => "checkbox",
                'label' => "Send events to Google",
                'help' => "Ad clicks and visitor choices (banner made smaller or bigger, snow off or on) also go to the page's Google tag (gtag) and dataLayer as ad_click, ad_collapse, ad_expand, ad_snow_off and ad_snow_on, under the site's own consent settings.",
                'default' => 1,
            ],
            'track_logged_in' => [
                'tab' => "tracking",
                'section' => "tracking-events",
                'type' => "checkbox",
                'label' => "Record events from logged-in users",
                'help' => "Off keeps editors previewing pages out of the numbers.",
                'default' => 0,
            ],
            'retention_days' => [
                'tab' => "tracking",
                'section' => "tracking-retention",
                'type' => "number",
                'label' => "Keep raw events for (days)",
                'help' => "Older rows are pruned nightly. Daily totals are kept indefinitely.",
                'default' => 90,
                'min' => 7,
                'max' => 730,
            ],
        ];

        /**
         * Lets a site (via a must-use plugin) add or adjust settings fields.
         *
         * @param array $fields Schema keyed by option key.
         */
        return apply_filters( 'ace_ads_settings_fields', $fields );
    }

    /**
     * Tabs: id, label, dashicon, help (guide panel text), sections; custom => true
     * renders through the ace_ads_settings_tab_content action instead of fields.
     */
    public static function tabs(): array {
        $tabs = [[
            'id' => "overview",
            'label' => "Placements",
            'icon' => "visibility",
            'custom' => true,
            'help' => "Every placement rule across every ad, and a preview of what resolves for a given post type or term. Filter by ad to see everywhere it appears. Ads themselves are edited under the Ads menu.",
            'sections' => [],
        ], [
            'id' => "analytics",
            'label' => "Analytics",
            'icon' => "chart-bar",
            'custom' => true,
            'help' => "Impressions are counted when an ad is rendered in the browser, viewable when at least half of it has been on screen for a second (the IAB standard), and clicks when a reader follows the link. Break down by ad, slot, page, day and device. Bots and repeat impressions within a page view are filtered.",
            'sections' => [],
        ], [
            'id' => "slots",
            'label' => "Slots",
            'icon' => "layout",
            'help' => "A slot is a named position: top, in-content, sidebar, bottom, or anything you add. The Ad block picks a slot; placement rules on each ad decide which ad fills it. The in-content slot can also be injected automatically after a number of paragraphs.",
            'sections' => [[
                'id' => "slots-list",
                'title' => "Named slots",
                'icon' => "layout",
                'description' => "",
            ], [
                'id' => "slots-incontent",
                'title' => "In-content injection",
                'icon' => "editor-paragraph",
                'description' => "Automatic injection is skipped on posts that already contain an Ad block.",
            ], [
                'id' => "slots-deco",
                'title' => "Seasonal decorations",
                'icon' => "star-filled",
                'description' => "Site-wide theming that sits with the ads: a page background, fairy lights under the header and falling snow. Ad setups can choose each for a preview.",
            ], [
                'id' => "slots-rg",
                'title' => "Responsible gambling marks",
                'icon' => "shield",
                'description' => "Images for the Responsible gambling block. Visitors in the UK see the UK mark, everyone else the default.",
            ]],
        ], [
            'id' => "rendering",
            'label' => "Rendering",
            'icon' => "art",
            'help' => "Ads render as real HTML - headline, copy, offer code and a link - not an image or a third-party embed. That makes them indexable content and keeps them out of ad blockers. Style them from the theme with the .ace-ad classes and custom properties.",
            'sections' => [[
                'id' => "rendering-markup",
                'title' => "Markup",
                'icon' => "editor-code",
                'description' => "",
            ], [
                'id' => "rendering-links",
                'title' => "Links",
                'icon' => "admin-links",
                'description' => "",
            ]],
        ], [
            'id' => "tracking",
            'label' => "Tracking",
            'icon' => "chart-line",
            'help' => "Tracking is a small beacon sent from the browser, so it works behind full-page caching. No personal data is stored: the visitor key is a salted hash of IP and user agent that rotates daily and only exists to de-duplicate impressions. Every event also fires a PHP action so a site can forward it to its own analytics.",
            'sections' => [[
                'id' => "tracking-events",
                'title' => "Events",
                'icon' => "chart-line",
                'description' => "",
            ], [
                'id' => "tracking-links",
                'title' => "Links and Google",
                'icon' => "admin-links",
                'description' => "",
            ], [
                'id' => "tracking-retention",
                'title' => "Retention",
                'icon' => "clock",
                'description' => "",
            ]],
        ]];
        return apply_filters( 'ace_ads_settings_tabs', $tabs );
    }

    public static function defaults(): array {
        $defaults = [];
        foreach ( self::fields() as $key => $field ) {
            $defaults[ $key ] = $field['default'] ?? ( in_array( $field['type'], [ 'post_types', 'taxonomies' ], true ) ? [] : '' );
        }
        return $defaults;
    }

    public static function all(): array {
        if ( null === self::$cache ) {
            $stored      = get_option( self::OPTION, [] );
            self::$cache = wp_parse_args( is_array( $stored ) ? $stored : [], self::defaults() );
        }
        return self::$cache;
    }

    public static function get( string $key, $fallback = null ) {
        $all   = self::all();
        $value = array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
        return apply_filters( 'ace_ads_setting', $value, $key );
    }

    /**
     * Newline-separated textarea setting as a clean list.
     */
    public static function get_list( string $key ): array {
        $raw   = (string) self::get( $key, '' );
        $lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $raw ) ) );
        return array_values( array_unique( $lines ) );
    }

    /**
     * Change some settings from code without touching the rest (update() treats a
     * missing checkbox as unticked, which is right for the form but not for scripts).
     */
    public static function patch( array $changes ): array {
        return self::update( array_merge( self::all(), $changes ) );
    }

    public static function update( array $raw ): array {
        $clean = self::sanitise( $raw );
        update_option( self::OPTION, $clean, false );
        self::$cache = null;
        update_option( 'ace_ads_version', ACE_ADS_VERSION, false );
        do_action( 'ace_ads_settings_saved', $clean );
        return $clean;
    }

    public static function sanitise( array $raw ): array {
        $clean = [];
        foreach ( self::fields() as $key => $field ) {
            $value = $raw[ $key ] ?? null;
            switch ( $field['type'] ) {
                case 'checkbox':
                    $clean[ $key ] = empty( $value ) ? 0 : 1;
                    break;
                case 'number':
                    $number = is_numeric( $value ) ? (int) $value : (int) ( $field['default'] ?? 0 );
                    if ( isset( $field['min'] ) ) {
                        $number = max( (int) $field['min'], $number );
                    }
                    if ( isset( $field['max'] ) ) {
                        $number = min( (int) $field['max'], $number );
                    }
                    $clean[ $key ] = $number;
                    break;
                case 'textarea':
                    $clean[ $key ] = sanitize_textarea_field( wp_unslash( (string) $value ) );
                    break;
                case 'post_types':
                case 'taxonomies':
                    $value         = is_array( $value ) ? $value : [];
                    $clean[ $key ] = array_values( array_filter( array_map( 'sanitize_key', $value ) ) );
                    break;
                case 'select':
                    $options       = $field['options'] ?? [];
                    $value         = sanitize_key( (string) $value );
                    $clean[ $key ] = isset( $options[ $value ] ) ? $value : ( $field['default'] ?? '' );
                    break;
                default:
                    $clean[ $key ] = sanitize_text_field( wp_unslash( (string) $value ) );
            }
        }
        return apply_filters( 'ace_ads_sanitise_settings', $clean, $raw );
    }
}
