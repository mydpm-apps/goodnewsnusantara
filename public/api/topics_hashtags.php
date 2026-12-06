<?php
/**
 * Good News Nusantara & Gents - Topics, Hashtags, and Mentions Search API
 * 
 * Fitur:
 * 1. action=search_topics -> Mencari topik dari DB, atau membuat topik on-the-fly jika belum ada
 * 2. action=create_topic -> Membuat 1 topik baru secara mandiri
 * 3. action=search_hashtags -> Mencari hashtag dengan statistik realtime (berapa post & berapa artikel)
 * 4. action=search_users -> Mencari pengguna untuk Mention @ dan Kolaborator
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
require_once __DIR__ . '/badge_helper.php';
header('Content-Type: application/json; charset=UTF-8');

$db = getDBConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection error."]);
    exit();
}

$action = trim($_GET['action'] ?? $_POST['action'] ?? 'search_topics');
$q = trim($_GET['q'] ?? $_POST['q'] ?? '');

// Helper: membersihkan nama topik / hashtag
function cleanTagString($str) {
    $str = ltrim($str, '#@');
    $str = preg_replace('/[^\p{L}\p{N}_-]/u', '', $str);
    return mb_substr(trim($str), 0, 50);
}

// 1. Search Topics / All Topics
if ($action === 'search_topics') {
    $cleanQ = cleanTagString($q);
    $limit = min(30, max(5, intval($_GET['limit'] ?? 15)));

    try {
        if (!empty($cleanQ)) {
            $st = $db->prepare("SELECT id, name, slug, post_count, article_count FROM topics WHERE LOWER(name) LIKE ? OR LOWER(slug) LIKE ? ORDER BY (post_count + article_count) DESC, name ASC LIMIT " . $limit);
            $st->execute(['%' . strtolower($cleanQ) . '%', '%' . strtolower($cleanQ) . '%']);
        } else {
            $st = $db->query("SELECT id, name, slug, post_count, article_count FROM topics ORDER BY (post_count + article_count) DESC, name ASC LIMIT " . $limit);
        }
        $topics = $st->fetchAll();

        // Cek apakah cleanQ sudah ada persis di topics
        $exactMatch = false;
        foreach ($topics as $tp) {
            if (strcasecmp($tp['name'], $cleanQ) === 0) {
                $exactMatch = true;
                break;
            }
        }

        echo json_encode([
            "success" => true,
            "query" => $cleanQ,
            "exact_match" => $exactMatch,
            "can_create_new" => (!empty($cleanQ) && !$exactMatch),
            "topics" => $topics
        ]);
        exit();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
        exit();
    }
}

// 2. Create Topic on-the-fly
if ($action === 'create_topic') {
    $rawName = trim($_POST['name'] ?? $_GET['name'] ?? $q);
    $cleanName = cleanTagString($rawName);

    if (empty($cleanName) || mb_strlen($cleanName) < 2) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Nama topik minimal 2 karakter."]);
        exit();
    }

    $slug = slugify($cleanName);
    if (empty($slug)) {
        $slug = 'top-' . md5($cleanName);
    }
    $topicId = 'top-' . $slug;

    try {
        // Cek jika sudah ada
        $stCheck = $db->prepare("SELECT id, name, slug, post_count, article_count FROM topics WHERE LOWER(name) = ? OR LOWER(slug) = ? LIMIT 1");
        $stCheck->execute([strtolower($cleanName), strtolower($slug)]);
        $existing = $stCheck->fetch();
        if ($existing) {
            echo json_encode([
                "success" => true,
                "message" => "Topik sudah tersedia.",
                "topic" => $existing
            ]);
            exit();
        }

        $stIns = $db->prepare("INSERT INTO topics (id, name, slug, post_count, article_count, created_at) VALUES (?, ?, ?, 0, 0, NOW())");
        $stIns->execute([$topicId, $cleanName, $slug]);

        echo json_encode([
            "success" => true,
            "message" => "Topik berhasil dibuat!",
            "topic" => [
                "id" => $topicId,
                "name" => $cleanName,
                "slug" => $slug,
                "post_count" => 0,
                "article_count" => 0
            ]
        ]);
        exit();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
        exit();
    }
}

// 3. Search Hashtags dengan live counter postingan & artikel
if ($action === 'search_hashtags') {
    $cleanQ = cleanTagString($q);
    $limit = min(20, max(5, intval($_GET['limit'] ?? 10)));

    try {
        // Cari dari database topics terlebih dahulu
        if (!empty($cleanQ)) {
            $st = $db->prepare("SELECT name, slug, post_count, article_count FROM topics WHERE LOWER(name) LIKE ? OR LOWER(slug) LIKE ? ORDER BY (post_count + article_count) DESC LIMIT " . $limit);
            $st->execute(['%' . strtolower($cleanQ) . '%', '%' . strtolower($cleanQ) . '%']);
        } else {
            $st = $db->query("SELECT name, slug, post_count, article_count FROM topics ORDER BY (post_count + article_count) DESC LIMIT " . $limit);
        }
        $rawTopics = $st->fetchAll();

        $results = [];
        foreach ($rawTopics as $t) {
            $nameClean = strtolower($t['name']);
            // Ambil statistik real-time jika post_count / article_count perlu konfirmasi
            $postCnt = intval($t['post_count'] ?? 0);
            $artCnt = intval($t['article_count'] ?? 0);

            // Jika masih 0, cek cepat di tabel feeds dan articles
            if ($postCnt === 0) {
                try {
                    $stF = $db->prepare("SELECT COUNT(*) as c FROM feeds WHERE LOWER(content) LIKE ? OR LOWER(topic_name) = ?");
                    $stF->execute(['%#' . $nameClean . '%', $nameClean]);
                    $postCnt = (int)($stF->fetch()['c'] ?? 0);
                } catch (Exception $e1) {}
            }
            if ($artCnt === 0) {
                try {
                    $stA = $db->prepare("SELECT COUNT(*) as c FROM articles WHERE LOWER(keywords) LIKE ? OR LOWER(category) = ? OR LOWER(title) LIKE ?");
                    $stA->execute(['%' . $nameClean . '%', $nameClean, '%' . $nameClean . '%']);
                    $artCnt = (int)($stA->fetch()['c'] ?? 0);
                } catch (Exception $e2) {}
            }

            $results[] = [
                "tag" => '#' . $t['name'],
                "name" => $t['name'],
                "post_count" => $postCnt,
                "article_count" => $artCnt,
                "label" => '#' . $t['name'] . ' (' . number_format($postCnt) . ' gent • ' . number_format($artCnt) . ' artikel)'
            ];
        }

        // Jika query pencarian tidak persis ada di hasil, sertakan opsi query sebagai hashtag baru (0 postingan)
        if (!empty($cleanQ)) {
            $foundExact = false;
            foreach ($results as $r) {
                if (strcasecmp($r['name'], $cleanQ) === 0) {
                    $foundExact = true;
                    break;
                }
            }
            if (!$foundExact) {
                // Hitung real-time apakah ada konten dengan hashtag ini
                $livePostCnt = 0;
                $liveArtCnt = 0;
                try {
                    $stF = $db->prepare("SELECT COUNT(*) as c FROM feeds WHERE LOWER(content) LIKE ? OR LOWER(topic_name) = ?");
                    $stF->execute(['%#' . strtolower($cleanQ) . '%', strtolower($cleanQ)]);
                    $livePostCnt = (int)($stF->fetch()['c'] ?? 0);

                    $stA = $db->prepare("SELECT COUNT(*) as c FROM articles WHERE LOWER(keywords) LIKE ? OR LOWER(category) = ?");
                    $stA->execute(['%' . strtolower($cleanQ) . '%', strtolower($cleanQ)]);
                    $liveArtCnt = (int)($stA->fetch()['c'] ?? 0);
                } catch (Exception $e3) {}

                array_unshift($results, [
                    "tag" => '#' . $cleanQ,
                    "name" => $cleanQ,
                    "post_count" => $livePostCnt,
                    "article_count" => $liveArtCnt,
                    "is_new" => true,
                    "label" => '#' . $cleanQ . ' (' . number_format($livePostCnt) . ' gent • ' . number_format($liveArtCnt) . ' artikel)'
                ]);
            }
        }

        echo json_encode(["success" => true, "hashtags" => $results]);
        exit();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
        exit();
    }
}

// 4. Search Users untuk Mention (@) dan Kolaborator
if ($action === 'search_users') {
    $cleanU = ltrim(trim($q), '@');
    $limit = min(20, max(5, intval($_GET['limit'] ?? 8)));

    try {
        if (!empty($cleanU)) {
            $st = $db->prepare("SELECT id, name, username, avatar, verified_badge, role FROM users WHERE (LOWER(username) LIKE ? OR LOWER(name) LIKE ?) AND (status = 'active' OR status IS NULL) ORDER BY (role = 'admin' OR role = 'reviewer') DESC, name ASC LIMIT " . $limit);
            $st->execute(['%' . strtolower($cleanU) . '%', '%' . strtolower($cleanU) . '%']);
        } else {
            $st = $db->query("SELECT id, name, username, avatar, verified_badge, role FROM users WHERE (status = 'active' OR status IS NULL) ORDER BY (role = 'admin' OR role = 'reviewer') DESC, name ASC LIMIT " . $limit);
        }
        $users = $st->fetchAll();

        $formatted = [];
        foreach ($users as $u) {
            $uBadge = $u['verified_badge'] ?? 'none';
            if ($uBadge === 'none' && in_array(strtolower($u['username']), ['gents', 'fadhilalanshor', 'fadhilalanshor511', 'goodnewsnusantara', 'infognextindonesia', 'yoikijatim', 'lumajangtalks', 'abcagency'])) {
                $uBadge = 'platinum_red';
            }
            $formatted[] = [
                "id" => $u['id'],
                "name" => $u['name'],
                "username" => $u['username'],
                "avatar" => !empty($u['avatar']) ? $u['avatar'] : 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
                "verified_badge" => $uBadge,
                "badge_html" => renderVerifiedBadge($uBadge, 'w-3.5 h-3.5')
            ];
        }

        echo json_encode(["success" => true, "users" => $formatted]);
        exit();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
        exit();
    }
}

http_response_code(400);
echo json_encode(["success" => false, "message" => "Action tidak valid."]);
