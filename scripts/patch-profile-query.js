import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Tambahkan query feeds, replies, reposts, media di dalam blok data author (sekitar line 3589)
const targetQuery = `$stF3 = $db->prepare("SELECT id FROM follows WHERE follower_id = ? AND following_id = ? LIMIT 1");
                            $stF3->execute([$currentUserId, $authorData['id']]);
                            $isCurrentUserFollowingAuthor = (bool)$stF3->fetch();
                        }
                    } catch (Exception $exF) {}
                }`;

const replacementQuery = `$stF3 = $db->prepare("SELECT id FROM follows WHERE follower_id = ? AND following_id = ? LIMIT 1");
                            $stF3->execute([$currentUserId, $authorData['id']]);
                            $isCurrentUserFollowingAuthor = (bool)$stF3->fetch();
                        }
                    } catch (Exception $exF) {}
                }

                // Query Feeds Tab: Posts, Replies, Reposts, Media
                $authorFeeds = [];
                $authorReplies = [];
                $authorReposts = [];
                $authorMediaFeeds = [];
                $authorLikesFeeds = [];

                try {
                    $uNameClean = strtolower($authorData['username'] ?: slugify($authorData['name']));
                    $uIdClean = $authorData['id'] ?? '';

                    // 1. Posts (Gents) murni milik user (reply_to_id IS NULL atau kosong)
                    $stPF = $db->prepare("SELECT f.*, u.verified_badge FROM feeds f LEFT JOIN users u ON LOWER(u.username) = LOWER(f.author_username) WHERE (f.author_id = ? OR LOWER(f.author_username) = ?) AND (f.reply_to_id IS NULL OR f.reply_to_id = '') AND (f.status = 'active' OR f.status IS NULL) ORDER BY f.created_at DESC LIMIT 100");
                    $stPF->execute([$uIdClean, $uNameClean]);
                    $authorFeeds = $stPF->fetchAll();

                    // 2. Replies (Balasan) milik user (reply_to_id IS NOT NULL dan tidak kosong)
                    $stRF = $db->prepare("SELECT f.*, u.verified_badge FROM feeds f LEFT JOIN users u ON LOWER(u.username) = LOWER(f.author_username) WHERE (f.author_id = ? OR LOWER(f.author_username) = ?) AND (f.reply_to_id IS NOT NULL AND f.reply_to_id != '') AND (f.status = 'active' OR f.status IS NULL) ORDER BY f.created_at DESC LIMIT 100");
                    $stRF->execute([$uIdClean, $uNameClean]);
                    $authorReplies = $stRF->fetchAll();

                    // 3. Reposts (Postingan feeds yang direpost oleh user ini)
                    $stRPF = $db->prepare("SELECT f.*, u.verified_badge FROM feeds f LEFT JOIN users u ON LOWER(u.username) = LOWER(f.author_username) WHERE (LOWER(f.reposts) LIKE ? OR LOWER(f.reposts) LIKE ?) AND (f.status = 'active' OR f.status IS NULL) ORDER BY f.created_at DESC LIMIT 100");
                    $stRPF->execute(['%"' . $uNameClean . '"%', '%' . $uNameClean . '%']);
                    $authorReposts = $stRPF->fetchAll();

                    // 4. Media (Semua postingan milik user yang memiliki media gambar)
                    $stMF = $db->prepare("SELECT f.*, u.verified_badge FROM feeds f LEFT JOIN users u ON LOWER(u.username) = LOWER(f.author_username) WHERE (f.author_id = ? OR LOWER(f.author_username) = ?) AND (f.media IS NOT NULL AND f.media != '' AND f.media != '[]') AND (f.status = 'active' OR f.status IS NULL) ORDER BY f.created_at DESC LIMIT 100");
                    $stMF->execute([$uIdClean, $uNameClean]);
                    $authorMediaFeeds = $stMF->fetchAll();

                    // 5. Likes (Khusus pemilik akun jika tab likes dibuka)
                    if ($isOwnerUser) {
                        $stLF = $db->prepare("SELECT f.*, u.verified_badge FROM feeds f LEFT JOIN users u ON LOWER(u.username) = LOWER(f.author_username) WHERE (LOWER(f.likes) LIKE ? OR LOWER(f.likes) LIKE ?) AND (f.status = 'active' OR f.status IS NULL) ORDER BY f.created_at DESC LIMIT 100");
                        $stLF->execute(['%"' . $uNameClean . '"%', '%' . $uNameClean . '%']);
                        $authorLikesFeeds = $stLF->fetchAll();
                    }
                } catch (Exception $exFeed) {}`;

if (!content.includes(targetQuery)) {
  console.error("targetQuery not found in index.php");
  process.exit(1);
}

content = content.replace(targetQuery, replacementQuery);

console.log("Successfully added authorFeeds queries!");
fs.writeFileSync('public/index.php', content, 'utf8');
