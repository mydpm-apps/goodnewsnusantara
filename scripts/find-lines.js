import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const lines = content.split('\n');
lines.forEach((l, i) => {
  if (l.includes('<header') || l.includes('bottom-nav') || l.includes('FAB') || l.includes('navbar')) {
    console.log(i + 1, l.trim().substring(0, 80));
  }
});
