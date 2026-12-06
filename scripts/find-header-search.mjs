import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Find search icon in the top header
// In the user's screenshot, top header has: "gents", "News", "Gents", "Loker", "Gentsight", then Search icon, Message icon, Avatar
let idx = 0;
while ((idx = content.indexOf('Gentsight', idx)) !== -1) {
  console.log('Gentsight at:', idx);
  console.log(content.slice(Math.max(0, idx - 200), idx + 600));
  idx += 9;
}
