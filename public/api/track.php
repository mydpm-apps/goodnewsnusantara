<?php
/**
 * Good News Nusantara - Analytics Tracker API
 * Lightweight, asynchronous beacon for recording pageviews with country & device telemetry.
 */

// Bypass output buffering and run quickly
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/config.php';

// Only process POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'ignored']);
    exit();
}

// 1. Get client IP safely
function getVisitorIp() {
    $keys = [
        'HTTP_CF_CONNECTING_IP', // Cloudflare
        'HTTP_X_FORWARDED_FOR',  // Proxy / Load Balancer
        'HTTP_X_REAL_IP',
        'HTTP_CLIENT_IP',
        'REMOTE_ADDR'
    ];
    foreach ($keys as $k) {
        if (!empty($_SERVER[$k])) {
            $ipList = explode(',', $_SERVER[$k]);
            $ip = trim($ipList[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

$ip = getVisitorIp();
$userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

// Filter out obvious bots / crawlers to keep analytics accurate
$isBot = preg_match('/(bot|crawl|spider|slurp|facebookexternalhit|whatsapp|googlebot|bingbot|yahoo|duckduckgo|yandex|semrush|ahrefs)/i', $userAgent);
if ($isBot) {
    echo json_encode(['status' => 'bot_ignored']);
    exit();
}

// 2. Parse payload
$rawInput = file_get_contents('php://input');
$payload = json_decode($rawInput, true) ?: [];

$url = trim($payload['url'] ?? $_SERVER['HTTP_REFERER'] ?? '/');
$path = parse_url($url, PHP_URL_PATH) ?: '/';
$path = substr($path, 0, 255);

$articleId = !empty($payload['article_id']) ? substr(trim($payload['article_id']), 0, 100) : null;
$feedId    = !empty($payload['feed_id'])    ? substr(trim($payload['feed_id']), 0, 100)    : null;
$title     = !empty($payload['title'])      ? substr(trim($payload['title']), 0, 255)      : null;
$referrer  = !empty($payload['referrer'])   ? substr(trim($payload['referrer']), 0, 255)   : null;

// Device type
$device = 'desktop';
if (preg_match('/(tablet|ipad|playbook|silk)|(android(?!.*mobi))/i', $userAgent)) {
    $device = 'tablet';
} elseif (preg_match('/(mobile|iphone|ipod|blackberry|opera mini|iemobile|wpdesktop)/i', $userAgent)) {
    $device = 'mobile';
}

// 3. Resolve Country
// A. Try Cloudflare header
$countryCode = '';
$countryName = '';
if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
    $countryCode = strtoupper(trim($_SERVER['HTTP_CF_IPCOUNTRY']));
}

// Country code to name dictionary for top countries
$countryNames = [
    'ID' => 'Indonesia', 'MY' => 'Malaysia', 'SG' => 'Singapura', 'US' => 'Amerika Serikat',
    'GB' => 'Inggris Raya', 'AU' => 'Australia', 'JP' => 'Jepang', 'NL' => 'Belanda',
    'DE' => 'Jerman', 'FR' => 'Prancis', 'SA' => 'Arab Saudi', 'TR' => 'Turki',
    'IN' => 'India', 'CN' => 'Tiongkok', 'KR' => 'Korea Selatan', 'TH' => 'Thailand',
    'PH' => 'Filipina', 'VN' => 'Vietnam', 'BR' => 'Brasil', 'CA' => 'Kanada',
    'RU' => 'Rusia', 'EG' => 'Mesir', 'AE' => 'Uni Emirat Arab', 'TW' => 'Taiwan',
    'HK' => 'Hong Kong'
];

if (!empty($countryCode) && isset($countryNames[$countryCode])) {
    $countryName = $countryNames[$countryCode];
}

// B. If private or localhost IP
if (in_array($ip, ['127.0.0.1', '::1']) || str_starts_with($ip, '192.168.') || str_starts_with($ip, '10.')) {
    $countryCode = 'ID';
    $countryName = 'Indonesia';
}

// C. If country still unknown, query ip-api.com with local IP cache (1 day)
if (empty($countryCode) || $countryCode === 'XX') {
    $cacheDir = dirname(__DIR__) . '/uploads/cache/geo';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $ipHash = md5($ip);
    $cacheFile = $cacheDir . '/' . $ipHash . '.json';

    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 86400 * 7)) {
        $geo = json_decode(@file_get_contents($cacheFile), true);
        if (!empty($geo['countryCode'])) {
            $countryCode = strtoupper($geo['countryCode']);
            $countryName = $geo['country'] ?? ($countryNames[$countryCode] ?? $countryCode);
        }
    } else {
        // Query external Geo API with 1.2s timeout
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 1.5,
                'header' => "User-Agent: GNN-Analytics/1.0\r\n"
            ]
        ]);
        $geoJson = @file_get_contents("http://ip-api.com/json/{$ip}?fields=status,country,countryCode", false, $ctx);
        if ($geoJson) {
            $geo = json_decode($geoJson, true);
            if (!empty($geo['status']) && $geo['status'] === 'success') {
                $countryCode = strtoupper($geo['countryCode'] ?? '');
                $countryName = $geo['country'] ?? ($countryNames[$countryCode] ?? $countryCode);
                @file_put_contents($cacheFile, $geoJson, LOCK_EX);
            }
        }
    }
}

// Default fallback if undetectable
if (empty($countryCode)) {
    $countryCode = 'ID';
    $countryName = 'Indonesia';
}

// 4. Record to MySQL
try {
    $db = getDBConnection();

    // Ensure feed_id column exists in visits
    try {
        $db->exec("ALTER TABLE `visits` ADD COLUMN `feed_id` VARCHAR(100) DEFAULT NULL");
        $db->exec("ALTER TABLE `visits` ADD INDEX `idx_feed_id` (`feed_id`)");
    } catch (\Exception $ex) { /* already exists */ }

    // Insert visit row
    $stmt = $db->prepare("INSERT INTO `visits`
        (`ip_address`, `country_code`, `country_name`, `page_path`, `article_id`, `feed_id`, `article_title`, `device`, `user_agent`, `referrer`, `created_at`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->execute([
        $ip,
        $countryCode,
        $countryName ?: $countryCode,
        $path,
        $articleId,
        $feedId,
        $title,
        $device,
        $userAgent,
        $referrer
    ]);

    // Increment feeds.views if feed_id supplied (plain Gent)
    if ($feedId && !$articleId) {
        try {
            $db->prepare("UPDATE `feeds` SET `views` = COALESCE(`views`, 0) + 1 WHERE `id` = ? LIMIT 1")
               ->execute([$feedId]);
        } catch (\Exception $ex) { /* views column may not exist yet */ }
    }

    // Increment articles.views if article_id supplied via tracker (belt-and-suspenders)
    if ($articleId) {
        try {
            $db->prepare("UPDATE `articles` SET `views` = COALESCE(`views`, 0) + 1 WHERE `id` = ? LIMIT 1")
               ->execute([$articleId]);
        } catch (\Exception $ex) {}
    }

    echo json_encode(['status' => 'success', 'country' => $countryCode]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
