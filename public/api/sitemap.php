<?php
// Sitemap Index & Category Sitemaps Generator (CNN Indonesia Style)
header('Content-Type: application/xml; charset=utf-8');

$baseUrl = function_exists('getSiteBaseUrl') ? getSiteBaseUrl() : 'https://' . ($_SERVER['HTTP_HOST'] ?? 'gents.my.id');
$brandCfg = function_exists('getBrandConfig') ? getBrandConfig() : ['name' => 'gents'];
$sitemapType = $_GET['sitemap_type'] ?? 'index';
$sitemapCat  = strtolower(trim($_GET['sitemap_cat'] ?? ''));

$categories = ['berita', 'hukum', 'ekobis', 'saintek', 'lingkungan', 'sosial', 'lifestyle'];
$nowIso = date('c');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

if ($sitemapType === 'index') {
    echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($categories as $cat) {
        foreach (['news', 'web', 'video'] as $t) {
            $loc = $baseUrl . '/' . $cat . '/sitemap_' . $t . '.xml';
            echo "  <sitemap>\n";
            echo "    <loc><![CDATA[ {$loc} ]]></loc>\n";
            echo "    <lastmod><![CDATA[ {$nowIso} ]]></lastmod>\n";
            echo "  </sitemap>\n";
        }
    }
    echo "</sitemapindex>\n";
    exit;
}

if ($sitemapType === 'news') {
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
    try {
        $st = $db->prepare("SELECT * FROM articles WHERE status = 'publish' AND (LOWER(category) = ? OR LOWER(sub_category) = ?) AND created_at >= DATE_SUB(NOW(), INTERVAL 2 DAY) ORDER BY created_at DESC LIMIT 100");
        $st->execute([$sitemapCat, $sitemapCat]);
        foreach ($st->fetchAll() as $art) {
            $url = $baseUrl . (function_exists('getArticleUrl') ? getArticleUrl($art) : ('/' . $sitemapCat . '/' . slugify($art['title'] ?? 'artikel')));
            $pubDate = date('c', strtotime($art['created_at'] ?? 'now'));
            $title = htmlspecialchars($art['title'] ?? '', ENT_XML1, 'UTF-8');
            $pubName = htmlspecialchars($brandCfg['name'] ?? 'gents', ENT_XML1, 'UTF-8');
            echo "  <url>\n";
            echo "    <loc><![CDATA[ {$url} ]]></loc>\n";
            echo "    <news:news>\n";
            echo "      <news:publication>\n";
            echo "        <news:name>{$pubName}</news:name>\n";
            echo "        <news:language>id</news:language>\n";
            echo "      </news:publication>\n";
            echo "      <news:publication_date>{$pubDate}</news:publication_date>\n";
            echo "      <news:title>{$title}</news:title>\n";
            echo "    </news:news>\n";
            echo "  </url>\n";
        }
    } catch (Exception $e) {}
    echo "</urlset>\n";
    exit;
}

if ($sitemapType === 'video') {
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
    try {
        $st = $db->prepare("SELECT * FROM articles WHERE status = 'publish' AND (LOWER(category) = ? OR LOWER(sub_category) = ?) AND (video_url IS NOT NULL AND video_url != '') ORDER BY created_at DESC LIMIT 100");
        $st->execute([$sitemapCat, $sitemapCat]);
        foreach ($st->fetchAll() as $art) {
            $url = $baseUrl . (function_exists('getArticleUrl') ? getArticleUrl($art) : ('/' . $sitemapCat . '/' . slugify($art['title'] ?? 'artikel')));
            echo "  <url>\n";
            echo "    <loc><![CDATA[ {$url} ]]></loc>\n";
            echo "  </url>\n";
        }
    } catch (Exception $e) {}
    echo "</urlset>\n";
    exit;
}

// Default: web
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
try {
    $st = $db->prepare("SELECT * FROM articles WHERE status = 'publish' AND (LOWER(category) = ? OR LOWER(sub_category) = ?) ORDER BY created_at DESC LIMIT 500");
    $st->execute([$sitemapCat, $sitemapCat]);
    foreach ($st->fetchAll() as $art) {
        $url = $baseUrl . (function_exists('getArticleUrl') ? getArticleUrl($art) : ('/' . $sitemapCat . '/' . slugify($art['title'] ?? 'artikel')));
        echo "  <url>\n";
        echo "    <loc><![CDATA[ {$url} ]]></loc>\n";
        echo "  </url>\n";
    }
} catch (Exception $e) {}
echo "</urlset>\n";
exit;
