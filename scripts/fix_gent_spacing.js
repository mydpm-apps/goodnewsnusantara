import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

const target = `                      <!-- Baris 2: @username · 2j lalu -->
                      <div class="text-[13px] text-zinc-400 dark:text-zinc-500 font-normal -mt-0.5 mb-2.5">
                        <a href="/profil/<?= urlencode($fUser) ?>" class="hover:underline">@<?= htmlspecialchars($fUser) ?></a>
                        <span> · </span>
                        <time class="gnn-local-time" data-utc="<?= htmlspecialchars($fCreatedAtIso) ?>">
                          <?= htmlspecialchars($fTimeAgo) ?>
                        </time>
                      </div>

                      <!-- Baris 3: Teks Konten Gent -->
                      <?php if (!empty($fContent)): ?>
                        <div class="gent-text-content text-[15px] sm:text-[16px] text-zinc-900 dark:text-zinc-100 leading-relaxed font-normal whitespace-pre-line break-words mb-3">
                          <?= autolinkMentionsHashtags($fContent) ?>
                        </div>
                      <?php endif; ?>`;

const replacement = `                      <!-- Baris 2: @username · 2j lalu -->
                      <div class="text-[13px] text-zinc-400 dark:text-zinc-500 font-normal -mt-0.5 mb-1.5">
                        <a href="/profil/<?= urlencode($fUser) ?>" class="hover:underline">@<?= htmlspecialchars($fUser) ?></a>
                        <span> · </span>
                        <time class="gnn-local-time" data-utc="<?= htmlspecialchars($fCreatedAtIso) ?>"><?= htmlspecialchars($fTimeAgo) ?></time>
                      </div>

                      <!-- Baris 3: Teks Konten Gent -->
                      <?php if (!empty($fContent)): ?>
                        <div class="gent-text-content text-[15px] sm:text-[16px] text-zinc-900 dark:text-zinc-100 leading-relaxed font-normal whitespace-pre-line break-words mb-3"><?= autolinkMentionsHashtags(trim($fContent)) ?></div>
                      <?php endif; ?>`;

if (!code.includes(target)) {
    console.error('Target not found!');
    process.exit(1);
}

code = code.replace(target, replacement);
fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: Removed extra whitespace-pre-line gap!');
