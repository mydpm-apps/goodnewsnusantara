import express from 'express';
import path from 'path';
import { fileURLToPath } from 'url';
import fs from 'fs';
import https from 'https';
import dns from 'dns';
import { createClient } from '@supabase/supabase-js';
import { registerQrisRoutes } from './server/qris/routes.js';
import { registerCommunityRoutes } from './server/community/routes.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

// Supabase Client Initialization
const supabaseUrl = 'https://bqzcgwpyjanuvaqivpeo.supabase.co';
const supabaseAnonKey = 'sb_publishable_PJY02yK96tsrbpINNdAQoA_w_7CMN8Q';

export const supabase = createClient(supabaseUrl, supabaseAnonKey);
console.log('Supabase Client initialized with URL:', supabaseUrl);

const app = express();

// --- Layer 2 Anti-DDoS & Security Middleware (Local / Hybrid Node.js) ---
const ipRequestWindow = new Map<string, { count: number; resetTime: number; jailedUntil: number }>();

function slugify(text: string): string {
  return (text || '')
    .toString()
    .toLowerCase()
    .trim()
    .replace(/\s+/g, '-')
    .replace(/[^\w\-]+/g, '')
    .replace(/\-\-+/g, '-');
}
const BAD_USER_AGENTS = [
  'sqlmap', 'nikto', 'wpscan', 'acunetix', 'masscan', 'nmap', 'dirbuster', 
  'havij', 'netsparker', 'zgrab', 'gobuster', 'censys', 'fuzz', 'shodan'
];

app.use((req, res, next) => {
  if (process.env.NODE_ENV !== 'production' || !req.path.startsWith('/api/')) {
    return next();
  }
  const ua = (req.headers['user-agent'] || '').toLowerCase();
  if (BAD_USER_AGENTS.some(bad => ua.includes(bad))) {
    return res.status(403).json({ error: 'Access forbidden: Suspicious User-Agent detected.' });
  }

  // Real client IP
  const forwarded = req.headers['x-forwarded-for'];
  const clientIp = typeof forwarded === 'string' ? forwarded.split(',')[0].trim() : (req.socket.remoteAddress || '127.0.0.1');

  // Whitelist local loopback
  if (clientIp === '127.0.0.1' || clientIp === '::1' || clientIp === '::ffff:127.0.0.1') {
    return next();
  }

  const now = Date.now();
  let clientStats = ipRequestWindow.get(clientIp);

  if (!clientStats || now > clientStats.resetTime) {
    clientStats = { count: 0, resetTime: now + 60000, jailedUntil: clientStats?.jailedUntil || 0 };
    ipRequestWindow.set(clientIp, clientStats);
  }

  // Check jail status (5 minutes)
  if (clientStats.jailedUntil > now) {
    const remainingSeconds = Math.ceil((clientStats.jailedUntil - now) / 1000);
    res.setHeader('Retry-After', remainingSeconds);
    return res.status(429).json({
      error: 'Security Alert: Your IP has been temporarily restricted due to abnormal traffic burst.',
      retryAfter: remainingSeconds
    });
  }

  clientStats.count++;

  // Limit: max 120 requests per minute, jail if exceeds 250 requests
  if (clientStats.count > 250) {
    clientStats.jailedUntil = now + 5 * 60 * 1000; // 5 min jail
    return res.status(429).json({
      error: 'Rate limit breached. IP temporarily blocked.',
      retryAfter: 300
    });
  } else if (clientStats.count > 120) {
    return res.status(429).json({
      error: 'Too Many Requests. Please slow down.',
      retryAfter: 60
    });
  }

  next();
});

// Periodic cleanup for ipRequestWindow memory
setInterval(() => {
  const now = Date.now();
  for (const [ip, stats] of ipRequestWindow.entries()) {
    if (now > stats.resetTime && stats.jailedUntil <= now) {
      ipRequestWindow.delete(ip);
    }
  }
}, 5 * 60 * 1000);

// Restrict payload sizes to prevent memory exhaustion attacks
app.use(express.json({ limit: '15mb' }));
app.use(express.urlencoded({ limit: '15mb', extended: true }));

// Static serving untuk file unggahan media (gambar & video terkompresi)
const UPLOADS_DIR = path.resolve(__dirname, 'public', 'uploads');
if (!fs.existsSync(UPLOADS_DIR)) {
  fs.mkdirSync(UPLOADS_DIR, { recursive: true });
}
app.use('/uploads', express.static(UPLOADS_DIR, { maxAge: '30d', etag: true }));

// Endpoint upload media (gambar/video base64 -> file statis di /uploads/)
app.post('/api/upload', (req, res) => {
  try {
    const { dataUrl, filename, mimeType } = req.body || {};
    if (!dataUrl || typeof dataUrl !== 'string') {
      return res.status(400).json({ success: false, message: 'Data media tidak valid.' });
    }
    const matches = dataUrl.match(/^data:([^;]+);base64,(.+)$/);
    if (!matches) {
      return res.status(400).json({ success: false, message: 'Format dataUrl tidak valid.' });
    }
    const detectedMime = mimeType || matches[1];
    const buffer = Buffer.from(matches[2], 'base64');

    // Batasi ukuran file maksimal ~4MB raw (video hasil kompresi <= 2MB)
    if (buffer.length > 5 * 1024 * 1024) {
      return res.status(413).json({ success: false, message: 'Ukuran file terlalu besar (maksimal 5MB).' });
    }

    const extMap: Record<string, string> = {
      'image/jpeg': '.jpg',
      'image/jpg': '.jpg',
      'image/png': '.png',
      'image/webp': '.webp',
      'image/gif': '.gif',
      'video/mp4': '.mp4',
      'video/webm': '.webm',
      'video/quicktime': '.mov',
    };
    const safeOrigExt = filename ? path.extname(String(filename)).toLowerCase() : '';
    const ext = extMap[detectedMime] || (safeOrigExt && safeOrigExt.length <= 5 ? safeOrigExt : '.bin');
    const uniqueName = `gnn-${Date.now()}-${Math.random().toString(36).slice(2, 8)}${ext}`;
    const destPath = path.join(UPLOADS_DIR, uniqueName);
    fs.writeFileSync(destPath, buffer);

    return res.json({
      success: true,
      url: `/uploads/${uniqueName}`,
      mimeType: detectedMime,
      size: buffer.length,
    });
  } catch (err: any) {
    console.error('Upload error:', err);
    return res.status(500).json({ success: false, message: 'Gagal menyimpan file media.' });
  }
});

const DB_FILE = path.resolve(__dirname, 'gnn_news_db.json');
const USERS_DB_FILE = path.resolve(__dirname, 'gnn_users_db.json');
const GALLERY_DB_FILE = path.resolve(__dirname, 'gnn_gallery_db.json');
const VIDEOS_DB_FILE = path.resolve(__dirname, 'gnn_videos_db.json');
const TOPICS_DB_FILE = path.resolve(__dirname, 'gnn_topics_db.json');
const FEEDS_DB_FILE = path.resolve(__dirname, 'gnn_feeds_db.json');
const REPORTS_DB_FILE = path.resolve(__dirname, 'gnn_reports_db.json');
const GENTSIGHT_MEMBERS_DB_FILE = path.resolve(__dirname, 'gnn_gentsight_members.json');
const GENTSIGHT_PROJECTS_DB_FILE = path.resolve(__dirname, 'gnn_gentsight_projects.json');
const GENTSIGHT_COMMISSIONS_DB_FILE = path.resolve(__dirname, 'gnn_gentsight_commissions.json');

export type Role = 'admin' | 'reviewer' | 'sahabat';

export interface User {
  id: string;
  username: string;
  email: string;
  name: string;
  role: Role;
  password?: string;
  avatar?: string;
  createdAt: string;
  status: 'active' | 'inactive';
  likedArticles?: string[];
  likedFeeds?: string[];
}

export type GentsightMemberStatus = 'pending_verification' | 'approved' | 'rejected' | 'suspended';

export interface GentsightMember {
  id: string;
  userId: string;
  name: string;
  email: string;
  avatar?: string;
  whatsapp: string;
  instagramHandle: string;
  instagramUrl: string;
  niche: string;
  followersCount?: number;
  status: GentsightMemberStatus;
  verificationNotes?: string;
  joinedAt: string;
  approvedAt?: string;
  referralCode: string;
  referredByCode?: string;
  totalEarnings: number;
  referralEarnings: number;
}

export interface GentsightProject {
  id: string;
  title: string;
  brand: string;
  description?: string;
  kolMemberId: string;
  kolName: string;
  kolEmail?: string;
  feeAmount: number;
  status: 'ongoing' | 'completed' | 'cancelled';
  completedAt?: string;
  createdAt: string;
  referrerMemberId?: string;
  referrerName?: string;
  referralCommissionAmount?: number;
  isCommissionPaid: boolean;
}

export interface GentsightReferralCommission {
  id: string;
  referrerMemberId: string;
  referredMemberId: string;
  referredMemberName: string;
  projectId: string;
  projectTitle: string;
  projectFee: number;
  commissionRate: number;
  commissionAmount: number;
  status: 'pending' | 'credited' | 'withdrawn';
  createdAt: string;
}

export interface Topic {
  id: string;
  name: string;
  slug: string;
  post_count: number;
  created_at: string;
}

export interface FeedItem {
  id: string;
  type: 'gent' | 'reply' | 'article';
  author: string;
  author_username: string;
  author_avatar?: string;
  author_role?: string;
  content: string;
  media?: string[];
  topic_id?: string;
  topic_name?: string;
  article_id?: string;
  article_title?: string;
  article_image?: string;
  article_category?: string;
  article_url?: string;
  likes: string[]; // usernames who liked
  reposts: string[]; // usernames who reposted
  reply_to_id?: string | null;
  reply_count: number;
  created_at: string;
  status: 'active' | 'reported' | 'hidden';
}

export type Feed = FeedItem;

export interface FeedReport {
  id: string;
  target_id: string;
  target_type: 'feed' | 'article';
  reporter_username: string;
  reason: string;
  notes?: string;
  created_at: string;
  status: 'pending' | 'resolved' | 'dismissed';
}

export type ArticleStatus = 'draft' | 'review' | 'publish';

export interface Article {
  id: string;
  category: string;
  subCategory?: string;
  title: string;
  content: string;
  image: string;
  caption?: string;
  breaking: boolean;
  featured: boolean; // Headline Utama
  popularRank?: number; // 1 to 5 for trending sidebar
  bullets: string[];
  date: string;
  timeAgo: string;
  author: string;
  authorEmail?: string;
  editor: string;
  location: string;
  likes: number;
  views: number;
  comments: { id: string; user: string; text: string; time: string }[];
  keywords?: string[];
  imageCredit?: string;
  coverPosition?: string;
  coverZoom?: number;
  coverOffsetX?: number;
  coverOffsetY?: number;
  isPhotoGallery?: boolean;
  photoCount?: number;
  videoDuration?: string;
  status?: ArticleStatus;
  createdAt?: string;
  updatedAt?: string;
}

export interface GalleryItem {
  id: string;
  title: string;
  imageUrl: string;
  fileSizeKb: number;
  caption?: string;
  author: string;
  authorEmail: string;
  date: string;
  usedCount?: number;
}

export interface VideoItem {
  id: string;
  title: string;
  youtubeUrl: string;
  youtubeId: string;
  description: string;
  category: string;
  subCategory?: string;
  author: string;
  authorEmail: string;
  date: string;
  duration?: string;
}

const INITIAL_ARTICLES: Article[] = [
  {
    id: 'gnn-101',
    category: 'KABAR BAIK',
    subCategory: 'PRESTASI DUNIA',
    title: 'Sempat Menguat, Kini 1 USD Kembali ke Rp18.000',
    content: `Kawasan Gunung Bromo di Jawa Timur kembali mencuri perhatian dunia sebagai salah satu destinasi wisata alam terpopuler dan terindah di Asia Tenggara.

Dengan pemandangan kawah aktif yang megah dan lautan pasir berbisik yang eksotis, kawasan ini berhasil menerapkan pariwisata ramah lingkungan berbasis kearifan lokal masyarakat Suku Tengger.

Kementerian Pariwisata dan Ekonomi Kreatif mencatat kunjungan wisatawan mancanegara ke Jawa Timur meningkat 34% berkat perbaikan infrastruktur dan promosi berkelanjutan.`,
    image: 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80',
    caption: 'Kawasan Gunung Bromo yang mempesona saat matahari terbit di Jawa Timur. (Dokumentasi GNN/Unsplash)',
    breaking: true,
    featured: true,
    popularRank: 1,
    bullets: [
      'Gunung Bromo dinobatkan taman nasional terfavorit di Asia',
      'Kearifan lokal Suku Tengger jadi pilar konservasi lingkungan',
      'Kunjungan wisatawan naik 34% dorong ekonomi masyarakat lokal',
      'Penerapan standar ecotourism berkelas internasional'
    ],
    date: 'Selasa, 29 Sep 2026',
    timeAgo: '5 menit lalu',
    author: 'Fadhil Al Anshori',
    authorEmail: 'fadhil@gnn.id',
    editor: 'Tim Redaksi GNN',
    location: 'Probolinggo, Good News Nusantara',
    likes: 842,
    views: 32400,
    comments: [],
    status: 'publish'
  },
  {
    id: 'gnn-102',
    category: 'INSPIRASI',
    subCategory: 'ANAK BANGSA',
    title: 'Inovator Muda Sleman Ciptakan Filter Air Tenaga Surya, Bantu 40 Desa Bebas Krisis Air Bersih',
    content: `Sekelompok mahasiswa teknik asal Sleman, Yogyakarta, berhasil mengembangkan alat penyaring air portabel bertenaga surya bernama TirtaSurya yang mampu memurnikan air keruh dan payau menjadi air siap minum dengan standar WHO.

Alat ini memanfaatkan membran karbon aktif dari ampas tebu lokal serta teknologi sinar ultraviolet bertenaga panel surya efisiensi tinggi.

Hingga September 2026, lebih dari 40 desa di kawasan pesisir Gunungkidul dan Nusa Tenggara Timur telah merasakan manfaat langsung dari teknologi terjangkau karya anak negeri ini.`,
    image: 'https://images.unsplash.com/photo-1544717305-2782549b5136?auto=format&fit=crop&w=1200&q=80',
    caption: 'Anak-anak sekolah di pelosok desa menikmati air minum bersih hasil filtrasi bertenaga surya. (GNN/Istimewa)',
    breaking: true,
    featured: false,
    popularRank: 2,
    bullets: [
      'Alat pemurni air bertenaga surya dengan biaya operasional Rp0',
      'Gunakan filter alami karbon aktif dari limbah ampas tebu',
      'Telah alirkan air bersih ke 40 desa rawan kekeringan',
      'Raih penghargaan Young Innovator Summit di Jenewa'
    ],
    date: 'Selasa, 29 Sep 2026',
    timeAgo: '20 menit lalu',
    author: 'Annisa Maharani',
    authorEmail: 'annisa@gnn.id',
    editor: 'Rizky Ramadhan',
    location: 'Yogyakarta, Good News Nusantara',
    likes: 650,
    views: 25100,
    comments: [],
    status: 'publish'
  },
  {
    id: 'gnn-103',
    category: 'BUDAYA',
    subCategory: 'WARISAN NUSANTARA',
    title: 'UNESCO Resmi Sahkan Reog Ponorogo dan Kebaya Indonesia sebagai Warisan Budaya Takbenda Dunia',
    content: `Kabar membanggakan kembali datang dari panggung kebudayaan internasional. Sidang Komite Warisan Budaya Takbenda UNESCO di Paris resmi menetapkan seni pertunjukan Reog Ponorogo dan busana tradisional Kebaya ke dalam daftar Warisan Budaya Takbenda (Intangible Cultural Heritage) Dunia.

Delegasi Indonesia yang dipimpin perwakilan seniman dan sejarawan mempresentasikan filosofi luhur di balik Reog dan Kebaya yang melambangkan keanggunan, kegigihan, dan harmoni keberagaman Indonesia.

Penetapan ini diharapkan mempercepat pelestarian lintas generasi dan pemberdayaan para pengrajin dadak merak serta penenun kain nusantara di seluruh pelosok tanah air.`,
    image: 'https://images.unsplash.com/photo-1578632767115-351597cf2477?auto=format&fit=crop&w=1200&q=80',
    caption: 'Penari dadak merak Reog Ponorogo tampil memukau dengan kostum megah penuh filosofi. (Dokumentasi GNN)',
    breaking: false,
    featured: false,
    popularRank: 3,
    bullets: [
      'Reog Ponorogo & Kebaya diakui UNESCO sebagai warisan dunia',
      'Bukti kekayaan narasi dan estetika adiluhung budaya nusantara',
      'Apresiasi tinggi masyarakat dunia atas harmoni tradisi Indonesia',
      'Dorong regenerasi pegiat seni tradisi di berbagai daerah'
    ],
    date: 'Selasa, 29 Sep 2026',
    timeAgo: '45 menit lalu',
    author: 'Bagus Wicaksono',
    authorEmail: 'bagus@gnn.id',
    editor: 'Desk Budaya GNN',
    location: 'Paris, Good News Nusantara',
    likes: 1240,
    views: 48900,
    comments: [],
    status: 'publish'
  },
  {
    id: 'gnn-104',
    category: 'PARIWISATA',
    subCategory: 'DESA WISATA',
    title: 'Desa Wisata Penglipuran Bali Raih Predikat Desa Terbersih di Dunia Versi Green Destinations',
    content: `Desa Adat Penglipuran di Kabupaten Bangli, Bali, kembali dinobatkan sebagai salah satu desa terbersih dan paling lestari di dunia dalam ajang Global Green Destinations Summit 2026.

Tata kelola desa yang berakar kuat pada falsafah Tri Hita Karana—harmoni antara manusia, alam semesta, dan Sang Pencipta—menjadikan desa ini bebas polusi kendaraan bermotor, asri dengan rerimbunan hutan bambu sakral, serta bersih dari sampah plastik.

Penghargaan ini menjadi inspirasi nyata bagi ratusan desa wisata lainnya di Indonesia untuk mengedepankan kearifan lokal dalam menjaga ekosistem bumi.`,
    image: 'https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=1200&q=80',
    caption: 'Deretan rumah adat tertata rapi di Desa Adat Penglipuran yang sejuk dan asri. (GNN/Shutterstock)',
    breaking: false,
    featured: false,
    popularRank: 4,
    bullets: [
      'Penglipuran kembali raih predikat desa terbersih dunia',
      'Terapkan filosofi Tri Hita Karana dalam tata kelola lingkungan',
      'Bebas kendaraan bermotor dengan hutan bambu lestari seluas 45 ha',
      'Model percontohan pariwisata berkelanjutan global'
    ],
    date: 'Selasa, 29 Sep 2026',
    timeAgo: '1 jam lalu',
    author: 'Ni Luh Made',
    authorEmail: 'niluh@gnn.id',
    editor: 'Tim Redaksi GNN',
    location: 'Bangli, Good News Nusantara',
    likes: 980,
    views: 31200,
    comments: [],
    status: 'publish'
  },
  {
    id: 'gnn-105',
    category: 'ALAM',
    subCategory: 'KONSERVASI FAUNA',
    title: 'Dua Anak Badak Jawa Kembali Lahir di Taman Nasional Ujung Kulon, Populasi Tumbuh Sehat',
    content: `Kamera jebak (camera trap) Balai Taman Nasional Ujung Kulon (TNUK) di Banten berhasil merekam kelahiran dua ekor anak badak jawa (Rhinoceros sondaicus) yang sehat bersama induknya di semenanjung Ujung Kulon.

Kelahiran satwa paling langka di dunia ini menjadi kabar yang sangat menggembirakan bagi upaya konservasi global. Keberhasilan ini tak lepas dari kerja keras tim patroli Rhino Protection Unit (RPU) dan masyarakat adat sekitar yang konsisten menjaga habitat dari perambahan liar.

Kementerian LHK menegaskan komitmen untuk terus memperluas zona perlindungan dan habitat kedua (second habitat) guna memastikan kelangsungan hidup spesies ikonik Indonesia ini.`,
    image: 'https://images.unsplash.com/photo-1534567153574-2b12153a87f0?auto=format&fit=crop&w=1200&q=80',
    caption: 'Satwa endemik langka di alam liar Ujung Kulon Banten. (Balai TNUK/KemenLHK)',
    breaking: false,
    featured: false,
    popularRank: 5,
    bullets: [
      'Dua ekor anak badak jawa terekam camera trap dalam kondisi sehat',
      'Bukti keberhasilan proteksi habitat ketat di Semenanjung Ujung Kulon',
      'Kerja sama solid tim konservasi dan masyarakat penjaga hutan',
      'Kabar positif perlindungan keanekaragaman hayati nusantara'
    ],
    date: 'Selasa, 29 Sep 2026',
    timeAgo: '2 jam lalu',
    author: 'Wahyu Hidayat',
    authorEmail: 'wahyu@gnn.id',
    editor: 'Tim Sains GNN',
    location: 'Pandeglang, Good News Nusantara',
    likes: 810,
    views: 22800,
    comments: [],
    status: 'publish'
  },
  {
    id: 'gnn-106',
    category: 'EKONOMI',
    subCategory: 'KEMANDIRIAN PANGAN',
    title: 'Petani Milenial Sukabumi Sukses Ekspor 50 Ton Kopi Arabika Specialty ke Pasar Eropa',
    content: `Koperasi petani muda binaan di kawasan lereng Gunung Gede Pangrango, Sukabumi, sukses melepas ekspor perdana 50 ton biji kopi arabika specialty ke Jerman dan Belanda.

Kopi yang dibudidayakan secara agroforestri ramah lingkungan ini berhasil meraih skor cupping 87,5 poin karena profil rasa rempah dan buah tropis yang khas.

Langkah ini membuktikan bahwa generasi muda desa mampu berdaya saing global melalui modernisasi pascapanen dan pemasaran digital tanpa harus meninggalkan kampung halaman.`,
    image: 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=1200&q=80',
    caption: 'Biji kopi arabika berkualitas prima siap dikemas untuk pasar ekspor. (Dokumentasi GNN)',
    breaking: false,
    featured: false,
    bullets: [
      'Petani milenial ekspor 50 ton kopi specialty ke Jerman & Belanda',
      'Raih skor cupping tinggi 87,5 poin dengan metode ramah alam',
      'Meningkatkan taraf hidup ratusan keluarga pekebun lereng gunung',
      'Inspirasi wirausaha agro modern anak bangsa'
    ],
    date: 'Selasa, 29 Sep 2026',
    timeAgo: '3 jam lalu',
    author: 'Rahmat Fadillah',
    authorEmail: 'rahmat@gnn.id',
    editor: 'Desk Ekonomi GNN',
    location: 'Sukabumi, Good News Nusantara',
    likes: 540,
    views: 18700,
    comments: [],
    status: 'publish'
  },
  {
    id: 'gnn-107',
    category: 'TEKNOLOGI',
    subCategory: 'INOVASI PERTANIAN',
    title: 'Peneliti IPB Kembangkan Varietas Padi Amfibi, Tahan Rendaman Banjir dan Tahan Kekeringan',
    content: `Tim peneliti dari Institut Pertanian Bogor (IPB University) meluncurkan varietas padi unggul amfibi hasil pemuliaan genetik tanaman lokal yang mampu beradaptasi pada dua kondisi ekstrem: tahan terendam banjir hingga 14 hari dan tetap berproduksi tinggi di lahan kering minim air.

Uji coba lapangan di Subang dan Karawang menunjukkan produktivitas varietas ini mencapai 8,4 ton gabah kering panen per hektare, melampaui rata-rata padi konvensional.

Inovasi ini menjadi angin segar bagi ketahanan pangan nasional di tengah tantangan perubahan iklim global.`,
    image: 'https://images.unsplash.com/photo-1500937386664-56d1dfef3854?auto=format&fit=crop&w=1200&q=80',
    caption: 'Hamparan sawah padi hijau yang subur di kawasan lumbung padi Jawa Barat. (GNN/Istimewa)',
    breaking: false,
    featured: false,
    bullets: [
      'Varietas padi amfibi tahan rendaman banjir 14 hari & kekeringan',
      'Produktivitas capai 8,4 ton/hektare di uji coba Subang-Karawang',
      'Solusi strategis ketahanan pangan di era perubahan iklim',
      'Karya riset unggulan civitas akademika IPB University'
    ],
    date: 'Selasa, 29 Sep 2026',
    timeAgo: '4 jam lalu',
    author: 'Dewi Anggraini',
    authorEmail: 'dewi@gnn.id',
    editor: 'Tim Sains GNN',
    location: 'Bogor, Good News Nusantara',
    likes: 720,
    views: 20400,
    comments: [],
    status: 'publish'
  }
];

// Initial Users Data
const INITIAL_USERS: User[] = [
  {
    id: 'usr-1',
    username: 'admin',
    email: 'admin@gnn.id',
    name: 'Admin Utama GNN',
    role: 'admin',
    avatar: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
    createdAt: '2026-01-10',
    status: 'active'
  },
  {
    id: 'usr-2',
    username: 'reviewer',
    email: 'reviewer@gnn.id',
    name: 'Redaktur Pelaksana (Reviuwer)',
    role: 'reviewer',
    avatar: 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?auto=format&fit=crop&w=200&q=80',
    createdAt: '2026-02-15',
    status: 'active'
  },
  {
    id: 'usr-3',
    username: 'sahabat',
    email: 'sahabat@gnn.id',
    name: 'Sahabat Penulis GNN',
    role: 'sahabat',
    avatar: 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=200&q=80',
    createdAt: '2026-03-01',
    status: 'active'
  },
  {
    id: 'usr-4',
    username: 'bagus',
    email: 'bagus@gnn.id',
    name: 'Bagus Wicaksono',
    role: 'sahabat',
    avatar: 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=200&q=80',
    createdAt: '2026-03-12',
    status: 'active'
  }
];

// Initial Gallery Data
const INITIAL_GALLERY: GalleryItem[] = [];

// Initial Video Data
const INITIAL_VIDEOS: VideoItem[] = [];


// --- SUPABASE MAPPING & ASYNC DATA HELPERS ---

function mapDbToArticle(row: any): Article {
  return {
    id: String(row.id),
    category: row.category,
    subCategory: row.sub_category || row.subCategory || row.category,
    title: row.title,
    content: row.content,
    image: row.image,
    caption: row.caption || '',
    breaking: !!row.breaking,
    featured: !!row.featured,
    popularRank: row.popular_rank || row.popularRank,
    bullets: Array.isArray(row.bullets) ? row.bullets : [],
    date: row.date || '',
    timeAgo: row.time_ago || row.timeAgo || 'Baru saja',
    author: row.author,
    authorEmail: row.author_email || row.authorEmail || '',
    editor: row.editor || 'Redaksi GNN',
    location: row.location || 'Jakarta, Good News Nusantara',
    keywords: Array.isArray(row.keywords) ? row.keywords : [],
    imageCredit: row.image_credit || row.imageCredit || '',
    coverPosition: row.cover_position || row.coverPosition || '50% 50%',
    coverZoom: typeof row.cover_zoom === 'number' ? row.cover_zoom : 1,
    coverOffsetX: typeof row.cover_offset_x === 'number' ? row.cover_offset_x : 0,
    coverOffsetY: typeof row.cover_offset_y === 'number' ? row.cover_offset_y : 0,
    likes: row.likes || 0,
    views: row.views || 0,
    comments: Array.isArray(row.comments) ? row.comments : [],
    isPhotoGallery: !!(row.is_photo_gallery || row.isPhotoGallery),
    photoCount: row.photo_count || row.photoCount || 0,
    videoDuration: row.video_duration || row.videoDuration || '',
    status: row.status || 'publish',
    createdAt: row.created_at || row.createdAt,
    updatedAt: row.updated_at || row.updatedAt,
  };
}

function mapArticleToDb(art: Article): any {
  return {
    id: art.id,
    category: art.category,
    sub_category: art.subCategory,
    title: art.title,
    content: art.content,
    image: art.image,
    caption: art.caption,
    breaking: !!art.breaking,
    featured: !!art.featured,
    popular_rank: art.popularRank || null,
    bullets: art.bullets || [],
    date: art.date,
    time_ago: art.timeAgo,
    author: art.author,
    author_email: art.authorEmail,
    editor: art.editor,
    location: art.location,
    keywords: art.keywords || [],
    image_credit: art.imageCredit,
    cover_position: art.coverPosition || '50% 50%',
    cover_zoom: art.coverZoom || 1,
    cover_offset_x: art.coverOffsetX || 0,
    cover_offset_y: art.coverOffsetY || 0,
    likes: art.likes || 0,
    views: art.views || 0,
    comments: art.comments || [],
    is_photo_gallery: !!art.isPhotoGallery,
    photo_count: art.photoCount || 0,
    video_duration: art.videoDuration,
    status: art.status || 'publish',
    updated_at: new Date().toISOString(),
  };
}

function loadNews(): Article[] {
  if (fs.existsSync(DB_FILE)) {
    try {
      const data = fs.readFileSync(DB_FILE, 'utf-8');
      const parsed: Article[] = JSON.parse(data);
      if (Array.isArray(parsed) && parsed.length > 0) {
        return parsed.map(a => ({ ...a, status: a.status || 'publish' }));
      }
    } catch (e) {
      console.error('Error loading GNN news DB:', e);
    }
  }
  return INITIAL_ARTICLES.map(a => ({ ...a, status: 'publish' }));
}

function saveNews(articles: Article[]) {
  try {
    fs.writeFileSync(DB_FILE, JSON.stringify(articles, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving GNN news DB:', e);
  }
}

const GNN_ORIGIN_HOST = 'gnn.web.id';
const GNN_ORIGIN_FALLBACK_DNS = 'merapi.vpshosting.id';
const GNN_ORIGIN_URL = 'https://goodnewsnusantara.my.id';
const LIVE_API_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
let liveArticlesCache: { data: Article[]; fetchedAt: number } | null = null;
const liveArticleDetailCache = new Map<string, { data: Article; fetchedAt: number }>();
let merapiIpCache: { ip: string; fetchedAt: number } | null = null;
let gnnSyncBackoffUntil = 0;
const LIVE_CACHE_TTL_MS = 3 * 60 * 1000;
const LIVE_DETAIL_CACHE_TTL_MS = 10 * 60 * 1000;
const LIVE_ERROR_BACKOFF_MS = 5 * 60 * 1000;

function isTlsCertificateError(err: any): boolean {
  const code = err?.cause?.code || err?.code || '';
  return (
    code === 'DEPTH_ZERO_SELF_SIGNED_CERT' ||
    code === 'SELF_SIGNED_CERT_IN_CHAIN' ||
    code === 'UNABLE_TO_VERIFY_LEAF_SIGNATURE' ||
    code === 'CERT_HAS_EXPIRED' ||
    String(err?.cause?.message || err?.message || '').toLowerCase().includes('self-signed certificate')
  );
}

function cleanArticleHtml(raw: string): string {
  if (!raw) return '';
  return raw
    .replace(/<script[\s\S]*?<\/script>/gi, '')
    .replace(/<style[\s\S]*?<\/style>/gi, '')
    .replace(/\sstyle=(?:"[^"]*"|'[^']*')/gi, '')
    .replace(/\sclass=(?:"[^"]*"|'[^']*')/gi, '')
    .replace(/\sdata-[a-z0-9_-]+=(?:"[^"]*"|'[^']*')/gi, '')
    .trim();
}

function isFullArticleContent(text?: string): boolean {
  const clean = (text || '').trim();
  return clean.length >= 350 && !clean.endsWith('...') && !clean.endsWith('…');
}

async function resolveMerapiIp(): Promise<string | null> {
  if (merapiIpCache && Date.now() - merapiIpCache.fetchedAt < 10 * 60 * 1000) {
    return merapiIpCache.ip;
  }
  try {
    const result = await dns.promises.lookup(GNN_ORIGIN_FALLBACK_DNS, { family: 4 });
    if (result?.address) {
      merapiIpCache = { ip: result.address, fetchedAt: Date.now() };
      return result.address;
    }
  } catch {
    // ignore DNS error
  }
  return null;
}

function httpsJsonRequestToIp(
  ip: string,
  pathWithQuery: string,
  options: { method?: 'GET' | 'POST'; body?: Record<string, any>; timeoutMs?: number } = {}
): Promise<any | null> {
  return new Promise((resolve) => {
    const method = options.method || 'GET';
    const timeoutMs = options.timeoutMs || 6000;
    const bodyStr = method === 'POST' && options.body ? JSON.stringify(options.body) : undefined;

    const req = https.request(
      {
        host: ip,
        port: 443,
        path: pathWithQuery,
        method,
        servername: GNN_ORIGIN_HOST,
        rejectUnauthorized: true,
        timeout: timeoutMs,
        headers: {
          Host: GNN_ORIGIN_HOST,
          'User-Agent': LIVE_API_USER_AGENT,
          Accept: 'application/json',
          Origin: GNN_ORIGIN_URL,
          Referer: `${GNN_ORIGIN_URL}/`,
          ...(bodyStr
            ? {
                'Content-Type': 'application/json',
                'Content-Length': String(Buffer.byteLength(bodyStr)),
              }
            : {}),
        },
      },
      (res) => {
        if (!res.statusCode || res.statusCode < 200 || res.statusCode >= 300) {
          res.resume();
          return resolve(null);
        }
        const contentType = String(res.headers['content-type'] || '');
        if (!contentType.toLowerCase().includes('application/json')) {
          res.resume();
          return resolve(null);
        }
        const chunks: Buffer[] = [];
        res.on('data', (chunk) => chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk)));
        res.on('end', () => {
          try {
            const parsed = JSON.parse(Buffer.concat(chunks).toString('utf8'));
            resolve(parsed);
          } catch {
            resolve(null);
          }
        });
      }
    );

    req.on('timeout', () => {
      req.destroy();
      resolve(null);
    });
    req.on('error', () => resolve(null));
    if (bodyStr) req.write(bodyStr);
    req.end();
  });
}

async function requestGnnOriginJson(
  apiPath: string,
  params: Record<string, string | number>,
  options: { method?: 'GET' | 'POST'; body?: Record<string, any>; timeoutMs?: number } = {}
): Promise<any | null> {
  const method = options.method || 'GET';
  const timeoutMs = options.timeoutMs || 6000;
  const search = new URLSearchParams();
  for (const [k, v] of Object.entries(params)) {
    search.set(k, String(v));
  }
  const pathWithQuery = `${apiPath}?${search.toString()}`;

  // 1. Coba fetch standar ke https://gnn.web.id
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeoutMs);
  try {
    const fetchInit: RequestInit = {
      method,
      headers: {
        'User-Agent': LIVE_API_USER_AGENT,
        Accept: 'application/json',
        Origin: GNN_ORIGIN_URL,
        Referer: `${GNN_ORIGIN_URL}/`,
        ...(method === 'POST' && options.body ? { 'Content-Type': 'application/json' } : {}),
      },
      signal: controller.signal,
    };
    if (method === 'POST' && options.body) {
      fetchInit.body = JSON.stringify(options.body);
    }
    const response = await fetch(`https://${GNN_ORIGIN_HOST}${pathWithQuery}`, fetchInit);
    if (response.ok) {
      const contentType = response.headers.get('content-type') || '';
      if (contentType.toLowerCase().includes('application/json')) {
        return await response.json();
      }
    }
  } catch (e: any) {
    if (isTlsCertificateError(e)) {
      return null;
    }
    // Lanjut ke fallback DNS merapi.vpshosting.id dengan verifikasi TLS ketat
  } finally {
    clearTimeout(timer);
  }

  // 2. Jika DNS gnn.web.id gagal di container, resolve IP merapi.vpshosting.id
  // dengan SNI servername: gnn.web.id dan rejectUnauthorized: true (sertifikat Let's Encrypt asli)
  const ip = await resolveMerapiIp();
  if (!ip) return null;
  return await httpsJsonRequestToIp(ip, pathWithQuery, options);
}

function mapSyncComment(c: any, idx = 0) {
  return {
    id: String(c?.id || `c-sync-${Date.now()}-${idx}`),
    user: String(c?.name || c?.user || c?.author || 'Anonim'),
    text: String(c?.content || c?.text || c?.comment || ''),
    time: String(c?.time || c?.time_ago || c?.created_at || 'Terkini'),
  };
}

function normalizeCoverUrl(rawImage: string, id: string): string {
  const trimmed = (rawImage || '').trim();
  const coverMatch = trimmed.match(/https?:\/\/(?:gents\.my\.id|gnn\.web\.id)\/api\/cover\.php\?id=([^&\s]+)/i);
  if (coverMatch) {
    return `/api/cover?id=${encodeURIComponent(decodeURIComponent(coverMatch[1]))}`;
  }
  if (trimmed.startsWith('/api/cover?id=')) {
    return trimmed;
  }
  if (trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
    return trimmed;
  }
  if (id.startsWith('gnn-')) {
    return `/api/cover?id=${encodeURIComponent(id)}`;
  }
  return trimmed || `/api/cover?id=${encodeURIComponent(id)}`;
}

const coverImageCache = new Map<string, { buf: Buffer; contentType: string; fetchedAt: number }>();
const COVER_CACHE_TTL_MS = 15 * 60 * 1000;
const COVER_CACHE_MAX = 120;

function fetchBinaryFromIp(ip: string, pathWithQuery: string, timeoutMs = 7000): Promise<{ buf: Buffer; contentType: string } | null> {
  return new Promise((resolve) => {
    const req = https.request(
      {
        host: ip,
        port: 443,
        path: pathWithQuery,
        method: 'GET',
        servername: GNN_ORIGIN_HOST,
        rejectUnauthorized: true,
        timeout: timeoutMs,
        headers: {
          Host: GNN_ORIGIN_HOST,
          'User-Agent': LIVE_API_USER_AGENT,
          Accept: 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
          Referer: `${GNN_ORIGIN_URL}/`,
        },
      },
      (res) => {
        if (!res.statusCode || res.statusCode < 200 || res.statusCode >= 300) {
          res.resume();
          return resolve(null);
        }
        const contentType = String(res.headers['content-type'] || '');
        if (!contentType.toLowerCase().startsWith('image/')) {
          res.resume();
          return resolve(null);
        }
        const chunks: Buffer[] = [];
        res.on('data', (chunk) => chunks.push(Buffer.isBuffer(chunk) ? chunk : Buffer.from(chunk)));
        res.on('end', () => resolve({ buf: Buffer.concat(chunks), contentType }));
      }
    );
    req.on('timeout', () => {
      req.destroy();
      resolve(null);
    });
    req.on('error', () => resolve(null));
    req.end();
  });
}

async function fetchCoverImageBuffer(id: string): Promise<{ buf: Buffer; contentType: string } | null> {
  const cached = coverImageCache.get(id);
  if (cached && Date.now() - cached.fetchedAt < COVER_CACHE_TTL_MS) {
    return { buf: cached.buf, contentType: cached.contentType };
  }

  const pathWithQuery = `/api/cover.php?id=${encodeURIComponent(id)}`;
  let result: { buf: Buffer; contentType: string } | null = null;

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 5000);
  try {
    const res = await fetch(`https://${GNN_ORIGIN_HOST}${pathWithQuery}`, {
      headers: {
        'User-Agent': LIVE_API_USER_AGENT,
        Accept: 'image/avif,image/webp,image/apng,image/*,*/*;q=0.8',
        Referer: `${GNN_ORIGIN_URL}/`,
      },
      signal: controller.signal,
    });
    if (res.ok) {
      const contentType = res.headers.get('content-type') || '';
      if (contentType.toLowerCase().startsWith('image/')) {
        const arr = await res.arrayBuffer();
        result = { buf: Buffer.from(arr), contentType };
      }
    }
  } catch (e: any) {
    if (isTlsCertificateError(e)) {
      return null;
    }
  } finally {
    clearTimeout(timer);
  }

  if (!result) {
    const ip = await resolveMerapiIp();
    if (ip) {
      result = await fetchBinaryFromIp(ip, pathWithQuery, 7000);
    }
  }

  if (result && result.buf.length > 0) {
    if (coverImageCache.size >= COVER_CACHE_MAX) {
      const firstKey = coverImageCache.keys().next().value;
      if (firstKey) coverImageCache.delete(firstKey);
    }
    coverImageCache.set(id, { ...result, fetchedAt: Date.now() });
  }
  return result;
}

function mapLiveApiToArticle(row: any, idx = 0): Article {
  const id = String(row.id || row.slug || `gnn-${Date.now()}-${idx}`);
  const rawImage = typeof row.image === 'string' ? row.image.trim() : '';
  const image = normalizeCoverUrl(rawImage, id);
  const rawTags = Array.isArray(row.tags)
    ? row.tags
    : typeof row.tags === 'string' && row.tags.trim()
    ? row.tags.split(',').map((t: string) => t.trim()).filter(Boolean)
    : [];
  const rawComments = Array.isArray(row.comments) ? row.comments.map((c: any, i: number) => mapSyncComment(c, i)) : [];
  const rawContent = String(row.content || row.full_content || row.body || row.summary || '');
  const content = cleanArticleHtml(rawContent);

  return {
    id,
    category: String(row.category || 'NASIONAL').toUpperCase() as any,
    subCategory: row.sub_category || row.subCategory || 'TERKINI',
    title: row.title || '',
    content,
    image,
    caption: row.caption || '',
    breaking: idx < 3,
    featured: idx === 0,
    popularRank: idx < 5 ? idx + 1 : undefined,
    bullets: Array.isArray(row.bullets) ? row.bullets : [],
    date: row.date || '',
    timeAgo: row.time_ago || row.timeAgo || row.date || 'Terkini',
    author: row.author || 'Redaksi GNN',
    authorEmail: row.author_email || row.authorEmail || '',
    editor: row.editor || 'Tim Redaksi GNN',
    location: row.location || 'Indonesia',
    keywords: rawTags,
    imageCredit: row.image_credit || row.imageCredit || '',
    likes: Number(row.likes || 0),
    views: Number(row.views || row.reads || 0),
    comments: rawComments,
    status: (row.status || 'publish') as any,
    createdAt: row.created_at || row.createdAt,
  };
}

async function fetchGnnSyncJson(
  params: Record<string, string | number>,
  options: { method?: 'GET' | 'POST'; body?: Record<string, any>; timeoutMs?: number } = {}
): Promise<any | null> {
  if (Date.now() < gnnSyncBackoffUntil) {
    return null;
  }

  const payload = await requestGnnOriginJson('/api/gnn_sync.php', params, options);
  if (!payload || payload.ok === false || payload.err) {
    gnnSyncBackoffUntil = Date.now() + LIVE_ERROR_BACKOFF_MS;
    return null;
  }
  gnnSyncBackoffUntil = 0;
  return payload;
}

async function fetchLiveArticlesFromApi(limit = 50, offset = 0, category = ''): Promise<Article[]> {
  const isDefaultQuery = offset === 0 && !category;
  if (
    isDefaultQuery &&
    liveArticlesCache &&
    Date.now() - liveArticlesCache.fetchedAt < LIVE_CACHE_TTL_MS &&
    liveArticlesCache.data.length > 0
  ) {
    return liveArticlesCache.data;
  }

  // 1. Utamakan /api/articles.php di gnn.web.id (sertifikat Let's Encrypt valid)
  let payload = await requestGnnOriginJson(
    '/api/articles.php',
    { limit, ...(offset > 0 ? { offset } : {}), ...(category ? { category } : {}) },
    { method: 'GET', timeoutMs: 6000 }
  );

  // 2. Fallback ke gnn_sync.php bila articles.php tidak merespons
  if (!payload) {
    payload = await fetchGnnSyncJson(
      { action: 'articles', limit, offset, category },
      { method: 'GET', timeoutMs: 5000 }
    );
  }

  if (!payload) {
    return isDefaultQuery ? liveArticlesCache?.data || [] : [];
  }

  const rows = Array.isArray(payload?.data)
    ? payload.data
    : Array.isArray(payload?.articles)
    ? payload.articles
    : Array.isArray(payload)
    ? payload
    : [];
  if (rows.length === 0) return isDefaultQuery ? liveArticlesCache?.data || [] : [];

  const mapped = rows.map((row: any, idx: number) => mapLiveApiToArticle(row, idx));
  if (isDefaultQuery) {
    liveArticlesCache = { data: mapped, fetchedAt: Date.now() };
  }
  return mapped;
}

async function fetchLiveArticleDetailFromApi(idOrSlug: string, isSlug = false): Promise<Article | null> {
  const cached = liveArticleDetailCache.get(idOrSlug);
  if (cached && Date.now() - cached.fetchedAt < LIVE_DETAIL_CACHE_TTL_MS && isFullArticleContent(cached.data.content)) {
    return cached.data;
  }

  // 1. Utamakan /api/articles.php?id=... (mengembalikan konten lengkap HTML)
  let payload = await requestGnnOriginJson(
    '/api/articles.php',
    isSlug ? { slug: idOrSlug } : { id: idOrSlug },
    { method: 'GET', timeoutMs: 6000 }
  );

  let row = payload
    ? Array.isArray(payload?.data)
      ? payload.data[0]
      : payload?.article || payload?.data || payload
    : null;

  // 2. Jika belum lengkap atau gagal, coba gnn_sync.php?action=article
  if (!row || !isFullArticleContent(String(row?.content || row?.full_content || row?.body || ''))) {
    const syncPayload = await fetchGnnSyncJson(
      {
        action: 'article',
        ...(isSlug ? { slug: idOrSlug } : { id: idOrSlug }),
      },
      { method: 'GET', timeoutMs: 4500 }
    );
    if (syncPayload) {
      const syncRow = Array.isArray(syncPayload?.data)
        ? syncPayload.data[0]
        : syncPayload?.article || syncPayload?.data || syncPayload;
      if (syncRow && (syncRow.id || syncRow.slug || syncRow.title)) {
        row = {
          ...(row || {}),
          ...syncRow,
          comments: Array.isArray(syncPayload?.comments)
            ? syncPayload.comments
            : Array.isArray(syncRow?.comments)
            ? syncRow.comments
            : row?.comments || [],
        };
        payload = syncPayload;
      }
    }
  }

  if (!row || (!row.id && !row.slug && !row.title)) return null;

  const mergedComments = Array.isArray(payload?.comments)
    ? payload.comments
    : Array.isArray(row?.comments)
    ? row.comments
    : [];
  const mapped = mapLiveApiToArticle({ ...row, comments: mergedComments }, 0);
  if (isFullArticleContent(mapped.content)) {
    liveArticleDetailCache.set(idOrSlug, { data: mapped, fetchedAt: Date.now() });
    if (mapped.id !== idOrSlug) {
      liveArticleDetailCache.set(mapped.id, { data: mapped, fetchedAt: Date.now() });
    }
  }
  return mapped;
}

async function syncArticleReadToGnn(articleId: string): Promise<number | null> {
  const payload = await fetchGnnSyncJson(
    {
      action: 'read',
      article_id: articleId,
    },
    { method: 'POST', body: { article_id: articleId }, timeoutMs: 4000 }
  );
  if (!payload) return null;
  const count = Number(payload?.views ?? payload?.reads ?? payload?.data?.views ?? NaN);
  return Number.isFinite(count) ? count : null;
}

async function syncArticleLikeToGnn(articleId: string): Promise<number | null> {
  const payload = await fetchGnnSyncJson(
    { action: 'like' },
    { method: 'POST', body: { article_id: articleId }, timeoutMs: 4000 }
  );
  if (!payload) return null;
  const count = Number(payload?.likes ?? payload?.data?.likes ?? NaN);
  return Number.isFinite(count) ? count : null;
}

async function syncArticleCommentToGnn(articleId: string, name: string, content: string): Promise<boolean> {
  const payload = await fetchGnnSyncJson(
    { action: 'comment' },
    { method: 'POST', body: { article_id: articleId, name, content }, timeoutMs: 4500 }
  );
  return Boolean(payload && payload.success !== false && payload.ok !== false);
}

async function loadNewsAsync(): Promise<Article[]> {
  const dummyIds = new Set(INITIAL_ARTICLES.map((a) => a.id));
  const liveArticles = await fetchLiveArticlesFromApi(50);

  if (liveArticles.length > 0) {
    const localAll = loadNews();
    const localById = new Map(localAll.map((a) => [a.id, a]));
    const localCustom = localAll.filter((a) => !dummyIds.has(a.id));
    const mergedLive = liveArticles.map((art) => {
      const existing = localById.get(art.id);
      if (existing && !isFullArticleContent(art.content) && isFullArticleContent(existing.content)) {
        return {
          ...art,
          content: existing.content,
          bullets: existing.bullets?.length ? existing.bullets : art.bullets,
          comments: existing.comments?.length ? existing.comments : art.comments,
        };
      }
      return art;
    });
    const liveIds = new Set(mergedLive.map((a) => a.id));
    const combined = [
      ...mergedLive,
      ...localCustom.filter((a) => !liveIds.has(a.id)),
    ];
    saveNews(combined);
    return combined;
  }

  try {
    const { data, error } = await supabase.from('articles').select('*').order('created_at', { ascending: false });
    if (!error && Array.isArray(data) && data.length > 0) {
      const dbArticles = data.map(mapDbToArticle);
      const localArticles = loadNews();
      const dbIds = new Set(dbArticles.map(a => a.id));
      const combined = [...dbArticles, ...localArticles.filter(a => !dbIds.has(a.id))];
      saveNews(combined);
      return combined;
    }
  } catch (e) {
    console.warn('Supabase articles fetch fallback to local DB:', e);
  }
  return loadNews();
}

async function saveNewsItemAsync(article: Article): Promise<void> {
  const current = loadNews();
  const idx = current.findIndex(a => a.id === article.id);
  let updatedList = [...current];
  if (idx !== -1) updatedList[idx] = article;
  else updatedList.unshift(article);
  saveNews(updatedList);

  try {
    const dbRow = mapArticleToDb(article);
    await supabase.from('articles').upsert(dbRow);
  } catch (e) {
    console.error('Error syncing article to Supabase:', e);
  }
}

async function deleteNewsItemAsync(id: string): Promise<void> {
  saveNews(loadNews().filter(a => a.id !== id));
  try {
    await supabase.from('articles').delete().eq('id', id);
  } catch (e) {
    console.error('Error deleting article from Supabase:', e);
  }
}

// User Sync Helpers
function mapDbToUser(row: any): User {
  return {
    id: String(row.id),
    username: row.username,
    email: row.email,
    name: row.name,
    role: row.role || 'sahabat',
    password: row.password,
    avatar: row.avatar,
    createdAt: row.created_at || row.createdAt,
    status: row.status || 'active',
  };
}

function mapUserToDb(u: User): any {
  return {
    id: u.id,
    username: u.username,
    email: u.email,
    name: u.name,
    role: u.role,
    password: u.password,
    avatar: u.avatar,
    status: u.status || 'active',
  };
}

function loadUsers(): User[] {
  if (fs.existsSync(USERS_DB_FILE)) {
    try {
      return JSON.parse(fs.readFileSync(USERS_DB_FILE, 'utf-8'));
    } catch (e) {
      console.error('Error loading users DB:', e);
    }
  }
  return INITIAL_USERS;
}

function saveUsers(users: User[]) {
  try {
    fs.writeFileSync(USERS_DB_FILE, JSON.stringify(users, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving users DB:', e);
  }
}

async function loadUsersAsync(): Promise<User[]> {
  try {
    const { data, error } = await supabase.from('users').select('*');
    if (!error && Array.isArray(data) && data.length > 0) {
      saveUsers(data.map(mapDbToUser));
      return data.map(mapDbToUser);
    }
  } catch (e) {
    console.warn('Supabase users fetch fallback to local DB:', e);
  }
  return loadUsers();
}

async function saveUserAsync(user: User): Promise<void> {
  const current = loadUsers();
  const idx = current.findIndex(u => u.id === user.id);
  let updated = [...current];
  if (idx !== -1) updated[idx] = user;
  else updated.push(user);
  saveUsers(updated);

  try {
    await supabase.from('users').upsert(mapUserToDb(user));
  } catch (e) {
    console.error('Error syncing user to Supabase:', e);
  }
}

async function deleteUserAsync(id: string): Promise<void> {
  saveUsers(loadUsers().filter(u => u.id !== id));
  try {
    await supabase.from('users').delete().eq('id', id);
  } catch (e) {
    console.error('Error deleting user from Supabase:', e);
  }
}

// Gallery Sync Helpers
function mapDbToGallery(row: any): GalleryItem {
  return {
    id: String(row.id),
    title: row.title,
    imageUrl: row.image_url || row.imageUrl,
    fileSizeKb: row.file_size_kb || row.fileSizeKb || 0,
    caption: row.caption,
    author: row.author,
    authorEmail: row.author_email || row.authorEmail,
    date: row.date,
    usedCount: row.used_count || row.usedCount || 0,
  };
}

function mapGalleryToDb(g: GalleryItem): any {
  return {
    id: g.id,
    title: g.title,
    image_url: g.imageUrl,
    file_size_kb: g.fileSizeKb,
    caption: g.caption,
    author: g.author,
    author_email: g.authorEmail,
    date: g.date,
    used_count: g.usedCount || 0,
  };
}

function loadGallery(): GalleryItem[] {
  if (fs.existsSync(GALLERY_DB_FILE)) {
    try {
      return JSON.parse(fs.readFileSync(GALLERY_DB_FILE, 'utf-8'));
    } catch (e) {
      console.error('Error loading gallery DB:', e);
    }
  }
  return INITIAL_GALLERY;
}

function saveGallery(items: GalleryItem[]) {
  try {
    fs.writeFileSync(GALLERY_DB_FILE, JSON.stringify(items, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving gallery DB:', e);
  }
}

async function loadGalleryAsync(): Promise<GalleryItem[]> {
  try {
    const { data, error } = await supabase.from('gallery').select('*');
    if (!error && Array.isArray(data)) {
      saveGallery(data.map(mapDbToGallery));
      return data.map(mapDbToGallery);
    }
  } catch (e) {
    console.warn('Supabase gallery fetch fallback to local DB:', e);
  }
  return loadGallery();
}

async function saveGalleryAsync(item: GalleryItem): Promise<void> {
  const current = loadGallery();
  const idx = current.findIndex(g => g.id === item.id);
  let updated = [...current];
  if (idx !== -1) updated[idx] = item;
  else updated.unshift(item);
  saveGallery(updated);

  try {
    await supabase.from('gallery').upsert(mapGalleryToDb(item));
  } catch (e) {
    console.error('Error syncing gallery to Supabase:', e);
  }
}

async function deleteGalleryAsync(id: string): Promise<void> {
  saveGallery(loadGallery().filter(g => g.id !== id));
  try {
    await supabase.from('gallery').delete().eq('id', id);
  } catch (e) {
    console.error('Error deleting gallery item from Supabase:', e);
  }
}

// Video Sync Helpers
function mapDbToVideo(row: any): VideoItem {
  return {
    id: String(row.id),
    title: row.title,
    youtubeUrl: row.youtube_url || row.youtubeUrl,
    youtubeId: row.youtube_id || row.youtubeId,
    description: row.description,
    category: row.category,
    subCategory: row.sub_category || row.subCategory,
    author: row.author,
    authorEmail: row.author_email || row.authorEmail,
    date: row.date,
    duration: row.duration,
  };
}

function mapVideoToDb(v: VideoItem): any {
  return {
    id: v.id,
    title: v.title,
    youtube_url: v.youtubeUrl,
    youtube_id: v.youtubeId,
    description: v.description,
    category: v.category,
    sub_category: v.subCategory,
    author: v.author,
    author_email: v.authorEmail,
    date: v.date,
    duration: v.duration,
  };
}

function loadVideos(): VideoItem[] {
  if (fs.existsSync(VIDEOS_DB_FILE)) {
    try {
      return JSON.parse(fs.readFileSync(VIDEOS_DB_FILE, 'utf-8'));
    } catch (e) {
      console.error('Error loading videos DB:', e);
    }
  }
  return INITIAL_VIDEOS;
}

function saveVideos(items: VideoItem[]) {
  try {
    fs.writeFileSync(VIDEOS_DB_FILE, JSON.stringify(items, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving videos DB:', e);
  }
}

async function loadVideosAsync(): Promise<VideoItem[]> {
  try {
    const { data, error } = await supabase.from('videos').select('*');
    if (!error && Array.isArray(data)) {
      saveVideos(data.map(mapDbToVideo));
      return data.map(mapDbToVideo);
    }
  } catch (e) {
    console.warn('Supabase videos fetch fallback to local DB:', e);
  }
  return loadVideos();
}

async function saveVideoAsync(item: VideoItem): Promise<void> {
  const current = loadVideos();
  const idx = current.findIndex(v => v.id === item.id);
  let updated = [...current];
  if (idx !== -1) updated[idx] = item;
  else updated.unshift(item);
  saveVideos(updated);

  try {
    await supabase.from('videos').upsert(mapVideoToDb(item));
  } catch (e) {
    console.error('Error syncing video to Supabase:', e);
  }
}

// Topics DB Helpers
function loadTopics(): Topic[] {
  try {
    if (fs.existsSync(TOPICS_DB_FILE)) {
      return JSON.parse(fs.readFileSync(TOPICS_DB_FILE, 'utf-8'));
    }
  } catch (e) {
    console.error('Error loading topics DB:', e);
  }
  return [];
}

function saveTopics(topics: Topic[]) {
  try {
    fs.writeFileSync(TOPICS_DB_FILE, JSON.stringify(topics, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving topics DB:', e);
  }
}

// Feeds DB Helpers
function loadFeeds(): FeedItem[] {
  try {
    if (fs.existsSync(FEEDS_DB_FILE)) {
      return JSON.parse(fs.readFileSync(FEEDS_DB_FILE, 'utf-8'));
    }
  } catch (e) {
    console.error('Error loading feeds DB:', e);
  }
  return [];
}

function saveFeeds(feeds: FeedItem[]) {
  try {
    fs.writeFileSync(FEEDS_DB_FILE, JSON.stringify(feeds, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving feeds DB:', e);
  }
}

// Reports DB Helpers
function loadReports(): FeedReport[] {
  try {
    if (fs.existsSync(REPORTS_DB_FILE)) {
      return JSON.parse(fs.readFileSync(REPORTS_DB_FILE, 'utf-8'));
    }
  } catch (e) {
    console.error('Error loading reports DB:', e);
  }
  return [];
}

function saveReports(reports: FeedReport[]) {
  try {
    fs.writeFileSync(REPORTS_DB_FILE, JSON.stringify(reports, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving reports DB:', e);
  }
}

// Gentsight Members DB Helpers
function loadGentsightMembers(): GentsightMember[] {
  try {
    if (fs.existsSync(GENTSIGHT_MEMBERS_DB_FILE)) {
      return JSON.parse(fs.readFileSync(GENTSIGHT_MEMBERS_DB_FILE, 'utf-8'));
    }
  } catch (e) {
    console.error('Error loading gentsight members DB:', e);
  }
  return [];
}

function saveGentsightMembers(members: GentsightMember[]) {
  try {
    fs.writeFileSync(GENTSIGHT_MEMBERS_DB_FILE, JSON.stringify(members, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving gentsight members DB:', e);
  }
}

// Gentsight Projects DB Helpers
function loadGentsightProjects(): GentsightProject[] {
  try {
    if (fs.existsSync(GENTSIGHT_PROJECTS_DB_FILE)) {
      return JSON.parse(fs.readFileSync(GENTSIGHT_PROJECTS_DB_FILE, 'utf-8'));
    }
  } catch (e) {
    console.error('Error loading gentsight projects DB:', e);
  }
  return [];
}

function saveGentsightProjects(projects: GentsightProject[]) {
  try {
    fs.writeFileSync(GENTSIGHT_PROJECTS_DB_FILE, JSON.stringify(projects, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving gentsight projects DB:', e);
  }
}

// Gentsight Commissions DB Helpers
function loadGentsightCommissions(): GentsightReferralCommission[] {
  try {
    if (fs.existsSync(GENTSIGHT_COMMISSIONS_DB_FILE)) {
      return JSON.parse(fs.readFileSync(GENTSIGHT_COMMISSIONS_DB_FILE, 'utf-8'));
    }
  } catch (e) {
    console.error('Error loading gentsight commissions DB:', e);
  }
  return [];
}

function saveGentsightCommissions(commissions: GentsightReferralCommission[]) {
  try {
    fs.writeFileSync(GENTSIGHT_COMMISSIONS_DB_FILE, JSON.stringify(commissions, null, 2), 'utf-8');
  } catch (e) {
    console.error('Error saving gentsight commissions DB:', e);
  }
}

async function deleteVideoAsync(id: string): Promise<void> {
  saveVideos(loadVideos().filter(v => v.id !== id));
  try {
    await supabase.from('videos').delete().eq('id', id);
  } catch (e) {
    console.error('Error deleting video item from Supabase:', e);
  }
}

if (!fs.existsSync(DB_FILE)) saveNews(INITIAL_ARTICLES.map(a => ({ ...a, status: 'publish' })));
if (!fs.existsSync(USERS_DB_FILE)) saveUsers(INITIAL_USERS);
if (!fs.existsSync(GALLERY_DB_FILE)) saveGallery(INITIAL_GALLERY);
if (!fs.existsSync(VIDEOS_DB_FILE)) saveVideos(INITIAL_VIDEOS);


// Trending hashtags on Good News Nusantara
const TRENDING_TOPICS = [
  '#KabarBaikNusantara',
  '#GoodNewsNusantara',
  '#BanggaBuatanIndonesia',
  '#ReogUNESCO',
  '#InovasiAnakBangsa',
  '#PenglipuranBali',
  '#BadakJawaLahir',
  '#PadiAmfibiIPB'
];

// GNN Multimedia & Podcast Schedule
const LIVE_SCHEDULE = [
  { time: '10:00 - 11:30', program: 'GNN Podcast: Kabar Baik Nusantara', host: 'Redaksi GNN', isLive: true },
  { time: '13:00 - 14:00', program: 'Inspirasi Anak Negeri: Baterai Hijau', host: 'Redaksi GNN', isLive: false },
  { time: '16:00 - 17:00', program: 'Jelajah Pusaka & Budaya Nusantara', host: 'Tim Budaya GNN', isLive: false },
  { time: '19:00 - 20:30', program: 'Kilas Kabar Baik Pekan Ini', host: 'Fadhil Al Anshori', isLive: false }
];

// --- ROUTES ---

// Supabase Connection Status
app.get('/api/supabase/status', async (req, res) => {
  try {
    const { data, error } = await supabase.from('articles').select('count', { count: 'exact', head: true });
    if (error && error.code !== 'PGRST116') {
      return res.json({
        success: true,
        connected: true,
        supabaseUrl,
        message: 'Connected to Supabase. Table query response: ' + error.message,
        error: error
      });
    }
    res.json({
      success: true,
      connected: true,
      supabaseUrl,
      message: 'Supabase client is connected and active!'
    });
  } catch (err: any) {
    res.status(500).json({
      success: false,
      connected: false,
      message: err?.message || 'Error connecting to Supabase'
    });
  }
});


// 0. Cover Image Proxy (avoids OpsShield block on gents.my.id/api/cover.php)
app.get('/api/cover', async (req, res) => {
  const id = String(req.query.id || '').trim();
  if (!id || !/^[a-zA-Z0-9._-]+$/.test(id)) {
    return res.status(400).send('Invalid cover id');
  }
  try {
    const img = await fetchCoverImageBuffer(id);
    if (!img) {
      return res.status(404).send('Cover not found');
    }
    res.setHeader('Content-Type', img.contentType);
    res.setHeader('Cache-Control', 'public, max-age=86400, stale-while-revalidate=604800');
    return res.send(img.buf);
  } catch {
    return res.status(502).send('Cover unavailable');
  }
});

// 1. Get articles (supports ?status=publish|review|draft & ?authorEmail=...)
app.get('/api/news', async (req, res) => {
  try {
    const { status, authorEmail, role, category, page, limit } = req.query;
    let articles: Article[] = await Promise.race([
      loadNewsAsync(),
      new Promise<Article[]>((resolve) => setTimeout(() => resolve(loadNews()), 3500)),
    ]);

    if (status) {
      const targetStatus = String(status).toLowerCase();
      articles = articles.filter(a => (a.status || 'publish').toLowerCase() === targetStatus);
    }
    if (category && String(category).toUpperCase() !== 'SEMUA') {
      const targetCat = String(category).toUpperCase();
      articles = articles.filter(a => (a.category || '').toUpperCase() === targetCat);
    }

    // Sahabat access filter: if requested by sahabat role or specified authorEmail
    if (role === 'sahabat' && authorEmail) {
      articles = articles.filter(a => a.authorEmail === authorEmail || a.author?.toLowerCase().includes((authorEmail as string).split('@')[0]));
    }

    if (page || limit) {
      const lim = Math.max(1, parseInt(String(limit || '20'), 10) || 20);
      const pg = Math.max(1, parseInt(String(page || '1'), 10) || 1);
      const offset = (pg - 1) * lim;
      articles = articles.slice(offset, offset + lim);
    }

    const normalized = articles.map((a) => ({
      ...a,
      image: normalizeCoverUrl(a.image, a.id),
    }));

    return res.json({
      success: true,
      data: normalized,
      trendingTopics: TRENDING_TOPICS,
      liveSchedule: LIVE_SCHEDULE
    });
  } catch (err) {
    console.error('Error serving /api/news:', err);
    return res.json({
      success: true,
      data: loadNews().map((a) => ({
        ...a,
        image: normalizeCoverUrl(a.image, a.id),
      })),
      trendingTopics: TRENDING_TOPICS,
      liveSchedule: LIVE_SCHEDULE
    });
  }
});

// 1b. Get single article detail (full content + bullets + comments)
app.get('/api/news/:id', async (req, res) => {
  const { id } = req.params;
  const isSlug = req.query?.by === 'slug';
  try {
    const liveDetail = await fetchLiveArticleDetailFromApi(id, isSlug);
    if (liveDetail) {
      return res.json({
        success: true,
        data: { ...liveDetail, image: normalizeCoverUrl(liveDetail.image, liveDetail.id) },
      });
    }
    const articles = await loadNewsAsync();
    const found = articles.find((a) => a.id === id || slugify(a.title) === id);
    if (!found) {
      return res.status(404).json({ success: false, message: 'Artikel tidak ditemukan.' });
    }
    return res.json({
      success: true,
      data: { ...found, image: normalizeCoverUrl(found.image, found.id) },
    });
  } catch (err) {
    const found = loadNews().find((a) => a.id === id || slugify(a.title) === id);
    if (!found) {
      return res.status(404).json({ success: false, message: 'Artikel tidak ditemukan.' });
    }
    return res.json({
      success: true,
      data: { ...found, image: normalizeCoverUrl(found.image, found.id) },
    });
  }
});

// 1c. Increment read count (syncs to gnn_sync.php?action=read)
async function handleArticleRead(req: express.Request, res: express.Response) {
  const id = String(req.params.id || req.query.article_id || req.body?.article_id || '').trim();
  if (!id) {
    return res.status(400).json({ success: false, message: 'ID artikel wajib diisi.' });
  }
  try {
    const syncedViews = await syncArticleReadToGnn(id);
    const articles = await loadNewsAsync();
    const article = articles.find((a) => a.id === id || slugify(a.title) === id);
    if (article) {
      article.views = syncedViews !== null ? syncedViews : (article.views || 0) + 1;
      await saveNewsItemAsync(article);
      return res.json({ success: true, views: article.views });
    }
    return res.json({ success: true, views: syncedViews ?? 1 });
  } catch {
    return res.json({ success: false });
  }
}

app.get('/api/news/:id/read', handleArticleRead);
app.post('/api/news/:id/read', handleArticleRead);

// 2. Create article with workflow status
app.post('/api/news', async (req, res) => {
  const { title, content, category, subCategory, image, caption, author, authorEmail, editor, breaking, bullets, status } = req.body;

  if (!title || !content || !category) {
    return res.status(400).json({ success: false, message: 'Judul, konten, dan kategori wajib diisi.' });
  }

  const newArticle: Article = {
    id: 'gnn-' + Date.now(),
    title,
    content,
    category: category.toUpperCase(),
    subCategory: (subCategory || category).toUpperCase(),
    image: image || 'https://images.unsplash.com/photo-1585829365295-ab7cd400c167?auto=format&fit=crop&w=1000&q=80',
    caption: caption || `Ilustrasi liputan ${title}. (Good News Nusantara)`,
    breaking: !!breaking,
    featured: false,
    bullets: Array.isArray(bullets) && bullets.length > 0 ? bullets : [
      title.substring(0, 75),
      'Liputan mendalam dan terverifikasi redaksi Good News Nusantara',
      'Baca ulasan komprehensif di portal GoodNewsNusantara.com'
    ],
    date: new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }),
    timeAgo: 'Baru saja',
    author: author || 'Redaksi Good News Nusantara',
    authorEmail: authorEmail || 'admin@gnn.id',
    editor: editor || 'Desk Redaksi',
    location: 'Jakarta, Good News Nusantara',
    likes: 0,
    views: 1,
    comments: [],
    status: status || 'draft',
    createdAt: new Date().toISOString(),
    updatedAt: new Date().toISOString()
  };

  await saveNewsItemAsync(newArticle);

  // Otomatis buatkan postingan Feed tautan artikel jika status = publish
  if (newArticle.status === 'publish') {
    try {
      const feeds = loadFeeds();
      const authorUsername = (authorEmail || '').split('@')[0].toLowerCase() || slugify(author || 'redaksi');
      const catSlug = slugify(newArticle.category || 'berita');
      const titleSlug = slugify(newArticle.title || newArticle.id);
      const articleUrl = `/${catSlug}/${titleSlug}`;

      const feedPost: Feed = {
        id: 'gent-art-' + Date.now(),
        type: 'article',
        author: newArticle.author || 'Redaksi Good News Nusantara',
        author_username: authorUsername,
        author_avatar: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
        author_role: 'sahabat',
        content: `Mempublikasikan artikel baru: "${newArticle.title}"`,
        topic_name: newArticle.category,
        article_id: newArticle.id,
        article_title: newArticle.title,
        article_image: newArticle.image,
        article_category: newArticle.category,
        article_url: articleUrl,
        likes: [],
        reposts: [],
        reply_count: 0,
        status: 'active',
        created_at: new Date().toISOString()
      };

      feeds.unshift(feedPost);
      saveFeeds(feeds);
    } catch (e) {
      console.error('Error auto-creating feed for article:', e);
    }
  }

  res.json({ success: true, data: newArticle });
});

// Helper: Hapus semua feed & komentar yang terhubung ke articleId tertentu
function removeFeedsByArticleId(articleId: string) {
  try {
    const feeds = loadFeeds();
    const targetFeedIds = new Set(
      feeds.filter(f => f.article_id === articleId).map(f => f.id)
    );
    if (targetFeedIds.size === 0) return;

    // Kumpulkan juga reply bertingkat (jika ada)
    let added = true;
    while (added) {
      added = false;
      for (const f of feeds) {
        if (f.reply_to_id && targetFeedIds.has(f.reply_to_id) && !targetFeedIds.has(f.id)) {
          targetFeedIds.add(f.id);
          added = true;
        }
      }
    }

    const remaining = feeds.filter(f => !targetFeedIds.has(f.id));
    saveFeeds(remaining);
  } catch (e) {
    console.error('Error removing feeds by articleId:', e);
  }
}

// Helper: Pastikan ada feed untuk artikel yang dipublish
function ensureArticleFeed(article: Article): FeedItem {
  const feeds = loadFeeds();
  const existing = feeds.find(f => f.article_id === article.id && f.type === 'article' && !f.reply_to_id);
  if (existing) return existing;

  const authorUsername = (article.authorEmail || '').split('@')[0].toLowerCase() || slugify(article.author || 'redaksi');
  const catSlug = slugify(article.category || 'berita');
  const titleSlug = slugify(article.title || article.id);
  const articleUrl = `/#/${authorUsername}/${titleSlug}`;

  const feedPost: FeedItem = {
    id: 'gent-art-' + Date.now(),
    type: 'article',
    author: article.author || 'Redaksi Good News Nusantara',
    author_username: authorUsername,
    author_avatar: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
    author_role: 'sahabat',
    content: `Mempublikasikan artikel baru: "${article.title}"`,
    topic_name: article.category,
    article_id: article.id,
    article_title: article.title,
    article_image: article.image,
    article_category: article.category,
    article_url: articleUrl,
    likes: [],
    reposts: [],
    reply_count: Array.isArray(article.comments) ? article.comments.length : 0,
    status: 'active',
    created_at: new Date().toISOString()
  };

  feeds.unshift(feedPost);
  saveFeeds(feeds);
  return feedPost;
}

// 3. Edit article
app.put('/api/news/:id', async (req, res) => {
  const articles = await loadNewsAsync();
  const { id } = req.params;
  const idx = articles.findIndex(a => a.id === id);

  if (idx === -1) {
    return res.status(404).json({ success: false, message: 'Artikel tidak ditemukan.' });
  }

  const updatedArticle: Article = { 
    ...articles[idx], 
    ...req.body, 
    id,
    updatedAt: new Date().toISOString()
  };

  await saveNewsItemAsync(updatedArticle);

  // Sinkronkan status arsip/draft vs publish ke Feeds & komentar
  const nextStatus = String(updatedArticle.status || 'publish').toLowerCase();
  if (nextStatus !== 'publish' && nextStatus !== 'published') {
    removeFeedsByArticleId(id);
  } else {
    ensureArticleFeed(updatedArticle);
  }

  res.json({ success: true, data: updatedArticle });
});

// 4. Delete article
app.delete('/api/news/:id', async (req, res) => {
  const articles = await loadNewsAsync();
  const { id } = req.params;
  const filtered = articles.filter(a => a.id !== id);

  if (filtered.length === articles.length) {
    return res.status(404).json({ success: false, message: 'Artikel tidak ditemukan.' });
  }

  await deleteNewsItemAsync(id);
  removeFeedsByArticleId(id);
  res.json({ success: true, message: 'Artikel beserta Gents dan komentar terkait berhasil dihapus.' });
});

// --- AUTH & LOGIN ROUTE ---
app.post('/api/auth/login', async (req, res) => {
  const users = await loadUsersAsync();
  const { identifier, password } = req.body;

  if (!identifier || !password) {
    return res.status(400).json({ success: false, message: 'Email/Username dan Password wajib diisi.' });
  }

  const cleanId = String(identifier).trim().toLowerCase();
  const cleanPass = String(password).trim();

  const user = users.find(
    (u) =>
      u.email.toLowerCase() === cleanId ||
      (u.username && u.username.toLowerCase() === cleanId)
  );

  if (!user) {
    return res.status(401).json({ success: false, message: 'Email atau Username tidak terdaftar.' });
  }

  if (user.status === 'inactive') {
    return res.status(403).json({ success: false, message: 'Akun Anda dinonaktifkan. Silakan hubungi Administrator.' });
  }

  const userPass = user.password || '123456';
  if (userPass !== cleanPass) {
    return res.status(401).json({ success: false, message: 'Password salah. Silakan coba lagi.' });
  }

  res.json({
    success: true,
    data: {
      id: user.id,
      username: user.username,
      email: user.email,
      name: user.name,
      role: user.role,
      status: user.status,
      createdAt: user.createdAt,
    },
  });
});

// --- GOOGLE OAUTH CONFIGURATION & AUTHENTICATION ROUTES ---
const GOOGLE_CLIENT_ID = '';
const GOOGLE_CLIENT_SECRET = '';
const SITE_DOMAIN = 'https://www.goodnewsnusantara.my.id';

app.get('/api/auth/google/config', (req, res) => {
  res.json({
    success: true,
    clientId: GOOGLE_CLIENT_ID,
    domain: SITE_DOMAIN,
    redirectUris: [
      'http://localhost:3000/api/auth/google',
      'http://localhost:3000/api/auth/callback/google',
      'https://www.goodnewsnusantara.my.id/api/auth/callback/google',
      'https://www.goodnewsnusantara.my.id/api/auth/google'
    ]
  });
});

app.post('/api/auth/google', async (req, res) => {
  const users = await loadUsersAsync();
  const { googleToken, email, name, picture, credential } = req.body;

  // Try to parse JWT payload from Google credential if passed
  let userEmail = email ? email.trim() : '';
  let userName = name ? name.trim() : '';

  if (credential) {
    try {
      const base64Url = credential.split('.')[1];
      const base64 = base64Url.replace(/-/g, '+').replace(/_/g, '/');
      const jsonPayload = decodeURIComponent(
        atob(base64)
          .split('')
          .map((c) => '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2))
          .join('')
      );
      const payload = JSON.parse(jsonPayload);
      if (payload.email) userEmail = payload.email;
      if (payload.name) userName = payload.name;
    } catch (e) {
      console.warn('Failed to parse Google JWT credential payload:', e);
    }
  }

  const targetEmail = userEmail || 'sahabat.google@gnn.id';
  let user = users.find((u) => u.email.toLowerCase() === targetEmail.toLowerCase());

  if (!user) {
    const defaultUsername = (userName ? userName.toLowerCase().replace(/[^a-z0-9]/g, '') : 'sahabat') + Math.floor(1000 + Math.random() * 9000);
    user = {
      id: 'usr-google-' + Date.now(),
      username: defaultUsername,
      email: targetEmail,
      password: 'google-oauth-authenticated',
      name: userName || 'Sahabat Google GNN',
      role: 'sahabat' as Role,
      createdAt: new Date().toISOString().split('T')[0],
      status: 'active',
    };
    await saveUserAsync(user);
  }

  if (user.status === 'inactive') {
    return res.status(403).json({ success: false, message: 'Akun Anda dinonaktifkan. Silakan hubungi Administrator.' });
  }

  res.json({
    success: true,
    message: 'Berhasil autentikasi dengan Google OAuth.',
    data: {
      id: user.id,
      username: user.username,
      email: user.email,
      name: user.name,
      role: user.role,
      status: user.status,
      createdAt: user.createdAt,
    },
  });
});


app.all('/api/auth/callback/google', (req, res) => {
  res.redirect('https://www.goodnewsnusantara.my.id/#/studio');
});


// --- REGISTER SAHABAT ROUTE ---
app.post('/api/auth/register-sahabat', async (req, res) => {
  const users = await loadUsersAsync();
  const {
    name,
    username,
    password,
    email,
    whatsapp,
    gender,
    birthDate,
    country,
    province,
    city,
    address,
  } = req.body;

  if (!name || !username || !password || !email) {
    return res.status(400).json({ success: false, message: 'Nama, Username, Password, dan Email wajib diisi.' });
  }

  if (users.some((u) => u.email.toLowerCase() === email.toLowerCase())) {
    return res.status(400).json({ success: false, message: 'Email sudah terdaftar. Silakan gunakan email lain atau login.' });
  }

  if (users.some((u) => u.username && u.username.toLowerCase() === username.toLowerCase())) {
    return res.status(400).json({ success: false, message: 'Username sudah digunakan. Silakan pilih username lain.' });
  }

  const newUser: User = {
    id: 'usr-sahabat-' + Date.now(),
    username: username.trim(),
    email: email.trim(),
    password: String(password).trim(),
    name: name.trim(),
    role: 'sahabat' as Role,
    createdAt: new Date().toISOString().split('T')[0],
    status: 'active',
  };

  await saveUserAsync(newUser);

  res.json({
    success: true,
    message: 'Pendaftaran Sahabat GNN berhasil!',
    data: {
      id: newUser.id,
      name: newUser.name,
      username: newUser.username,
      email: newUser.email,
      role: newUser.role,
      whatsapp,
      gender,
      birthDate,
      domisili: { country, province, city, address },
      createdAt: newUser.createdAt,
    },
  });
});

// --- USER MANAGEMENT ROUTES (ADMIN ONLY) ---
app.get('/api/users', async (req, res) => {
  const users = await loadUsersAsync();
  res.json({ success: true, data: users });
});

app.post('/api/users', async (req, res) => {
  const users = await loadUsersAsync();
  const { name, email, role, username, password, status } = req.body;

  if (!name || !email || !role) {
    return res.status(400).json({ success: false, message: 'Nama, Email, dan Role wajib diisi.' });
  }

  if (users.some((u) => u.email.toLowerCase() === email.toLowerCase())) {
    return res.status(400).json({ success: false, message: 'Email sudah terdaftar.' });
  }

  const newUser: User = {
    id: 'usr-' + Date.now(),
    username: username || email.split('@')[0],
    email,
    password: password ? String(password).trim() : '123456',
    name,
    role: role as Role,
    createdAt: new Date().toISOString().split('T')[0],
    status: status || 'active',
  };

  await saveUserAsync(newUser);
  res.json({ success: true, data: newUser });
});

app.put('/api/users/:id', async (req, res) => {
  const users = await loadUsersAsync();
  const { id } = req.params;
  const idx = users.findIndex((u) => u.id === id);

  if (idx === -1) {
    return res.status(404).json({ success: false, message: 'Pengguna tidak ditemukan.' });
  }

  const { name, email, role, username, password, status } = req.body;
  const updatedUser: User = {
    ...users[idx],
    name: name !== undefined ? name : users[idx].name,
    email: email !== undefined ? email : users[idx].email,
    role: role !== undefined ? role : users[idx].role,
    username: username !== undefined ? username : users[idx].username,
    status: status !== undefined ? status : users[idx].status,
  };

  if (password && String(password).trim() !== '') {
    updatedUser.password = String(password).trim();
  }

  await saveUserAsync(updatedUser);
  res.json({ success: true, data: updatedUser });
});

app.delete('/api/users/:id', async (req, res) => {
  const users = await loadUsersAsync();
  const { id } = req.params;
  const filtered = users.filter((u) => u.id !== id);

  if (filtered.length === users.length) {
    return res.status(404).json({ success: false, message: 'Pengguna tidak ditemukan.' });
  }

  await deleteUserAsync(id);
  res.json({ success: true, message: 'Pengguna berhasil dihapus.' });
});

// --- GALLERY ROUTES ---
app.get('/api/gallery', async (req, res) => {
  const gallery = await loadGalleryAsync();
  res.json({ success: true, data: gallery });
});

app.post('/api/gallery', async (req, res) => {
  const { title, imageUrl, fileSizeKb, caption, author, authorEmail } = req.body;

  if (!imageUrl || !title) {
    return res.status(400).json({ success: false, message: 'Judul dan Gambar wajib diisi.' });
  }

  const newItem: GalleryItem = {
    id: 'gal-' + Date.now(),
    title,
    imageUrl,
    fileSizeKb: fileSizeKb || 45,
    caption: caption || title,
    author: author || 'Kontributor Studio',
    authorEmail: authorEmail || 'user@gnn.id',
    date: new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }),
    usedCount: 0
  };

  await saveGalleryAsync(newItem);
  res.json({ success: true, data: newItem });
});

app.delete('/api/gallery/:id', async (req, res) => {
  const { id } = req.params;
  await deleteGalleryAsync(id);
  res.json({ success: true, message: 'Gambar galeri berhasil dihapus.' });
});

// --- VIDEO ROUTES ---
app.get('/api/videos', async (req, res) => {
  const videos = await loadVideosAsync();
  res.json({ success: true, data: videos });
});

app.post('/api/videos', async (req, res) => {
  const { title, youtubeUrl, description, category, subCategory, author, authorEmail } = req.body;

  if (!title || !youtubeUrl) {
    return res.status(400).json({ success: false, message: 'Judul dan URL YouTube wajib diisi.' });
  }

  // Extract YouTube ID
  let youtubeId = '';
  const match = youtubeUrl.match(/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/);
  if (match && match[1]) {
    youtubeId = match[1];
  } else {
    youtubeId = youtubeUrl.trim();
  }

  const newItem: VideoItem = {
    id: 'vid-' + Date.now(),
    title,
    youtubeUrl,
    youtubeId,
    description: description || '',
    category: category || 'EKONOMI',
    subCategory: subCategory || 'Ekonomi',
    author: author || 'Tim Studio GNN',
    authorEmail: authorEmail || 'admin@gnn.id',
    date: new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }),
    duration: '03:45'
  };

  await saveVideoAsync(newItem);
  res.json({ success: true, data: newItem });
});

app.put('/api/videos/:id', async (req, res) => {
  const videos = await loadVideosAsync();
  const { id } = req.params;
  const idx = videos.findIndex(v => v.id === id);

  if (idx === -1) {
    return res.status(404).json({ success: false, message: 'Video tidak ditemukan.' });
  }

  const { title, youtubeUrl, description, category, subCategory, duration } = req.body;

  let youtubeId = videos[idx].youtubeId;
  if (youtubeUrl) {
    const match = youtubeUrl.match(/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/);
    if (match && match[1]) {
      youtubeId = match[1];
    } else if (!youtubeUrl.includes('/') && youtubeUrl.trim().length === 11) {
      youtubeId = youtubeUrl.trim();
    }
  }

  const updatedVideo: VideoItem = {
    ...videos[idx],
    ...(title && { title }),
    ...(youtubeUrl && { youtubeUrl }),
    ...(youtubeId && { youtubeId }),
    ...(description !== undefined && { description }),
    ...(category && { category }),
    ...(subCategory && { subCategory }),
    ...(duration && { duration }),
  };

  await saveVideoAsync(updatedVideo);
  res.json({ success: true, data: updatedVideo });
});

app.delete('/api/videos/:id', async (req, res) => {
  const { id } = req.params;
  await deleteVideoAsync(id);
  res.json({ success: true, message: 'Video berhasil dihapus.' });
});

// --- SETTINGS (BACKUP & RESTORE - ADMIN ONLY) ---
app.get('/api/settings/backup', (req, res) => {
  const articles = loadNews();
  const users = loadUsers();
  const gallery = loadGallery();
  const videos = loadVideos();

  const backupData = {
    appName: 'Good News Nusantara Studio',
    exportedAt: new Date().toISOString(),
    version: '1.0.0',
    data: {
      articles,
      users,
      gallery,
      videos
    }
  };

  res.setHeader('Content-Type', 'application/json');
  res.setHeader('Content-Disposition', `attachment; filename=gnn_studio_backup_${Date.now()}.json`);
  res.json(backupData);
});

app.post('/api/settings/restore', (req, res) => {
  try {
    const { data, overwrite } = req.body;
    if (!data) {
      return res.status(400).json({ success: false, message: 'Format file backup tidak valid.' });
    }

    if (overwrite) {
      if (data.articles) saveNews(data.articles);
      if (data.users) saveUsers(data.users);
      if (data.gallery) saveGallery(data.gallery);
      if (data.videos) saveVideos(data.videos);
    } else {
      // Merge
      if (data.articles) {
        const current = loadNews();
        const existingIds = new Set(current.map(a => a.id));
        const merged = [...current, ...data.articles.filter((a: any) => !existingIds.has(a.id))];
        saveNews(merged);
      }
      if (data.users) {
        const current = loadUsers();
        const existingEmails = new Set(current.map(u => u.email.toLowerCase()));
        const merged = [...current, ...data.users.filter((u: any) => !existingEmails.has(u.email.toLowerCase()))];
        saveUsers(merged);
      }
      if (data.gallery) {
        const current = loadGallery();
        const existingIds = new Set(current.map(g => g.id));
        const merged = [...current, ...data.gallery.filter((g: any) => !existingIds.has(g.id))];
        saveGallery(merged);
      }
      if (data.videos) {
        const current = loadVideos();
        const existingIds = new Set(current.map(v => v.id));
        const merged = [...current, ...data.videos.filter((v: any) => !existingIds.has(v.id))];
        saveVideos(merged);
      }
    }

    res.json({ success: true, message: 'Restore data berhasil diperbarui.' });
  } catch (err: any) {
    res.status(500).json({ success: false, message: 'Gagal melakukan restore: ' + err.message });
  }
});

// 5. Like article (supports logged-in toggle & anonymous like, syncs to gnn_sync.php?action=like)
app.post('/api/news/:id/like', async (req, res) => {
  const articles = await loadNewsAsync();
  const { id } = req.params;
  const { username } = req.body || {};

  const article = articles.find((a) => a.id === id || slugify(a.title) === id);
  if (!article) {
    return res.status(404).json({ success: false, message: 'Artikel tidak ditemukan.' });
  }

  let userLiked = true;
  if (username) {
    const users = await loadUsersAsync();
    const user = users.find((u) => u.username.toLowerCase() === String(username).toLowerCase());
    if (user) {
      user.likedArticles = user.likedArticles || [];
      const idx = user.likedArticles.indexOf(article.id);
      if (idx === -1) {
        user.likedArticles.push(article.id);
        article.likes = (article.likes || 0) + 1;
        userLiked = true;
      } else {
        user.likedArticles.splice(idx, 1);
        article.likes = Math.max(0, (article.likes || 1) - 1);
        userLiked = false;
      }
      await saveUserAsync(user);
    } else {
      article.likes = (article.likes || 0) + 1;
    }
  } else {
    article.likes = (article.likes || 0) + 1;
  }

  if (userLiked) {
    const syncedLikes = await syncArticleLikeToGnn(article.id);
    if (syncedLikes !== null) {
      article.likes = syncedLikes;
    }
  }

  await saveNewsItemAsync(article);
  res.json({ success: true, likes: article.likes, userLiked });
});

// ==========================================
// FEEDS, TOPICS & REPORTS API ENDPOINTS
// ==========================================

// Get all topics
app.get('/api/topics', (req, res) => {
  const topics = loadTopics();
  res.json({ success: true, data: topics });
});

// Create new topic
app.post('/api/topics', (req, res) => {
  const { name } = req.body;
  if (!name || !name.trim()) {
    return res.status(400).json({ success: false, message: 'Nama topik wajib diisi.' });
  }
  const topics = loadTopics();
  const slug = name.trim().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)+/g, '');
  const existing = topics.find(t => t.slug === slug || t.name.toLowerCase() === name.trim().toLowerCase());
  if (existing) {
    return res.json({ success: true, data: existing });
  }

  const newTopic: Topic = {
    id: 'topik-' + Date.now(),
    name: name.trim(),
    slug,
    post_count: 0,
    created_at: new Date().toISOString()
  };

  topics.push(newTopic);
  saveTopics(topics);
  res.status(201).json({ success: true, data: newTopic });
});

// Get feeds with filtering & FYP mode (terbaru, teramai, diikuti) with limit & offset (10 per batch)
app.get('/api/feeds', (req, res) => {
  const { topic, author, reply_to_id, article_id, tab, mode, limit, offset, currentUser } = req.query;
  let feeds = loadFeeds().filter(f => f.status !== 'hidden');

  if (article_id) {
    feeds = feeds.filter(f => f.article_id === String(article_id) && !f.reply_to_id);
  }

  if (topic) {
    feeds = feeds.filter(f => f.topic_id === topic || (f.topic_name && f.topic_name.toLowerCase() === String(topic).toLowerCase()));
  }

  if (author) {
    const authorStr = String(author).toLowerCase();
    if (tab === 'reply') {
      feeds = feeds.filter(f => f.author_username.toLowerCase() === authorStr && f.reply_to_id);
    } else if (tab === 'repost') {
      feeds = feeds.filter(f => f.reposts && f.reposts.map(r => r.toLowerCase()).includes(authorStr));
    } else if (tab === 'media') {
      feeds = feeds.filter(f => f.author_username.toLowerCase() === authorStr && f.media && f.media.length > 0);
    } else {
      // Default 'post': all authored by this user
      feeds = feeds.filter(f => f.author_username.toLowerCase() === authorStr);
    }
  } else if (reply_to_id) {
    feeds = feeds.filter(f => f.reply_to_id === reply_to_id);
  } else if (!tab || tab === 'all') {
    // Top-level feeds only on main timeline
    feeds = feeds.filter(f => !f.reply_to_id);
  }

  // Unified FYP Composite Algorithm:
  // "terbaru teramai diikuti itu berjalan bersama-sama. bukan filterisasi"
  // Score formula combines:
  // 1. Recency: Decay over time (halflife around 24-48 hours)
  // 2. Engagement / Popularity: (likes * 2) + (reposts * 3) + (replies * 2)
  // 3. Affinity / Diikuti: Boost for posts by the current logged-in user or active authors
  const cur = currentUser ? String(currentUser).toLowerCase() : '';
  const now = Date.now();

  feeds.sort((a, b) => {
    // Engagement points
    const engA = (a.likes?.length || 0) * 2 + (a.reposts?.length || 0) * 3 + (a.reply_count || 0) * 2;
    const engB = (b.likes?.length || 0) * 2 + (b.reposts?.length || 0) * 3 + (b.reply_count || 0) * 2;

    // Recency (hours ago)
    const hoursAgoA = Math.max(0.1, (now - new Date(a.created_at).getTime()) / (1000 * 60 * 60));
    const hoursAgoB = Math.max(0.1, (now - new Date(b.created_at).getTime()) / (1000 * 60 * 60));

    // Followed/Affinity factor
    const affA = (cur && a.author_username.toLowerCase() === cur) ? 1.5 : (a.author_role === 'admin' ? 1.2 : 1.0);
    const affB = (cur && b.author_username.toLowerCase() === cur) ? 1.5 : (b.author_role === 'admin' ? 1.2 : 1.0);

    // Gravity / HackerNews-style ranking: (Engagement + 1) * Affinity / (hoursAgo + 2)^1.5
    const scoreA = ((engA + 1) * affA) / Math.pow(hoursAgoA + 2, 1.2);
    const scoreB = ((engB + 1) * affB) / Math.pow(hoursAgoB + 2, 1.2);

    return scoreB - scoreA || new Date(b.created_at).getTime() - new Date(a.created_at).getTime();
  });

  // Pagination (default limit 10, offset 0)
  const lim = limit ? parseInt(String(limit), 10) : 10;
  const off = offset ? parseInt(String(offset), 10) : 0;
  const total = feeds.length;
  const paginated = feeds.slice(off, off + lim);
  const hasMore = off + lim < total;

  res.json({
    success: true,
    data: paginated,
    total,
    hasMore,
    nextOffset: hasMore ? off + lim : null
  });
});

// Get single feed detail + replies
app.get('/api/feeds/:id', (req, res) => {
  const { id } = req.params;
  const feeds = loadFeeds().filter(f => f.status !== 'hidden');
  const feed = feeds.find(f => f.id === id);
  if (!feed) {
    return res.status(404).json({ success: false, message: 'Gent tidak ditemukan.' });
  }
  const replies = feeds.filter(f => f.reply_to_id === id);
  res.json({ success: true, data: feed, replies });
});

// Delete feed (and its replies)
app.delete('/api/feeds/:id', (req, res) => {
  const { id } = req.params;
  const feeds = loadFeeds();
  const target = feeds.find(f => f.id === id);
  if (!target) {
    return res.status(404).json({ success: false, message: 'Gent tidak ditemukan.' });
  }

  // Jika ini adalah reply, kurangi reply_count pada parent-nya
  if (target.reply_to_id) {
    const parent = feeds.find(f => f.id === target.reply_to_id);
    if (parent && parent.reply_count > 0) {
      parent.reply_count -= 1;
    }
  }

  const toDelete = new Set<string>([id]);
  let added = true;
  while (added) {
    added = false;
    for (const f of feeds) {
      if (f.reply_to_id && toDelete.has(f.reply_to_id) && !toDelete.has(f.id)) {
        toDelete.add(f.id);
        added = true;
      }
    }
  }

  const remaining = feeds.filter(f => !toDelete.has(f.id));
  saveFeeds(remaining);
  res.json({ success: true, message: 'Gent berhasil dihapus.' });
});

// Create new feed / Gent / reply
app.post('/api/feeds', async (req, res) => {
  const {
    author,
    author_username,
    author_avatar,
    author_role,
    content,
    media,
    topic_id,
    topic_name,
    reply_to_id,
    type,
    article_id,
    article_title,
    article_image,
    article_category,
    article_url,
  } = req.body;

  const hasContent = typeof content === 'string' && content.trim().length > 0;
  const hasMedia = Array.isArray(media) && media.length > 0;
  const hasArticle = !!article_id;

  if (!author_username || (!hasContent && !hasMedia && !hasArticle)) {
    return res.status(400).json({ success: false, message: 'Penulis dan isi atau media Gent wajib diisi.' });
  }

  const feeds = loadFeeds();
  const newFeed: FeedItem = {
    id: 'gent-' + Date.now(),
    type: type || (reply_to_id ? 'reply' : article_id ? 'article' : 'gent'),
    author: author || author_username,
    author_username,
    author_avatar: author_avatar || 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
    author_role: author_role || 'sahabat',
    content: hasContent ? content.trim() : '',
    media: Array.isArray(media) ? media : [],
    topic_id: topic_id || undefined,
    topic_name: topic_name || undefined,
    article_id: article_id || undefined,
    article_title: article_title || undefined,
    article_image: article_image || undefined,
    article_category: article_category || undefined,
    article_url: article_url || undefined,
    likes: [],
    reposts: [],
    reply_to_id: reply_to_id || null,
    reply_count: 0,
    created_at: new Date().toISOString(),
    status: 'active'
  };

  // If this is a reply, increment parent's reply_count & sync to article comments if parent is an article feed
  if (reply_to_id) {
    const parent = feeds.find(f => f.id === reply_to_id);
    if (parent) {
      parent.reply_count = (parent.reply_count || 0) + 1;

      if (parent.article_id) {
        try {
          const articles = await loadNewsAsync();
          const linkedArticle = articles.find(a => a.id === parent.article_id);
          if (linkedArticle) {
            linkedArticle.comments = linkedArticle.comments || [];
            linkedArticle.comments.unshift({
              id: newFeed.id,
              user: newFeed.author || newFeed.author_username,
              text: newFeed.content,
              time: 'Baru saja'
            });
            await saveNewsItemAsync(linkedArticle);
          }
        } catch (syncErr) {
          console.error('Failed syncing reply to article comments:', syncErr);
        }
      }
    }
  }

  // Increment topic post_count
  if (topic_id || topic_name) {
    const topics = loadTopics();
    const targetTopic = topics.find(t => t.id === topic_id || t.name.toLowerCase() === (topic_name || '').toLowerCase());
    if (targetTopic) {
      targetTopic.post_count = (targetTopic.post_count || 0) + 1;
      saveTopics(topics);
    }
  }

  feeds.unshift(newFeed);
  saveFeeds(feeds);
  res.status(201).json({ success: true, data: newFeed });
});

// Like / Unlike feed
app.post('/api/feeds/:id/like', async (req, res) => {
  const { id } = req.params;
  const { username } = req.body;

  if (!username) {
    return res.status(401).json({ success: false, message: 'Harus login untuk menyukai Gent.' });
  }

  const feeds = loadFeeds();
  const feed = feeds.find(f => f.id === id);
  if (!feed) {
    return res.status(404).json({ success: false, message: 'Gent tidak ditemukan.' });
  }

  feed.likes = feed.likes || [];
  const uIndex = feed.likes.findIndex(u => u.toLowerCase() === username.toLowerCase());
  let userLiked = false;

  if (uIndex === -1) {
    feed.likes.push(username);
    userLiked = true;
  } else {
    feed.likes.splice(uIndex, 1);
    userLiked = false;
  }
  saveFeeds(feeds);

  // Update user likedFeeds
  const users = await loadUsersAsync();
  const user = users.find(u => u.username.toLowerCase() === username.toLowerCase());
  if (user) {
    user.likedFeeds = user.likedFeeds || [];
    const lfIdx = user.likedFeeds.indexOf(id);
    if (userLiked && lfIdx === -1) {
      user.likedFeeds.push(id);
    } else if (!userLiked && lfIdx !== -1) {
      user.likedFeeds.splice(lfIdx, 1);
    }
    await saveUserAsync(user);
  }

  res.json({ success: true, likesCount: feed.likes.length, userLiked });
});

// Repost / Un-repost feed
app.post('/api/feeds/:id/repost', (req, res) => {
  const { id } = req.params;
  const { username } = req.body;

  if (!username) {
    return res.status(401).json({ success: false, message: 'Harus login untuk repost Gent.' });
  }

  const feeds = loadFeeds();
  const feed = feeds.find(f => f.id === id);
  if (!feed) {
    return res.status(404).json({ success: false, message: 'Gent tidak ditemukan.' });
  }

  feed.reposts = feed.reposts || [];
  const rIndex = feed.reposts.findIndex(u => u.toLowerCase() === username.toLowerCase());
  let userReposted = false;

  if (rIndex === -1) {
    feed.reposts.push(username);
    userReposted = true;
  } else {
    feed.reposts.splice(rIndex, 1);
    userReposted = false;
  }
  saveFeeds(feeds);

  res.json({ success: true, repostsCount: feed.reposts.length, userReposted });
});

// Report feed or article
app.post('/api/feeds/:id/report', (req, res) => {
  const { id } = req.params;
  const { reporter_username, reason, notes, target_type } = req.body;

  if (!reason) {
    return res.status(400).json({ success: false, message: 'Alasan laporan wajib dipilih.' });
  }

  const reports = loadReports();
  const newReport: FeedReport = {
    id: 'rep-' + Date.now(),
    target_id: id,
    target_type: target_type || 'feed',
    reporter_username: reporter_username || 'anonymous',
    reason,
    notes: notes || '',
    created_at: new Date().toISOString(),
    status: 'pending'
  };

  reports.push(newReport);
  saveReports(reports);

  res.json({ success: true, message: 'Laporan Anda telah diterima oleh tim moderasi GNN.' });
});

// Get user liked items (for private Suka tab in profile)
app.get('/api/users/:username/likes', async (req, res) => {
  const { username } = req.params;
  const users = await loadUsersAsync();
  const user = users.find(u => u.username.toLowerCase() === username.toLowerCase());

  if (!user) {
    return res.status(404).json({ success: false, message: 'Pengguna tidak ditemukan.' });
  }

  const likedArticleIds = user.likedArticles || [];
  const likedFeedIds = user.likedFeeds || [];

  const allArticles = await loadNewsAsync();
  const allFeeds = loadFeeds();

  const articles = allArticles.filter(a => likedArticleIds.includes(a.id));
  const feeds = allFeeds.filter(f => likedFeedIds.includes(f.id));

  res.json({
    success: true,
    data: {
      articles,
      feeds
    }
  });
});

// 6. Comment on article (1 data sync dengan feed Gents artikel & gnn_sync.php?action=comment)
app.post('/api/news/:id/comment', async (req, res) => {
  const articles = await loadNewsAsync();
  const { id } = req.params;
  const { user, name, username, text, content } = req.body || {};
  const effectiveUser = String(user || name || 'Anonim').trim() || 'Anonim';
  const effectiveText = String(text || content || '').trim();

  if (!effectiveText) {
    return res.status(400).json({ success: false, message: 'Isi komentar wajib diisi.' });
  }

  const article = articles.find((a) => a.id === id || slugify(a.title) === id);
  if (!article) {
    return res.status(404).json({ success: false, message: 'Artikel tidak ditemukan.' });
  }

  const commentId = 'c-' + Date.now();
  const newComment = {
    id: commentId,
    user: effectiveUser,
    text: effectiveText,
    time: 'Baru saja'
  };

  article.comments = article.comments || [];
  article.comments.unshift(newComment);
  await saveNewsItemAsync(article);

  // Sync komentar ke gnn_sync.php
  syncArticleCommentToGnn(article.id, effectiveUser, effectiveText).catch(() => {});

  // Sinkronkan komentar ini ke feed Gents artikel terkait
  try {
    const articleFeed = ensureArticleFeed(article);
    const feeds = loadFeeds();
    const parentInList = feeds.find(f => f.id === articleFeed.id);
    if (parentInList) {
      parentInList.reply_count = (parentInList.reply_count || 0) + 1;
    }
    const replyFeed: FeedItem = {
      id: commentId,
      type: 'reply',
      author: effectiveUser,
      author_username: (username || slugify(effectiveUser) || 'pembaca').toLowerCase(),
      author_avatar: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
      author_role: 'sahabat',
      content: effectiveText,
      likes: [],
      reposts: [],
      reply_to_id: articleFeed.id,
      reply_count: 0,
      created_at: new Date().toISOString(),
      status: 'active',
    };
    feeds.unshift(replyFeed);
    saveFeeds(feeds);
  } catch (syncErr) {
    console.error('Failed syncing article comment to feeds:', syncErr);
  }

  res.json({ success: true, comment: newComment });
});

// 6b. Repost article ke Gents feed
app.post('/api/news/:id/repost', async (req, res) => {
  const { id } = req.params;
  const { username } = req.body;
  if (!username) {
    return res.status(401).json({ success: false, message: 'Harus login untuk repost artikel.' });
  }

  const articles = await loadNewsAsync();
  const article = articles.find(a => a.id === id);
  if (!article) {
    return res.status(404).json({ success: false, message: 'Artikel tidak ditemukan.' });
  }

  const articleFeed = ensureArticleFeed(article);
  const feeds = loadFeeds();
  const target = feeds.find(f => f.id === articleFeed.id);
  if (!target) {
    return res.status(404).json({ success: false, message: 'Feed artikel tidak ditemukan.' });
  }

  target.reposts = target.reposts || [];
  const rIndex = target.reposts.findIndex(u => u.toLowerCase() === username.toLowerCase());
  let userReposted = false;
  if (rIndex === -1) {
    target.reposts.push(username);
    userReposted = true;
  } else {
    target.reposts.splice(rIndex, 1);
    userReposted = false;
  }
  saveFeeds(feeds);

  res.json({ success: true, repostsCount: target.reposts.length, userReposted, feedId: target.id });
});

// 7. AI Generate Article (local template generator)
app.post('/api/news/generate-ai', async (req, res) => {
  const { topic, category } = req.body;
  if (!topic) {
    return res.status(400).json({ success: false, message: 'Topik berita harus diisi.' });
  }

  const selectedCategory = (category || 'NASIONAL').toUpperCase();
  const simulatedTitle = `${topic.charAt(0).toUpperCase() + topic.slice(1)}: Gebrakan Baru yang Mengubah Peta Industri Nasional`;
  const simulatedContent = `Langkah besar kembali diambil oleh para pemangku kepentingan menyusul dinamika pesat terkait ${topic}. Berdasarkan laporan investigasi mendalam, perkembangan ini menandai babak baru dalam transformasi sektor strategis tanah air.\n\nSejumlah pakar dan pengamat kebijakan publik menilai terobosan ini sebagai sinyal kuat bagi percepatan modernisasi nasional. "Kita tidak lagi sekadar menjadi pasar penonton, melainkan motor penggerak utama perubahan di kawasan regional," ujar salah seorang analis senior saat ditemui di Jakarta.\n\nPemerintah bersama pihak terkait kini tengah merampungkan peta jalan (roadmap) terintegrasi guna memastikan dampak positifnya dapat dirasakan langsung oleh masyarakat secara merata dan berkelanjutan.`;

  const simulatedArticle: Article = {
    id: 'gnn-' + Date.now(),
    category: selectedCategory as any,
    subCategory: 'FOKUS',
    title: simulatedTitle,
    content: simulatedContent,
    image: 'https://images.unsplash.com/photo-1451187580459-43490279c0fa?auto=format&fit=crop&w=1000&q=80',
    caption: `Liputan khusus terkait dinamika ${topic}. (Good News Nusantara/File)`,
    breaking: true,
    featured: false,
    bullets: [
      `Gebrakan ${topic} picu pergeseran peta strategis nasional`,
      'Pengamat nilai Indonesia kini siap jadi motor perubahan kawasan',
      'Pemerintah siapkan roadmap terintegrasi multi-sektor',
      'Simak analisis mendalam selengkapnya di Good News Nusantara'
    ],
    date: new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }),
    timeAgo: 'Baru saja',
    author: 'Tim Redaksi Khusus',
    editor: 'Editor Desk Khusus',
    location: 'Jakarta, Good News Nusantara',
    likes: 12,
    views: 340,
    comments: []
  };

  await saveNewsItemAsync(simulatedArticle);

  return res.json({ success: true, data: simulatedArticle });
});

// =========================================================================
// --- GENTSIGHT (KOL MANAGEMENT & 5% REFERRAL SYSTEM) API ROUTES ---
// =========================================================================

// Helper generate referral code
function generateReferralCode(name: string): string {
  const clean = name.replace(/[^a-zA-Z0-9]/g, '').toUpperCase().slice(0, 6) || 'GENT';
  const rand = Math.floor(1000 + Math.random() * 9000);
  return `${clean}${rand}`;
}

// 1. Get Gentsight Member Profile (by email or userId)
app.get('/api/gentsight/profile', (req, res) => {
  const { email, userId } = req.query;
  const members = loadGentsightMembers();
  const member = members.find(m => 
    (email && m.email.toLowerCase() === String(email).toLowerCase()) ||
    (userId && m.userId === String(userId))
  );

  if (!member) {
    return res.json({ success: true, exists: false, member: null });
  }

  // Get referred KOLs
  const referredKols = members.filter(m => m.referredByCode === member.referralCode);
  
  // Get commissions for this member
  const commissions = loadGentsightCommissions().filter(c => c.referrerMemberId === member.id);

  // Get projects for this member
  const myProjects = loadGentsightProjects().filter(p => p.kolMemberId === member.id);

  res.json({
    success: true,
    exists: true,
    member,
    stats: {
      totalReferredCount: referredKols.length,
      approvedReferredCount: referredKols.filter(m => m.status === 'approved').length,
      totalReferralEarnings: member.referralEarnings || 0,
      totalOwnEarnings: member.totalEarnings || 0,
      totalProjectsCompleted: myProjects.filter(p => p.status === 'completed').length
    },
    referredKols: referredKols.map(k => ({
      id: k.id,
      name: k.name,
      instagramHandle: k.instagramHandle,
      status: k.status,
      joinedAt: k.joinedAt,
      totalEarnings: k.totalEarnings || 0
    })),
    commissions,
    projects: myProjects
  });
});

// 2. Register / Join Gentsight (Calon KOL)
app.post('/api/gentsight/register', async (req, res) => {
  try {
    const {
      userId,
      name,
      email,
      avatar,
      whatsapp,
      instagramHandle,
      niche,
      followersCount,
      referredByCode
    } = req.body;

    if (!name || !email || !whatsapp || !instagramHandle) {
      return res.status(400).json({
        success: false,
        message: 'Nama, Email, WhatsApp, dan Akun Instagram wajib diisi.'
      });
    }

    const members = loadGentsightMembers();

    // Cek apakah sudah terdaftar
    const existing = members.find(m => m.email.toLowerCase() === email.toLowerCase());
    if (existing) {
      return res.status(400).json({
        success: false,
        message: 'Email ini sudah terdaftar di Gentsight.',
        member: existing
      });
    }

    const cleanIg = instagramHandle.replace('@', '').trim();
    const cleanReferredBy = referredByCode ? String(referredByCode).trim().toUpperCase() : undefined;

    // Cek validitas referrer jika ada
    let validReferrerCode: string | undefined = undefined;
    if (cleanReferredBy) {
      const referrer = members.find(m => m.referralCode === cleanReferredBy);
      if (referrer) {
        validReferrerCode = referrer.referralCode;
      }
    }

    const newMember: GentsightMember = {
      id: 'kol-' + Date.now(),
      userId: userId || ('usr-kol-' + Date.now()),
      name: name.trim(),
      email: email.trim().toLowerCase(),
      avatar: avatar || 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
      whatsapp: String(whatsapp).trim(),
      instagramHandle: '@' + cleanIg,
      instagramUrl: `https://instagram.com/${cleanIg}`,
      niche: niche || 'Lifestyle & Creative',
      followersCount: Number(followersCount) || 0,
      status: 'pending_verification',
      joinedAt: new Date().toISOString(),
      referralCode: generateReferralCode(name),
      referredByCode: validReferrerCode,
      totalEarnings: 0,
      referralEarnings: 0
    };

    members.unshift(newMember);
    saveGentsightMembers(members);

    res.json({
      success: true,
      message: 'Pendaftaran Gentsight berhasil! Status Anda sedang menunggu verifikasi manual admin.',
      member: newMember
    });
  } catch (err: any) {
    console.error('Error register Gentsight:', err);
    res.status(500).json({ success: false, message: 'Terjadi kesalahan sistem: ' + err.message });
  }
});

// 3. Admin: Get All Members (Database Kepesertaan)
app.get('/api/gentsight/admin/members', (req, res) => {
  const members = loadGentsightMembers();
  res.json({
    success: true,
    data: members,
    counts: {
      total: members.length,
      pending: members.filter(m => m.status === 'pending_verification').length,
      approved: members.filter(m => m.status === 'approved').length,
      rejected: members.filter(m => m.status === 'rejected').length
    }
  });
});

// 4. Admin: Verifikasi Kepesertaan (Approve/Reject)
app.patch('/api/gentsight/admin/members/:id/verify', (req, res) => {
  const { id } = req.params;
  const { status, verificationNotes } = req.body; // 'approved' | 'rejected'

  if (!['approved', 'rejected', 'pending_verification', 'suspended'].includes(status)) {
    return res.status(400).json({ success: false, message: 'Status tidak valid.' });
  }

  const members = loadGentsightMembers();
  const idx = members.findIndex(m => m.id === id);

  if (idx === -1) {
    return res.status(404).json({ success: false, message: 'Anggota tidak ditemukan.' });
  }

  members[idx].status = status as GentsightMemberStatus;
  members[idx].verificationNotes = verificationNotes || (status === 'approved' ? 'Telah diverifikasi follow @gentsplatform' : 'Ditolak');
  if (status === 'approved') {
    members[idx].approvedAt = new Date().toISOString();
  }

  saveGentsightMembers(members);

  res.json({
    success: true,
    message: `Status anggota berhasil diperbarui menjadi ${status}.`,
    member: members[idx]
  });
});

// 5. Admin: Catat / Buat Proyek KOL & Hitung Komisi 5% Otomatis
app.post('/api/gentsight/admin/projects', (req, res) => {
  try {
    const {
      title,
      brand,
      description,
      kolMemberId,
      feeAmount,
      status
    } = req.body;

    if (!title || !brand || !kolMemberId || feeAmount === undefined) {
      return res.status(400).json({
        success: false,
        message: 'Judul, Brand, KOL, dan Fee Proyek wajib diisi.'
      });
    }

    const members = loadGentsightMembers();
    const kol = members.find(m => m.id === kolMemberId);
    if (!kol) {
      return res.status(404).json({ success: false, message: 'KOL tidak ditemukan di database kepesertaan.' });
    }

    const parsedFee = Number(feeAmount) || 0;
    const isCompleted = status === 'completed';

    // Cek pengundang
    let referrer: GentsightMember | undefined = undefined;
    let commissionAmount = 0;
    if (kol.referredByCode) {
      referrer = members.find(m => m.referralCode === kol.referredByCode);
      if (referrer) {
        commissionAmount = Math.round(parsedFee * 0.05); // 5% Komisi
      }
    }

    const newProject: GentsightProject = {
      id: 'prj-' + Date.now(),
      title: title.trim(),
      brand: brand.trim(),
      description: description ? description.trim() : '',
      kolMemberId: kol.id,
      kolName: kol.name,
      kolEmail: kol.email,
      feeAmount: parsedFee,
      status: status || 'ongoing',
      createdAt: new Date().toISOString(),
      completedAt: isCompleted ? new Date().toISOString() : undefined,
      referrerMemberId: referrer?.id,
      referrerName: referrer?.name,
      referralCommissionAmount: commissionAmount,
      isCommissionPaid: isCompleted
    };

    const projects = loadGentsightProjects();
    projects.unshift(newProject);
    saveGentsightProjects(projects);

    // Update saldo jika selesai
    if (isCompleted) {
      // Update penghasilan talenta
      kol.totalEarnings = (kol.totalEarnings || 0) + parsedFee;
      
      // Catat transaksi komisi & update saldo pengundang jika ada
      if (referrer && commissionAmount > 0) {
        referrer.referralEarnings = (referrer.referralEarnings || 0) + commissionAmount;
        
        const commissions = loadGentsightCommissions();
        commissions.unshift({
          id: 'comm-' + Date.now(),
          referrerMemberId: referrer.id,
          referredMemberId: kol.id,
          referredMemberName: kol.name,
          projectId: newProject.id,
          projectTitle: newProject.title,
          projectFee: parsedFee,
          commissionRate: 0.05,
          commissionAmount: commissionAmount,
          status: 'credited',
          createdAt: new Date().toISOString()
        });
        saveGentsightCommissions(commissions);
      }

      saveGentsightMembers(members);
    }

    res.json({
      success: true,
      message: 'Proyek berhasil dicatat.',
      project: newProject,
      commissionInfo: referrer ? {
        referrerName: referrer.name,
        commissionAmount
      } : null
    });
  } catch (err: any) {
    console.error('Error creating Gentsight project:', err);
    res.status(500).json({ success: false, message: 'Gagal membuat proyek: ' + err.message });
  }
});

// 6. Admin & Member: Get Projects
app.get('/api/gentsight/projects', (req, res) => {
  const { kolMemberId } = req.query;
  const projects = loadGentsightProjects();
  if (kolMemberId) {
    return res.json({
      success: true,
      data: projects.filter(p => p.kolMemberId === String(kolMemberId))
    });
  }
  res.json({ success: true, data: projects });
});

// 7. Admin: Selesaikan Proyek yang Sedang Berjalan (Trigger 5% Komisi)
app.patch('/api/gentsight/admin/projects/:id/complete', (req, res) => {
  const { id } = req.params;
  const projects = loadGentsightProjects();
  const prj = projects.find(p => p.id === id);

  if (!prj) {
    return res.status(404).json({ success: false, message: 'Proyek tidak ditemukan.' });
  }

  if (prj.status === 'completed') {
    return res.status(400).json({ success: false, message: 'Proyek ini sudah berstatus selesai.' });
  }

  prj.status = 'completed';
  prj.completedAt = new Date().toISOString();
  prj.isCommissionPaid = true;

  const members = loadGentsightMembers();
  const kol = members.find(m => m.id === prj.kolMemberId);
  if (kol) {
    kol.totalEarnings = (kol.totalEarnings || 0) + prj.feeAmount;
    
    // Cek pengundang
    if (kol.referredByCode) {
      const referrer = members.find(m => m.referralCode === kol.referredByCode);
      if (referrer) {
        const commission = Math.round(prj.feeAmount * 0.05);
        prj.referrerMemberId = referrer.id;
        prj.referrerName = referrer.name;
        prj.referralCommissionAmount = commission;
        referrer.referralEarnings = (referrer.referralEarnings || 0) + commission;

        const commissions = loadGentsightCommissions();
        commissions.unshift({
          id: 'comm-' + Date.now(),
          referrerMemberId: referrer.id,
          referredMemberId: kol.id,
          referredMemberName: kol.name,
          projectId: prj.id,
          projectTitle: prj.title,
          projectFee: prj.feeAmount,
          commissionRate: 0.05,
          commissionAmount: commission,
          status: 'credited',
          createdAt: new Date().toISOString()
        });
        saveGentsightCommissions(commissions);
      }
    }
    saveGentsightMembers(members);
  }

  saveGentsightProjects(projects);

  res.json({
    success: true,
    message: 'Proyek berhasil diselesaikan dan komisi 5% telah dikreditkan ke pengundang.',
    project: prj
  });
});

// ============================================================
// Configure Vite & static serving dengan HTTP Cache Headers
// Berbasis cache perangkat lokal (Cache-Control directives)
// ============================================================
const isProduction = process.env.NODE_ENV === 'production';
const portArgIdx = process.argv.indexOf('--port');
const cliPort = portArgIdx !== -1 ? parseInt(process.argv[portArgIdx + 1], 10) : NaN;
const envPort = process.env.PORT ? parseInt(process.env.PORT, 10) : NaN;
const nginxPort = process.env.NGINX_PORT ? parseInt(process.env.NGINX_PORT, 10) : 8080;
const PORT = Number.isFinite(cliPort)
  ? cliPort
  : Number.isFinite(envPort) && envPort !== nginxPort
  ? envPort
  : Number(process.env.DEFAULT_APP_PORT || 3000);

// Dynamic XML Sitemap Index & Child Sitemaps (Google Search Console / Google News)
const SITEMAP_INDEX_CATEGORIES: string[] = [
  'berita',
  'hukum',
  'ekobis',
  'saintek',
  'lingkungan',
  'sosial',
  '0',
  '1',
  'mom-baby',
];

const SITEMAP_CATEGORY_KEYWORDS: Record<string, string[]> = {
  berita: ['berita', 'internasional', 'nasional', 'daerah', 'politik'],
  hukum: ['hukum', 'peradilan', 'kebijakan', 'aktivis', 'kriminal', 'investigasi'],
  ekobis: [
    'ekobis',
    'ekonomi',
    'industri',
    'bisnis & umkm',
    'keuangan',
    'perekonomian',
    'investasi',
    'ketenagakerjaan',
  ],
  saintek: ['saintek', 'pendidikan', 'teknologi', 'riset & sains', 'inovasi', 'antariksa'],
  lingkungan: [
    'lingkungan',
    'konservasi',
    'iklim',
    'energi & ebt',
    'maritim',
    'kehutanan',
    'satwa & biodiversitas',
    'bencana',
  ],
  sosial: ['sosial', 'inspirasi', 'kemanusiaan', 'budaya & tradisi', 'sejarah', 'seni & sastra'],
  '0': [
    'lifestyle',
    'religi',
    'pariwisata',
    'olahraga',
    'kuliner',
    'film',
    'musik',
    'fiksi',
    'kesehatan',
    'entertainment',
    'game',
  ],
  lifestyle: [
    'lifestyle',
    'religi',
    'pariwisata',
    'olahraga',
    'kuliner',
    'film',
    'musik',
    'fiksi',
    'kesehatan',
    'entertainment',
    'game',
  ],
  '1': ['her', 'kecantikan', 'fashion', 'karier wanita', 'kesehatan wanita', 'inspirasi perempuan'],
  her: ['her', 'kecantikan', 'fashion', 'karier wanita', 'kesehatan wanita', 'inspirasi perempuan'],
  'mom-baby': [
    'mom & baby',
    'mom-baby',
    'kehamilan',
    'parenting',
    'tumbuh kembang',
    'gizi anak',
    'kesehatan ibu & anak',
  ],
};

function getSitemapBaseUrl(req: express.Request): string {
  const protoHeader = req.headers['x-forwarded-proto'];
  const protocol = (Array.isArray(protoHeader) ? protoHeader[0] : protoHeader || req.protocol || 'https')
    .split(',')[0]
    .trim();
  const host = req.get('host') || 'gents.my.id';
  return `${protocol}://${host}`;
}

function formatIsoWithOffset(dateInput?: string | number | Date, offsetMinutes = 7 * 60): string {
  const parsed = dateInput ? new Date(dateInput) : new Date();
  const d = Number.isNaN(parsed.getTime()) ? new Date() : parsed;
  const shifted = new Date(d.getTime() + offsetMinutes * 60 * 1000);
  const pad = (n: number) => String(n).padStart(2, '0');
  const sign = offsetMinutes >= 0 ? '+' : '-';
  const absOffset = Math.abs(offsetMinutes);
  const offsetHours = pad(Math.floor(absOffset / 60));
  const offsetMins = pad(absOffset % 60);
  return `${shifted.getUTCFullYear()}-${pad(shifted.getUTCMonth() + 1)}-${pad(shifted.getUTCDate())}T${pad(
    shifted.getUTCHours()
  )}:${pad(shifted.getUTCMinutes())}:${pad(shifted.getUTCSeconds())}${sign}${offsetHours}:${offsetMins}`;
}

function wrapCdata(value: string): string {
  const safe = String(value ?? '').replace(/\]\]>/g, ']]]]><![CDATA[>');
  return `<![CDATA[ ${safe} ]]>`;
}

function escapeXml(value: string): string {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&apos;');
}

function isArticlePublished(a: any): boolean {
  return !a.status || ['publish', 'published', 'active'].includes(String(a.status).toLowerCase());
}

function articleMatchesCategory(a: any, categoryKey: string): boolean {
  const keywords = SITEMAP_CATEGORY_KEYWORDS[categoryKey];
  if (!keywords) return false;
  const fields = [a.category, a.subCategory, a.subcategory, ...(Array.isArray(a.tags) ? a.tags : [])]
    .filter(Boolean)
    .map((v) => String(v).toLowerCase().trim());
  return fields.some((val) => keywords.some((kw) => val === kw || val.includes(kw)));
}

async function loadArticlesForSitemap(): Promise<any[]> {
  try {
    return await Promise.race([
      loadNewsAsync(),
      new Promise<any[]>((resolve) => setTimeout(() => resolve(loadNews()), 3000)),
    ]);
  } catch {
    return loadNews();
  }
}

async function renderSitemapIndex(req: express.Request, res: express.Response) {
  try {
    const baseUrl = getSitemapBaseUrl(req);
    const nowIso = formatIsoWithOffset(new Date());
    const articles = (await loadArticlesForSitemap()).filter(isArticlePublished);

    const getLatestForCategory = (categoryKey: string): string => {
      let latestMs = 0;
      for (const a of articles) {
        if (!articleMatchesCategory(a, categoryKey)) continue;
        const ts = new Date(a.updatedAt || a.createdAt || 0).getTime();
        if (Number.isFinite(ts) && ts > latestMs) latestMs = ts;
      }
      return latestMs > 0 ? formatIsoWithOffset(latestMs) : nowIso;
    };

    const entries = [
      ...SITEMAP_INDEX_CATEGORIES.map((cat) => ({
        loc: `${baseUrl}/${cat}/sitemap_news.xml`,
        lastmod: getLatestForCategory(cat),
      })),
      {
        loc: `${baseUrl}/sitemap_pages.xml`,
        lastmod: nowIso,
      },
    ];

    const xml = `<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${entries
  .map(
    (entry) => `  <sitemap>
    <loc>${wrapCdata(entry.loc)}</loc>
    <lastmod>${wrapCdata(entry.lastmod)}</lastmod>
  </sitemap>`
  )
  .join('\n')}
</sitemapindex>`;

    res.setHeader('Content-Type', 'application/xml; charset=utf-8');
    res.setHeader('Cache-Control', 'public, max-age=3600');
    res.send(xml);
  } catch (err) {
    console.error('Sitemap index generation error:', err);
    res
      .status(500)
      .setHeader('Content-Type', 'application/xml; charset=utf-8')
      .send('<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></sitemapindex>');
  }
}

app.get('/sitemap', renderSitemapIndex);
app.get('/sitemap.xml', renderSitemapIndex);

app.get('/sitemap_pages.xml', (req, res) => {
  const baseUrl = getSitemapBaseUrl(req);
  const lastmod = formatIsoWithOffset(new Date());
  const staticPages = [
    { path: '/', priority: '1.0', changefreq: 'daily' },
    { path: '/#/feeds', priority: '0.9', changefreq: 'hourly' },
    { path: '/#/gentsight', priority: '0.8', changefreq: 'weekly' },
    { path: '/#/tentang-kami', priority: '0.6', changefreq: 'monthly' },
    { path: '/#/pedoman-media-siber', priority: '0.5', changefreq: 'yearly' },
    { path: '/#/kebijakan-privasi', priority: '0.5', changefreq: 'yearly' },
    { path: '/#/aturan-layanan', priority: '0.5', changefreq: 'yearly' },
    { path: '/#/karir', priority: '0.5', changefreq: 'monthly' },
    { path: '/#/hubungi-kami', priority: '0.6', changefreq: 'monthly' },
  ];

  const xml = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
${staticPages
  .map(
    (p) => `  <url>
    <loc>${wrapCdata(`${baseUrl}${p.path}`)}</loc>
    <lastmod>${wrapCdata(lastmod)}</lastmod>
    <changefreq>${p.changefreq}</changefreq>
    <priority>${p.priority}</priority>
  </url>`
  )
  .join('\n')}
</urlset>`;

  res.setHeader('Content-Type', 'application/xml; charset=utf-8');
  res.setHeader('Cache-Control', 'public, max-age=3600');
  res.send(xml);
});

app.get('/:category/sitemap_news.xml', async (req, res) => {
  try {
    const categoryKey = String(req.params.category || '').toLowerCase().trim();
    if (!SITEMAP_CATEGORY_KEYWORDS[categoryKey]) {
      return res
        .status(404)
        .setHeader('Content-Type', 'application/xml; charset=utf-8')
        .send(
          '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"></urlset>'
        );
    }

    const baseUrl = getSitemapBaseUrl(req);
    const articles = (await loadArticlesForSitemap()).filter(
      (a) => isArticlePublished(a) && articleMatchesCategory(a, categoryKey)
    );

    const xml = `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">
${articles
  .map((a) => {
    const username =
      (a.authorEmail || '').split('@')[0].toLowerCase() || slugify(a.author || 'redaksi');
    const slug = slugify(a.title || a.id);
    const loc = `${baseUrl}/#/${username}/${slug}`;
    const pubDate = formatIsoWithOffset(a.createdAt || a.updatedAt);
    const lastmod = formatIsoWithOffset(a.updatedAt || a.createdAt);
    return `  <url>
    <loc>${wrapCdata(loc)}</loc>
    <lastmod>${wrapCdata(lastmod)}</lastmod>
    <news:news>
      <news:publication>
        <news:name>Good News Nusantara</news:name>
        <news:language>id</news:language>
      </news:publication>
      <news:publication_date>${escapeXml(pubDate)}</news:publication_date>
      <news:title>${wrapCdata(String(a.title || 'Berita'))}</news:title>
    </news:news>
  </url>`;
  })
  .join('\n')}
</urlset>`;

    res.setHeader('Content-Type', 'application/xml; charset=utf-8');
    res.setHeader('Cache-Control', 'public, max-age=3600');
    res.send(xml);
  } catch (err) {
    console.error('Category sitemap generation error:', err);
    res
      .status(500)
      .setHeader('Content-Type', 'application/xml; charset=utf-8')
      .send(
        '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"></urlset>'
      );
  }
});

// Middleware: tambahkan cache headers ke response API
app.use('/api/', (req, res, next) => {
  if (req.method !== 'GET') {
    // Mutasi: no-store (jangan cache sama sekali)
    res.setHeader('Cache-Control', 'no-store');
    return next();
  }

  // Endpoint yang sering berubah (5 menit stale-while-revalidate)
  const SHORT_CACHE = ['/api/news', '/api/feeds', '/api/videos', '/api/topics', '/api/gallery'];
  if (SHORT_CACHE.some((p) => req.path.startsWith(p.replace('/api', '')))) {
    res.setHeader('Cache-Control', 'public, max-age=300, stale-while-revalidate=60');
    res.setHeader('Vary', 'Accept-Encoding');
  } else {
    res.setHeader('Cache-Control', 'private, no-store');
  }
  next();
});

async function startServer() {
  app.get('/health', (_req, res) => {
    res.status(200).json({ ok: true });
  });

  registerQrisRoutes(app);
  registerCommunityRoutes(app, {
    loadNewsAsync,
    loadUsersAsync,
    loadFeeds,
  });

  let viteServer: any = null;

  if (isProduction) {
    const distPath = path.resolve(__dirname, 'public_html');
    const fallbackDistPath = path.resolve(__dirname, 'dist');
    const finalPath = fs.existsSync(distPath) ? distPath : fallbackDistPath;

    if (fs.existsSync(finalPath)) {
      // Aset statis dengan hash (JS/CSS/fonts/images) — cache 1 tahun
      app.use('/assets/', express.static(path.join(finalPath, 'assets'), {
        maxAge: '1y',
        immutable: true,
        etag: true,
        lastModified: true,
        setHeaders(res, filePath) {
          res.setHeader('Cache-Control', 'public, max-age=31536000, immutable');
          res.setHeader('Vary', 'Accept-Encoding');
        },
      }));

      // Icon/favicon/SW — cache moderat dengan revalidation
      app.use('/icon/', express.static(path.join(finalPath, 'icon'), {
        maxAge: '7d',
        etag: true,
        setHeaders(res) {
          res.setHeader('Cache-Control', 'public, max-age=604800, must-revalidate');
        },
      }));

      // Service Worker — JANGAN di-cache (harus selalu fresh)
      app.use('/sw.js', (req, res) => {
        res.setHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
        res.setHeader('Service-Worker-Allowed', '/');
        res.setHeader('Content-Type', 'application/javascript; charset=utf-8');
        res.sendFile(path.resolve(finalPath, 'sw.js'));
      });

      // PWA Manifest — pastikan Content-Type application/manifest+json
      app.use('/manifest.webmanifest', (req, res) => {
        res.setHeader('Content-Type', 'application/manifest+json; charset=utf-8');
        res.setHeader('Cache-Control', 'public, max-age=3600');
        res.sendFile(path.resolve(finalPath, 'manifest.webmanifest'));
      });

      // Fallback: file statis lain
      app.use(express.static(finalPath, {
        etag: true,
        lastModified: true,
        setHeaders(res, filePath) {
          // index.html — revalidate selalu (SPA shell)
          if (filePath.endsWith('index.html')) {
            res.setHeader('Cache-Control', 'public, max-age=0, must-revalidate');
          }
        },
      }));

      // SPA catch-all: semua route non-API ke index.html
      app.get('*', (req, res, next) => {
        if (req.path.startsWith('/api/')) return next();
        res.setHeader('Cache-Control', 'public, max-age=0, must-revalidate');
        res.sendFile(path.resolve(finalPath, 'index.html'));
      });
    }
  } else {
    app.get('/sw.js', (_req, res) => {
      res.setHeader('Cache-Control', 'no-cache, no-store, must-revalidate');
      res.setHeader('Service-Worker-Allowed', '/');
      res.setHeader('Content-Type', 'application/javascript; charset=utf-8');
      res.sendFile(path.resolve(__dirname, 'public', 'sw.js'));
    });

    let viteMiddlewares: any = null;
    const viteReadyPromise = (async () => {
      try {
        const { createServer: createViteServer } = await import('vite');
        viteServer = await createViteServer({
          server: { middlewareMode: true, hmr: false, ws: false },
          appType: 'spa',
        });
        viteMiddlewares = viteServer.middlewares;
      } catch (e) {
        console.warn('Vite dev middleware skipped:', e);
      }
    })();

    app.use(async (req, res, next) => {
      try {
        if (req.path.startsWith('/api/') || req.path === '/health') return next();
        if (!viteMiddlewares) {
          await viteReadyPromise;
        }
        if (viteMiddlewares) {
          return viteMiddlewares(req, res, next);
        }
        return next();
      } catch (err) {
        return next(err);
      }
    });
  }

  const httpServer = app.listen(PORT, '0.0.0.0', () => {
    console.log(`Good News Nusantara Server listening on http://0.0.0.0:${PORT}`);
  });

  httpServer.on('error', (err) => {
    console.error('HTTP server error:', err);
  });

  const shutdown = async () => {
    httpServer.close(() => {
      process.exit(0);
    });
    if (viteServer && typeof viteServer.close === 'function') {
      await viteServer.close().catch(() => {});
    }
    setTimeout(() => process.exit(0), 500).unref();
  };

  process.on('SIGTERM', shutdown);
  process.on('SIGINT', shutdown);
}

startServer();
