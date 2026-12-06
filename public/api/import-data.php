<?php
// Importer script to migrate local JSON data (articles, feeds, topics, users) into MySQL
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$db = getDBConnection();
if (!$db) {
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit();
}

$results = ['articles' => 0, 'feeds' => 0, 'topics' => 0, 'users' => 0];

// 1. Import Topics
$topicsFile = __DIR__ . '/../gnn_topics_db.json';
if (file_exists($topicsFile)) {
    $topics = json_decode(file_get_contents($topicsFile), true) ?: [];
    $stT = $db->prepare("INSERT INTO topics (id, name, slug, post_count, created_at) 
                         VALUES (?, ?, ?, ?, ?) 
                         ON DUPLICATE KEY UPDATE name=VALUES(name), post_count=VALUES(post_count)");
    foreach ($topics as $t) {
        $stT->execute([
            $t['id'] ?? ('topic-' . time()),
            $t['name'] ?? '',
            $t['slug'] ?? '',
            $t['post_count'] ?? 0,
            $t['created_at'] ?? gmdate('Y-m-d H:i:s')
        ]);
        $results['topics']++;
    }
}

// 2. Import Users
$usersFile = __DIR__ . '/../gnn_users_db.json';
if (file_exists($usersFile)) {
    $users = json_decode(file_get_contents($usersFile), true) ?: [];
    $stU = $db->prepare("INSERT INTO users (id, username, name, email, password, role, avatar, bio, status, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE name=VALUES(name), avatar=VALUES(avatar), bio=VALUES(bio)");
    foreach ($users as $u) {
        $stU->execute([
            $u['id'] ?? ('user-' . time()),
            $u['username'] ?? '',
            $u['name'] ?? '',
            $u['email'] ?? '',
            $u['password'] ?? password_hash('GNN2026!', PASSWORD_DEFAULT),
            $u['role'] ?? 'user',
            $u['avatar'] ?? '',
            $u['bio'] ?? '',
            $u['status'] ?? 'active',
            $u['created_at'] ?? gmdate('Y-m-d H:i:s')
        ]);
        $results['users']++;
    }
}

// 3. Import Articles/News
$newsFile = __DIR__ . '/../gnn_news_db.json';
if (file_exists($newsFile)) {
    $news = json_decode(file_get_contents($newsFile), true) ?: [];
    $stA = $db->prepare("INSERT INTO articles (id, title, slug, excerpt, content, category, tags, cover_image, cover_caption, author_id, author, author_avatar, status, views, reading_time, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE title=VALUES(title), content=VALUES(content), excerpt=VALUES(excerpt)");
    foreach ($news as $a) {
        $stA->execute([
            $a['id'] ?? ('art-' . time()),
            $a['title'] ?? '',
            $a['slug'] ?? '',
            $a['excerpt'] ?? '',
            $a['content'] ?? '',
            $a['category'] ?? 'Umum',
            is_array($a['tags'] ?? null) ? implode(',', $a['tags']) : ($a['tags'] ?? ''),
            $a['cover_image'] ?? $a['image'] ?? '',
            $a['cover_caption'] ?? '',
            $a['author_id'] ?? null,
            $a['author'] ?? 'Redaksi GNN',
            $a['author_avatar'] ?? '',
            $a['status'] ?? 'publish',
            $a['views'] ?? 0,
            $a['reading_time'] ?? 1,
            $a['created_at'] ?? gmdate('Y-m-d H:i:s')
        ]);
        $results['articles']++;
    }
}

// 4. Import Feeds
$feedsFile = __DIR__ . '/../gnn_feeds_db.json';
if (file_exists($feedsFile)) {
    $feeds = json_decode(file_get_contents($feedsFile), true) ?: [];
    $stF = $db->prepare("INSERT INTO feeds (id, content, author_id, author, author_username, author_avatar, article_id, article_title, article_slug, article_cover, article_category, topic_id, topic_name, reply_to_id, reply_count, media, likes, reposts, status, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE content=VALUES(content), likes=VALUES(likes), reposts=VALUES(reposts)");
    foreach ($feeds as $f) {
        $stF->execute([
            $f['id'] ?? ('feed-' . time()),
            $f['content'] ?? '',
            $f['author_id'] ?? null,
            $f['author'] ?? 'Sahabat GNN',
            $f['author_username'] ?? 'sahabat',
            $f['author_avatar'] ?? '',
            $f['article_id'] ?? null,
            $f['article_title'] ?? null,
            $f['article_slug'] ?? null,
            $f['article_cover'] ?? null,
            $f['article_category'] ?? null,
            $f['topic_id'] ?? null,
            $f['topic_name'] ?? null,
            $f['reply_to_id'] ?? null,
            $f['reply_count'] ?? 0,
            is_array($f['media'] ?? null) ? json_encode($f['media']) : ($f['media'] ?? null),
            is_array($f['likes'] ?? null) ? json_encode($f['likes']) : ($f['likes'] ?? '[]'),
            is_array($f['reposts'] ?? null) ? json_encode($f['reposts']) : ($f['reposts'] ?? '[]'),
            $f['status'] ?? 'active',
            $f['created_at'] ?? gmdate('Y-m-d H:i:s')
        ]);
        $results['feeds']++;
    }
}

echo json_encode(['success' => true, 'imported' => $results]);
