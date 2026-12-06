import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');
const marker = '<!-- KOLOM 3: SIDEBAR KANAN';
const idx = content.indexOf(marker);
const asideStart = content.indexOf('<aside', idx);
const asideTagEnd = content.indexOf('>', asideStart) + 1;

const col3CircleWidgets = `
          <?php if ($feedSubView === 'circle'): ?>
            <!-- Circle Kamu (Joined) -->
            <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-xs space-y-3">
              <div class="flex items-center justify-between">
                <h3 class="text-xs font-black uppercase tracking-wider text-zinc-900 dark:text-white">Circle Kamu</h3>
                <span class="text-[11px] font-bold text-zinc-400"><?= count($joinedCircles) ?></span>
              </div>
              <?php if (empty($joinedCircles)): ?>
                <p class="text-xs text-zinc-400">Kamu belum bergabung ke circle manapun.</p>
              <?php else: ?>
                <div class="space-y-2.5">
                  <?php foreach ($joinedCircles as $jc): ?>
                    <a href="/gents/circle/<?= urlencode($jc['username']) ?>" class="flex items-center justify-between gap-2 group">
                      <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-red-50 dark:bg-red-950/40 text-[#CC0000] font-black text-xs flex items-center justify-center shrink-0 border border-red-100 dark:border-red-900">
                          <?= strtoupper(substr($jc['name'], 0, 1)) ?>
                        </div>
                        <div class="min-w-0">
                          <div class="text-xs font-bold text-zinc-900 dark:text-white truncate group-hover:text-[#CC0000]"><?= htmlspecialchars($jc['name']) ?></div>
                          <div class="text-[10px] text-zinc-400"><?= number_format($jc['member_count']) ?> anggota</div>
                        </div>
                      </div>
                      <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300">Mengikuti</span>
                    </a>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Rekomendasi Circle -->
            <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-xs space-y-3">
              <h3 class="text-xs font-black uppercase tracking-wider text-zinc-900 dark:text-white">✨ Rekomendasi Circle</h3>
              <?php if (empty($recommendedCircles)): ?>
                <p class="text-xs text-zinc-400">Belum ada rekomendasi circle baru.</p>
              <?php else: ?>
                <div class="space-y-2.5">
                  <?php foreach ($recommendedCircles as $rc): ?>
                    <div class="flex items-center justify-between gap-2">
                      <a href="/gents/circle/<?= urlencode($rc['username']) ?>" class="flex items-center gap-2.5 min-w-0 group">
                        <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 font-black text-xs flex items-center justify-center shrink-0">
                          <?= strtoupper(substr($rc['name'], 0, 1)) ?>
                        </div>
                        <div class="min-w-0">
                          <div class="text-xs font-bold text-zinc-900 dark:text-white truncate group-hover:text-[#CC0000]"><?= htmlspecialchars($rc['name']) ?></div>
                          <div class="text-[10px] text-zinc-400"><?= number_format($rc['member_count']) ?> anggota</div>
                        </div>
                      </a>
                      <button type="button" onclick="toggleJoinCircle('<?= htmlspecialchars($rc['id']) ?>', this)" class="px-3 py-1 rounded-full bg-[#CC0000] hover:bg-red-700 text-white text-[10px] font-bold shrink-0">Gabung</button>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- CTA Buat Circle -->
            <div class="rounded-3xl bg-gradient-to-br from-rose-50 to-orange-50 dark:from-red-950/30 dark:to-zinc-900 border border-red-100 dark:border-red-900/40 p-5 space-y-3">
              <h4 class="text-sm font-black text-zinc-900 dark:text-white">Buat komunitas versimu di Gents!</h4>
              <p class="text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed">Ajak teman, bagikan topik, dan bangun diskusi seru bersama.</p>
              <button type="button" onclick="document.getElementById('modalCreateCircle').classList.remove('hidden')" class="w-full py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white text-xs font-bold shadow-sm transition">
                Buat Circle &rarr;
              </button>
            </div>
          <?php else: ?>
`;

if (!content.includes('Circle Kamu (Joined)')) {
  content = content.slice(0, asideTagEnd) + col3CircleWidgets + content.slice(asideTagEnd);
  const idxCloseAside = content.indexOf('</aside>', asideTagEnd + col3CircleWidgets.length);
  content = content.slice(0, idxCloseAside) + '          <?php endif; ?>\n' + content.slice(idxCloseAside);
  fs.writeFileSync('public/index.php', content, 'utf8');
  console.log('✅ Inserted Kolom 3 Circle widgets!');
}
