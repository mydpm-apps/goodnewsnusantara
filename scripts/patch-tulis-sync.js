import fs from 'fs';

let indexContent = fs.readFileSync('public/index.php', 'utf8');

const targetTulis = `                    // Otomatis posting pengumuman ke Feeds Gents
                    try {
                        $fId = 'gent-' . time() . '-' . rand(100, 999);
                        $feedMsg = "Baru saja mempublikasikan artikel: \\"{$title}\\" seputar #{$category}.\\nBaca selengkapnya di Good News Nusantara!";
                        $stFIns = $db->prepare("INSERT INTO feeds (id, content, topic_name, author_id, author, author_username, author_avatar, media, likes, reposts, reply_count, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', CURRENT_TIMESTAMP)");
                        $stFIns->execute([
                            $fId,
                            $feedMsg,
                            strtolower($category),
                            $currentUser['id'],
                            $authorName,
                            $currentUser['username'] ?? 'sahabat',
                            $currentUser['avatar'] ?? '',
                            !empty($image) ? json_encode([$image]) : null
                        ]);
                    } catch (Exception $e) {}`;

const repTulis = `                    // Otomatis sinkronisasi artikel ke Feeds Gents
                    try {
                        syncArticleToFeeds($newArtId, $db);
                    } catch (Exception $e) {}`;

if (indexContent.includes(targetTulis)) {
  indexContent = indexContent.replace(targetTulis, repTulis);
  fs.writeFileSync('public/index.php', indexContent, 'utf8');
  console.log("Successfully updated /tulis handler in public/index.php to call syncArticleToFeeds!");
} else {
  console.log("targetTulis not found or already replaced");
}
