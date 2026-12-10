# Ace Ads Manager changelog

Plain-English record of what changed in each release. Dates are when the version was pushed.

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
