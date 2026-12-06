import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const lines = content.split('\n');
// Find ob_end and cache write at end of file
lines.forEach((l, i) => {
  if (l.includes('ob_end') || l.includes('ob_get') || l.includes('pageCacheFile') || l.includes('file_put_contents') || l.includes('purgeGnn')) {
    console.log((i+1) + ': ' + l.trim());
  }
});
