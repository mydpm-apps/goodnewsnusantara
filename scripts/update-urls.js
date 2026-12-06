import fs from 'fs';
let code = fs.readFileSync('public/index.php', 'utf8');

// Replace /<?= slugify($X['title']) ?> with <?= getArticleUrl($X) ?>
const map = [
  { from: `href="/<?= slugify($bItem['title']) ?>"`, to: `href="<?= getArticleUrl($bItem) ?>"` },
  { from: `href="/<?= slugify($article['title']) ?>/render"`, to: `href="<?= getArticleUrl($article) ?>/render"` },
  { from: `href="/<?= slugify($sArt['title']) ?>"`, to: `href="<?= getArticleUrl($sArt) ?>"` },
  { from: `href="/<?= slugify($prevArticle['title']) ?>"`, to: `href="<?= getArticleUrl($prevArticle) ?>"` },
  { from: `href="/<?= slugify($nextArticle['title']) ?>"`, to: `href="<?= getArticleUrl($nextArticle) ?>"` },
  { from: `href="/<?= slugify($trend['title']) ?>"`, to: `href="<?= getArticleUrl($trend) ?>"` },
  { from: `href="/<?= slugify($topItem['title']) ?>"`, to: `href="<?= getArticleUrl($topItem) ?>"` },
  { from: `href="/<?= slugify($rItem['title']) ?>"`, to: `href="<?= getArticleUrl($rItem) ?>"` },
  { from: `href="/<?= slugify($seriesArticlesList[0]['title']) ?>"`, to: `href="<?= getArticleUrl($seriesArticlesList[0]) ?>"` },
  { from: `href="/<?= slugify($ep['title']) ?>"`, to: `href="<?= getArticleUrl($ep) ?>"` },
  { from: `href="/<?= slugify($selectedRenderArticle['title']) ?>"`, to: `href="<?= getArticleUrl($selectedRenderArticle) ?>"` },
  { from: `href="/<?= slugify($featuredArticle['title']) ?>"`, to: `href="<?= getArticleUrl($featuredArticle) ?>"` },
  { from: `href="/<?= slugify($subArt['title']) ?>"`, to: `href="<?= getArticleUrl($subArt) ?>"` },
  { from: `href="/<?= slugify($item['title']) ?>"`, to: `href="<?= getArticleUrl($item) ?>"` },
  { from: `href="/<?= slugify($art['title']) ?>"`, to: `href="<?= getArticleUrl($art) ?>"` },
  { from: `href="/<?= slugify($ek['title']) ?>"`, to: `href="<?= getArticleUrl($ek) ?>"` },
  { from: `href="/<?= slugify($sp['title']) ?>"`, to: `href="<?= getArticleUrl($sp) ?>"` },
  { from: `href="/<?= slugify($topSejarah['title']) ?>"`, to: `href="<?= getArticleUrl($topSejarah) ?>"` },
  { from: `href="/<?= slugify($topSaintek['title']) ?>"`, to: `href="<?= getArticleUrl($topSaintek) ?>"` },
  { from: `href="/<?= slugify($topLifestyle['title']) ?>"`, to: `href="<?= getArticleUrl($topLifestyle) ?>"` },
  { from: `href="/<?= slugify($art['title']) ?>/render"`, to: `href="<?= getArticleUrl($art) ?>/render"` }
];

let replaced = 0;
map.forEach(item => {
  if (code.includes(item.from)) {
    code = code.split(item.from).join(item.to);
    replaced++;
  }
});

// Update $artUrl in author profile tab
code = code.replace(`$artUrl = '/' . slugify($artItem['title']);`, `$artUrl = getArticleUrl($artItem);`);

// Update author tabs
code = code.replace(/href="\/u\/\<\?=\s*urlencode\(\$authorData\['username'\] \?: slugify\(\$authorData\['name'\]\)\)\s*\?>/g, `href="/penulis/<?= urlencode($authorData['username'] ?: slugify($authorData['name'])) ?>"`);

// Update targetUrl redirects in like & comment
code = code.replace(`$targetUrl = $artRow ? '/' . slugify($artRow['title']) : '?article=' . urlencode($articleId);`, `$targetUrl = $artRow ? getArticleUrl($artRow) : '?article=' . urlencode($articleId);`);
code = code.replace(`$targetUrl = $artRow ? '/' . slugify($artRow['title']) : '?article=' . urlencode($articleId);`, `$targetUrl = $artRow ? getArticleUrl($artRow) : '?article=' . urlencode($articleId);`);

// Update canonical / pageUrl
code = code.replace(`$pageUrl = $baseUrl . "/" . slugify($article['title']);`, `$pageUrl = $baseUrl . getArticleUrl($article);`);

fs.writeFileSync('public/index.php', code, 'utf8');
console.log('Successfully updated article URLs across index.php! Patterns replaced:', replaced);
