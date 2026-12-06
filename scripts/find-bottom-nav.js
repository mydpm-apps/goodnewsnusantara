import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const lines = content.split('\n');
lines.forEach((l, i) => {
  if (l.includes('Gentsight') || l.includes('Message') || l.includes('bottom-0 z-40') || l.includes('md:hidden fixed bottom-0')) {
    console.log(i + 1, l.trim().substring(0, 100));
  }
});
