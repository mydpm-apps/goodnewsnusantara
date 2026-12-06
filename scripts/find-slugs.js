import fs from 'fs';
let code = fs.readFileSync('public/index.php', 'utf8');

let lines = code.split('\n');
lines.forEach((line, i) => {
  if (line.includes('slugify(')) {
    console.log(`${i+1}: ${line.trim()}`);
  }
});
