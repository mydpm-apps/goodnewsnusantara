import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

// Kolom 2 wrapper replacement
const col2Start = `        <!-- ============================================== -->
        <!-- KOLOM 2: LINIMASA FEEDS (TENGAH, 6/12)        -->
        <!-- ============================================== -->
        <section class="col-span-1 md:col-span-7 lg:col-span-6 space-y-4">`;

const col2End = `        <!-- ============================================== -->
        <!-- KOLOM 3: SIDEBAR KANAN (DESKTOP: 3/12) - TRENDING, REKOMENDASI AKUN & CIRCLE (STICKY PATEN) -->`;

const startIdx = code.indexOf(col2Start);
const endIdx = code.indexOf(col2End);

if (startIdx === -1 || endIdx === -1) {
    console.error('startIdx or endIdx not found');
    process.exit(1);
}

// Extract old timeline content (without <section> wrapper)
const oldCol2Full = code.substring(startIdx + col2Start.length, endIdx);
// Find </section> at the end
const lastSectionClose = oldCol2Full.lastIndexOf('</section>');
const timelineInnerContent = oldCol2Full.substring(0, lastSectionClose);

const newCol2 = `        <!-- ============================================== -->
        <!-- KOLOM 2: KONTEN DINAMIS GENTS (TENGAH, 6/12)   -->
        <!-- Menampilkan: Feeds Timeline, Tulis Gent, Tulis Artikel, Notifikasi, atau Circle -->
        <!-- ============================================== -->
        <section class="col-span-1 md:col-span-7 lg:col-span-6 space-y-4">

          <?php if ($feedSubView === 'feeds_compose'): ?>
            <!-- 1. SUB-VIEW: TULIS GENT (/feeds/compose) -->
            <?php
              $composeTopics = [];
              try {
                  $composeTopics = $db->query("SELECT * FROM topics ORDER BY post_count DESC LIMIT 25")->fetchAll();
              } catch (\Exception $e) {
                  $topicsJsonFile = __DIR__ . '/../gnn_topics_db.json';
                  if (file_exists($topicsJsonFile)) {
                      $composeTopics = json_decode(file_get_contents($topicsJsonFile), true) ?: [];
                  }
              }

              $replyToId = $_GET['reply_to'] ?? '';
              $parentFeed = null;
              if (!empty($replyToId)) {
                  try {
                      $stPF = $db->prepare("SELECT * FROM feeds WHERE id = ? LIMIT 1");
                      $stPF->execute([$replyToId]);
                      $parentFeed = $stPF->fetch();
                  } catch (\Exception $e) {}
              }
            ?>
            <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 sm:p-6 shadow-xs space-y-5">
              <div class="flex items-center justify-between border-b pb-3.5 border-zinc-100 dark:border-zinc-800">
                <div class="flex items-center gap-3">
                  <a href="/feeds" class="p-2 rounded-xl text-zinc-500 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                  </a>
                  <div>
                    <h2 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">
                      <?= $parentFeed ? 'Balas Gent' : 'Tulis Gent Baru' ?>
                    </h2>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                      <?= $parentFeed ? ('Membalas postingan @' . htmlspecialchars($parentFeed['author_username'] ?? 'penulis')) : 'Bagikan pemikiran atau kabar positifmu' ?>
                    </p>
                  </div>
                </div>
                <a href="/tulis" class="text-xs font-bold text-[#CC0000] hover:underline flex items-center gap-1">
                  <span>Tulis Artikel</span>
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
              </div>

              <form method="POST" action="/api/feeds.php" class="space-y-4">
                <?php if (!empty($replyToId)): ?>
                  <input type="hidden" name="reply_to_id" value="<?= htmlspecialchars($replyToId) ?>">
                <?php endif; ?>

                <div class="space-y-2 relative">
                  <textarea id="gentContentInput" name="content" required rows="5" placeholder="Apa kabar baik atau pemikiranmu hari ini? Ketik # untuk tagar atau @ untuk mention..." class="w-full text-sm font-medium rounded-2xl p-4 border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white placeholder-zinc-400 focus:outline-none focus:border-[#CC0000] focus:ring-2 focus:ring-[#CC0000]/20 transition resize-y"></textarea>
                </div>

                <div class="flex items-center gap-2">
                  <label class="flex-1 flex items-center justify-center gap-2 py-2.5 px-3 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300 hover:border-[#CC0000] cursor-pointer transition text-xs font-semibold">
                    <svg class="w-4 h-4 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span id="composeImgLabel">Pilih Foto</span>
                    <input type="file" id="composeFileInput" accept="image/*" class="hidden" onchange="handleGentImageSelect(this)">
                  </label>
                  <input type="hidden" name="media_data" id="composeMediaData" value="">
                </div>
                <div id="composeImgPreviewContainer" class="hidden relative rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-700 max-h-48 bg-zinc-100 dark:bg-zinc-800">
                  <img id="composeImgPreview" src="" alt="Pratinjau" class="w-full h-auto max-h-48 object-cover">
                </div>

                <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800 flex items-center justify-between gap-3">
                  <a href="/feeds" class="px-4 py-2 rounded-xl border border-zinc-200 dark:border-zinc-700 hover:bg-zinc-100 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300 text-xs font-bold transition">
                    Batal
                  </a>
                  <?php if ($currentUser): ?>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs sm:text-sm font-bold transition shadow-md cursor-pointer flex items-center gap-2">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                      <span>Kirim Gent</span>
                    </button>
                  <?php else: ?>
                    <a href="/studio/?tab=login&redirect=<?= urlencode('/feeds/compose') ?>" class="px-5 py-2.5 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs font-bold transition shadow-md">
                      Masuk untuk Mengirim
                    </a>
                  <?php endif; ?>
                </div>
              </form>
            </div>

          <?php elseif ($feedSubView === 'article_compose'): ?>
            <!-- 2. SUB-VIEW: TULIS ARTIKEL (/tulis) -->
            <?php
              $allCategories = array_keys($navbarCategories ?? []);
            ?>
            <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 sm:p-6 shadow-xs space-y-4">
              <div class="flex items-center justify-between border-b pb-3.5 border-zinc-100 dark:border-zinc-800">
                <div class="flex items-center gap-3">
                  <a href="/feeds" class="p-2 rounded-xl text-zinc-500 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                  </a>
                  <div>
                    <h2 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">
                      Tulis Artikel Berita
                    </h2>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                      Karya jurnalistik & kabar mendalam bagi seluruh pembaca
                    </p>
                  </div>
                </div>
              </div>

              <?php if (!$currentUser): ?>
                <div class="p-8 text-center space-y-3">
                  <h3 class="font-bold text-sm text-zinc-900 dark:text-zinc-100">Masuk untuk Menulis Artikel</h3>
                  <p class="text-xs text-zinc-500 dark:text-zinc-400">Silakan login ke akun Anda untuk mulai mempublikasikan artikel berita.</p>
                  <a href="/studio/?tab=login&redirect=<?= urlencode('/tulis') ?>" class="inline-block px-5 py-2.5 rounded-xl bg-[#CC0000] text-white text-xs font-bold shadow-xs">
                    Masuk Sekarang
                  </a>
                </div>
              <?php else: ?>
                <form method="POST" action="/tulis" class="space-y-4">
                  <input type="hidden" name="action" value="save_public_article">
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Judul Artikel</label>
                    <input type="text" name="title" required placeholder="Tuliskan judul berita yang menarik & akurat..." class="w-full text-sm font-semibold rounded-xl p-3 border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
                  </div>

                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Kategori</label>
                      <select name="category" class="w-full text-xs font-semibold rounded-xl p-3 border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
                        <option value="Berita">Berita</option>
                        <option value="Sosial">Sosial</option>
                        <option value="Hukum">Hukum</option>
                        <option value="Politik">Politik</option>
                        <option value="Ekonomi">Ekonomi</option>
                        <option value="Teknologi">Teknologi</option>
                        <option value="Pendidikan">Pendidikan</option>
                        <option value="Olahraga">Olahraga</option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Lokasi Liputan</label>
                      <input type="text" name="location" value="Jakarta" class="w-full text-xs font-semibold rounded-xl p-3 border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
                    </div>
                  </div>

                  <div>
                    <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Isi Artikel</label>
                    <textarea name="content" required rows="8" placeholder="Tuliskan narasi berita secara terstruktur, objektif, dan faktual..." class="w-full text-sm rounded-xl p-3.5 border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000] resize-y"></textarea>
                  </div>

                  <div>
                    <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Unggah Cover Gambar</label>
                    <input type="file" accept="image/*" class="w-full text-xs p-2 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700" onchange="const f = this.files[0]; if(f){ const r = new FileReader(); r.onload = (e) => { document.getElementById('pubCoverData').value = e.target.result; }; r.readAsDataURL(f); }">
                    <input type="hidden" name="cover_image_data" id="pubCoverData" value="">
                  </div>

                  <div class="pt-3 border-t border-zinc-100 dark:border-zinc-800 flex items-center justify-between">
                    <a href="/feeds" class="px-4 py-2 rounded-xl border border-zinc-200 dark:border-zinc-700 text-xs font-bold">Batal</a>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs font-black shadow-md cursor-pointer">
                      Terbitkan Artikel
                    </button>
                  </div>
                </form>
              <?php endif; ?>
            </div>

          <?php elseif ($feedSubView === 'notifications'): ?>
            <!-- 3. SUB-VIEW: NOTIFIKASI (/notifikasi) -->
            <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 sm:p-6 shadow-xs space-y-4">
              <div class="flex items-center justify-between border-b pb-3.5 border-zinc-100 dark:border-zinc-800">
                <div class="flex items-center gap-2.5">
                  <svg class="w-5 h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                  <h2 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">Notifikasi</h2>
                </div>
                <?php if ($currentUser): ?>
                  <button type="button" onclick="markAllNotificationsAsRead()" class="text-xs font-bold text-[#CC0000] hover:underline cursor-pointer">
                    Tandai Dibaca
                  </button>
                <?php endif; ?>
              </div>

              <?php if (!$currentUser): ?>
                <div class="p-8 text-center space-y-3">
                  <h3 class="font-bold text-sm text-zinc-900 dark:text-zinc-100">Masuk untuk Melihat Notifikasi</h3>
                  <p class="text-xs text-zinc-500 dark:text-zinc-400">Dapatkan kabar saat ada yang mengikuti Anda atau berinteraksi dengan gent Anda.</p>
                  <a href="/studio/?tab=login&redirect=<?= urlencode('/notifikasi') ?>" class="inline-block px-5 py-2.5 rounded-xl bg-[#CC0000] text-white text-xs font-bold shadow-xs">
                    Masuk ke Akun
                  </a>
                </div>
              <?php else: ?>
                <?php
                  $userNotifs = [];
                  try {
                      $stN = $db->prepare("SELECT n.*, u.name as actor_name, u.username as actor_username, u.avatar as actor_avatar 
                                          FROM notifications n 
                                          LEFT JOIN users u ON n.actor_id = u.id 
                                          WHERE n.user_id = ? 
                                          ORDER BY n.created_at DESC LIMIT 50");
                      $stN->execute([$currentUser['id']]);
                      $userNotifs = $stN->fetchAll();
                  } catch (Exception $e) {}
                ?>
                <div class="space-y-2">
                  <?php if (empty($userNotifs)): ?>
                    <div class="p-8 text-center text-xs text-zinc-400">
                      Belum ada notifikasi aktivitas baru.
                    </div>
                  <?php else: ?>
                    <?php foreach ($userNotifs as $nRow): ?>
                      <div class="p-3.5 rounded-2xl border border-zinc-100 dark:border-zinc-800 bg-zinc-50/50 dark:bg-zinc-800/40 flex items-start gap-3">
                        <img src="<?= htmlspecialchars(getSafeUserAvatar($nRow['actor_avatar'] ?? '')) ?>" class="w-9 h-9 rounded-full object-cover shrink-0">
                        <div class="flex-1 min-w-0">
                          <p class="text-xs text-zinc-800 dark:text-zinc-200">
                            <strong><?= htmlspecialchars($nRow['actor_name'] ?? 'Seseorang') ?></strong>
                            <span><?= htmlspecialchars($nRow['message'] ?? '') ?></span>
                          </p>
                          <span class="text-[10px] text-zinc-400 mt-0.5 block"><?= date('d M Y, H:i', strtotime($nRow['created_at'])) ?></span>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>

          <?php else: ?>
            <!-- 4. SUB-VIEW: DEFAULT TIMELINE FEEDS & CIRCLE POSTS -->
            ${timelineInnerContent}
          <?php endif; ?>

        </section>

`;

code = code.substring(0, startIdx) + newCol2 + code.substring(endIdx);

fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: Unified 3-Column Shell integrated into Kolom 2!');
