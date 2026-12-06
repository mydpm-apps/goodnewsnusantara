<?php
/**
 * Direct Migration & Repair Runner for gents.my.id
 */
require_once __DIR__ . '/api/config.php';
header('Content-Type: application/json; charset=UTF-8');

$res = [
    'steps' => [],
    'success' => true
];

try {
    $db = getDBConnection();
    if (!$db) {
        throw new Exception("Database connection failed");
    }

    // 1. Add missing columns to users table
    $userCols = [
        'whatsapp' => "VARCHAR(50) DEFAULT NULL",
        'gender' => "VARCHAR(20) DEFAULT 'Laki-laki'",
        'birth_date' => "VARCHAR(50) DEFAULT NULL",
        'country' => "VARCHAR(100) DEFAULT 'Indonesia'",
        'province' => "VARCHAR(100) DEFAULT NULL",
        'city' => "VARCHAR(100) DEFAULT NULL",
        'address' => "TEXT DEFAULT NULL",
        'about' => "TEXT DEFAULT NULL",
        'instagram' => "VARCHAR(100) DEFAULT NULL",
        'twitter' => "VARCHAR(100) DEFAULT NULL",
        'linkedin' => "VARCHAR(100) DEFAULT NULL",
        'website' => "VARCHAR(255) DEFAULT NULL",
        'cover_image' => "LONGTEXT DEFAULT NULL"
    ];

    foreach ($userCols as $col => $def) {
        try {
            $db->exec("ALTER TABLE `users` ADD COLUMN `{$col}` {$def}");
            $res['steps'][] = "Added column {$col} to users";
        } catch (Exception $e) {
            $res['steps'][] = "Column {$col} already exists or error: " . $e->getMessage();
        }
    }

    // 2. Ensure visits table exists
    $db->exec("CREATE TABLE IF NOT EXISTS `visits` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
    $res['steps'][] = "Visits table checked/created";

    // 3. Ensure follows table exists
    $db->exec("CREATE TABLE IF NOT EXISTS `follows` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `follower_id` VARCHAR(100) NOT NULL,
        `following_id` VARCHAR(100) NOT NULL,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `unique_follow` (`follower_id`, `following_id`),
        INDEX `idx_follower` (`follower_id`),
        INDEX `idx_following` (`following_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
    $res['steps'][] = "Follows table checked/created";

    // 4. Restore original high view counts & likes from local backup if found
    $localNewsJson = __DIR__ . '/gnn_news_db.json';
    if (file_exists($localNewsJson)) {
        $newsData = json_decode(file_get_contents($localNewsJson), true);
        if (is_array($newsData)) {
            $upd = $db->prepare("UPDATE articles SET views = GREATEST(views, ?), likes = GREATEST(likes, ?) WHERE id = ? OR title = ?");
            $restoredCount = 0;
            foreach ($newsData as $art) {
                $id = $art['id'] ?? '';
                $title = $art['title'] ?? '';
                $views = intval($art['views'] ?? 0);
                $likes = intval($art['likes'] ?? 0);
                if ($views > 0 || $likes > 0) {
                    $upd->execute([$views, $likes, $id, $title]);
                    $restoredCount++;
                }
            }
            $res['steps'][] = "Restored views/likes for {$restoredCount} articles from backup";
        }
    }

    echo json_encode($res, JSON_PRETTY_PRINT);
} catch (Exception $e) {
    $res['success'] = false;
    $res['error'] = $e->getMessage();
    echo json_encode($res, JSON_PRETTY_PRINT);
}
