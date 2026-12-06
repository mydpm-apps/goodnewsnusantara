import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const blockStart = '<!-- KETENTUAN GENTSPAY, SALDO, KEAMANAN AKUN & FITUR TERBARU -->';
const sIdx = c.indexOf(blockStart);
if (sIdx !== -1) {
  const afterBlock = c.indexOf('</div>\n              </div>', sIdx);
  if (afterBlock !== -1) {
    c = c.slice(0, sIdx) + c.slice(afterBlock + '</div>\n              </div>'.length);
    console.log('Removed gentsPay terms block from ?page=privasi.');
  }
}

fs.writeFileSync('public/index.php', c, 'utf8');
