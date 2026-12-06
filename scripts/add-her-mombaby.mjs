import fs from 'fs';

// 1. Update public/index.php
let idxContent = fs.readFileSync('public/index.php', 'utf8');

const oldLifestyleLine = `'Lifestyle'  => ['Religi', 'Pariwisata', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment', 'Game']`;
const newNavCategories = `'Lifestyle'  => ['Religi', 'Pariwisata', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment', 'Game'],
    'Her'        => ['Kecantikan', 'Fashion', 'Karier Wanita', 'Kesehatan Wanita', 'Inspirasi Perempuan'],
    'Mom & Baby' => ['Kehamilan', 'Parenting', 'Tumbuh Kembang', 'Gizi Anak', 'Kesehatan Ibu & Anak']`;

if (!idxContent.includes(oldLifestyleLine)) {
  console.error('oldLifestyleLine NOT found in public/index.php!');
  process.exit(1);
}
idxContent = idxContent.replace(oldLifestyleLine, newNavCategories);

const oldCompatEnd = `// 8. Lifestyle compatibility
        if ($targetCat === 'LIFESTYLE' || $targetCat === 'PARIWISATA') {
            return ($c === 'LIFESTYLE' || $c === 'PARIWISATA' || in_array(strtolower($sc), ['religi', 'pariwisata', 'wisata', 'gastronomi', 'olahraga', 'kuliner', 'film', 'musik', 'fiksi', 'kesehatan', 'entertainment', 'game']));
        }`;

const newCompatEnd = `${oldCompatEnd}

        // 9. Her compatibility
        if ($targetCat === 'HER') {
            return ($c === 'HER' || in_array(strtolower($sc), ['kecantikan', 'fashion', 'karier wanita', 'kesehatan wanita', 'inspirasi perempuan']));
        }

        // 10. Mom & Baby compatibility
        if ($targetCat === 'MOM & BABY' || $targetCat === 'MOM-BABY') {
            return ($c === 'MOM & BABY' || $c === 'MOM-BABY' || in_array(strtolower($sc), ['kehamilan', 'parenting', 'tumbuh kembang', 'gizi anak', 'kesehatan ibu & anak']));
        }`;

if (!idxContent.includes(oldCompatEnd)) {
  console.error('oldCompatEnd NOT found in public/index.php!');
  process.exit(1);
}
idxContent = idxContent.replace(oldCompatEnd, newCompatEnd);

fs.writeFileSync('public/index.php', idxContent, 'utf8');
console.log('Updated public/index.php with Her and Mom & Baby');

// 2. Update public/sitemap.php if it has a category list
let smContent = fs.readFileSync('public/sitemap.php', 'utf8');
if (smContent.includes("'lifestyle'") && !smContent.includes("'her'")) {
  smContent = smContent.replace("'lifestyle'", "'lifestyle', 'her', 'mom-baby'");
  fs.writeFileSync('public/sitemap.php', smContent, 'utf8');
  console.log('Updated public/sitemap.php with her and mom-baby');
} else {
  console.log('public/sitemap.php skipped or already has her');
}
