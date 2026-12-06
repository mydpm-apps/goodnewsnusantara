import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Update $pageDesc for !$isGnnOnly right after $faviconHref = ...
const oldFaviconLine = `$faviconHref = !$isGnnOnly ? '/logo_gents/logogents_bw.jpg' : '/icon/iconlogo.jpg';`;
const newFaviconAndDesc = `$faviconHref = !$isGnnOnly ? '/logo_gents/logogents_bw.jpg' : '/icon/iconlogo.jpg';
    if (!$isGnnOnly && strpos($pageDesc, 'Good News Nusantara - Berita Positif Nusantara') === 0) {
        $pageDesc = 'gents. a social-news platform — Platform media sosial dan berita positif Indonesia. Temukan diskusi hangat, kabar baik, loker, dan komunitas lokal terpercaya.';
    }`;

if (!content.includes(oldFaviconLine)) {
  console.error('oldFaviconLine NOT found!');
  process.exit(1);
}
content = content.replace(oldFaviconLine, newFaviconAndDesc);

// 2. Update <meta name="author" ...>
const oldMetaAuthor = `<meta name="author" content="Redaksi Good News Nusantara" />`;
const newMetaAuthor = `<meta name="author" content="<?= htmlspecialchars(!$isGnnOnly ? 'Redaksi gents' : 'Redaksi Good News Nusantara', ENT_QUOTES, 'UTF-8') ?>" />`;

if (!content.includes(oldMetaAuthor)) {
  console.error('oldMetaAuthor NOT found!');
  process.exit(1);
}
content = content.replace(oldMetaAuthor, newMetaAuthor);

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Successfully updated SEO metadata in public/index.php!');
