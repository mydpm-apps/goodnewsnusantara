<?php
/**
 * One-time repair script: normalize direct_messages sender_id / receiver_id
 * Ubah semua username-string menjadi canonical user ID
 * HAPUS file ini setelah dijalankan!
 */

$gnnSessionLifetime = 7 * 86400;
ini_set('session.gc_maxlifetime', (string)$gnnSessionLifetime);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['lifetime' => $gnnSessionLifetime, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');

try {
    $db = getDBConnection();

    $currentUser = $_SESSION['gnn_user'] ?? null;
    if (!$currentUser) {
        echo json_encode(["error" => "Login dulu"]);
        exit();
    }

    $mode = $_GET['mode'] ?? 'debug';

    // ---- MODE: debug ---- lihat isi raw direct_messages
    if ($mode === 'debug') {
        // Ambil semua pesan (tanpa filter)
        $msgs = $db->query("
            SELECT id, sender_id, receiver_id, LEFT(message,40) as msg_preview, is_read, created_at
            FROM direct_messages
            ORDER BY created_at DESC
            LIMIT 30
        ")->fetchAll(PDO::FETCH_ASSOC);

        // Ambil semua user
        $users = $db->query("
            SELECT id, username, name, status FROM users ORDER BY created_at DESC LIMIT 20
        ")->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            "session_user" => [
                "id" => $currentUser['id'] ?? null,
                "username" => $currentUser['username'] ?? null,
                "name" => $currentUser['name'] ?? null,
            ],
            "total_messages" => count($msgs),
            "messages" => $msgs,
            "users" => $users,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit();
    }

    // ---- MODE: repair ---- normalisasi semua sender/receiver username → canonical ID
    if ($mode === 'repair') {
        // Ambil semua user aktif
        $allUsers = $db->query("SELECT id, username FROM users")->fetchAll(PDO::FETCH_ASSOC);
        $usernameToId = [];
        foreach ($allUsers as $u) {
            $usernameToId[strtolower($u['username'])] = $u['id'];
        }

        $log = [];
        $totalFixed = 0;

        foreach ($usernameToId as $uname => $uid) {
            // Fix receiver_id yang masih berupa username
            $st = $db->prepare("
                UPDATE direct_messages 
                SET receiver_id = ? 
                WHERE LOWER(receiver_id) = ? AND receiver_id != ?
            ");
            $st->execute([$uid, $uname, $uid]);
            $n = $st->rowCount();
            if ($n > 0) {
                $log[] = "receiver_id: '{$uname}' → '{$uid}' ({$n} rows)";
                $totalFixed += $n;
            }

            // Fix sender_id yang masih berupa username
            $st2 = $db->prepare("
                UPDATE direct_messages 
                SET sender_id = ? 
                WHERE LOWER(sender_id) = ? AND sender_id != ?
            ");
            $st2->execute([$uid, $uname, $uid]);
            $n2 = $st2->rowCount();
            if ($n2 > 0) {
                $log[] = "sender_id: '{$uname}' → '{$uid}' ({$n2} rows)";
                $totalFixed += $n2;
            }
        }

        echo json_encode([
            "success" => true,
            "total_fixed" => $totalFixed,
            "log" => $log,
            "note" => "Hapus file repair_dm.php setelah selesai!"
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit();
    }

    echo json_encode(["error" => "Tambahkan ?mode=debug atau ?mode=repair di URL"]);

} catch (Exception $e) {
    echo json_encode(["error" => $e->getMessage()]);
}
