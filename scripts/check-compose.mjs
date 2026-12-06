import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Find all video inputs or references to handleComposeVideoSelect
let pos = 0;
while ((pos = content.indexOf('handleComposeVideoSelect', pos)) !== -1) {
  console.log('handleComposeVideoSelect at:', pos, content.slice(Math.max(0, pos - 100), pos + 300));
  pos += 20;
}

let pos2 = 0;
while ((pos2 = content.indexOf('syncComposeMediaList', pos2)) !== -1) {
  console.log('syncComposeMediaList at:', pos2, content.slice(Math.max(0, pos2 - 50), pos2 + 400));
  pos2 += 20;
}
