import React from 'react';
import { ShieldCheck, Mail, Phone, Globe, FileText, ArrowLeft, CheckCircle2, MessageSquare, Lock, BookOpen, Users, AlertCircle, MapPin, Briefcase } from 'lucide-react';

export type StaticPageType = 'about' | 'contact' | 'terms' | 'privacy' | 'guidelines-media' | 'guidelines-user' | 'careers';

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
            <span className="text-xs text-zinc-300">Pedoman Dewan Pers &amp; UU Pers No. 40/1999</span>
          </div>

          <h1 className="text-2xl sm:text-4xl font-black leading-tight tracking-tight">
            {pageType === 'about' && 'Tentang Kami — Good News Nusantara'}
            {pageType === 'contact' && 'Kontak Kami — Good News Nusantara'}
            {pageType === 'terms' && 'Ketentuan Layanan & Aturan Penggunaan'}
            {pageType === 'privacy' && 'Kebijakan Privasi'}
            {pageType === 'guidelines-media' && 'Pedoman Pemberitaan Media Siber'}
            {pageType === 'guidelines-user' && 'Panduan Pengguna'}
            {pageType === 'careers' && 'Karier & Magang — Good News Nusantara'}
          </h1>

          <p className="text-xs sm:text-sm text-zinc-200 font-medium max-w-2xl leading-relaxed">
            Good News Nusantara (GNN) — Media digital independen yang berfokus pada penyebaran informasi positif, inspiratif, dan konstruktif dari seluruh wilayah Indonesia.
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
                <strong>Good News Nusantara (GNN)</strong> adalah media digital independen yang berfokus pada penyebaran informasi positif, inspiratif, dan konstruktif dari seluruh wilayah Indonesia.
              </div>

              <p>
                Kami percaya bahwa Indonesia memiliki banyak kisah baik, inovasi, prestasi, dan gerakan perubahan yang layak diketahui publik. Melalui jurnalisme yang bertanggung jawab dan berbasis fakta, kami berkomitmen menghadirkan berita yang memberi harapan, memperluas wawasan, serta menginspirasi tindakan positif.
              </p>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4 border-t border-zinc-200 dark:border-zinc-800 pt-6">
                <div className="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 space-y-2">
                  <h2 className="text-base font-extrabold text-zinc-900 dark:text-white flex items-center gap-2">
                    <Globe className="w-4 h-4 text-red-600" /> Visi
                  </h2>
                  <p className="text-xs leading-relaxed">
                    Menjadi media positif terpercaya yang menghubungkan inspirasi, informasi, dan kolaborasi untuk kemajuan Indonesia.
                  </p>
                </div>
                <div className="p-4 rounded-xl bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 space-y-2">
                  <h2 className="text-base font-extrabold text-zinc-900 dark:text-white flex items-center gap-2">
                    <CheckCircle2 className="w-4 h-4 text-red-600" /> Misi
                  </h2>
                  <ul className="list-disc pl-4 space-y-1 text-xs">
                    <li>Menyajikan berita dan informasi yang akurat, positif, dan edukatif.</li>
                    <li>Mengangkat kisah inspiratif dari berbagai daerah Nusantara.</li>
                    <li>Mendorong optimisme, inovasi, dan partisipasi masyarakat.</li>
                    <li>Menjadi ruang kolaborasi antara komunitas, pelaku usaha, pemerintah, dan generasi muda.</li>
                    <li>Mendukung pembangunan Indonesia melalui penyebaran praktik-praktik baik.</li>
                  </ul>
                </div>
              </div>

              <div className="border-t border-zinc-200 dark:border-zinc-800 pt-6 space-y-3">
                <h2 className="text-base font-extrabold text-zinc-900 dark:text-white">Kegiatan Kami</h2>
                <p>Good News Nusantara menjalankan berbagai aktivitas media dan pengembangan komunitas, antara lain:</p>
                <ul className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                  {[
                    'Produksi berita dan artikel positif',
                    'Liputan prestasi dan inovasi daerah',
                    'Publikasi data, riset, dan tren sosial',
                    'Pengembangan komunitas pembaca dan kontributor',
                    'Webinar, diskusi publik, dan pelatihan',
                    'Produksi konten multimedia dan video',
                    'Kolaborasi kampanye sosial dan edukasi',
                  ].map((item) => (
                    <li key={item} className="flex items-center gap-2 p-2.5 rounded-lg bg-zinc-50 dark:bg-zinc-800/50 border border-zinc-200/70 dark:border-zinc-700/70">
                      <CheckCircle2 className="w-3.5 h-3.5 text-red-600 shrink-0" />
                      <span>{item}</span>
                    </li>
                  ))}
                </ul>
                <p className="text-xs italic text-zinc-500 dark:text-zinc-400">
                  Kami percaya bahwa setiap cerita baik dapat menjadi pemicu lahirnya perubahan yang lebih besar.
                </p>
              </div>

              <div className="border-t border-zinc-200 dark:border-zinc-800 pt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                <div className="space-y-2">
                  <h2 className="text-base font-extrabold text-zinc-900 dark:text-white flex items-center gap-2">
                    <Users className="w-4 h-4 text-red-600" /> Tim Kami
                  </h2>
                  <p className="text-xs leading-relaxed">
                    Good News Nusantara dikelola oleh <strong>Fadhil Al Anshor</strong> yang memiliki komitmen terhadap penyebaran informasi berkualitas.
                  </p>
                </div>
                <div className="space-y-2">
                  <h2 className="text-base font-extrabold text-zinc-900 dark:text-white">Jaringan Good News Nusantara</h2>
                  <ul className="list-disc pl-4 text-xs space-y-1">
                    <li>GNN News</li>
                    <li>GNN Circle</li>
                    <li>GNN Insight</li>
                    <li>GNN Academy</li>
                    <li>GNN Creative Studio</li>
                  </ul>
                </div>
              </div>
            </div>
          )}

          {/* 2. KONTAK KAMI */}
          {pageType === 'contact' && (
            <div className="space-y-6 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <div className="p-4 bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 rounded-xl space-y-2">
                <h2 className="text-base font-extrabold text-zinc-900 dark:text-white flex items-center gap-2">
                  <MapPin className="w-4 h-4 text-red-600" /> Lokasi Kantor Pusat
                </h2>
                <p className="font-bold text-zinc-900 dark:text-white">Good News Nusantara Media</p>
                <p className="text-xs">Jl. Gajah Mada No 50, Lumajang, Jawa Timur, Indonesia</p>
                <div className="flex flex-wrap gap-4 pt-2 text-xs">
                  <span className="inline-flex items-center gap-1.5"><Phone className="w-3.5 h-3.5 text-red-600" /> +62 858 5248 8293</span>
                  <span className="inline-flex items-center gap-1.5"><Mail className="w-3.5 h-3.5 text-red-600" /> halo@goodnewsnusantara.my.id</span>
                </div>
              </div>

              <div className="space-y-3">
                <h2 className="text-base font-extrabold text-zinc-900 dark:text-white">Alamat Surel Penting</h2>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                  <div className="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800">
                    <div className="font-bold text-zinc-900 dark:text-white">Bisnis &amp; Kemitraan</div>
                    <div className="text-red-600 dark:text-red-400">partnership@goodnewsnusantara.id</div>
                  </div>
                  <div className="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800">
                    <div className="font-bold text-zinc-900 dark:text-white">Redaksi</div>
                    <div className="text-red-600 dark:text-red-400">redaksi@goodnewsnusantara.id</div>
                  </div>
                  <div className="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800">
                    <div className="font-bold text-zinc-900 dark:text-white">Komunitas</div>
                    <div className="text-red-600 dark:text-red-400">community@goodnewsnusantara.id</div>
                  </div>
                  <div className="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800">
                    <div className="font-bold text-zinc-900 dark:text-white">Teknologi &amp; Pengembangan Produk</div>
                    <div className="text-red-600 dark:text-red-400">tech@goodnewsnusantara.id</div>
                  </div>
                  <div className="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800 sm:col-span-2">
                    <div className="font-bold text-zinc-900 dark:text-white">Layanan Pelanggan</div>
                    <div className="text-red-600 dark:text-red-400">support@goodnewsnusantara.id</div>
                  </div>
                </div>
              </div>
            </div>
          )}

          {/* 3. KETENTUAN LAYANAN / ATURAN PENGGUNAAN */}
          {pageType === 'terms' && (
            <div className="space-y-5 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <p>
                Dengan mengakses laman Good News Nusantara (termasuk berbagai fitur dan produk di dalamnya), Anda dianggap telah menyetujui batasan hukum yang telah ditentukan untuk situs ini. Batasan-batasan tersebut akan terus-menerus dimodifikasi sesuai dengan perkembangan situs ini. Oleh karena itu Anda diminta untuk membaca Kebijakan Privasi sebelum mengakses situs ini dan terus memantau perubahan yang mungkin kami lakukan.
              </p>

              <div className="space-y-4">
                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Penggunaan Situs</h2>
                  <p>Situs ini dimiliki dan dikelola oleh Good News Nusantara, kami berhak untuk menangguhkan atau menghentikan akses Anda ke situs ini setiap saat, dengan atau tanpa pemberitahuan atau penjelasan.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Hak-Hak</h2>
                  <p>Semua hak kekayaan intelektual dalam isi, termasuk hak cipta, dapat diakses di situs ini. Kekayaan intelektual dalam bentuk teks, foto, grafik, video, materi audio, perangkat lunak, maupun bentuk lainnya merupakan milik Good News Nusantara kecuali konten yang berlisensi CC.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Penggunaan Isi, Mengutip, dan Berbagi</h2>
                  <p>Situs ini dan seluruh isi di dalamnya hanya boleh digunakan untuk keperluan pribadi, bukan untuk keperluan komersial. Anda diperkenankan untuk mengutip sebagian dari konten yang kami sediakan di media sosial dan blog Anda sepanjang mencantumkan sumber halaman konten di situs kami (menyisipkan tautan balik ke URL konten yang dikutip).</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Izin untuk Mereproduksi Isi</h2>
                  <p>Jika Anda ingin mempublikasikan ulang, meredistribusi, atau mengeksploitasi isi situs ini dengan cara tertentu untuk keperluan komersial, Anda wajib meminta izin tertulis terlebih dulu ke Good News Nusantara.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Konten Editorial</h2>
                  <p>Selain hasil riset kami, informasi, data, foto, opini, dan artikel yang dimuat dalam situs ini bisa berasal dari berbagai sumber. Khusus untuk tautan dari luar, Anda diharapkan membaca dan memanfaatkannya secara bijaksana.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Kewajiban Pengunjung</h2>
                  <p className="mb-2">Pengunjung situs Good News Nusantara harus berumur 15 tahun ke atas dan tunduk pada hukum Republik Indonesia. Anda dilarang memuat, berkomentar, atau meneruskan materi yang:</p>
                  <ul className="list-disc pl-5 space-y-1 text-xs">
                    <li>Menyinggung atau memicu pertentangan/permusuhan antar Suku, Agama, Ras, dan Antar Golongan (SARA).</li>
                    <li>Melanggar hukum, mengancam, menghina, melecehkan, memfitnah, mencemarkan, memperdaya, atau curang.</li>
                    <li>Menyebarkan ideologi atau ajaran yang dilarang oleh hukum di wilayah Republik Indonesia.</li>
                    <li>Menyebarkan berkas atau program yang mengandung virus atau kode komputer yang merusak.</li>
                    <li>Memuat konten berkaitan dengan politik kelompok tertentu.</li>
                    <li>Menyebarkan berita yang belum divalidasi sumber dan kebenarannya.</li>
                  </ul>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Kewajiban Member (Kontributor)</h2>
                  <ul className="list-disc pl-5 space-y-1 text-xs">
                    <li>Memberikan informasi yang akurat, baru, dan lengkap saat mengisi formulir pendaftaran.</li>
                    <li>Menjaga keamanan sandi dan identifikasi Anda serta memperbarui data secara berkala.</li>
                    <li>Tidak menggunakan situs dalam kondisi atau cara apa pun yang dapat merusak, melumpuhkan, atau mengganggu server/jaringan.</li>
                    <li>Kami bekerja sama penuh dengan pejabat penegak hukum atau perintah pengadilan sesuai peraturan yang berlaku.</li>
                  </ul>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">User Generated Content (UGC) &amp; Kontribusi</h2>
                  <p>Dengan memasukkan materi (teks, komentar, grafik, foto, video, audio), Anda memberikan hak atau lisensi bebas royalti, non-eksklusif kepada Good News Nusantara untuk menggunakan, mereproduksi, memodifikasi, dan mendistribusikannya. Anda menjamin bahwa kontribusi merupakan karya asli Anda dan tidak melanggar hukum atau hak pihak lain.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Tautan ke Situs Pihak Ketiga &amp; Hukum Indonesia</h2>
                  <p>Tautan pihak ketiga disediakan untuk kemudahan dan referensi Anda. Ketentuan ini diatur dan dibuat sesuai dengan hukum yang berlaku di Republik Indonesia.</p>
                </div>
              </div>
            </div>
          )}

          {/* 4. KEBIJAKAN PRIVASI */}
          {pageType === 'privacy' && (
            <div className="space-y-5 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <p>
                Di Good News Nusantara, privasi pengunjung adalah salah satu prioritas utama kami. Dokumen Kebijakan Privasi ini berisi jenis informasi yang dikumpulkan dan dicatat oleh Good News Nusantara serta bagaimana kami menggunakannya. Kebijakan ini hanya berlaku untuk aktivitas online di situs web kami.
              </p>

              <div className="space-y-4">
                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white flex items-center gap-2"><Lock className="w-4 h-4 text-red-600" /> Persetujuan &amp; Informasi yang Kami Kumpulkan</h2>
                  <p>Dengan menggunakan situs web kami, Anda menyetujui Kebijakan Privasi ini. Informasi pribadi yang diminta (seperti nama, alamat email, nomor telepon, isi pesan, atau informasi akun saat mendaftar) akan dijelaskan pada saat pengumpulan.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Bagaimana Kami Menggunakan Informasi Anda</h2>
                  <ul className="list-disc pl-5 space-y-1 text-xs">
                    <li>Menyediakan, mengoperasikan, dan memelihara situs web kami.</li>
                    <li>Meningkatkan, mempersonalisasi, dan memperluas layanan serta fitur baru.</li>
                    <li>Memahami dan menganalisis bagaimana Anda menggunakan situs web kami.</li>
                    <li>Berkomunikasi dengan Anda untuk layanan pelanggan, pembaruan, dan informasi terkait situs.</li>
                    <li>Mengirimkan email serta menemukan dan mencegah penipuan.</li>
                  </ul>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Berkas Log, Kuki (Cookies) &amp; Mitra Periklanan</h2>
                  <p>Good News Nusantara mengikuti prosedur standar menggunakan berkas log (alamat IP, jenis browser, ISP, cap tanggal/waktu, halaman rujukan/keluar) untuk analitik tren dan pengelolaan situs. Kami juga menggunakan kuki untuk menyimpan preferensi pengunjung. Anda dapat menonaktifkan kuki melalui pengaturan browser Anda. Mitra periklanan pihak ketiga seperti Google dapat menggunakan kuki (termasuk kuki DART) sesuai kebijakan privasi masing-masing.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Hak Perlindungan Data (CCPA &amp; GDPR)</h2>
                  <p>Pengguna berhak meminta akses salinan data pribadi, perbaikan data yang tidak akurat, penghapusan data, pembatasan pemrosesan, penolakan pemrosesan, serta portabilitas data dalam kondisi tertentu. Permintaan akan ditanggapi dalam waktu satu bulan melalui kontak resmi kami.</p>
                </div>

                <div>
                  <h2 className="font-extrabold text-zinc-900 dark:text-white">Informasi Anak-anak</h2>
                  <p>Good News Nusantara tidak dengan sengaja mengumpulkan Informasi Identitas Pribadi dari anak-anak di bawah usia 13 tahun. Jika Anda merasa anak Anda memberikan informasi tersebut, segera hubungi kami agar kami dapat menghapusnya dari catatan kami.</p>
                </div>
              </div>
            </div>
          )}

          {/* 5. PEDOMAN MEDIA SIBER */}
          {pageType === 'guidelines-media' && (
            <div className="space-y-5 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <div className="p-4 bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 rounded-xl text-xs">
                Kemerdekaan berpendapat, kemerdekaan berekspresi, dan kemerdekaan pers adalah hak asasi manusia yang dilindungi Pancasila, UUD 1945, dan Deklarasi Universal Hak Asasi Manusia PBB. Pedoman ini disusun oleh Dewan Pers bersama organisasi pers dan pengelola media siber sesuai <strong>UU Nomor 40 Tahun 1999 tentang Pers</strong> dan Kode Etik Jurnalistik.
              </div>

              <div className="space-y-3 text-xs sm:text-sm">
                <p><strong>1. Ruang Lingkup:</strong> Media Siber adalah segala bentuk media yang menggunakan wahana internet dan melaksanakan kegiatan jurnalistik sesuai UU Pers. Isi Buatan Pengguna (UGC) adalah segala isi yang dibuat/dipublikasikan pengguna (artikel, gambar, komentar, suara, video).</p>
                <p><strong>2. Verifikasi dan Keberimbangan Berita:</strong> Pada prinsipnya setiap berita harus melalui verifikasi. Berita yang dapat merugikan pihak lain memerlukan verifikasi pada berita yang sama untuk memenuhi prinsip akurasi dan keberimbangan.</p>
                <p><strong>3. Isi Buatan Pengguna (UGC):</strong> Pengguna wajib registrasi dan log-in serta menyetujui tidak memuat isi bohong, fitnah, sadis, cabul, SARA, kebencian, atau diskriminatif. Media siber berwenang mengedit/menghapus UGC yang melanggar serta menyediakan mekanisme pengaduan (tindakan koreksi maksimal 2 x 24 jam).</p>
                <p><strong>4. Ralat, Koreksi, dan Hak Jawab:</strong> Mengacu pada UU Pers, Kode Etik Jurnalistik, dan Pedoman Hak Jawab Dewan Pers; wajib ditautkan pada berita terkait beserta waktu pemuatannya.</p>
                <p><strong>5. Pencabutan Berita:</strong> Berita yang sudah dipublikasikan tidak dapat dicabut karena penyensoran pihak luar redaksi, kecuali terkait SARA, kesusilaan, masa depan anak, pengalaman traumatik korban, atau pertimbangan khusus Dewan Pers.</p>
                <p><strong>6. Iklan:</strong> Media siber wajib membedakan dengan tegas antara produk berita dan iklan (<em>advertorial</em>, <em>iklan</em>, <em>ads</em>, <em>sponsored</em>).</p>
                <p><strong>7. Hak Cipta &amp; Pencantuman Pedoman:</strong> Media siber wajib menghormati hak cipta dan mencantumkan Pedoman Pemberitaan Media Siber ini secara terang dan jelas.</p>
                <p><strong>8. Sengketa:</strong> Penilaian akhir atas sengketa pelaksanaan Pedoman Pemberitaan Media Siber diselesaikan oleh Dewan Pers (Jakarta, 3 Februari 2012).</p>
              </div>
            </div>
          )}

          {/* 6. PANDUAN PENGGUNA */}
          {pageType === 'guidelines-user' && (
            <div className="space-y-5 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 space-y-2">
                  <h2 className="font-extrabold text-zinc-900 dark:text-white flex items-center gap-2"><Users className="w-4 h-4 text-red-600" /> Membuat Akun</h2>
                  <p className="text-xs">Daftarkan akun menggunakan alamat email aktif dan informasi yang benar.</p>
                </div>
                <div className="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 space-y-2">
                  <h2 className="font-extrabold text-zinc-900 dark:text-white flex items-center gap-2"><MessageSquare className="w-4 h-4 text-red-600" /> Berinteraksi dengan Konten</h2>
                  <ul className="list-disc pl-4 text-xs space-y-1">
                    <li>Membaca artikel</li>
                    <li>Memberikan komentar</li>
                    <li>Membagikan konten</li>
                    <li>Menyimpan artikel favorit</li>
                  </ul>
                </div>
                <div className="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 space-y-2">
                  <h2 className="font-extrabold text-zinc-900 dark:text-white flex items-center gap-2"><BookOpen className="w-4 h-4 text-red-600" /> Menjadi Kontributor</h2>
                  <p className="text-xs">Pengguna dapat mengajukan tulisan atau ide cerita sesuai pedoman redaksi yang berlaku.</p>
                </div>
                <div className="p-4 rounded-xl border border-zinc-200 dark:border-zinc-800 space-y-2">
                  <h2 className="font-extrabold text-zinc-900 dark:text-white flex items-center gap-2"><AlertCircle className="w-4 h-4 text-red-600" /> Bantuan</h2>
                  <p className="text-xs">Apabila mengalami kendala teknis atau memiliki pertanyaan terkait layanan, hubungi tim bantuan melalui email resmi Good News Nusantara.</p>
                </div>
              </div>
            </div>
          )}

          {/* 7. KARIR */}
          {pageType === 'careers' && (
            <div className="space-y-5 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
              <div className="p-4 bg-red-50 dark:bg-red-950/30 border border-red-200 dark:border-red-900/50 rounded-xl text-red-900 dark:text-red-300 text-xs font-semibold flex items-center gap-2">
                <Briefcase className="w-4 h-4 shrink-0" />
                <span>Karier &amp; Magang — Bergabunglah bersama tim Good News Nusantara dalam menyebarkan informasi positif untuk Indonesia.</span>
              </div>
              <p>
                Kami membuka peluang kolaborasi, karier, maupun program magang di bidang jurnalisme, riset data, pengembangan komunitas, desain kreatif, dan teknologi media digital.
              </p>
              <p className="text-xs">
                Kirimkan CV, portofolio, atau surat lamaran Anda ke email resmi kami di <strong>halo@goodnewsnusantara.my.id</strong> atau <strong>redaksi@goodnewsnusantara.id</strong>.
              </p>
            </div>
          )}

          {/* Footer Navigation */}
          <div className="border-t border-zinc-200 dark:border-zinc-800 pt-6 flex flex-wrap items-center justify-between gap-3 text-xs text-zinc-500">
            <span>© 2026 Good News Nusantara. Seluruh hak cipta dilindungi undang-undang.</span>
            {onNavigateToPage && (
              <div className="flex flex-wrap gap-3">
                <button onClick={() => onNavigateToPage('about')} className="hover:text-red-600 cursor-pointer">Tentang Kami</button>
                <button onClick={() => onNavigateToPage('guidelines-media')} className="hover:text-red-600 cursor-pointer">Pedoman Media Siber</button>
                <button onClick={() => onNavigateToPage('privacy')} className="hover:text-red-600 cursor-pointer">Kebijakan Privasi</button>
                <button onClick={() => onNavigateToPage('terms')} className="hover:text-red-600 cursor-pointer">Ketentuan Layanan</button>
                <button onClick={() => onNavigateToPage('careers')} className="hover:text-red-600 cursor-pointer">Karir</button>
                <button onClick={() => onNavigateToPage('contact')} className="hover:text-red-600 cursor-pointer">Kontak Kami</button>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
