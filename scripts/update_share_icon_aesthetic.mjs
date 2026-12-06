import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

const oldSvg = '<svg class="w-[18px] h-[18px]" fill="currentColor" viewBox="0 0 24 24"><path d="M19 12v7H5V5h7V3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-7h-2zm-6-9v3.17C7.38 6.84 4.05 11.23 3.12 16c2.47-3.4 5.92-5.11 9.88-5.11V14l6-5.5L13 3z"/></svg>';
const oldModalSvg = '<svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M19 12v7H5V5h7V3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2v-7h-2zm-6-9v3.17C7.38 6.84 4.05 11.23 3.12 16c2.47-3.4 5.92-5.11 9.88-5.11V14l6-5.5L13 3z"/></svg>';

// Desain estetik: rounded box outline (stroke-width="1.8", stroke-linecap="round", stroke-linejoin="round") + panah lengkung halus ke kanan atas
const newSvg = '<svg class="w-[19px] h-[19px]" viewBox="0 0 24 24" fill="none"><path d="M19 14v3.5a2.5 2.5 0 0 1-2.5 2.5h-10A2.5 2.5 0 0 1 4 17.5v-10A2.5 2.5 0 0 1 6.5 5H10" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M15 4l5 4.5-5 4.5v-2.6c-3.8 0-6.8 1.5-8.5 4.6.6-4.2 3.2-7.8 8.5-8.4V4z" fill="currentColor"/></svg>';
const newModalSvg = '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none"><path d="M19 14v3.5a2.5 2.5 0 0 1-2.5 2.5h-10A2.5 2.5 0 0 1 4 17.5v-10A2.5 2.5 0 0 1 6.5 5H10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M15 4l5 4.5-5 4.5v-2.6c-3.8 0-6.8 1.5-8.5 4.6.6-4.2 3.2-7.8 8.5-8.4V4z" fill="currentColor"/></svg>';

let count = 0;
if (code.includes(oldSvg)) {
  code = code.replaceAll(oldSvg, newSvg);
  count++;
}
if (code.includes(oldModalSvg)) {
  code = code.replaceAll(oldModalSvg, newModalSvg);
  count++;
}

fs.writeFileSync('public/index.php', code);
console.log('Updated aesthetic share icon blocks:', count);
