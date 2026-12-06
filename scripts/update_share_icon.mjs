import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

const oldPath = 'M4 12v6a2 2 0 002 2h12a2 2 0 002-2v-6M10 8l4-4m0 0l4 4m-4-4v12';
const oldSvg = '<svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">\n                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 12v6a2 2 0 002 2h12a2 2 0 002-2v-6M10 8l4-4m0 0l4 4m-4-4v12"/>\n                          </svg>';
const oldSvg2 = '<svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">\n                <path stroke-linecap="round" stroke-linejoin="round" d="M4 12v6a2 2 0 002 2h12a2 2 0 002-2v-6M10 8l4-4m0 0l4 4m-4-4v12"/>\n              </svg>';

const newSvg = '<svg class="w-[18px] h-[18px]" fill="currentColor" viewBox="0 0 24 24"><path d="M19 12v7H5V5h7V3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-7h-2zm-6-9v3.17C7.38 6.84 4.05 11.23 3.12 16c2.47-3.4 5.92-5.11 9.88-5.11V14l6-5.5L13 3z"/></svg>';

let count = 0;
if (code.includes(oldSvg)) {
  code = code.replaceAll(oldSvg, newSvg);
  count++;
}
if (code.includes(oldSvg2)) {
  code = code.replaceAll(oldSvg2, newSvg);
  count++;
}
// Also replace modal share header icon
const oldModalSvg = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 12v6a2 2 0 002 2h12a2 2 0 002-2v-6M10 8l4-4m0 0l4 4m-4-4v12"/></svg>';
if (code.includes(oldModalSvg)) {
  code = code.replaceAll(oldModalSvg, '<svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M19 12v7H5V5h7V3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-7h-2zm-6-9v3.17C7.38 6.84 4.05 11.23 3.12 16c2.47-3.4 5.92-5.11 9.88-5.11V14l6-5.5L13 3z"/></svg>');
  count++;
}

fs.writeFileSync('public/index.php', code);
console.log('Replaced share icon blocks:', count);
