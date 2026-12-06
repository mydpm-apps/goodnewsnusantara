import fs from 'fs';
const c = fs.readFileSync('public/index.php', 'utf8');

// 1. Find article detail insight pill
const p1 = c.indexOf('renderAuthorBadgePill');
console.log('=== renderAuthorBadgePill ===');
let idx = 0;
while ((idx = c.indexOf('renderInsightPill', idx)) !== -1) {
  console.log('renderInsightPill at:', idx, c.slice(Math.max(0, idx - 120), idx + 120).replace(/\n/g, ' '));
  idx += 17;
}

// 2. Find article like button (btnLikeArticle or similar)
const pLike = c.indexOf('likeArticle');
console.log('=== likeArticle ===');
if (pLike !== -1) console.log(c.slice(Math.max(0, pLike - 150), pLike + 350));
