import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// 1. Remove outdated Bursa Loker & Loker Nusantara in ?page=aturan
c = c.replaceAll(
  'Program Kemitraan Kreator (Gentsight) &amp; Bursa Loker',
  'Program Kemitraan Kreator (Gentsight)'
);
c = c.replaceAll(
  'serta kanal informasi karir Loker Nusantara.',
  'secara transparan dan terverifikasi.'
);

// 2. Replace "Gents & Good News Nusantara" / "Gents dan Good News Nusantara (GNN)" in ?page=aturan with clean single-brand "gents"
c = c.replaceAll('Ekosistem Gents &amp; GNN', 'Platform gents');
c = c.replaceAll('Selamat Datang di Gents &amp; Good News Nusantara!', 'Selamat Datang di gents!');
c = c.replaceAll('Gents dan Good News Nusantara (GNN)', 'gents');
c = c.replaceAll('Layanan Gents &amp; Good News Nusantara', 'Layanan gents');
c = c.replaceAll('Hal yang DILARANG Dilakukan di Gents &amp; GNN', 'Hal yang DILARANG Dilakukan di gents');
c = c.replaceAll('Good News Nusantara dan Gents', 'gents');
c = c.replaceAll('ekosistem Good News Nusantara dan Gents', 'platform gents');

// 3. Add explicit Exclusive Content clause in Section 5 (Hak Atas Konten & Lisensi Penggunaan)
const oldSec5Title = '5</span>Hak Atas Konten &amp; Lisensi Penggunaan';
const oldSec5Marker = 'Hak kepemilikan cipta atas konten Anda';
const exclusiveClause = `<div class="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 text-sm text-zinc-800 dark:text-zinc-200 leading-relaxed mb-3">
                  <strong>Ketentuan Konten Eksklusif:</strong> Akses terhadap konten eksklusif di gents (termasuk konten berbayar, kanal khusus <em>Her</em>, maupun konten eksklusif kreator) <strong>hanya memberikan hak menonton atau membaca untuk konsumsi pribadi</strong>. Pengguna <strong>dilarang keras</strong> membagikan, menggandakan, menyebarluaskan, mengunduh, merekam layar, atau mendistribusikan ulang konten eksklusif dalam bentuk apa pun tanpa izin tertulis.
                </div>
                `;

if (c.includes(oldSec5Marker) && !c.includes('Ketentuan Konten Eksklusif:')) {
  c = c.replace(oldSec5Marker, exclusiveClause + oldSec5Marker);
  console.log('Added Ketentuan Konten Eksklusif to Section 5.');
}

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Successfully cleaned up ?page=aturan.');
