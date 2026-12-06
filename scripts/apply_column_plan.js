import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

// 1. Add $feedCircleFilter and filter handling
const filterTarget = `$feedFilter = strtolower(trim($_GET['filter'] ?? 'untuk_anda'));
        $feedTopicFilter = trim($_GET['topic'] ?? '');`;

const filterReplace = `$feedFilter = strtolower(trim($_GET['filter'] ?? 'untuk_anda'));
        $feedTopicFilter = trim($_GET['topic'] ?? '');
        $feedCircleFilter = trim($_GET['circle'] ?? '');`;

if (!code.includes(filterTarget)) {
  console.error('Target filterTarget not found!');
  process.exit(1);
}
code = code.replace(filterTarget, filterReplace);

// 2. Add circle filter into SQL where query
const whereTarget = `            if (!empty($feedTopicFilter)) {
                $whereFeed[] = "(f.topic_name = ? OR f.topic_name = ?)";
                $paramsFeed[] = $feedTopicFilter;
                $paramsFeed[] = '#' . $feedTopicFilter;
            }`;

const whereReplace = `            if (!empty($feedTopicFilter)) {
                $whereFeed[] = "(f.topic_name = ? OR f.topic_name = ?)";
                $paramsFeed[] = $feedTopicFilter;
                $paramsFeed[] = '#' . $feedTopicFilter;
            }

            if (!empty($feedCircleFilter)) {
                $whereFeed[] = "(f.topic_name = ? OR f.topic_name = ? OR f.content LIKE ?)";
                $paramsFeed[] = $feedCircleFilter;
                $paramsFeed[] = '#' . $feedCircleFilter;
                $paramsFeed[] = '%' . $feedCircleFilter . '%';
            }`;

if (!code.includes(whereTarget)) {
  console.error('Target whereTarget not found!');
  process.exit(1);
}
code = code.replace(whereTarget, whereReplace);

// 3. Update Kolom 1: HANYA MENU BAR (Hapus Rekomendasi Komunitas dan Card Box)
const col1StartMarker = '<!-- KOLOM 1: SIDEBAR KIRI (DESKTOP: 3/12)';
const col2StartMarker = '<!-- ============================================== -->\n        <!-- KOLOM 2: LINIMASA FEEDS (TENGAH, 6/12)';

const col1StartIndex = code.indexOf(col1StartMarker);
const col2StartIndex = code.indexOf(col2StartMarker);

if (col1StartIndex === -1 || col2StartIndex === -1) {
  console.error('Kolom 1 or Kolom 2 markers not found!');
  process.exit(1);
}

const col1Replacement = `<!-- KOLOM 1: SIDEBAR KIRI (DESKTOP: 3/12) - KHUSUS MENU BAR (STICKY PATEN) -->
        <!-- ============================================== -->
        <aside class="hidden lg:block lg:col-span-3">
          <div class="sticky top-16 h-[calc(100vh-4.5rem)] overflow-y-auto space-y-4 pr-1 pb-10" style="scrollbar-width:none;-ms-overflow-style:none;">

            <!-- 1. Tombol Merah Besar: Buat Post -->
            <a href="/feeds/compose" class="w-full py-3.5 px-5 rounded-2xl bg-[#CC0000] hover:bg-[#b00000] text-white font-extrabold text-sm shadow-md flex items-center justify-center gap-2.5 transition transform hover:scale-[1.01] active:scale-[0.99]">
              <svg class="w-4 h-4 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
              <span>Buat Post</span>
            </a>

            <!-- 2. Menu Navigasi Utama Gents -->
            <div class="bg-white dark:bg-zinc-900 rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-3 shadow-xs">
              <nav class="space-y-1">
                <!-- Beranda (Active / Highlight Merah Muda) -->
                <a href="/feeds" class="flex items-center gap-3.5 px-4 py-2.5 rounded-2xl <?= (empty($feedFilter) && empty($feedTopicFilter) && empty($feedCircleFilter)) ? 'bg-red-50 dark:bg-red-950/40 text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 font-bold' ?> text-sm transition">
                  <svg class="w-5 h-5 <?= (empty($feedFilter) && empty($feedTopicFilter) && empty($feedCircleFilter)) ? 'text-[#CC0000]' : 'text-zinc-400' ?>" fill="currentColor" viewBox="0 0 24 24"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></svg>
                  <span>Beranda</span>
                </a>

                <!-- Untuk Anda -->
                <a href="/feeds?filter=untuk_anda" class="flex items-center gap-3.5 px-4 py-2.5 rounded-2xl <?= ($feedFilter === 'untuk_anda') ? 'bg-red-50 dark:bg-red-950/40 text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 font-bold' ?> text-sm transition">
                  <svg class="w-5 h-5 <?= ($feedFilter === 'untuk_anda') ? 'text-[#CC0000]' : 'text-zinc-400' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                  <span>Untuk Anda</span>
                </a>

                <!-- Mengikuti -->
                <a href="/feeds?filter=mengikuti" class="flex items-center gap-3.5 px-4 py-2.5 rounded-2xl <?= ($feedFilter === 'mengikuti') ? 'bg-red-50 dark:bg-red-950/40 text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 font-bold' ?> text-sm transition">
                  <svg class="w-5 h-5 <?= ($feedFilter === 'mengikuti') ? 'text-[#CC0000]' : 'text-zinc-400' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                  <span>Mengikuti</span>
                </a>

                <!-- Circle (Komunitas Unggahan Gent) -->
                <a href="/feeds?filter=circle" class="flex items-center gap-3.5 px-4 py-2.5 rounded-2xl <?= ($feedFilter === 'circle' || !empty($feedCircleFilter)) ? 'bg-red-50 dark:bg-red-950/40 text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 font-bold' ?> text-sm transition">
                  <svg class="w-5 h-5 <?= ($feedFilter === 'circle' || !empty($feedCircleFilter)) ? 'text-[#CC0000]' : 'text-zinc-400' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
                  <span>Circle</span>
                </a>

                <!-- Trending -->
                <a href="/feeds?filter=populer" class="flex items-center gap-3.5 px-4 py-2.5 rounded-2xl <?= ($feedFilter === 'populer') ? 'bg-red-50 dark:bg-red-950/40 text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 font-bold' ?> text-sm transition">
                  <svg class="w-5 h-5 <?= ($feedFilter === 'populer') ? 'text-[#CC0000]' : 'text-zinc-400' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                  <span>Trending</span>
                </a>

                <!-- Notifikasi -->
                <a href="/notifikasi" class="flex items-center justify-between px-4 py-2.5 rounded-2xl text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 font-bold text-sm transition">
                  <span class="flex items-center gap-3.5">
                    <svg class="w-5 h-5 text-zinc-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                    <span>Notifikasi</span>
                  </span>
                  <?php if (!empty($unreadNotifCount) && $unreadNotifCount > 0): ?>
                    <span class="w-5 h-5 rounded-full text-[11px] font-black bg-[#CC0000] text-white flex items-center justify-center"><?= min($unreadNotifCount, 99) ?></span>
                  <?php else: ?>
                    <span class="w-5 h-5 rounded-full text-[11px] font-black bg-[#CC0000] text-white flex items-center justify-center">3</span>
                  <?php endif; ?>
                </a>

                <!-- Pesan -->
                <a href="/pesan" class="flex items-center justify-between px-4 py-2.5 rounded-2xl text-zinc-700 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 font-bold text-sm transition">
                  <span class="flex items-center gap-3.5">
                    <svg class="w-5 h-5 text-zinc-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    <span>Pesan</span>
                  </span>
                </a>
              </nav>
            </div>

          </div>
        </aside>

        `;

code = code.substring(0, col1StartIndex) + col1Replacement + code.substring(col2StartIndex);

// 4. Update Kolom 3: TRENDING, REKOMENDASI AKUN, DAN CIRCLE
const col3StartMarker = '<!-- KOLOM 3: SIDEBAR KANAN (DESKTOP: 3/12)';
const col3EndMarker = '<!-- Floating Action Button (FAB) Kanan Bawah';

const col3StartIndex = code.indexOf(col3StartMarker);
const col3EndIndex = code.indexOf(col3EndMarker);

if (col3StartIndex === -1 || col3EndIndex === -1) {
  console.error('Kolom 3 start or end markers not found!');
  process.exit(1);
}

const col3Replacement = `<!-- KOLOM 3: SIDEBAR KANAN (DESKTOP: 3/12) - TRENDING, REKOMENDASI AKUN & CIRCLE (STICKY PATEN) -->
        <!-- ============================================== -->
        <aside class="hidden lg:block lg:col-span-3">
          <div class="sticky top-16 h-[calc(100vh-4.5rem)] overflow-y-auto space-y-4 pl-1 pb-10" style="scrollbar-width:none;-ms-overflow-style:none;">
            
            <!-- 1. Card Topik Trending di Gents -->
            <div class="bg-white dark:bg-zinc-900 rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-4 sm:p-5 shadow-xs space-y-3.5">
              <div class="flex items-center gap-2 pb-1 border-b border-zinc-100 dark:border-zinc-800">
                <svg class="w-4 h-4 text-[#CC0000]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                <h3 class="text-xs font-black text-zinc-900 dark:text-zinc-100 uppercase tracking-wider">
                  Trending di Gents
                </h3>
              </div>

              <!-- Daftar Topik Trending 1-5 -->
              <div class="space-y-3">
                <a href="/feeds?topic=PrabowoPresiden" class="flex items-start gap-3 group">
                  <span class="text-xs font-black text-zinc-400 group-hover:text-[#CC0000] w-4">1</span>
                  <div class="min-w-0 flex-1">
                    <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">#PrabowoPresiden</p>
                    <p class="text-[11px] text-zinc-400">152K postingan</p>
                  </div>
                </a>

                <a href="/feeds?topic=TimnasIndonesia" class="flex items-start gap-3 group">
                  <span class="text-xs font-black text-zinc-400 group-hover:text-[#CC0000] w-4">2</span>
                  <div class="min-w-0 flex-1">
                    <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">#TimnasIndonesia</p>
                    <p class="text-[11px] text-zinc-400">128K postingan</p>
                  </div>
                </a>

                <a href="/feeds?topic=LokerLumajang" class="flex items-start gap-3 group">
                  <span class="text-xs font-black text-zinc-400 group-hover:text-[#CC0000] w-4">3</span>
                  <div class="min-w-0 flex-1">
                    <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">#LokerLumajang</p>
                    <p class="text-[11px] text-zinc-400">97K postingan</p>
                  </div>
                </a>

                <a href="/feeds?topic=AnimeSeasonIni" class="flex items-start gap-3 group">
                  <span class="text-xs font-black text-zinc-400 group-hover:text-[#CC0000] w-4">4</span>
                  <div class="min-w-0 flex-1">
                    <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">#AnimeSeasonIni</p>
                    <p class="text-[11px] text-zinc-400">82K postingan</p>
                  </div>
                </a>

                <a href="/feeds?topic=TipsKuliah" class="flex items-start gap-3 group">
                  <span class="text-xs font-black text-zinc-400 group-hover:text-[#CC0000] w-4">5</span>
                  <div class="min-w-0 flex-1">
                    <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">#TipsKuliah</p>
                    <p class="text-[11px] text-zinc-400">76K postingan</p>
                  </div>
                </a>
              </div>
            </div>

            <!-- 2. Card Rekomendasi Akun -->
            <div class="bg-white dark:bg-zinc-900 rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-4 sm:p-5 shadow-xs space-y-3.5">
              <div class="flex items-center justify-between pb-1 border-b border-zinc-100 dark:border-zinc-800">
                <div class="flex items-center gap-2">
                  <svg class="w-4 h-4 text-[#CC0000]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                  <h3 class="text-xs font-black text-zinc-900 dark:text-zinc-100 uppercase tracking-wider">
                    Rekomendasi Akun
                  </h3>
                </div>
                <a href="/eksplorasi" class="text-[11px] font-extrabold text-[#CC0000] hover:underline">Semua</a>
              </div>

              <!-- List Akun Nyata dari DB / Fallback -->
              <div class="space-y-3">
                <?php if (!empty($recommendedUsers)): ?>
                  <?php foreach (array_slice($recommendedUsers, 0, 4) as $recUser): ?>
                    <?php
                      $recAvatar = !empty($recUser['avatar']) ? getSafeUserAvatar($recUser['avatar']) : 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=100&q=80';
                      $recName = $recUser['name'] ?? 'Sahabat GNN';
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
                      </a>
                      <button type="button" onclick="handleFeedFollowSide('<?= htmlspecialchars($recId) ?>', this)" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-[#CC0000] text-white hover:bg-[#b00000] transition cursor-pointer shadow-2xs">
                        Ikuti
                      </button>
                    </div>
                  <?php endforeach; ?>
                <?php else: ?>
                  <!-- Fallback akun populer jika DB kosong -->
                  <div class="flex items-center justify-between gap-2.5">
                    <a href="/profil/fadhilalanshor511" class="flex items-center gap-2.5 min-w-0 group">
                      <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=100&q=80" alt="Fadhil" class="w-9 h-9 rounded-full object-cover shrink-0">
                      <div class="min-w-0">
                        <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:underline truncate">Fadhil Al Anshor</p>
                        <p class="text-[11px] text-zinc-400 truncate">@fadhilalanshor511</p>
                      </div>
                    </a>
                    <button type="button" onclick="showToast('Mengikuti @fadhilalanshor511')" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-[#CC0000] text-white hover:bg-[#b00000] transition cursor-pointer shadow-2xs">
                      Ikuti
                    </button>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- 3. Card Circle (Komunitas Unggahan Gent) -->
            <div class="bg-white dark:bg-zinc-900 rounded-3xl border border-zinc-200/80 dark:border-zinc-800 p-4 sm:p-5 shadow-xs space-y-3.5">
              <div class="flex items-center justify-between pb-1 border-b border-zinc-100 dark:border-zinc-800">
                <div class="flex items-center gap-2">
                  <svg class="w-4 h-4 text-[#CC0000]" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
                  <h3 class="text-xs font-black text-zinc-900 dark:text-zinc-100 uppercase tracking-wider">
                    Circle (Komunitas Gent)
                  </h3>
                </div>
                <span class="text-[10px] font-bold text-zinc-400">Unggahan</span>
              </div>

              <p class="text-[11px] text-zinc-500 dark:text-zinc-400 leading-relaxed -mt-1">
                Circle adalah ruang komunitas berbagi postingan gent sesuai minat & topik.
              </p>

              <!-- Daftar Circle Unggahan -->
              <div class="space-y-3 pt-0.5">
                <!-- Circle 1: Indonesia Maju -->
                <div class="flex items-center justify-between gap-2.5">
                  <a href="/feeds?circle=IndonesiaMaju" class="flex items-center gap-2.5 min-w-0 group">
                    <div class="w-9 h-9 rounded-2xl bg-gradient-to-tr from-red-600 to-rose-400 text-white font-black text-xs flex items-center justify-center shrink-0 shadow-xs">
                      🇮🇩
                    </div>
                    <div class="min-w-0">
                      <p class="text-xs font-black text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">Circle Indonesia Maju</p>
                      <p class="text-[11px] text-zinc-400">12.5K unggahan</p>
                    </div>
                  </a>
                  <a href="/feeds?circle=IndonesiaMaju" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-red-50 text-[#CC0000] hover:bg-[#CC0000] hover:text-white dark:bg-red-950/40 dark:text-red-400 transition cursor-pointer">
                    Masuk
                  </a>
                </div>

                <!-- Circle 2: Anak Kampus -->
                <div class="flex items-center justify-between gap-2.5">
                  <a href="/feeds?circle=AnakKampus" class="flex items-center gap-2.5 min-w-0 group">
                    <div class="w-9 h-9 rounded-2xl bg-gradient-to-tr from-blue-600 to-sky-400 text-white font-black text-xs flex items-center justify-center shrink-0 shadow-xs">
                      🎓
                    </div>
                    <div class="min-w-0">
                      <p class="text-xs font-black text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">Circle Anak Kampus</p>
                      <p class="text-[11px] text-zinc-400">8.3K unggahan</p>
                    </div>
                  </a>
                  <a href="/feeds?circle=AnakKampus" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-red-50 text-[#CC0000] hover:bg-[#CC0000] hover:text-white dark:bg-red-950/40 dark:text-red-400 transition cursor-pointer">
                    Masuk
                  </a>
                </div>

                <!-- Circle 3: Pecinta Anime -->
                <div class="flex items-center justify-between gap-2.5">
                  <a href="/feeds?circle=PecintaAnime" class="flex items-center gap-2.5 min-w-0 group">
                    <div class="w-9 h-9 rounded-2xl bg-gradient-to-tr from-amber-500 to-orange-400 text-white font-black text-xs flex items-center justify-center shrink-0 shadow-xs">
                      ⚡
                    </div>
                    <div class="min-w-0">
                      <p class="text-xs font-black text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">Circle Pecinta Anime</p>
                      <p class="text-[11px] text-zinc-400">21.7K unggahan</p>
                    </div>
                  </a>
                  <a href="/feeds?circle=PecintaAnime" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-red-50 text-[#CC0000] hover:bg-[#CC0000] hover:text-white dark:bg-red-950/40 dark:text-red-400 transition cursor-pointer">
                    Masuk
                  </a>
                </div>

                <!-- Circle 4: Teknologi & AI -->
                <div class="flex items-center justify-between gap-2.5">
                  <a href="/feeds?circle=Teknologi" class="flex items-center gap-2.5 min-w-0 group">
                    <div class="w-9 h-9 rounded-2xl bg-gradient-to-tr from-purple-600 to-indigo-400 text-white font-black text-xs flex items-center justify-center shrink-0 shadow-xs">
                      💡
                    </div>
                    <div class="min-w-0">
                      <p class="text-xs font-black text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] transition truncate">Circle Teknologi</p>
                      <p class="text-[11px] text-zinc-400">15.9K unggahan</p>
                    </div>
                  </a>
                  <a href="/feeds?circle=Teknologi" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-red-50 text-[#CC0000] hover:bg-[#CC0000] hover:text-white dark:bg-red-950/40 dark:text-red-400 transition cursor-pointer">
                    Masuk
                  </a>
                </div>
              </div>

              <!-- Tombol Buat Unggahan Circle -->
              <div class="pt-2 border-t border-zinc-100 dark:border-zinc-800">
                <a href="/feeds/compose" class="inline-flex items-center justify-center gap-2 w-full py-2.5 px-4 rounded-2xl bg-zinc-50 dark:bg-zinc-800/80 hover:bg-zinc-100 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 text-xs font-black transition">
                  <svg class="w-3.5 h-3.5 text-[#CC0000]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                  <span>Unggah ke Circle</span>
                </a>
              </div>
            </div>

          </div>
        </aside>

      </div>

      `;

code = code.substring(0, col3StartIndex) + col3Replacement + code.substring(col3EndIndex);

// 5. Add JS helper function handleFeedFollowSide
const jsFollowHelper = `
    // Follow Helper untuk Sidebar Rekomendasi Akun di Feeds
    async function handleFeedFollowSide(targetUserId, btn) {
      if (!targetUserId || !btn) return;
      try {
        btn.disabled = true;
        btn.classList.add('opacity-70');
        const res = await fetch('/api/follow.php?action=toggle', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ target_user_id: targetUserId })
        });
        const data = await res.json();
        btn.disabled = false;
        btn.classList.remove('opacity-70');
        if (res.status === 401 || data.need_login) {
          window.location.href = '/studio/?tab=login&redirect=' + encodeURIComponent(window.location.pathname);
          return;
        }
        if (data.success) {
          if (data.is_following) {
            btn.className = "shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 border border-zinc-200 dark:border-zinc-700 transition cursor-pointer";
            btn.textContent = "Mengikuti";
          } else {
            btn.className = "shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-[#CC0000] text-white hover:bg-[#b00000] transition cursor-pointer shadow-2xs";
            btn.textContent = "Ikuti";
          }
          if (typeof showToast === 'function') {
            showToast(data.is_following ? 'Berhasil mengikuti akun!' : 'Batal mengikuti akun.');
          }
        } else {
          alert(data.message || 'Gagal mengubah status mengikuti.');
        }
      } catch (err) {
        btn.disabled = false;
        btn.classList.remove('opacity-70');
        alert('Terjadi gangguan jaringan.');
      }
    }
`;

// Insert jsFollowHelper right before </script>
const scriptEndTag = '  </script>\n</body>';
if (code.includes(scriptEndTag)) {
  code = code.replace(scriptEndTag, jsFollowHelper + '\n  </script>\n</body>');
} else {
  // fallback search for last </script>
  const lastScriptIdx = code.lastIndexOf('</script>');
  if (lastScriptIdx !== -1) {
    code = code.substring(0, lastScriptIdx) + jsFollowHelper + '\n' + code.substring(lastScriptIdx);
  }
}

fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: Column 1 and Column 3 layout updated successfully!');
