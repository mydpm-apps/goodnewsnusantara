import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const oldFeatureTerms = `              <!-- Ketentuan Layanan Per Fitur -->
              <div class="space-y-4 pt-2 pb-4 border-b border-zinc-200 dark:border-zinc-800">
                <h3 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">Ketentuan Layanan Per Fitur</h3>
                <div class="space-y-3 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <p><strong>1. Portal Berita (/news), Her &amp; Mom &amp; Baby:</strong> Seluruh artikel wajib mematuhi Kode Etik Jurnalistik dan UU Pers. Khusus kanal <strong>Her</strong> (khusus perempuan), akses konten dikunci dari publik dan hanya dibuka tanpa sensor bagi akun dengan data profil jenis kelamin <em>Perempuan</em>.</p>
                  <p><strong>2. Gents (Social-News Feed), Circle &amp; Pesan (DM):</strong> Pengguna bebas berbagi opini, foto (maksimal 100 KB setelah kompresi otomatis), video (maksimal 1 menit / 5 MB), dan lokasi (<em>sharelok</em>). Dilarang menyebarkan ujaran kebencian, hoaks, pornografi, maupun spam.</p>
                  <p><strong>3. Loker &amp; Gentsight (KOL &amp; Referral):</strong> Informasi lowongan kerja dan kampanye KOL wajib akurat dan bukan penipuan. Komisi atau imbalan referral tunduk pada verifikasi sistem.</p>
                  <p><strong>4. gentsPay (Saldo, Top-Up &amp; Sengketa):</strong> Kami bertanggung jawab penuh atas proses <strong>top-up saldo gentsPay</strong> apabila pengguna menyertakan <strong>bukti transaksi yang sah dan dapat diverifikasi</strong>. Kami <strong>tidak bertanggung jawab</strong> atas segala bentuk sengketa atau klaim yang <strong>tidak disertai bukti yang sah, dapat dipertanggungjawabkan, dan dapat diverifikasi</strong>.</p>
                </div>
              </div>`;

const newDetailedFeatureTerms = `              <!-- Ketentuan Layanan Per Fitur -->
              <div class="space-y-5 pt-2 pb-5 border-b border-zinc-200 dark:border-zinc-800">
                <h3 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">Ketentuan Layanan Per Fitur</h3>

                <div class="space-y-2 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <h4 class="font-bold text-zinc-900 dark:text-zinc-100">1. Portal Berita (/news), Kanal Her &amp; Mom &amp; Baby</h4>
                  <ul class="list-disc pl-5 space-y-1">
                    <li><strong>Standar Jurnalistik:</strong> Seluruh artikel wajib mematuhi Kode Etik Jurnalistik, UU No. 40 Tahun 1999 tentang Pers, serta bebas dari plagiarisme, fitnah, dan disinformasi.</li>
                    <li><strong>Kanal Khusus Her:</strong> Konten pada kategori <em>Her</em> ditujukan khusus untuk perempuan. Secara sistem, halaman dan artikel <em>Her</em> <strong>disensor dan dikunci dari akses umum</strong>, dan hanya dapat diakses tanpa sensor oleh akun dengan data profil jenis kelamin <strong>Perempuan</strong>.</li>
                    <li><strong>Larangan Manipulasi Profil:</strong> Pengguna dilarang memalsukan data jenis kelamin pada profil untuk melewati pembatasan akses kanal <em>Her</em>.</li>
                  </ul>
                </div>

                <div class="space-y-2 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <h4 class="font-bold text-zinc-900 dark:text-zinc-100">2. Gents (Social-News Feed), Circle &amp; Pesan (Direct Message)</h4>
                  <ul class="list-disc pl-5 space-y-1">
                    <li><strong>Unggahan &amp; Batas Media:</strong> Pengguna bertanggung jawab penuh atas teks, tautan, foto (otomatis dikompres maksimal <strong>100 KB</strong>), video (maksimal durasi <strong>1 menit</strong> dan ukuran <strong>5 MB</strong>), serta lokasi (<em>sharelok</em>) yang dibagikan.</li>
                    <li><strong>Konten Terlarang:</strong> Dilarang mengunggah konten yang mengandung SARA, ujaran kebencian, pornografi, perjudian daring, penipuan, perundungan, atau pelanggaran hak cipta.</li>
                    <li><strong>Circle (Komunitas):</strong> Pengelola (<em>admin/moderator</em>) Circle berhak menyetujui, menolak, atau menghapus postingan serta mengeluarkan anggota yang melanggar aturan komunitas.</li>
                    <li><strong>Pesan Langsung (DM):</strong> Fitur DM hanya untuk komunikasi wajar. Spam, pelecehan, atau penipuan melalui DM akan mengakibatkan pemblokiran akun permanen.</li>
                  </ul>
                </div>

                <div class="space-y-2 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <h4 class="font-bold text-zinc-900 dark:text-zinc-100">3. Gentsight (KOL Management &amp; Program Referral)</h4>
                  <ul class="list-disc pl-5 space-y-1">
                    <li><strong>Kampanye &amp; Metrik:</strong> Kreator/KOL wajib menyajikan data <em>insight</em> dan performa secara jujur tanpa menggunakan bot, <em>fake engagement</em>, atau manipulasi trafik.</li>
                    <li><strong>Komisi &amp; Referral:</strong> Perhitungan imbalan atau komisi referral hanya dianggap sah apabila tercatat dan terverifikasi oleh sistem. Platform berhak membatalkan komisi apabila ditemukan indikasi kecurangan.</li>
                  </ul>
                </div>

                <div class="space-y-2 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <h4 class="font-bold text-zinc-900 dark:text-zinc-100">4. gentsPay (Saldo Akun, Top-Up, Gift/Apresiasi &amp; Sengketa)</h4>
                  <ul class="list-disc pl-5 space-y-1">
                    <li><strong>Tanggung Jawab Top-Up Saldo:</strong> Kami bertanggung jawab penuh atas proses <strong>top-up saldo gentsPay</strong> apabila pengguna menyertakan <strong>bukti transaksi yang sah dan dapat diverifikasi</strong> oleh sistem maupun tim verifikasi kami.</li>
                    <li><strong>Batasan Tanggung Jawab Sengketa:</strong> Kami <strong>tidak bertanggung jawab</strong> atas segala bentuk sengketa, klaim kehilangan saldo, salah transfer antar-pengguna, atau selisih transaksi yang <strong>tidak disertai bukti yang sah, dapat dipertanggungjawabkan, dan dapat diverifikasi</strong>.</li>
                    <li><strong>Gift / Apresiasi &amp; Pencairan:</strong> Pemberian <em>gift</em> bersifat sukarela dan tidak dapat dibatalkan setelah diproses. Pencairan saldo hanya dilakukan ke rekening tujuan yang valid atas nama pemilik akun.</li>
                    <li><strong>Keamanan Akun:</strong> Pengguna wajib menjaga kerahasiaan kata sandi, kode OTP, dan perangkat. Segala transaksi melalui akun yang berhasil login dianggap sah dilakukan oleh pemilik akun.</li>
                  </ul>
                </div>
              </div>`;

if (!c.includes(oldFeatureTerms)) {
  console.error('oldFeatureTerms NOT found!');
  process.exit(1);
}
c = c.replace(oldFeatureTerms, newDetailedFeatureTerms);
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Successfully updated detailed Ketentuan Layanan Per Fitur (without Loker).');
