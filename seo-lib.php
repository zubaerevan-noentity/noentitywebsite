<?php
declare(strict_types=1);

// Prevent direct HTTP access to this internal library file
if (basename((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'seo-lib.php') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Forbidden';
    exit;
}

const NOENTITY_BASE_URL = 'https://noentity.com';
const NOENTITY_DEFAULT_SB_URL = 'https://rqhietumhzskimplzzxr.supabase.co';
const NOENTITY_DEFAULT_SB_KEY = 'sb_publishable_MMZrkTloxyWNr0IE2UIJQA_bz_sc47i';

function ne_load_env_file(string $path): array {
    $vars = [];
    if (!is_file($path) || !is_readable($path)) {
        return $vars;
    }
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return $vars;
    }
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }
        $pos = strpos($trimmed, '=');
        if ($pos === false) {
            continue;
        }
        $k = trim(substr($trimmed, 0, $pos));
        $v = trim(substr($trimmed, $pos + 1));
        if ((str_starts_with($v, '"') && str_ends_with($v, '"')) || (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
            $v = substr($v, 1, -1);
        }
        if ($k !== '') {
            $vars[$k] = $v;
        }
    }
    return $vars;
}

function ne_supabase_config(): array {
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $env = array_merge(
        ne_load_env_file(__DIR__ . '/.env'),
        ne_load_env_file(dirname(__DIR__) . '/.env')
    );
    $url = rtrim((string)($env['PUBLIC_SUPABASE_URL'] ?? getenv('PUBLIC_SUPABASE_URL') ?: NOENTITY_DEFAULT_SB_URL), '/');
    $key = (string)($env['PUBLIC_SUPABASE_ANON_KEY'] ?? getenv('PUBLIC_SUPABASE_ANON_KEY') ?: NOENTITY_DEFAULT_SB_KEY);
    $cfg = ['url' => $url, 'key' => $key];
    return $cfg;
}

function ne_esc(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ne_esc_xml(string $s): string {
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ne_truncate_text(string $text, int $maxChars = 160): string {
    $clean = (string)preg_replace('/\s+/u', ' ', trim($text));
    if ($clean === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($clean, 'UTF-8') <= $maxChars) {
            return $clean;
        }
        return rtrim(mb_substr($clean, 0, max(1, $maxChars - 3), 'UTF-8')) . '...';
    }
    if (strlen($clean) <= $maxChars) {
        return $clean;
    }
    return rtrim(substr($clean, 0, max(1, $maxChars - 3))) . '...';
}

function ne_slugify(string $str): string {
    $lower = strtolower($str);
    $clean = str_replace(["'", "\xE2\x80\x99"], '', $lower);
    $slug = (string)preg_replace('/[^a-z0-9]+/', '-', $clean);
    $slug = trim($slug, '-');
    return substr($slug, 0, 80);
}

function ne_normalize_story_type(mixed $val): string {
    $v = strtolower(trim((string)($val ?? '')));
    if ($v === 'founder' || $v === 'reader') {
        return $v;
    }
    return 'composite';
}

function ne_data_image_ext(string $raw): ?string {
    if (preg_match('#^data:image/(png|jpe?g|webp|gif);base64,#i', $raw, $m)) {
        $ext = strtolower($m[1]);
        return $ext === 'jpeg' ? 'jpg' : $ext;
    }
    return null;
}

function ne_resolve_relative_asset(string $url, string $mediaType = '', string $mediaKey = ''): string {
    $raw = trim($url);
    if ($raw === '') {
        return '/images/photo-rain.jpg';
    }
    $dataExt = ne_data_image_ext($raw);
    if ($dataExt !== null) {
        if ($mediaType !== '' && $mediaKey !== '' && preg_match('/^[a-zA-Z0-9_-]{1,140}$/', $mediaKey)) {
            return '/media/' . $mediaType . '/' . $mediaKey . '.' . $dataExt;
        }
        return $raw;
    }
    if (preg_match('/^https?:\/\//i', $raw)) {
        return $raw;
    }
    if (str_starts_with($raw, '/images/')) {
        return $raw;
    }
    if (str_starts_with($raw, 'images/')) {
        return '/' . $raw;
    }
    return '/images/photo-rain.jpg';
}

function ne_resolve_absolute_image(string $url, string $mediaType = '', string $mediaKey = ''): string {
    $raw = trim($url);
    if ($raw === '') {
        return NOENTITY_BASE_URL . '/images/photo-hero.jpg';
    }
    $dataExt = ne_data_image_ext($raw);
    if ($dataExt !== null) {
        if ($mediaType !== '' && $mediaKey !== '' && preg_match('/^[a-zA-Z0-9_-]{1,140}$/', $mediaKey)) {
            return NOENTITY_BASE_URL . '/media/' . $mediaType . '/' . $mediaKey . '.' . $dataExt;
        }
        return NOENTITY_BASE_URL . '/images/photo-hero.jpg';
    }
    if (preg_match('/^https?:\/\//i', $raw)) {
        return $raw;
    }
    $rel = ne_resolve_relative_asset($raw);
    return NOENTITY_BASE_URL . (str_starts_with($rel, '/') ? $rel : '/' . $rel);
}

function ne_sanitize_external_url(mixed $url): string {
    $raw = trim((string)($url ?? ''));
    if ($raw === '') {
        return '';
    }
    if (!filter_var($raw, FILTER_VALIDATE_URL)) {
        return '';
    }
    $scheme = strtolower((string)parse_url($raw, PHP_URL_SCHEME));
    if ($scheme === 'https' || $scheme === 'http') {
        return $raw;
    }
    return '';
}

function ne_parse_iso_date(string ...$candidates): ?string {
    foreach ($candidates as $candidate) {
        $raw = trim($candidate);
        if ($raw === '') {
            continue;
        }
        $ts = strtotime($raw);
        if ($ts !== false && $ts > 946684800) {
            return gmdate('Y-m-d', $ts);
        }
    }
    return null;
}

function ne_parse_iso_datetime(string ...$candidates): ?string {
    foreach ($candidates as $candidate) {
        $raw = trim($candidate);
        if ($raw === '') {
            continue;
        }
        $ts = strtotime($raw);
        if ($ts !== false && $ts > 946684800) {
            return gmdate('c', $ts);
        }
    }
    return null;
}

/**
 * Perform a GET query against Supabase PostgREST with a fast temp-dir cache
 * and stale-on-error resilience so crawlers always receive fast, reliable responses.
 */
function ne_supabase_get(string $endpointWithQuery, int $ttlSeconds = 60): ?array {
    $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/noentity_seo_cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . '/sb_' . hash('sha256', $endpointWithQuery) . '.json';

    if ($ttlSeconds > 0 && is_file($cacheFile)) {
        $mtime = @filemtime($cacheFile);
        if ($mtime !== false && (time() - $mtime) < $ttlSeconds) {
            $cached = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($cached)) {
                return $cached;
            }
        }
    }

    $cfg = ne_supabase_config();
    $fullUrl = $cfg['url'] . '/rest/v1/' . ltrim($endpointWithQuery, '/');
    $headers = [
        'Accept: application/json',
        'apikey: ' . $cfg['key'],
        'Authorization: Bearer ' . $cfg['key'],
    ];

    $status = 0;
    $body = '';

    if (function_exists('curl_init')) {
        $ch = curl_init($fullUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        $resp = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $body = is_string($resp) ? $resp : '';
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 6,
                'ignore_errors' => true,
                'header' => implode("\r\n", $headers),
            ],
        ]);
        $resp = @file_get_contents($fullUrl, false, $ctx);
        if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0], $m)) {
            $status = (int)$m[1];
        }
        $body = is_string($resp) ? $resp : '';
    }

    if ($status >= 200 && $status < 300 && $body !== '') {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            @file_put_contents($cacheFile, $body, LOCK_EX);
            return $decoded;
        }
    }

    // Fallback to stale cache if Supabase is temporarily unreachable
    if (is_file($cacheFile)) {
        $stale = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($stale)) {
            return $stale;
        }
    }

    return null;
}

function ne_static_public_routes(): array {
    return [
        '/explore' => [
            'title' => 'Explore Experiences — NoEntity.',
            'desc' => 'Explore quiet chapters of unspoken human inner experience and find words for what you carry.',
            'type' => 'website',
            'schemaType' => 'WebPage',
            'priority' => '0.9',
        ],
        '/stories' => [
            'title' => 'Stories Archive — NoEntity.',
            'desc' => 'Long-form literary reflections and quiet research context across chapters of inner life.',
            'type' => 'website',
            'schemaType' => 'CollectionPage',
            'priority' => '0.9',
        ],
        '/founders-story' => [
            'title' => 'I Built This Place Because I Needed It Too — NoEntity.',
            'desc' => 'The founder of NoEntity on living two lives, finding out they were not alone, and why this quiet place exists.',
            'type' => 'article',
            'schemaType' => 'Article',
            'headline' => 'I Built This Place Because I Needed It Too',
            'author' => 'The founder of NoEntity',
            'priority' => '0.9',
        ],
        '/about-our-stories' => [
            'title' => 'How our stories are made — NoEntity.',
            'desc' => 'How NoEntity creates composite stories from published research and shared experiences with AI assistance, and how founder and reader stories are marked.',
            'type' => 'website',
            'schemaType' => 'WebPage',
            'priority' => '0.8',
        ],
        '/about' => [
            'title' => 'About — NoEntity.',
            'desc' => 'Why NoEntity exists: a quiet, non-clinical space for unspoken inner experiences.',
            'type' => 'website',
            'schemaType' => 'AboutPage',
            'priority' => '0.7',
        ],
        '/subscribe' => [
            'title' => 'The Quiet Letter — NoEntity.',
            'desc' => 'Join NoEntity free to receive thoughtful essays and The Quiet Letter from insider@noentity.com.',
            'type' => 'website',
            'schemaType' => 'WebPage',
            'priority' => '0.7',
        ],
        '/unsubscribe' => [
            'title' => 'Unsubscribe — NoEntity.',
            'desc' => 'Unsubscribe quietly from The Quiet Letter anytime.',
            'type' => 'website',
            'schemaType' => 'WebPage',
            'noindex' => true,
        ],
        '/contact' => [
            'title' => 'Contact — NoEntity.',
            'desc' => 'Write quietly to the NoEntity editorial desk at hello@noentity.com.',
            'type' => 'website',
            'schemaType' => 'ContactPage',
            'priority' => '0.7',
        ],
        '/privacy' => [
            'title' => 'Privacy Policy — NoEntity.',
            'desc' => 'How NoEntity collects, stores, and protects the minimal information you share.',
            'type' => 'website',
            'schemaType' => 'WebPage',
            'priority' => '0.6',
        ],
        '/terms' => [
            'title' => 'Terms & Conditions — NoEntity.',
            'desc' => 'Terms of use, non-clinical disclaimer, and anonymous submission guidelines for NoEntity.',
            'type' => 'website',
            'schemaType' => 'WebPage',
            'priority' => '0.6',
        ],
    ];
}

function ne_reader_story_label(array $article): string {
    return !empty($article['lightly_edited'])
        ? 'Shared by a reader · lightly edited for clarity'
        : 'Shared by a reader';
}

function ne_story_card_html(array $a): string {
    $slug = trim((string)($a['slug'] ?? '')) ?: ne_slugify((string)($a['title'] ?? '')) ?: trim((string)($a['id'] ?? ''));
    $href = '/stories/' . rawurlencode($slug);
    $st = ne_normalize_story_type($a['story_type'] ?? 'composite');
    $labelHtml = '';
    if ($st === 'composite') {
        $labelHtml = '<p class="text-[11px] text-secondary leading-snug">Composite story · inspired by research and experiences many people share</p>';
    } elseif ($st === 'reader') {
        $labelHtml = '<p class="text-[11px] text-secondary leading-snug">' . ne_esc(ne_reader_story_label($a)) . '</p>';
    }
    $resCount = (int)($a['resonances'] ?? 0);
    $resTxt = $resCount <= 0 ? 'Be the first' : (string)$resCount;
    $imgSrc = ne_resolve_relative_asset((string)($a['image'] ?? ''), 'story', $slug);
    $title = (string)($a['title'] ?? '');
    $category = (string)($a['category'] ?? 'Overthinking');
    $readTime = (string)($a['read_time'] ?? '7 min read');
    $excerpt = (string)($a['excerpt'] ?? '');
    $date = (string)($a['date'] ?? '');

    return '<article class="group flex flex-col rounded-2xl overflow-hidden bg-surface/45 border border-hairline hover:border-[var(--accent-gold)]/50 transition-all">'
        . '<a href="' . ne_esc($href) . '" onclick="return routeClick(event, \'' . ne_esc($href) . '\')" class="flex-1 flex flex-col">'
        . '<div class="aspect-[16/10] overflow-hidden img-fallback-bg">'
        . '<img src="' . ne_esc($imgSrc) . '" loading="lazy" decoding="async" onerror="handleImgFallback(this)" alt="' . ne_esc($title) . '" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700" />'
        . '</div>'
        . '<div class="p-6 flex-1 flex flex-col justify-between space-y-4">'
        . '<div class="space-y-2.5">'
        . '<div class="flex items-center justify-between text-[10px] uppercase tracking-[0.2em] text-gold">'
        . '<span>' . ne_esc($category) . '</span>'
        . '<span class="text-secondary">' . ne_esc($readTime) . '</span>'
        . '</div>'
        . '<h3 class="font-display text-2xl text-primary leading-snug group-hover:text-gold transition-colors">' . ne_esc($title) . '</h3>'
        . $labelHtml
        . '<p class="text-xs text-secondary leading-relaxed line-clamp-3">' . ne_esc($excerpt) . '</p>'
        . '</div>'
        . '<div class="pt-3 border-t border-hairline flex items-center justify-between text-[11px] text-secondary">'
        . '<span>' . ne_esc($date) . '</span>'
        . '<span class="text-gold">✦ ' . ne_esc($resTxt) . '</span>'
        . '</div>'
        . '</div>'
        . '</a>'
        . '</article>';
}
