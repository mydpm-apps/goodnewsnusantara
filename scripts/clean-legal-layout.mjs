import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const oldBox = `              <!-- KETENTUAN GENTSPAY, SALDO, KEAMANAN AKUN & FITUR TERBARU -->
              <div class="p-5 sm:p-6 rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 space-y-4 shadow-xs">
                <div class="flex items-center gap-2 border-b border-zinc-100 dark:border-zinc-800 pb-3">
                  <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">gentsPay &amp; Keamanan</span>
                  <h3 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">Ketentuan Saldo gentsPay, Transaksi &amp; Keamanan Akun</h3>
                </div>
                <div class="space-y-3 text-xs sm:text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <p><strong>1. Tanggung Jawab Top-Up Saldo:</strong> Kami bertanggung jawab penuh atas proses <strong>top-up saldo gentsPay</strong> apabila pengguna menyertakan <strong>bukti transaksi yang sah dan dapat diverifikasi</strong> oleh sistem maupun tim verifikasi kami.</p>
                  <p><strong>2. Batasan Tanggung Jawab Sengketa:</strong> Kami <strong>tidak bertanggung jawab</strong> atas segala bentuk sengketa, klaim kehilangan saldo, atau selisih transaksi yang <strong>tidak disertai bukti yang sah, dapat dipertanggungjawabkan, dan dapat diverifikasi</strong>.</p>
                  <p><strong>3. Keamanan Akun:</strong> Pengguna wajib menjaga kerahasiaan kata sandi, akses perangkat, serta informasi verifikasi akun. Segala aktivitas yang terjadi melalui akun terverifikasi menjadi tanggung jawab pemilik akun.</p>
                  <p><strong>4. Perlindungan Data &amp; Fitur Khusus (UU PDP No. 27/2022):</strong> Data profil (termasuk jenis kelamin untuk akses kanal khusus perempuan <em>Her</em>), lokasi opsional (<em>sharelok</em>), serta unggahan media (foto/video) diproses sesuai ketentuan UU Pelindungan Data Pribadi dan hanya digunakan untuk keperluan layanan platform.</p>
                </div>
              </div>`;

const cleanEditorial = `              <!-- KETENTUAN GENTSPAY, SALDO, KEAMANAN AKUN & FITUR TERBARU -->
              <div class="space-y-3 pt-4 border-t border-zinc-200 dark:border-zinc-800">
                <h3 class="text-base sm:text-lg font-black text-zinc-900 dark:text-zinc-100">Ketentuan Saldo gentsPay, Transaksi &amp; Keamanan Akun</h3>
                <div class="space-y-2.5 text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed">
                  <p><strong>1. Tanggung Jawab Top-Up Saldo:</strong> Kami bertanggung jawab penuh atas proses <strong>top-up saldo gentsPay</strong> apabila pengguna menyertakan <strong>bukti transaksi yang sah dan dapat diverifikasi</strong> oleh sistem maupun tim verifikasi kami.</p>
                  <p><strong>2. Batasan Tanggung Jawab Sengketa:</strong> Kami <strong>tidak bertanggung jawab</strong> atas segala bentuk sengketa, klaim kehilangan saldo, atau selisih transaksi yang <strong>tidak disertai bukti yang sah, dapat dipertanggungjawabkan, dan dapat diverifikasi</strong>.</p>
                  <p><strong>3. Keamanan Akun:</strong> Pengguna wajib menjaga kerahasiaan kata sandi, akses perangkat, serta informasi verifikasi akun. Segala aktivitas yang terjadi melalui akun terverifikasi menjadi tanggung jawab pemilik akun.</p>
                  <p><strong>4. Perlindungan Data &amp; Fitur Khusus (UU PDP No. 27/2022):</strong> Data profil (termasuk jenis kelamin untuk akses kanal khusus perempuan <em>Her</em>), lokasi opsional (<em>sharelok</em>), serta unggahan media (foto/video) diproses sesuai ketentuan UU Pelindungan Data Pribadi dan hanya digunakan untuk keperluan layanan platform.</p>
                </div>
              </div>`;

if (!c.includes(oldBox)) {
  console.error('oldBox NOT found!');
  process.exit(1);
}
c = c.replace(oldBox, cleanEditorial);
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Cleaned up gentsPay section to editorial layout (no extra card box).');
