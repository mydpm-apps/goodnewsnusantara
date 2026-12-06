import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Tambahkan routing /loker di clean URL parser
const oldRouting = `if (preg_match('#^/(?:tulis|feeds/compose-article|buat-artikel)/?$#i', $reqUri)) {
    $_GET['view'] = 'article_compose';
} elseif (preg_match('#^/feeds/compose/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds_compose';
} elseif (preg_match('#^/feeds/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';
} elseif (preg_match('#^/news/?$#i', $reqUri)) {
    $_GET['view'] = 'news';`;

const newRouting = `if (preg_match('#^/(?:tulis|feeds/compose-article|buat-artikel)/?$#i', $reqUri)) {
    $_GET['view'] = 'article_compose';
} elseif (preg_match('#^/feeds/compose/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds_compose';
} elseif (preg_match('#^/feeds/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';
} elseif (preg_match('#^/(?:loker|karir|lowongan)/?$#i', $reqUri)) {
    $_GET['view'] = 'loker';
} elseif (preg_match('#^/news/?$#i', $reqUri)) {
    $_GET['view'] = 'news';`;

if (!content.includes(oldRouting)) {
  console.error("oldRouting not found!");
  process.exit(1);
}
content = content.replace(oldRouting, newRouting);

// 2. Tambahkan 'loker' ke ignoredPaths
content = content.replace(
  "$ignoredPaths = ['studio', 'api', 'icon', 'sitemap', 'robots', 'index.php', 'u', 'penulis', 'profil', 'series', 'feeds', 'news', 'notifikasi', 'notifications'];",
  "$ignoredPaths = ['studio', 'api', 'icon', 'sitemap', 'robots', 'index.php', 'u', 'penulis', 'profil', 'series', 'feeds', 'loker', 'news', 'notifikasi', 'notifications'];"
);
content = content.replace(
  "$ignoredPaths = ['studio', 'api', 'icon', 'sitemap', 'robots', 'index.php', 'u', 'penulis', 'profil', 'series', 'feeds', 'news', 'notifikasi', 'notifications'];",
  "$ignoredPaths = ['studio', 'api', 'icon', 'sitemap', 'robots', 'index.php', 'u', 'penulis', 'profil', 'series', 'feeds', 'loker', 'news', 'notifikasi', 'notifications'];"
);

// 3. Tambahkan halaman view loker sebelum feeds view
const targetBeforeFeedsView = `    <?php elseif ($viewParam === 'feeds'): ?>`;
const lokerViewHtml = `    <?php elseif ($viewParam === 'loker'): ?>
      <!-- ========================================== -->
      <!-- HALAMAN LOKER (COMING SOON) -->
      <!-- ========================================== -->
      <div class="max-w-3xl mx-auto py-16 sm:py-24 px-4 text-center">
        <div class="inline-flex items-center justify-center w-20 h-20 rounded-3xl bg-red-50 dark:bg-red-950/40 text-[#CC0000] mb-6 shadow-xs border border-red-100 dark:border-red-900/50">
          <svg class="w-10 h-10" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 0 0 .75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 0 0-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0 1 12 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 0 1-.673-.38m0 0A2.18 2.18 0 0 1 3 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 0 1 3.413-.387m7.5 0V5.25A2.25 2.25 0 0 0 13.5 3h-3a2.25 2.25 0 0 0-2.25 2.25v.894m7.5 0a48.667 48.667 0 0 0-7.5 0M12 12.75h.008v.008H12v-.008Z"/>
          </svg>
        </div>

        <h1 class="text-3xl sm:text-4xl font-black text-zinc-900 dark:text-white tracking-tight mb-3">
          Loker is coming soon
        </h1>
        <p class="text-base sm:text-lg text-zinc-600 dark:text-zinc-300 max-w-xl mx-auto leading-relaxed mb-8">
          We are building a comprehensive career & job portal for Indonesia's talented youth and professionals.
        </p>

        <div class="flex flex-col sm:flex-row items-center justify-center gap-3.5">
          <a href="/news" class="w-full sm:w-auto px-6 py-3.5 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white font-extrabold text-sm transition shadow-md flex items-center justify-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
            <span>Explore News</span>
          </a>
          <a href="/feeds" class="w-full sm:w-auto px-6 py-3.5 rounded-xl bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-700 text-zinc-800 dark:text-zinc-100 font-extrabold text-sm transition shadow-2xs flex items-center justify-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-[#E64A19] animate-pulse"></span>
            <span>Go to Gents</span>
          </a>
        </div>
      </div>

  ` + targetBeforeFeedsView;

content = content.replace(targetBeforeFeedsView, lokerViewHtml);

fs.writeFileSync('public/index.php', content, 'utf8');
console.log("Successfully added /loker routing and view!");
