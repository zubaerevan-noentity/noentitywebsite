<?php
declare(strict_types=1);

$baseUrl = 'https://noentity.com';
$reqPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$cleanPath = '/' . trim((string)$reqPath, '/');
if ($cleanPath === '') {
    $cleanPath = '/';
}

// Handle RFC 8058 One-Click Unsubscribe POST (e.g. Gmail / Yahoo top-bar Unsubscribe button)
if ($cleanPath === '/unsubscribe' && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')) {
    $qEmail = strtolower(trim((string)($_GET['email'] ?? $_POST['email'] ?? '')));
    $qToken = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
    if ($qEmail !== '' && filter_var($qEmail, FILTER_VALIDATE_EMAIL)) {
        $sbUrl = 'https://rqhietumhzskimplzzxr.supabase.co/rest/v1/rpc/unsubscribe_member';
        $sbKey = 'sb_publishable_MMZrkTloxyWNr0IE2UIJQA_bz_sc47i';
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

$routes = [
    '/explore' => [
        'title' => 'Explore Experiences — NoEntity.',
        'desc' => 'Explore quiet chapters of unspoken human inner experience and find words for what you carry.',
        'type' => 'website',
        'schemaType' => 'WebPage',
    ],
    '/stories' => [
        'title' => 'Stories Archive — NoEntity.',
        'desc' => 'Long-form literary reflections and quiet research context across chapters of inner life.',
        'type' => 'website',
        'schemaType' => 'CollectionPage',
    ],
    '/about' => [
        'title' => 'About — NoEntity.',
        'desc' => 'Why NoEntity exists: a quiet, non-clinical space for unspoken inner experiences.',
        'type' => 'website',
        'schemaType' => 'AboutPage',
    ],
    '/about-our-stories' => [
        'title' => 'How our stories are made — NoEntity.',
        'desc' => 'How NoEntity creates composite stories from published research and shared experiences with AI assistance, and how founder and reader stories are marked.',
        'type' => 'website',
        'schemaType' => 'WebPage',
    ],
    '/founders-story' => [
        'title' => 'I Built This Place Because I Needed It Too — NoEntity.',
        'desc' => 'The founder of NoEntity on living two lives, finding out they were not alone, and why this quiet place exists.',
        'type' => 'article',
        'schemaType' => 'Article',
        'headline' => 'I Built This Place Because I Needed It Too',
        'author' => 'The founder of NoEntity',
    ],
    '/subscribe' => [
        'title' => 'The Quiet Letter — NoEntity.',
        'desc' => 'Join NoEntity free to receive thoughtful essays and The Quiet Letter from insider@noentity.com.',
        'type' => 'website',
        'schemaType' => 'WebPage',
    ],
    '/unsubscribe' => [
        'title' => 'Unsubscribe — NoEntity.',
        'desc' => 'Unsubscribe quietly from The Quiet Letter anytime.',
        'type' => 'website',
        'schemaType' => 'WebPage',
    ],
    '/contact' => [
        'title' => 'Contact — NoEntity.',
        'desc' => 'Write quietly to the NoEntity editorial desk at hello@noentity.com.',
        'type' => 'website',
        'schemaType' => 'ContactPage',
    ],
    '/privacy' => [
        'title' => 'Privacy Policy — NoEntity.',
        'desc' => 'How NoEntity collects, stores, and protects the minimal information you share.',
        'type' => 'website',
        'schemaType' => 'WebPage',
    ],
    '/terms' => [
        'title' => 'Terms & Conditions — NoEntity.',
        'desc' => 'Terms of use, non-clinical disclaimer, and anonymous submission guidelines for NoEntity.',
        'type' => 'website',
        'schemaType' => 'WebPage',
    ],
];

$html = @file_get_contents(__DIR__ . '/index.html');
if ($html === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Application entry file not found.';
    exit;
}

if (isset($routes[$cleanPath])) {
    $meta = $routes[$cleanPath];
    $canonical = $baseUrl . $cleanPath;
    $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $html = preg_replace('/<title>.*?<\/title>/s', '<title>' . $e($meta['title']) . '</title>', $html, 1);
    $html = preg_replace('/<meta name="description" content="[^"]*"\s*\/>/', '<meta name="description" content="' . $e($meta['desc']) . '" />', $html, 1);
    $html = preg_replace('/<link id="canonical-link" rel="canonical" href="[^"]*"\s*\/>/', '<link id="canonical-link" rel="canonical" href="' . $e($canonical) . '" />', $html, 1);
    $html = preg_replace('/<meta id="og-type" property="og:type" content="[^"]*"\s*\/>/', '<meta id="og-type" property="og:type" content="' . $e($meta['type']) . '" />', $html, 1);
    $html = preg_replace('/<meta id="og-title" property="og:title" content="[^"]*"\s*\/>/', '<meta id="og-title" property="og:title" content="' . $e($meta['title']) . '" />', $html, 1);
    $html = preg_replace('/<meta id="og-description" property="og:description" content="[^"]*"\s*\/>/', '<meta id="og-description" property="og:description" content="' . $e($meta['desc']) . '" />', $html, 1);
    $html = preg_replace('/<meta id="og-url" property="og:url" content="[^"]*"\s*\/>/', '<meta id="og-url" property="og:url" content="' . $e($canonical) . '" />', $html, 1);
    $html = preg_replace('/<meta id="tw-title" name="twitter:title" content="[^"]*"\s*\/>/', '<meta id="tw-title" name="twitter:title" content="' . $e($meta['title']) . '" />', $html, 1);
    $html = preg_replace('/<meta id="tw-description" name="twitter:description" content="[^"]*"\s*\/>/', '<meta id="tw-description" name="twitter:description" content="' . $e($meta['desc']) . '" />', $html, 1);

    if ($meta['schemaType'] === 'Article') {
        $jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $meta['headline'],
            'description' => $meta['desc'],
            'author' => ['@type' => 'Person', 'name' => $meta['author']],
            'publisher' => ['@type' => 'Organization', 'name' => 'NoEntity.', 'url' => $baseUrl],
            'mainEntityOfPage' => $canonical,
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

    $encodedLd = json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    if ($encodedLd !== false) {
        $html = preg_replace(
            '/<script id="jsonld-schema" type="application\/ld\+json">.*?<\/script>/s',
            '<script id="jsonld-schema" type="application/ld+json">' . $encodedLd . '</script>',
            $html,
            1
        );
    }

    // Pre-activate the matching view section in initial HTML (zero home-page flash or stale-cache fallback)
    $viewId = ltrim($cleanPath, '/');
    $html = str_replace('<section id="view-home" class="page-view">', '<section id="view-home" class="page-view hidden">', $html);
    $html = preg_replace(
        '/<section id="view-' . preg_quote($viewId, '/') . '" class="page-view\s+hidden\b/',
        '<section id="view-' . $viewId . '" class="page-view',
        $html,
        1
    );

    if ($cleanPath === '/unsubscribe') {
        $prefillEmail = trim((string)($_GET['email'] ?? ''));
        $prefillToken = trim((string)($_GET['token'] ?? ''));
        if ($prefillEmail !== '') {
            $html = str_replace(
                'id="unsub-email"',
                'id="unsub-email" value="' . $e($prefillEmail) . '"',
                $html
            );
        }
        if ($prefillToken !== '') {
            $html = str_replace(
                'id="unsub-token"',
                'id="unsub-token" value="' . $e($prefillToken) . '"',
                $html
            );
        }
    }
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');
echo $html;
