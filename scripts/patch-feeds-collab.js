import fs from 'fs';

let content = fs.readFileSync('public/api/feeds.php', 'utf8');

// 1. Ekstrak data collaborator dan mention saat compose gent
const targetInput = `$input = getJsonInput();
        $content = trim($input['content'] ?? $_POST['content'] ?? '');
        $topicId = trim($input['topic_id'] ?? $_POST['topic_id'] ?? '');
        $mediaRaw = trim($input['media'] ?? $input['media_url'] ?? $_POST['media_data'] ?? $_POST['media_url'] ?? '');
        $replyToId = trim($input['reply_to_id'] ?? $_POST['reply_to_id'] ?? '');`;

const repInput = `$input = getJsonInput();
        $content = trim($input['content'] ?? $_POST['content'] ?? '');
        $topicId = trim($input['topic_id'] ?? $_POST['topic_id'] ?? '');
        $newTopicName = trim($input['new_topic_name'] ?? $_POST['new_topic_name'] ?? '');
        $collaboratorUsername = trim($input['collaborator_username'] ?? $_POST['collaborator_username'] ?? '');
        $mediaRaw = trim($input['media'] ?? $input['media_url'] ?? $_POST['media_data'] ?? $_POST['media_url'] ?? '');
        $replyToId = trim($input['reply_to_id'] ?? $_POST['reply_to_id'] ?? '');`;

content = content.replace(targetInput, repInput);

// 2. Logika 1 postingan 1 topik & on-the-fly topic creation
const targetTopic = `        $feedId = 'gent-' . time() . '-' . rand(100, 999);
        $topicName = '';
        if ($topicId) {
            $stTop = $db->prepare("SELECT name FROM topics WHERE id = ? OR name = ? LIMIT 1");
            $stTop->execute([$topicId, $topicId]);
            $topRow = $stTop->fetch();
            if ($topRow) {
                $topicName = $topRow['name'];
                $db->prepare("UPDATE topics SET post_count = post_count + 1 WHERE id = ?")->execute([$topicId]);
            }
        }

        // Cek hashtag di content
        preg_match_all('/#([a-zA-Z0-9_-]+)/', $content, $matches);
        if (!empty($matches[1])) {
            foreach ($matches[1] as $ht) {
                $htClean = strtolower(trim($ht));
                if (empty($topicName)) $topicName = $htClean;
                $topId = 'top-' . slugify($htClean);
                try {
                    $db->prepare("INSERT INTO topics (id, name, post_count) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE post_count = post_count + 1")->execute([$topId, $htClean]);
                } catch (Exception $e) {}
            }
        }`;

const repTopic = `        $feedId = 'gent-' . time() . '-' . rand(100, 999);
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
        }`;

content = content.replace(targetTopic, repTopic);

// 3. Update query INSERT INTO feeds dengan kolom kolaborator dan mentions
const targetInsert = `$stIns = $db->prepare("INSERT INTO feeds (id, content, topic_id, topic_name, author_id, author, author_username, author_avatar, media, reply_to_id, likes, reposts, reply_count, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
        $stIns->execute([
            $feedId,
            $content,
            $topicId,
            $topicName,
            $currentUser['id'],
            $currentUser['name'] ?? 'Sahabat GNN',
            $currentUser['username'] ?? 'sahabat',
            $currentUser['avatar'] ?? '',
            $mediaJson,
            !empty($replyToId) ? $replyToId : null,
            gmdate('Y-m-d H:i:s')
        ]);`;

const repInsert = `$stIns = $db->prepare("INSERT INTO feeds (id, content, topic_id, topic_name, author_id, author, author_username, author_avatar, collaborator_id, collaborator_username, collaborator_name, collaborator_avatar, mentions, media, reply_to_id, likes, reposts, reply_count, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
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
            gmdate('Y-m-d H:i:s')
        ]);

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
        }`;

content = content.replace(targetInsert, repInsert);

fs.writeFileSync('public/api/feeds.php', content, 'utf8');
console.log('Successfully updated feeds.php with 1-topic, collaborator, and mentions logic!');
