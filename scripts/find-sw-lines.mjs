import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Find SW lines around 13680-13720
const lines = content.split('\n');
console.log('Total lines:', lines.length);
for (let i = 0; i < lines.length; i++) {
  if (lines[i].includes('serviceWorker.register') || lines[i].includes('sw.js')) {
    console.log(`Line ${i+1}: ${lines[i]}`);
    console.log(lines.slice(Math.max(0, i - 5), Math.min(lines.length, i + 35)).join('\n'));
    break;
  }
}
