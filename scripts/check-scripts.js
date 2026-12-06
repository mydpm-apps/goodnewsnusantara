import fs from 'fs';
let code = fs.readFileSync('public/index.php', 'utf8');

let pos = code.indexOf('// Global Delegated Click & Swipe Touch Listener for .gnn-article-slider');
console.log(code.slice(pos, pos + 1800));
