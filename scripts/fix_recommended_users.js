import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

// 1. Update query $recommendedUsers untuk mengambil verified_badge & mengecualikan akun yang sudah di-follow
const recQueryTarget = `        // Fetch recommended users to follow (exclude self)
        $recommendedUsers = [];
        try {
            $excludeId = $currentUser['id'] ?? 'nobody';
            $stRec = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio,
                (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
                FROM users u
                WHERE u.id != ? AND u.status IN ('active','approved','')
                ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
            $stRec->execute([$excludeId]);
            $recommendedUsers = $stRec->fetchAll();
        } catch (\\Exception $e) {}`;

const recQueryReplace = `        // Fetch recommended users to follow (exclude self & already followed)
        $recommendedUsers = [];
        try {
            $excludeId = $currentUser['id'] ?? 'nobody';
            if ($currentUserId) {
                $stRec = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
                    (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
                    FROM users u
                    WHERE u.id != ? AND u.status IN ('active','approved','')
                      AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
                $stRec->execute([$excludeId, $currentUserId]);
            } else {
                $stRec = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
                    (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
                    FROM users u
                    WHERE u.id != ? AND u.status IN ('active','approved','')
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
                $stRec->execute([$excludeId]);
            }
            $recommendedUsers = $stRec->fetchAll();
        } catch (\\Exception $e) {}`;

if (!code.includes(recQueryTarget)) {
    console.error('recQueryTarget not found');
    process.exit(1);
}
code = code.replace(recQueryTarget, recQueryReplace);

// 2. Render verified badge di sebelah nama pada Card Rekomendasi Akun
const recHtmlTarget = `                      $recName = $recUser['name'] ?? 'Sahabat GNN';
                      $recHandle = $recUser['username'] ?? 'user';
                      $recId = $recUser['id'] ?? '';
                    ?>
                    <div class="flex items-center justify-between gap-2.5">
                      <a href="/profil/<?= urlencode($recHandle) ?>" class="flex items-center gap-2.5 min-w-0 group">
                        <img src="<?= htmlspecialchars($recAvatar) ?>" alt="<?= htmlspecialchars($recName) ?>" class="w-9 h-9 rounded-full object-cover ring-1 ring-zinc-200 dark:ring-zinc-700 shrink-0">
                        <div class="min-w-0">
                          <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:underline truncate"><?= htmlspecialchars($recName) ?></p>
                          <p class="text-[11px] text-zinc-400 truncate">@<?= htmlspecialchars($recHandle) ?></p>
                        </div>
                      </a>`;

const recHtmlReplace = `                      $recName = $recUser['name'] ?? 'Sahabat GNN';
                      $recHandle = $recUser['username'] ?? 'user';
                      $recId = $recUser['id'] ?? '';
                      $recBadge = $recUser['verified_badge'] ?? 'none';
                      if ($recBadge === 'none' && in_array(strtolower($recHandle), ['gents', 'admin', 'fadhilalanshor', 'fadhilalanshor511', 'goodnewsnusantara', 'infognextindonesia', 'yoikijatim', 'lumajangtalks', 'abcagency'])) {
                          $recBadge = 'blue';
                      }
                    ?>
                    <div class="flex items-center justify-between gap-2.5">
                      <a href="/profil/<?= urlencode($recHandle) ?>" class="flex items-center gap-2.5 min-w-0 group">
                        <img src="<?= htmlspecialchars($recAvatar) ?>" alt="<?= htmlspecialchars($recName) ?>" class="w-9 h-9 rounded-full object-cover ring-1 ring-zinc-200 dark:ring-zinc-700 shrink-0">
                        <div class="min-w-0">
                          <div class="flex items-center gap-1 min-w-0">
                            <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:underline truncate"><?= htmlspecialchars($recName) ?></p>
                            <?php if ($recBadge !== 'none'): ?>
                              <?= renderVerifiedBadge($recBadge, 'w-3.5 h-3.5 shrink-0') ?>
                            <?php endif; ?>
                          </div>
                          <p class="text-[11px] text-zinc-400 truncate">@<?= htmlspecialchars($recHandle) ?></p>
                        </div>
                      </a>`;

if (!code.includes(recHtmlTarget)) {
    console.error('recHtmlTarget not found');
    process.exit(1);
}
code = code.replace(recHtmlTarget, recHtmlReplace);

fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: Rekomendasi Akun updated with verified badge and follow exclusion!');
