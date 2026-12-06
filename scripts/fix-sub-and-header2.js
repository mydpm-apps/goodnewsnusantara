import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Perbaiki filter artikel di index.php
const oldFilter = `// Filter articles for category or search or news view
$subParam = trim($_GET['sub'] ?? '');
$filteredArticles = $allArticles;
if ($viewParam === 'news' && empty($categoryParam) && empty($queryParam)) {
    // Tampilkan semua artikel di page /news urut terbaru
    $filteredArticles = $allArticles;
} elseif ($categoryParam || $subParam) {
    $filteredArticles = array_filter($allArticles, function($a) use ($categoryParam, $subParam) {
        $c = strtoupper(trim($a['category'] ?? ''));
        $sc = trim($a['sub_category'] ?? '');

        // Jika ada filter subkategori spesifik
        if (!empty($subParam)) {
            if (strcasecmp($sc, $subParam) === 0 || stripos($sc, $subParam) !== false) {
                return true;
            }
        }

        if (empty($categoryParam)) return false;

        $targetCat = strtoupper($categoryParam);

        // 1. Exact match category
        if ($c === $targetCat || strcasecmp($sc, $targetCat) === 0) {
            return true;
        }

        // 2. Ekobis / Ekonomi compatibility
        if ($targetCat === 'EKOBIS' || $targetCat === 'EKONOMI') {
            return ($c === 'EKOBIS' || $c === 'EKONOMI' || in_array(strtolower($sc), ['industri, bisnis & umkm', 'bisnis & umkm', 'keuangan', 'perekonomian', 'investasi', 'ketenagakerjaan', 'industri']));
        }

        // 3. Sosial & Sejarah compatibility
        if ($targetCat === 'SOSIAL' || $targetCat === 'SEJARAH') {
            return ($c === 'SOSIAL' || $c === 'SEJARAH' || in_array(strtolower($sc), ['inspirasi', 'pendidikan', 'kemanusiaan', 'budaya & tradisi', 'budaya', 'sejarah', 'seni & sastra']));
        }

        // 4. Berita & Politik compatibility
        if ($targetCat === 'BERITA' || $targetCat === 'POLITIK') {
            return ($c === 'BERITA' || $c === 'POLITIK' || in_array(strtolower($sc), ['internasional', 'nasional', 'daerah', 'politik', 'pemerintahan']));
        }

        // 5. Hukum compatibility
        if ($targetCat === 'HUKUM') {
            return ($c === 'HUKUM' || in_array(strtolower($sc), ['peradilan', 'kebijakan', 'aktivis', 'kriminal', 'investigasi', 'hukum']));
        }

        // 6. Saintek compatibility
        if ($targetCat === 'SAINTEK' || $targetCat === 'TEKNOLOGI') {
            return ($c === 'SAINTEK' || $c === 'TEKNOLOGI' || in_array(strtolower($sc), ['pendidikan', 'teknologi', 'riset & sains', 'sains', 'inovasi', 'antariksa']));
        }

        // 7. Lingkungan compatibility
        if ($targetCat === 'LINGKUNGAN') {
            return ($c === 'LINGKUNGAN' || in_array(strtolower($sc), ['konservasi', 'iklim', 'energi & ebt', 'maritim', 'kehutanan', 'satwa & biodiversitas', 'bencana']));
        }

        // 8. Lifestyle compatibility
        if ($targetCat === 'LIFESTYLE' || $targetCat === 'PARIWISATA') {
            return ($c === 'LIFESTYLE' || $c === 'PARIWISATA' || in_array(strtolower($sc), ['religi', 'pariwisata', 'wisata', 'gastronomi', 'olahraga', 'kuliner', 'film', 'musik', 'fiksi', 'kesehatan', 'entertainment']));
        }

        return false;
    });
}`;

const newFilter = `// Filter articles for category or search or news view
$subParam = trim($_GET['sub'] ?? '');
$filteredArticles = $allArticles;
if ($viewParam === 'news' && empty($categoryParam) && empty($subParam) && empty($queryParam)) {
    // Tampilkan semua artikel di page /news urut terbaru
    $filteredArticles = $allArticles;
} elseif (!empty($subParam) || !empty($categoryParam)) {
    $filteredArticles = array_filter($allArticles, function($a) use ($categoryParam, $subParam) {
        $c = strtoupper(trim($a['category'] ?? ''));
        $sc = trim($a['sub_category'] ?? '');

        // JIKA MEMILIH SUBKATEGORI: Filter harus mencocokkan subkategori!
        if (!empty($subParam)) {
            $subMatch = (strcasecmp($sc, $subParam) === 0 || stripos($sc, $subParam) !== false);
            if (!empty($categoryParam)) {
                $targetCat = strtoupper($categoryParam);
                $catMatch = ($c === $targetCat);
                if ($targetCat === 'EKOBIS' || $targetCat === 'EKONOMI') {
                    $catMatch = ($c === 'EKOBIS' || $c === 'EKONOMI');
                } elseif ($targetCat === 'SOSIAL' || $targetCat === 'SEJARAH') {
                    $catMatch = ($c === 'SOSIAL' || $c === 'SEJARAH');
                }
                return $subMatch && $catMatch;
            }
            return $subMatch;
        }

        // JIKA HANYA MEMILIH KATEGORI UTAMA:
        $targetCat = strtoupper($categoryParam);

        // 1. Exact match category
        if ($c === $targetCat || strcasecmp($sc, $targetCat) === 0) {
            return true;
        }

        // 2. Ekobis / Ekonomi compatibility
        if ($targetCat === 'EKOBIS' || $targetCat === 'EKONOMI') {
            return ($c === 'EKOBIS' || $c === 'EKONOMI' || in_array(strtolower($sc), ['industri, bisnis & umkm', 'bisnis & umkm', 'keuangan', 'perekonomian', 'investasi', 'ketenagakerjaan', 'industri']));
        }

        // 3. Sosial & Sejarah compatibility
        if ($targetCat === 'SOSIAL' || $targetCat === 'SEJARAH') {
            return ($c === 'SOSIAL' || $c === 'SEJARAH' || in_array(strtolower($sc), ['inspirasi', 'pendidikan', 'kemanusiaan', 'budaya & tradisi', 'budaya', 'sejarah', 'seni & sastra']));
        }

        // 4. Berita & Politik compatibility
        if ($targetCat === 'BERITA' || $targetCat === 'POLITIK') {
            return ($c === 'BERITA' || $c === 'POLITIK' || in_array(strtolower($sc), ['internasional', 'nasional', 'daerah', 'politik', 'pemerintahan']));
        }

        // 5. Hukum compatibility
        if ($targetCat === 'HUKUM') {
            return ($c === 'HUKUM' || in_array(strtolower($sc), ['peradilan', 'kebijakan', 'aktivis', 'kriminal', 'investigasi', 'hukum']));
        }

        // 6. Saintek compatibility
        if ($targetCat === 'SAINTEK' || $targetCat === 'TEKNOLOGI') {
            return ($c === 'SAINTEK' || $c === 'TEKNOLOGI' || in_array(strtolower($sc), ['pendidikan', 'teknologi', 'riset & sains', 'sains', 'inovasi', 'antariksa']));
        }

        // 7. Lingkungan compatibility
        if ($targetCat === 'LINGKUNGAN') {
            return ($c === 'LINGKUNGAN' || in_array(strtolower($sc), ['konservasi', 'iklim', 'energi & ebt', 'maritim', 'kehutanan', 'satwa & biodiversitas', 'bencana']));
        }

        // 8. Lifestyle compatibility
        if ($targetCat === 'LIFESTYLE' || $targetCat === 'PARIWISATA') {
            return ($c === 'LIFESTYLE' || $c === 'PARIWISATA' || in_array(strtolower($sc), ['religi', 'pariwisata', 'wisata', 'gastronomi', 'olahraga', 'kuliner', 'film', 'musik', 'fiksi', 'kesehatan', 'entertainment']));
        }

        return false;
    });
}`;

if (!content.includes(oldFilter)) {
    console.error("oldFilter not found!");
    process.exit(1);
}
content = content.replace(oldFilter, newFilter);
console.log("1. Filter logic fixed!");

// 2. Perbarui judul heading pada hasil filter agar menampilkan subkategori jika ada
const oldHeading = `          <h2 class="font-serif font-black text-xl sm:text-2xl text-zinc-900 dark:text-zinc-100">
            <?php if ($categoryParam): ?>
              KABAR BAIK: <?= htmlspecialchars($categoryParam) ?>
            <?php elseif ($queryParam): ?>`;

const newHeading = `          <h2 class="font-serif font-black text-xl sm:text-2xl text-zinc-900 dark:text-zinc-100">
            <?php if (!empty($subParam) && !empty($categoryParam)): ?>
              KABAR BAIK: <?= htmlspecialchars($categoryParam) ?> &rsaquo; <?= htmlspecialchars($subParam) ?>
            <?php elseif (!empty($subParam)): ?>
              KABAR BAIK: <?= htmlspecialchars($subParam) ?>
            <?php elseif ($categoryParam): ?>
              KABAR BAIK: <?= htmlspecialchars($categoryParam) ?>
            <?php elseif ($queryParam): ?>`;

if (!content.includes(oldHeading)) {
    console.error("oldHeading not found!");
    process.exit(1);
}
content = content.replace(oldHeading, newHeading);
console.log("2. Heading text updated for subcategory!");

// 3. Ubah tombol "Lainnya" di Header 2 menjadi GNN TV dan Galeri Foto langsung
const oldLainnya = `        <!-- Menu Lainnya dengan Grid Icon -->
        <div class="relative h2-dropdown-group group py-1.5 shrink-0 sm:ml-auto" data-dropdown-id="h2_dd_more">
          <button type="button" onclick="toggleH2Dropdown('h2_dd_more', event)" class="px-2.5 sm:px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] cursor-pointer">
            <svg class="w-3.5 h-3.5 text-zinc-500 group-hover:text-[#CC0000]" fill="currentColor" viewBox="0 0 24 24"><path d="M4 4h4v4H4V4zm6 0h4v4h-4V4zm6 0h4v4h-4V4zM4 10h4v4H4v-4zm6 0h4v4h-4v-4zm6 0h4v4h-4v-4zM4 16h4v4H4v-4zm6 0h4v4h-4v-4zm6 0h4v4h-4v-4z"/></svg>
            <span>Lainnya</span>
            <svg class="w-3 h-3 stroke-[2.5] text-zinc-400 group-hover:text-[#CC0000] transition-transform duration-200 h2-chevron opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"></path>
            </svg>
          </button>
          <div id="h2_dd_more" class="h2-dropdown-menu absolute top-full right-0 mt-1 w-52 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-2xl py-2 z-50 hidden group-hover:block transition-all duration-150">
            <a href="?view=tv" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>📺</span> GNN Video TV
            </a>
            <a href="?view=gallery" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🖼️</span> Galeri Foto
            </a>
            <a href="?category=LINGKUNGAN" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🌱</span> Lingkungan & Iklim
            </a>
            <a href="?category=SOSIAL" class="w-full text-left px-4 py-2 text-xs font-semibold text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 flex items-center gap-2">
              <span>🤝</span> Sosial & Budaya
            </a>
          </div>
        </div>`;

const newLainnya = `        <!-- Tombol Langsung: GNN TV & Galeri Foto di Kanan Header 2 -->
        <div class="flex items-center gap-1 sm:gap-2 shrink-0 sm:ml-auto py-1">
          <a href="?view=tv"
             class="px-2.5 sm:px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 <?= ($viewParam === 'tv') ? 'text-[#CC0000] font-black' : '' ?>" title="GNN Video TV">
            <span>📺</span>
            <span class="whitespace-nowrap">GNN TV</span>
          </a>
          <a href="?view=gallery"
             class="px-2.5 sm:px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 text-zinc-700 dark:text-zinc-200 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800 <?= ($viewParam === 'gallery') ? 'text-[#CC0000] font-black' : '' ?>" title="Galeri Foto">
            <span>🖼️</span>
            <span class="whitespace-nowrap">Galeri</span>
          </a>
        </div>`;

if (!content.includes(oldLainnya)) {
    console.error("oldLainnya not found!");
    process.exit(1);
}
content = content.replace(oldLainnya, newLainnya);
console.log("3. Replaced 'Lainnya' with direct 'GNN TV' and 'Galeri' buttons!");

fs.writeFileSync('public/index.php', content, 'utf8');
console.log("public/index.php updated successfully!");
