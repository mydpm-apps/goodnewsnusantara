import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Di renderProfileFeedCard
const targetShareCard = `<!-- Share Button -->
            <button type="button" onclick="navigator.clipboard.writeText(window.location.origin + '/feeds'); alert('Tautan disalin!');" class="flex items-center gap-1.5 hover:text-blue-500 cursor-pointer transition" title="Salin Tautan">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
            </button>`;

const replacementShareCard = `<!-- Share Button -->
            <button type="button" onclick="navigator.clipboard.writeText(window.location.origin + '/feeds'); alert('Tautan disalin!');" class="flex items-center gap-1.5 hover:text-blue-500 cursor-pointer transition" title="Salin Tautan">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
            </button>

            <!-- Report Button -->
            <button type="button" onclick="openReportModal('post', '<?= htmlspecialchars($fId) ?>', '<?= htmlspecialchars(addslashes(mb_substr($fContent, 0, 40))) ?>', window.location.origin + '/feeds')" class="flex items-center gap-1.5 hover:text-rose-500 cursor-pointer transition text-zinc-400 hover:text-rose-600" title="Laporkan Postingan">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9"/></svg>
            </button>`;

if (content.includes(targetShareCard)) {
  content = content.replace(targetShareCard, replacementShareCard);
  console.log('Added Report button to renderProfileFeedCard!');
}

fs.writeFileSync('public/index.php', content, 'utf8');
