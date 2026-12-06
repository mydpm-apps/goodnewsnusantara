import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// 1. Update sidebar links for Susunan Redaksi and Kontak Kami to point to ?page=tentang#redaksi and ?page=tentang#kontak
c = c.replace(
  'href="/?page=redaksi"',
  'href="/?page=tentang#redaksi"'
);
c = c.replace(
  'href="/?page=kontak"',
  'href="/?page=tentang#kontak"'
);

// 2. Add #redaksi and #kontak sections at the end of ?page=tentang (right before <?php elseif ($pageParam === 'redaksi'): ?>)
const redaksiMarker = `<?php elseif ($pageParam === 'redaksi'): ?>`;
if (c.includes(redaksiMarker) && !c.includes('id="redaksi"')) {
  const redaksiKontakHtml = `
              <!-- Susunan Redaksi (#redaksi) -->
              <div id="redaksi" class="space-y-3 pt-5 border-t border-zinc-200 dark:border-zinc-800 scroll-mt-24">
                <h2 class="text-lg sm:text-xl font-black text-zinc-900 dark:text-zinc-100">Susunan Redaksi</h2>
                <div class="space-y-2 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <p><strong>Pemimpin Umum / Penanggung Jawab:</strong> Fadhil Al Anshor</p>
                  <p><strong>Pemimpin Redaksi:</strong> Dewan Redaksi gents &amp; Good News Nusantara</p>
                  <p><strong>Kurasi &amp; Verifikasi Berita:</strong> Tim Redaksi Independen &amp; Jurnalis Warga</p>
                </div>
              </div>

              <!-- Kontak Kami (#kontak) -->
              <div id="kontak" class="space-y-3 pt-5 border-t border-zinc-200 dark:border-zinc-800 scroll-mt-24">
                <h2 class="text-lg sm:text-xl font-black text-zinc-900 dark:text-zinc-100">Kontak Kami</h2>
                <div class="space-y-1.5 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <p><strong>Email Redaksi &amp; Layanan:</strong> <a href="mailto:halo@gents.my.id" class="text-[#CC0000] underline">halo@gents.my.id</a></p>
                  <p><strong>Situs Resmi:</strong> <a href="https://gents.my.id" class="text-[#CC0000] underline">https://gents.my.id</a> &amp; <a href="https://goodnewsnusantara.my.id" class="text-[#CC0000] underline">https://goodnewsnusantara.my.id</a></p>
                </div>
              </div>
`;
  // Insert right before the closing </div> of ?page=tentang
  const beforeRedaksi = c.lastIndexOf('</div>', c.indexOf(redaksiMarker));
  if (beforeRedaksi !== -1) {
    c = c.slice(0, beforeRedaksi) + redaksiKontakHtml + c.slice(beforeRedaksi);
    console.log('Merged #redaksi and #kontak into ?page=tentang.');
  }
}

fs.writeFileSync('public/index.php', c, 'utf8');
