<?php
/**
 * Affiliate Product Metadata Scraper / Resolver
 * Automatically resolves title, image, and platform from Shopee or TikTok Shop links
 */
header('Content-Type: application/json; charset=UTF-8');

$url = trim($_GET['url'] ?? $_POST['url'] ?? '');

if (empty($url)) {
    echo json_encode([
        'success' => false,
        'message' => 'URL wajib diisi.'
    ]);
    exit();
}

// 1. Detect Platform
$lowerUrl = strtolower($url);
$platform = 'shopee';
if (strpos($lowerUrl, 'tiktok.com') !== false || strpos($lowerUrl, 'tiktokshop') !== false) {
    $platform = 'tiktok';
} elseif (strpos($lowerUrl, 'shopee') !== false || strpos($lowerUrl, 'shp.ee') !== false) {
    $platform = 'shopee';
}

$title = '';
$image = '';
$price = '';

// 2. Fetch OpenGraph metadata using social bot User-Agent (WhatsApp UA bypasses anti-bot JS challenges)
function fetchWithWhatsAppUA($targetUrl, $maxRedirects = 5) {
    if ($maxRedirects <= 0) return '';
    
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $targetUrl,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_HTTPHEADER => [
            'User-Agent: WhatsApp/2.21.12.21 A',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7'
        ]
    ]);
    
    $html = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    return ($httpCode >= 200 && $httpCode < 400) ? $html : '';
}

$html = fetchWithWhatsAppUA($url);

if (!empty($html)) {
    // Extract og:title
    if (preg_match('/<meta\s+property=["\']og:title["\']\s+content=["\'](.*?)["\']/i', $html, $m)) {
        $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    } elseif (preg_match('/<title>(.*?)<\/title>/i', $html, $m)) {
        $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // Clean up title (remove trailing " | Shopee Indonesia" or " | TikTok")
    if ($title) {
        $title = preg_replace('/\s*\|\s*Shopee.*$/i', '', $title);
        $title = preg_replace('/\s*\|\s*TikTok.*$/i', '', $title);
        $title = preg_replace('/^Jual\s+/i', '', $title);
        $title = trim($title);
    }

    // Extract og:image
    if (preg_match('/<meta\s+property=["\']og:image["\']\s+content=["\'](.*?)["\']/i', $html, $m)) {
        $image = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // Extract price or description snippet if available
    if (preg_match('/<meta\s+property=["\']product:price:amount["\']\s+content=["\'](.*?)["\']/i', $html, $m)) {
        $rawPrice = floatval($m[1]);
        if ($rawPrice > 0) {
            $price = 'Rp' . number_format($rawPrice, 0, ',', '.');
        }
    }
}

// Fallback defaults if title is still empty
if (empty($title)) {
    $title = ($platform === 'shopee') ? 'Produk Rekomendasi Shopee' : 'Produk Rekomendasi TikTok Shop';
}

echo json_encode([
    'success' => true,
    'platform' => $platform,
    'title' => $title,
    'image_url' => $image,
    'price' => $price,
    'url' => $url
]);
