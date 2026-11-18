<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

/**
 * Send a JSON response and terminate execution.
 */
function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Read an environment variable across getenv, $_ENV, and $_SERVER.
 */
function envVal(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return trim((string) $val);
    }
    if (!empty($_ENV[$key])) {
        return trim((string) $_ENV[$key]);
    }
    if (!empty($_SERVER[$key])) {
        return trim((string) $_SERVER[$key]);
    }
    return $default;
}

/**
 * Extract normalized hostname (lowercase, without port) from a URL or host header.
 */
function extractHost(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (str_contains($value, '://')) {
        $host = (string) (parse_url($value, PHP_URL_HOST) ?? '');
    } else {
        $host = explode(':', $value)[0];
    }
    return strtolower(trim($host));
}

/**
 * Resolve the client IP address behind Traefik / Coolify / Cloudflare proxies.
 */
function getClientIp(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0] : '',
        $_SERVER['HTTP_X_REAL_IP'] ?? '',
        $_SERVER['REMOTE_ADDR'] ?? '',
    ];

    foreach ($candidates as $candidate) {
        $ip = trim((string) $candidate);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
    }

    return 'unknown';
}

/**
 * Enforce a rolling 15-minute rate limit (max 5 submissions per IP).
 */
function checkRateLimit(string $ip, int $limit = 5, int $windowSeconds = 900): bool
{
    $hash = hash('sha256', $ip . date('Y-m-d'));
    $file = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'breathe_ratelimit_' . $hash . '.json';
    $now = time();

    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return true;
    }

    $allowed = true;
    if (flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $timestamps = [];
        if ($raw !== false && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $timestamps = array_values(array_filter(
                    $decoded,
                    static fn ($ts): bool => is_int($ts) && ($now - $ts) < $windowSeconds
                ));
            }
        }

        if (count($timestamps) >= $limit) {
            $allowed = false;
        } else {
            $timestamps[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($timestamps));
            fflush($fp);
        }

        flock($fp, LOCK_UN);
    }

    fclose($fp);
    return $allowed;
}

/**
 * Strip CR/LF control characters and trim whitespace to prevent header injection.
 */
function cleanSingleLine(mixed $value): string
{
    $str = is_string($value) ? $value : '';
    $str = str_replace(["\r", "\n", "\0"], ' ', $str);
    return trim($str);
}

/**
 * Compute UTF-8 string length safely.
 */
function textLength(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

// 1. Allow POST only
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'error' => 'Méthode non autorisée.']);
}

// 2. Origin / Referer check
$allowedHosts = ['breathe-studio.fr', 'www.breathe-studio.fr', 'localhost', '127.0.0.1'];

$currentHost = extractHost((string) ($_SERVER['HTTP_HOST'] ?? ''));
if ($currentHost !== '') {
    $allowedHosts[] = $currentHost;
}

$envAllowedOrigin = envVal('ALLOWED_ORIGIN');
if ($envAllowedOrigin !== '') {
    foreach (explode(',', $envAllowedOrigin) as $entry) {
        $h = extractHost($entry);
        if ($h !== '') {
            $allowedHosts[] = $h;
        }
    }
}
$allowedHosts = array_unique($allowedHosts);

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '') {
    $originHost = extractHost($origin);
    if ($originHost === '' || !in_array($originHost, $allowedHosts, true)) {
        respond(403, ['ok' => false, 'error' => 'Origine non autorisée.']);
    }
} elseif (!empty($_SERVER['HTTP_REFERER'])) {
    $refererHost = extractHost((string) $_SERVER['HTTP_REFERER']);
    if ($refererHost !== '' && !in_array($refererHost, $allowedHosts, true)) {
        respond(403, ['ok' => false, 'error' => 'Origine non autorisée.']);
    }
}

// 3. Parse JSON body or fallback to $_POST
$rawBody = file_get_contents('php://input');
$data = null;
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $data = $decoded;
    }
}
if ($data === null) {
    $data = $_POST;
}
if (!is_array($data)) {
    respond(400, ['ok' => false, 'error' => 'Requête invalide.']);
}

// 4. Honeypot anti-spam
$honeypot = trim((string) ($data['website'] ?? ''));
if ($honeypot !== '') {
    respond(200, ['ok' => true]);
}

// 5. Rate-limiting per hashed IP (5 requests per 15 min)
$clientIp = getClientIp();
if (!checkRateLimit($clientIp, 5, 900)) {
    respond(429, [
        'ok' => false,
        'error' => 'Trop de tentatives. Merci de patienter quelques minutes ou d\'écrire directement à contact@breathe-studio.fr.',
    ]);
}

// 6. Validate and sanitize fields
$name = cleanSingleLine($data['name'] ?? '');
$email = cleanSingleLine($data['email'] ?? '');
$budget = cleanSingleLine($data['budget'] ?? '');
$message = is_string($data['message'] ?? null) ? trim(str_replace("\0", '', $data['message'])) : '';

$nameLen = textLength($name);
if ($nameLen < 2 || $nameLen > 100) {
    respond(422, [
        'ok' => false,
        'error' => 'Merci d\'indiquer votre prénom (entre 2 et 100 caractères).',
    ]);
}

if ($email === '' || textLength($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    respond(422, [
        'ok' => false,
        'error' => 'Merci d\'indiquer une adresse e-mail valide.',
    ]);
}

if ($budget === '') {
    $budget = 'Non renseigné';
} elseif (textLength($budget) > 80) {
    respond(422, [
        'ok' => false,
        'error' => 'Le budget indiqué est trop long.',
    ]);
}

$messageLen = textLength($message);
if ($messageLen < 10 || $messageLen > 5000) {
    respond(422, [
        'ok' => false,
        'error' => 'Merci de décrire votre projet (entre 10 et 5 000 caractères).',
    ]);
}

// 7. Read Resend configuration from environment
$apiKey = envVal('RESEND_API_KEY');
if ($apiKey === '') {
    error_log('[contact.php] RESEND_API_KEY is missing in environment.');
    respond(500, [
        'ok' => false,
        'error' => 'Le service d\'envoi est temporairement indisponible. Écrivez-nous à contact@breathe-studio.fr.',
    ]);
}

$fromEmail = envVal('CONTACT_FROM_EMAIL', 'Breathe Studio <contact@breathe-studio.fr>');
$toEmail = envVal('CONTACT_TO_EMAIL', 'contact@breathe-studio.fr');

// 8. Build text & HTML email bodies
$subject = "Nouvelle demande de {$name} — Breathe Studio";

$textBody = implode("\n", [
    'Nouvelle demande depuis le formulaire breathe-studio.fr',
    str_repeat('-', 48),
    "Prénom : {$name}",
    "E-mail : {$email}",
    "Budget : {$budget}",
    '',
    'Projet :',
    $message,
]);

$safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeEmail = htmlspecialchars($email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeBudget = htmlspecialchars($budget, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

$htmlBody = <<<HTML
<!doctype html>
<html lang="fr">
  <body style="margin:0;padding:24px;background-color:#f6f6f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#18181b;">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;padding:32px;">
      <p style="margin:0 0 8px;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#71717a;">Breathe Studio — Nouveau message</p>
      <h1 style="margin:0 0 24px;font-size:20px;line-height:1.3;color:#18181b;">Nouvelle demande de {$safeName}</h1>
      <table style="width:100%;border-collapse:collapse;margin-bottom:24px;font-size:14px;">
        <tr>
          <td style="padding:10px 0;border-bottom:1px solid #f4f4f5;color:#71717a;width:110px;">Prénom</td>
          <td style="padding:10px 0;border-bottom:1px solid #f4f4f5;font-weight:600;">{$safeName}</td>
        </tr>
        <tr>
          <td style="padding:10px 0;border-bottom:1px solid #f4f4f5;color:#71717a;">E-mail</td>
          <td style="padding:10px 0;border-bottom:1px solid #f4f4f5;"><a href="mailto:{$safeEmail}" style="color:#18181b;">{$safeEmail}</a></td>
        </tr>
        <tr>
          <td style="padding:10px 0;border-bottom:1px solid #f4f4f5;color:#71717a;">Budget</td>
          <td style="padding:10px 0;border-bottom:1px solid #f4f4f5;">{$safeBudget}</td>
        </tr>
      </table>
      <p style="margin:0 0 8px;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#71717a;">Message</p>
      <div style="padding:16px;background:#fafafa;border:1px solid #f4f4f5;border-radius:8px;font-size:15px;line-height:1.6;color:#27272a;">
        {$safeMessage}
      </div>
    </div>
  </body>
</html>
HTML;

$payload = [
    'from' => $fromEmail,
    'to' => [$toEmail],
    'reply_to' => $email,
    'subject' => $subject,
    'text' => $textBody,
    'html' => $htmlBody,
];

// 9. Send via Resend API
$ch = curl_init('https://api.resend.com/emails');
if ($ch === false) {
    error_log('[contact.php] Failed to initialize cURL.');
    respond(502, [
        'ok' => false,
        'error' => 'L\'envoi a échoué. Vous pouvez écrire directement à contact@breathe-studio.fr.',
    ]);
}

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json',
        'Accept: application/json',
    ],
    CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
]);

$responseBody = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($responseBody === false || $httpCode < 200 || $httpCode >= 300) {
    error_log(sprintf(
        '[contact.php] Resend API error (HTTP %d): %s | %s',
        $httpCode,
        $curlError !== '' ? $curlError : 'no curl error',
        is_string($responseBody) ? $responseBody : 'empty response'
    ));
    respond(502, [
        'ok' => false,
        'error' => 'L\'envoi a échoué. Vous pouvez écrire directement à contact@breathe-studio.fr.',
    ]);
}

respond(200, ['ok' => true]);

