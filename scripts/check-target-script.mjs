import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Target script in Gent compose:
const targetStart = "let composeMediaItems = [];";
const targetEnd = "function clearComposeVideo() {";

const p1 = content.indexOf(targetStart);
const p2 = content.indexOf(targetEnd);

console.log('p1:', p1, 'p2:', p2);
if (p1 !== -1 && p2 !== -1) {
  console.log(content.slice(p1, p2 + 200));
}
