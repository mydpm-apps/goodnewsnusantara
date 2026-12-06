  <header class="bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 sticky top-0 z-[100] shadow-xs transition-colors w-full">
    <!-- ============================================== -->
    <!-- MOBILE HEADER 1 (PATEN KHUSUS HP md:hidden)   -->
    <!-- Kiri: Menu Garis 3 | Tengah: Logo | Kanan: Cari/Aksi -->
    <!-- ============================================== -->
    <div id="mobileHeaderBar" class="flex md:hidden items-center justify-between px-3.5 h-14 w-full relative <?= ($viewParam === 'messages' && !empty($chatTargetUser)) ? 'hidden' : '' ?>">
      <!-- 1. KIRI ATAS: Kembali ke Profil (khusus /pengaturan) atau Menu Garis 3 (☰) -->
      <?php if (!empty($isPengaturanPage)): ?>
        <a href="/profil/<?= urlencode($currentUser['username'] ?? explode('@', $currentUser['email'] ?? 'gents')[0]) ?>" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition shrink-0" title="Kembali ke Profil">
          <svg class="w-5 h-5 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
        </a>
      <?php else: ?>
        <button type="button" onclick="toggleMobileNavDrawer()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition shrink-0" title="Menu">
          <svg class="w-5 h-5 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
      <?php endif; ?>

      <!-- 2. TENGAH: Logo / Brand Icon Resmi -->
      <div class="absolute left-1/2 -translate-x-1/2 flex items-center justify-center">
        <?php if (!$isGnnOnly): ?>
          <a href="/gents" class="flex items-center justify-center" title="gents">
            <img src="/logo_gents/logogents_bw.jpg" alt="gents" class="h-8 w-auto object-contain dark:hidden" onerror="this.onerror=null; this.src='/icon/LogoH-removebg-preview.png';">
            <img src="/logo_gents/logogents_bh.jpg" alt="gents" class="h-8 w-auto object-contain hidden dark:block" onerror="this.onerror=null; this.src='/icon/Logow-removebg-preview.png';">
          </a>
        <?php else: ?>
          <a href="/" class="flex items-center justify-center" title="Good News Nusantara">
            <img src="/NewLogoGNN/HeaderW.jpg" alt="Good News Nusantara" class="h-8 w-auto object-contain dark:hidden" onerror="this.onerror=null; this.src='/icon/Logow-removebg-preview.png';">
            <img src="/NewLogoGNN/HeaderH.jpg" alt="Good News Nusantara" class="h-8 w-auto object-contain hidden dark:block" onerror="this.onerror=null; this.src='/icon/LogoH-removebg-preview.png';">
          </a>
        <?php endif; ?>
      </div>

      <!-- 3. KANAN ATAS: Dinamis Sesuai Halaman Aktif -->
      <div class="flex items-center gap-1 shrink-0">
        <?php if ($isProfilePage): ?>
          <!-- Khusus Halaman Profil: Tombol Settings / Pengaturan (⚙️) -->
          <a href="/pengaturan" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Pengaturan Profil">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
              <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
          </a>

        <?php elseif ($viewParam === 'messages'): ?>
          <!-- Halaman Message: Tombol Cari (🔍) & Buat Pesan Baru (➕) -->
          <button type="button" onclick="toggleSearchBar()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Cari Pesan">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
          <button type="button" onclick="if(typeof openNewChatSearchModal === 'function'){openNewChatSearchModal();}else{window.location.href='/pesan';}" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Buat Pesan Baru">
            <svg class="w-5 h-5 stroke-[2.4]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
          </button>

        <?php elseif ($isGentsightPage): ?>
          <!-- Halaman Gentsight: Tombol Cari (🔍) -->
          <button type="button" onclick="toggleSearchBar()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Cari">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>

        <?php else: ?>
          <!-- Halaman Gents / News: Tombol Cari (🔍) -->
          <button type="button" onclick="toggleSearchBar()" class="p-1.5 rounded-xl text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-100 dark:hover:bg-zinc-800 transition" title="Cari">
            <svg class="w-5 h-5 stroke-[2.2]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
        <?php endif; ?>
      </div>
    </div>

    <!-- ============================================== -->
    <!-- DESKTOP HEADER 1 (TERSEDIA DI LAYAR LEBAR md:) -->
    <!-- ============================================== -->
    <div class="hidden md:flex max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 items-center justify-between gap-3 h-20 w-full relative">
      
      <!-- Logo Dinamis: gents untuk gents.my.id, GNN untuk goodnewsnusantara.my.id -->
      <?php if (!$isGnnOnly && $viewParam !== 'messages'): ?>
        <a href="/gents" class="flex items-center shrink-0 group select-none h-full py-0" title="gents - a social-news platform">
          <img src="/logo_gents/logogents_bw.jpg" alt="gents" class="h-full w-auto object-contain dark:hidden" id="logoGentsImgDesk">
          <img src="/logo_gents/logogents_bh.jpg" alt="gents" class="h-full w-auto object-contain hidden dark:block" id="logoGentsImgDarkDesk">
        </a>
      <?php else: ?>
        <a href="/" class="flex items-center shrink-0 group select-none h-full py-0" title="Good News Nusantara">
          <img src="/NewLogoGNN/HeaderW.jpg" alt="Good News Nusantara" class="h-full w-auto object-contain dark:hidden" id="logoGnnImgDesk">
          <img src="/NewLogoGNN/HeaderH.jpg" alt="Good News Nusantara" class="h-full w-auto object-contain hidden dark:block" id="logoGnnImgDarkDesk">
        </a>
      <?php endif; ?>

      <!-- Menu Utama Desktop: News, Gents, Loker, Gentsight (atau Kategori Berita jika goodnewsnusantara.my.id) -->
      <?php if ($isGnnOnly): ?>
        <nav class="flex items-center justify-center gap-1 lg:gap-1.5 flex-1 mx-2 overflow-visible">
          <a href="/news"
             class="p-1.5 rounded-lg transition-all shrink-0 flex items-center justify-center <?= (empty($categoryParam) && empty($queryParam)) ? 'bg-[#CC0000] text-white shadow-xs' : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 hover:bg-[#CC0000] hover:text-white' ?>" title="Beranda Berita">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
            </svg>
          </a>
          <?php $h1Idx = 0; foreach ($navbarCategories as $cName => $cSubs): ?>
            <?php $catActive = (strcasecmp($categoryParam ?? '', $cName) === 0 || strcasecmp($_GET['q'] ?? '', $cName) === 0); ?>
            <div class="relative h2-dropdown-group group py-1 shrink-0" data-dropdown-id="h1_dd_<?= $h1Idx ?>">
              <div class="flex items-center rounded-lg hover:bg-zinc-50 dark:hover:bg-zinc-800/60 transition">
                <a href="?category=<?= urlencode(strtoupper($cName)) ?>"
                   class="pl-2 pr-0.5 py-1 text-xs font-bold transition flex items-center gap-1 whitespace-nowrap <?= $catActive ? 'text-[#CC0000] font-black' : 'text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000]' ?>">
                  <span><?= htmlspecialchars($cName) ?></span>
                </a>
                <button type="button" onclick="toggleH2Dropdown('h1_dd_<?= $h1Idx ?>', event)" class="p-1 text-zinc-400 hover:text-[#CC0000] transition cursor-pointer" title="Lihat Subkategori">
                  <svg class="w-3 h-3 stroke-[2.5] transition-transform duration-200 h2-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path>
                  </svg>
                </button>
              </div>
              <?php if (!empty($cSubs)): ?>
                <div class="h2-dropdown-menu hidden group-hover:block absolute left-0 top-full pt-1 w-48 z-50">
                  <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-xl shadow-xl py-1.5">
                    <?php foreach ($cSubs as $subName): ?>
                      <a href="?category=<?= urlencode(strtoupper($cName)) ?>&q=<?= urlencode($subName) ?>" class="block px-3.5 py-1.5 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:bg-red-50 dark:hover:bg-red-950/30 hover:text-[#CC0000] transition">
                        <?= htmlspecialchars($subName) ?>
                      </a>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          <?php $h1Idx++; endforeach; ?>
        </nav>
      <?php else: ?>
      <nav class="flex items-center justify-center gap-1 sm:gap-2 md:gap-4 lg:gap-6 md:absolute md:left-1/2 md:-translate-x-1/2">
        <!-- 1. News -->
        <a href="/news"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isNewsPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Portal Berita Positif">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isNewsPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/>
          </svg>
          <span>News</span>
          <?php if ($isNewsPage): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>

        <?php if (!$isGnnOnly): ?>
        <!-- 2. Gents -->
        <a href="/gents"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isGentsPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Gents Social Media Feed">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isGentsPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
          </svg>
          <span>Gents</span>
          <?php if ($isGentsPage): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>

        <!-- 4. Gentsight (KOL Management & 5% Referral) -->
        <a href="/gentsight"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= $isGentsightPage ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="Gentsight: KOL Management, Proyek Kampanye & Referral 5%">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= $isGentsightPage ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09zM18.259 8.715L18 9.75l-.259-1.035a3.375 3.375 0 00-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 002.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 002.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 00-2.456 2.456zM16.894 20.567L16.5 21.75l-.394-1.183a2.25 2.25 0 00-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 001.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 001.423 1.423l1.183.394-1.183.394a2.25 2.25 0 00-1.423 1.423z"/>
          </svg>
          <span>Gentsight</span>
          <?php if ($isGentsightPage): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>

        <?php if (!empty($currentUser) && strtolower(trim($currentUser['role'] ?? '')) === 'admin'): ?>
        <!-- 5. gentsPay (Dompet Digital & Pembayaran - Khusus Admin) -->
        <a href="/gentsPay"
           class="relative py-2.5 px-3 sm:px-4 text-xs sm:text-sm font-black flex items-center gap-2 rounded-xl transition-all <?= !empty($isGentsPayPage) ? 'text-[#CC0000] font-black' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white' ?>"
           title="gentsPay: Dompet Digital & Transfer">
          <svg class="w-4 h-4 sm:w-4.5 sm:h-4.5 <?= !empty($isGentsPayPage) ? 'stroke-[#CC0000]' : 'stroke-current' ?>" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
          </svg>
          <span>gentsPay</span>
          <?php if (!empty($isGentsPayPage)): ?>
            <span class="absolute bottom-0 inset-x-2 h-[3px] bg-[#CC0000] rounded-full"></span>
          <?php endif; ?>
        </a>
        <?php endif; ?>
        <?php endif; ?>
      </nav>
      <?php endif; ?>

      <!-- Right Header Desktop: Search, Direct Message, Profile/Account -->
      <div class="flex items-center gap-2 sm:gap-3 shrink-0">
        <!-- Search Button Desktop -->
        <button type="button" onclick="toggleSearchBar()" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition cursor-pointer" title="<?= !empty($isGentsightPage) ? 'Cari Proyek' : 'Cari Berita' ?>">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
          </svg>
        </button>

        <!-- Direct Message / Tulis Artikel Desktop -->
        <?php if (!$isGnnOnly && empty($isGentsightPage)): ?>
        <?php if ($isNewsPage): ?>
          <a href="/tulis" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition relative flex items-center justify-center" title="Tulis Artikel">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
            </svg>
          </a>
        <?php else: ?>
          <a href="/pesan" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition relative flex items-center justify-center <?= ($viewParam === 'messages') ? 'text-[#CC0000]' : '' ?>" title="Pesan Langsung">
            <svg class="rotate-45 w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
            </svg>
            <?php if (!empty($unreadMessagesCount) && $unreadMessagesCount > 0): ?>
              <span class="absolute top-1 right-1 w-2 h-2 bg-[#CC0000] rounded-full ring-2 ring-white dark:ring-zinc-900"></span>
            <?php endif; ?>
          </a>
        <?php endif; ?>
        <?php endif; ?>

        <!-- Profile/Login Icon Desktop -->
        <?php if ($currentUser): ?>
          <div class="relative z-[999]">
            <button type="button" id="headerProfileMenuBtn" onclick="var d=document.getElementById('headerProfileDropdown'); if(d) d.classList.toggle('hidden');" class="p-1.5 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition flex items-center justify-center cursor-pointer" title="Akun Saya">
              <?php if (!empty($h1Avatar)): ?>
                <img src="<?= htmlspecialchars($h1Avatar) ?>" alt="<?= htmlspecialchars($currentUser['name'] ?? 'Profil') ?>" class="w-6 h-6 rounded-full object-cover border border-zinc-200 dark:border-zinc-700">
              <?php else: ?>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                </svg>
              <?php endif; ?>
            </button>
            <div id="headerProfileDropdown" class="hidden absolute right-0 top-full mt-2 w-44 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-xl py-1.5 z-[999]">
              <a href="<?= htmlspecialchars($h1ProfileUrl) ?>" class="flex items-center gap-2.5 px-3.5 py-2 text-xs font-bold text-zinc-700 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-800 hover:text-[#CC0000] transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                <span>Profil</span>
              </a>
              <a href="/pengaturan" class="w-full text-left flex items-center gap-2.5 px-3.5 py-2 text-xs font-bold text-zinc-700 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-800 hover:text-[#CC0000] active:text-[#CC0000] transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <span>Pengaturan</span>
              </a>
              <a href="/studio/" class="flex items-center gap-2.5 px-3.5 py-2 text-xs font-bold text-zinc-700 dark:text-zinc-200 hover:bg-zinc-50 dark:hover:bg-zinc-800 hover:text-[#CC0000] transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                <span>Studio</span>
              </a>
              <div class="my-1 border-t border-zinc-100 dark:border-zinc-800"></div>
              <a href="/studio/?action=logout" class="flex items-center gap-2.5 px-3.5 py-2 text-xs font-bold text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                <span>Log Out</span>
              </a>
            </div>
          </div>
        <?php else: ?>
          <a href="<?= htmlspecialchars($isGnnOnly ? '/studio/' : $h1ProfileUrl) ?>" class="p-2 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-[#CC0000] rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 transition flex items-center justify-center" title="<?= $isGnnOnly ? 'Studio Redaksi' : 'Masuk' ?>">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Search Popup Dropdown (Desktop & Mobile) -->
    <div id="searchDropdownBar" class="hidden absolute top-full left-0 right-0 bg-white dark:bg-zinc-900 border-b border-zinc-200 dark:border-zinc-800 p-3 shadow-lg z-50">
      <div class="max-w-xl mx-auto flex items-center gap-2">
        <form method="GET" action="<?= $isGentsPage ? '/gents' : '/' ?>" class="relative flex-1">
          <input type="text" name="q" id="headerSearchInput" value="<?= htmlspecialchars($queryParam) ?>" placeholder="Cari berita, topik, atau profil (@username)..." class="w-full bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-full py-2 pl-4 pr-10 text-xs sm:text-sm font-medium text-zinc-900 dark:text-white placeholder-zinc-400 focus:outline-none focus:border-[#CC0000]">
          <button type="submit" class="absolute right-3 top-1/2 -translate-y-1/2 text-zinc-400 hover:text-[#CC0000]">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/></svg>
          </button>
        </form>
        <button type="button" onclick="toggleSearchBar()" class="p-2 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 text-xs font-bold">
          ✕
        </button>
      </div>
    </div>
  </header>
