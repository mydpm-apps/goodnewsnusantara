import fs from 'fs';

let configContent = fs.readFileSync('public/api/config.php', 'utf8');

const syncFunctionCode = `
/**
 * Helper sinkronisasi otomatis artikel yang terbit (status = 'publish')
 * agar otomatis langsung muncul sebagai gent post di halaman /feeds dan tab profil penulis
 */
if (!function_exists('syncArticleToFeeds')) {
    function syncArticleToFeeds($articleId, $db = null) {
        if (!$db) {
            $db = getDBConnection();
        }
        if (!$db || empty($articleId)) return false;

        try {
            $stArt = $db->prepare("SELECT * FROM articles WHERE id = ? LIMIT 1");
            $stArt->execute([$articleId]);
            $art = $stArt->fetch();
            if (!$art) return false;

            $status = strtolower(trim($art['status'] ?? 'publish'));
            if ($status !== 'publish' && $status !== '') {
                return false;
            }

            // Cek apakah sudah pernah dibuat gent-nya
            $stCheck = $db->prepare("SELECT id FROM feeds WHERE article_id = ? LIMIT 1");
            $stCheck->execute([$articleId]);
            $existingFeed = $stCheck->fetch();

            $catClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['category'] ?: 'berita'));
            $titleClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['title'] ?: $art['id']));
            $artUrl = '/' . $catClean . '/' . $titleClean;

            // Cari data user author untuk avatar dan username yang akurat
            $authorUsername = 'redaksi';
            $authorName = $art['author'] ?: 'Redaksi GNN';
            $authorAvatar = 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80';
            $authorId = 'usr-art-' . $art['id'];

            if (!empty($art['author_email'])) {
                try {
                    $stU = $db->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1");
                    $stU->execute([$art['author_email'], $art['author']]);
                    $uData = $stU->fetch();
                    if ($uData) {
                        $authorId = $uData['id'];
                        $authorUsername = $uData['username'] ?: strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', $uData['name']));
                        $authorName = $uData['name'];
                        if (!empty($uData['avatar'])) {
                            $authorAvatar = $uData['avatar'];
                        }
                    } else {
                        $authorUsername = strtolower(explode('@', $art['author_email'])[0]);
                    }
                } catch (Exception $eu) {}
            }

            if ($existingFeed) {
                // Update feed yang ada
                $stUp = $db->prepare("UPDATE feeds SET content = ?, topic_name = ?, article_title = ?, article_image = ?, article_category = ?, article_url = ?, author = ?, author_username = ?, author_avatar = ? WHERE id = ?");
                $stUp->execute([
                    'Mempublikasikan artikel: "' . $art['title'] . '"',
                    $art['category'],
                    $art['title'],
                    $art['image'] ?? '',
                    $art['category'],
                    $artUrl,
                    $authorName,
                    $authorUsername,
                    $authorAvatar,
                    $existingFeed['id']
                ]);
                return $existingFeed['id'];
            } else {
                // Buat feed baru
                $feedId = 'gent-art-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['id']);
                $stIns = $db->prepare("INSERT INTO feeds (id, type, content, topic_name, article_id, article_title, article_image, article_category, article_url, author_id, author, author_username, author_avatar, likes, reposts, reply_count, status, created_at) VALUES (?, 'article', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
                $stIns->execute([
                    $feedId,
                    'Mempublikasikan artikel: "' . $art['title'] . '"',
                    $art['category'],
                    $art['id'],
                    $art['title'],
                    $art['image'] ?? '',
                    $art['category'],
                    $artUrl,
                    $authorId,
                    $authorName,
                    $authorUsername,
                    $authorAvatar,
                    $art['created_at'] ?: gmdate('Y-m-d H:i:s')
                ]);
                return $feedId;
            }
        } catch (Exception $e) {
            error_log("syncArticleToFeeds error: " . $e->getMessage());
            return false;
        }
    }
}
`;

configContent += '\n' + syncFunctionCode;
fs.writeFileSync('public/api/config.php', configContent, 'utf8');
console.log('Successfully appended syncArticleToFeeds to public/api/config.php');
