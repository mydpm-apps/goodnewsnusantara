<?php
/**
 * Public Articles Feed API for Good News Nusantara (GNN)
 * Memungkinkan website lain memuat berita terbaru, kategori tertentu, atau detail artikel lengkap.
 * Supports: JSON format, CORS enabled, Search, Category filter, Pagination, dan Embed Widgets.
 */

require_once __DIR__ . '/config.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$db = getDBConnection();

function slugifyText($text) {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text ?? '');
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'artikel' : $text;
}

$siteBase = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443 ? "https://" : "https://") . ($_SERVER['HTTP_HOST'] ?? 'gents.my.id');

// Parametres
$id = trim($_GET['id'] ?? '');
$slug = trim($_GET['slug'] ?? '');
$category = trim($_GET['category'] ?? '');
$search = trim($_GET['q'] ?? '');
$limit = min(50, max(1, intval($_GET['limit'] ?? 10)));
$page = max(1, intval($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

// 1. DETAIL ARTIKEL (Berdasarkan ID atau SLUG)
if (!empty($id) || !empty($slug)) {
    if (!empty($id)) {
        $stmt = $db->prepare("SELECT * FROM articles WHERE id = ? AND (status = 'publish' OR status IS NULL OR status = '') LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
    } else {
        // Cari by slug
        $targetSlug = slugifyText($slug);
        $stmt = $db->query("SELECT * FROM articles WHERE status = 'publish' OR status IS NULL OR status = ''");
        $all = $stmt->fetchAll();
        $row = null;
        foreach ($all as $item) {
            if (slugifyText($item['title']) === $targetSlug || slugifyText($item['id']) === $targetSlug) {
                $row = $item;
                break;
            }
        }
    }

    if (!$row) {
        http_response_code(404);
        echo json_encode([
            "status" => "error",
            "message" => "Artikel tidak ditemukan."
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit();
    }

    // Process article data
    $articleSlug = slugifyText($row['title']);
    $articleUrl = $siteBase . '/' . $articleSlug;

    $rawKw = $row['keywords'] ?? '';
    $tags = [];
    if (!empty($rawKw)) {
        $dec = json_decode($rawKw, true);
        $tags = is_array($dec) ? $dec : array_filter(array_map('trim', explode(',', $rawKw)));
    }

    $bullets = json_decode($row['bullets'] ?: '[]', true);

    $rawLoc = trim($row['location'] ?? 'Jakarta, GNN');
    $cityOnly = preg_replace('/,\s*(gnn|good news nusantara|gnn media).*$/i', '', $rawLoc);
    $datelinePrefix = strtoupper(trim($cityOnly ?: 'JAKARTA')) . ', GNN — ';

    $rawContent = $row['content'];
    $plainText = strip_tags($rawContent);
    $summary = !preg_match('/^[A-Z\s]+,\s*GNN/i', $plainText)
        ? $datelinePrefix . mb_substr($plainText, 0, 220) . '...'
        : mb_substr($plainText, 0, 250) . '...';

    echo json_encode([
        "status" => "success",
        "data" => [
            "id" => $row['id'],
            "title" => $row['title'],
            "slug" => $articleSlug,
            "url" => $articleUrl,
            "category" => $row['category'],
            "sub_category" => $row['sub_category'] ?? '',
            "author" => $row['author'] ?: 'Redaksi GNN',
            "location" => $rawLoc,
            "dateline" => $datelinePrefix,
            "date" => $row['date'] ?: date('d M Y', strtotime($row['created_at'])),
            "created_at" => $row['created_at'],
            "image" => $row['image'],
            "caption" => $row['caption'] ?? '',
            "views" => intval($row['views'] ?? 0),
            "likes" => intval($row['likes'] ?? 0),
            "tags" => array_values($tags),
            "summary" => $summary,
            "content" => $rawContent,
            "bullets" => is_array($bullets) ? $bullets : []
        ]
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit();
}

// 2. LIST ARTIKEL DENGAN FILTER, SEARCH & PAGINASI
$where = ["(status = 'publish' OR status IS NULL OR status = '')"];
$params = [];

if (!empty($category)) {
    $where[] = "(category = ? OR sub_category = ?)";
    $params[] = $category;
    $params[] = $category;
}

if (!empty($search)) {
    $where[] = "(title LIKE ? OR content LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = implode(" AND ", $where);

// Hitung total data
$stmtCount = $db->prepare("SELECT COUNT(*) as total FROM articles WHERE $whereClause");
$stmtCount->execute($params);
$total = intval($stmtCount->fetch()['total'] ?? 0);

// Ambil data
$stmtList = $db->prepare("SELECT id, title, category, sub_category, author, date, created_at, image, caption, views, likes, content, keywords, location FROM articles WHERE $whereClause ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
$stmtList->execute($params);
$rows = $stmtList->fetchAll();

$articles = [];
foreach ($rows as $r) {
    $articleSlug = slugifyText($r['title']);
    $rawKw = $r['keywords'] ?? '';
    $tags = [];
    if (!empty($rawKw)) {
        $dec = json_decode($rawKw, true);
        $tags = is_array($dec) ? $dec : array_filter(array_map('trim', explode(',', $rawKw)));
    }

    $rawLoc = trim($r['location'] ?? 'Jakarta, GNN');
    $cityOnly = preg_replace('/,\s*(gnn|good news nusantara|gnn media).*$/i', '', $rawLoc);
    $datelinePrefix = strtoupper(trim($cityOnly ?: 'JAKARTA')) . ', GNN — ';
    $plainText = strip_tags($r['content']);
    $summary = !preg_match('/^[A-Z\s]+,\s*GNN/i', $plainText)
        ? $datelinePrefix . mb_substr($plainText, 0, 180) . '...'
        : mb_substr($plainText, 0, 200) . '...';

    $articles[] = [
        "id" => $r['id'],
        "title" => $r['title'],
        "slug" => $articleSlug,
        "url" => $siteBase . '/' . $articleSlug,
        "category" => $r['category'],
        "sub_category" => $r['sub_category'] ?? '',
        "author" => $r['author'] ?: 'Redaksi GNN',
        "location" => $rawLoc,
        "dateline" => $datelinePrefix,
        "date" => $r['date'] ?: date('d M Y', strtotime($r['created_at'])),
        "created_at" => $r['created_at'],
        "image" => $r['image'],
        "caption" => $r['caption'] ?? '',
        "views" => intval($r['views'] ?? 0),
        "likes" => intval($r['likes'] ?? 0),
        "tags" => array_values($tags),
        "summary" => $summary
    ];
}

echo json_encode([
    "status" => "success",
    "meta" => [
        "total" => $total,
        "page" => $page,
        "limit" => $limit,
        "total_pages" => ceil($total / $limit)
    ],
    "data" => $articles
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
