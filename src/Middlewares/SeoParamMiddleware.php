<?php

namespace NadecoLlms\Middlewares;

use Plenty\Plugin\Http\Request;
use Plenty\Plugin\Middleware;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verhindert, dass reine Tracking-Parameter (ReferrerID, gclid, utm_* ...)
 * die SEO-Angaben einer Seite verändern.
 *
 * Ceres setzt bei jeder URL mit Query-String robots auf "noindex" und
 * übernimmt den Query-String in den Canonical. Weil der Shop-Cache
 * (ShopBooster) die Fassung mit ?ReferrerID=... auch für die saubere URL
 * ausliefert, landeten saubere Seiten zeitweise mit noindex im Index.
 *
 * Diese Middleware sorgt dafür, dass eine Seite mit Tracking-Parametern
 * exakt dieselben Angaben (robots, canonical, og:url, hreflang) hat wie
 * die saubere URL. Inhalts-Parameter (Filter, Sortierung, Suche, Seiten
 * ab 5) bleiben unverändert.
 */
class SeoParamMiddleware extends Middleware
{
    /** Reine Tracking-Parameter (klein geschrieben). utm_* wird separat geprüft. */
    const TRACKING = [
        'referrerid', 'gclid', 'gbraid', 'wbraid', 'gad_source', 'gad_campaignid',
        'dclid', 'fbclid', 'msclkid', 'srsltid', 'mc_cid', 'mc_eid',
        'ref', 'refid', 'refsrc', 'nosto',
    ];

    /** Pfad-Segmente, deren robots nie angefasst werden (Rechtstexte, System, Backend-noindex). */
    const SKIP_SEGMENTS = [
        'impressum', 'legal-disclosure', 'datenschutzerklaerung', 'privacy-policy',
        'agb', 'gtc', 'widerrufsrecht', 'cancellation-rights', 'widerrufsformular', 'cancellation-form',
        'search', 'basket', 'checkout', 'my-account', 'mein-konto', 'login', 'register',
        'wish-list', 'confirmation', 'bestellbestaetigung', 'retoure', 'rueckgabebedingungen',
        'produkte', 'zapfen', 'startseite-vorschau', 'rest', 'payment',
    ];

    /** Ab dieser Seitenzahl ist noindex gewollt (Ceres pagination.noIndex). */
    const PAGE_NOINDEX_FROM = 5;

    public function before(Request $request)
    {
    }

    public function after(Request $request, Response $response): Response
    {
        try {
            $type = (string) $response->headers->get('Content-Type');
            if ($type !== '' && stripos($type, 'text/html') === false) {
                return $response;
            }

            $content = $response->getContent();
            if (!is_string($content) || stripos($content, '<head') === false) {
                return $response;
            }

            // 0. Relative og:image/twitter:image absolut machen (Google ignoriert relative Bildadressen)
            $fixed = self::absoluteImageMeta($content, $request);
            if ($fixed !== $content) {
                $response->setContent($fixed);
                $content = $fixed;
            }

            // 0b. Artikel mit Sammel-Hauptvariante: Verfügbarkeit aus den Varianten ableiten
            $fixed = self::fixItemAvailability($content, $response);
            if ($fixed !== $content) {
                $response->setContent($fixed);
                $content = $fixed;
            }

            $uri = (string) $request->getRequestUri();
            $query = (string) parse_url($uri, PHP_URL_QUERY);
            if ($query === '') {
                return $response;
            }

            // Nur Seiten mit Tracking-Parameter oder Folgeseiten (page>=2) anfassen
            $all = self::splitQuery($query);
            $rest = self::withoutTracking($all);
            $hasTracking = count($rest) !== count($all);
            $page = self::pageNumber($all);
            if (!$hasTracking && $page < 2) {
                return $response;
            }

            $new = $content;

            if ($hasTracking) {
                // 1. URLs in canonical, hreflang-alternate und og:url bereinigen
                $new = self::cleanTagUrls(
                    $new,
                    '/(<link\b[^>]*\brel=["\'](?:canonical|alternate)["\'][^>]*\bhref=["\'])([^"\']*)(["\'])/i'
                );
                $new = self::cleanTagUrls(
                    $new,
                    '/(<meta\b[^>]*\bproperty=["\']og:url["\'][^>]*\bcontent=["\'])([^"\']*)(["\'])/i'
                );

                // 2. robots: param-bedingtes "noindex" zurücksetzen, wenn nur Tracking übrig war
                if (self::robotsAllowed($uri, $rest)) {
                    $new = preg_replace(
                        '/(<meta\b[^>]*\bname=["\']robots["\'][^>]*\bcontent=["\'])noindex(["\'])/i',
                        '${1}ALL${2}',
                        $new
                    );
                }
            }

            // 3. Folgeseiten: Seitenzahl in Title und Meta-Description, damit Seite 1 eindeutig ist
            if ($page >= 2 && is_string($new)) {
                $new = self::addPageNumber($new, $page);
            }

            if (is_string($new) && $new !== $content) {
                $response->setContent($new);
            }
        } catch (\Throwable $e) {
            // Im Fehlerfall Seite unverändert ausliefern
        }

        return $response;
    }

    /** Macht relative Adressen in og:image, og:image:url und twitter:image absolut. */
    private static function absoluteImageMeta(string $html, Request $request): string
    {
        $pattern = '/(<meta\b[^>]*\b(?:property|name)=["\'](?:og:image(?::url)?|twitter:image)["\'][^>]*\bcontent=["\'])(\/(?!\/)[^"\']*)(["\'])/i';
        $matches = [];
        if (!preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            return $html;
        }
        // Host aus dem Canonical der Seite (Plenty-Request bietet keine verlässliche Host-Abfrage)
        $base = 'https://www.nadeco.de';
        $c = [];
        if (preg_match('/<link\b[^>]*\brel=["\']canonical["\'][^>]*\bhref=["\'](https?:\/\/[^\/"\']+)/i', $html, $c)) {
            $base = $c[1];
        }
        foreach ($matches as $m) {
            $html = str_replace($m[0], $m[1] . $base . $m[2] . $m[3], $html);
        }
        return $html;
    }

    /**
     * Die Produktdaten (JSON-LD) der Artikelseite ohne Variantenauswahl beschreiben die
     * Hauptvariante. Ist das eine Sammel-Variante ohne Bestand (z. B. "über 30 Farben"),
     * meldet Google den Artikel als "Nicht auf Lager", obwohl Farben lieferbar sind.
     * Hat mindestens eine aktive Variante des Artikels Bestand, wird InStock gemeldet.
     */
    private static function fixItemAvailability(string $html, Response $response): string
    {
        if (stripos($html, 'schema.org/OutOfStock') === false) {
            return $html;
        }
        // Nur Artikelseite ohne gewählte Variante: Canonical endet auf /a-<ItemID>
        $c = [];
        if (!preg_match('/<link\b[^>]*\brel=["\']canonical["\'][^>]*\bhref=["\'][^"\']*\/a-(\d+)["\'\/?#]/i', $html, $c)) {
            return str_replace('</head>', '<!-- nadeco-avail nocanon -->' . '</head>', $html);
        }
        $itemId = (int) $c[1];
        if ($itemId <= 0) {
            return $html;
        }

        $debug = '';
        $inStock = self::itemHasStock($itemId, $debug);
        $marker = '<!-- nadeco-avail ' . $itemId . ':' . ($inStock === null ? 'error' : ($inStock ? 'instock' : 'none')) . ' ' . $debug . ' -->';
        $html = str_replace('</head>', $marker . '</head>', $html);
        if ($inStock !== true) {
            return $html;
        }

        // Nur innerhalb von JSON-LD-Blöcken ersetzen
        $blocks = [];
        if (!preg_match_all('/<script\b[^>]*application\/ld\+json[^>]*>[\s\S]*?<\/script>/i', $html, $blocks)) {
            return $html;
        }
        foreach ($blocks[0] as $block) {
            $fixed = str_replace(
                ['https://schema.org/OutOfStock', 'http://schema.org/OutOfStock'],
                'https://schema.org/InStock',
                $block
            );
            if ($fixed !== $block) {
                $html = str_replace($block, $fixed, $html);
            }
        }
        return $html;
    }

    /** true = eine aktive Variante hat Bestand, false = keine, null = Abfrage fehlgeschlagen */
    private static function itemHasStock(int $itemId, string &$debug)
    {
        try {
            /** @var \Plenty\Modules\Item\Variation\Contracts\VariationSearchRepositoryContract $repo */
            $repo = pluginApp(\Plenty\Modules\Item\Variation\Contracts\VariationSearchRepositoryContract::class);
            $repo->setFilters(['itemId' => $itemId, 'isActive' => true]);
            $repo->setSearchParams(['with' => ['stock' => true], 'itemsPerPage' => 250]);

            /** @var \Plenty\Modules\Authorization\Services\AuthHelper $auth */
            $auth = pluginApp(\Plenty\Modules\Authorization\Services\AuthHelper::class);
            $result = $auth->processUnguarded(function () use ($repo) {
                return $repo->search();
            });

            $raw = is_object($result) ? $result->getResult() : [];
            // Ergebnis kann eine Collection sein: Varianten-Arrays eine Ebene tiefer einsammeln
            $rows = [];
            foreach ((array) $raw as $entry) {
                $entry = (array) $entry;
                if (isset($entry['id']) || isset($entry['stock'])) {
                    $rows[] = $entry;
                    continue;
                }
                foreach ($entry as $sub) {
                    if (is_array($sub) || is_object($sub)) {
                        $sub = (array) $sub;
                        if (isset($sub['id']) || isset($sub['stock'])) {
                            $rows[] = $sub;
                        }
                    }
                }
            }
            $debug = 'rows=' . count($rows);
            $first = true;
            foreach ($rows as $row) {
                if ($first) {
                    $first = false;
                    $st = (array) ($row['stock'] ?? []);
                    $debug .= ' stockN=' . count($st);
                    if (count($st) > 0) {
                        $one = (array) array_values($st)[0];
                        $debug .= ' stockKeys=' . implode(',', array_keys($one));
                    }
                }
                // Variante ohne Bestandsbegrenzung ist immer lieferbar
                if (isset($row['stockLimitation']) && (int) $row['stockLimitation'] === 0) {
                    return true;
                }
                if (self::hasPositiveNetStock($row['stock'] ?? [], 0)) {
                    return true;
                }
            }
            return false;
        } catch (\Throwable $e) {
            $debug = 'ex=' . str_replace('--', '-', substr($e->getMessage(), 0, 200));
            return null;
        }
    }

    /** Sucht in Bestandsdaten (Array, Collection, verschachtelt) nach netStock > 0. */
    private static function hasPositiveNetStock($data, int $depth): bool
    {
        if ($depth > 4 || (!is_array($data) && !is_object($data))) {
            return false;
        }
        $arr = (array) $data;
        if (isset($arr['netStock'])) {
            return (float) $arr['netStock'] > 0;
        }
        foreach ($arr as $value) {
            if (self::hasPositiveNetStock($value, $depth + 1)) {
                return true;
            }
        }
        return false;
    }

    /** Seitenzahl aus page=N (0, wenn nicht vorhanden). */
    private static function pageNumber(array $pairs): int
    {
        foreach ($pairs as $pair) {
            if (strtolower($pair[0]) === 'page') {
                return (int) $pair[1];
            }
        }
        return 0;
    }

    /** Ergänzt "– Seite N" im <title> (vor " | Shopname") und "Seite N: " vor der Meta-Description. */
    private static function addPageNumber(string $html, int $page): string
    {
        $label = 'Seite ' . $page;

        $m = [];
        if (preg_match('/<title>([^<]*)<\/title>/i', $html, $m) && stripos($m[1], $label) === false) {
            $title = $m[1];
            $pos = strrpos($title, ' | ');
            $newTitle = $pos === false
                ? $title . ' – ' . $label
                : substr($title, 0, $pos) . ' – ' . $label . substr($title, $pos);
            $html = str_replace($m[0], '<title>' . $newTitle . '</title>', $html);
        }

        $m = [];
        if (preg_match('/(<meta\b[^>]*\bname=["\']description["\'][^>]*\bcontent=["\'])([^"\']*)(["\'])/i', $html, $m)
            && stripos($m[2], $label) === false) {
            $html = str_replace($m[0], $m[1] . $label . ': ' . $m[2] . $m[3], $html);
        }

        return $html;
    }

    /** Ersetzt in allen Treffern des Musters die URL (Gruppe 2) durch die bereinigte URL. */
    private static function cleanTagUrls(string $html, string $pattern): string
    {
        $matches = [];
        if (!preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            return $html;
        }
        foreach ($matches as $m) {
            $clean = self::cleanUrl($m[2]);
            if ($clean !== $m[2]) {
                $html = str_replace($m[0], $m[1] . $clean . $m[3], $html);
            }
        }
        return $html;
    }

    /** Darf robots für diese Anfrage zurückgesetzt werden? */
    private static function robotsAllowed(string $uri, array $rest): bool
    {
        $path = strtolower((string) parse_url($uri, PHP_URL_PATH));
        foreach (explode('/', trim($path, '/')) as $segment) {
            if (in_array($segment, self::SKIP_SEGMENTS, true)) {
                return false;
            }
        }

        if (count($rest) === 0) {
            return true;
        }

        // Nur page=N übrig: wie die Folgeseite ohne Tracking behandeln
        if (count($rest) === 1 && strtolower($rest[0][0]) === 'page') {
            $page = (int) $rest[0][1];
            return $page > 0 && $page < self::PAGE_NOINDEX_FROM;
        }

        return false;
    }

    /** Entfernt Tracking-Parameter aus einer (ggf. HTML-kodierten) URL. */
    public static function cleanUrl(string $url): string
    {
        $pos = strpos($url, '?');
        if ($pos === false) {
            return $url;
        }

        $base = substr($url, 0, $pos);
        $query = substr($url, $pos + 1);
        $hash = '';
        $hashPos = strpos($query, '#');
        if ($hashPos !== false) {
            $hash = substr($query, $hashPos);
            $query = substr($query, 0, $hashPos);
        }

        $encoded = strpos($query, '&amp;') !== false;
        $query = str_replace('&amp;', '&', $query);

        $rest = self::withoutTracking(self::splitQuery($query));
        if (count($rest) === 0) {
            return $base . $hash;
        }

        $parts = [];
        foreach ($rest as $pair) {
            $parts[] = $pair[2];
        }

        return $base . '?' . implode($encoded ? '&amp;' : '&', $parts) . $hash;
    }

    /** @return array Liste aus [schlüssel, wert, original] */
    private static function splitQuery(string $query): array
    {
        $out = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            $eq = strpos($pair, '=');
            $key = $eq === false ? $pair : substr($pair, 0, $eq);
            $value = $eq === false ? '' : substr($pair, $eq + 1);
            $out[] = [urldecode($key), urldecode($value), $pair];
        }
        return $out;
    }

    private static function withoutTracking(array $pairs): array
    {
        $out = [];
        foreach ($pairs as $pair) {
            $key = strtolower($pair[0]);
            if (in_array($key, self::TRACKING, true) || strpos($key, 'utm_') === 0) {
                continue;
            }
            $out[] = $pair;
        }
        return $out;
    }
}
