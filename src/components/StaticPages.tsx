import React from 'react';
import { ShieldCheck, Mail, Phone, Globe, FileText, ArrowLeft, CheckCircle2, MessageSquare, Lock, BookOpen, Users, AlertCircle } from 'lucide-react';

export type StaticPageType = 'about' | 'contact' | 'terms' | 'privacy' | 'guidelines-media' | 'guidelines-user';

interface StaticPagesProps {
  pageType: StaticPageType;
  onBackToHome: () => void;
  onNavigateToPage?: (type: StaticPageType) => void;
}

export const StaticPages: React.FC<StaticPagesProps> = ({ pageType, onBackToHome, onNavigateToPage }) => {
  return (
    <div className="min-h-screen bg-zinc-50 dark:bg-zinc-950 text-zinc-900 dark:text-zinc-100 transition-colors">
      {/* Header Banner */}
      <div className="bg-gradient-to-r from-red-700 via-red-800 to-zinc-900 text-white py-12 px-4 sm:px-8 border-b border-red-900 shadow-md">
        <div className="max-w-4xl mx-auto space-y-3">
          <button
            onClick={onBackToHome}
            className="inline-flex items-center gap-2 text-xs font-bold bg-white/10 hover:bg-white/20 text-white px-3 py-1.5 rounded-lg backdrop-blur-xs transition cursor-pointer"
          >
            <ArrowLeft className="w-4 h-4" /> Beranda Utama
          </button>
          
          <div className="flex items-center gap-2 pt-2">
            <span className="bg-red-500 text-white text-[10px] font-black px-2 py-0.5 rounded tracking-wider uppercase">Halaman Resmi GNN</span>
            <span className="text-xs text-zinc-300">Pedoman Dewan Pers & UU Pers No. 40/1999</span>
          </div>

          <h1 className="text-2xl sm:text-4xl font-black leading-tight tracking-tight">
            {pageType === 'about' && 'Tentang Kami (About Us)'}
            {pageType === 'contact' && 'Kerja Sama, Saran & Kritik (Hubungi Kami)'}
            {pageType === 'terms' && 'Aturan Layanan (Terms & Conditions)'}
            {pageType === 'privacy' && 'Kebijakan Privasi (Privacy Policy)'}
            {pageType === 'guidelines-media' && 'Pedoman Pemberitaan Media Siber'}
            {pageType === 'guidelines-user' && 'Panduan Pengguna (User Guidelines)'}
          </h1>

          <p className="text-xs sm:text-sm text-zinc-200 font-medium max-w-2xl leading-relaxed">
            Good News Nusantara (`https://www.goodnewsnusantara.my.id/`) — Portal media siber independen menyajikan jurnalisme positif, konstruktif, dan inspiratif dari seluruh pelosok tanah air.
          </p>
        </div>
      </div>

      {/* Main Content Area */}
      <div className="max-w-4xl mx-auto py-10 px-4 sm:px-8">
        <div className="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm p-6 sm:p-10 space-y-8">

          {/* 1. TENTANG KAMI */}
          {pageType === 'about' && (
            <div className="space-y-6 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <div className="p-4 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-900/50 rounded-xl text-red-900 dark:text-red-300 text-xs font-semibold">
                <strong>Good News Nusantara</strong> adalah portal media siber independen yang hadir untuk menghadirkan jurnalisme positif, konstruktif, dan inspiratif dari seluruh pelosok tanah air.
              </div>

              <p>
                Di tengah derasnya arus informasi dan dominasi kabar sensasional, Good News Nusantara bertekad menjadi ruang teduh informasi yang mengedepankan optimisme, kemajuan daerah, inovasi anak bangsa, potensi budaya dan pariwisata, serta praktik-praktik baik dari masyarakat Nusantara.
              </p>

              <div className="border-t border-zinc-200 dark:border-zinc-800 pt-4 space-y-4">
                <h2 className="text-lg font-extrabold text-zinc-900 dark:text-white flex items-center gap-2">
                  <ShieldCheck className="w-5 h-5 text-red-600" /> Visi Redaksi
                </h2>
                <p className="bg-zinc-50 dark:bg-zinc-800/50 p-4 rounded-xl border border-zinc-200 dark:border-zinc-700/60 font-medium">
                  Menjadi portal media informasi rujukan utama dalam menyebarkan narasi positif, membangun optimisme publik, dan mempererat persatuan Nusantara melalui karya jurnalistik yang kredibel dan bermartabat.
                </p>
              </div>

              <div className="border-t border-zinc-200 dark:border-zinc-800 pt-4 space-y-4">
                <h2 className="text-lg font-extrabold text-zinc-900 dark:text-white flex items-center gap-2">
                  <CheckCircle2 className="w-5 h-5 text-red-600" /> Misi Redaksi
                </h2>
                <ol className="list-decimal list-inside space-y-3 font-medium">
                  <li><strong className="text-zinc-900 dark:text-white">Menyajikan Fakta Konstruktif:</strong> Memberitakan kabar dan peristiwa secara akurat, berimbang, dan berorientasi pada solusi serta dampak positif bagi masyarakat.</li>
                  <li><strong className="text-zinc-900 dark:text-white">Mengangkat Potensi Daerah:</strong> Memberi panggung bagi inovasi lokal, kebudayaan daerah, kearifan lokal, dan potensi ekonomi kreatif di seluruh wilayah Indonesia.</li>
                  <li><strong className="text-zinc-900 dark:text-white">Mendorong Jurnalisme Beretika:</strong> Menjalankan operasional media berlandaskan Undang-Undang Nomor 40 Tahun 1999 tentang Pers, Kode Etik Jurnalistik (KEJ), dan Pedoman Pemberitaan Media Siber.</li>
                  <li><strong className="text-zinc-900 dark:text-white">Membangun Kolaborasi:</strong> Membuka ruang kemitraan bagi masyarakat, akademisi, komunitas, dan pelaku usaha untuk berbagi cerita inspiratif.</li>
                </ol>
              </div>
            </div>
          )}

          {/* 2. HUBUNGI KAMI & KERJA SAMA */}
          {pageType === 'contact' && (
            <div className="space-y-6 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <p>
                Kami selalu terbuka menerima masukan yang membangun, laporan kekeliruan informasi, undangan liputan, maupun tawaran kemitraan strategis.
              </p>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 my-6">
                <div className="bg-zinc-50 dark:bg-zinc-800/40 p-5 rounded-xl border border-zinc-200 dark:border-zinc-800 space-y-3">
                  <h3 className="font-extrabold text-zinc-900 dark:text-white text-base flex items-center gap-2">
                    <Phone className="w-5 h-5 text-emerald-600" /> WhatsApp Resmi
                  </h3>
                  <p className="text-xs text-zinc-500">Respon cepat layanan redaksi & iklan:</p>
                  <a
                    href="https://wa.me/6285852488293"
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-flex items-center gap-2 font-black text-emerald-600 dark:text-emerald-400 text-base hover:underline"
                  >
                    0858-5248-8293
                  </a>
                </div>

                <div className="bg-zinc-50 dark:bg-zinc-800/40 p-5 rounded-xl border border-zinc-200 dark:border-zinc-800 space-y-3">
                  <h3 className="font-extrabold text-zinc-900 dark:text-white text-base flex items-center gap-2">
                    <Mail className="w-5 h-5 text-red-600" /> Surat Elektronik (Email)
                  </h3>
                  <p className="text-xs text-zinc-500">Surat resmi & rilis pers:</p>
                  <a
                    href="mailto:halo@goodnewsnusantara.my.id"
                    className="inline-flex items-center gap-2 font-black text-red-600 dark:text-red-400 text-base hover:underline"
                  >
                    halo@goodnewsnusantara.my.id
                  </a>
                </div>
              </div>

              <div className="border-t border-zinc-200 dark:border-zinc-800 pt-4 space-y-3">
                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base">Layanan Kerja Sama & Bisnis</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li><strong>Iklan Display & Banner:</strong> Penempatan banner responsif di berbagai posisi strategis situs web.</li>
                  <li><strong>Advertorial & Content Placement:</strong> Publikasi rilis pers, peluncuran produk/layanan, profil inisiatif, dan ulasan UMKM maupun korporasi.</li>
                  <li><strong>Media Partner:</strong> Kolaborasi publikasi acara seminar, pameran, festival budaya, maupun program sosial komunitas.</li>
                </ul>
              </div>

              <div className="border-t border-zinc-200 dark:border-zinc-800 pt-4 space-y-2 text-xs text-zinc-500">
                <p><strong>Waktu Respons Redaksi:</strong> Senin – Jumat (09.00 – 17.00 WIB)</p>
                <p><strong>Alamat Domain Resmi:</strong> https://www.goodnewsnusantara.my.id/</p>
              </div>
            </div>
          )}

          {/* 3. ATURAN LAYANAN */}
          {pageType === 'terms' && (
            <div className="space-y-6 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <p>
                Selamat datang di situs web <strong>Good News Nusantara</strong>. Dengan mengakses dan memanfaatkan layanan di portal ini, Anda menyatakan telah membaca, memahami, dan menyetujui aturan berikut:
              </p>

              <div className="space-y-4">
                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base">1. Hak Cipta & Ketentuan Pengutipan</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li>Seluruh artikel, naskah berita, grafis, tata letak, dan foto orisinal yang dipublikasikan di situs ini adalah hak milik intelektual Good News Nusantara atau pihak ketiga yang memberikan lisensi.</li>
                  <li>Pengutipan materi artikel untuk kepentingan edukasi, referensi, atau karya non-komersial diperkenankan maksimal <strong>2–3 alinea</strong> dengan kewajiban mencantumkan kredit sumber yang jelas dan <strong>tautan aktif (backlink)</strong> menuju halaman artikel rujukan di <code className="bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 rounded text-red-600">goodnewsnusantara.my.id</code>.</li>
                  <li>Dilarang keras menggandakan (<em>scrape/copy-paste</em>) naskah berita secara utuh tanpa izin tertulis dari pengelola redaksi.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">2. Batasan Tanggung Jawab (Disclaimer)</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li>Seluruh materi berita disajikan dengan iktikad baik dan proses verifikasi sesuai standar jurnalistik. Namun, Good News Nusantara tidak bertanggung jawab atas kerugian moril maupun materiil yang timbul akibat kesalahan interpretasi atau tindakan yang diambil pengguna berdasarkan informasi dari situs ini.</li>
                  <li>Kami tidak bertanggung jawab atas isi materi iklan komersial maupun tautan luar (<em>external links</em>) yang dipasang oleh pihak ketiga.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">3. Perubahan Ketentuan</h3>
                <p>
                  Pengelola berhak memperbarui klausul Aturan Layanan ini sewaktu-waktu guna menyesuaikan dengan perkembangan teknologi dan regulasi hukum yang berlaku di Indonesia.
                </p>
              </div>
            </div>
          )}

          {/* 4. KEBIJAKAN PRIVASI */}
          {pageType === 'privacy' && (
            <div className="space-y-6 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <p>
                Kebijakan Privasi ini menjelaskan bagaimana <strong>Good News Nusantara</strong> mengelola, menjaga, dan melindungi data pribadi yang Anda berikan saat mengakses situs <code className="bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 rounded text-red-600">https://www.goodnewsnusantara.my.id/</code>.
              </p>

              <div className="space-y-4">
                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base flex items-center gap-2">
                  <Lock className="w-4 h-4 text-red-600" /> 1. Data yang Dihimpun
                </h3>
                <ul className="list-disc list-inside space-y-2">
                  <li><strong>Log Aktivitas Teknis:</strong> Server kami secara otomatis merekam informasi standar peramban web seperti alamat protokol internet (IP Address), tipe peramban, jenis perangkat, waktu akses, serta rujukan halaman untuk kebutuhan analisis statistik dan pemeliharaan performa server.</li>
                  <li><strong>Informasi yang Diberikan Sukarela:</strong> Nama, nomor telepon, dan alamat email yang Anda kirimkan saat menghubungi kami via WhatsApp, email <code className="text-red-600">halo@goodnewsnusantara.my.id</code>, atau pengisian formulir kontak.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">2. Cookie & Iklan Pihak Ketiga</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li>Kami menggunakan <em>cookies</em> untuk mengenali preferensi pengguna serta mengoptimalkan kecepatan akses situs web.</li>
                  <li>Pihak ketiga, termasuk jaringan periklanan (seperti Google AdSense) dan penyedia analitik, dapat menyematkan <em>cookies</em> pada peramban Anda guna menayangkan iklan relevan berdasarkan riwayat penelusuran. Pengguna bebas menonaktifkan fitur <em>cookies</em> melalui pengaturan peramban internet masing-masing.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">3. Perlindungan & Kerahasiaan Data</h3>
                <p>
                  Kami berkomitmen tidak menjual, menyewakan, atau menyebarluaskan data kontak dan data identitas pribadi pengguna kepada pihak ketiga mana pun tanpa persetujuan Anda, kecuali diwajibkan oleh proses hukum resmi di Republik Indonesia.
                </p>
              </div>
            </div>
          )}

          {/* 5. PEDOMAN PEMBERITAAN MEDIA SIBER */}
          {pageType === 'guidelines-media' && (
            <div className="space-y-6 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <div className="p-4 bg-blue-50 dark:bg-blue-950/30 border border-blue-200 dark:border-blue-900/50 rounded-xl text-blue-900 dark:text-blue-300 text-xs font-medium">
                Sesuai dengan ketentuan Dewan Pers dan <strong>Undang-Undang Nomor 40 Tahun 1999 tentang Pers</strong>, <strong>Good News Nusantara</strong> tunduk dan beroperasi berpedoman pada <strong>Pedoman Pemberitaan Media Siber (PPMS)</strong>.
              </div>

              <div className="space-y-4">
                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base">1. Verifikasi dan Keberimbangan Berita</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li>Setiap pemberitaan melalui proses verifikasi fakta dan konfirmasi kepada pihak-pihak terkait secara seimbang (<em>cover both sides</em>).</li>
                  <li>Berita yang dapat merugikan reputasi pihak tertentu wajib mengedepankan asas praduga tak bersalah dan memuat konfirmasi dari pihak yang bersangkutan.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">2. Isi Buatan Pengguna (User-Generated Content)</h3>
                <p>Good News Nusantara mewajibkan seluruh pembaca dan pengguna fitur interaktif (seperti kolom komentar):</p>
                <ul className="list-disc list-inside space-y-2">
                  <li>Tidak mempublikasikan tulisan bermuatan fitnah, ujaran kebencian (<em>hate speech</em>), hoaks, pelecehan suku, agama, ras, dan antargolongan (SARA), diskriminasi, serta pornografi.</li>
                  <li>Redaksi berhak menyunting (<em>edit</em>), memoderasi, atau menghapus komentar yang melanggar ketentuan hukum atau kepatutan umum.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">3. Hak Jawab, Hak Koreksi & Ralat</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li><strong>Hak Jawab:</strong> Pihak yang merasa dirugikan nama baiknya berhak mengajukan sanggahan/penjelasan atas fakta yang dimuat.</li>
                  <li><strong>Hak Koreksi:</strong> Siapa pun berhak memohon pembetulan atas kekeliruan data atau fakta jurnalistik.</li>
                  <li>Redaksi wajib menautkan Hak Jawab dan ralat secara langsung pada berita awal yang dipersoalkan dengan mencantumkan keterangan pembaruan (<em>update/correction</em>).</li>
                </ul>

                <div className="bg-zinc-50 dark:bg-zinc-800/40 p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 space-y-2 text-xs">
                  <p className="font-bold text-zinc-900 dark:text-white">Pengajuan Hak Jawab & Koreksi dapat dikirimkan ke:</p>
                  <p>• <strong>Email:</strong> <a href="mailto:halo@goodnewsnusantara.my.id" className="text-red-600 underline">halo@goodnewsnusantara.my.id</a></p>
                  <p>• <strong>WhatsApp:</strong> <a href="https://wa.me/6285852488293" target="_blank" rel="noopener noreferrer" className="text-emerald-600 underline">0858-5248-8293</a></p>
                  <p className="text-zinc-500 italic">*(Sertakan identitas diri yang valid, tautan berita terkait, dan uraian bagian yang disanggah/dikoreksi).*</p>
                </div>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">4. Pencabutan Berita (Take Down)</h3>
                <p>
                  Berita yang sudah dipublikasikan tidak dapat dicabut begitu saja demi menjaga integritas arsip pers, kecuali terkait pertimbangan hukum luar biasa menyangkut masa depan anak di bawah umur, korban kejahatan asusila, atau atas perintah/rekomendasi sah Dewan Pers.
                </p>
              </div>
            </div>
          )}

          {/* 6. PANDUAN PENGGUNA */}
          {pageType === 'guidelines-user' && (
            <div className="space-y-6 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <p>
                Panduan Pengguna ini disusun guna memastikan ekosistem interaksi di situs <strong>Good News Nusantara</strong> berjalan tertib, aman, dan saling menghargai:
              </p>

              <div className="space-y-4">
                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base">1. Etika Berkomentar & Berinteraksi</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li><strong>Gunakan Bahasa Santun:</strong> Hindari penggunaan kata-kata kasar, makian, dan perundungan siber (<em>cyberbullying</em>).</li>
                  <li><strong>Fokus pada Topik:</strong> Pastikan komentar relevan dengan isi berita atau artikel yang sedang dibahas.</li>
                  <li><strong>Bebas Promosi Ilegal / Spam:</strong> Dilarang menempatkan tautan promosi judi online, skema penipuan, pinjaman ilegal, atau spam otomatis di kolom diskusi.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">2. Pengiriman Opini, Cerita & Artikel Kontributor</h3>
                <p>Masyarakat dipersilakan mengirimkan artikel inspiratif, opini positif, atau kabar kebaikan di daerahnya dengan ketentuan:</p>
                <ul className="list-disc list-inside space-y-2">
                  <li>Naskah harus orisinal, belum pernah dimuat di media lain, dan tidak mengandung plagiarisme.</li>
                  <li>Panjang naskah berkisar antara 500 – 1.000 kata.</li>
                  <li>Kirimkan naskah dalam format dokumen teks ke email: <strong className="text-red-600">halo@goodnewsnusantara.my.id</strong> dengan subjek: <code className="bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 rounded text-xs">[KONTRIBUTOR] - Judul Tulisan</code>. Sertakan biodata singkat dan nomor WhatsApp aktif.</li>
                  <li>Redaksi berhak menyunting naskah tanpa mengubah substansi tulisan sebelum dipublikasikan.</li>
                </ul>

                <h3 className="font-extrabold text-zinc-900 dark:text-white text-base pt-3 border-t border-zinc-200 dark:border-zinc-800">3. Keamanan Berselancar</h3>
                <ul className="list-disc list-inside space-y-2">
                  <li>Pastikan Anda selalu mengakses situs kami melalui domain resmi: <code className="bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 rounded text-red-600">https://www.goodnewsnusantara.my.id/</code>.</li>
                  <li>Jangan pernah membagikan kata sandi atau data perbankan sensitif kepada pihak mana pun yang mengatasnamakan Good News Nusantara. Tim kami hanya berkomunikasi melalui saluran WhatsApp <strong>085852488293</strong> dan email domain resmi <strong>halo@goodnewsnusantara.my.id</strong>.</li>
                </ul>
              </div>
            </div>
          )}

          {/* Bottom Footer Navigation */}
          <div className="border-t border-zinc-200 dark:border-zinc-800 pt-6 flex flex-wrap items-center justify-between gap-3 text-xs font-semibold text-zinc-500">
            <span>Good News Nusantara © {new Date().getFullYear()}</span>
            <div className="flex flex-wrap gap-4">
              <button onClick={() => onNavigateToPage?.('about')} className="hover:text-red-600 transition">Tentang Kami</button>
              <button onClick={() => onNavigateToPage?.('contact')} className="hover:text-red-600 transition">Hubungi Kami</button>
              <button onClick={() => onNavigateToPage?.('terms')} className="hover:text-red-600 transition">Aturan Layanan</button>
              <button onClick={() => onNavigateToPage?.('privacy')} className="hover:text-red-600 transition">Kebijakan Privasi</button>
              <button onClick={() => onNavigateToPage?.('guidelines-media')} className="hover:text-red-600 transition">Pedoman Media Siber</button>
              <button onClick={() => onNavigateToPage?.('guidelines-user')} className="hover:text-red-600 transition">Panduan Pengguna</button>
            </div>
          </div>

        </div>
      </div>
    </div>
  );
};
