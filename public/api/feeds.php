<?php
/**
 * Good News Nusantara - Feeds API (PHP Native)
 * Endpoint untuk mempublikasikan Gent & mengambil Feeds
 */

$gnnSessionLifetime = 7 * 86400;
ini_set('session.gc_maxlifetime', (string)$gnnSessionLifetime);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => $gnnSessionLifetime,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';

// Handler Vote Polling Real-time (action=vote_poll)
if (($_GET['action'] ?? '') === 'vote_poll' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    $db = getDBConnection();
    $curUser = $_SESSION['gnn_user'] ?? null;
    if (!$curUser) {
        http_response_code(401);
        echo json_encode(['success' => false, 'need_login' => true, 'message' => 'Silakan masuk untuk ikut polling.']);
        exit();
    }
    $rawBody = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $fId = trim($rawBody['feed_id'] ?? '');
    $optIdx = intval($rawBody['option_index'] ?? -1);
    if (!$fId || $optIdx < 0) {
        echo json_encode(['success' => false, 'message' => 'Data polling tidak valid.']);
        exit();
    }
    try {
        $stF = $db->prepare("SELECT poll_data FROM feeds WHERE id = ? LIMIT 1");
        $stF->execute([$fId]);
        $rowF = $stF->fetch();
        $poll = json_decode($rowF['poll_data'] ?? '', true);
        if (!$poll || !isset($poll['options'][$optIdx])) {
            echo json_encode(['success' => false, 'message' => 'Opsi polling tidak ditemukan.']);
            exit();
        }
        // Cek apakah user sudah vote
        $stChk = $db->prepare("SELECT option_index FROM feed_poll_votes WHERE feed_id = ? AND user_id = ? LIMIT 1");
        $stChk->execute([$fId, $curUser['id']]);
        if ($stChk->fetch()) {
            echo json_encode(['success' => false, 'already_voted' => true, 'poll' => $poll, 'message' => 'Anda sudah memberikan suara.']);
            exit();
        }
        $db->prepare("INSERT INTO feed_poll_votes (feed_id, user_id, option_index) VALUES (?, ?, ?)")->execute([$fId, $curUser['id'], $optIdx]);
        $poll['options'][$optIdx]['votes'] = intval($poll['options'][$optIdx]['votes'] ?? 0) + 1;
        $poll['total_votes'] = intval($poll['total_votes'] ?? 0) + 1;
        $db->prepare("UPDATE feeds SET poll_data = ? WHERE id = ?")->execute([json_encode($poll, JSON_UNESCAPED_UNICODE), $fId]);
        echo json_encode(['success' => true, 'poll' => $poll]);
    } catch (Exception $eP) {
        echo json_encode(['success' => false, 'message' => $eP->getMessage()]);
    }
    exit();
}

// Helper: slugify text safely
if (!function_exists('slugify')) {
    function slugify($text) {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text ?? '');
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? 'gent' : $text;
    }
}

// Helper: read raw JSON input if Content-Type is application/json
if (!function_exists('getJsonInput')) {
    function getJsonInput() {
        $raw = file_get_contents('php://input');
        if (!empty($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }
}

// SSO Persistent Remember Cookie Handler
define('GNN_REMEMBER_COOKIE', 'gnn_studio_auth');
define('GNN_REMEMBER_SECRET', 'gnn_secret_salt_2026_nusantara_key');

try {
    $db = getDBConnection();
    if (!$db) {
        throw new Exception("Koneksi database gagal.");
    }

    // Auto-create feeds table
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
        `media` LONGTEXT DEFAULT NULL,
        `status` VARCHAR(50) DEFAULT 'active',
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    try {
        $colStmt = $db->query("SHOW COLUMNS FROM `feeds`");
        $existingCols = $colStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('reposts', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `reposts` LONGTEXT DEFAULT NULL");
        }
        if (!in_array('likes', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `likes` LONGTEXT DEFAULT NULL");
        }
        if (!in_array('media', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `media` LONGTEXT DEFAULT NULL");
        }
        if (!in_array('type', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `type` VARCHAR(20) DEFAULT 'gent'");
        }
        if (!in_array('article_id', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `article_id` VARCHAR(100) DEFAULT NULL");
        }
        if (!in_array('article_title', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `article_title` VARCHAR(255) DEFAULT NULL");
        }
        if (!in_array('article_image', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `article_image` LONGTEXT DEFAULT NULL");
        }
        if (!in_array('article_category', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `article_category` VARCHAR(100) DEFAULT NULL");
        }
        if (!in_array('article_url', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `article_url` VARCHAR(255) DEFAULT NULL");
        }
        if (!in_array('share_count', $existingCols)) {
            $db->exec("ALTER TABLE `feeds` ADD COLUMN `share_count` INT DEFAULT 0");
        }
    } catch (Exception $e) {}

    $db->exec("CREATE TABLE IF NOT EXISTS `topics` (
        `id` VARCHAR(100) PRIMARY KEY,
        `name` VARCHAR(100) NOT NULL UNIQUE,
        `post_count` INT DEFAULT 1,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    $currentUser = $_SESSION['gnn_user'] ?? null;

    // Check auto-login via persistent remember cookie if session is empty
    if (!$currentUser && !empty($_COOKIE[GNN_REMEMBER_COOKIE])) {
        $raw = base64_decode($_COOKIE[GNN_REMEMBER_COOKIE]);
        $parts = explode('|', $raw);
        if (count($parts) === 3) {
            list($cUserId, $cExpires, $cSig) = $parts;
            if (intval($cExpires) >= time()) {
                $expectedSig = hash_hmac('sha256', $cUserId . '|' . $cExpires, GNN_REMEMBER_SECRET);
                if (hash_equals($expectedSig, $cSig)) {
                    try {
                        $stmtAuto = $db->prepare("SELECT * FROM users WHERE id = ?");
                        $stmtAuto->execute([$cUserId]);
                        $autoUser = $stmtAuto->fetch();
                        if ($autoUser && strtolower($autoUser['status'] ?? 'active') === 'active') {
                            $isAdminEmail = (strtolower($autoUser['email']) === 'fadhilalanshor511@gmail.com' || strtolower($autoUser['email']) === 'admin@gnn.my.id' || strtolower($autoUser['username']) === 'admin');
                            $autoRole = $isAdminEmail ? 'admin' : ($autoUser['role'] ?? 'sahabat');
                            $_SESSION['gnn_user'] = [
                                'id' => $autoUser['id'],
                                'name' => $autoUser['name'],
                                'username' => $autoUser['username'],
                                'email' => $autoUser['email'],
                                'role' => $autoRole,
                                'avatar' => $autoUser['avatar'] ?? ''
                            ];
                            $currentUser = $_SESSION['gnn_user'];
                        }
                    } catch (Exception $e) {}
                }
            }
        }
    }

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'POST') {
        // Handle Action (Like / Repost)
        $action = $_GET['action'] ?? '';
        $targetFeedId = $_GET['id'] ?? '';

        if ($action === 'repost' && !empty($targetFeedId)) {
            if (!$currentUser) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(401);
                echo json_encode(["success" => false, "need_login" => true, "message" => "Harus login untuk repost Gent."]);
                exit();
            }

            $currentUsername = strtolower($currentUser['username'] ?? explode('@', $currentUser['email'])[0]);

            $stF = $db->prepare("SELECT reposts, author_id FROM feeds WHERE id = ? LIMIT 1");
            $stF->execute([$targetFeedId]);
            $feedRow = $stF->fetch();

            if (!$feedRow) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Gent tidak ditemukan."]);
                exit();
            }

            $repostsArr = !empty($feedRow['reposts']) ? json_decode($feedRow['reposts'], true) : [];
            if (!is_array($repostsArr)) $repostsArr = [];

            $idx = -1;
            foreach ($repostsArr as $k => $u) {
                if (strtolower($u) === $currentUsername) {
                    $idx = $k;
                    break;
                }
            }

            $isReposted = false;
            if ($idx === -1) {
                $repostsArr[] = $currentUsername;
                $isReposted = true;
            } else {
                array_splice($repostsArr, $idx, 1);
                $isReposted = false;
            }

            $db->prepare("UPDATE feeds SET reposts = ? WHERE id = ?")->execute([json_encode(array_values($repostsArr)), $targetFeedId]);

            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "success" => true,
                "repostsCount" => count($repostsArr),
                "isReposted" => $isReposted
            ]);
            exit();
        }

        if ($action === 'like' && !empty($targetFeedId)) {
            if (!$currentUser) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(401);
                echo json_encode(["success" => false, "need_login" => true, "message" => "Harus login untuk menyukai Gent."]);
                exit();
            }

            $currentUsername = strtolower($currentUser['username'] ?? explode('@', $currentUser['email'])[0]);

            $stF = $db->prepare("SELECT likes, author_id FROM feeds WHERE id = ? LIMIT 1");
            $stF->execute([$targetFeedId]);
            $feedRow = $stF->fetch();

            if (!$feedRow) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Gent tidak ditemukan."]);
                exit();
            }

            $likesArr = !empty($feedRow['likes']) ? json_decode($feedRow['likes'], true) : [];
            if (!is_array($likesArr)) $likesArr = [];

            $idx = -1;
            foreach ($likesArr as $k => $u) {
                if (strtolower($u) === $currentUsername) {
                    $idx = $k;
                    break;
                }
            }

            $isLiked = false;
            if ($idx === -1) {
                $likesArr[] = $currentUsername;
                $isLiked = true;
            } else {
                array_splice($likesArr, $idx, 1);
                $isLiked = false;
            }

            $db->prepare("UPDATE feeds SET likes = ? WHERE id = ?")->execute([json_encode(array_values($likesArr)), $targetFeedId]);

            // Notify feed author about new like (only if liker != author)
            if ($isLiked && ($feedRow['author_id'] ?? '') !== ($currentUser['id'] ?? '')) {
                try {
                    $notifId = 'notif-like-' . time() . '-' . rand(100, 999);
                    $actorName = $currentUser['name'] ?? 'Seseorang';
                    $notifMsg = "{$actorName} menyukai Gent Anda.";
                    $stNotif = $db->prepare("INSERT INTO notifications (id, user_id, actor_id, type, target_id, message, is_read, created_at) VALUES (?, ?, ?, 'like', ?, ?, 0, CURRENT_TIMESTAMP)");
                    $stNotif->execute([$notifId, $feedRow['author_id'], $currentUser['id'], $targetFeedId, $notifMsg]);
                } catch (Exception $e) {}
            }

            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "success" => true,
                "likesCount" => count($likesArr),
                "userLiked" => $isLiked
            ]);
            exit();
        }

        if ($action === 'delete') {
            $currentUser = $_SESSION['gnn_user'] ?? null;
            if (!$currentUser) {
                http_response_code(401);
                echo json_encode(["success" => false, "message" => "Harap masuk terlebih dahulu."]);
                exit();
            }

            $input = getJsonInput();
            $delFeedId = trim($input['feed_id'] ?? $_POST['feed_id'] ?? $targetFeedId ?? '');

            if (!$delFeedId) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "ID postingan tidak valid."]);
                exit();
            }

            $stCheck = $db->prepare("SELECT * FROM feeds WHERE id = ? LIMIT 1");
            $stCheck->execute([$delFeedId]);
            $feedPost = $stCheck->fetch();

            if (!$feedPost) {
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Postingan tidak ditemukan."]);
                exit();
            }

            $currentUid = strval($currentUser['id'] ?? '');
            $currentUname = strtolower(strval($currentUser['username'] ?? ''));
            $postAuthorId = strval($feedPost['author_id'] ?? '');
            $postAuthorUname = strtolower(strval($feedPost['author_username'] ?? ''));
            $isAdmin = in_array(strtolower($currentUser['role'] ?? ''), ['admin', 'superadmin', 'editor']);

            if (!$isAdmin && $currentUid !== $postAuthorId && $currentUname !== $postAuthorUname) {
                http_response_code(403);
                echo json_encode(["success" => false, "message" => "Anda tidak memiliki izin menghapus postingan ini."]);
                exit();
            }

            $stDel = $db->prepare("UPDATE feeds SET status = 'deleted' WHERE id = ?");
            $stDel->execute([$delFeedId]);

            echo json_encode(["success" => true, "message" => "Gent berhasil dihapus."]);
            exit();
        }

        if ($action === 'edit' || $action === 'update') {
            $currentUser = $_SESSION['gnn_user'] ?? null;
            if (!$currentUser) {
                http_response_code(401);
                echo json_encode(["success" => false, "message" => "Harap masuk terlebih dahulu."]);
                exit();
            }

            $input = getJsonInput();
            $editFeedId = trim($input['feed_id'] ?? $_POST['feed_id'] ?? $targetFeedId ?? '');
            $newContent = trim($input['content'] ?? $_POST['content'] ?? '');
            $newTopicName = trim($input['topic_name'] ?? $_POST['topic_name'] ?? '');

            if (!$editFeedId || empty($newContent)) {
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "ID dan konten Gent wajib diisi."]);
                exit();
            }

            $stCheck = $db->prepare("SELECT * FROM feeds WHERE id = ? LIMIT 1");
            $stCheck->execute([$editFeedId]);
            $feedPost = $stCheck->fetch();

            if (!$feedPost) {
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Postingan tidak ditemukan."]);
                exit();
            }

            $currentUid = strval($currentUser['id'] ?? '');
            $currentUname = strtolower(strval($currentUser['username'] ?? ''));
            $postAuthorId = strval($feedPost['author_id'] ?? '');
            $postAuthorUname = strtolower(strval($feedPost['author_username'] ?? ''));
            $isAdmin = in_array(strtolower($currentUser['role'] ?? ''), ['admin', 'superadmin', 'editor']);

            if (!$isAdmin && $currentUid !== $postAuthorId && $currentUname !== $postAuthorUname) {
                http_response_code(403);
                echo json_encode(["success" => false, "message" => "Anda tidak memiliki izin mengedit postingan ini."]);
                exit();
            }

            $cleanTopic = ltrim(trim($newTopicName), '#>');
            if (!empty($cleanTopic)) {
                $stUpd = $db->prepare("UPDATE feeds SET content = ?, topic_name = ? WHERE id = ?");
                $stUpd->execute([$newContent, $cleanTopic, $editFeedId]);
            } else {
                $stUpd = $db->prepare("UPDATE feeds SET content = ? WHERE id = ?");
                $stUpd->execute([$newContent, $editFeedId]);
            }

            echo json_encode([
                "success" => true,
                "message" => "Gent berhasil diperbarui.",
                "content" => $newContent,
                "topic_name" => $cleanTopic
            ]);
            exit();
        }

        if (!$currentUser) {
            if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(401);
                echo json_encode(["success" => false, "need_login" => true, "message" => "Silakan masuk ke akun Anda untuk mengirim Gent."]);
                exit();
            } else {
                header("Location: /studio/?tab=login&redirect=" . urlencode('/feeds'));
                exit();
            }
        }

        $input = getJsonInput();
        $content = trim($input['content'] ?? $_POST['content'] ?? '');
        $topicId = trim($input['topic_id'] ?? $_POST['topic_id'] ?? '');
        $newTopicName = trim($input['new_topic_name'] ?? $_POST['new_topic_name'] ?? '');
        $collaboratorUsername = trim($input['collaborator_username'] ?? $_POST['collaborator_username'] ?? '');
        $mediaRaw = trim($input['media'] ?? $input['media_url'] ?? $_POST['media_data'] ?? $_POST['media_url'] ?? '');
        $replyToId = trim($input['reply_to_id'] ?? $_POST['reply_to_id'] ?? '');

        if (empty($content)) {
            if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
                header('Content-Type: application/json; charset=UTF-8');
                http_response_code(400);
                echo json_encode(["success" => false, "message" => "Konten Gent tidak boleh kosong."]);
                exit();
            } else {
                header("Location: /feeds?error=" . urlencode("Konten Gent tidak boleh kosong."));
                exit();
            }
        }

        $feedId = 'gent-' . time() . '-' . rand(100, 999);
        $topicName = '';

        // Aturan: 1 Postingan Hanya 1 Topik
        // Prioritas: 1) new_topic_name (jika user membuat topik baru on-the-fly), 2) topic_id yang dipilih, 3) hashtag pertama di content jika ada
        if (!empty($newTopicName)) {
            $cleanTopName = ltrim(trim($newTopicName), '#');
            $cleanTopSlug = slugify($cleanTopName) ?: ('top-' . md5($cleanTopName));
            $newTopId = 'top-' . $cleanTopSlug;
            try {
                $stTopIns = $db->prepare("INSERT INTO topics (id, name, slug, post_count, article_count, created_at) VALUES (?, ?, ?, 1, 0, NOW()) ON DUPLICATE KEY UPDATE post_count = post_count + 1, name = VALUES(name)");
                $stTopIns->execute([$newTopId, $cleanTopName, $cleanTopSlug]);
                $topicId = $newTopId;
                $topicName = $cleanTopName;
            } catch (Exception $eTop) {}
        } elseif (!empty($topicId)) {
            $stTop = $db->prepare("SELECT id, name FROM topics WHERE id = ? OR name = ? OR slug = ? LIMIT 1");
            $stTop->execute([$topicId, $topicId, $topicId]);
            $topRow = $stTop->fetch();
            if ($topRow) {
                $topicId = $topRow['id'];
                $topicName = $topRow['name'];
                try {
                    $db->prepare("UPDATE topics SET post_count = post_count + 1 WHERE id = ?")->execute([$topicId]);
                } catch (Exception $e) {}
            }
        }

        // Ekstrak mentions (@username) dari isi konten
        $mentionsList = [];
        preg_match_all('/@([a-zA-Z0-9_.-]+)/', $content, $mMatches);
        if (!empty($mMatches[1])) {
            foreach ($mMatches[1] as $mUser) {
                $mUserClean = strtolower(trim($mUser));
                if (!in_array($mUserClean, $mentionsList)) {
                    $mentionsList[] = $mUserClean;
                }
            }
        }
        $mentionsJson = !empty($mentionsList) ? json_encode(array_values($mentionsList)) : null;

        // Ambil data kolaborator jika diisi
        $collabId = null;
        $collabUsername = null;
        $collabName = null;
        $collabAvatar = null;
        if (!empty($collaboratorUsername)) {
            $cUserClean = ltrim(strtolower(trim($collaboratorUsername)), '@');
            if ($cUserClean !== strtolower($currentUser['username'] ?? '')) {
                try {
                    $stCollab = $db->prepare("SELECT id, username, name, avatar FROM users WHERE LOWER(username) = ? LIMIT 1");
                    $stCollab->execute([$cUserClean]);
                    $collabRow = $stCollab->fetch();
                    if ($collabRow) {
                        $collabId = $collabRow['id'];
                        $collabUsername = $collabRow['username'];
                        $collabName = $collabRow['name'];
                        $collabAvatar = $collabRow['avatar'];
                    }
                } catch (Exception $eCollab) {}
            }
        }

        // Process uploaded image or media URL
        $mediaUrls = [];
        if (!empty($mediaRaw)) {
            if (str_starts_with($mediaRaw, 'data:image/')) {
                // Save base64 image to /uploads/feeds/
                try {
                    $uploadsFeedsDir = __DIR__ . '/../uploads/feeds';
                    if (!is_dir($uploadsFeedsDir)) {
                        @mkdir($uploadsFeedsDir, 0755, true);
                    }
                    $safeImgId = 'feed_' . time() . '_' . rand(100, 999);
                    if (preg_match('#^data:image/(png|jpeg|jpg|webp);base64,(.+)$#is', $mediaRaw, $imgMatch)) {
                        $rawBin = base64_decode($imgMatch[2]);
                        if (!empty($rawBin)) {
                            $filePath = $uploadsFeedsDir . '/' . $safeImgId . '.jpg';
                            if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                                $im = @imagecreatefromstring($rawBin);
                                if ($im) {
                                    @imagejpeg($im, $filePath, 85);
                                    imagedestroy($im);
                                } else {
                                    @file_put_contents($filePath, $rawBin);
                                }
                            } else {
                                @file_put_contents($filePath, $rawBin);
                            }
                            $mediaUrls[] = '/uploads/feeds/' . $safeImgId . '.jpg';
                        }
                    }
                } catch (Exception $e) {}
            } elseif (filter_var($mediaRaw, FILTER_VALIDATE_URL)) {
                $mediaUrls[] = $mediaRaw;
            }
        }

        // Check if there is direct file upload via $_FILES
        if (!empty($_FILES['media_file']) && $_FILES['media_file']['error'] === UPLOAD_ERR_OK) {
            try {
                $uploadsFeedsDir = __DIR__ . '/../uploads/feeds';
                if (!is_dir($uploadsFeedsDir)) {
                    @mkdir($uploadsFeedsDir, 0755, true);
                }
                $safeImgId = 'feed_' . time() . '_' . rand(100, 999);
                $filePath = $uploadsFeedsDir . '/' . $safeImgId . '.jpg';
                $tmpPath = $_FILES['media_file']['tmp_name'];
                $rawBin = file_get_contents($tmpPath);
                if (!empty($rawBin)) {
                    if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                        $im = @imagecreatefromstring($rawBin);
                        if ($im) {
                            @imagejpeg($im, $filePath, 85);
                            imagedestroy($im);
                        } else {
                            @move_uploaded_file($tmpPath, $filePath);
                        }
                    } else {
                        @move_uploaded_file($tmpPath, $filePath);
                    }
                    $mediaUrls[] = '/uploads/feeds/' . $safeImgId . '.jpg';
                }
            } catch (Exception $e) {}
        }

        // Multi-foto / GIF URLs dari media_data_list (JSON array)
        $mediaListRaw = trim($_POST['media_data_list'] ?? '');
        if (!empty($mediaListRaw)) {
            $decodedList = json_decode($mediaListRaw, true);
            if (is_array($decodedList)) {
                $uploadsFeedsDir = __DIR__ . '/../uploads/feeds';
                if (!is_dir($uploadsFeedsDir)) @mkdir($uploadsFeedsDir, 0755, true);
                foreach ($decodedList as $mIdx => $mItem) {
                    if (!is_string($mItem) || empty($mItem)) continue;
                    if (strpos($mItem, 'data:image/') === 0) {
                        $ext = (strpos($mItem, 'image/gif') !== false) ? 'gif' : 'jpg';
                        $safeImgId = 'feed_' . time() . '_' . $mIdx . '_' . rand(100, 999);
                        $rawB64 = preg_replace('/^data:image\/\w+;base64,/', '', $mItem);
                        $bin = base64_decode($rawB64);
                        if ($bin) {
                            file_put_contents($uploadsFeedsDir . '/' . $safeImgId . '.' . $ext, $bin);
                            $mediaUrls[] = '/uploads/feeds/' . $safeImgId . '.' . $ext;
                        }
                    } elseif (filter_var($mItem, FILTER_VALIDATE_URL) || strpos($mItem, '/') === 0) {
                        $mediaUrls[] = $mItem;
                    }
                }
            }
        }

        // Video Upload (<= 5MB kapasitas server) + Video Cover
        $videoUrl = null;
        $videoCover = null;
        if (!empty($_FILES['video_file']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK) {
            try {
                $uploadsVidDir = __DIR__ . '/../uploads/videos';
                if (!is_dir($uploadsVidDir)) @mkdir($uploadsVidDir, 0755, true);
                $vExt = strtolower(pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION) ?: 'mp4');
                if (in_array($vExt, ['mp4', 'webm', 'mov', 'm4v'])) {
                    $safeVidId = 'vid_' . time() . '_' . rand(100, 999);
                    $vidPath = $uploadsVidDir . '/' . $safeVidId . '.' . $vExt;
                    if (@move_uploaded_file($_FILES['video_file']['tmp_name'], $vidPath)) {
                        $videoUrl = '/uploads/videos/' . $safeVidId . '.' . $vExt;
                    }
                }
            } catch (Exception $eV) {}
        }
        $rawVideoCover = trim($_POST['video_cover_data'] ?? '');
        if (!empty($rawVideoCover) && strpos($rawVideoCover, 'data:image/') === 0) {
            $uploadsVidDir = __DIR__ . '/../uploads/videos';
            if (!is_dir($uploadsVidDir)) @mkdir($uploadsVidDir, 0755, true);
            $safeCovId = 'cov_' . time() . '_' . rand(100, 999) . '.jpg';
            $binCov = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', $rawVideoCover));
            if ($binCov) {
                file_put_contents($uploadsVidDir . '/' . $safeCovId, $binCov);
                $videoCover = '/uploads/videos/' . $safeCovId;
            }
        }

        // Polling Data
        $pollDataJson = null;
        $pollOptions = $_POST['poll_options'] ?? [];
        if (is_array($pollOptions)) {
            $cleanOpts = array_values(array_filter(array_map('trim', $pollOptions), fn($o) => $o !== ''));
            if (count($cleanOpts) >= 2) {
                $pollHours = max(1, min(168, intval($_POST['poll_hours'] ?? 24)));
                $pollObj = [
                    'options' => array_map(fn($txt) => ['text' => $txt, 'votes' => 0], array_slice($cleanOpts, 0, 4)),
                    'expires_at' => gmdate('Y-m-d H:i:s', time() + ($pollHours * 3600)),
                    'total_votes' => 0
                ];
                $pollDataJson = json_encode($pollObj, JSON_UNESCAPED_UNICODE);
            }
        }

        // Lokasi (Sharelok) & Musik (iTunes)
        $locationName = trim($_POST['location_name'] ?? '') ?: null;
        $musicDataJson = null;
        $rawMusic = trim($_POST['music_data'] ?? '');
        if (!empty($rawMusic)) {
            $mDec = json_decode($rawMusic, true);
            if (is_array($mDec) && !empty($mDec['title'])) {
                $musicDataJson = json_encode($mDec, JSON_UNESCAPED_UNICODE);
            }
        }

        $mediaJson = !empty($mediaUrls) ? json_encode($mediaUrls) : null;
        $circleId = trim($_POST['circle_id'] ?? '') ?: null;
        $circleUsername = trim($_POST['circle_username'] ?? '') ?: null;
        $quoteFeedId = trim($_POST['quote_feed_id'] ?? '') ?: null;

        $visibility = trim($_POST['visibility'] ?? 'public');
        if (!in_array($visibility, ['public', 'followers', 'friends', 'subscribers'], true)) {
            $visibility = 'public';
        }
        $stIns = $db->prepare("INSERT INTO feeds (id, content, topic_id, topic_name, author_id, author, author_username, author_avatar, collaborator_id, collaborator_username, collaborator_name, collaborator_avatar, mentions, media, reply_to_id, circle_id, circle_username, poll_data, location_name, video_url, video_cover, music_data, quote_feed_id, visibility, likes, reposts, reply_count, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
        $stIns->execute([
            $feedId,
            $content,
            $topicId,
            $topicName,
            $currentUser['id'],
            $currentUser['name'] ?? 'Sahabat GNN',
            $currentUser['username'] ?? 'sahabat',
            $currentUser['avatar'] ?? '',
            $collabId,
            $collabUsername,
            $collabName,
            $collabAvatar,
            $mentionsJson,
            $mediaJson,
            !empty($replyToId) ? $replyToId : null,
            $circleId,
            $circleUsername,
            $pollDataJson,
            $locationName,
            $videoUrl,
            $videoCover,
            $musicDataJson,
            $quoteFeedId,
            $visibility,
            gmdate('Y-m-d H:i:s')
        ]);

        // Simpan lanjutan utas / balasan langsung ke gent sendiri jika ada
        $threadReplies = $_POST['thread_replies'] ?? [];
        if (is_array($threadReplies) && !empty($threadReplies)) {
            $parentReplyId = $feedId;
            $replyCounter = 0;
            foreach ($threadReplies as $rIdx => $rContent) {
                $rText = trim((string)$rContent);
                if (empty($rText)) continue;
                $rId = 'gent-' . time() . '-' . ($rIdx + 1) . '-' . rand(100, 999);
                $rTime = gmdate('Y-m-d H:i:s', time() + $rIdx + 1);
                $stInsReply = $db->prepare("INSERT INTO feeds (id, content, topic_id, topic_name, author_id, author, author_username, author_avatar, reply_to_id, circle_id, circle_username, likes, reposts, reply_count, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
                $stInsReply->execute([
                    $rId,
                    $rText,
                    $topicId,
                    $topicName,
                    $currentUser['id'],
                    $currentUser['name'] ?? 'Sahabat GNN',
                    $currentUser['username'] ?? 'sahabat',
                    $currentUser['avatar'] ?? '',
                    $parentReplyId,
                    $circleId,
                    $circleUsername,
                    $rTime
                ]);
                $db->prepare("UPDATE feeds SET reply_count = COALESCE(reply_count, 0) + 1 WHERE id = ?")->execute([$parentReplyId]);
                $parentReplyId = $rId;
                $replyCounter++;
            }
        }

        // Kirim notifikasi ke kolaborator jika ada
        if (!empty($collabId)) {
            try {
                $notifCollabId = 'notif-collab-' . time() . '-' . rand(100, 999);
                $notifCollabMsg = ($currentUser['name'] ?? '@' . $currentUser['username']) . " menambahkan Anda sebagai kolaborator pada sebuah gent.";
                $stNCollab = $db->prepare("INSERT INTO notifications (id, user_id, actor_id, type, target_id, message, is_read, created_at) VALUES (?, ?, ?, 'collaborator', ?, ?, 0, NOW())");
                $stNCollab->execute([$notifCollabId, $collabId, $currentUser['id'], $feedId, $notifCollabMsg]);
            } catch (Exception $eN1) {}
        }

        // Kirim notifikasi mention ke setiap user yang di-tag
        if (!empty($mentionsList)) {
            foreach ($mentionsList as $mU) {
                if ($mU !== strtolower($currentUser['username'] ?? '') && $mU !== strtolower($collabUsername ?? '')) {
                    try {
                        $stTagUser = $db->prepare("SELECT id FROM users WHERE LOWER(username) = ? LIMIT 1");
                        $stTagUser->execute([$mU]);
                        $tagRow = $stTagUser->fetch();
                        if ($tagRow) {
                            $notifTagId = 'notif-tag-' . time() . '-' . rand(100, 999);
                            $notifTagMsg = ($currentUser['name'] ?? '@' . $currentUser['username']) . " menyebut Anda dalam postingan gent.";
                            $stNTag = $db->prepare("INSERT INTO notifications (id, user_id, actor_id, type, target_id, message, is_read, created_at) VALUES (?, ?, ?, 'mention', ?, ?, 0, NOW())");
                            $stNTag->execute([$notifTagId, $tagRow['id'], $currentUser['id'], $feedId, $notifTagMsg]);
                        }
                    } catch (Exception $eN2) {}
                }
            }
        }

        if (!empty($replyToId)) {
            try {
                $db->prepare("UPDATE feeds SET reply_count = reply_count + 1 WHERE id = ?")->execute([$replyToId]);
            } catch (Exception $e) {}
        }

        if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(["success" => true, "message" => "Gent berhasil dipublikasikan!", "id" => $feedId]);
            exit();
        } else {
            header("Location: /feeds?posted=1");
            exit();
        }
    }

    if ($method === 'GET') {
        header('Content-Type: application/json; charset=UTF-8');
        $author = $_GET['author'] ?? '';
        $tab = $_GET['tab'] ?? '';
        $replyToId = $_GET['reply_to_id'] ?? '';
        $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
        $offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

        $where = ["status = 'active'"];
        $params = [];

        if (!empty($replyToId)) {
            $where[] = "reply_to_id = ?";
            $params[] = $replyToId;
        } elseif (empty($author)) {
            // Main timeline: only top level feeds
            $where[] = "(reply_to_id IS NULL OR reply_to_id = '')";
        }

        if (!empty($author)) {
            $authorClean = strtolower($author);
            if ($tab === 'reply' || $tab === 'replies') {
                $where[] = "LOWER(author_username) = ? AND (reply_to_id IS NOT NULL AND reply_to_id != '')";
                $params[] = $authorClean;
            } elseif ($tab === 'repost' || $tab === 'reposts') {
                $where[] = "LOWER(reposts) LIKE ?";
                $params[] = '%' . $authorClean . '%';
            } elseif ($tab === 'media') {
                $where[] = "LOWER(author_username) = ? AND (media IS NOT NULL AND media != '' AND media != '[]')";
                $params[] = $authorClean;
            } else {
                // 'posts' or default: all authored by user (top level)
                $where[] = "LOWER(author_username) = ?";
                $params[] = $authorClean;
            }
        }

        $whereClause = implode(" AND ", $where);
        $st = $db->prepare("SELECT * FROM feeds WHERE $whereClause ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
        $st->execute($params);
        $rows = $st->fetchAll();

        // Count total for pagination
        $stCount = $db->prepare("SELECT COUNT(*) as cnt FROM feeds WHERE $whereClause");
        $stCount->execute($params);
        $total = intval($stCount->fetch()['cnt'] ?? count($rows));
        $hasMore = ($offset + $limit) < $total;

        echo json_encode([
            "success" => true,
            "data" => $rows,
            "total" => $total,
            "hasMore" => $hasMore,
            "nextOffset" => $hasMore ? ($offset + $limit) : null
        ]);
        exit();
    }
} catch (Exception $e) {
    if (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
        header('Content-Type: application/json; charset=UTF-8');
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Terjadi kesalahan: " . $e->getMessage()]);
    } else {
        header("Location: /feeds?error=" . urlencode($e->getMessage()));
    }
    exit();
}
