import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const GNN_SYNC_ENDPOINTS = [
  'https://gnn.web.id/api/gnn_sync.php',
  'https://gents.my.id/api/gnn_sync.php',
];
const LIVE_API_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
const SUPABASE_URL = 'https://bqzcgwpyjanuvaqivpeo.supabase.co';
const SUPABASE_ANON_KEY = 'sb_publishable_PJY02yK96tsrbpINNdAQoA_w_7CMN8Q';

const TRENDING_TOPICS = [
  '#KabarBaikNusantara',
  '#GoodNewsNusantara',
  '#BanggaBuatanIndonesia',
  '#ReogUNESCO',
  '#InovasiAnakBangsa',
  '#PenglipuranBali',
  '#BadakJawaLahir',
  '#PadiAmfibiIPB',
];

function mapSyncComment(c, idx = 0) {
  return {
    id: String(c?.id || `c-sync-${Date.now()}-${idx}`),
    user: String(c?.name || c?.user || c?.author || 'Anonim'),
    text: String(c?.content || c?.text || c?.comment || ''),
    time: String(c?.time || c?.time_ago || c?.created_at || 'Terkini'),
  };
}

function mapApiArticle(row, idx = 0) {
  const id = String(row.id || row.slug || `gnn-${Date.now()}-${idx}`);
  const rawImage = typeof row.image === 'string' ? row.image.trim() : '';
  const coverMatch = rawImage.match(/https?:\/\/(?:gents\.my\.id|gnn\.web\.id)\/api\/cover\.php\?id=([^&\s]+)/i);
  const image = coverMatch
    ? `/api/cover?id=${encodeURIComponent(decodeURIComponent(coverMatch[1]))}`
    : rawImage.startsWith('http')
    ? rawImage
    : `/api/cover?id=${encodeURIComponent(id)}`;
  const rawTags = Array.isArray(row.tags)
    ? row.tags
    : typeof row.tags === 'string' && row.tags.trim()
    ? row.tags.split(',').map((t) => t.trim()).filter(Boolean)
    : [];

  return {
    id,
    category: String(row.category || 'NASIONAL').toUpperCase(),
    subCategory: row.sub_category || row.subCategory || 'TERKINI',
    title: row.title || '',
    content: row.content || row.summary || '',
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
    comments: Array.isArray(row.comments) ? row.comments.map((c, i) => mapSyncComment(c, i)) : [],
    status: row.status || 'publish',
  };
}

async function fetchLiveApiArticles(query = {}) {
  const search = new URLSearchParams();
  if (query.slug) {
    search.set('action', 'article');
    search.set('slug', String(query.slug));
  } else if (query.id) {
    search.set('action', 'article');
    search.set('id', String(query.id));
  } else {
    search.set('action', 'articles');
    search.set('limit', String(query.limit || 20));
    search.set('offset', String(query.offset || 0));
    search.set('category', String(query.category && String(query.category).toUpperCase() !== 'SEMUA' ? query.category : ''));
  }

  for (const baseUrl of GNN_SYNC_ENDPOINTS) {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 5000);
    try {
      const res = await fetch(`${baseUrl}?${search.toString()}`, {
        headers: {
          'User-Agent': LIVE_API_USER_AGENT,
          Accept: 'application/json',
        },
        signal: controller.signal,
      });
      if (!res.ok) continue;
      const contentType = res.headers.get('content-type') || '';
      if (!contentType.toLowerCase().includes('application/json')) continue;
      const payload = await res.json();
      if (query.id || query.slug) {
        const row = Array.isArray(payload?.data)
          ? payload.data[0]
          : payload?.article || payload?.data || payload;
        if (!row || (!row.id && !row.slug && !row.title)) continue;
        const mergedComments = Array.isArray(payload?.comments)
          ? payload.comments
          : Array.isArray(row?.comments)
          ? row.comments
          : [];
        return [mapApiArticle({ ...row, comments: mergedComments }, 0)];
      }
      const rows = Array.isArray(payload?.data)
        ? payload.data
        : Array.isArray(payload?.articles)
        ? payload.articles
        : Array.isArray(payload)
        ? payload
        : [];
      if (rows.length > 0) {
        return rows.map((row, idx) => mapApiArticle(row, idx));
      }
    } catch {
      // Coba endpoint berikutnya
    } finally {
      clearTimeout(timer);
    }
  }
  return [];
}

function readLocalArticles() {
  const candidates = [
    path.resolve(process.cwd(), 'gnn_news_db.json'),
    path.resolve(__dirname, '..', 'gnn_news_db.json'),
  ];

  for (const dbPath of candidates) {
    try {
      if (!fs.existsSync(dbPath)) continue;
      const raw = fs.readFileSync(dbPath, 'utf-8').trim();
      if (!raw) continue;
      const parsed = JSON.parse(raw);
      if (Array.isArray(parsed) && parsed.length > 0) {
        return parsed;
      }
    } catch {
      // Coba kandidat berikutnya
    }
  }
  return [];
}

async function fetchSupabaseArticles() {
  try {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 3500);
    const res = await fetch(
      `${SUPABASE_URL}/rest/v1/articles?select=*&order=created_at.desc`,
      {
        headers: {
          apikey: SUPABASE_ANON_KEY,
          Authorization: `Bearer ${SUPABASE_ANON_KEY}`,
        },
        signal: controller.signal,
      }
    );
    clearTimeout(timer);
    if (!res.ok) return [];
    const rows = await res.json();
    if (!Array.isArray(rows)) return [];
    return rows.map((row, idx) => mapApiArticle(row, idx));
  } catch {
    return [];
  }
}

export default async function handler(req, res) {
  try {
    let articles = await fetchLiveApiArticles(req.query || {});
    if (articles.length === 0) {
      articles = readLocalArticles();
    }
    if (articles.length === 0) {
      articles = await fetchSupabaseArticles();
    }

    if (req.query?.status) {
      const target = String(req.query.status).toLowerCase();
      articles = articles.filter((a) => (a.status || 'publish').toLowerCase() === target);
    }
    if (req.query?.category && String(req.query.category).toUpperCase() !== 'SEMUA') {
      const cat = String(req.query.category).toUpperCase();
      articles = articles.filter((a) => (a.category || '').toUpperCase() === cat);
    }

    res.setHeader('Cache-Control', 's-maxage=60, stale-while-revalidate=120');
    return res.status(200).json({
      success: true,
      data: req.query?.id ? articles[0] || null : articles,
      trendingTopics: TRENDING_TOPICS,
    });
  } catch (err) {
    return res.status(503).json({
      success: false,
      message: 'Server sedang sibuk, silakan coba beberapa saat lagi.',
      data: [],
    });
  }
}
