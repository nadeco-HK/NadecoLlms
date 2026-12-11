# Changelog

## v1.3.6 (2026-12-11)
- SEO: Artikelseiten ohne gewählte Variante melden in den Produktdaten (JSON-LD) „InStock“, wenn eine aktive Variante Bestand hat. Vorher wurde der Bestand der Sammel-Hauptvariante gemeldet (Google: „Nicht auf Lager“).

## v1.3.5 (2026-12-09)
- Fix: Host für absolute og:image-Adressen wird aus dem Canonical der Seite gelesen (getHost() war im Plenty-Request nicht verfügbar).

## v1.3.4 (2026-12-09)
- SEO: Relative og:image/twitter:image-Adressen (z. B. Kategoriebilder /documents/category/...) werden absolut ausgegeben, damit Google das Seitenbild übernimmt.

## v1.3.3 (2026-12-08)
- 301: /produkte/deko-moos/islandmoos und /islandmoos → /naturdeko/naturdekorationen/dekomoos-islandmoos/islandmoos

## v1.3.2 (2026-11-12)

- Kategorie-Folgeseiten (page=2 ff.): Title und Meta-Description erhalten „Seite N“.

## v1.3.1 (2026-11-10)
- 301: /zapfen-basteln-1-kg-150-stueck/a-2461 → /kiefernzapfen-klein-3-5-cm-1-kg/a-2461

## v1.3.0 (2026-11-09)
- IndexNow-Schlüssel unter /indexnow-741f9f45ff260b840354b262aa2fdf66 (für Bing und andere Suchmaschinen)

## v1.2.1 (2026-11-09)
- robots-Korrektur auch für großgeschriebenes NOINDEX (Kategorieseiten), kein preg_replace_callback mehr

## v1.2.0 (2026-11-09)
- SEO: Tracking-Parameter (ReferrerID, gclid, utm_* u. a.) verändern robots, Canonical, hreflang und og:url nicht mehr. Behebt noindex auf sauberen URLs durch den Shop-Cache.

## v1.1.0 (2026-11-05)
- 301-Weiterleitungen für verschobene Shop-Adressen (erste: /naturdeko/kokosnuss-deko/palmenblaetter-deko → /naturdeko/palmenblaetter-deko)

## v1.0.0 (2026-10-31)
- Erste Version: Route /llms.txt
