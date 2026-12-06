import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// 1. Replace the gradient/border-l-4 callout boxes in legal pages with clean editorial header blocks
c = c.replaceAll(
  'p-5 sm:p-6 rounded-2xl bg-gradient-to-r from-red-50 to-orange-50 dark:from-zinc-800/80 dark:to-zinc-800/50 border-l-4 border-red-600 text-zinc-800 dark:text-zinc-200 text-sm leading-relaxed space-y-3',
  'pb-5 border-b border-zinc-200 dark:border-zinc-800 text-zinc-800 dark:text-zinc-200 text-sm leading-relaxed space-y-3'
);
c = c.replaceAll(
  'p-5 sm:p-6 rounded-2xl bg-zinc-50 dark:bg-zinc-800/60 border-l-4 border-red-600 text-zinc-700 dark:text-zinc-300 text-sm leading-relaxed space-y-3',
  'pb-5 border-b border-zinc-200 dark:border-zinc-800 text-zinc-700 dark:text-zinc-300 text-sm leading-relaxed space-y-3'
);

// 2. Add detailed per-feature terms inside ?page=aturan right after its intro block if not already present
const aturanMarker = 'Selamat Datang di Gents &amp; Good News Nusantara!';
const aturanMarkerRaw = 'Selamat Datang di Gents & Good News Nusantara!';
const mIdx = c.indexOf(aturanMarker) !== -1 ? c.indexOf(aturanMarker) : c.indexOf(aturanMarkerRaw);

if (mIdx !== -1 && !c.includes('Ketentuan Layanan Per Fitur')) {
  const afterIntro = c.indexOf('</div>\n', mIdx + 200);
  if (afterIntro !== -1) {
    const featureTermsHtml = `
              <!-- Ketentuan Layanan Per Fitur -->
              <div class="space-y-4 pt-2 pb-4 border-b border-zinc-200 dark:border-zinc-800">
                <h3 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">Ketentuan Layanan Per Fitur</h3>
                <div class="space-y-3 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <p><strong>1. Portal Berita (/news), Her &amp; Mom &amp; Baby:</strong> Seluruh artikel wajib mematuhi Kode Etik Jurnalistik dan UU Pers. Khusus kanal <strong>Her</strong> (khusus perempuan), akses konten dikunci dari publik dan hanya dibuka tanpa sensor bagi akun dengan data profil jenis kelamin <em>Perempuan</em>.</p>
                  <p><strong>2. Gents (Social-News Feed), Circle &amp; Pesan (DM):</strong> Pengguna bebas berbagi opini, foto (maksimal 100 KB setelah kompresi otomatis), video (maksimal 1 menit / 5 MB), dan lokasi (<em>sharelok</em>). Dilarang menyebarkan ujaran kebencian, hoaks, pornografi, maupun spam.</p>
                  <p><strong>3. Loker &amp; Gentsight (KOL &amp; Referral):</strong> Informasi lowongan kerja dan kampanye KOL wajib akurat dan bukan penipuan. Komisi atau imbalan referral tunduk pada verifikasi sistem.</p>
                  <p><strong>4. gentsPay (Saldo, Top-Up &amp; Sengketa):</strong> Kami bertanggung jawab penuh atas proses <strong>top-up saldo gentsPay</strong> apabila pengguna menyertakan <strong>bukti transaksi yang sah dan dapat diverifikasi</strong>. Kami <strong>tidak bertanggung jawab</strong> atas segala bentuk sengketa atau klaim yang <strong>tidak disertai bukti yang sah, dapat dipertanggungjawabkan, dan dapat diverifikasi</strong>.</p>
                </div>
              </div>
`;
    c = c.slice(0, afterIntro + 7) + featureTermsHtml + c.slice(afterIntro + 7);
    console.log('Added Ketentuan Layanan Per Fitur to ?page=aturan');
  }
}

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Successfully redesigned legal pages without border-l-4 boxes.');
