<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

$rawUrl = trim($_GET['url'] ?? '');
if ($rawUrl === '' || !filter_var($rawUrl, FILTER_VALIDATE_URL)) {
    echo json_encode(['ok' => false]);
    exit;
}

$parts = parse_url($rawUrl);
$host = strtolower(preg_replace('/^www\./', '', $parts['host'] ?? ''));
$path = trim($parts['path'] ?? '', '/');
$segments = $path !== '' ? explode('/', $path) : [];

$db = getDBConnection();

if ($db && (str_contains($host, 'gents.my.id') || str_contains($host, 'goodnewsnusantara.my.id'))) {
    // 1. Gent post: /feeds/<id>
    if (($segments[0] ?? '') === 'feeds' && !empty($segments[1])) {
        $st = $db->prepare("SELECT id, author, author_username, author_avatar, content, media_url, article_title, article_image, topic_name FROM feeds WHERE id = ? LIMIT 1");
        $st->execute([$segments[1]]);
        $row = $st->fetch();
        if ($row) {
            $img = !empty($row['media_url']) ? $row['media_url'] : ($row['article_image'] ?? '');
            echo json_encode([
                'ok' => true,
                'badge' => 'gents • ' . ($row['topic_name'] ?: 'Postingan'),
                'title' => ($row['author'] ?: 'Pengguna gents') . (!empty($row['author_username']) ? ' (@' . $row['author_username'] . ')' : ''),
                'description' => mb_substr(strip_tags($row['content'] ?: $row['article_title'] ?: ''), 0, 140),
                'image' => $img,
                'cta' => 'Buka Gent →'
            ]);
            exit;
        }
    }

    // 2. Article: /<category>/<slug>
    if (count($segments) >= 2) {
        $targetSlug = strtolower($segments[1]);
        $st = $db->query("SELECT id, title, category, sub_category, image, author FROM articles WHERE status = 'publish' OR status IS NULL OR status = '' ORDER BY created_at DESC LIMIT 200");
        while ($row = $st->fetch()) {
            $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $row['title']), '-'));
            if ($slug === $targetSlug || strtolower($row['id']) === $targetSlug) {
                echo json_encode([
                    'ok' => true,
                    'badge' => 'gents • ' . strtoupper($row['category'] ?: 'Artikel'),
                    'title' => $row['title'],
                    'description' => ($row['sub_category'] ?: $row['category']) . (!empty($row['author']) ? ' • ' . $row['author'] : ''),
                    'image' => $row['image'] ?? '',
                    'cta' => 'Baca Artikel →'
                ]);
                exit;
            }
        }
    }
}

// 3. External URL fallback (OG tags)
$ctx = stream_context_create([
    'http' => ['timeout' => 3, 'user_agent' => 'Mozilla/5.0 (compatible; GentsPreview/1.0)']
]);
$html = @file_get_contents($rawUrl, false, $ctx);
$title = $host;
$desc = $rawUrl;
$img = '';
if ($html) {
    if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        $title = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    } elseif (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $html, $m)) {
        $title = html_entity_decode(trim($m[1]), ENT_QUOTES, 'UTF-8');
    }
    if (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        $desc = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
    }
    if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m)) {
        $img = $m[1];
    }
}

echo json_encode([
    'ok' => true,
    'badge' => $host,
    'title' => mb_substr($title, 0, 100),
    'description' => mb_substr($desc, 0, 140),
    'image' => $img,
    'cta' => 'Buka Tautan →'
]);
