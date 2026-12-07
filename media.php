<?php
declare(strict_types=1);

require_once __DIR__ . '/seo-lib.php';

$type = strtolower(trim((string)($_GET['type'] ?? '')));
$key  = trim((string)($_GET['key'] ?? ''));

if (!in_array($type, ['story', 'chapter'], true) || !preg_match('/^[a-zA-Z0-9_-]{1,140}$/', $key)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Not Found';
    exit;
}

$enc = rawurlencode($key);
$rawImg = '';

if ($type === 'story') {
    $rows = ne_supabase_get(
        "articles?select=image&status=eq.Published&or=(slug.eq.{$enc},id.eq.{$enc})&limit=1",
        60
    );
    if (is_array($rows) && isset($rows[0]['image'])) {
        $rawImg = trim((string)$rows[0]['image']);
    }
} else {
    $rows = ne_supabase_get(
        "chapters?select=cover&id=eq.{$enc}&limit=1",
        60
    );
    if (is_array($rows) && isset($rows[0]['cover'])) {
        $rawImg = trim((string)$rows[0]['cover']);
    }
}

if ($rawImg === '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Image Not Found';
    exit;
}

if (preg_match('#^data:(image/(?:png|jpe?g|webp|gif));base64,(.+)$#is', $rawImg, $m)) {
    $mime = strtolower($m[1]);
    if ($mime === 'image/jpg') {
        $mime = 'image/jpeg';
    }
    $binary = base64_decode($m[2], true);
    if (!is_string($binary) || $binary === '') {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Invalid Image Data';
        exit;
    }
    $etag = '"' . substr( hash('sha256', $binary), 0, 24 ) . '"';
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }
    http_response_code(200);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen($binary));
    header('Cache-Control: public, max-age=86400, stale-while-revalidate=604800');
    header('ETag: ' . $etag);
    echo $binary;
    exit;
}

// If the row actually references a standard URL or local /images/ file, redirect cleanly
$target = ne_resolve_absolute_image($rawImg);
header('Location: ' . $target, true, 302);
exit;
