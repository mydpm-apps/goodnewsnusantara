<?php
/**
 * Good News Nusantara - Notifications API (PHP Native)
 */

$gnnSessionLifetime = 7 * 86400;
ini_set('session.gc_maxlifetime', (string)$gnnSessionLifetime);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => $gnnSessionLifetime,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=UTF-8');

try {
    $db = getDBConnection();
    
    // Auto-create notifications table if not exists
    $db->exec("CREATE TABLE IF NOT EXISTS `notifications` (
        `id` VARCHAR(100) PRIMARY KEY,
        `user_id` VARCHAR(100) NOT NULL,
        `actor_id` VARCHAR(100) NOT NULL,
        `type` VARCHAR(50) NOT NULL,
        `target_id` VARCHAR(100) DEFAULT NULL,
        `message` TEXT NOT NULL,
        `is_read` TINYINT(1) DEFAULT 0,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_notif_user` (`user_id`, `is_read`, `created_at`)
    )");

    $currentUser = $_SESSION['gnn_user'] ?? null;
    $currentUserId = $currentUser['id'] ?? null;
    $action = $_GET['action'] ?? 'list';

    if (!$currentUserId) {
        http_response_code(401);
        echo json_encode(["success" => false, "need_login" => true, "message" => "Silakan login terlebih dahulu."]);
        exit();
    }

    if ($action === 'list') {
        $st = $db->prepare("SELECT n.*, u.name as actor_name, u.username as actor_username, u.avatar as actor_avatar 
                           FROM notifications n 
                           LEFT JOIN users u ON n.actor_id = u.id 
                           WHERE n.user_id = ? 
                           ORDER BY n.created_at DESC LIMIT 50");
        $st->execute([$currentUserId]);
        $notifs = $st->fetchAll();

        // Hitung unread
        $stUnread = $db->prepare("SELECT COUNT(*) as cnt FROM notifications WHERE user_id = ? AND is_read = 0");
        $stUnread->execute([$currentUserId]);
        $unreadCount = (int)($stUnread->fetch()['cnt'] ?? 0);

        echo json_encode([
            "success" => true,
            "unread_count" => $unreadCount,
            "data" => $notifs
        ]);
        exit();
    }

    if ($action === 'mark_read') {
        $stRead = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
        $stRead->execute([$currentUserId]);
        echo json_encode(["success" => true, "message" => "Semua notifikasi ditandai telah dibaca."]);
        exit();
    }

    echo json_encode(["success" => false, "message" => "Aksi tidak dikenali."]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Terjadi kesalahan: " . $e->getMessage()]);
}
