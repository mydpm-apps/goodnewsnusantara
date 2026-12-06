<?php
/**
 * Good News Nusantara - Follow API (PHP Native)
 * Endpoint untuk mengikuti / berhenti mengikuti pengguna (Follow/Unfollow)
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
require_once __DIR__ . '/badge_helper.php';
header('Content-Type: application/json; charset=UTF-8');

try {
    $db = getDBConnection();
    
    // Auto-create follows & notifications table if not exists
    $db->exec("CREATE TABLE IF NOT EXISTS `follows` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `follower_id` VARCHAR(100) NOT NULL,
        `following_id` VARCHAR(100) NOT NULL,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `unique_follow` (`follower_id`, `following_id`),
        INDEX `idx_follower` (`follower_id`),
        INDEX `idx_following` (`following_id`)
    )");
    // Ensure `id` column exists (in case table was created without it)
    try {
        $db->exec("ALTER TABLE `follows` ADD COLUMN `id` INT AUTO_INCREMENT PRIMARY KEY FIRST");
    } catch (Exception $eAlt) { /* Column already exists */ }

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

    $action = $_GET['action'] ?? 'check';
    $currentUser = $_SESSION['gnn_user'] ?? null;
    $currentUserId = $currentUser['id'] ?? null;

    if ($action === 'toggle') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(["success" => false, "message" => "Metode tidak diizinkan."]);
            exit();
        }

        if (!$currentUserId) {
            http_response_code(401);
            echo json_encode([
                "success" => false, 
                "need_login" => true, 
                "message" => "Silakan masuk ke akun Anda terlebih dahulu untuk mengikuti penulis."
            ]);
            exit();
        }

        $input = getJsonInput();
        $targetUserId = trim($input['target_user_id'] ?? $_POST['target_user_id'] ?? '');

        if (!$targetUserId) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Target user ID wajib diisi."]);
            exit();
        }

        if ($targetUserId === $currentUserId) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Anda tidak dapat mengikuti diri sendiri."]);
            exit();
        }

        // Cek target user
        $stTarget = $db->prepare("SELECT id, name, username FROM users WHERE id = ? LIMIT 1");
        $stTarget->execute([$targetUserId]);
        $targetUser = $stTarget->fetch();
        if (!$targetUser) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Pengguna tidak ditemukan."]);
            exit();
        }

        // Cek apakah sudah follow
        $stCheck = $db->prepare("SELECT 1 FROM follows WHERE follower_id = ? AND following_id = ? LIMIT 1");
        $stCheck->execute([$currentUserId, $targetUserId]);
        $existing = $stCheck->fetch();

        $isFollowing = false;
        if ($existing) {
            // Unfollow
            $stDel = $db->prepare("DELETE FROM follows WHERE follower_id = ? AND following_id = ?");
            $stDel->execute([$currentUserId, $targetUserId]);
            $isFollowing = false;
        } else {
            // Follow
            $stIns = $db->prepare("INSERT INTO follows (follower_id, following_id, created_at) VALUES (?, ?, CURRENT_TIMESTAMP)");
            $stIns->execute([$currentUserId, $targetUserId]);
            $isFollowing = true;

            // Buat Notifikasi untuk target
            $notifId = 'notif-' . time() . '-' . rand(100, 999);
            $actorName = $currentUser['name'] ?? 'Seseorang';
            $notifMsg = "{$actorName} mulai mengikuti Anda di Good News Nusantara.";
            $stNotif = $db->prepare("INSERT INTO notifications (id, user_id, actor_id, type, target_id, message, is_read, created_at) VALUES (?, ?, ?, 'follow', ?, ?, 0, CURRENT_TIMESTAMP)");
            $stNotif->execute([$notifId, $targetUserId, $currentUserId, $currentUserId, $notifMsg]);
        }

        // Ambil hitungan terbaru
        $stFollowers = $db->prepare("SELECT COUNT(*) as cnt FROM follows WHERE following_id = ?");
        $stFollowers->execute([$targetUserId]);
        $followersCount = (int)$stFollowers->fetch()['cnt'];

        $stFollowing = $db->prepare("SELECT COUNT(*) as cnt FROM follows WHERE follower_id = ?");
        $stFollowing->execute([$targetUserId]);
        $followingCount = (int)$stFollowing->fetch()['cnt'];

        echo json_encode([
            "success" => true,
            "is_following" => $isFollowing,
            "followers_count" => $followersCount,
            "following_count" => $followingCount,
            "message" => $isFollowing ? "Berhasil mengikuti {$targetUser['name']}." : "Berhenti mengikuti {$targetUser['name']}."
        ]);
        exit();
    }

    if ($action === 'check') {
        $targetUserId = trim($_GET['target_user_id'] ?? '');
        $isFollowing = false;
        if ($currentUserId && $targetUserId) {
            $stCheck = $db->prepare("SELECT 1 FROM follows WHERE follower_id = ? AND following_id = ? LIMIT 1");
            $stCheck->execute([$currentUserId, $targetUserId]);
            $isFollowing = (bool)$stCheck->fetch();
        }

        $followersCount = 0;
        $followingCount = 0;
        if ($targetUserId) {
            $stFollowers = $db->prepare("SELECT COUNT(*) as cnt FROM follows WHERE following_id = ?");
            $stFollowers->execute([$targetUserId]);
            $followersCount = (int)($stFollowers->fetch()['cnt'] ?? 0);

            $stFollowing = $db->prepare("SELECT COUNT(*) as cnt FROM follows WHERE follower_id = ?");
            $stFollowing->execute([$targetUserId]);
            $followingCount = (int)($stFollowing->fetch()['cnt'] ?? 0);
        }

        echo json_encode([
            "success" => true,
            "is_following" => $isFollowing,
            "followers_count" => $followersCount,
            "following_count" => $followingCount
        ]);
        exit();
    }

    if ($action === 'list') {
        $targetUserId = trim($_GET['target_user_id'] ?? '');
        $type = trim($_GET['type'] ?? 'followers'); // 'followers' or 'following'

        if (!$targetUserId) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Target user ID wajib diisi."]);
            exit();
        }

        $selectCols = "u.id, u.name, u.username, u.avatar, u.role, u.verified_badge,
            COALESCE((
                SELECT SUM(views) FROM articles 
                WHERE (LOWER(author_email) = LOWER(u.email) OR LOWER(author) = LOWER(u.name))
                  AND (status = 'publish' OR status IS NULL OR status = '')
            ), 0) + COALESCE((
                SELECT SUM(views) FROM feeds 
                WHERE (author_id = u.id OR LOWER(author_username) = LOWER(u.username))
                  AND (status = 'active' OR status IS NULL)
            ), 0) AS total_views";

        if ($type === 'following') {
            // Pengguna yang diikuti oleh targetUserId
            $sql = "SELECT {$selectCols}
                    FROM follows f 
                    JOIN users u ON f.following_id = u.id 
                    WHERE f.follower_id = ? 
                    ORDER BY f.created_at DESC LIMIT 100";
        } else {
            // Pengguna yang mengikuti targetUserId
            $sql = "SELECT {$selectCols}
                    FROM follows f 
                    JOIN users u ON f.follower_id = u.id 
                    WHERE f.following_id = ? 
                    ORDER BY f.created_at DESC LIMIT 100";
        }

        $stList = $db->prepare($sql);
        $stList->execute([$targetUserId]);
        $rawUsers = $stList->fetchAll();

        $users = [];
        foreach ($rawUsers as $u) {
            $uBadge = $u['verified_badge'] ?? 'none';
            $uName = strtolower($u['username'] ?? '');
            if ($uBadge === 'none' && in_array($uName, ['gents', 'fadhilalanshor', 'fadhilalanshor511', 'goodnewsnusantara', 'infognextindonesia', 'yoikijatim', 'lumajangtalks', 'abcagency', 'gnextindonesia'])) {
                $uBadge = 'platinum_red';
            }
            $tViews = intval($u['total_views'] ?? 0);
            $pillHtml = function_exists('renderInsightPill') ? renderInsightPill($tViews, $uBadge) : '';
            $badgeHtml = function_exists('renderVerifiedBadge') ? renderVerifiedBadge($uBadge, 'w-3.5 h-3.5') : '';

            $u['verified_badge'] = $uBadge;
            $u['badge_html'] = $badgeHtml;
            $u['pill_html'] = $pillHtml;
            $users[] = $u;
        }

        echo json_encode([
            "success" => true,
            "type" => $type,
            "data" => $users
        ]);
        exit();
    }

    echo json_encode(["success" => false, "message" => "Aksi tidak dikenali."]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Terjadi kesalahan server: " . $e->getMessage()]);
}
