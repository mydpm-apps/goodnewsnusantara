<?php
require_once __DIR__ . '/config.php';

try {
    $db = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];
    $data = getJsonInput();

    // Check for method override (e.g. from POST with _method=PUT or ID in body)
    if ($method === 'POST' && isset($_GET['_method']) && strtoupper($_GET['_method']) === 'PUT') {
        $method = 'PUT';
    }

    $id = $_GET['id'] ?? $data['id'] ?? null;
    $action = $_GET['action'] ?? null;

    if ($method === 'GET') {
        if ($id) {
            $stmt = $db->prepare("SELECT * FROM articles WHERE id = ?");
            $stmt->execute([$id]);
            $article = $stmt->fetch();

            if (!$article) {
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Artikel tidak ditemukan."]);
                exit();
            }

            // Increment views
            try {
                $updateStmt = $db->prepare("UPDATE articles SET views = views + 1 WHERE id = ?");
                $updateStmt->execute([$id]);
                $article['views'] = intval($article['views']) + 1;
            } catch (Exception $e) {}

            // Fetch comments
            try {
                $cmtStmt = $db->prepare("SELECT id, user, text, time FROM comments WHERE article_id = ? ORDER BY created_at DESC");
                $cmtStmt->execute([$id]);
                $article['comments'] = $cmtStmt->fetchAll();
            } catch (Exception $e) {
                $article['comments'] = [];
            }

            // Format fields
            $bullets = json_decode($article['bullets'] ?: '[]', true);
            $article['bullets'] = is_array($bullets) ? $bullets : [];
            $article['breaking'] = (bool)$article['breaking'];
            $article['featured'] = (bool)$article['featured'];
            $article['likes'] = intval($article['likes'] ?? 0);
            $article['views'] = intval($article['views'] ?? 0);
            $article['popularRank'] = intval($article['popular_rank'] ?? 0);
            $article['subCategory'] = $article['sub_category'] ?? '';
            $article['authorEmail'] = $article['author_email'] ?? '';
            $article['timeAgo'] = $article['time_ago'] ?? 'Baru saja';
            if (empty($article['image']) || strlen(trim($article['image'])) < 5) {
                $article['image'] = 'https://images.unsplash.com/photo-1611974789855-9c2a0a7236a3?auto=format&fit=crop&w=1200&q=80';
            }
            $article['videoDuration'] = $article['video_duration'] ?? '';
            $article['isPhotoGallery'] = (bool)($article['is_photo_gallery'] ?? false);
            $article['photoCount'] = intval($article['photo_count'] ?? 0);

            echo json_encode([
                "success" => true,
                "data" => $article,
                ...$article
            ]);
            exit();
        } else {
            // Safe ordering
            try {
                $stmt = $db->query("SELECT * FROM articles ORDER BY created_at DESC");
            } catch (Exception $e) {
                $stmt = $db->query("SELECT * FROM articles ORDER BY id DESC");
            }
            $articles = $stmt->fetchAll();

            foreach ($articles as &$a) {
                try {
                    $cmtStmt = $db->prepare("SELECT id, user, text, time FROM comments WHERE article_id = ? ORDER BY created_at DESC");
                    $cmtStmt->execute([$a['id']]);
                    $a['comments'] = $cmtStmt->fetchAll();
                } catch (Exception $e) {
                    $a['comments'] = [];
                }

                $bullets = json_decode($a['bullets'] ?: '[]', true);
                $a['bullets'] = is_array($bullets) ? $bullets : [];
                $a['breaking'] = (bool)$a['breaking'];
                $a['featured'] = (bool)$a['featured'];
                $a['likes'] = intval($a['likes'] ?? 0);
                $a['views'] = intval($a['views'] ?? 0);
                $a['popularRank'] = intval($a['popular_rank'] ?? 0);
                $a['subCategory'] = $a['sub_category'] ?? '';
                $a['authorEmail'] = $a['author_email'] ?? '';
                $a['timeAgo'] = $a['time_ago'] ?? 'Baru saja';
                $a['imageCredit'] = $a['image_credit'] ?? '';
                $a['coverPosition'] = $a['cover_position'] ?? '50% 50%';
                $a['coverZoom'] = floatval($a['cover_zoom'] ?? 1);
                $a['coverOffsetX'] = floatval($a['cover_offset_x'] ?? 0);
                $a['coverOffsetY'] = floatval($a['cover_offset_y'] ?? 0);
                if (empty($a['image']) || strlen(trim($a['image'])) < 5) {
                    $a['image'] = 'https://images.unsplash.com/photo-1611974789855-9c2a0a7236a3?auto=format&fit=crop&w=1200&q=80';
                }
                $a['videoDuration'] = $a['video_duration'] ?? '';
                $a['isPhotoGallery'] = (bool)($a['is_photo_gallery'] ?? false);
                $a['photoCount'] = intval($a['photo_count'] ?? 0);
            }

            // Filter status if query param is set
            $statusParam = $_GET['status'] ?? null;
            if ($statusParam) {
                $articles = array_values(array_filter($articles, function($item) use ($statusParam) {
                    return strtolower($item['status'] ?? '') === strtolower($statusParam);
                }));
            }

            $trendingTopics = [
                "1 USD Kembali Rp18.000",
                "Bromo Geopark Dunia",
                "Ekspor Kopi Gayo Naik 40%",
                "Kereta Cepat Tahap 2",
                "Panen Raya Padi Organik",
                "Startup Hijau Nusantara"
            ];

            $liveSchedule = [
                "08:00 - Good Morning Nusantara (Live)",
                "12:00 - Kabar Siang: Ekonomi Berdaya",
                "16:00 - Dialog Budaya & Kearifan Lokal",
                "19:00 - Good News Prime Time",
                "21:00 - Inspirasi Malam: Tokoh Bangsa"
            ];

            echo json_encode([
                "success" => true,
                "data" => $articles,
                "trendingTopics" => $trendingTopics,
                "liveSchedule" => $liveSchedule
            ]);
            exit();
        }
    }

    if ($method === 'POST') {
        if ($action === 'like') {
            if (!$id) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "ID Artikel diperlukan."]);
                exit();
            }
            $stmt = $db->prepare("UPDATE articles SET likes = likes + 1 WHERE id = ?");
            $stmt->execute([$id]);

            $stmtLikes = $db->prepare("SELECT likes FROM articles WHERE id = ?");
            $stmtLikes->execute([$id]);
            $row = $stmtLikes->fetch();

            echo json_encode(["success" => true, "likes" => intval($row['likes'] ?? 0)]);
            exit();
        }

        if ($action === 'comment') {
            if (!$id) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "ID Artikel diperlukan."]);
                exit();
            }
            $user = trim($data['user'] ?? '');
            $text = trim($data['text'] ?? '');

            if (!$user || !$text) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Nama dan komentar wajib diisi."]);
                exit();
            }

            $commentId = 'c-' . time() . '-' . rand(100, 999);
            $timeStr = 'Baru saja';

            $stmt = $db->prepare("INSERT INTO comments (id, article_id, user, text, time) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$commentId, $id, $user, $text, $timeStr]);

            echo json_encode([
                "success" => true,
                "comment" => [
                    "id" => $commentId,
                    "user" => $user,
                    "text" => $text,
                    "time" => $timeStr
                ]
            ]);
            exit();
        }

        // If ID exists in database, treat as update (smart upsert)
        if ($id) {
            $checkStmt = $db->prepare("SELECT COUNT(*) as cnt FROM articles WHERE id = ?");
            $checkStmt->execute([$id]);
            if ($checkStmt->fetch()['cnt'] > 0) {
                $bulletsJson = json_encode($data['bullets'] ?? []);
                $stmt = $db->prepare("UPDATE articles SET category=?, sub_category=?, title=?, content=?, image=?, caption=?, breaking=?, featured=?, popular_rank=?, bullets=?, status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
                $stmt->execute([
                    $data['category'] ?? 'NASIONAL',
                    $data['subCategory'] ?? '',
                    $data['title'] ?? '',
                    $data['content'] ?? '',
                    $data['image'] ?? '',
                    $data['caption'] ?? '',
                    !empty($data['breaking']) ? 1 : 0,
                    !empty($data['featured']) ? 1 : 0,
                    $data['popularRank'] ?? 0,
                    $bulletsJson,
                    $data['status'] ?? 'publish',
                    $id
                ]);

                if (strtolower($data['status'] ?? 'publish') === 'publish') {
                    try { syncArticleToFeeds($id, $db); } catch (Exception $eS) {}
                }

                echo json_encode(["success" => true, "message" => "Artikel berhasil diperbarui.", "data" => $data]);
                exit();
            }
        }

        // Create New Article
        $title = trim($data['title'] ?? '');
        $category = trim($data['category'] ?? 'KABAR BAIK');
        $content = trim($data['content'] ?? '');

        if (!$title || !$content) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Judul dan isi berita wajib diisi."]);
            exit();
        }

        $newId = $id ?: ('gnn-' . time() . '-' . rand(100, 999));
        $bulletsJson = json_encode($data['bullets'] ?? []);

        $stmt = $db->prepare("INSERT INTO articles (id, category, sub_category, title, content, image, caption, breaking, featured, popular_rank, bullets, date, time_ago, author, author_email, editor, location, likes, views, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        $stmt->execute([
            $newId,
            $category,
            $data['subCategory'] ?? '',
            $title,
            $content,
            $data['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80',
            $data['caption'] ?? '',
            !empty($data['breaking']) ? 1 : 0,
            !empty($data['featured']) ? 1 : 0,
            $data['popularRank'] ?? 0,
            $bulletsJson,
            $data['date'] ?? date('d M Y'),
            $data['timeAgo'] ?? 'Baru saja',
            $data['author'] ?? 'Redaksi GNN',
            $data['authorEmail'] ?? '',
            $data['editor'] ?? 'Tim Redaksi GNN',
            $data['location'] ?? 'Jakarta',
            0,
            0,
            $data['status'] ?? 'publish'
        ]);

        if (strtolower($data['status'] ?? 'publish') === 'publish') {
            try { syncArticleToFeeds($newId, $db); } catch (Exception $eS) {}
        }

        $data['id'] = $newId;
        $data['likes'] = 0;
        $data['views'] = 0;
        $data['comments'] = [];

        // Auto post ke Feeds jika status artikel adalah publish
        $artStatus = $data['status'] ?? 'publish';
        if ($artStatus === 'publish') {
            try {
                // Ensure feeds table exists with required columns
                $db->exec("CREATE TABLE IF NOT EXISTS `feeds` (
                    `id` VARCHAR(100) PRIMARY KEY,
                    `type` VARCHAR(20) DEFAULT 'gent',
                    `content` TEXT NOT NULL,
                    `topic_id` VARCHAR(100) DEFAULT '',
                    `topic_name` VARCHAR(100) DEFAULT '',
                    `article_id` VARCHAR(100) DEFAULT NULL,
                    `article_title` VARCHAR(255) DEFAULT NULL,
                    `article_image` LONGTEXT DEFAULT NULL,
                    `article_category` VARCHAR(100) DEFAULT NULL,
                    `article_url` VARCHAR(255) DEFAULT NULL,
                    `author_id` VARCHAR(100) NOT NULL,
                    `author` VARCHAR(150) NOT NULL,
                    `author_username` VARCHAR(100) NOT NULL,
                    `author_avatar` TEXT DEFAULT NULL,
                    `likes` LONGTEXT DEFAULT NULL,
                    `reposts` LONGTEXT DEFAULT NULL,
                    `reply_count` INT DEFAULT 0,
                    `reply_to_id` VARCHAR(100) DEFAULT NULL,
                    `status` VARCHAR(50) DEFAULT 'active',
                    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
                )");

                $authorName = $data['author'] ?? 'Redaksi GNN';
                $authorEmail = $data['authorEmail'] ?? '';
                $authorUser = !empty($authorEmail) ? strtolower(explode('@', $authorEmail)[0]) : 'redaksi';
                
                // Cek user avatar jika ada di DB
                $userAvatar = '';
                $stUser = $db->prepare("SELECT id, avatar, username FROM users WHERE email = ? OR username = ? LIMIT 1");
                $stUser->execute([$authorEmail, $authorUser]);
                $userRow = $stUser->fetch();
                if ($userRow) {
                    $userAvatar = $userRow['avatar'] ?? '';
                    if (!empty($userRow['username'])) $authorUser = $userRow['username'];
                }

                $feedPostId = 'gent-art-' . time() . '-' . rand(100, 999);
                $cleanCat = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $category));
                $cleanTitle = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $title));
                $articleUrl = '/' . $cleanCat . '/' . $cleanTitle;

                $stFeed = $db->prepare("INSERT INTO feeds (id, type, content, topic_name, article_id, article_title, article_image, article_category, article_url, author_id, author, author_username, author_avatar, likes, reposts, reply_count, status, created_at) VALUES (?, 'article', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
                $stFeed->execute([
                    $feedPostId,
                    'Mempublikasikan artikel baru: "' . $title . '"',
                    $category,
                    $newId,
                    $title,
                    $data['image'] ?? '',
                    $category,
                    $articleUrl,
                    $userRow['id'] ?? ('usr-' . time()),
                    $authorName,
                    $authorUser,
                    $userAvatar,
                    gmdate('Y-m-d H:i:s')
                ]);
            } catch (\Exception $fe) {}
        }

        echo json_encode(["success" => true, "data" => $data]);
        exit();
    }

    if ($method === 'PUT') {
        if (!$id) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID Artikel diperlukan."]);
            exit();
        }

        $bulletsJson = json_encode($data['bullets'] ?? []);
        $stmt = $db->prepare("UPDATE articles SET category=?, sub_category=?, title=?, content=?, image=?, caption=?, breaking=?, featured=?, popular_rank=?, bullets=?, status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
        $stmt->execute([
            $data['category'] ?? 'NASIONAL',
            $data['subCategory'] ?? '',
            $data['title'] ?? '',
            $data['content'] ?? '',
            $data['image'] ?? '',
            $data['caption'] ?? '',
            !empty($data['breaking']) ? 1 : 0,
            !empty($data['featured']) ? 1 : 0,
            $data['popularRank'] ?? 0,
            $bulletsJson,
            $data['status'] ?? 'publish',
            $id
        ]);

        if (strtolower($data['status'] ?? 'publish') === 'publish') {
            try { syncArticleToFeeds($id, $db); } catch (Exception $eS) {}
        }

        echo json_encode(["success" => true, "message" => "Artikel berhasil diperbarui.", "data" => $data]);
        exit();
    }

    if ($method === 'DELETE') {
        if (!$id) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID Artikel diperlukan."]);
            exit();
        }

        $stmt = $db->prepare("DELETE FROM articles WHERE id = ?");
        $stmt->execute([$id]);

        // Also delete comments
        try {
            $delCmt = $db->prepare("DELETE FROM comments WHERE article_id = ?");
            $delCmt->execute([$id]);
        } catch (Exception $e) {}

        echo json_encode(["success" => true, "message" => "Artikel berhasil dihapus."]);
        exit();
    }
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Terjadi kesalahan pada server: " . $e->getMessage()
    ]);
    exit();
}
