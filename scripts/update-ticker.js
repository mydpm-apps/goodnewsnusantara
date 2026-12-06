import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

const target = `    <?php
      $breakingArticles = array_filter($allArticles, function($a) {
          return !empty($a['breaking']);
      });
      if (empty($breakingArticles)) {
          $breakingArticles = array_slice($allArticles, 0, 5);
      }
    ?>`;

const replacement = `    <?php
      // Jika sedang memfilter kategori atau subkategori, sesuaikan ticker breaking news hanya dengan filter tersebut
      $breakingPool = $allArticles;
      if (!empty($categoryParam)) {
          $catPool = array_filter($allArticles, function($a) use ($categoryParam, $subParam) {
              $matchCat = (strcasecmp($a['category'] ?? '', $categoryParam) === 0);
              if (!$matchCat) return false;
              if (!empty($subParam)) {
                  $sc = $a['sub_category'] ?? ($a['subcategory'] ?? '');
                  return (strcasecmp($sc, $subParam) === 0);
              }
              return true;
          });
          if (!empty($catPool)) {
              $breakingPool = $catPool;
          }
      }
      $breakingArticles = array_filter($breakingPool, function($a) {
          return !empty($a['breaking']);
      });
      if (empty($breakingArticles)) {
          $breakingArticles = array_slice($breakingPool, 0, 5);
      }
    ?>`;

if (code.includes(target)) {
  code = code.replace(target, replacement);
  fs.writeFileSync('public/index.php', code, 'utf8');
  console.log('SUCCESS: Updated Breaking News filter in public/index.php');
} else {
  console.log('Target not found directly, checking...');
  const idx = code.indexOf('$breakingArticles = array_filter');
  console.log('Found $breakingArticles at idx:', idx);
  if (idx !== -1) {
    console.log(code.substring(idx - 50, idx + 250));
  }
}
