import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const oldBtnStart = `<a href="<?= htmlspecialchars($gentsCsUrl) ?>"`;
const sIdx = c.indexOf(oldBtnStart);
if (sIdx === -1) {
  console.error('oldBtnStart NOT found!');
  process.exit(1);
}
const eIdx = c.indexOf('</a>', sIdx);
if (eIdx === -1) {
  console.error('</a> NOT found!');
  process.exit(1);
}

const newCircleBtn = `<a href="<?= htmlspecialchars($gentsCsUrl) ?>"
       class="fixed bottom-20 md:bottom-6 right-4 sm:right-6 z-40 w-14 h-14 rounded-full bg-[#CC0000] hover:bg-[#b00000] text-white flex items-center justify-center shadow-xl transition-all hover:scale-105 active:scale-95"
       title="gents CS - Aduan Layanan gentsPay" aria-label="gents CS">
      <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24">
        <!-- Headphone / Headset arc -->
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 13v-1a8 8 0 0116 0v1"/>
        <rect x="2.5" y="12.5" width="3" height="5" rx="1.5" fill="currentColor" stroke="none"/>
        <rect x="18.5" y="12.5" width="3" height="5" rx="1.5" fill="currentColor" stroke="none"/>
        <!-- Paper plane inside -->
        <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 14.5l7.5-3.5-3.5 7.5-1.2-2.8-2.8-1.2z"/>
      </svg>
    </a>`;

c = c.slice(0, sIdx) + newCircleBtn + c.slice(eIdx + 4);
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Updated gents CS button to circular red icon-only (headphone + paper plane).');
