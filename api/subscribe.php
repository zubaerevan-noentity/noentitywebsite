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
if (strlen($email) < 5 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) || str_contains($email, '..')) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'invalid_email',
        'message' => 'Please enter a valid email address.',
    ]);
    exit;
}

$atPos = strrpos($email, '@');
$localPart = $atPos !== false ? substr($email, 0, $atPos) : '';
$domain = $atPos !== false ? substr($email, $atPos + 1) : '';
$tldPos = strrpos($domain, '.');
$tld = $tldPos !== false ? substr($domain, $tldPos + 1) : '';
$badTlds = ['con', 'cmo', 'ocm', 'comm', 'cm', 'om', 'local', 'invalid', 'test', 'localhost', 'example'];

if ($localPart === '' || $domain === '' || $tldPos === false || strlen($tld) < 2 || !ctype_alpha($tld) || in_array($tld, $badTlds, true)) {
    $hintMsg = in_array($tld, ['con', 'cmo', 'ocm', 'comm', 'cm', 'om'], true)
        ? 'That email ending looks mistyped (did you mean .com?). Please check your email address.'
        : 'Please enter a valid email address.';
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'invalid_email',
        'message' => $hintMsg,
    ]);
    exit;
}

$legitProviders = [
    'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'yahoo.ca', 'yahoo.in',
    'ymail.com', 'rocketmail.com', 'outlook.com', 'hotmail.com', 'hotmail.co.uk',
    'live.com', 'msn.com', 'icloud.com', 'me.com', 'mac.com', 'proton.me',
    'protonmail.com', 'aol.com', 'zoho.com', 'mail.com', 'email.com', 'gmx.com',
    'fastmail.com', 'hey.com', 'tuta.com', 'tutamail.com', 'noentity.com',
];

// Catch exact & fuzzy (1-2 char edit distance) typos of major email providers (e.g. gmil.com, gmaol.com, yaho.com)
$typoMap = [
    'gmil.com' => 'gmail.com', 'gmial.com' => 'gmail.com', 'gamil.com' => 'gmail.com',
    'gnail.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gmal.com' => 'gmail.com',
    'gmali.com' => 'gmail.com', 'gmaill.com' => 'gmail.com', 'gimail.com' => 'gmail.com',
    'gamail.com' => 'gmail.com', 'gmeil.com' => 'gmail.com', 'gmaiil.com' => 'gmail.com',
    'gmail.co' => 'gmail.com', 'yaho.com' => 'yahoo.com', 'yahooo.com' => 'yahoo.com',
    'yahoo.co' => 'yahoo.com', 'hotmial.com' => 'hotmail.com', 'hotmal.com' => 'hotmail.com',
    'outlok.com' => 'outlook.com', 'outllok.com' => 'outlook.com', 'iclod.com' => 'icloud.com',
];

$suggestedProvider = $typoMap[$domain] ?? null;
if ($suggestedProvider === null && !in_array($domain, $legitProviders, true)) {
    $majorTargets = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'icloud.com', 'protonmail.com'];
    foreach ($majorTargets as $target) {
        $dist = levenshtein($domain, $target);
        if ($dist >= 1 && ($dist === 1 || ($dist === 2 && strlen($domain) >= 8 && $domain[0] === $target[0]))) {
            $suggestedProvider = $target;
            break;
        }
    }
}

if ($suggestedProvider !== null) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'typo_domain',
        'message' => "Did you mean {$localPart}@{$suggestedProvider}? Please check your email spelling.",
    ]);
    exit;
}

// Block placeholder and disposable/temporary fake email domains
$blockedDomains = [
    'example.com', 'example.org', 'example.net', 'test.com', 'invalid.com',
    'mailinator.com', 'tempmail.com', 'temp-mail.org', '10minutemail.com',
    'guerrillamail.com', 'sharklasers.com', 'yopmail.com', 'trashmail.com',
    'maildrop.cc', 'dispostable.com', 'fakeinbox.com', 'getnada.com',
    'mohmal.com', 'throwawaymail.com',
];
if (in_array($domain, $blockedDomains, true)) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => 'unaccepted_domain',
        'message' => 'Please enter an active personal email address.',
    ]);
    exit;
}

// Deep DNS MX inspection: verify non-null, non-parked, resolving mail exchange servers
$asciiDomain = function_exists('idn_to_ascii') ? (idn_to_ascii($domain) ?: $domain) : $domain;
if (!in_array($asciiDomain, $legitProviders, true) && function_exists('dns_get_record')) {
    $mxRecords = @dns_get_record($asciiDomain, DNS_MX);
    $parkedMxPatterns = [
        'yaxmail.net', 'h-email.net', 'sedoparking.com', 'parkingcrew.net',
        'bodis.com', 'above.com', 'parklogic.com', 'nickstel.com', 'localhost',
    ];
    $hasValidMx = false;
    if (is_array($mxRecords)) {
        foreach ($mxRecords as $mx) {
            $target = strtolower(rtrim(trim((string)($mx['target'] ?? '')), '.'));
            if ($target === '' || $target === '0.0.0.0' || !str_contains($target, '.')) {
                continue;
            }
            $isParked = false;
            foreach ($parkedMxPatterns as $badMx) {
                if ($target === $badMx || str_ends_with($target, '.' . $badMx)) {
                    $isParked = true;
                    break;
                }
            }
            if ($isParked) {
                continue;
            }
            if (!function_exists('checkdnsrr') || @checkdnsrr($target . '.', 'A') || @checkdnsrr($target . '.', 'AAAA')) {
                $hasValidMx = true;
                break;
            }
        }
    }
    if (!$hasValidMx) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => 'unregistered_domain',
            'message' => 'This email domain cannot receive mail. Please enter a real, registered email address.',
        ]);
        exit;
    }
}

// Lightweight per-IP rate limiting (max 10 subscribe attempts per 15 minutes)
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
if (count($timestamps) >= 10) {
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
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>You found the room. Welcome to NoEntity.</title>
</head>
<body style="margin:0;padding:36px 16px;background-color:#10131C;color:#F4F1EA;font-family:Georgia,'Times New Roman',serif;line-height:1.85;-webkit-font-smoothing:antialiased;">
  <div style="max-width:560px;margin:0 auto;background-color:#191D28;border:1px solid rgba(244,241,234,0.1);border-radius:18px;padding:40px 28px;">
    <h1 style="margin:0 0 24px 0;font-size:26px;font-weight:400;line-height:1.35;color:#F4F1EA;">&ldquo;You are not the only one.&rdquo;</h1>

    <p style="margin:0 0 20px 0;font-size:16px;color:#DFDCD5;">Thank you for joining NoEntity, quietly.</p>

    <p style="margin:0 0 20px 0;font-size:16px;color:#DFDCD5;">We don&rsquo;t know what brought you here. Maybe a late-night search, maybe a feeling you could never quite put into words. Whatever it was, we&rsquo;re glad you stayed.</p>

    <p style="margin:0 0 22px 0;font-size:16px;color:#DFDCD5;">Every story here stays free to read. Now and then, we&rsquo;ll send you The Quiet Letter: a calm essay or a small reflection on overthinking, inner worlds, and the things many of us carry without saying a word. No noise. Nothing to answer. Nothing you have to keep up with.</p>

    <p style="margin:0 0 14px 0;font-size:16px;color:#DFDCD5;">If you&rsquo;d like somewhere to begin:</p>

    <p style="margin:0 0 10px 0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;font-size:14px;line-height:1.6;">
      <a href="https://noentity.com/explore" style="color:#C5A989;text-decoration:underline;">Explore our Chapters &rarr;</a>
    </p>
    <p style="margin:0 0 24px 0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;font-size:14px;line-height:1.6;">
      <a href="https://noentity.com/founders-story" style="color:#C5A989;text-decoration:underline;">Read why NoEntity was built &rarr;</a>
    </p>

    <p style="margin:0 0 22px 0;font-size:16px;color:#DFDCD5;">Take what helps, and leave the rest. If something here stays with you, you&rsquo;re always welcome to write back.</p>

    <p style="margin:0 0 28px 0;font-size:16px;color:#F4F1EA;">&mdash; NoEntity</p>

    <hr style="border:none;border-top:1px solid rgba(244,241,234,0.1);margin:28px 0 22px 0;" />

    <p style="margin:0 0 12px 0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;font-size:12px;line-height:1.65;color:#A3A5AE;">NoEntity is a non-clinical literary publication, not therapy or medical advice. If you are struggling or in crisis, please reach out to a qualified professional or a local helpline.</p>

    <p style="margin:0;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;font-size:12px;line-height:1.7;color:#A3A5AE;">Sent by NoEntity (insider@noentity.com &middot; Questions: <a href="mailto:hello@noentity.com" style="color:#C5A989;text-decoration:underline;">hello@noentity.com</a>)<br /><a href="{$safeUnsubHref}" style="color:#A3A5AE;text-decoration:underline;">Unsubscribe anytime</a></p>
  </div>
</body>
</html>
HTML;

    $textBody = "\"You are not the only one.\"\n\n"
        . "Thank you for joining NoEntity, quietly.\n\n"
        . "We don't know what brought you here. Maybe a late-night search, maybe a feeling you could never quite put into words. Whatever it was, we're glad you stayed.\n\n"
        . "Every story here stays free to read. Now and then, we'll send you The Quiet Letter: a calm essay or a small reflection on overthinking, inner worlds, and the things many of us carry without saying a word. No noise. Nothing to answer. Nothing you have to keep up with.\n\n"
        . "If you'd like somewhere to begin:\n\n"
        . "Explore our Chapters → https://noentity.com/explore\n"
        . "Read why NoEntity was built → https://noentity.com/founders-story\n\n"
        . "Take what helps, and leave the rest. If something here stays with you, you're always welcome to write back.\n\n"
        . "— NoEntity\n\n"
        . "---\n"
        . "NoEntity is a non-clinical literary publication, not therapy or medical advice. If you are struggling or in crisis, please reach out to a qualified professional or a local helpline.\n\n"
        . "Sent by NoEntity (insider@noentity.com · Questions: hello@noentity.com)\n"
        . "Unsubscribe anytime: {$unsubUrl}\n";

    postJson(
        'https://api.resend.com/emails',
        ['Authorization: Bearer ' . $resendKey],
        [
            'from' => 'NoEntity <insider@noentity.com>',
            'to' => [$email],
            'reply_to' => 'hello@noentity.com',
            'subject' => 'You found the room. Welcome to NoEntity.',
            'headers' => [
                'List-Unsubscribe' => '<' . $unsubUrl . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
            'html' => $htmlBody,
            'text' => $textBody,
        ]
    );
}

echo json_encode([
    'ok' => true,
    'already_subscribed' => !$isNew,
]);
