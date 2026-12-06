<?php
require_once __DIR__ . '/config.php';
$db = getDBConnection();

$stArt = $db->query("SELECT * FROM articles WHERE status = 'publish' ORDER BY created_at DESC");
$articles = $stArt->fetchAll();

$inserted = 0;
foreach ($articles as $art) {
    $stCheck = $db->prepare("SELECT id FROM feeds WHERE article_id = ? LIMIT 1");
    $stCheck->execute([$art['id']]);
    if (!$stCheck->fetch()) {
        $feedId = 'gent-art-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['id']);
        $authorUser = !empty($art['author_email']) ? strtolower(explode('@', $art['author_email'])[0]) : 'redaksi';
        $catClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['category'] ?: 'berita'));
        $titleClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['title'] ?: $art['id']));
        $artUrl = '/' . $catClean . '/' . $titleClean;

        $stIns = $db->prepare("INSERT INTO feeds (id, type, content, topic_name, article_id, article_title, article_image, article_category, article_url, author_id, author, author_username, author_avatar, likes, reposts, reply_count, status, created_at) VALUES (?, 'article', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
        $stIns->execute([
            $feedId,
            'Mempublikasikan artikel: "' . $art['title'] . '"',
            $art['category'],
            $art['id'],
            $art['title'],
            $art['image'] ?? '',
            $art['category'],
            $artUrl,
            'usr-art-' . $art['id'],
            $art['author'] ?: 'Redaksi GNN',
            $authorUser,
            'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
            $art['created_at'] ?: gmdate('Y-m-d H:i:s')
        ]);
        $inserted++;
    }
}

header('Content-Type: application/json');
echo json_encode(["success" => true, "inserted" => $inserted]);
