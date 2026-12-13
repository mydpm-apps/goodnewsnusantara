import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const LIVE_ARTICLES_API_URL = 'https://gents.my.id/api/articles.php';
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

function mapApiArticle(row, idx = 0) {
  const id = String(row.id || `gnn-${Date.now()}-${idx}`);
  const rawImage = typeof row.image === 'string' ? row.image.trim() : '';
  const image = rawImage.startsWith('http')
    ? rawImage
    : `https://gents.my.id/api/cover.php?id=${encodeURIComponent(id)}`;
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
    views: Number(row.views || 0),
    comments: Array.isArray(row.comments) ? row.comments : [],
    status: row.status || 'publish',
  };
}

async function fetchLiveApiArticles(query = {}) {
  try {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 5000);
    const url = query.id
      ? `${LIVE_ARTICLES_API_URL}?id=${encodeURIComponent(String(query.id))}`
      : `${LIVE_ARTICLES_API_URL}?limit=${encodeURIComponent(String(query.limit || 50))}`;
    const res = await fetch(url, {
      headers: {
        'User-Agent': LIVE_API_USER_AGENT,
        Accept: 'application/json',
      },
      signal: controller.signal,
    });
    clearTimeout(timer);
    if (!res.ok) return [];
    const payload = await res.json();
    const rows = Array.isArray(payload?.data) ? payload.data : payload?.data ? [payload.data] : [];
    return rows.map((row, idx) => mapApiArticle(row, idx));
  } catch {
    return [];
  }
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
