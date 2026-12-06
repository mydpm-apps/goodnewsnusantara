<?php
/**
 * Good News Nusantara / Gents - Direct Messages API
 * Endpoint untuk percakapan privat (Chat 1-on-1) antar pengguna
 * Mendukung filter: Semua, Belum Dibaca, Permintaan, Diarsipkan, dan Aksi Arsip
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

// Fallback helper jika tidak dimuat dari tempat lain
if (!function_exists('getSafeUserAvatar')) {
    function getSafeUserAvatar($avatar) {
        $avatar = trim($avatar ?? '');
        if (empty($avatar) || $avatar === '[object Object]' || $avatar === 'null' || $avatar === 'undefined') {
            return '/logo_gents/logogents_bw.jpg';
        }
        if (str_starts_with($avatar, 'data:image/') || preg_match('#^https?://#i', $avatar) || str_starts_with($avatar, '/')) {
            return $avatar;
        }
        return '/logo_gents/logogents_bw.jpg';
    }
}

if (!function_exists('renderVerificationBadge')) {
    function renderVerificationBadge($role = 'sahabat', $verified = 0, $verificationTier = 'none') {
        if (function_exists('renderVerifiedBadge')) {
            return renderVerifiedBadge($verificationTier ?: 'none', 'w-3.5 h-3.5');
        }
        return '';
    }
}

header('Content-Type: application/json; charset=UTF-8');

try {
    $db = getDBConnection();
    
    $currentUser = $_SESSION['gnn_user'] ?? null;
    $currentUserId = $currentUser['id'] ?? null;
    $currentUsername = strtolower(trim($currentUser['username'] ?? ''));
    $action = $_GET['action'] ?? 'conversations';

    // Jalankan migrasi skema hanya saat POST (send/consume_media) agar GET (conversations/chat) instan!
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        ensureTableSchemas($db);
        try {
            $cols = $db->query("SHOW COLUMNS FROM direct_messages")->fetchAll(PDO::FETCH_COLUMN);
            $neededCols = [
                'media_type' => "ALTER TABLE direct_messages ADD COLUMN media_type VARCHAR(20) DEFAULT 'text' AFTER media_url",
                'view_limit' => "ALTER TABLE direct_messages ADD COLUMN view_limit INT DEFAULT 0 AFTER media_type",
                'view_duration' => "ALTER TABLE direct_messages ADD COLUMN view_duration INT DEFAULT 0 AFTER view_limit",
                'view_count' => "ALTER TABLE direct_messages ADD COLUMN view_count INT DEFAULT 0 AFTER view_duration",
                'location_lat' => "ALTER TABLE direct_messages ADD COLUMN location_lat DECIMAL(10,7) NULL AFTER view_count",
                'location_lng' => "ALTER TABLE direct_messages ADD COLUMN location_lng DECIMAL(10,7) NULL AFTER location_lat",
                'location_label' => "ALTER TABLE direct_messages ADD COLUMN location_label VARCHAR(255) NULL AFTER location_lng"
            ];
            foreach ($neededCols as $colName => $alterSql) {
                if (!in_array($colName, $cols, true)) {
                    $db->exec($alterSql);
                }
            }
        } catch (Exception $eCol) {}
    }

    if (!$currentUserId) {
        http_response_code(401);
        echo json_encode([
            "success" => false, 
            "need_login" => true, 
            "message" => "Silakan login terlebih dahulu untuk mengakses pesan."
        ]);
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: unread_count (Menghitung total pesan belum dibaca)
    // -------------------------------------------------------------
    if ($action === 'unread_count') {
        // Hitung pesan belum dibaca yang dikirim ke user (by ID atau username lama)
        $stUnread = $db->prepare("
            SELECT COUNT(*) as cnt FROM direct_messages 
            WHERE (receiver_id = ? OR LOWER(receiver_id) = ?) AND is_read = 0
        ");
        $stUnread->execute([$currentUserId, $currentUsername]);
        $unreadTotal = (int)($stUnread->fetch()['cnt'] ?? 0);

        echo json_encode([
            "success" => true,
            "unread_count" => $unreadTotal
        ]);
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: toggle_archive (Arsipkan / Batalkan Arsip Obrolan)
    // -------------------------------------------------------------
    if ($action === 'toggle_archive') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(["success" => false, "message" => "Metode tidak diizinkan."]);
            exit();
        }

        $inputRaw = file_get_contents('php://input');
        $payload = json_decode($inputRaw, true) ?: $_POST;

        $partnerId = trim($payload['partner_id'] ?? '');
        $partnerUsername = trim($payload['partner_username'] ?? '');
        $archiveVal = isset($payload['archive']) ? (int)$payload['archive'] : 1;

        if (!$partnerId && $partnerUsername) {
            $uSt = $db->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
            $uSt->execute([$partnerUsername]);
            $uRow = $uSt->fetch();
            if ($uRow) {
                $partnerId = $uRow['id'];
            }
        }

        if (!$partnerId) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID lawan bicara tidak valid."]);
            exit();
        }

        $st = $db->prepare("
            INSERT INTO conversation_settings (user_id, partner_id, is_archived, updated_at)
            VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE is_archived = VALUES(is_archived), updated_at = NOW()
        ");
        $st->execute([$currentUserId, $partnerId, $archiveVal]);

        echo json_encode([
            "success" => true,
            "message" => ($archiveVal === 1) ? "Percakapan berhasil diarsipkan." : "Percakapan dipindahkan ke kotak masuk.",
            "is_archived" => ($archiveVal === 1)
        ]);
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: conversations (Daftar lawan bicara / Threads dengan Filter)
    // FIX: Cocokkan sender/receiver dgn ID DAN username (legacy data)
    // FIX: is_request logic menggunakan canonical sender_id
    // -------------------------------------------------------------
    if ($action === 'conversations') {
        $filter = trim($_GET['filter'] ?? 'all'); // 'all', 'unread', 'requests', 'archived'

        // Ambil semua pesan yang melibatkan user aktif (by ID atau username lama)
        // Gunakan positional params (?), TIDAK named params (:x) agar tidak ada bug HY093
        $mSt = $db->prepare("
            SELECT id, sender_id, receiver_id, message, media_url, media_type, is_read, created_at
            FROM direct_messages
            WHERE sender_id = ?
               OR receiver_id = ?
               OR (? != '' AND LOWER(sender_id) = ?)
               OR (? != '' AND LOWER(receiver_id) = ?)
            ORDER BY created_at DESC
            LIMIT 150
        ");
        $mSt->execute([
            $currentUserId,
            $currentUserId,
            $currentUsername, $currentUsername,
            $currentUsername, $currentUsername
        ]);
        $recentMsgs = $mSt->fetchAll();

        // Kumpulkan semua raw partner ID/username
        $rawOtherList = [];
        foreach ($recentMsgs as $m) {
            $senderLower = strtolower($m['sender_id']);
            $isMe = ($m['sender_id'] === $currentUserId || ($currentUsername !== '' && $senderLower === $currentUsername));
            $otherRaw = $isMe ? $m['receiver_id'] : $m['sender_id'];
            if (!empty($otherRaw)) {
                $rawOtherList[$otherRaw] = true;
            }
        }

        // Resolusikan ke user resmi: match by id OR username
        $resolvedUserMap = [];
        if (!empty($rawOtherList)) {
            $keys = array_keys($rawOtherList);
            $inPlaceholders = implode(',', array_fill(0, count($keys), '?'));
            $uSt = $db->prepare("
                SELECT id, name, username, avatar, role 
                FROM users 
                WHERE id IN ($inPlaceholders) OR LOWER(username) IN ($inPlaceholders)
            ");
            // Lowercase semua keys untuk username matching
            $lowerKeys = array_map('strtolower', $keys);
            $uSt->execute(array_merge($keys, $lowerKeys));
            foreach ($uSt->fetchAll() as $fdb) {
                $resolvedUserMap[$fdb['id']] = $fdb;
                $resolvedUserMap[strtolower($fdb['username'])] = $fdb;
                $resolvedUserMap[$fdb['username']] = $fdb;
            }
        }

        // Build threads map
        $threadsMap = [];
        foreach ($recentMsgs as $m) {
            $senderLower = strtolower($m['sender_id']);
            $isMe = ($m['sender_id'] === $currentUserId || ($currentUsername !== '' && $senderLower === $currentUsername));
            $otherRaw = $isMe ? $m['receiver_id'] : $m['sender_id'];
            if (!$otherRaw) continue;

            $uInfo = $resolvedUserMap[$otherRaw] ?? ($resolvedUserMap[strtolower($otherRaw)] ?? null);
            if (!$uInfo) continue;
            $canonicalId = $uInfo['id'];

            if (!isset($threadsMap[$canonicalId])) {
                $threadsMap[$canonicalId] = [
                    'user' => $uInfo,
                    'last_message_id' => $m['id'],
                    'last_message' => ($m['message'] !== '' ? $m['message'] : (($m['media_type'] ?? '') === 'audio' ? '🎤 Pesan Suara' : (($m['media_type'] ?? '') === 'location' ? '📍 Lokasi' : (!empty($m['media_url']) ? '📷 Foto' : '')))),
                    // Simpan apakah pesan terakhir dikirim oleh saya (bool)
                    'last_sent_by_me' => $isMe,
                    'last_is_read' => (int)$m['is_read'],
                    'last_message_time' => $m['created_at'],
                    'unread_count' => 0,
                    'sent_by_me_count' => 0
                ];
            }

            if (!$isMe && (int)$m['is_read'] === 0) {
                $threadsMap[$canonicalId]['unread_count']++;
            }
            if ($isMe) {
                $threadsMap[$canonicalId]['sent_by_me_count']++;
            }
        }

        $allThreads = [];

        if (!empty($threadsMap)) {
            $otherIds = array_keys($threadsMap);
            $inPlaceholders = implode(',', array_fill(0, count($otherIds), '?'));

            // Info arsip
            $archiveMap = [];
            try {
                $csSt = $db->prepare("
                    SELECT partner_id, is_archived 
                    FROM conversation_settings 
                    WHERE user_id = ? AND partner_id IN ($inPlaceholders)
                ");
                $csSt->execute(array_merge([$currentUserId], $otherIds));
                foreach ($csSt->fetchAll() as $cs) {
                    $archiveMap[$cs['partner_id']] = (int)$cs['is_archived'];
                }
            } catch (Exception $eAr) {}

            // Info follow
            $followMap = [];
            try {
                $fSt = $db->prepare("
                    SELECT following_id 
                    FROM follows 
                    WHERE follower_id = ? AND following_id IN ($inPlaceholders)
                ");
                $fSt->execute(array_merge([$currentUserId], $otherIds));
                foreach ($fSt->fetchAll() as $f) {
                    $followMap[$f['following_id']] = true;
                }
            } catch (Exception $eFol) {}

            foreach ($threadsMap as $oid => $tData) {
                $uInfo = $tData['user'];

                $allThreads[] = [
                    'user_id' => $uInfo['id'],
                    'name' => $uInfo['name'],
                    'username' => $uInfo['username'],
                    'avatar' => getSafeUserAvatar($uInfo['avatar'] ?? ''),
                    'role' => $uInfo['role'] ?? 'sahabat',
                    'verified' => $uInfo['verified'] ?? 0,
                    'verification_tier' => $uInfo['verification_tier'] ?? 'none',
                    'badge_html' => renderVerificationBadge($uInfo['role'] ?? 'sahabat', $uInfo['verified'] ?? 0, $uInfo['verification_tier'] ?? 'none'),
                    'last_message_id' => $tData['last_message_id'],
                    'last_message' => $tData['last_message'],
                    'last_sent_by_me' => $tData['last_sent_by_me'],
                    'last_is_read' => $tData['last_is_read'],
                    'last_message_time' => $tData['last_message_time'],
                    'is_archived' => !empty($archiveMap[$oid]),
                    'unread_count' => (int)$tData['unread_count'],
                    'is_following_partner' => !empty($followMap[$oid]),
                    'sent_by_me_count' => (int)$tData['sent_by_me_count']
                ];
            }
        }

        // Urutkan berdasarkan waktu pesan terakhir menurun
        usort($allThreads, function($a, $b) {
            return strcmp($b['last_message_time'], $a['last_message_time']);
        });

        // Hitung agregat untuk 4 tab
        $counts = [
            'all' => 0,
            'unread' => 0,
            'requests' => 0,
            'archived' => 0
        ];

        $filteredThreads = [];

        foreach ($allThreads as &$t) {
            $t['unread_count'] = (int)($t['unread_count'] ?? 0);
            $t['is_archived'] = !empty($t['is_archived']);
            $isFollowing = !empty($t['is_following_partner']);
            $sentByMe = (int)($t['sent_by_me_count'] ?? 0) > 0;

            // FIX: Kategori "Permintaan" = pesan masuk dari orang yang belum saya follow
            // DAN saya belum pernah membalas (sent_by_me_count = 0)
            // last_sent_by_me sudah reliable karena tidak tergantung raw sender_id string
            $t['is_request'] = (!$t['is_archived'] && !$isFollowing && !$sentByMe && !$t['last_sent_by_me']);

            // Hitung agregat
            if ($t['is_archived']) {
                $counts['archived']++;
            } elseif ($t['is_request']) {
                $counts['requests']++;
            } else {
                $counts['all']++;
            }

            if ($t['unread_count'] > 0) {
                $counts['unread']++;
            }

            // Saring berdasarkan filter yang diminta
            if ($filter === 'archived') {
                if ($t['is_archived']) $filteredThreads[] = $t;
            } elseif ($filter === 'requests') {
                if ($t['is_request']) $filteredThreads[] = $t;
            } elseif ($filter === 'unread') {
                if ($t['unread_count'] > 0) $filteredThreads[] = $t;
            } else {
                // Filter 'all': Semua obrolan aktif (termasuk yang sent_by_me, bukan arsip, bukan permintaan)
                if (!$t['is_archived'] && !$t['is_request']) {
                    $filteredThreads[] = $t;
                }
            }
        }

        echo json_encode([
            "success" => true,
            "filter" => $filter,
            "counts" => $counts,
            "conversations" => $filteredThreads
        ]);
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: chat (Histori percakapan dengan 1 user tertentu)
    // FIX: Query pesan memakai username lama dan ID baru
    // -------------------------------------------------------------
    if ($action === 'chat') {
        $otherId = trim($_GET['with_user'] ?? '');
        $otherUsernameParam = trim($_GET['with_username'] ?? '');
        $sinceId = trim($_GET['since_id'] ?? '');

        // Cari user tujuan
        $otherUser = null;
        if ($otherId) {
            $uSt = $db->prepare("SELECT id, name, username, avatar, role FROM users WHERE id = ? LIMIT 1");
            $uSt->execute([$otherId]);
            $otherUser = $uSt->fetch();
        }
        if (!$otherUser && $otherUsernameParam) {
            $uSt = $db->prepare("SELECT id, name, username, avatar, role FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
            $uSt->execute([$otherUsernameParam]);
            $otherUser = $uSt->fetch();
        }

        if (!$otherUser && strtolower($otherUsernameParam ?? '') === 'gentscs') {
            try {
                $csId = 'user-gentscs-official';
                $db->prepare("INSERT IGNORE INTO users (id, name, username, email, role, status, verified_badge, bio, created_at) VALUES (?, 'gents CS', 'gentscs', 'cs@gents.my.id', 'admin', 'active', 'blue', 'Layanan Aduan & Bantuan Resmi gentsPay', NOW())")->execute([$csId]);
                $uSt->execute([$otherUsernameParam]);
                $otherUser = $uSt->fetch();
            } catch (Exception $eCs) {}
        }

        if (!$otherUser) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Pengguna tujuan tidak ditemukan."]);
            exit();
        }

        $otherId = $otherUser['id'];
        $otherUsername = strtolower($otherUser['username'] ?? '');

        // Tandai pesan masuk dari lawan bicara sebagai sudah dibaca
        try {
            $upSt = $db->prepare("
                UPDATE direct_messages 
                SET is_read = 1 
                WHERE (sender_id = ? OR LOWER(sender_id) = ?)
                  AND (receiver_id = ? OR LOWER(receiver_id) = ?)
                  AND is_read = 0
            ");
            $upSt->execute([$otherId, $otherUsername, $currentUserId, $currentUsername]);
        } catch (Exception $eUp) {}

        // Mode incremental polling (since_id diberikan)
        if ($sinceId !== '') {
            $mSt = $db->prepare("
                SELECT id, sender_id, receiver_id, message, media_url, media_type, view_limit, view_duration, view_count, location_lat, location_lng, location_label, is_read, created_at
                FROM direct_messages
                WHERE ((sender_id IN (?, ?) AND receiver_id IN (?, ?))
                   OR (sender_id IN (?, ?) AND receiver_id IN (?, ?)))
                  AND id > ?
                ORDER BY created_at ASC
                LIMIT 50
            ");
            $mSt->execute([
                $currentUserId, $currentUsername, $otherId, $otherUsername,
                $otherId, $otherUsername, $currentUserId, $currentUsername,
                $sinceId
            ]);
            $newMessages = $mSt->fetchAll();
            foreach ($newMessages as &$nm) {
                $vLimit = (int)($nm['view_limit'] ?? 0);
                $vCount = (int)($nm['view_count'] ?? 0);
                $isMine = ($nm['sender_id'] === $currentUserId || ($currentUsername !== '' && strtolower($nm['sender_id']) === $currentUsername));
                $nm['is_expired'] = (!$isMine && $vLimit > 0 && $vCount >= $vLimit);
                if ($nm['is_expired']) {
                    $nm['media_url'] = null;
                }
            }

            echo json_encode([
                "success" => true,
                "incremental" => true,
                "messages" => $newMessages
            ]);
            exit();
        }

        // Mode full fetch: Cek status arsip & relasi permintaan
        $isArchived = false;
        try {
            $csSt = $db->prepare("SELECT is_archived FROM conversation_settings WHERE user_id = ? AND partner_id = ? LIMIT 1");
            $csSt->execute([$currentUserId, $otherId]);
            $csRow = $csSt->fetch();
            $isArchived = ($csRow && intval($csRow['is_archived']) === 1);
        } catch (Exception $eCs) {}

        $isFollowing = false;
        try {
            $folSt = $db->prepare("SELECT COUNT(*) FROM follows WHERE follower_id = ? AND following_id = ?");
            $folSt->execute([$currentUserId, $otherId]);
            $isFollowing = (int)$folSt->fetchColumn() > 0;
        } catch (Exception $eFol) {}

        $sentCount = 0;
        try {
            $sentSt = $db->prepare("
                SELECT COUNT(*) FROM direct_messages 
                WHERE (sender_id = ? OR LOWER(sender_id) = ?) 
                  AND (receiver_id = ? OR LOWER(receiver_id) = ?)
            ");
            $sentSt->execute([$currentUserId, $currentUsername, $otherId, $otherUsername]);
            $sentCount = (int)$sentSt->fetchColumn();
        } catch (Exception $eSent) {}

        $isRequest = (!$isArchived && !$isFollowing && $sentCount === 0);

        // Ambil pesan (100 pesan terakhir, cocokkan legacy username & canonical ID)
        $mSt = $db->prepare("
            SELECT id, sender_id, receiver_id, message, media_url, media_type, view_limit, view_duration, view_count, location_lat, location_lng, location_label, is_read, created_at
            FROM direct_messages
            WHERE (sender_id IN (?, ?) AND receiver_id IN (?, ?))
               OR (sender_id IN (?, ?) AND receiver_id IN (?, ?))
            ORDER BY created_at ASC
            LIMIT 100
        ");
        $mSt->execute([
            $currentUserId, $currentUsername, $otherId, $otherUsername,
            $otherId, $otherUsername, $currentUserId, $currentUsername
        ]);
        $messages = $mSt->fetchAll();
        foreach ($messages as &$msgRow) {
            $vLimit = (int)($msgRow['view_limit'] ?? 0);
            $vCount = (int)($msgRow['view_count'] ?? 0);
            $isMine = ($msgRow['sender_id'] === $currentUserId || ($currentUsername !== '' && strtolower($msgRow['sender_id']) === $currentUsername));
            $msgRow['is_expired'] = (!$isMine && $vLimit > 0 && $vCount >= $vLimit);
            if ($msgRow['is_expired']) {
                $msgRow['media_url'] = null;
            }
        }

        // Format data info lawan bicara
        $otherUser['avatar'] = getSafeUserAvatar($otherUser['avatar'] ?? '');
        $otherUser['badge_html'] = renderVerificationBadge($otherUser['role'] ?? 'sahabat', $otherUser['verified'] ?? 0, $otherUser['verification_tier'] ?? 'none');

        echo json_encode([
            "success" => true,
            "target_user" => $otherUser,
            "is_archived" => $isArchived,
            "is_request" => $isRequest,
            "messages" => $messages
        ]);
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: consume_media (Catat pembukaan foto/VN view-once/2x/timed)
    // -------------------------------------------------------------
    if ($action === 'consume_media') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(["success" => false, "message" => "Metode tidak diizinkan."]);
            exit();
        }
        $inputRaw = file_get_contents('php://input');
        $payload = json_decode($inputRaw, true) ?: $_POST;
        $msgId = trim($payload['message_id'] ?? '');
        if (!$msgId) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID pesan tidak valid."]);
            exit();
        }
        $st = $db->prepare("SELECT id, sender_id, receiver_id, view_limit, view_count FROM direct_messages WHERE id = ? LIMIT 1");
        $st->execute([$msgId]);
        $msgRow = $st->fetch();
        if (!$msgRow) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Pesan tidak ditemukan."]);
            exit();
        }
        $isReceiver = ($msgRow['receiver_id'] === $currentUserId || ($currentUsername !== '' && strtolower($msgRow['receiver_id']) === $currentUsername));
        $vLimit = (int)($msgRow['view_limit'] ?? 0);
        $vCount = (int)($msgRow['view_count'] ?? 0);
        if ($isReceiver) {
            $vCount++;
            $up = $db->prepare("UPDATE direct_messages SET view_count = ? WHERE id = ?");
            $up->execute([$vCount, $msgId]);
        }
        $isExpired = ($isReceiver && $vLimit > 0 && $vCount >= $vLimit);
        echo json_encode([
            "success" => true,
            "view_count" => $vCount,
            "view_limit" => $vLimit,
            "is_expired" => $isExpired
        ]);
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: send (Mengirim pesan ke pengguna lain)
    // -------------------------------------------------------------
    if ($action === 'send') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(["success" => false, "message" => "Metode tidak diizinkan."]);
            exit();
        }

        $inputRaw = file_get_contents('php://input');
        $payload = json_decode($inputRaw, true) ?: $_POST;

        $receiverId = trim($payload['receiver_id'] ?? '');
        $receiverUsername = trim($payload['receiver_username'] ?? '');
        $messageText = trim($payload['message'] ?? '');

        // Selalu resolve receiverId ke canonical users.id
        $targetUserRow = null;
        if ($receiverId) {
            $uSt = $db->prepare("SELECT id, username FROM users WHERE id = ? OR LOWER(username) = LOWER(?) LIMIT 1");
            $uSt->execute([$receiverId, $receiverId]);
            $targetUserRow = $uSt->fetch();
        }
        if (!$targetUserRow && $receiverUsername) {
            $uSt = $db->prepare("SELECT id, username FROM users WHERE LOWER(username) = LOWER(?) OR id = ? LIMIT 1");
            $uSt->execute([$receiverUsername, $receiverUsername]);
            $targetUserRow = $uSt->fetch();
        }

        if (!$targetUserRow) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima pesan tidak valid atau tidak ditemukan."]);
            exit();
        }

        $receiverId = $targetUserRow['id'];

        if ($receiverId === $currentUserId) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Anda tidak dapat mengirim pesan ke akun sendiri."]);
            exit();
        }

        $mediaType = trim($payload['media_type'] ?? 'text');
        if (!in_array($mediaType, ['text', 'image', 'audio', 'location'], true)) {
            $mediaType = 'text';
        }
        $viewLimit = max(0, min(2, (int)($payload['view_limit'] ?? 0)));
        $viewDuration = max(0, min(30, (int)($payload['view_duration'] ?? 0)));
        $locLat = isset($payload['location_lat']) && $payload['location_lat'] !== '' ? (float)$payload['location_lat'] : null;
        $locLng = isset($payload['location_lng']) && $payload['location_lng'] !== '' ? (float)$payload['location_lng'] : null;
        $locLabel = trim($payload['location_label'] ?? '') ?: null;

        if ($messageText === '' && empty($_FILES['media']['name']) && $mediaType !== 'location') {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Isi pesan, media, atau lokasi tidak boleh kosong."]);
            exit();
        }
        if ($mediaType === 'location' && ($locLat === null || $locLng === null)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Koordinat lokasi tidak valid."]);
            exit();
        }

        $mediaUrl = null;
        if (!empty($_FILES['media']) && $_FILES['media']['error'] === UPLOAD_ERR_OK) {
            $tmpPath = $_FILES['media']['tmp_name'];
            $fileSize = (int)$_FILES['media']['size'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $tmpPath);
            finfo_close($finfo);

            $imgExtMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $audExtMap = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav'];

            if (isset($imgExtMap[$mime])) {
                if ($fileSize > 25600) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Ukuran foto maksimal 20KB setelah kompresi."]);
                    exit();
                }
                $mediaType = 'image';
                $ext = $imgExtMap[$mime];
            } elseif (isset($audExtMap[$mime])) {
                if ($fileSize > 524288) {
                    http_response_code(400);
                    echo json_encode(["success" => false, "message" => "Ukuran pesan suara maksimal 512KB."]);
                    exit();
                }
                $mediaType = 'audio';
                $ext = $audExtMap[$mime];
            } else {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Format file tidak didukung."]);
                exit();
            }

            $dmDir = __DIR__ . '/../uploads/dm';
            if (!is_dir($dmDir)) {
                @mkdir($dmDir, 0755, true);
            }
            $fileName = 'dm_' . $mediaType . '_' . time() . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
            if (move_uploaded_file($tmpPath, $dmDir . '/' . $fileName)) {
                $mediaUrl = '/uploads/dm/' . $fileName;
            }
        }

        if (mb_strlen($messageText) > 3000) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Pesan terlalu panjang (maksimal 3000 karakter)."]);
            exit();
        }

        $msgId = 'msg_' . time() . '_' . bin2hex(random_bytes(6));
        $now = date('Y-m-d H:i:s');

        $insSt = $db->prepare("
            INSERT INTO direct_messages (id, sender_id, receiver_id, message, media_url, media_type, view_limit, view_duration, view_count, location_lat, location_lng, location_label, is_read, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, 0, ?)
        ");
        $insSt->execute([$msgId, $currentUserId, $receiverId, $messageText, $mediaUrl, $mediaType, $viewLimit, $viewDuration, $locLat, $locLng, $locLabel, $now]);

        // Batalkan arsip otomatis saat mengirim pesan baru
        try {
            $unArch = $db->prepare("UPDATE conversation_settings SET is_archived = 0, updated_at = NOW() WHERE user_id = ? AND partner_id = ?");
            $unArch->execute([$currentUserId, $receiverId]);
        } catch(Exception $exAr) {}

        // Kirim notifikasi ke penerima
        try {
            $notifId = 'notif_' . time() . '_' . bin2hex(random_bytes(4));
            $senderName = $currentUser['name'] ?: ($currentUser['username'] ?: 'Seseorang');
            $preview = mb_substr($messageText, 0, 80);
            if (mb_strlen($messageText) > 80) $preview .= '...';
            $notifMsg = "{$senderName} mengirimkan pesan kepada Anda: \"{$preview}\"";

            $nSt = $db->prepare("
                INSERT INTO notifications (id, user_id, actor_id, type, target_id, message, is_read, created_at)
                VALUES (?, ?, ?, 'message', ?, ?, 0, NOW())
            ");
            $nSt->execute([$notifId, $receiverId, $currentUserId, $msgId, $notifMsg]);
        } catch (Exception $e) {
            error_log("Failed to insert message notification: " . $e->getMessage());
        }

        echo json_encode([
            "success" => true,
            "message" => "Pesan berhasil dikirim.",
            "data" => [
                "id" => $msgId,
                "sender_id" => $currentUserId,
                "receiver_id" => $receiverId,
                "message" => $messageText,
                "media_url" => $mediaUrl,
                "media_type" => $mediaType,
                "view_limit" => $viewLimit,
                "view_duration" => $viewDuration,
                "view_count" => 0,
                "location_lat" => $locLat,
                "location_lng" => $locLng,
                "location_label" => $locLabel,
                "is_read" => 0,
                "created_at" => $now
            ]
        ]);
        exit();
    }

    // -------------------------------------------------------------
    // ACTION: search_users (Cari user untuk memulai obrolan baru)
    // FIX: Hapus filter status agar user apapun termasuk 'gents' muncul
    // -------------------------------------------------------------
    if ($action === 'search_users') {
        $q = ltrim(trim($_GET['q'] ?? ''), '@');
        if (mb_strlen($q) < 2) {
            echo json_encode(["success" => true, "users" => []]);
            exit();
        }

        $term = '%' . strtolower($q) . '%';
        $exactLower = strtolower($q);

        // FIX: Hapus filter status = 'active' — user dengan status NULL/kosong tetap tampil
        // Hanya sembunyikan user yang statusnya 'banned' atau 'deleted'
        $sSt = $db->prepare("
            SELECT id, name, username, avatar, role 
            FROM users 
            WHERE (LOWER(username) LIKE ? OR LOWER(name) LIKE ?)
              AND (status NOT IN ('banned', 'deleted') OR status IS NULL)
              AND id != ?
            ORDER BY (LOWER(username) = ?) DESC, (role = 'admin' OR role = 'reviewer') DESC, name ASC 
            LIMIT 15
        ");
        $sSt->execute([$term, $term, $currentUserId, $exactLower]);
        $foundUsers = $sSt->fetchAll();

        foreach ($foundUsers as &$fu) {
            $fu['avatar'] = getSafeUserAvatar($fu['avatar'] ?? '');
            $fu['badge_html'] = renderVerificationBadge($fu['role'] ?? 'sahabat', $fu['verified'] ?? 0, $fu['verification_tier'] ?? 'none');
        }

        echo json_encode([
            "success" => true,
            "users" => $foundUsers
        ]);
        exit();
    }

    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Aksi tidak dikenali."]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Kesalahan server: " . $e->getMessage()]);
}
