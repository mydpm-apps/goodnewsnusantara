<?php
/**
 * Good News Nusantara & Gents - Unified Share API
 * Mencatat counter bagikan untuk Gent, Artikel, dan Loker
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');

$db = getDBConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed"]);
    exit();
}

// Ensure content_shares table exists
try {
    $db->exec("CREATE TABLE IF NOT EXISTS `content_shares` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `content_type` ENUM('gent', 'article', 'loker') NOT NULL,
        `content_id` VARCHAR(100) NOT NULL,
        `user_id` VARCHAR(100) DEFAULT NULL,
        `ip_address` VARCHAR(45) DEFAULT NULL,
        `shared_to` VARCHAR(50) DEFAULT 'clipboard',
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_content` (`content_type`, `content_id`),
        INDEX `idx_user` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Add share_count column if not exists in feeds
    $colStmt = $db->query("SHOW COLUMNS FROM `feeds`");
    $feedCols = $colStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('share_count', $feedCols)) {
        $db->exec("ALTER TABLE `feeds` ADD COLUMN `share_count` INT DEFAULT 0");
    }

    // Add share_count column if not exists in articles
    $colStmtArt = $db->query("SHOW COLUMNS FROM `articles`");
    $artCols = $colStmtArt->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('share_count', $artCols)) {
        $db->exec("ALTER TABLE `articles` ADD COLUMN `share_count` INT DEFAULT 0");
    }
} catch (Exception $e) {}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method not allowed. Gunakan POST."]);
    exit();
}

// Read JSON or POST body
$input = [];
$raw = file_get_contents('php://input');
if (!empty($raw)) {
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) $input = $decoded;
}
$contentType = strtolower(trim($input['content_type'] ?? $_POST['content_type'] ?? 'gent'));
$contentId = trim($input['content_id'] ?? $_POST['content_id'] ?? '');
$sharedTo = trim($input['shared_to'] ?? $_POST['shared_to'] ?? 'clipboard');

if (!in_array($contentType, ['gent', 'article', 'loker']) || empty($contentId)) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Parameter content_type dan content_id wajib diisi."]);
    exit();
}

$currentUser = $_SESSION['gnn_user'] ?? null;
$userId = $currentUser['id'] ?? null;
$ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';

$newShareCount = 1;

try {
    // 1. Record share log
    $stInsert = $db->prepare("INSERT INTO content_shares (content_type, content_id, user_id, ip_address, shared_to, created_at) VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
    $stInsert->execute([$contentType, $contentId, $userId, $ipAddress, $sharedTo]);

    // 2. Increment target table counter
    if ($contentType === 'gent') {
        // If contentId starts with gent-art-gnn-, extract article id if needed
        if (strpos($contentId, 'gent-art-gnn-') === 0) {
            $artId = substr($contentId, strlen('gent-art-'));
            $db->prepare("UPDATE articles SET share_count = COALESCE(share_count, 0) + 1 WHERE id = ?")->execute([$artId]);
        }
        $db->prepare("UPDATE feeds SET share_count = COALESCE(share_count, 0) + 1 WHERE id = ?")->execute([$contentId]);
        
        $stC = $db->prepare("SELECT share_count FROM feeds WHERE id = ? LIMIT 1");
        $stC->execute([$contentId]);
        $row = $stC->fetch();
        if ($row) {
            $newShareCount = intval($row['share_count'] ?? 1);
        } else {
            // Check total count from content_shares
            $stCount = $db->prepare("SELECT COUNT(*) as total FROM content_shares WHERE content_type = ? AND content_id = ?");
            $stCount->execute([$contentType, $contentId]);
            $newShareCount = intval($stCount->fetch()['total'] ?? 1);
        }
    } elseif ($contentType === 'article') {
        $db->prepare("UPDATE articles SET share_count = COALESCE(share_count, 0) + 1 WHERE id = ?")->execute([$contentId]);
        $stC = $db->prepare("SELECT share_count FROM articles WHERE id = ? LIMIT 1");
        $stC->execute([$contentId]);
        $row = $stC->fetch();
        $newShareCount = intval($row['share_count'] ?? 1);
    } else {
        // loker
        $stCount = $db->prepare("SELECT COUNT(*) as total FROM content_shares WHERE content_type = ? AND content_id = ?");
        $stCount->execute([$contentType, $contentId]);
        $newShareCount = intval($stCount->fetch()['total'] ?? 1);
    }

    echo json_encode([
        "success" => true,
        "content_type" => $contentType,
        "content_id" => $contentId,
        "share_count" => $newShareCount,
        "message" => "Berhasil membagikan konten."
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Gagal mencatat pembagian: " . $e->getMessage()]);
}
