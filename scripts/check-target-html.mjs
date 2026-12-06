import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Target HTML in Gent Compose:
// Find label with title="Tambah Foto (Bisa pilih banyak, maks 60KB/foto)" or composeFileInput
const oldToolbarFoto = `<label class="cursor-pointer hover:text-zinc-700 dark:hover:text-zinc-300 transition" title="Tambah Foto (Bisa pilih banyak, maks 60KB/foto)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <input type="file" id="composeFileInput" accept="image/*" multiple class="hidden" onchange="handleMultiGentImageSelect(this)">
                      </label>`;

console.log('Includes oldToolbarFoto?', content.includes(oldToolbarFoto));
