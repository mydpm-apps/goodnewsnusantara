<?php
// Config for Good News Nusantara / Gents PHP Backend (cPanel MySQL)

require_once __DIR__ . '/ddos-guard.php';
// Layer 2 DDoS & API Scraping Guard (60 req/min for API endpoints)
GnnDDoSGuard::protect(60, 60, 140);

require_once __DIR__ . '/security.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

if (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
    header("Content-Type: application/json; charset=UTF-8");
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Database Credentials - Pre-configured with cPanel MySQL user credentials for gents.my.id
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'gents_database'); 
define('DB_USER', getenv('DB_USER') ?: 'gents_admin');
define('DB_PASS', getenv('DB_PASS') ?: 'G3nts_DbSec!2026#Pw');

function ensureTableSchemas($pdo) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        // 1. Users
        $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
            `id` VARCHAR(100) PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL UNIQUE,
            `email` VARCHAR(150) NOT NULL UNIQUE,
            `name` VARCHAR(150) NOT NULL,
            `role` VARCHAR(50) NOT NULL DEFAULT 'sahabat',
            `password` VARCHAR(255) DEFAULT NULL,
            `avatar` TEXT DEFAULT NULL,
            `bio` TEXT DEFAULT NULL,
            `status` VARCHAR(50) NOT NULL DEFAULT 'active',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 2. Articles (Original schema matching backups & studio editor)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `articles` (
            `id` VARCHAR(100) PRIMARY KEY,
            `category` VARCHAR(100) NOT NULL,
            `sub_category` VARCHAR(100) DEFAULT '',
            `title` VARCHAR(255) NOT NULL,
            `content` LONGTEXT NOT NULL,
            `image` LONGTEXT NOT NULL,
            `caption` LONGTEXT DEFAULT NULL,
            `breaking` TINYINT(1) DEFAULT 0,
            `featured` TINYINT(1) DEFAULT 0,
            `popular_rank` INT DEFAULT 0,
            `bullets` LONGTEXT DEFAULT NULL,
            `date` VARCHAR(100) NOT NULL,
            `time_ago` VARCHAR(100) DEFAULT 'Baru saja',
            `author` VARCHAR(150) NOT NULL,
            `author_email` VARCHAR(150) DEFAULT '',
            `editor` VARCHAR(150) DEFAULT 'Tim Redaksi GNN',
            `location` VARCHAR(150) DEFAULT 'Good News Nusantara',
            `likes` INT DEFAULT 0,
            `views` INT DEFAULT 0,
            `keywords` TEXT DEFAULT NULL,
            `image_credit` VARCHAR(255) DEFAULT '',
            `is_photo_gallery` TINYINT(1) DEFAULT 0,
            `photo_count` INT DEFAULT 0,
            `video_duration` VARCHAR(50) DEFAULT '',
            `cover_position` VARCHAR(50) DEFAULT '50% 50%',
            `cover_zoom` FLOAT DEFAULT 1,
            `cover_offset_x` FLOAT DEFAULT 0,
            `cover_offset_y` FLOAT DEFAULT 0,
            `series_id` VARCHAR(100) DEFAULT NULL,
            `series_order` INT DEFAULT 1,
            `affiliate_id` VARCHAR(100) DEFAULT NULL,
            `status` VARCHAR(50) DEFAULT 'publish',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 3. Videos
        $pdo->exec("CREATE TABLE IF NOT EXISTS `videos` (
            `id` VARCHAR(100) PRIMARY KEY,
            `title` VARCHAR(255) NOT NULL,
            `youtube_url` TEXT NOT NULL,
            `youtube_id` VARCHAR(100) NOT NULL,
            `description` TEXT DEFAULT NULL,
            `category` VARCHAR(100) DEFAULT 'EKONOMI',
            `sub_category` VARCHAR(100) DEFAULT 'Ekonomi',
            `author` VARCHAR(150) DEFAULT 'Tim Studio GNN',
            `author_email` VARCHAR(150) DEFAULT 'admin@gnn.id',
            `date` VARCHAR(100) NOT NULL,
            `duration` VARCHAR(50) DEFAULT '03:45',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;
        // Ensure all required columns for users table
        $userColsToAdd = [
            'whatsapp' => 'VARCHAR(50) DEFAULT NULL',
            'gender' => "VARCHAR(20) DEFAULT 'Laki-laki'",
            'birth_date' => 'VARCHAR(50) DEFAULT NULL',
            'country' => "VARCHAR(100) DEFAULT 'Indonesia'",
            'province' => 'VARCHAR(100) DEFAULT NULL',
            'city' => 'VARCHAR(100) DEFAULT NULL',
            'address' => 'TEXT DEFAULT NULL',
            'about' => 'TEXT DEFAULT NULL',
            'instagram' => 'VARCHAR(100) DEFAULT NULL',
            'twitter' => 'VARCHAR(100) DEFAULT NULL',
            'linkedin' => 'VARCHAR(100) DEFAULT NULL',
            'website' => 'VARCHAR(255) DEFAULT NULL',
            'cover_image' => 'LONGTEXT DEFAULT NULL',
            'account_privacy' => "VARCHAR(30) DEFAULT 'public'",
            'subscription_price' => 'INT DEFAULT 0',
            'subscription_benefits' => 'TEXT DEFAULT NULL',
            'share_location' => 'TINYINT(1) DEFAULT 0',
            'location_lat' => 'DECIMAL(10,7) DEFAULT NULL',
            'location_lng' => 'DECIMAL(10,7) DEFAULT NULL',
            'location_updated_at' => 'DATETIME DEFAULT NULL'
        ];
        foreach ($userColsToAdd as $uCol => $uDef) {
            try {
                $pdo->exec("ALTER TABLE `users` ADD COLUMN `$uCol` $uDef");
            } catch (Exception $e) {}
        }

        // 12. Visits (Analytics tracking)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `visits` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `ip_address` VARCHAR(50) NOT NULL,
            `country_code` VARCHAR(10) DEFAULT 'ID',
            `country_name` VARCHAR(100) DEFAULT 'Indonesia',
            `page_path` VARCHAR(255) NOT NULL,
            `article_id` VARCHAR(100) DEFAULT NULL,
            `article_title` VARCHAR(255) DEFAULT NULL,
            `device` VARCHAR(50) DEFAULT 'desktop',
            `user_agent` VARCHAR(255) DEFAULT NULL,
            `referrer` VARCHAR(255) DEFAULT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_visit_date` (`created_at`),
            INDEX `idx_visit_page` (`page_path`),
            INDEX `idx_visit_article` (`article_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;


        // 4. Gallery
        $pdo->exec("CREATE TABLE IF NOT EXISTS `gallery` (
            `id` VARCHAR(100) PRIMARY KEY,
            `title` VARCHAR(255) NOT NULL,
            `image_url` LONGTEXT NOT NULL,
            `file_size_kb` INT DEFAULT 0,
            `caption` TEXT DEFAULT NULL,
            `author` VARCHAR(150) NOT NULL,
            `author_email` VARCHAR(150) NOT NULL,
            `date` VARCHAR(100) NOT NULL,
            `used_count` INT DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 5. Comments
        $pdo->exec("CREATE TABLE IF NOT EXISTS `comments` (
            `id` VARCHAR(100) PRIMARY KEY,
            `article_id` VARCHAR(100) NOT NULL,
            `user` VARCHAR(150) NOT NULL,
            `text` TEXT NOT NULL,
            `time` VARCHAR(100) DEFAULT 'Baru saja',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 6. Settings
        $pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
            `key_name` VARCHAR(100) PRIMARY KEY,
            `value` LONGTEXT DEFAULT NULL,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 7. Feeds
        $pdo->exec("CREATE TABLE IF NOT EXISTS `feeds` (
            `id` VARCHAR(100) PRIMARY KEY,
            `content` TEXT NOT NULL,
            `author_id` VARCHAR(100),
            `author` VARCHAR(255),
            `author_username` VARCHAR(100),
            `author_avatar` TEXT,
            `article_id` VARCHAR(100) DEFAULT NULL,
            `article_title` VARCHAR(500) DEFAULT NULL,
            `article_slug` VARCHAR(500) DEFAULT NULL,
            `article_cover` TEXT DEFAULT NULL,
            `article_category` VARCHAR(100) DEFAULT NULL,
            `topic_id` VARCHAR(100) DEFAULT NULL,
            `topic_name` VARCHAR(100) DEFAULT NULL,
            `reply_to_id` VARCHAR(100) DEFAULT NULL,
            `reply_count` INT DEFAULT 0,
            `media` LONGTEXT,
            `likes` LONGTEXT,
            `reposts` LONGTEXT,
            `status` VARCHAR(50) DEFAULT 'active',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // Alter feeds untuk Kolaborator, Circle, dan Mentions jika belum ada
        try {
            $colFeeds = $pdo->query("SHOW COLUMNS FROM `feeds`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('circle_id', $colFeeds)) {
                try { $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `circle_id` VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
            }
            if (!in_array('circle_username', $colFeeds)) {
                try { $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `circle_username` VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
            }
            if (!in_array('collaborator_id', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `collaborator_id` VARCHAR(100) DEFAULT NULL");
            }
            if (!in_array('visibility', $colFeeds)) {
                try { $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `visibility` VARCHAR(30) DEFAULT 'public'"); } catch (Exception $e) {}
            }
            try { $pdo->exec("ALTER TABLE `follows` ADD COLUMN `status` VARCHAR(20) DEFAULT 'accepted'"); } catch (Exception $e) {}
            if (!in_array('collaborator_username', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `collaborator_username` VARCHAR(100) DEFAULT NULL");
            }
            if (!in_array('collaborator_name', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `collaborator_name` VARCHAR(150) DEFAULT NULL");
            }
            if (!in_array('collaborator_avatar', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `collaborator_avatar` TEXT DEFAULT NULL");
            }
            if (!in_array('mentions', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `mentions` LONGTEXT DEFAULT NULL");
            }
            if (!in_array('views', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `views` INT DEFAULT 0");
            }
            if (!in_array('article_image', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `article_image` LONGTEXT DEFAULT NULL");
            }
            if (!in_array('article_url', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `article_url` VARCHAR(500) DEFAULT NULL");
            }
            if (!in_array('poll_data', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `poll_data` LONGTEXT DEFAULT NULL");
            }
            if (!in_array('location_name', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `location_name` VARCHAR(200) DEFAULT NULL");
            }
            if (!in_array('video_url', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `video_url` VARCHAR(500) DEFAULT NULL");
            }
            if (!in_array('video_cover', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `video_cover` LONGTEXT DEFAULT NULL");
            }
            if (!in_array('music_data', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `music_data` LONGTEXT DEFAULT NULL");
            }
            if (!in_array('quote_feed_id', $colFeeds)) {
                $pdo->exec("ALTER TABLE `feeds` ADD COLUMN `quote_feed_id` VARCHAR(100) DEFAULT NULL");
            }
        } catch (Exception $exFCols) {}

        // 7b. Feed Poll Votes (Suara Polling)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `feed_poll_votes` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `feed_id` VARCHAR(100) NOT NULL,
            `user_id` VARCHAR(100) NOT NULL,
            `option_index` INT NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_poll_vote` (`feed_id`, `user_id`),
            INDEX `idx_poll_feed` (`feed_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        // 8. Topics
        $pdo->exec("CREATE TABLE IF NOT EXISTS `topics` (
            `id` VARCHAR(100) PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL UNIQUE,
            `slug` VARCHAR(100) NOT NULL UNIQUE,
            `post_count` INT DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        try {
            $colTopics = $pdo->query("SHOW COLUMNS FROM `topics`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('article_count', $colTopics)) {
                $pdo->exec("ALTER TABLE `topics` ADD COLUMN `article_count` INT DEFAULT 0");
            }
        } catch (Exception $exTCols) {}

        // 9. Follows
        $pdo->exec("CREATE TABLE IF NOT EXISTS `follows` (
            `follower_id` VARCHAR(100) NOT NULL,
            `following_id` VARCHAR(100) NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`follower_id`, `following_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 10. Notifications
        $pdo->exec("CREATE TABLE IF NOT EXISTS `notifications` (
            `id` VARCHAR(100) PRIMARY KEY,
            `user_id` VARCHAR(100) NOT NULL,
            `actor_id` VARCHAR(100) NOT NULL,
            `type` VARCHAR(50) NOT NULL,
            `target_id` VARCHAR(100) DEFAULT NULL,
            `message` TEXT NOT NULL,
            `is_read` TINYINT(1) DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 11. Series
        $pdo->exec("CREATE TABLE IF NOT EXISTS `series` (
            `id` VARCHAR(100) PRIMARY KEY,
            `title` VARCHAR(255) NOT NULL,
            `slug` VARCHAR(255) NOT NULL UNIQUE,
            `description` TEXT,
            `cover_image` TEXT,
            `author_id` VARCHAR(100),
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 12. Direct Messages (Pesan Privat antar Pengguna)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `direct_messages` (
            `id` VARCHAR(100) PRIMARY KEY,
            `sender_id` VARCHAR(100) NOT NULL,
            `receiver_id` VARCHAR(100) NOT NULL,
            `message` TEXT NOT NULL,
            `media_url` VARCHAR(255) DEFAULT NULL,
            `is_read` TINYINT(1) DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_dm_sender_recv` (`sender_id`, `receiver_id`, `created_at`),
            INDEX `idx_dm_receiver_read` (`receiver_id`, `is_read`),
            INDEX `idx_dm_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 12b. Conversation Settings (Arsip / Status Percakapan Per User)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `conversation_settings` (
            `user_id` VARCHAR(100) NOT NULL,
            `partner_id` VARCHAR(100) NOT NULL,
            `is_archived` TINYINT(1) DEFAULT 0,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`user_id`, `partner_id`),
            INDEX `idx_cs_user_archived` (`user_id`, `is_archived`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 13. Reports (Pelaporan Akun, Artikel, Postingan, Balasan, Pesan, Loker)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `reports` (
            `id` VARCHAR(100) PRIMARY KEY,
            `target_type` VARCHAR(50) NOT NULL, -- 'account', 'article', 'post', 'reply', 'message', 'loker'
            `target_id` VARCHAR(100) NOT NULL,
            `target_title` VARCHAR(255) DEFAULT NULL,
            `target_url` VARCHAR(255) DEFAULT NULL,
            `reporter_id` VARCHAR(100) DEFAULT NULL,
            `reporter_username` VARCHAR(100) DEFAULT NULL,
            `reporter_ip` VARCHAR(50) NOT NULL,
            `reason` VARCHAR(100) NOT NULL,
            `notes` TEXT DEFAULT NULL,
            `status` VARCHAR(50) DEFAULT 'pending', -- 'pending', 'reviewed', 'resolved', 'dismissed'
            `action_taken` TEXT DEFAULT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_report_target` (`target_type`, `target_id`),
            INDEX `idx_report_status` (`status`, `created_at`),
            INDEX `idx_report_reporter` (`reporter_id`, `reporter_ip`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        // 13. Circles (Komunitas)
        $pdo->exec("CREATE TABLE IF NOT EXISTS `circles` (
            `id` VARCHAR(100) PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL UNIQUE,
            `name` VARCHAR(150) NOT NULL,
            `category` VARCHAR(100) DEFAULT 'Umum',
            `description` TEXT DEFAULT NULL,
            `avatar` TEXT DEFAULT NULL,
            `banner` TEXT DEFAULT NULL,
            `creator_id` VARCHAR(100) NOT NULL,
            `member_count` INT DEFAULT 1,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 14. Circle Members
        $pdo->exec("CREATE TABLE IF NOT EXISTS `circle_members` (
            `circle_id` VARCHAR(100) NOT NULL,
            `user_id` VARCHAR(100) NOT NULL,
            `role` VARCHAR(50) DEFAULT 'member',
            `joined_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`circle_id`, `user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;

        // 15. Circle Schedules
        $pdo->exec("CREATE TABLE IF NOT EXISTS `circle_schedules` (
            `id` VARCHAR(100) PRIMARY KEY,
            `circle_id` VARCHAR(100) NOT NULL,
            `title` VARCHAR(200) NOT NULL,
            `description` TEXT DEFAULT NULL,
            `event_date` DATETIME NOT NULL,
            `location` VARCHAR(200) DEFAULT 'Online / Gents',
            `created_by` VARCHAR(100) NOT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");;
;

    } catch (Exception $e) {
        error_log("Schema ensure error: " . $e->getMessage());
    }
}

function getDBConnection() {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        ensureTableSchemas($pdo);
        return $pdo;
    } catch (PDOException $e) {
        error_log("MySQL Connection failed: " . $e->getMessage());
        return null;
    }
}

function getJsonInput() {
    $input = file_get_contents('php://input');
    $decoded = json_decode($input, true);
    if (is_array($decoded) && !empty($decoded)) {
        return $decoded;
    }
    if (!empty($_POST)) {
        return $_POST;
    }
    return is_array($decoded) ? $decoded : [];
}


/**
 * Helper sinkronisasi otomatis artikel yang terbit (status = 'publish')
 * agar otomatis langsung muncul sebagai gent post di halaman /feeds dan tab profil penulis
 */
if (!function_exists('syncArticleToFeeds')) {
    function syncArticleToFeeds($articleId, $db = null) {
        if (!$db) {
            $db = getDBConnection();
        }
        if (!$db || empty($articleId)) return false;

        try {
            $stArt = $db->prepare("SELECT * FROM articles WHERE id = ? LIMIT 1");
            $stArt->execute([$articleId]);
            $art = $stArt->fetch();
            if (!$art) return false;

            $status = strtolower(trim($art['status'] ?? 'publish'));
            if ($status !== 'publish' && $status !== '') {
                return false;
            }

            // Cek apakah sudah pernah dibuat gent-nya
            $stCheck = $db->prepare("SELECT id FROM feeds WHERE article_id = ? LIMIT 1");
            $stCheck->execute([$articleId]);
            $existingFeed = $stCheck->fetch();

            $catClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['category'] ?: 'berita'));
            $titleClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['title'] ?: $art['id']));
            $artUrl = '/' . $catClean . '/' . $titleClean;

            // Cari data user author untuk avatar dan username yang akurat
            $authorUsername = 'redaksi';
            $authorName = $art['author'] ?: 'Redaksi GNN';
            $authorAvatar = 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80';
            $authorId = 'usr-art-' . $art['id'];

            if (!empty($art['author_email'])) {
                try {
                    $stU = $db->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1");
                    $stU->execute([$art['author_email'], $art['author']]);
                    $uData = $stU->fetch();
                    if ($uData) {
                        $authorId = $uData['id'];
                        $authorUsername = $uData['username'] ?: strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $uData['name']));
                        $authorName = $uData['name'];
                        if (!empty($uData['avatar'])) {
                            $authorAvatar = $uData['avatar'];
                        }
                    } else {
                        $authorUsername = strtolower(explode('@', $art['author_email'])[0]);
                    }
                } catch (Exception $eu) {}
            }

            if ($existingFeed) {
                // Update feed yang ada
                $stUp = $db->prepare("UPDATE feeds SET content = ?, topic_name = ?, article_title = ?, article_image = ?, article_category = ?, article_url = ?, author = ?, author_username = ?, author_avatar = ? WHERE id = ?");
                $stUp->execute([
                    'Mempublikasikan artikel: "' . $art['title'] . '"',
                    $art['category'],
                    $art['title'],
                    $art['image'] ?? '',
                    $art['category'],
                    $artUrl,
                    $authorName,
                    $authorUsername,
                    $authorAvatar,
                    $existingFeed['id']
                ]);
                return $existingFeed['id'];
            } else {
                // Buat feed baru
                $feedId = 'gent-art-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['id']);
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
                    $authorId,
                    $authorName,
                    $authorUsername,
                    $authorAvatar,
                    $art['created_at'] ?: gmdate('Y-m-d H:i:s')
                ]);
                return $feedId;
            }
        } catch (Exception $e) {
            error_log("syncArticleToFeeds error: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('canViewGentPost')) {
    function canViewGentPost($feedRow, $currentUser, $db = null) {
        $viewerId = $currentUser['id'] ?? '';
        $authorId = $feedRow['author_id'] ?? '';
        if ($viewerId !== '' && $viewerId === $authorId) return true;
        if (($currentUser['role'] ?? '') === 'admin') return true;
        if (!$db) $db = getDBConnection();
        $vis = strtolower(trim($feedRow['visibility'] ?? 'public'));
        if ($vis === '' || $vis === 'public') {
            if ($db && $authorId !== '') {
                try {
                    $stP = $db->prepare("SELECT account_privacy FROM users WHERE id = ? LIMIT 1");
                    $stP->execute([$authorId]);
                    $priv = strtolower(trim((string)$stP->fetchColumn()));
                    if ($priv === 'private') {
                        if ($viewerId === '') return false;
                        $stF = $db->prepare("SELECT 1 FROM follows WHERE follower_id = ? AND following_id = ? AND (status = 'accepted' OR status IS NULL) LIMIT 1");
                        $stF->execute([$viewerId, $authorId]);
                        return (bool)$stF->fetchColumn();
                    }
                } catch (Exception $e) {}
            }
            return true;
        }
        if ($viewerId === '' || !$db || $authorId === '') return false;
        try {
            if ($vis === 'followers') {
                $stF = $db->prepare("SELECT 1 FROM follows WHERE follower_id = ? AND following_id = ? AND (status = 'accepted' OR status IS NULL) LIMIT 1");
                $stF->execute([$viewerId, $authorId]);
                return (bool)$stF->fetchColumn();
            }
            if ($vis === 'friends') {
                $stF1 = $db->prepare("SELECT 1 FROM follows WHERE follower_id = ? AND following_id = ? AND (status = 'accepted' OR status IS NULL) LIMIT 1");
                $stF1->execute([$viewerId, $authorId]);
                $stF2 = $db->prepare("SELECT 1 FROM follows WHERE follower_id = ? AND following_id = ? AND (status = 'accepted' OR status IS NULL) LIMIT 1");
                $stF2->execute([$authorId, $viewerId]);
                return (bool)$stF1->fetchColumn() && (bool)$stF2->fetchColumn();
            }
            if ($vis === 'subscribers') {
                $stS = $db->prepare("SELECT 1 FROM gentspay_subscriptions WHERE subscriber_id = ? AND creator_id = ? AND status = 'active' AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1");
                $stS->execute([$viewerId, $authorId]);
                return (bool)$stS->fetchColumn();
            }
        } catch (Exception $e) {}
        return false;
    }
}
