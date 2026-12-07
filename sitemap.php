<?php
declare(strict_types=1);

require_once __DIR__ . '/seo-lib.php';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
header('X-Robots-Tag: noindex');

$entries = [];
$seen = [];

$addUrl = static function (string $loc, string $priority, ?string $lastmod = null) use (&$entries, &$seen): void {
    if (isset($seen[$loc])) {
        return;
    }
    $seen[$loc] = true;
    $entries[] = [
        'loc' => $loc,
        'priority' => $priority,
        'lastmod' => $lastmod,
    ];
};

// Fetch published stories and custom pages live from Supabase
$articles = ne_supabase_get(
    'articles?select=id,slug,title,date,created_at&status=eq.Published&order=sort_order.asc,created_at.desc',
    60
) ?? [];

$customPages = ne_supabase_get(
    'custom_pages?select=slug,updated_at,created_at&order=created_at.desc',
    60
) ?? [];

// Compute freshest publication timestamp for root & archive pages
$latestStoryDate = null;
foreach ($articles as $art) {
    if (!is_array($art)) {
        continue;
    }
    $iso = ne_parse_iso_date((string)($art['created_at'] ?? ''), (string)($art['date'] ?? ''));
    if ($iso !== null && ($latestStoryDate === null || $iso > $latestStoryDate)) {
        $latestStoryDate = $iso;
    }
}

// 1. Homepage
$addUrl(NOENTITY_BASE_URL . '/', '1.0', $latestStoryDate);

// 2. Public static editorial routes (excluding /unsubscribe and /studio/)
foreach (ne_static_public_routes() as $path => $meta) {
    if (!empty($meta['noindex'])) {
        continue;
    }
    $lastmod = ($path === '/stories' || $path === '/explore') ? $latestStoryDate : null;
    $addUrl(NOENTITY_BASE_URL . $path, (string)($meta['priority'] ?? '0.7'), $lastmod);
}

// 3. Dynamic Published Stories from Supabase (/stories/<slug>)
foreach ($articles as $art) {
    if (!is_array($art)) {
        continue;
    }
    $slug = trim((string)($art['slug'] ?? ''));
    if ($slug === '') {
        $slug = ne_slugify((string)($art['title'] ?? ''));
    }
    if ($slug === '') {
        $slug = trim((string)($art['id'] ?? ''));
    }
    if ($slug === '') {
        continue;
    }
    $lastmod = ne_parse_iso_date((string)($art['created_at'] ?? ''), (string)($art['date'] ?? ''));
    $addUrl(NOENTITY_BASE_URL . '/stories/' . rawurlencode($slug), '0.8', $lastmod);
}

// 4. Dynamic Custom Pages from Supabase (/page/<slug>)
foreach ($customPages as $cp) {
    if (!is_array($cp)) {
        continue;
    }
    $slug = trim((string)($cp['slug'] ?? ''));
    if ($slug === '') {
        continue;
    }
    $lastmod = ne_parse_iso_date((string)($cp['updated_at'] ?? ''), (string)($cp['created_at'] ?? ''));
    $addUrl(NOENTITY_BASE_URL . '/page/' . rawurlencode($slug), '0.7', $lastmod);
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($entries as $entry) {
    echo '  <url>';
    echo '<loc>' . ne_esc_xml($entry['loc']) . '</loc>';
    if ($entry['lastmod'] !== null) {
        echo '<lastmod>' . ne_esc_xml($entry['lastmod']) . '</lastmod>';
    }
    echo '<priority>' . ne_esc_xml($entry['priority']) . '</priority>';
    echo '</url>' . "\n";
}
echo '</urlset>' . "\n";
