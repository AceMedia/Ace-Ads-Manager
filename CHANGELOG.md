# Ace Ads Manager changelog

Plain-English record of what changed in each release. Dates are when the version was pushed.

## 0.11.0

- New "Add to ad links" setting (Tracking > Links and Google): query parameters such as a referrer code (`rfr=…`) or UTM tags are added to every link in an ad that goes to the chosen sites. Parameters a link already has win. Filter: `ace_ads_link_url`.
- New "Send events to Google": ad clicks and visitor choices go to the page's gtag or dataLayer as `ad_click`, `ad_collapse`, `ad_expand`, `ad_snow_off` and `ad_snow_on` (ad id, slot, page type, and for clicks the link), under the site's own consent settings.
- Visitor choices are counted too: making a banner smaller or bigger and turning the snow off or on, each time it happens. Analytics shows them per ad under "Visitor choices", and the `ace_ads_event` action fires for each.

## 0.10.2

- Frosted content: the light grey "Updated" times and "/" separators on post cards turned near invisible on the frosted white, and the dark grey "Updated" time on carousel slides on their pictures. Cards now use the brand dark green, slides white.

## 0.10.1

- When a live setup goes up or comes down, the home page, the 30 biggest categories and the latest 60 posts are cleared from the page cache at once; the rest still refresh in the background. Filter: `ace_ads_live_refresh_urls`.

## 0.10.0

- Put a setup live: Ads > Setups now has "Live for visitors". Pick a saved setup, an end date and, if needed, a start date and posts or pages to leave out. Everyone then sees it exactly as previewed: ads, lights, snow and page background. Its draft ads are published, and after the end it all comes down together and they go back to draft.
- `wp ace-ads live <setup> --end=<date>` does the same from the command line; `--stop` takes it down.
- With Ace Redis Cache, cached pages are refreshed in the background as they are visited when a setup goes up or comes down, and cached blocks are kept apart from the ones without it.

## 0.9.6

- HTML ads use the Call to action field as the link text for screen readers and search engines, falling back to the title. Internal ad titles no longer reach the page.

## 0.9.5

- Fix: the page background could go missing. Older browsers (Chrome before 113, Safari before 17) dropped it along with its fallback colour, and ad blockers stopped the stylesheet that draws it. It is now a plain image address, and the stylesheet is printed in the page while a page background shows.
- Fix: signed in, the fairy lights stick below the header and the admin bar, not behind the header.

## 0.9.4

- Plugin Check clean-up: every database query is prepared, with table and column names passed as identifiers; translator comments on strings with placeholders; settings field ids are escaped where they are printed; the header slot script is printed through WordPress.
- Tested up to WordPress 7.2.

## 0.9.3

- While a setup is previewed (demo link or preview) the page carries ace-ads-setup-active and ace-ads-setup-<id> body classes, so a theme can preview layout changes behind the same link without publishing them.

## 0.9.2

- Run behind: the strip over the ad (the breadcrumbs, say) sits on a soft 50% white blurred band and keeps its own text colours; dark mode uses a dark band.
- New "Move this below the run-behind header slot" setting: a picture the ad would cover, such as a post's blurred featured image header, starts at the bottom of the ad instead. The ad's height is also passed to the page as --ace-ads-banner-h.

## 0.9.1

- New "run the header slot up behind" setting for single posts and pages: the ad's background runs up behind a strip such as the breadcrumbs, with no gap, and the ad pads its content, snow toggle and collapse button by the strip's height (--ace-ads-inset-top).
- Single posts with an older Load More (no Read next block): the slot above load more closes the article, above the next post it loads.
- Fix: with snow, a skin or a page background on, fixed widgets outside the page (a bet slip dock, say) stayed pinned to the screen. Only the page wrapper is lifted above the decorations now.

## 0.9.0

- New "Slot above load more" setting: an ad once per page just above a post list's pagination. With the Load More plugin it sits above the View more button, and on single posts above the Read next block before the next post loads; without it, above the ordinary page numbers.
- Ads render their own content (blocks, shortcodes, image attributes) instead of running it through the_content, so article extras from other plugins, such as a Read next list, never end up inside an ad.
- New "Page background shows on" setting (home, archives, posts and pages); the frosted content follows the background. Setups can choose their own in the admin bar panel.

## 0.8.6

- Frosted content: a theme's own sidebar heading sits straight on the picture with no panel behind it.
- Frosted content: the meta row in post grid cards keeps clear of the card edges.

## 0.8.5 - 10 December 2026
- Frosted content: an optional mode (setting or setup) where the page background runs across the whole page and the content sits on see-through blurred panels, for themes without their own styling for it.

## 0.8.4 - 10 December 2026
- The readable default applies to any top-level content block below the header, not only <main>, so themes without a main element are covered.

## 0.8.3 - 10 December 2026
- With a page background or skin, the main content and footer keep the page colour by default (zero specificity, so themes can style it differently), so the picture shows around the content and text stays readable on any theme.

## 0.8.2 - 10 December 2026
- Short demo links: `?ad-demo=<setup-name>-<random>` stored on the site with their expiry, instead of the setup encoded in the URL. Older long links keep working until they expire.

## 0.8.1 - 10 December 2026
- Links inside creatives use the standard pass-through pattern: the whole-ad link lies underneath and the creative lets clicks through except on its own links and buttons, so links in animated or positioned parts work and nothing is repositioned.
- Clicked links are stored in full (text column, mailto and tel kept) and grouped exactly in Analytics; the upgrade is only recorded once the new column exists.
- Card-format ads mark their links like creatives; ads inserted directly into the page are tracked; queued events beyond 50 are sent in further batches; hidden ads count when shown, on screen or not.
- The main-column header slot no longer assumes a theme's column padding; the theme pulls it flush.

## 0.8.0 - 10 December 2026
- Links inside an HTML creative's blocks (buttons, linked images, text links) can be clicked: they sit above the whole-ad link, take the ad's rel (nofollow sponsored by default) and new-tab setting, and are tracked.
- Clicks record which link was followed (new link_url column); Analytics has a Clicks by link table.
- Middle clicks (open in a new tab) are tracked as well as left clicks, keyboard and modifier clicks.
- An ad that is rendered but hidden, such as the slim half of a collapsible ad, counts an impression only when it is shown.

## 0.7.8 - 10 December 2026
- Fix: first activation failed ("Class Ace_Ads_Tracking not found") because the activation hook ran before the plugin loaded its classes.

## 0.7.7 - 10 December 2026
- Dormant until needed: with no published ad and no preview or demo link open, the plugin adds no stylesheet or script and does no slot work on the front end.

## 0.7.6 - 10 December 2026
- Fix: an in-content ad whose own content runs through the_content no longer re-injects itself (the page recursed until PHP gave up).

## 0.7.5 - 10 December 2026
- Main-column header slot sits under the content tabs on phones and small tablets instead of over them.

## 0.7.4 - 10 December 2026
- Main-column header slot runs edge to edge across the main panel and flush with the ticker or header above.

## 0.7.3 - 10 December 2026
- Header slot width: full width under the header, or the top of the main column beside the sidebar (Settings > Slots).
- Snow and creative entrance animations also follow a site's own reduce-motion switch (e.g. Ace Accessibility), including when it changes on the page.

## 0.7.2 - 10 December 2026
- Fairy lights sit in the page under the header (or the chosen block, e.g. a ticker) and stay put under the header when scrolling; they glow and twinkle using opacity-only animation.

## 0.7.1 - 10 December 2026
- The header slot (and a skin's reveal band) can sit after a chosen block such as a ticker under the header (Settings > Slots: "Place the header slot after this block").

## 0.7.0 - 10 December 2026
- The site-wide "Snow settles" setting now takes effect (it was only honoured in setups).
- Page background: a seasonal picture behind the whole site, shown around the content in the header band and side gutters, with snow falling over it. Pick it by attachment ID, set its position, and choose whether it stays put while scrolling. A skin ad replaces it while it shows. A WebP copy is used when one exists.
- Snow amount: light, medium or heavy, as a setting and per setup.
- Ad setups can choose a page background (with a thumbnail) and a snow amount. The backgrounds offered come from a list of attachment IDs in the settings, or else the "Xmas takeover 247" background images.
- The Setups page in wp-admin shows each setup's page background and snow amount.

## 0.6.3 - 10 December 2026
- Marquee text is already in view when the page loads.

## 0.6.2 - 10 December 2026
- The ad below the header (and a skin's reveal band) sits flush against the header, whatever block gap the theme uses.
- Fairy lights default to a smaller, crisper strip with twice as many bulbs across the page.

## 0.6.1 - 10 December 2026
- Responsible gambling block keeps its mark to the box height when images are wrapped in <picture> by an image optimiser.

## 0.6.0 - 10 December 2026
- Ad setups: a setup is ads per slot, background variants, market, collapsed state, lights and snow; editors preview it on any page, demo links are signed and expire.
- Variants: an ad lists "slug|Label" variants; the chosen one is a class the creative's CSS styles (e.g. backgrounds without text).
- Seasonal decorations: fairy lights fixed under the header and falling snow behind the content (over any skin), each a setting and a setup option. Snow drifts with scrolling, can settle along the bottom of top ads, and visitors can switch it off.
- Strip slot under the header for decorative ads (no link, inert).
- Long legal lines can scroll as a single-copy CSS marquee (still and wrapped for reduced motion).
- Security: unsigned previews need edit_others_posts; demo links can only be made by editors.
- Responsible gambling mark block: shows the UK or default mark from Settings > Ads Manager > Slots (automatic by market, or one fixed), fills its parent's height, aligns left, centre or right.
- Ad terms block: small print in the standard style (12px minimum, Barlow Semi Condensed, white).
- Block patterns for ads: "Layered creative (skeleton)" and "Legal footer", offered only when editing an ad.
- The editor canvas shows an ad laid out with its Creative CSS, and updates as the CSS is typed.
- Variants and a default variant can be set in the ad sidebar.

## 0.6.0 - 10 December 2026
- Ad setups: an admin bar menu and panel on the front end to preview any mix of ads, backgrounds, market and collapsed state, save it, and copy a signed 7-day demo link; REST routes under ace-ads/v1/setups and a Setups page under Ads.

## 0.5.0 - 10 December 2026
- Creative CSS field on HTML creatives (needs unfiltered HTML to edit), printed once where the ad shows, so a creative can be built from ordinary blocks.
- Collapsible ads: "Visitors can collapse it to" another ad adds a button that swaps them; the choice is remembered and applied before paint.
- Animated creatives: CSS keyed on .ace-ad--anim.is-inview plays when the ad comes into view, never under reduced motion; collapsing replays the entrance.
- Images in header and skin slots load eagerly.

## 0.4.2 - 10 December 2026
- Page skin spans the page behind the content instead of being fixed, so its message scrolls away with the reveal band; creatives keep their background in view with a sticky layer.
- Skin wrappers clip instead of hiding overflow, so sticky layers inside them work.

## 0.4.1 - 10 December 2026
- Page skin works under themes that position every body child: it stays fixed behind the page instead of pushing it down.
- A transparent reveal band after the header shows the top of the skin; clicks there reach the skin's link.
- Skin top offset, left offset and reveal height settings (CSS lengths); a creative can set --ace-ads-skin-reveal itself.

## 0.4.0 - 10 December 2026
- HTML creative format: build the whole ad in the block editor (images, Custom HTML, live text); one link covers the creative and takes the ad title as its accessible name.
- Optional automatic slots: one full width below the site header, one as a fixed page skin (Settings > Slots).
- Market variants: content marked ace-ad-market--uk or ace-ad-market--row switches by the visitor's country from Cloudflare's same-origin trace, so cached pages stay shared.
- Signed preview links show a draft ad in its slots without caching, indexing or tracking: wp ace-ads preview-url <id>.

## 0.3.1 - 27 October 2026
- Click totals read day buckets on the same site clock they are written with, so late evening clicks in BST land on the right day.
- The tracking rate limit is one atomic upsert in a small per-minute table, so parallel hits cannot exceed it.
- CF-Connecting-IP and X-Forwarded-For are only believed from Cloudflare or private proxy addresses (filter: ace_ads_trusted_proxies).

## 0.3.0 - 10 September 2026
- "Except" on any target, for everywhere-except-this-category rules.
- Image-only banner format: the featured image is the whole ad, linked, for the old pasted banners.
- Ad block in the Site Editor explains that it resolves per page instead of showing an empty box.
- News sites: ad clicks can land in a site-level click log with byline or automation attribution (pinned block = author, rule = automation).

## 0.2.2 - 10 September 2026
- A settings save now takes effect immediately in the same request.

## 0.2.1 - 10 September 2026
- The Ad edit screen is back on the block editor: Offer and Placement rules are panels in the sidebar, with term and post pickers that search by name.

## 0.2.0 - 10 September 2026
- Tracking rebuilt: impressions, viewable impressions and clicks per ad, rule, slot, page, device and day, with unique visitors and referrer. Bots and repeat impressions are filtered.
- Settings → Ads Manager now holds Placements, Analytics (with CSV export), Slots, Rendering, Tracking and Guide.
- Per-ad link rel, new-tab and minimum-paragraph settings; start and end dates respect the site time zone.

## 0.1.0 - 10 September 2026
- First cut: Ad post type, Ad block resolved by placement rules, in-content injection, overview, click beacon, WP-CLI find/replace for pasted offers.
