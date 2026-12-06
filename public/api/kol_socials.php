<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');

try {
    $db = getDBConnection();

    // Ensure table exists
    $db->exec("
        CREATE TABLE IF NOT EXISTS `kol_social_accounts` (
            `id` VARCHAR(100) PRIMARY KEY,
            `user_id` VARCHAR(100) NOT NULL,
            `platform` VARCHAR(50) NOT NULL,
            `handle` VARCHAR(150) NOT NULL,
            `url` TEXT DEFAULT NULL,
            `followers` VARCHAR(50) DEFAULT '-',
            `verified` TINYINT(1) DEFAULT 0,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_kol_user` (`user_id`),
            INDEX `idx_kol_platform` (`platform`)
        )
    ");

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        $userId = trim($_GET['user_id'] ?? '');
        if ($userId === '') {
            http_response_code(400);
            echo json_encode(['error' => 'user_id is required']);
            exit;
        }

        $stmt = $db->prepare("SELECT id, user_id, platform, handle, url, followers, verified, created_at FROM `kol_social_accounts` WHERE `user_id` = ? ORDER BY `created_at` DESC");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['verified'] = (bool)$row['verified'];
        }

        echo json_encode(['accounts' => $rows]);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $userId = trim($input['user_id'] ?? '');
        $platform = trim($input['platform'] ?? '');
        $handle = trim($input['handle'] ?? '');
        $url = trim($input['url'] ?? '');
        $followers = trim($input['followers'] ?? '-');
        $id = trim($input['id'] ?? ('kol-' . uniqid()));

        if ($userId === '' || $platform === '' || $handle === '') {
            http_response_code(400);
            echo json_encode(['error' => 'user_id, platform, and handle are required']);
            exit;
        }

        $stmt = $db->prepare("
            INSERT INTO `kol_social_accounts` (`id`, `user_id`, `platform`, `handle`, `url`, `followers`, `verified`)
            VALUES (?, ?, ?, ?, ?, ?, 0)
            ON DUPLICATE KEY UPDATE
                `platform` = VALUES(`platform`),
                `handle` = VALUES(`handle`),
                `url` = VALUES(`url`),
                `followers` = VALUES(`followers`)
        ");
        $stmt->execute([$id, $userId, $platform, $handle, $url, $followers ?: '-']);

        echo json_encode([
            'success' => true,
            'account' => [
                'id' => $id,
                'user_id' => $userId,
                'platform' => $platform,
                'handle' => $handle,
                'url' => $url,
                'followers' => $followers ?: '-',
                'verified' => false,
            ],
        ]);
        exit;
    }

    if ($method === 'DELETE') {
        $id = trim($_GET['id'] ?? '');
        $userId = trim($_GET['user_id'] ?? '');

        if ($id === '' || $userId === '') {
            http_response_code(400);
            echo json_encode(['error' => 'id and user_id are required']);
            exit;
        }

        $stmt = $db->prepare("DELETE FROM `kol_social_accounts` WHERE `id` = ? AND `user_id` = ?");
        $stmt->execute([$id, $userId]);

        echo json_encode(['success' => true]);
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
