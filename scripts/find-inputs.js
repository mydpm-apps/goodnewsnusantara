const fs = require('fs');
const content = fs.readFileSync('public/index.php', 'utf8');

let pos = 0;
while ((pos = content.indexOf('type="file"', pos)) !== -1) {
  console.log('File input at:', pos, content.slice(Math.max(0, pos - 50), pos + 130).replace(/\n/g, ' '));
  pos += 11;
}
