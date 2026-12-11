# Changelog

## v1.3.6 (2026-12-11)
- SEO: item pages without a selected variation report "InStock" in the product data (JSON-LD) when an active variation has stock. Previously the stock of the container main variation was reported (Google: "out of stock").

## v1.3.5 (2026-12-09)
- Fix: host for absolute og:image URLs is taken from the page canonical (getHost() was not available on the Plenty request).

## v1.3.4 (2026-12-09)
- SEO: relative og:image/twitter:image URLs (e.g. category images /documents/category/...) are output as absolute URLs so Google uses the page image.

## v1.2.0 (2026-11-09)
- SEO: tracking parameters (ReferrerID, gclid, utm_* etc.) no longer change robots, canonical, hreflang or og:url. Fixes noindex on clean URLs caused by the shop cache.

## v1.1.0 (2026-11-05)
- 301 redirects for moved shop URLs (first: /naturdeko/kokosnuss-deko/palmenblaetter-deko → /naturdeko/palmenblaetter-deko)

## v1.0.0 (2026-10-31)
- Erste Version: Route /llms.txt## v1.3.3 (2026-12-08)
- 301: /produkte/deko-moos/islandmoos and /islandmoos → /naturdeko/naturdekorationen/dekomoos-islandmoos/islandmoos


