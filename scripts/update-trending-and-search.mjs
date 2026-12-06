import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Update searchDropdownBar form action so searching on /gents goes to /gents?q=...
const oldSearchForm = `<form method="GET" action="/" class="relative flex-1">`;
const newSearchForm = `<form method="GET" action="<?= $isGentsPage ? '/gents' : '/' ?>" class="relative flex-1">`;
if (!content.includes(oldSearchForm)) {
  console.error('oldSearchForm NOT found!');
  process.exit(1);
}
content = content.replace(oldSearchForm, newSearchForm);

// 2. Update $feedsList query in /gents to support $queryParam (hashtag, keyword, akun, judul berita, lokasi)
const oldFeedFilterBlock = `if ($feedFilter === 'mengikuti' && $currentUserId) {
                $whereFeed[] = "f.author_id IN (SELECT following_id FROM follows WHERE follower_id = ?)";
                $paramsFeed[] = $currentUserId;
            }`;

const newFeedFilterBlock = `if ($feedFilter === 'mengikuti' && $currentUserId) {
                $whereFeed[] = "f.author_id IN (SELECT following_id FROM follows WHERE follower_id = ?)";
                $paramsFeed[] = $currentUserId;
            }

            if (!empty($queryParam) && $isGentsPage) {
                $qLike = '%' . $queryParam . '%';
                $qClean = '%' . ltrim($queryParam, '@#') . '%';
                $whereFeed[] = "(LOWER(f.content) LIKE LOWER(?) OR LOWER(f.topic_name) LIKE LOWER(?) OR LOWER(f.location_name) LIKE LOWER(?) OR LOWER(f.article_title) LIKE LOWER(?) OR LOWER(f.author) LIKE LOWER(?) OR LOWER(f.author_username) LIKE LOWER(?))";
                $paramsFeed[] = $qLike;
                $paramsFeed[] = $qClean;
                $paramsFeed[] = $qClean;
                $paramsFeed[] = $qLike;
                $paramsFeed[] = $qClean;
                $paramsFeed[] = $qClean;
            }`;

if (!content.includes(oldFeedFilterBlock)) {
  console.error('oldFeedFilterBlock NOT found!');
  process.exit(1);
}
content = content.replace(oldFeedFilterBlock, newFeedFilterBlock);

// 3. Add Location to $trending24h in /gents right sidebar
const oldTrendingCirclesEnd = `// 3. Akun yang paling banyak dikunjungi / dilihat dalam 24 jam`;
const newTrendingLocationAndUsers = `// 2b. Lokasi / Kota yang paling banyak digunakan di artikel/postingan & dicari dalam 24 jam
                  $stTrLocations = $db->query("SELECT location_name as label, SUM(COALESCE(views,0) + 1) as score, COUNT(*) as post_cnt
                    FROM feeds
                    WHERE location_name IS NOT NULL AND location_name != '' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND (status = 'active' OR status IS NULL)
                    GROUP BY location_name
                    ORDER BY score DESC LIMIT 4");
                  foreach ($stTrLocations->fetchAll() as $locRow) {
                    $trending24h[] = [
                      'is_location' => true,
                      'label' => $locRow['label'],
                      'url' => '/gents?q=' . urlencode($locRow['label']),
                      'sub' => number_format(intval($locRow['score'])) . ' dilihat • ' . intval($locRow['post_cnt']) . ' post',
                      'score' => intval($locRow['score'])
                    ];
                  }

                  // 3. Akun yang paling banyak dikunjungi / dilihat dalam 24 jam`;

if (!content.includes(oldTrendingCirclesEnd)) {
  console.error('oldTrendingCirclesEnd NOT found!');
  process.exit(1);
}
content = content.replace(oldTrendingCirclesEnd, newTrendingLocationAndUsers);

// Also add Location fallback if 24h is quiet
const oldFallbackTopics = `// Fallback jika 24 jam terakhir masih sepi: ambil topik/artikel terpopuler keseluruhan`;
const newFallbackWithLocation = `// Fallback lokasi terpopuler keseluruhan jika 24 jam sepi
                  if (count($trending24h) < 5) {
                    $stFallLoc = $db->query("SELECT location_name as label, SUM(COALESCE(views,0) + 1) as score, COUNT(*) as post_cnt
                      FROM feeds
                      WHERE location_name IS NOT NULL AND location_name != '' AND (status = 'active' OR status IS NULL)
                      GROUP BY location_name
                      ORDER BY score DESC LIMIT 3");
                    foreach ($stFallLoc->fetchAll() as $fl) {
                      $exists = false;
                      foreach ($trending24h as $ex) { if (strcasecmp($ex['label'], $fl['label']) === 0) { $exists = true; break; } }
                      if (!$exists) {
                        $trending24h[] = [
                          'is_location' => true,
                          'label' => $fl['label'],
                          'url' => '/gents?q=' . urlencode($fl['label']),
                          'sub' => number_format(intval($fl['score'])) . ' dilihat • ' . intval($fl['post_cnt']) . ' post',
                          'score' => intval($fl['score'])
                        ];
                      }
                    }
                  }

                  // Fallback jika 24 jam terakhir masih sepi: ambil topik/artikel terpopuler keseluruhan`;

if (!content.includes(oldFallbackTopics)) {
  console.error('oldFallbackTopics NOT found!');
  process.exit(1);
}
content = content.replace(oldFallbackTopics, newFallbackWithLocation);

// 4. Render Location icon nicely in Trending list
const oldTrendingRenderElse = `<?php else: ?>
                        <div class="min-w-0 flex-1 flex items-center gap-1.5 truncate">
                          <span class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate"><?= htmlspecialchars($tItem['label']) ?></span>
                        </div>
                      <?php endif; ?>`;

const newTrendingRenderElse = `<?php elseif (!empty($tItem['is_location'])): ?>
                        <div class="min-w-0 flex-1 flex items-center gap-1.5 truncate">
                          <span class="text-xs shrink-0" title="Lokasi Trending">📍</span>
                          <span class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate"><?= htmlspecialchars($tItem['label']) ?></span>
                        </div>
                      <?php else: ?>
                        <div class="min-w-0 flex-1 flex items-center gap-1.5 truncate">
                          <span class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate"><?= htmlspecialchars($tItem['label']) ?></span>
                        </div>
                      <?php endif; ?>`;

if (!content.includes(oldTrendingRenderElse)) {
  console.error('oldTrendingRenderElse NOT found!');
  process.exit(1);
}
content = content.replace(oldTrendingRenderElse, newTrendingRenderElse);

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Successfully updated Trending locations and Gents search query!');
