import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Definisikan master $navbarCategories dan $categoriesList di baris 1194
const oldCatList = `$categoriesList = ['BERITA', 'EKONOMI', 'SAINTEK', 'LINGKUNGAN', 'SOSIAL', 'LIFESTYLE'];`;

const newCatList = `// Kategori & Subkategori Resmi Good News Nusantara (Sesuai Studio /tab=write)
$navbarCategories = [
    'Berita'     => ['Internasional', 'Nasional', 'Daerah', 'Politik'],
    'Hukum'      => ['Peradilan', 'Kebijakan', 'Aktivis', 'Kriminal', 'Investigasi'],
    'Ekobis'     => ['Industri, Bisnis & UMKM', 'Keuangan', 'Perekonomian', 'Investasi', 'Ketenagakerjaan'],
    'Saintek'    => ['Pendidikan', 'Teknologi', 'Riset & Sains', 'Inovasi', 'Antariksa'],
    'Lingkungan' => ['Konservasi', 'Iklim', 'Energi & EBT', 'Maritim', 'Kehutanan', 'Satwa & Biodiversitas', 'Bencana'],
    'Sosial'     => ['Inspirasi', 'Pendidikan', 'Kemanusiaan', 'Budaya & Tradisi', 'Sejarah', 'Seni & Sastra'],
    'Lifestyle'  => ['Religi', 'Pariwisata', 'Gastronomi', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment']
];
$categoriesList = array_keys($navbarCategories);`;

if (!content.includes(oldCatList)) {
    console.error("oldCatList not found!");
    process.exit(1);
}
content = content.replace(oldCatList, newCatList);
console.log("1. $navbarCategories master array defined successfully.");

// 2. Perbarui Header 2 $h2Categories
const oldH2Cat = `    <?php
      $h2Categories = [
          ['name' => 'Nasional', 'subs' => ['Politik', 'Pemerintahan', 'Hukum', 'Pertahanan']],
          ['name' => 'Daerah', 'subs' => ['Jawa', 'Sumatera', 'Kalimantan', 'Sulawesi', 'Bali & Nusa Tenggara', 'Maluku & Papua']],
          ['name' => 'Ekonomi', 'subs' => ['Keuangan', 'Bisnis & UMKM', 'Investasi', 'Perekonomian']],
          ['name' => 'Teknologi', 'subs' => ['AI & Robotika', 'Gadget', 'Internet', 'Sains & Riset']],
          ['name' => 'Olahraga', 'subs' => ['Sepak Bola', 'Bulu Tangkis', 'Otomotif', 'E-Sports']],
          ['name' => 'Gaya Hidup', 'subs' => ['Kesehatan', 'Kuliner', 'Wisata', 'Otomotif', 'Entertainment']],
          ['name' => 'Internasional', 'subs' => ['Asia', 'Eropa', 'Amerika', 'Timur Tengah']]
      ];
    ?>`;

const newH2Cat = `    <?php
      $h2Categories = [];
      foreach ($navbarCategories as $cName => $cSubs) {
          $h2Categories[] = [
              'name' => $cName,
              'subs' => $cSubs
          ];
      }
    ?>`;

if (!content.includes(oldH2Cat)) {
    console.error("oldH2Cat not found!");
    process.exit(1);
}
content = content.replace(oldH2Cat, newH2Cat);
console.log("2. Header 2 $h2Categories replaced successfully.");

// 3. Perbarui link subkategori di H2 dan Mobile Nav agar klik subkategori mengarah ke ?category=...&sub=... atau ?q=...
// Check old H2 sub loop
const oldH2SubLink = `              <?php foreach ($cat['subs'] as $sub): ?>
                <a href="?q=<?= urlencode($sub) ?>"
                   class="w-full text-left px-4 py-2 text-xs font-semibold transition-colors flex items-center justify-between text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800">
                  <span><?= htmlspecialchars($sub) ?></span>
                </a>
              <?php endforeach; ?>`;

const newH2SubLink = `              <?php foreach ($cat['subs'] as $sub): ?>
                <a href="?category=<?= urlencode(strtoupper($cat['name'])) ?>&sub=<?= urlencode($sub) ?>"
                   class="w-full text-left px-4 py-2 text-xs font-semibold transition-colors flex items-center justify-between text-zinc-700 dark:text-zinc-300 hover:text-[#CC0000] hover:bg-zinc-50 dark:hover:bg-zinc-800">
                  <span><?= htmlspecialchars($sub) ?></span>
                </a>
              <?php endforeach; ?>`;

if (content.includes(oldH2SubLink)) {
    content = content.replace(oldH2SubLink, newH2SubLink);
    console.log("3. H2 subcategory links updated.");
}

// Check old mobile sub loop
const oldMobSubLink = `                <?php foreach ($item['subs'] as $sub): ?>
                  <a href="?q=<?= urlencode($sub) ?>" class="text-xs px-2.5 py-1 rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40">
                    <?= htmlspecialchars($sub) ?>
                  </a>
                <?php endforeach; ?>`;

const newMobSubLink = `                <?php foreach ($item['subs'] as $sub): ?>
                  <a href="?category=<?= urlencode(strtoupper($item['name'])) ?>&sub=<?= urlencode($sub) ?>" class="text-xs px-2.5 py-1 rounded-md bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/40">
                    <?= htmlspecialchars($sub) ?>
                  </a>
                <?php endforeach; ?>`;

if (content.includes(oldMobSubLink)) {
    content = content.replace(oldMobSubLink, newMobSubLink);
    console.log("4. Mobile drawer subcategory links updated.");
}

// 4. Perbarui filter artikel di index.php
const oldFilterBlock = `$filteredArticles = $allArticles;
if ($viewParam === 'news') {
    // Page Khusus Berita: filter artikel yang berfokus pada berita (Berita, Hukum, Politik, Nasional, Daerah, Internasional, dll)
    $filteredArticles = array_filter($allArticles, function($a) {
        $c = strtoupper($a['category'] ?? '');
        $sc = strtolower($a['sub_category'] ?? '');
        return ($c === 'BERITA' || $c === 'HUKUM' || $c === 'POLITIK' || 
                str_contains($sc, 'nasional') || str_contains($sc, 'internasional') || 
                str_contains($sc, 'daerah') || str_contains($sc, 'politik') || 
                str_contains($sc, 'hukum') || str_contains($sc, 'kebijakan') || 
                str_contains($sc, 'kriminal') || str_contains($sc, 'peradilan'));
    });
    // Fallback jika artikel berita spesifik sedikit, tampilkan berita terbaru
    if (count($filteredArticles) < 5) {
        $filteredArticles = $allArticles;
    }
} elseif ($categoryParam) {
    $filteredArticles = array_filter($allArticles, function($a) use ($categoryParam) {
        $c = $a['category'] ?? '';
        $sc = $a['sub_category'] ?? '';
        $match = (strcasecmp($c, $categoryParam) === 0 || strcasecmp($sc, $categoryParam) === 0);
        if (!$match && strcasecmp($categoryParam, 'SOSIAL') === 0) {
            $match = (strcasecmp($c, 'SEJARAH') === 0 || stripos($sc, 'sejarah') !== false || stripos($sc, 'inspirasi') !== false);
        }
        if (!$match && strcasecmp($categoryParam, 'SEJARAH') === 0) {
            $match = (strcasecmp($c, 'SEJARAH') === 0 || stripos($sc, 'sejarah') !== false);
        }
        if (!$match && strcasecmp($categoryParam, 'LIFESTYLE') === 0) {
            $match = (strcasecmp($c, 'PARIWISATA') === 0 || stripos($sc, 'pariwisata') !== false || stripos($sc, 'fiksi') !== false || stripos($sc, 'entertainment') !== false);
        }
        if (!$match && strcasecmp($categoryParam, 'LINGKUNGAN') === 0) {
            $match = (strcasecmp($c, 'LINGKUNGAN') === 0 || stripos($sc, 'lingkungan') !== false || stripos($sc, 'iklim') !== false || stripos($sc, 'konservasi') !== false || stripos($sc, 'bencana') !== false);
        }
        if (!$match && (strcasecmp($categoryParam, 'BERITA') === 0 || strcasecmp($categoryParam, 'HUKUM') === 0 || strcasecmp($categoryParam, 'POLITIK') === 0)) {
            $match = (strcasecmp($c, 'BERITA') === 0 || strcasecmp($c, 'HUKUM') === 0 || strcasecmp($c, 'POLITIK') === 0 || 
                      stripos($sc, 'internasional') !== false || stripos($sc, 'nasional') !== false || stripos($sc, 'daerah') !== false ||
                      stripos($sc, 'hukum') !== false || stripos($sc, 'kebijakan') !== false || stripos($sc, 'aktivis') !== false);
        }
        return $match;
    });
}`;

const newFilterBlock = `$subParam = trim($_GET['sub'] ?? '');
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

if (!content.includes(oldFilterBlock)) {
    console.error("oldFilterBlock not found!");
    process.exit(1);
}
content = content.replace(oldFilterBlock, newFilterBlock);
console.log("5. Article category & subcategory filter updated.");

// 5. Perbarui halaman /tulis form dan handler save_public_article
// A. Update $allCategories di form /tulis
const oldTulisCats = `$allCategories = ['Ekonomi', 'Pendidikan', 'Kesehatan', 'Budaya', 'Teknologi', 'Lingkungan', 'Olahraga', 'Wisata', 'Inspirasi'];`;
const newTulisCats = `$allCategories = array_keys($navbarCategories);`;

if (!content.includes(oldTulisCats)) {
    console.error("oldTulisCats not found!");
    process.exit(1);
}
content = content.replace(oldTulisCats, newTulisCats);
console.log("6. /tulis $allCategories updated.");

// B. Update POST handler save_public_article untuk menerima dan menyimpan sub_category
const oldSaveHandler = `            $title = trim($_POST['title'] ?? '');
            $category = trim($_POST['category'] ?? 'Ekonomi');
            $location = trim($_POST['location'] ?? 'Jakarta');
            $content = trim($_POST['content'] ?? '');
            $image = trim($_POST['cover_image_data'] ?? $_POST['image'] ?? '');
            $caption = trim($_POST['caption'] ?? '');
            $keywords = trim($_POST['keywords'] ?? '');`;

const newSaveHandler = `            $title = trim($_POST['title'] ?? '');
            $category = trim($_POST['category'] ?? 'Berita');
            $subCategory = trim($_POST['sub_category'] ?? '');
            $location = trim($_POST['location'] ?? 'Jakarta');
            $content = trim($_POST['content'] ?? '');
            $image = trim($_POST['cover_image_data'] ?? $_POST['image'] ?? '');
            $caption = trim($_POST['caption'] ?? '');
            $keywords = trim($_POST['keywords'] ?? '');`;

if (!content.includes(oldSaveHandler)) {
    console.error("oldSaveHandler not found!");
    process.exit(1);
}
content = content.replace(oldSaveHandler, newSaveHandler);

// And update the insert statement:
const oldInsertArt = `$stmtArt = $db->prepare("INSERT INTO articles (id, title, category, sub_category, location, image, caption, image_credit, content, keywords, bullets, author, author_email, editor, likes, views, status, date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', ?, ?, ?, 0, 0, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
                    $stmtArt->execute([
                        $newArtId,
                        $title,
                        $category,
                        $category,`;

const newInsertArt = `$stmtArt = $db->prepare("INSERT INTO articles (id, title, category, sub_category, location, image, caption, image_credit, content, keywords, bullets, author, author_email, editor, likes, views, status, date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', ?, ?, ?, 0, 0, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
                    $stmtArt->execute([
                        $newArtId,
                        $title,
                        $category,
                        $subCategory ?: $category,`;

if (!content.includes(oldInsertArt)) {
    console.error("oldInsertArt not found!");
    process.exit(1);
}
content = content.replace(oldInsertArt, newInsertArt);
console.log("7. save_public_article handler updated to store sub_category.");

// C. Update UI form di /tulis: tambahkan dropdown Subkategori
const oldTulisFormCat = `              <!-- Kategori & Lokasi -->
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                  <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300">Kategori <span class="text-red-500">*</span></label>
                  <select name="category" required class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white font-semibold focus:outline-none focus:border-[#CC0000]">
                    <?php foreach ($allCategories as $c): ?>
                      <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="space-y-1.5">
                  <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300">Lokasi Liputan</label>
                  <input type="text" name="location" value="Jakarta" placeholder="Contoh: Surabaya, Jawa Timur" class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white font-medium focus:outline-none focus:border-[#CC0000]">
                </div>
              </div>`;

const newTulisFormCat = `              <!-- Kategori & Subkategori & Lokasi -->
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="space-y-1.5">
                  <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300">Kategori <span class="text-red-500">*</span></label>
                  <select id="publicSelectCategory" name="category" required onchange="updatePublicSubCategories()" class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white font-semibold focus:outline-none focus:border-[#CC0000] cursor-pointer">
                    <?php foreach ($allCategories as $c): ?>
                      <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="space-y-1.5">
                  <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300">Sub Kategori <span class="text-red-500">*</span></label>
                  <select id="publicSelectSubCategory" name="sub_category" required class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white font-semibold focus:outline-none focus:border-[#CC0000] cursor-pointer">
                    <!-- Populated dynamically via JS -->
                  </select>
                </div>
                <div class="space-y-1.5">
                  <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300">Lokasi Liputan</label>
                  <input type="text" name="location" value="Jakarta" placeholder="Contoh: Surabaya, Jawa Timur" class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white font-medium focus:outline-none focus:border-[#CC0000]">
                </div>
              </div>`;

if (!content.includes(oldTulisFormCat)) {
    console.error("oldTulisFormCat not found!");
    process.exit(1);
}
content = content.replace(oldTulisFormCat, newTulisFormCat);
console.log("8. /tulis form category and subcategory selects updated.");

// D. Tambahkan script updatePublicSubCategories() di akhir form /tulis
const oldFormEnd = `            </form>
          </div>
        <?php endif; ?>
      </div>
    <?php elseif ($viewParam === 'notifications'): ?>`;

const newFormEnd = `            </form>
            <script>
              const publicCategoryMapping = <?= json_encode($navbarCategories) ?>;
              function updatePublicSubCategories() {
                const catSelect = document.getElementById('publicSelectCategory');
                const subSelect = document.getElementById('publicSelectSubCategory');
                if (!catSelect || !subSelect) return;
                const chosenCat = catSelect.value;
                const subs = publicCategoryMapping[chosenCat] || [];
                subSelect.innerHTML = '';
                subs.forEach(function(sub) {
                  const opt = document.createElement('option');
                  opt.value = sub;
                  opt.textContent = sub;
                  subSelect.appendChild(opt);
                });
              }
              document.addEventListener('DOMContentLoaded', updatePublicSubCategories);
              updatePublicSubCategories();
            </script>
          </div>
        <?php endif; ?>
      </div>
    <?php elseif ($viewParam === 'notifications'): ?>`;

if (!content.includes(oldFormEnd)) {
    console.error("oldFormEnd not found!");
    process.exit(1);
}
content = content.replace(oldFormEnd, newFormEnd);
console.log("9. updatePublicSubCategories() JS script appended.");

// Write back to public/index.php
fs.writeFileSync('public/index.php', content, 'utf8');
console.log("ALL UPDATES APPLIED TO public/index.php SUCCESSFULLY!");
