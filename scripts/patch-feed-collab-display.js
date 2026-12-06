import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Kolaborator badge & header render
const targetAuthorHeader = `                      <div class="flex items-center justify-between">
                        <div class="flex items-center gap-1.5 flex-wrap leading-none">
                          <a href="/profil/<?= urlencode($fUser) ?>" class="font-bold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 hover:text-[#E64A19] transition">
                            <?= htmlspecialchars($fAuthor) ?>
                          </a>
                          <?= renderVerifiedBadge($fAuthorBadge, 'w-3.5 h-3.5') ?>
                          <span class="text-[11px] text-zinc-400">@<?= htmlspecialchars($fUser) ?></span>`;

const replacementAuthorHeader = `                      <div class="flex items-center justify-between">
                        <div class="flex items-center gap-1.5 flex-wrap leading-none">
                          <a href="/profil/<?= urlencode($fUser) ?>" class="font-bold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 hover:text-[#E64A19] transition">
                            <?= htmlspecialchars($fAuthor) ?>
                          </a>
                          <?= renderVerifiedBadge($fAuthorBadge, 'w-3.5 h-3.5') ?>
                          <span class="text-[11px] text-zinc-400">@<?= htmlspecialchars($fUser) ?></span>

                          <?php if (!empty($fItem['collaborator_username'])): ?>
                            <span class="text-[11px] font-medium text-zinc-400">&</span>
                            <a href="/profil/<?= urlencode($fItem['collaborator_username']) ?>" class="font-bold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 hover:text-[#E64A19] transition flex items-center gap-1">
                              <?= htmlspecialchars($fItem['collaborator_name'] ?: $fItem['collaborator_username']) ?>
                            </a>
                            <span class="text-[10px] text-zinc-400">@<?= htmlspecialchars($fItem['collaborator_username']) ?></span>
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-indigo-50 text-indigo-600 dark:bg-indigo-950/40 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800">Kolaborasi</span>
                          <?php endif; ?>`;

if (content.includes(targetAuthorHeader)) {
  content = content.replace(targetAuthorHeader, replacementAuthorHeader);
  console.log('Added Collaborator header to /feeds stream!');
}

// Di renderProfileFeedCard juga
const targetCardAuthor = `          <div class="flex items-center justify-between">
            <div class="flex items-center gap-1.5 flex-wrap leading-none">
              <a href="/profil/<?= urlencode($fUser) ?>" class="font-bold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 hover:text-[#E64A19] transition">
                <?= htmlspecialchars($fAuthor) ?>
              </a>
              <?= renderVerifiedBadge($fAuthorBadge, 'w-3.5 h-3.5') ?>
              <span class="text-[11px] text-zinc-400">@<?= htmlspecialchars($fUser) ?></span>`;

const replacementCardAuthor = `          <div class="flex items-center justify-between">
            <div class="flex items-center gap-1.5 flex-wrap leading-none">
              <a href="/profil/<?= urlencode($fUser) ?>" class="font-bold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 hover:text-[#E64A19] transition">
                <?= htmlspecialchars($fAuthor) ?>
              </a>
              <?= renderVerifiedBadge($fAuthorBadge, 'w-3.5 h-3.5') ?>
              <span class="text-[11px] text-zinc-400">@<?= htmlspecialchars($fUser) ?></span>

              <?php if (!empty($fItem['collaborator_username'])): ?>
                <span class="text-[11px] font-medium text-zinc-400">&</span>
                <a href="/profil/<?= urlencode($fItem['collaborator_username']) ?>" class="font-bold text-xs sm:text-sm text-zinc-900 dark:text-zinc-100 hover:text-[#E64A19] transition flex items-center gap-1">
                  <?= htmlspecialchars($fItem['collaborator_name'] ?: $fItem['collaborator_username']) ?>
                </a>
                <span class="text-[10px] text-zinc-400">@<?= htmlspecialchars($fItem['collaborator_username']) ?></span>
                <span class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-indigo-50 text-indigo-600 dark:bg-indigo-950/40 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800">Kolaborasi</span>
              <?php endif; ?>`;

if (content.includes(targetCardAuthor)) {
  content = content.replace(targetCardAuthor, replacementCardAuthor);
  console.log('Added Collaborator header to renderProfileFeedCard!');
}

fs.writeFileSync('public/index.php', content, 'utf8');
