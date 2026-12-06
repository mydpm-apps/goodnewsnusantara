<?php
// Dynamic XML Sitemap Index & Category News/Web Sitemaps for Gents (gents.my.id)
require_once __DIR__ . '/api/config.php';

header("Content-Type: application/xml; charset=UTF-8");

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'https://';
$host = $_SERVER['HTTP_HOST'] ?? 'gents.my.id';
$baseUrl = $protocol . $host;
$type = strtolower(trim($_GET['type'] ?? ''));
$catParam = strtolower(trim($_GET['category'] ?? ''));

$officialCategories = [
    'berita'     => 'BERITA',
    'hukum'      => 'HUKUM',
    'ekobis'     => 'EKOBIS',
    'saintek'    => 'SAINTEK',
    'lingkungan' => 'LINGKUNGAN',
    'sosial'     => 'SOSIAL',
    'lifestyle', 'her', 'mom-baby'  => 'LIFESTYLE',
];

function slugifySitemap($text) {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'artikel' : $text;
}

function getArticleLoc($art, $baseUrl) {
    $catSlug = slugifySitemap($art['category'] ?? 'berita');
    $titleSlug = !empty($art['slug']) ? $art['slug'] : slugifySitemap($art['title'] ?? 'artikel');
    return $baseUrl . '/' . $catSlug . '/' . $titleSlug;
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

// ==========================================
// 1. SITEMAP INDEX UTAMA (/sitemap.xml)
// ==========================================
if (empty($type)) {
    $nowIso = date('c');
    echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($officialCategories as $slug => $label) {
        echo "  <sitemap>\n";
        echo "    <loc><![CDATA[{$baseUrl}/{$slug}/sitemap_news.xml]]></loc>\n";
        echo "    <lastmod><![CDATA[{$nowIso}]]></lastmod>\n";
        echo "  </sitemap>\n";
    }
    echo "  <sitemap>\n";
    echo "    <loc><![CDATA[{$baseUrl}/sitemap_pages.xml]]></loc>\n";
    echo "    <lastmod><![CDATA[{$nowIso}]]></lastmod>\n";
    echo "  </sitemap>\n";
    echo '</sitemapindex>';
    exit;
}

$db = getDBConnection();

// ==========================================
// 2. SITEMAP HALAMAN STATIS & PENULIS (/sitemap_pages.xml)
// ==========================================
if ($type === 'pages') {
    $authors = [];
    try {
        $stmtUsers = $db->query("SELECT * FROM users WHERE status = 'active' OR status IS NULL OR status = '' ORDER BY id ASC");
        $authors = $stmtUsers->fetchAll();
    } catch (\Throwable $e) {}

    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    echo "  <url>\n    <loc>" . htmlspecialchars($baseUrl . '/') . "</loc>\n    <lastmod>" . date('Y-m-d') . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>1.0</priority>\n  </url>\n";
    echo "  <url>\n    <loc>" . htmlspecialchars($baseUrl . '/news') . "</loc>\n    <lastmod>" . date('Y-m-d') . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.9</priority>\n  </url>\n";
    echo "  <url>\n    <loc>" . htmlspecialchars($baseUrl . '/gents') . "</loc>\n    <lastmod>" . date('Y-m-d') . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.9</priority>\n  </url>\n";

    foreach ($officialCategories as $slug => $catLabel) {
        echo "  <url>\n    <loc>" . htmlspecialchars($baseUrl . '/news?category=' . urlencode($catLabel)) . "</loc>\n    <lastmod>" . date('Y-m-d') . "</lastmod>\n    <changefreq>daily</changefreq>\n    <priority>0.8</priority>\n  </url>\n";
    }

    foreach (['tentang', 'redaksi', 'pedoman', 'kontak'] as $page) {
        echo "  <url>\n    <loc>" . htmlspecialchars($baseUrl . '/?page=' . $page) . "</loc>\n    <lastmod>" . date('Y-m-d') . "</lastmod>\n    <changefreq>monthly</changefreq>\n    <priority>0.5</priority>\n  </url>\n";
    }

    foreach ($authors as $usr) {
        $uSlug = !empty($usr['username']) ? $usr['username'] : (!empty($usr['name']) ? slugifySitemap($usr['name']) : '');
        if (empty($uSlug)) continue;
        $uMod = !empty($usr['updated_at']) ? date('c', strtotime($usr['updated_at'])) : (!empty($usr['created_at']) ? date('c', strtotime($usr['created_at'])) : date('c'));
        $uLoc = $baseUrl . '/profil/' . rawurlencode($uSlug);
        echo "  <url>\n    <loc><![CDATA[{$uLoc}]]></loc>\n    <lastmod><![CDATA[{$uMod}]]></lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.6</priority>\n  </url>\n";
    }
    echo '</urlset>';
    exit;
}

// ==========================================
// 3. SITEMAP PER KATEGORI (news / web)
// ==========================================
$catLabel = $officialCategories[$catParam] ?? strtoupper($catParam);
$articles = [];
try {
    // Support backward compatibility for EKONOMI -> EKOBIS
    if ($catLabel === 'EKOBIS') {
        $stmt = $db->prepare("SELECT * FROM articles WHERE (status = 'publish' OR status IS NULL OR status = '') AND UPPER(category) IN ('EKOBIS', 'EKONOMI') ORDER BY created_at DESC LIMIT 1000");
        $stmt->execute();
    } else {
        $stmt = $db->prepare("SELECT * FROM articles WHERE (status = 'publish' OR status IS NULL OR status = '') AND UPPER(category) = ? ORDER BY created_at DESC LIMIT 1000");
        $stmt->execute([$catLabel]);
    }
    $articles = $stmt->fetchAll();
} catch (\Throwable $e) {}

if ($type === 'news') {
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
    foreach ($articles as $art) {
        $loc = getArticleLoc($art, $baseUrl);
        $pubDate = !empty($art['created_at']) ? date('c', strtotime($art['created_at'])) : date('c');
        $title = trim($art['title'] ?? '');
        $kwParts = array_filter([
            trim($art['sub_category'] ?? ''),
            trim($art['category'] ?? ''),
            trim($art['tags'] ?? '')
        ]);
        $keywords = !empty($kwParts) ? implode(', ', $kwParts) : $catLabel;

        echo "  <url>\n";
        echo "    <loc><![CDATA[{$loc}]]></loc>\n";
        echo "    <news:news>\n";
        echo "      <news:publication>\n";
        echo "        <news:name><![CDATA[Gents]]></news:name>\n";
        echo "        <news:language><![CDATA[id]]></news:language>\n";
        echo "      </news:publication>\n";
        echo "      <news:publication_date><![CDATA[{$pubDate}]]></news:publication_date>\n";
        echo "      <news:title><![CDATA[{$title}]]></news:title>\n";
        echo "      <news:keywords><![CDATA[{$keywords}]]></news:keywords>\n";
        echo "    </news:news>\n";
        echo "  </url>\n";
    }
    echo '</urlset>';
    exit;
}

// Default: type=web
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($articles as $art) {
    $loc = getArticleLoc($art, $baseUrl);
    $lastmod = !empty($art['updated_at']) ? date('c', strtotime($art['updated_at'])) : (!empty($art['created_at']) ? date('c', strtotime($art['created_at'])) : date('c'));
    $img = trim($art['image'] ?? '');
    if (str_starts_with($img, 'data:image')) {
        $img = !empty($art['id']) ? ($baseUrl . '/api/cover.php?id=' . urlencode($art['id'])) : '';
    } elseif (!empty($img) && !str_starts_with($img, 'http')) {
        $img = str_starts_with($img, '/') ? ($baseUrl . $img) : ($baseUrl . '/' . $img);
    }

    echo "  <url>\n";
    echo "    <loc>" . htmlspecialchars($loc) . "</loc>\n";
    echo "    <lastmod>{$lastmod}</lastmod>\n";
    echo "    <changefreq>daily</changefreq>\n";
    echo "    <priority>0.8</priority>\n";
    if (!empty($img)) {
        echo "    <image:image>\n";
        echo "      <image:loc>" . htmlspecialchars($img) . "</image:loc>\n";
        echo "      <image:title>" . htmlspecialchars($art['title'] ?? '') . "</image:title>\n";
        echo "    </image:image>\n";
    }
    echo "  </url>\n";
}
echo '</urlset>';
