<?php
declare(strict_types=1);

require_once __DIR__ . '/seo-lib.php';

header('Content-Type: application/xml; charset=UTF-8');
header('Cache-Control: public, max-age=300, stale-while-revalidate=600');
header('X-Robots-Tag: noindex');

$entries = [];
$seen = [];

/**
 * @param array<int, array{loc: string, title: string}> $images
 */
$addUrl = static function (string $loc, string $priority, ?string $lastmod = null, array $images = []) use (&$entries, &$seen): void {
    if (isset($seen[$loc])) {
        return;
    }
    $seen[$loc] = true;
    $entries[] = [
        'loc' => $loc,
        'priority' => $priority,
        'lastmod' => $lastmod,
        'images' => $images,
    ];
};

// Fetch published stories, chapters, and custom pages live from Supabase
$articles = ne_supabase_get(
    'articles?select=id,slug,title,image,date,created_at&status=eq.Published&order=sort_order.asc,created_at.desc',
    60
) ?? [];

$chapters = ne_supabase_get(
    'chapters?select=id,num,name,cover,updated_at&order=sort_order.asc',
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

$chapterImages = [];
$seenChapterImg = [];
$latestChapterDate = $latestStoryDate;
foreach ($chapters as $ch) {
    if (!is_array($ch)) {
        continue;
    }
    $chId = trim((string)($ch['id'] ?? ''));
    $chName = trim((string)($ch['name'] ?? ''));
    $chNum = trim((string)($ch['num'] ?? ''));
    $chCover = ne_resolve_absolute_image((string)($ch['cover'] ?? ''), 'chapter', $chId);
    if ($chCover !== '' && !isset($seenChapterImg[$chCover])) {
        $seenChapterImg[$chCover] = true;
        $imgTitle = $chNum !== '' ? "Chapter {$chNum}: {$chName} — NoEntity." : "{$chName} — NoEntity.";
        $chapterImages[] = ['loc' => $chCover, 'title' => $imgTitle];
    }
    $chIso = ne_parse_iso_date((string)($ch['updated_at'] ?? ''));
    if ($chIso !== null && ($latestChapterDate === null || $chIso > $latestChapterDate)) {
        $latestChapterDate = $chIso;
    }
}

// 1. Homepage (with Hero image)
$addUrl(NOENTITY_BASE_URL . '/', '1.0', $latestStoryDate, [
    ['loc' => NOENTITY_BASE_URL . '/images/photo-hero.jpg', 'title' => 'NoEntity. — A Home for Unspoken Inner Experiences'],
]);

// 2. Public static editorial routes (including all Chapter images on /explore)
foreach (ne_static_public_routes() as $path => $meta) {
    if (!empty($meta['noindex'])) {
        continue;
    }
    $lastmod = null;
    $imgs = [];
    if ($path === '/explore') {
        $lastmod = $latestChapterDate;
        $imgs = $chapterImages;
    } elseif ($path === '/stories') {
        $lastmod = $latestStoryDate;
    }
    $addUrl(NOENTITY_BASE_URL . $path, (string)($meta['priority'] ?? '0.7'), $lastmod, $imgs);
}

// 3. Dynamic Published Stories from Supabase (/stories/<slug>) + Story Cover Images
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
    $title = trim((string)($art['title'] ?? 'NoEntity Story'));
    $imgLoc = ne_resolve_absolute_image((string)($art['image'] ?? ''), 'story', $slug);
    $lastmod = ne_parse_iso_date((string)($art['created_at'] ?? ''), (string)($art['date'] ?? ''));
    $addUrl(
        NOENTITY_BASE_URL . '/stories/' . rawurlencode($slug),
        '0.8',
        $lastmod,
        $imgLoc !== '' ? [['loc' => $imgLoc, 'title' => $title]] : []
    );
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
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($entries as $entry) {
    echo '  <url>';
    echo '<loc>' . ne_esc_xml($entry['loc']) . '</loc>';
    if ($entry['lastmod'] !== null) {
        echo '<lastmod>' . ne_esc_xml($entry['lastmod']) . '</lastmod>';
    }
    echo '<priority>' . ne_esc_xml($entry['priority']) . '</priority>';
    foreach ($entry['images'] as $img) {
        echo '<image:image>';
        echo '<image:loc>' . ne_esc_xml($img['loc']) . '</image:loc>';
        if ($img['title'] !== '') {
            echo '<image:title>' . ne_esc_xml($img['title']) . '</image:title>';
        }
        echo '</image:image>';
    }
    echo '</url>' . "\n";
}
echo '</urlset>' . "\n";
