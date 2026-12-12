<?php
declare(strict_types=1);

require_once __DIR__ . '/seo-lib.php';

$baseUrl = NOENTITY_BASE_URL;
$reqPath = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$cleanPath = '/' . trim($reqPath, '/');
if ($cleanPath === '/' || $cleanPath === '') {
    $cleanPath = '/';
}

// Handle RFC 8058 One-Click Unsubscribe POST (e.g. Gmail / Yahoo top-bar Unsubscribe button)
if ($cleanPath === '/unsubscribe' && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')) {
    $qEmail = strtolower(trim((string)($_GET['email'] ?? $_POST['email'] ?? '')));
    $qToken = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
    if ($qEmail !== '' && filter_var($qEmail, FILTER_VALIDATE_EMAIL)) {
        $cfg = ne_supabase_config();
        $sbUrl = $cfg['url'] . '/rest/v1/rpc/unsubscribe_member';
        $sbKey = $cfg['key'];
        $payload = ['p_email' => $qEmail];
        if ($qToken !== '' && preg_match('/^[0-9a-fA-F-]{36}$/', $qToken)) {
            $payload['p_token'] = $qToken;
        }
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (function_exists('curl_init')) {
            $ch = curl_init($sbUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'apikey: ' . $sbKey,
                    'Authorization: Bearer ' . $sbKey,
                ],
                CURLOPT_POSTFIELDS => $body,
            ]);
            curl_exec($ch);
            curl_close($ch);
        }
    }
    http_response_code(200);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Unsubscribed.';
    exit;
}

$html = @file_get_contents(__DIR__ . '/index.html');
if ($html === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Application entry file not found.';
    exit;
}

/**
 * Safe single-occurrence literal regex replace (never interprets $1 or \0 in replacement text).
 */
function ne_replace_once(string $pattern, string $replacement, string $subject): string {
    $res = preg_replace_callback($pattern, static fn(): string => $replacement, $subject, 1);
    return is_string($res) ? $res : $subject;
}

/**
 * Safe single-occurrence callback regex replace when captured groups ($m[1], etc.) are needed.
 */
function ne_replace_cb(string $pattern, callable $callback, string $subject): string {
    $res = preg_replace_callback($pattern, $callback, $subject, 1);
    return is_string($res) ? $res : $subject;
}

function ne_apply_head_seo(
    string $html,
    string $title,
    string $desc,
    string $canonical,
    string $ogType,
    string $absImage,
    array $jsonLd,
    bool $noindex = false
): string {
    $html = ne_replace_once('/<title>.*?<\/title>/s', '<title>' . ne_esc($title) . '</title>', $html);
    $html = ne_replace_once('/<meta name="description" content="[^"]*"\s*\/>/', '<meta name="description" content="' . ne_esc($desc) . '" />', $html);
    $html = ne_replace_once('/<link id="canonical-link" rel="canonical" href="[^"]*"\s*\/>/', '<link id="canonical-link" rel="canonical" href="' . ne_esc($canonical) . '" />', $html);
    $html = ne_replace_once('/<meta id="og-type" property="og:type" content="[^"]*"\s*\/>/', '<meta id="og-type" property="og:type" content="' . ne_esc($ogType) . '" />', $html);
    $html = ne_replace_once('/<meta id="og-title" property="og:title" content="[^"]*"\s*\/>/', '<meta id="og-title" property="og:title" content="' . ne_esc($title) . '" />', $html);
    $html = ne_replace_once('/<meta id="og-description" property="og:description" content="[^"]*"\s*\/>/', '<meta id="og-description" property="og:description" content="' . ne_esc($desc) . '" />', $html);
    $html = ne_replace_once('/<meta id="og-url" property="og:url" content="[^"]*"\s*\/>/', '<meta id="og-url" property="og:url" content="' . ne_esc($canonical) . '" />', $html);
    $html = ne_replace_once('/<meta id="og-image" property="og:image" content="[^"]*"\s*\/>/', '<meta id="og-image" property="og:image" content="' . ne_esc($absImage) . '" />', $html);
    $html = ne_replace_once('/<meta id="tw-title" name="twitter:title" content="[^"]*"\s*\/>/', '<meta id="tw-title" name="twitter:title" content="' . ne_esc($title) . '" />', $html);
    $html = ne_replace_once('/<meta id="tw-description" name="twitter:description" content="[^"]*"\s*\/>/', '<meta id="tw-description" name="twitter:description" content="' . ne_esc($desc) . '" />', $html);
    $html = ne_replace_once('/<meta id="tw-image" name="twitter:image" content="[^"]*"\s*\/>/', '<meta id="tw-image" name="twitter:image" content="' . ne_esc($absImage) . '" />', $html);

    $encodedLd = json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    if ($encodedLd !== false) {
        $html = ne_replace_once(
            '/<script id="jsonld-schema" type="application\/ld\+json">.*?<\/script>/s',
            '<script id="jsonld-schema" type="application/ld+json">' . $encodedLd . '</script>',
            $html
        );
    }

    if ($noindex) {
        $html = ne_replace_cb(
            '/(<meta name="theme-color"[^>]*\/>)/',
            static fn(array $m): string => $m[1] . "\n  <meta name=\"robots\" content=\"noindex, nofollow\" />",
            $html
        );
    }

    return $html;
}

function ne_activate_view(string $html, string $viewId): string {
    $html = str_replace('<section id="view-home" class="page-view">', '<section id="view-home" class="page-view hidden">', $html);
    $html = ne_replace_once(
        '/<section id="view-' . preg_quote($viewId, '/') . '" class="page-view\s+hidden\b/',
        '<section id="view-' . $viewId . '" class="page-view',
        $html
    );
    return $html;
}

function ne_inject_ssr_payload(string $html, array $payload): string {
    $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($encoded === false) {
        return $html;
    }
    $script = '<script id="ssr-hydration-data">window.__NOENTITY_SSR__=' . $encoded . ';</script>';
    return ne_replace_once('/<\/head>/', "  " . $script . "\n</head>", $html);
}

function ne_render_404(string $html, string $cleanPath): void {
    http_response_code(404);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, must-revalidate');
    header('X-Robots-Tag: noindex, nofollow');

    $canonical = NOENTITY_BASE_URL . $cleanPath;
    $defaultImg = NOENTITY_BASE_URL . '/images/photo-hero.jpg';
    $title = 'Page Not Found — NoEntity.';
    $desc = 'This page or story could not be found on NoEntity.';
    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        'name' => $title,
        'url' => $canonical,
        'description' => $desc,
    ];

    $html = ne_apply_head_seo($html, $title, $desc, $canonical, 'website', $defaultImg, $jsonLd, true);
    $html = ne_activate_view($html, '404');
    $html = ne_inject_ssr_payload($html, ['notFound' => true, 'path' => $cleanPath]);
    echo $html;
    exit;
}

$routes = ne_static_public_routes();

// -------------------------------------------------------------------------
// CASE 1: Known Static Public Pages (/explore, /stories, /about, etc.)
// -------------------------------------------------------------------------
if (isset($routes[$cleanPath])) {
    $meta = $routes[$cleanPath];
    $canonical = $baseUrl . $cleanPath;
    $defaultImg = $baseUrl . '/images/photo-hero.jpg';
    $isNoindex = !empty($meta['noindex']);

    if ($meta['schemaType'] === 'Article') {
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $meta['headline'],
            'description' => $meta['desc'],
            'image' => [$defaultImg],
            'author' => ['@type' => 'Person', 'name' => $meta['author']],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'NoEntity.',
                'url' => $baseUrl,
                'logo' => ['@type' => 'ImageObject', 'url' => $baseUrl . '/images/icon.webp'],
            ],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
        ];
    } else {
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => $meta['schemaType'],
            'name' => $meta['title'],
            'url' => $canonical,
            'description' => $meta['desc'],
        ];
    }

    $html = ne_apply_head_seo($html, $meta['title'], $meta['desc'], $canonical, $meta['type'], $defaultImg, $jsonLd, $isNoindex);
    $html = ne_activate_view($html, ltrim($cleanPath, '/'));

    // Pre-render all chapters dynamically inside /explore for full Chapter & Image SEO crawlability
    if ($cleanPath === '/explore') {
        $chapters = ne_supabase_get(
            'chapters?select=id,num,name,mood,short,research,cover,object_pos&order=sort_order.asc',
            60
        ) ?? [];
        if (count($chapters) > 0) {
            $chCardsHtml = '';
            $itemListElements = [];
            foreach (array_values($chapters) as $idx => $ch) {
                if (!is_array($ch)) {
                    continue;
                }
                $chId = trim((string)($ch['id'] ?? ''));
                $chNum = trim((string)($ch['num'] ?? ''));
                $chName = trim((string)($ch['name'] ?? ''));
                $chShort = trim((string)($ch['short'] ?? ''));
                $chObjPos = trim((string)($ch['object_pos'] ?? 'object-center')) ?: 'object-center';
                $chImgRel = ne_resolve_relative_asset((string)($ch['cover'] ?? ''), 'chapter', $chId);
                $chImgAbs = ne_resolve_absolute_image((string)($ch['cover'] ?? ''), 'chapter', $chId);

                $chCardsHtml .= '<a href="/stories" onclick="return openChapterStories(event, ' . $idx . ')" class="experience-card group cursor-pointer rounded-3xl overflow-hidden bg-surface/55 border border-hairline flex flex-col">'
                    . '<div class="relative h-48 overflow-hidden img-fallback-bg">'
                    . '<img src="' . ne_esc($chImgRel) . '" loading="lazy" decoding="async" onerror="handleImgFallback(this)" alt="' . ne_esc($chName . ' — NoEntity Chapter ' . $chNum) . '" class="w-full h-full object-cover ' . ne_esc($chObjPos) . ' opacity-85 group-hover:scale-105 transition-transform duration-700" />'
                    . '<div class="absolute inset-0 bg-gradient-to-t from-[var(--bg-surface)] via-transparent to-transparent"></div>'
                    . '<span class="absolute top-4 left-4 px-3 py-1 rounded-full bg-black/55 backdrop-blur-md text-[10px] uppercase tracking-[0.2em] text-[#F4F1EA]">Chapter ' . ne_esc($chNum) . '</span>'
                    . '</div>'
                    . '<div class="p-7 flex-1 flex flex-col justify-between space-y-4">'
                    . '<div class="space-y-2">'
                    . '<h3 class="font-display text-3xl text-primary group-hover:text-gold transition-colors">' . ne_esc($chName) . '</h3>'
                    . '<p class="text-sm text-secondary leading-relaxed">' . ne_esc($chShort) . '</p>'
                    . '</div>'
                    . '<div class="pt-3 border-t border-hairline flex items-center justify-between text-xs">'
                    . '<span class="text-secondary">Chapter ' . ne_esc($chNum) . '</span>'
                    . '<span class="text-gold">Explore chapter →</span>'
                    . '</div>'
                    . '</div>'
                    . '</a>';

                $itemListElements[] = [
                    '@type' => 'ListItem',
                    'position' => $idx + 1,
                    'name' => $chName,
                    'description' => $chShort,
                    'image' => $chImgAbs,
                    'url' => $baseUrl . '/explore',
                ];
            }
            $html = ne_replace_cb(
                '/<div id="explore-detailed-grid" class="([^"]*)"><\/div>/',
                static fn(array $cm): string => '<div id="explore-detailed-grid" class="' . $cm[1] . '">' . $chCardsHtml . '</div>',
                $html
            );
            $exploreLd = [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $meta['title'],
                'url' => $canonical,
                'description' => $meta['desc'],
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'itemListElement' => $itemListElements,
                ],
            ];
            $encExploreLd = json_encode($exploreLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
            if ($encExploreLd !== false) {
                $html = ne_replace_once(
                    '/<script id="jsonld-schema" type="application\/ld\+json">.*?<\/script>/s',
                    '<script id="jsonld-schema" type="application/ld+json">' . $encExploreLd . '</script>',
                    $html
                );
            }
        }
    }

    // Pre-render all published story links inside /stories archive for full non-JS crawlability
    if ($cleanPath === '/stories') {
        $archiveStories = ne_supabase_get(
            'articles?select=id,slug,story_type,lightly_edited,title,category,read_time,date,resonances,image,excerpt&status=eq.Published&order=sort_order.asc,created_at.desc',
            60
        ) ?? [];
        if (count($archiveStories) > 0) {
            $cardsHtml = '';
            foreach ($archiveStories as $stRow) {
                if (is_array($stRow)) {
                    $cardsHtml .= ne_story_card_html($stRow);
                }
            }
            $html = ne_replace_cb(
                '/<div id="stories-grid" class="([^"]*)"><\/div>/',
                static fn(array $m): string => '<div id="stories-grid" class="' . $m[1] . '">' . $cardsHtml . '</div>',
                $html
            );
        }
    }

    if ($cleanPath === '/unsubscribe') {
        header('X-Robots-Tag: noindex, nofollow');
        $prefillEmail = trim((string)($_GET['email'] ?? ''));
        $prefillToken = trim((string)($_GET['token'] ?? ''));
        if ($prefillEmail !== '') {
            $html = str_replace('id="unsub-email"', 'id="unsub-email" value="' . ne_esc($prefillEmail) . '"', $html);
        }
        if ($prefillToken !== '') {
            $html = str_replace('id="unsub-token"', 'id="unsub-token" value="' . ne_esc($prefillToken) . '"', $html);
        }
    }

    http_response_code(200);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-cache, must-revalidate');
    echo $html;
    exit;
}

// -------------------------------------------------------------------------
// CASE 2: Individual Story Route (/stories/<slug>) — Full SSR + SEO + 404
// -------------------------------------------------------------------------
if (preg_match('#^/stories/([^/]+)$#', $cleanPath, $m)) {
    $requestedSlug = rawurldecode($m[1]);
    if (!preg_match('/^[a-zA-Z0-9_-]{1,140}$/', $requestedSlug)) {
        ne_render_404($html, $cleanPath);
    }

    $enc = rawurlencode($requestedSlug);
    $rows = ne_supabase_get(
        "articles?select=*&status=eq.Published&or=(slug.eq.{$enc},id.eq.{$enc})&limit=1",
        60
    );

    $article = (is_array($rows) && isset($rows[0]) && is_array($rows[0])) ? $rows[0] : null;
    if ($article === null) {
        ne_render_404($html, $cleanPath);
    }

    $canonicalSlug = trim((string)($article['slug'] ?? ''));
    if ($canonicalSlug === '') {
        $canonicalSlug = ne_slugify((string)($article['title'] ?? ''));
    }
    if ($canonicalSlug === '') {
        $canonicalSlug = trim((string)($article['id'] ?? $requestedSlug));
    }

    // Redirect legacy /stories/<id> requests cleanly to canonical /stories/<slug>
    if ($canonicalSlug !== '' && $requestedSlug !== $canonicalSlug && $requestedSlug === (string)($article['id'] ?? '')) {
        header('Location: ' . $baseUrl . '/stories/' . rawurlencode($canonicalSlug), true, 301);
        exit;
    }

    $canonicalPath = '/stories/' . rawurlencode($canonicalSlug);
    $canonicalUrl = $baseUrl . $canonicalPath;

    $rawTitle = trim((string)($article['title'] ?? 'Untitled Story'));
    $seoHeadline = trim((string)($article['seo_title'] ?? '')) ?: $rawTitle;
    $pageTitle = $seoHeadline . ' — NoEntity.';
    $excerpt = trim((string)($article['excerpt'] ?? ''));
    $seoDesc = trim((string)($article['seo_desc'] ?? '')) ?: ($excerpt !== '' ? $excerpt : ne_truncate_text(implode(' ', is_array($article['content'] ?? null) ? $article['content'] : []), 160));
    $rawImage = (string)($article['image'] ?? '');
    $absImage = ne_resolve_absolute_image($rawImage, 'story', $canonicalSlug);
    $relImage = ne_resolve_relative_asset($rawImage, 'story', $canonicalSlug);

    $storyType = ne_normalize_story_type($article['story_type'] ?? 'composite');
    $category = trim((string)($article['category'] ?? 'Overthinking'));
    $readTime = trim((string)($article['read_time'] ?? '7 min read'));
    $displayDate = trim((string)($article['date'] ?? ''));
    $authorName = trim((string)($article['author'] ?? '')) ?: 'Anonymous';

    if ($storyType === 'composite') {
        $schemaAuthor = [
            '@type' => 'Organization',
            'name' => 'NoEntity Editorial',
            'url' => $baseUrl . '/about-our-stories',
        ];
    } elseif ($storyType === 'founder') {
        $schemaAuthor = [
            '@type' => 'Person',
            'name' => 'Founder of NoEntity',
            'url' => $baseUrl . '/founders-story',
        ];
    } else {
        $schemaAuthor = [
            '@type' => 'Person',
            'name' => $authorName,
        ];
    }

    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => $seoHeadline,
        'description' => $seoDesc,
        'image' => [$absImage],
        'author' => $schemaAuthor,
        'publisher' => [
            '@type' => 'Organization',
            'name' => 'NoEntity.',
            'url' => $baseUrl,
            'logo' => [
                '@type' => 'ImageObject',
                'url' => $baseUrl . '/images/icon.webp',
            ],
        ],
        'mainEntityOfPage' => [
            '@type' => 'WebPage',
            '@id' => $canonicalUrl,
        ],
        'articleSection' => $category,
    ];

    $isoPublished = ne_parse_iso_datetime($displayDate, (string)($article['created_at'] ?? ''));
    $isoModified = ne_parse_iso_datetime((string)($article['created_at'] ?? ''), $displayDate);
    if ($isoPublished !== null) {
        $jsonLd['datePublished'] = $isoPublished;
    }
    if ($isoModified !== null) {
        $jsonLd['dateModified'] = $isoModified;
    }
    if ($storyType === 'composite') {
        $jsonLd['genre'] = 'Composite editorial essay';
        $jsonLd['isBasedOn'] = $baseUrl . '/about-our-stories';
    }

    $paragraphs = is_array($article['content'] ?? null) ? $article['content'] : [];
    $wordCount = str_word_count(implode(' ', array_map(static fn($p): string => (string)$p, $paragraphs)));
    if ($wordCount > 0) {
        $jsonLd['wordCount'] = $wordCount;
    }

    // 1. Apply Head Meta, OpenGraph, Twitter Card & Article JSON-LD
    $html = ne_apply_head_seo($html, $pageTitle, $seoDesc, $canonicalUrl, 'article', $absImage, $jsonLd, false);

    // 2. Pre-activate #view-article & reading progress bar
    $html = ne_activate_view($html, 'article');
    $html = str_replace('id="reading-progress-bar" class="hidden ', 'id="reading-progress-bar" class="', $html);

    // 3. Inject Full Server-Side Story HTML into #view-article
    $html = ne_replace_once('/<span id="art-category"><\/span>/', '<span id="art-category">' . ne_esc($category) . '</span>', $html);
    $html = ne_replace_once('/<span id="art-readtime" class="text-secondary"><\/span>/', '<span id="art-readtime" class="text-secondary">' . ne_esc($readTime) . '</span>', $html);
    $html = ne_replace_once('/<span id="art-date" class="text-secondary"><\/span>/', '<span id="art-date" class="text-secondary">' . ne_esc($displayDate) . '</span>', $html);

    if ($storyType === 'composite') {
        $typeLabelText = 'Composite story · inspired by research and experiences many people share';
        $bylineHtml = 'Written by <strong class="text-primary font-medium">NoEntity Editorial</strong>';
        $html = ne_replace_cb(
            '/<p id="art-type-label" class="hidden ([^"]*)"><\/p>/',
            static fn(array $cm): string => '<p id="art-type-label" class="' . $cm[1] . '">' . ne_esc($typeLabelText) . '</p>',
            $html
        );
    } elseif ($storyType === 'reader') {
        $typeLabelText = ne_reader_story_label($article);
        $bylineHtml = '<strong class="text-primary font-medium">' . ne_esc($authorName) . '</strong>';
        $html = ne_replace_cb(
            '/<p id="art-type-label" class="hidden ([^"]*)"><\/p>/',
            static fn(array $cm): string => '<p id="art-type-label" class="' . $cm[1] . '">' . ne_esc($typeLabelText) . '</p>',
            $html
        );
    } else {
        $bylineHtml = '<strong class="text-primary font-medium">By the founder</strong>';
    }

    $html = ne_replace_cb(
        '/<h1 id="art-title"([^>]*)><\/h1>/',
        static fn(array $cm): string => '<h1 id="art-title"' . $cm[1] . '>' . ne_esc($rawTitle) . '</h1>',
        $html
    );
    $html = ne_replace_cb(
        '/<p id="art-excerpt"([^>]*)><\/p>/',
        static fn(array $cm): string => '<p id="art-excerpt"' . $cm[1] . '>' . ne_esc($excerpt) . '</p>',
        $html
    );
    $html = ne_replace_once(
        '/<span id="art-byline"><\/span>/',
        '<span id="art-byline">' . $bylineHtml . '</span>',
        $html
    );
    $html = ne_replace_cb(
        '/<img id="art-image" src="" alt="" class="([^"]*)"\s*\/>/',
        static fn(array $cm): string => '<img id="art-image" src="' . ne_esc($relImage) . '" alt="' . ne_esc($rawTitle) . '" class="' . $cm[1] . '" />',
        $html
    );

    // Full essay body paragraphs & markdown ## / ### headings
    $bodyHtml = '';
    $hasDropcap = false;
    $flushPara = static function (array $lines) use (&$bodyHtml, &$hasDropcap): void {
        $text = trim(implode("\n", $lines));
        if ($text === '') {
            return;
        }
        $cls = !$hasDropcap ? ' class="editorial-dropcap"' : '';
        $hasDropcap = true;
        $bodyHtml .= '<p' . $cls . '>' . str_replace("\n", '<br>', ne_esc($text)) . '</p>';
    };
    foreach (array_values($paragraphs) as $para) {
        $raw = (string)$para;
        if (trim($raw) === '') {
            continue;
        }
        $lines = preg_split('/\r?\n/', $raw) ?: [$raw];
        $paraBuf = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (preg_match('/^###(?!#)\s*(.+)$/', $trimmed, $hm)) {
                $flushPara($paraBuf);
                $paraBuf = [];
                $heading = trim((string)preg_replace('/\s*#+\s*$/', '', $hm[1]));
                if ($heading !== '') {
                    $bodyHtml .= '<h3 class="font-display text-xl sm:text-2xl font-normal text-primary leading-snug tracking-tight pt-3">' . ne_esc($heading) . '</h3>';
                }
            } elseif (preg_match('/^##(?!#)\s*(.+)$/', $trimmed, $hm)) {
                $flushPara($paraBuf);
                $paraBuf = [];
                $heading = trim((string)preg_replace('/\s*#+\s*$/', '', $hm[1]));
                if ($heading !== '') {
                    $bodyHtml .= '<h2 class="font-display text-2xl sm:text-3xl font-normal text-primary leading-snug tracking-tight pt-5 pb-1">' . ne_esc($heading) . '</h2>';
                }
            } else {
                $paraBuf[] = $line;
            }
        }
        $flushPara($paraBuf);
    }
    $html = ne_replace_cb(
        '/<div id="art-body"([^>]*)><\/div>/',
        static fn(array $cm): string => '<div id="art-body"' . $cm[1] . '>' . $bodyHtml . '</div>',
        $html
    );

    // Quiet Research Context + Sources
    $researchNote = trim((string)($article['research_note'] ?? ''));
    $rawSources = is_array($article['sources'] ?? null) ? $article['sources'] : [];
    $validSources = [];
    foreach ($rawSources as $src) {
        if (!is_array($src)) {
            continue;
        }
        $lbl = trim((string)($src['label'] ?? ''));
        $u = ne_sanitize_external_url($src['url'] ?? '');
        if ($lbl !== '' || $u !== '') {
            $validSources[] = ['label' => $lbl ?: $u, 'url' => $u];
        }
    }

    if ($researchNote !== '' || count($validSources) > 0) {
        $html = ne_replace_cb(
            '/<div id="art-research-box" class="hidden ([^"]*)">/',
            static fn(array $cm): string => '<div id="art-research-box" class="' . $cm[1] . '">',
            $html
        );
        $html = ne_replace_cb(
            '/<p id="art-research-text"([^>]*)><\/p>/',
            static fn(array $cm): string => '<p id="art-research-text"' . $cm[1] . '>' . ne_esc($researchNote) . '</p>',
            $html
        );
        if (count($validSources) > 0) {
            $sourcesHtml = '<div class="text-[10px] uppercase tracking-[0.2em] text-gold mb-1">Sources</div>';
            foreach ($validSources as $vs) {
                if ($vs['url'] !== '') {
                    $sourcesHtml .= '<div class="min-w-0 break-words [overflow-wrap:anywhere]">• <a href="' . ne_esc($vs['url']) . '" target="_blank" rel="noopener noreferrer" class="text-gold hover:underline break-words [overflow-wrap:anywhere]">' . ne_esc($vs['label']) . ' ↗</a></div>';
                } else {
                    $sourcesHtml .= '<div class="min-w-0 break-words [overflow-wrap:anywhere]">• ' . ne_esc($vs['label']) . '</div>';
                }
            }
            $html = ne_replace_cb(
                '/<div id="art-sources-list" class="hidden ([^"]*)"><\/div>/',
                static fn(array $cm): string => '<div id="art-sources-list" class="' . $cm[1] . '">' . $sourcesHtml . '</div>',
                $html
            );
        }
    }

    // Maladaptive Daydreaming non-clinical research note
    if ($category === 'Maladaptive Daydreaming') {
        $html = ne_replace_cb(
            '/<div id="art-md-note" class="hidden ([^"]*)">/',
            static fn(array $cm): string => '<div id="art-md-note" class="' . $cm[1] . '">',
            $html
        );
    }

    // AI-Assistance Disclosure for composite stories
    if ($storyType === 'composite') {
        $html = ne_replace_cb(
            '/<p id="art-ai-disclosure" class="hidden ([^"]*)">/',
            static fn(array $cm): string => '<p id="art-ai-disclosure" class="' . $cm[1] . '">',
            $html
        );
    }

    // Resonance count
    $resonances = (int)($article['resonances'] ?? 0);
    if ($resonances > 0) {
        $html = ne_replace_cb(
            '/<span id="art-resonate-count"([^>]*)>Be the first<\/span>/',
            static fn(array $cm): string => '<span id="art-resonate-count"' . $cm[1] . '>(' . $resonances . ')</span>',
            $html
        );
    }

    // Related stories ("Continue Reading") for internal crawl linking
    $artIdEnc = rawurlencode((string)($article['id'] ?? ''));
    $catEnc = rawurlencode($category);
    $relatedRows = ne_supabase_get(
        "articles?select=id,slug,story_type,lightly_edited,title,category,read_time,date,resonances,image,excerpt&status=eq.Published&category=eq.{$catEnc}&id=neq.{$artIdEnc}&order=sort_order.asc&limit=2",
        60
    ) ?? [];
    if (count($relatedRows) > 0) {
        $relHtml = '';
        foreach ($relatedRows as $rRow) {
            if (is_array($rRow)) {
                $relHtml .= ne_story_card_html($rRow);
            }
        }
        $html = ne_replace_cb(
            '/<div id="art-related-grid"([^>]*)><\/div>/',
            static fn(array $cm): string => '<div id="art-related-grid"' . $cm[1] . '>' . $relHtml . '</div>',
            $html
        );
    }

    // Hydrate client state immediately so brand-new stories never flicker before Supabase JS loads
    $html = ne_inject_ssr_payload($html, ['article' => $article]);

    http_response_code(200);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-cache, must-revalidate');
    echo $html;
    exit;
}

// -------------------------------------------------------------------------
// CASE 3: Custom Public Page Route (/page/<slug>) — Full SSR + SEO + 404
// -------------------------------------------------------------------------
if (preg_match('#^/page/([^/]+)$#', $cleanPath, $m)) {
    $requestedSlug = rawurldecode($m[1]);
    if (!preg_match('/^[a-zA-Z0-9_-]{1,120}$/', $requestedSlug)) {
        ne_render_404($html, $cleanPath);
    }

    $enc = rawurlencode($requestedSlug);
    $rows = ne_supabase_get(
        "custom_pages?select=id,title,slug,eyebrow,body,show_in_nav,updated_at,created_at&slug=eq.{$enc}&limit=1",
        60
    );

    $page = (is_array($rows) && isset($rows[0]) && is_array($rows[0])) ? $rows[0] : null;
    if ($page === null) {
        ne_render_404($html, $cleanPath);
    }

    $pageSlug = trim((string)($page['slug'] ?? $requestedSlug));
    $canonicalUrl = $baseUrl . '/page/' . rawurlencode($pageSlug);
    $rawTitle = trim((string)($page['title'] ?? 'NoEntity'));
    $pageTitle = $rawTitle . ' — NoEntity.';
    $rawBody = (string)($page['body'] ?? '');
    $eyebrow = trim((string)($page['eyebrow'] ?? ''));
    $seoDesc = ne_truncate_text($rawBody, 155) ?: 'A quiet literary reflection on NoEntity.';
    $defaultImg = $baseUrl . '/images/photo-hero.jpg';

    $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        'name' => $pageTitle,
        'url' => $canonicalUrl,
        'description' => $seoDesc,
        'isPartOf' => [
            '@type' => 'WebSite',
            'name' => 'NoEntity.',
            'url' => $baseUrl,
        ],
    ];
    $isoModified = ne_parse_iso_datetime((string)($page['updated_at'] ?? ''), (string)($page['created_at'] ?? ''));
    if ($isoModified !== null) {
        $jsonLd['dateModified'] = $isoModified;
    }

    $html = ne_apply_head_seo($html, $pageTitle, $seoDesc, $canonicalUrl, 'website', $defaultImg, $jsonLd, false);
    $html = ne_activate_view($html, 'custom');

    if ($eyebrow !== '') {
        $html = ne_replace_cb(
            '/<span id="custom-page-eyebrow"([^>]*)><\/span>/',
            static fn(array $cm): string => '<span id="custom-page-eyebrow"' . $cm[1] . '>' . ne_esc($eyebrow) . '</span>',
            $html
        );
    } else {
        $html = ne_replace_cb(
            '/<span id="custom-page-eyebrow" class="([^"]*)"><\/span>/',
            static fn(array $cm): string => '<span id="custom-page-eyebrow" class="hidden ' . $cm[1] . '"></span>',
            $html
        );
    }

    $html = ne_replace_cb(
        '/<h1 id="custom-page-title"([^>]*)><\/h1>/',
        static fn(array $cm): string => '<h1 id="custom-page-title"' . $cm[1] . '>' . ne_esc($rawTitle) . '</h1>',
        $html
    );

    $rawParas = preg_split('/\n\s*\n/', trim($rawBody)) ?: [];
    $bodyHtml = '';
    foreach ($rawParas as $p) {
        $trimmed = trim((string)$p);
        if ($trimmed === '') {
            continue;
        }
        $escaped = str_replace("\n", '<br>', ne_esc(str_replace("\r\n", "\n", $trimmed)));
        $bodyHtml .= '<p>' . $escaped . '</p>';
    }
    $html = ne_replace_cb(
        '/<div id="custom-page-body"([^>]*)><\/div>/',
        static fn(array $cm): string => '<div id="custom-page-body"' . $cm[1] . '>' . $bodyHtml . '</div>',
        $html
    );

    $html = ne_inject_ssr_payload($html, ['customPage' => $page]);

    http_response_code(200);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-cache, must-revalidate');
    echo $html;
    exit;
}

// -------------------------------------------------------------------------
// CASE 4: Any Unknown Path -> Proper HTTP 404 Status & View
// -------------------------------------------------------------------------
ne_render_404($html, $cleanPath);
