<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

// Allow same-origin browser requests from noentity.com
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $host = parse_url($origin, PHP_URL_HOST) ?: '';
    $allowedHosts = ['noentity.com', 'www.noentity.com', '127.0.0.1', 'localhost'];
    if (!in_array(strtolower($host), $allowedHosts, true)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'forbidden_origin']);
        exit;
    }
}

$rawBody = file_get_contents('php://input');
$input = json_decode((string)$rawBody, true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_json']);
    exit;
}

// Silent honeypot rejection
if (trim((string)($input['website_url'] ?? '')) !== '') {
    echo json_encode(['ok' => true]);
    exit;
}

$email = strtolower(trim((string)($input['email'] ?? '')));
if (strlen($email) < 5 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_email']);
    exit;
}

// Lightweight per-IP rate limiting (max 6 subscribe attempts per 15 minutes)
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$rateFile = rtrim(sys_get_temp_dir(), '/\\') . '/noentity_sub_rl_' . hash('sha256', $ip) . '.json';
$now = time();
$window = 900;
$timestamps = [];
if (is_file($rateFile)) {
    $stored = json_decode((string)@file_get_contents($rateFile), true);
    if (is_array($stored)) {
        $timestamps = array_values(array_filter($stored, static fn($t) => is_int($t) && ($now - $t) < $window));
    }
}
if (count($timestamps) >= 6) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'rate_limited']);
    exit;
}
$timestamps[] = $now;
@file_put_contents($rateFile, json_encode($timestamps), LOCK_EX);

// Load server-side .env values cleanly without exposing secrets
function loadEnvFile(string $path): array {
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

$env = array_merge(
    loadEnvFile(dirname(__DIR__) . '/.env'),
    loadEnvFile(dirname(__DIR__, 2) . '/.env')
);

$supabaseUrl = rtrim((string)($env['PUBLIC_SUPABASE_URL'] ?? getenv('PUBLIC_SUPABASE_URL') ?: 'https://rqhietumhzskimplzzxr.supabase.co'), '/');
$supabaseKey = (string)($env['PUBLIC_SUPABASE_ANON_KEY'] ?? getenv('PUBLIC_SUPABASE_ANON_KEY') ?: 'sb_publishable_MMZrkTloxyWNr0IE2UIJQA_bz_sc47i');
$resendKey   = trim((string)($env['RESEND_API_KEY'] ?? getenv('RESEND_API_KEY') ?: ''));

function postJson(string $url, array $headers, array $payload): array {
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
            CURLOPT_POSTFIELDS => $body,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $code, 'body' => is_string($resp) ? $resp : ''];
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'timeout' => 10,
            'ignore_errors' => true,
            'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
            'content' => $body,
        ],
    ]);
    $resp = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $http_response_header[0], $m)) {
        $code = (int)$m[1];
    }
    return ['status' => $code, 'body' => is_string($resp) ? $resp : ''];
}

// 1. Save subscriber in Supabase via public.subscribe_member RPC
$rpcResp = postJson(
    $supabaseUrl . '/rest/v1/rpc/subscribe_member',
    ['apikey: ' . $supabaseKey, 'Authorization: Bearer ' . $supabaseKey],
    ['p_email' => $email]
);

$rpcData = json_decode($rpcResp['body'], true);
if ($rpcResp['status'] < 200 || $rpcResp['status'] >= 300 || !is_array($rpcData) || empty($rpcData['ok'])) {
    http_response_code(502);
    echo json_encode(['ok' => false, 'error' => 'subscribe_save_failed']);
    exit;
}

// 2. Send Welcome Email via Resend ONLY for brand-new subscribers when RESEND_API_KEY is configured
$isNew = !empty($rpcData['is_new']);
$token = (string)($rpcData['unsubscribe_token'] ?? '');

if ($isNew && $resendKey !== '') {
    $unsubUrl = 'https://noentity.com/unsubscribe?email=' . rawurlencode($email);
    if ($token !== '') {
        $unsubUrl .= '&token=' . rawurlencode($token);
    }
    $safeUnsubHref = htmlspecialchars($unsubUrl, ENT_QUOTES, 'UTF-8');

    $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:32px 16px;background-color:#10131C;color:#F4F1EA;font-family:Georgia,serif;line-height:1.8;">
  <div style="max-width:560px;margin:0 auto;background-color:#191D28;border:1px solid rgba(244,241,234,0.1);border-radius:18px;padding:36px 28px;">
    <p style="margin:0 0 18px 0;font-family:system-ui,-apple-system,sans-serif;font-size:11px;letter-spacing:0.22em;text-transform:uppercase;color:#C5A989;">NoEntity · The Quiet Letter</p>
    <h1 style="margin:0 0 20px 0;font-size:28px;font-weight:400;line-height:1.25;color:#F4F1EA;">You are not the only one.</h1>
    <p style="margin:0 0 16px 0;font-size:16px;color:#D8D5CE;">Thank you for joining NoEntity quietly.</p>
    <p style="margin:0 0 16px 0;font-size:16px;color:#D8D5CE;">Every story here stays free to read. From time to time, we will send <strong style="color:#F4F1EA;font-weight:500;">The Quiet Letter</strong> from <span style="color:#C5A989;">insider@noentity.com</span>—calm essays on overthinking, vivid inner worlds, and the unspoken experiences many people carry alone.</p>
    <p style="margin:0 0 24px 0;font-size:16px;color:#D8D5CE;">While you are here, two quiet places to begin:</p>
    <p style="margin:0 0 10px 0;font-family:system-ui,-apple-system,sans-serif;font-size:14px;">
      <a href="https://noentity.com/explore" style="color:#C5A989;text-decoration:underline;">Explore the 10 Chapters →</a>
    </p>
    <p style="margin:0 0 28px 0;font-family:system-ui,-apple-system,sans-serif;font-size:14px;">
      <a href="https://noentity.com/founders-story" style="color:#C5A989;text-decoration:underline;">Read why NoEntity was built →</a>
    </p>
    <hr style="border:none;border-top:1px solid rgba(244,241,234,0.1);margin:24px 0;" />
    <p style="margin:0 0 8px 0;font-family:system-ui,-apple-system,sans-serif;font-size:12px;line-height:1.6;color:#A3A5AE;">NoEntity is a non-clinical literary publication, not therapy or medical advice. If you are struggling or in crisis, please reach out to a qualified professional or a local helpline.</p>
    <p style="margin:0;font-family:system-ui,-apple-system,sans-serif;font-size:12px;line-height:1.6;color:#A3A5AE;">Sent by NoEntity (insider@noentity.com · Questions: <a href="mailto:hello@noentity.com" style="color:#C5A989;">hello@noentity.com</a>)<br /><a href="{$safeUnsubHref}" style="color:#A3A5AE;text-decoration:underline;">Unsubscribe in one click</a></p>
  </div>
</body>
</html>
HTML;

    $textBody = "You are not the only one.\n\n"
        . "Thank you for joining NoEntity quietly.\n\n"
        . "Every story here stays free to read. From time to time, we will send The Quiet Letter from insider@noentity.com — calm essays on overthinking, vivid inner worlds, and the unspoken experiences many people carry alone.\n\n"
        . "Explore the 10 Chapters: https://noentity.com/explore\n"
        . "Read why NoEntity was built: https://noentity.com/founders-story\n\n"
        . "---\n"
        . "NoEntity is a non-clinical literary publication, not therapy or medical advice. If you are struggling or in crisis, please reach out to a qualified professional or a local helpline.\n"
        . "Sent by NoEntity (insider@noentity.com · Contact: hello@noentity.com)\n"
        . "Unsubscribe anytime: {$unsubUrl}\n";

    postJson(
        'https://api.resend.com/emails',
        ['Authorization: Bearer ' . $resendKey],
        [
            'from' => 'NoEntity <insider@noentity.com>',
            'to' => [$email],
            'reply_to' => 'hello@noentity.com',
            'subject' => 'Welcome to NoEntity — you are not the only one.',
            'headers' => [
                'List-Unsubscribe' => '<' . $unsubUrl . '>',
            ],
            'html' => $htmlBody,
            'text' => $textBody,
        ]
    );
}

echo json_encode(['ok' => true]);
