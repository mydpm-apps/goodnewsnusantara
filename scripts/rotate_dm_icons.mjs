import fs from 'fs';
const lines = fs.readFileSync('public/index.php', 'utf8').split('\n');
let count = 0;
for (let i = 0; i < lines.length; i++) {
  if (lines[i].indexOf('M12 19l9 2-9-18-9 18 9-2zm0 0v-8') !== -1) {
    if (lines[i].indexOf('<svg') !== -1 && lines[i].indexOf('rotate-45') === -1) {
      lines[i] = lines[i].replace('<svg class="', '<svg class="rotate-45 ');
      count++;
    } else if (i > 0 && lines[i-1].indexOf('<svg') !== -1 && lines[i-1].indexOf('rotate-45') === -1) {
      lines[i-1] = lines[i-1].replace('<svg class="', '<svg class="rotate-45 ');
      count++;
    }
  }
}
fs.writeFileSync('public/index.php', lines.join('\n'));
console.log('Updated SVG icons with rotate-45:', count);
