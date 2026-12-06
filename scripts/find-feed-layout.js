import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const lines = content.split('\n');
lines.forEach((l, i) => {
  if (i > 3300 && i < 3960) {
    if (l.includes('<main') || l.includes('max-w-') || l.includes('Quick Composer') || l.includes('space-y-') || l.includes('gent-card') || l.includes('pt-') || l.includes('py-')) {
      console.log(i + 1, l.trim().substring(0, 100));
    }
  }
});
