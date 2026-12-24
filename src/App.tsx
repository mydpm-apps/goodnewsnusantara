import React, { useState, useEffect, useRef, Suspense, lazy } from 'react';
import { fetchWithCache, invalidateCache, CACHE_TTL } from './utils/localCache';
import {
  Search,
  Flame,
  Tv,
  Radio,
  Share2,
  Bookmark,
  ThumbsUp,
  MessageSquare,
  Clock,
  ChevronRight,
  TrendingUp,
  Download,
  Send,
  Image as ImageIcon,
  Sliders,
  X,
  Play,
  Camera,
  Check,
  Link2,
  Menu,
  ChevronDown,
  RefreshCw,
  ExternalLink,
  Plus,
  Eye,
  EyeOff,
  Lock,
  ArrowLeft,
  ArrowRight,
  Film,
  Moon,
  Sun,
  Mail,
  AtSign,
  Twitter,
  Instagram,
  Facebook,
  Sparkles,
  Repeat2,
  MessageCircle,
  BadgeCheck
} from 'lucide-react';
import { GnfiLogo } from './components/GnfiLogo';
import type { StaticPageType } from './components/StaticPages';
import { User, Role, VideoItem } from './types/studio';

// Lazy-loaded heavy components (code splitting agar initial load super ringan)
const StudioDashboard = lazy(() => import('./components/studio/StudioDashboard').then((m) => ({ default: m.StudioDashboard })));
const SettingsManager = lazy(() => import('./components/studio/SettingsManager').then((m) => ({ default: m.SettingsManager })));
const SahabatRegisterModal = lazy(() => import('./components/studio/SahabatRegisterModal').then((m) => ({ default: m.SahabatRegisterModal })));
const StaticPages = lazy(() => import('./components/StaticPages').then((m) => ({ default: m.StaticPages })));
const PwaInstallPrompt = lazy(() => import('./components/PwaInstallPrompt').then((m) => ({ default: m.PwaInstallPrompt })));

const LazyFallback = (
  <div className="flex items-center justify-center py-20">
    <div className="w-7 h-7 border-3 border-red-600 border-t-transparent rounded-full animate-spin" />
  </div>
);

// Article model
export interface Article {
  id: string;
  category: 'NASIONAL' | 'INTERNASIONAL' | 'EKONOMI' | 'OLAHRAGA' | 'TEKNOLOGI' | 'HIBURAN' | 'GAYA HIDUP';
  subCategory?: string;
  title: string;
  content: string;
  image: string;
  caption?: string;
  breaking: boolean;
  featured: boolean;
  popularRank?: number;
  bullets: string[];
  date: string;
  timeAgo: string;
  author: string;
  authorEmail?: string;
  editor: string;
  location: string;
  keywords?: string[];
  imageCredit?: string;
  coverPosition?: string;
  coverZoom?: number;
  coverOffsetX?: number;
  coverOffsetY?: number;
  likes: number;
  views: number;
  comments: { id: string; user: string; text: string; time: string }[];
  isPhotoGallery?: boolean;
  photoCount?: number;
}

// Helpers for URL slug mapping
export const slugify = (text: string) => {
  return text
    .toLowerCase()
    .trim()
    .replace(/[^\w\s-]/g, '')
    .replace(/[\s_-]+/g, '-')
    .replace(/^-+|-+$/g, '');
};

export const getAuthorUsername = (art: Article) => {
  if (art.authorEmail) return art.authorEmail.split('@')[0].toLowerCase();
  return slugify(art.author);
};

export default function App() {
  const [economyModal, setEconomyModal] = useState<
    null | 'menu' | 'wallet' | 'gift' | 'creator' | 'subscriptions' | 'admin'
  >(null);
  const [studioUser, setStudioUser] = useState<{ email: string; name: string } | null>(() => {
    try {
      const saved = localStorage.getItem('studio_user');
      return saved ? JSON.parse(saved) : null;
    } catch (e) {
      return null;
    }
  });

  const [activeTab, setActiveTab] = useState<'home' | 'feeds' | 'feedDetail' | 'category' | 'detail' | 'story' | 'cms' | 'tv' | 'loginStudio' | 'author' | 'static' | 'pengaturan'>(() => {
    try {
      const hash = typeof window !== 'undefined' ? window.location.hash : '';
      const pathname = typeof window !== 'undefined' ? window.location.pathname : '';
      if (hash.startsWith('#/pengaturan') || pathname === '/pengaturan') {
        const saved = typeof window !== 'undefined' ? localStorage.getItem('studio_user') : null;
        return saved ? 'pengaturan' : 'loginStudio';
      }
      if (hash.startsWith('#/studio')) {
        const saved = typeof window !== 'undefined' ? localStorage.getItem('studio_user') : null;
        return saved ? 'cms' : 'loginStudio';
      }
      if (hash.startsWith('#/feeds')) {
        if (typeof window !== 'undefined') window.location.hash = '#/';
        return 'home';
      }
    } catch (e) {}
    return 'home';
  });

  const [staticPageType, setStaticPageType] = useState<StaticPageType>('about');

  const [selectedAuthor, setSelectedAuthor] = useState<{ name: string; username: string; email: string } | null>(null);
  const [selectedFeedId, setSelectedFeedId] = useState<string>(() => {
    try {
      const h = typeof window !== 'undefined' ? window.location.hash : '';
      if (h.startsWith('#/feeds/')) {
        return h.replace(/^#\/feeds\//, '').split('/')[0] || '';
      }
    } catch {}
    return '';
  });
  const [selectedFeedItem, setSelectedFeedItem] = useState<any>(null);

  const [loginEmail, setLoginEmail] = useState('');
  const [loginPassword, setLoginPassword] = useState('');
  const [loginError, setLoginError] = useState('');

  const [selectedCategory, setSelectedCategory] = useState<string>('SEMUA');
  const [activeTopNav, setActiveTopNav] = useState<string>('GoodTalk');
  const [isDarkMode, setIsDarkMode] = useState<boolean>(() => {
    const saved = localStorage.getItem('gnfi_theme');
    return saved ? saved === 'dark' : false;
  });
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [visibleCount, setVisibleCount] = useState<number>(12);
  const [articles, setArticles] = useState<Article[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [detailArticle, setDetailArticle] = useState<Article | null>(null);
  const [bookmarkedIds, setBookmarkedIds] = useState<string[]>([]);
  const [trendingTopics, setTrendingTopics] = useState<string[]>([]);
  const [liveSchedule, setLiveSchedule] = useState<{ time: string; program: string; host: string; isLive: boolean }[]>([]);

  // Persist dark mode and apply dynamic SEO title + description
  useEffect(() => {
    let pageTitle = 'Good News Nusantara — Portal Kabar Baik Indonesia';
    let pageDesc =
      'Good News Nusantara (GNN) adalah portal kabar baik, artikel inspiratif, dan berita positif Indonesia.';

    if (activeTab === 'detail' && detailArticle) {
      pageTitle = `${detailArticle.title} | Good News Nusantara`;
      const plain = (detailArticle.content || '').replace(/<[^>]*>?/gm, '').trim();
      if (plain) pageDesc = plain.slice(0, 155);
    } else if (activeTab === 'feeds' || activeTab === 'feedDetail') {
      pageTitle = 'Feeds — Good News Nusantara';
    }

    document.title = pageTitle;
    const metaDesc = document.querySelector('meta[name="description"]');
    if (metaDesc) {
      metaDesc.setAttribute('content', pageDesc);
    }

    if (isDarkMode) {
      document.documentElement.classList.add('dark');
      localStorage.setItem('gnfi_theme', 'dark');
    } else {
      document.documentElement.classList.remove('dark');
      localStorage.setItem('gnfi_theme', 'light');
    }
  }, [isDarkMode, detailArticle, activeTab]);
  
  // Mobile drawer
  const [mobileMenuOpen, setMobileMenuOpen] = useState<boolean>(false);
  const [searchOpen, setSearchOpen] = useState<boolean>(false);

  // Reader interactive state
  const [commentName, setCommentName] = useState<string>('');
  const [commentText, setCommentText] = useState<string>('');
  const [submittingComment, setSubmittingComment] = useState<boolean>(false);
  const [copySuccess, setCopySuccess] = useState<boolean>(false);
  const [articleReposted, setArticleReposted] = useState<boolean>(false);
  const [articleRepostCount, setArticleRepostCount] = useState<number>(0);
  const [repostingArticle, setRepostingArticle] = useState<boolean>(false);
  const [showShareGentModal, setShowShareGentModal] = useState<boolean>(false);
  const [shareGentMessage, setShareGentMessage] = useState<string>('');
  const [sharingToGent, setSharingToGent] = useState<boolean>(false);
  const [shareGentSuccess, setShareGentSuccess] = useState<boolean>(false);
  const [loadingFullArticle, setLoadingFullArticle] = useState<boolean>(false);
  const [fullArticleFailed, setFullArticleFailed] = useState<boolean>(false);
  const [fullArticleRetryKey, setFullArticleRetryKey] = useState<number>(0);
  const articleCommentsRef = useRef<HTMLDivElement>(null);

  const isArticleContentTruncated = (text?: string) => {
    const clean = (text || '').trim();
    return !clean || clean.length < 350 || clean.endsWith('...') || clean.endsWith('…');
  };

  // Sinkronkan status & jumlah repost saat membuka Detail Artikel
  useEffect(() => {
    setArticleReposted(false);
    setArticleRepostCount(0);
    if (!detailArticle?.id) return;
    fetch(`/api/feeds?article_id=${encodeURIComponent(detailArticle.id)}`)
      .then((r) => r.json())
      .then((res) => {
        if (res.success && Array.isArray(res.data) && res.data.length > 0) {
          const artFeed = res.data[0];
          const reposts: string[] = artFeed.reposts || [];
          setArticleRepostCount(reposts.length);
          if (studioUser) {
            const uname = ((studioUser as any).username || studioUser.email.split('@')[0]).toLowerCase();
            setArticleReposted(reposts.some((u) => u.toLowerCase() === uname));
          }
        }
      })
      .catch(() => {});
  }, [detailArticle?.id, studioUser]);

  // Ambil konten lengkap & komentar dari backend atau langsung via CORS gnn_sync.php
  useEffect(() => {
    if (activeTab !== 'detail' || !detailArticle?.id) return;
    const currentId = detailArticle.id;
    const currentSlug = slugify(detailArticle.title || currentId);
    const currentContent = (detailArticle.content || '').trim();
    if (!isArticleContentTruncated(currentContent) && fullArticleRetryKey === 0) {
      setLoadingFullArticle(false);
      setFullArticleFailed(false);
      return;
    }

    let cancelled = false;
    setLoadingFullArticle(true);
    setFullArticleFailed(false);

    const mapSyncComments = (rawComments: any[]) =>
      rawComments.map((c: any, idx: number) => ({
        id: String(c?.id || `c-sync-${Date.now()}-${idx}`),
        user: String(c?.name || c?.user || c?.author || 'Anonim'),
        text: String(c?.content || c?.text || c?.comment || ''),
        time: String(c?.time || c?.time_ago || c?.created_at || 'Terkini'),
      }));

    const applyFullData = (patch: Partial<Article>) => {
      if (cancelled) return;
      setDetailArticle((prev) => (prev && prev.id === currentId ? { ...prev, ...patch } : prev));
      setArticles((prev) => prev.map((a) => (a.id === currentId ? { ...a, ...patch } : a)));
    };

    const loadFullContent = async () => {
      // 1. Coba backend proxy /api/news/:id terlebih dahulu
      try {
        const res = await fetch(`/api/news/${encodeURIComponent(currentId)}`);
        if (res.ok) {
          const payload = await res.json();
          const data = payload?.data;
          if (data?.content && !isArticleContentTruncated(data.content)) {
            applyFullData({
              content: data.content,
              ...(Array.isArray(data.comments) && data.comments.length > 0 ? { comments: data.comments } : {}),
              ...(Array.isArray(data.bullets) && data.bullets.length > 0 ? { bullets: data.bullets } : {}),
            });
            if (!cancelled) setLoadingFullArticle(false);
            return;
          }
        }
      } catch {
        // Lanjut ke fetch langsung CORS gnn_sync.php
      }

      // 2. Fallback langsung dari browser ke API publik artikel
      const syncUrls = [
        `https://gnn.web.id/api/articles.php?id=${encodeURIComponent(currentId)}`,
        `https://gents.my.id/api/articles.php?id=${encodeURIComponent(currentId)}`,
        `https://gnn.web.id/api/gnn_sync.php?action=article&id=${encodeURIComponent(currentId)}`,
        `https://gnn.web.id/api/gnn_sync.php?action=article&slug=${encodeURIComponent(currentSlug)}`,
        `https://gents.my.id/api/gnn_sync.php?action=article&id=${encodeURIComponent(currentId)}`,
        `https://gents.my.id/api/gnn_sync.php?action=article&slug=${encodeURIComponent(currentSlug)}`,
      ];

      for (const url of syncUrls) {
        if (cancelled) return;
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 4500);
        try {
          const res = await fetch(url, {
            signal: controller.signal,
          });
          if (!res.ok) continue;
          const contentType = res.headers.get('content-type') || '';
          if (!contentType.toLowerCase().includes('application/json')) continue;
          const payload = await res.json();
          const row = Array.isArray(payload?.data)
            ? payload.data[0]
            : payload?.article || payload?.data || payload;
          const fullText = String(row?.content || row?.body || row?.full_content || row?.summary || '').trim();
          const rawComments = Array.isArray(payload?.comments)
            ? payload.comments
            : Array.isArray(row?.comments)
            ? row.comments
            : [];
          if (fullText && fullText.length > currentContent.length) {
            applyFullData({
              content: fullText,
              ...(rawComments.length > 0 ? { comments: mapSyncComments(rawComments) } : {}),
              ...(Array.isArray(row?.bullets) && row.bullets.length > 0 ? { bullets: row.bullets } : {}),
            });
            if (!cancelled) setLoadingFullArticle(false);
            return;
          }
        } catch {
          // Coba endpoint berikutnya
        } finally {
          clearTimeout(timer);
        }
      }

      if (!cancelled) {
        setLoadingFullArticle(false);
        if (isArticleContentTruncated(currentContent)) {
          setFullArticleFailed(true);
        }
      }
    };

    loadFullContent();
    return () => {
      cancelled = true;
    };
  }, [activeTab, detailArticle?.id, fullArticleRetryKey]);

  // Story & Social Card Render Creator State
  const [storyArticle, setStoryArticle] = useState<Article | null>(null);
  const [storyHighlightText, setStoryHighlightText] = useState<string>('');
  const [storyMainText, setStoryMainText] = useState<string>('Sempat Menguat, Kini 1 USD Kembali ke Rp18.000');
  const [storyBrand, setStoryBrand] = useState<'gnn' | 'cnn'>('gnn');
  const [storyRatio, setStoryRatio] = useState<'4:5' | '9:16' | '1:1'>('4:5');
  const [storyCustomImage, setStoryCustomImage] = useState<string>('https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80');
  const [storyFontSize, setStoryFontSize] = useState<'sm' | 'md' | 'lg'>('md');
  const [storyLayout, setStoryLayout] = useState<'full-cover' | 'gnn-split'>('full-cover');
  const [storyCreditText, setStoryCreditText] = useState<string>('Unsplash');
  const [isExportingStory, setIsExportingStory] = useState<boolean>(false);
  const storyPreviewRef = useRef<HTMLDivElement>(null);

  // CMS & AI Generation State
  const [cmsTitle, setCmsTitle] = useState<string>('');
  const [cmsContent, setCmsContent] = useState<string>('');
  const [cmsCategory, setCmsCategory] = useState<string>('Ekonomi');
  const [cmsSubCategory, setCmsSubCategory] = useState<string>('Ekonomi');
  const [cmsImage, setCmsImage] = useState<string>('');
  const [cmsAuthor, setCmsAuthor] = useState<string>('');
  const [cmsBreaking, setCmsBreaking] = useState<boolean>(false);
  const [cmsBullets, setCmsBullets] = useState<string[]>(['', '', '', '']);
  const [aiTopic, setAiTopic] = useState<string>('');
  const [generatingAI, setGeneratingAI] = useState<boolean>(false);
  const [savingArticle, setSavingArticle] = useState<boolean>(false);
  const [showRegisterModal, setShowRegisterModal] = useState<boolean>(false);

  const [videos, setVideos] = useState<VideoItem[]>([]);
  const [activeVideo, setActiveVideo] = useState<VideoItem | null>(null);
  const [selectedVideoModal, setSelectedVideoModal] = useState<VideoItem | null>(null);

  // GNN TV Portal specific state
  const [tvCategoryFilter, setTvCategoryFilter] = useState<string>('SEMUA');
  const [tvLikedIds, setTvLikedIds] = useState<string[]>([]);
  const [tvCopiedId, setTvCopiedId] = useState<string | null>(null);
  const playerRef = useRef<HTMLDivElement>(null);

  const fetchVideos = async () => {
    try {
      // Gunakan local device cache (IndexedDB) untuk videos
      const res = await fetchWithCache<any>('/api/videos', CACHE_TTL.videos);
      if (res && res.success && res.data && res.data.length > 0) {
        setVideos(res.data);
        setActiveVideo(res.data[0]);
      } else {
        const fallbackVids: VideoItem[] = [
          {
            id: 'vid-101',
            title: 'Keindahan Alam Indonesia dari Udara | Good News Nusantara',
            youtubeUrl: 'https://www.youtube.com/watch?v=w80-jEaF5o0',
            youtubeId: 'w80-jEaF5o0',
            description: 'Dokumenter pendek keindahan bentang alam nusantara Gunung Bromo, Bali, dan pantai pesisir eksotis Indonesia.',
            category: 'PARIWISATA',
            author: 'Redaktur Pelaksana (Reviuwer)',
            authorEmail: 'reviewer@gnn.id',
            date: '29 Sep 2026',
            duration: '04:15'
          },
          {
            id: 'vid-102',
            title: 'Inovasi Anak Bangsa 2026: Teknologi Hijau & Filter Air Suria',
            youtubeUrl: 'https://www.youtube.com/watch?v=5qap5aO4i9A',
            youtubeId: '5qap5aO4i9A',
            description: 'Liputan inovasi pemurni air bertenaga surya buatan mahasiswa IPB dan UGM untuk desa terpencil.',
            category: 'TEKNOLOGI',
            author: 'Admin Utama GNN',
            authorEmail: 'admin@gnn.id',
            date: '28 Sep 2026',
            duration: '06:30'
          },
          {
            id: 'vid-103',
            title: 'Swadharma Bhakti Nagara: Pertumbuhan Ekonomi & UMKM Digital',
            youtubeUrl: 'https://www.youtube.com/watch?v=EstkkvgM1KI',
            youtubeId: 'EstkkvgM1KI',
            description: 'Dokumenter perjalanan perbankan nasional dalam mendanai infrastruktur dan ekonomi kerakyatan Indonesia.',
            category: 'EKONOMI',
            author: 'Bagus Wicaksono',
            authorEmail: 'bagus@gnn.id',
            date: '28 Sep 2026',
            duration: '06:45'
          },
          {
            id: 'vid-104',
            title: 'Warisan Budaya Reog Ponorogo & Kebaya Indonesia di UNESCO Paris',
            youtubeUrl: 'https://www.youtube.com/watch?v=50F_bFuhw7Y',
            youtubeId: '50F_bFuhw7Y',
            description: 'Dokumentasi pementasan Reog Ponorogo saat disahkan UNESCO sebagai Warisan Budaya Takbenda Dunia.',
            category: 'BUDAYA',
            author: 'Fadhil Al Anshori',
            authorEmail: 'fadhil@gnn.id',
            date: '27 Sep 2026',
            duration: '05:10'
          },
          {
            id: 'vid-105',
            title: 'Konservasi Badak Jawa & Hutan Ujung Kulon Banten',
            youtubeUrl: 'https://www.youtube.com/watch?v=Kj5Q8x1oRRE',
            youtubeId: 'Kj5Q8x1oRRE',
            description: 'Upaya pelestarian satwa langka badak jawa oleh Rhino Protection Unit dan Kementerian LHK.',
            category: 'LINGKUNGAN',
            author: 'Annisa Maharani',
            authorEmail: 'annisa@gnn.id',
            date: '26 Sep 2026',
            duration: '07:20'
          },
          {
            id: 'vid-106',
            title: 'Kisah Petani Milenial Ekspor Kopi Arabika ke Pasar Eropa',
            youtubeUrl: 'https://www.youtube.com/watch?v=9v1L623m48w',
            youtubeId: '9v1L623m48w',
            description: 'Kisah sukses generasi muda Sukabumi memproduksi kopi organik dan menembus ekspor ke Eropa.',
            category: 'INSPIRASI',
            author: 'Redaksi GNN',
            authorEmail: 'admin@gnn.id',
            date: '25 Sep 2026',
            duration: '08:15'
          }
        ];
        setVideos(fallbackVids);
        setActiveVideo(fallbackVids[0]);
      }
    } catch (e) {
      console.error('Failed to load videos:', e);
    }
  };

  // Fetch initial data + sembunyikan splash screen setelah data siap
  useEffect(() => {
    // Sembunyikan splash screen setelah komponen mount
    const splash = document.getElementById('gnn-splash');
    if (splash) {
      splash.classList.add('hidden');
      setTimeout(() => splash.remove(), 350);
    }

    // Jika di HP langsung membuka Feeds/Detail Gents, prioritaskan render Feeds dulu
    // agar tidak terjadi waterfall dengan /api/news dan /api/videos
    if (activeTab === 'feeds' || activeTab === 'feedDetail') {
      const timer = setTimeout(() => {
        fetchArticles();
        fetchVideos();
      }, 150);
      return () => clearTimeout(timer);
    }

    fetchArticles();
    fetchVideos();
  }, []);

  // Hash Route Navigation Sync for Public Portal & Studio
  // Supports:
  // - Link Penulis: /#/:username  (e.g., /#/fadhil, /#/bagus, /#/sahabat)
  // - Link Artikel: /#/:username/:judul-artikel (e.g., /#/fadhil/sempat-menguat-kini-1-usd-kembali-ke-rp18000)
  useEffect(() => {
    const handleHash = () => {
      const rawHash = window.location.hash;
      if (!rawHash || rawHash === '#/' || rawHash === '#/home') {
        const isMobile = window.innerWidth < 1024 || /Android|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
        if (isMobile) {
          window.location.hash = '#/feeds';
          setActiveTab('feeds');
        } else {
          setActiveTab('home');
        }
        return;
      }

      const cleanHash = rawHash.replace(/^#\//, '');
      const parts = cleanHash.split('/');

      if (parts[0] === 'feeds') {
        if (parts[1]) {
          setSelectedFeedId(parts[1]);
          setActiveTab('feedDetail');
        } else {
          setSelectedFeedId('');
          setSelectedFeedItem(null);
          setActiveTab('feeds');
        }
        return;
      }

      if (parts[0] === 'tentang-kami' || parts[0] === 'about') {
        setStaticPageType('about');
        setActiveTab('static');
        return;
      }
      if (parts[0] === 'hubungi-kami' || parts[0] === 'contact' || parts[0] === 'kontak') {
        setStaticPageType('contact');
        setActiveTab('static');
        return;
      }
      if (parts[0] === 'aturan-layanan' || parts[0] === 'terms') {
        setStaticPageType('terms');
        setActiveTab('static');
        return;
      }
      if (parts[0] === 'kebijakan-privasi' || parts[0] === 'privacy') {
        setStaticPageType('privacy');
        setActiveTab('static');
        return;
      }
      if (parts[0] === 'pedoman-media-siber' || parts[0] === 'pedoman-siber') {
        setStaticPageType('guidelines-media');
        setActiveTab('static');
        return;
      }
      if (parts[0] === 'panduan-pengguna' || parts[0] === 'guidelines-user') {
        setStaticPageType('guidelines-user');
        setActiveTab('static');
        return;
      }

      if (parts[0] === 'kategori' && parts[1]) {
        setSelectedCategory(decodeURIComponent(parts[1]));
        setActiveTab('category');
        return;
      }
      if (parts[0] === 'story' || parts[0] === 'render') {
        const targetId = parts[1];
        if (targetId && articles.length > 0) {
          const found = articles.find((a) => a.id === targetId || slugify(a.title) === targetId || getAuthorUsername(a) === targetId);
          if (found) {
            setStoryArticle(found);
            setStoryCustomImage(found.image);
            setStoryMainText(found.title);
            let initialCredit = found.imageCredit || '';
            if (!initialCredit && found.caption && found.caption.toLowerCase().includes('unsplash')) {
              initialCredit = 'Unsplash';
            }
            setStoryCreditText(initialCredit || found.author || 'Unsplash');
          }
        }
        setActiveTab('story');
        return;
      }
      if (parts[0] === 'tv') {
        setActiveTab('tv');
        return;
      }
      if (parts[0] === 'pengaturan') {
        if (!studioUser) {
          setActiveTab('loginStudio');
        } else {
          setActiveTab('pengaturan');
        }
        return;
      }
      if (parts[0] === 'studio') {
        if (!studioUser) {
          setActiveTab('loginStudio');
        } else {
          setActiveTab('cms');
        }
        return;
      }
      if (parts[0] === 'artikel' && parts[1]) {
        const found = articles.find((a) => a.id === parts[1]);
        if (found) {
          setDetailArticle(found);
          setActiveTab('detail');
          return;
        }
      }

      // Route: /#/:username/:slug/render
      if (parts.length >= 3 && (parts[2] === 'render' || parts[2] === 'story')) {
        const [username, articleSlug] = parts;
        const found = articles.find((a) => {
          const aUsername = getAuthorUsername(a);
          const aSlug = slugify(a.title);
          return (
            (aUsername === username || a.id === username) &&
            (aSlug === articleSlug || a.id === articleSlug || articleSlug.includes(a.id))
          ) || a.id === articleSlug || slugify(a.title) === articleSlug;
        });

        if (found) {
          setStoryArticle(found);
          setStoryCustomImage(found.image);
          setStoryMainText(found.title);
          let initialCredit = found.imageCredit || '';
          if (!initialCredit && found.caption && found.caption.toLowerCase().includes('unsplash')) {
            initialCredit = 'Unsplash';
          }
          setStoryCreditText(initialCredit || found.author || 'Unsplash');
          setActiveTab('story');
          return;
        }
      }

      if (parts[0] === 'profil' && parts[1]) {
        // Link Profil Penulis: /#/profil/:username
        const username = parts[1].toLowerCase();
        const authorArticles = articles.filter(
          (a) =>
            (a.authorEmail && a.authorEmail.split('@')[0].toLowerCase() === username) ||
            slugify(a.author) === username ||
            a.author.toLowerCase().includes(username)
        );
        if (authorArticles.length > 0) {
          setSelectedAuthor({
            name: authorArticles[0].author,
            username,
            email: authorArticles[0].authorEmail || `${username}@gnn.id`,
          });
          setActiveTab('author');
        } else {
          setActiveTab('home');
        }
        return;
      }

      if (parts.length === 1 && parts[0]) {
        // Link Penulis: /#/:username
        const username = parts[0].toLowerCase();
        const authorArticles = articles.filter(
          (a) =>
            (a.authorEmail && a.authorEmail.split('@')[0].toLowerCase() === username) ||
            slugify(a.author) === username ||
            a.author.toLowerCase().includes(username)
        );
        if (authorArticles.length > 0) {
          setSelectedAuthor({
            name: authorArticles[0].author,
            username,
            email: authorArticles[0].authorEmail || `${username}@gnn.id`,
          });
          setActiveTab('author');
        } else {
          setActiveTab('home');
        }
      } else if (parts.length >= 2) {
        // Link Artikel: /#/:username/:judul-artikel
        const [username, articleSlug] = parts;
        const found = articles.find((a) => {
          const aUsername = getAuthorUsername(a);
          const aSlug = slugify(a.title);
          return (
            (aUsername === username || a.id === username) &&
            (aSlug === articleSlug || a.id === articleSlug || articleSlug.includes(a.id))
          ) || a.id === articleSlug || slugify(a.title) === articleSlug;
        });

        if (found) {
          setDetailArticle(found);
          setActiveTab('detail');
        }
      }
    };

    handleHash();
    window.addEventListener('hashchange', handleHash);
    return () => window.removeEventListener('hashchange', handleHash);
  }, [articles, studioUser]);

  const selectArticleForStory = (art: Article) => {
    const aUsername = getAuthorUsername(art);
    const aSlug = slugify(art.title);

    setStoryArticle(art);
    setStoryCustomImage(art.image);
    setStoryHighlightText('');
    setStoryMainText(art.title || '');

    // Determine initial credit
    let initialCredit = art.imageCredit || '';
    if (!initialCredit && art.caption) {
      if (art.caption.toLowerCase().includes('unsplash')) {
        initialCredit = 'Unsplash';
      } else {
        const match = art.caption.match(/\((?:Dokumentasi|Foto|Sumber|Kredit|GNN)?\s*\/?\s*([^)]+)\)/i);
        if (match) initialCredit = match[1].trim();
      }
    }
    if (!initialCredit) {
      initialCredit = art.author || 'Unsplash';
    }
    setStoryCreditText(initialCredit);

    setActiveTab('story');
    window.location.hash = `#/${aUsername}/${aSlug}/render`;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const fetchArticles = async (forceRefresh = false) => {
    setLoading(true);
    try {
      const GENTS_API = '/api/news';
      const LIVE_CACHE_KEY = '/api/news:live';
      if (forceRefresh) {
        await invalidateCache([GENTS_API, LIVE_CACHE_KEY]);
      }
      const data = await fetchWithCache<any>(GENTS_API, CACHE_TTL.articles, LIVE_CACHE_KEY);
      const rawList = Array.isArray(data)
        ? data
        : Array.isArray(data?.data)
        ? data.data
        : Array.isArray(data?.articles)
        ? data.articles
        : [];
      if (rawList.length > 0) {
        const publishedOnly = rawList.filter((a: any) =>
          !a.status ||
          ['publish', 'published', 'active'].includes(String(a.status).toLowerCase())
        );
        const finalArticles = publishedOnly.length > 0 ? publishedOnly : rawList;
        setArticles(finalArticles);
        setTrendingTopics(data?.trendingTopics || []);
        setLiveSchedule(data?.liveSchedule || []);
        if (finalArticles.length > 0 && !storyArticle) {
          setStoryArticle(finalArticles[0]);
          setStoryCreditText(finalArticles[0].imageCredit || 'Unsplash');
        }
      }
    } catch (e) {
      console.error('Gagal mengambil berita:', e);
    } finally {
      setLoading(false);
    }
  };

  // Like handler (Requires Login)
  const handleLike = async (id: string, e?: React.MouseEvent) => {
    if (e) e.stopPropagation();
    if (!studioUser) {
      setActiveTab('loginStudio');
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }

    const currentUsername = (studioUser as any).username || studioUser.email.split('@')[0].toLowerCase();
    try {
      const res = await fetch(`/api/news/${id}/like`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ username: currentUsername }),
      });
      const data = await res.json();
      if (data.success) {
        setArticles(prev => prev.map(a => a.id === id ? { ...a, likes: data.likes } : a));
        if (detailArticle && detailArticle.id === id) {
          setDetailArticle(prev => prev ? { ...prev, likes: data.likes } : null);
        }
      }
    } catch (err) {
      console.error(err);
    }
  };

  // Comment submission (1 data sync dengan Gents artikel)
  const handleCommentSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const effectiveName = (studioUser?.name || commentName).trim();
    const effectiveUsername = studioUser
      ? ((studioUser as any).username || studioUser.email.split('@')[0]).toLowerCase()
      : slugify(effectiveName);
    if (!detailArticle || !effectiveName || !commentText.trim()) return;

    setSubmittingComment(true);
    try {
      const res = await fetch(`/api/news/${detailArticle.id}/comment`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          user: effectiveName,
          username: effectiveUsername,
          text: commentText.trim(),
        }),
      });
      const data = await res.json();
      if (data.success) {
        const updated = [data.comment, ...(detailArticle.comments || [])];
        setDetailArticle({ ...detailArticle, comments: updated });
        setArticles(prev => prev.map(a => a.id === detailArticle.id ? { ...a, comments: updated } : a));
        setCommentText('');
        await invalidateCache(['/api/news']);
        window.dispatchEvent(new CustomEvent('gnn:feeds-updated'));
      }
    } catch (err) {
      console.error(err);
    } finally {
      setSubmittingComment(false);
    }
  };

  // Repost artikel ke Gents Feed
  const handleRepostArticle = async (articleId: string) => {
    if (!studioUser) {
      setActiveTab('loginStudio');
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    const currentUsername = ((studioUser as any).username || studioUser.email.split('@')[0]).toLowerCase();
    setRepostingArticle(true);
    try {
      const res = await fetch(`/api/news/${articleId}/repost`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ username: currentUsername }),
      });
      const data = await res.json();
      if (data.success) {
        setArticleReposted(!!data.userReposted);
        setArticleRepostCount(data.repostsCount ?? 0);
        window.dispatchEvent(new CustomEvent('gnn:feeds-updated'));
      }
    } catch (err) {
      console.error('Gagal repost artikel:', err);
    } finally {
      setRepostingArticle(false);
    }
  };

  // Bagikan artikel ke Gents Message (Feeds)
  const handleShareToGent = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!detailArticle) return;
    if (!studioUser) {
      setShowShareGentModal(false);
      setActiveTab('loginStudio');
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }

    const currentUsername = ((studioUser as any).username || studioUser.email.split('@')[0]).toLowerCase();
    const authorUsername = getAuthorUsername(detailArticle);
    const articleSlug = slugify(detailArticle.title);
    const articleUrl = `/#/${authorUsername}/${articleSlug}`;

    setSharingToGent(true);
    try {
      const res = await fetch('/api/feeds', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          type: 'article',
          author: studioUser.name || currentUsername,
          author_username: currentUsername,
          author_avatar:
            (studioUser as any).avatar ||
            'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
          author_role: (studioUser as any).role || 'sahabat',
          content: shareGentMessage.trim() || `Membagikan artikel: "${detailArticle.title}"`,
          topic_name: detailArticle.category,
          article_id: detailArticle.id,
          article_title: detailArticle.title,
          article_image: detailArticle.image,
          article_category: detailArticle.category,
          article_url: articleUrl,
        }),
      });
      const data = await res.json();
      if (data.success) {
        setShareGentMessage('');
        setShowShareGentModal(false);
        setShareGentSuccess(true);
        setTimeout(() => setShareGentSuccess(false), 3000);
        window.dispatchEvent(new CustomEvent('gnn:feeds-updated'));
      }
    } catch (err) {
      console.error('Gagal membagikan ke Gents:', err);
    } finally {
      setSharingToGent(false);
    }
  };

  // Bookmark toggle
  const toggleBookmark = (id: string, e?: React.MouseEvent) => {
    if (e) e.stopPropagation();
    setBookmarkedIds(prev => prev.includes(id) ? prev.filter(item => item !== id) : [...prev, id]);
  };

  // Navigate to reader with requested /#/:username/:judul-artikel link format
  const openDetail = (art: Article) => {
    setDetailArticle(art);
    setActiveTab('detail');
    const username = getAuthorUsername(art);
    const slug = slugify(art.title);
    window.location.hash = `#/${username}/${slug}`;
    window.scrollTo({ top: 0, behavior: 'smooth' });

    fetch(`/api/news/${encodeURIComponent(art.id)}/read`, { method: 'POST' })
      .then((r) => r.json())
      .then((res) => {
        if (res?.success && typeof res.views === 'number') {
          setDetailArticle((prev) => (prev && prev.id === art.id ? { ...prev, views: res.views } : prev));
          setArticles((prev) => prev.map((a) => (a.id === art.id ? { ...a, views: res.views } : a)));
        }
      })
      .catch(() => {});
  };

  // Navigate to author profile with /#/profil/:username format
  const openAuthorProfile = (artOrName: Article | string, e?: React.MouseEvent) => {
    if (e) e.stopPropagation();
    let name = '';
    let username = '';
    if (typeof artOrName === 'string') {
      name = artOrName;
      username = slugify(artOrName);
    } else {
      name = artOrName.author;
      username = getAuthorUsername(artOrName);
    }
    setSelectedAuthor({ name, username, email: `${username}@gnn.id` });
    setActiveTab('author');
    window.location.hash = `#/profil/${username}`;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  // Copy article link
  const copyShareLink = (art: Article) => {
    navigator.clipboard.writeText(window.location.href);
    setCopySuccess(true);
    setTimeout(() => setCopySuccess(false), 2500);
  };

  // Export Render Desain as PNG (native browser rendering via html-to-image for 100% pixel-exact output)
  const downloadStoryPNG = async () => {
    if (!storyPreviewRef.current) return;
    setIsExportingStory(true);

    const targetEl = storyPreviewRef.current;
    const editables = Array.from(targetEl.querySelectorAll('[contenteditable]'));

    try {
      // 1. Ensure custom web fonts (Roboto Serif) are ready
      if (document.fonts) {
        await document.fonts.ready;
      }

      // 2. Temporarily disable contenteditable during capture to prevent browser selection/cursor padding shifts
      editables.forEach((el) => {
        el.setAttribute('contenteditable', 'false');
      });

      await new Promise((res) => setTimeout(res, 150));

      // 3. Render using native browser SVG foreignObject renderer (html-to-image, dynamic import)
      const { toPng } = await import('html-to-image');
      const dataUrl = await toPng(targetEl, {
        pixelRatio: 3,
        cacheBust: true,
        backgroundColor: '#000000',
      });

      const a = document.createElement('a');
      a.href = dataUrl;
      a.download = `Render-Desain-${(storyHighlightText || 'Story').replace(/[^a-zA-Z0-9]/g, '')}-${Date.now()}.png`;
      a.click();
    } catch (err) {
      console.error('html-to-image export error, trying html2canvas fallback:', err);
      try {
        const { default: html2canvas } = await import('html2canvas');
        const canvas = await html2canvas(targetEl, {
          scale: 3,
          useCORS: true,
          backgroundColor: '#000000',
          logging: false,
        });
        const url = canvas.toDataURL('image/png');
        const a = document.createElement('a');
        a.href = url;
        a.download = `Render-Desain-${(storyHighlightText || 'Story').replace(/[^a-zA-Z0-9]/g, '')}-${Date.now()}.png`;
        a.click();
      } catch (fallbackErr) {
        alert('Gagal mengekspor gambar render: ' + (fallbackErr instanceof Error ? fallbackErr.message : String(fallbackErr)));
      }
    } finally {
      // 4. Restore contenteditable attributes for live editing
      editables.forEach((el) => {
        el.setAttribute('contenteditable', 'true');
      });
      setIsExportingStory(false);
    }
  };

  // AI Generate article
  const handleAIGenerate = async () => {
    if (!aiTopic.trim()) return;
    setGeneratingAI(true);
    try {
      const res = await fetch('/api/news/generate-ai', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ topic: aiTopic, category: cmsCategory }),
      });
      const data = await res.json();
      if (data.success && data.data) {
        setArticles(prev => [data.data, ...prev]);
        setAiTopic('');
        openDetail(data.data);
      } else {
        alert(data.message || 'Gagal membuat berita AI.');
      }
    } catch (err) {
      console.error(err);
      alert('Terjadi kesalahan koneksi AI.');
    } finally {
      setGeneratingAI(false);
    }
  };

  // Manual CMS submit
  const handleManualSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!cmsTitle || !cmsContent) {
      alert('Judul dan isi berita wajib diisi.');
      return;
    }
    setSavingArticle(true);
    try {
      const filteredBullets = cmsBullets.filter(b => b.trim() !== '');
      const res = await fetch('/api/news', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          title: cmsTitle,
          content: cmsContent,
          category: cmsCategory,
          subCategory: cmsSubCategory,
          image: cmsImage,
          author: cmsAuthor,
          breaking: cmsBreaking,
          bullets: filteredBullets.length > 0 ? filteredBullets : [cmsTitle],
        }),
      });
      const data = await res.json();
      if (data.success && data.data) {
        setArticles(prev => [data.data, ...prev]);
        setCmsTitle('');
        setCmsContent('');
        setCmsBullets(['', '', '', '']);
        openDetail(data.data);
      }
    } catch (err) {
      console.error(err);
      alert('Gagal mempublikasikan artikel.');
    } finally {
      setSavingArticle(false);
    }
  };

  // Navigation categories with subcategories dropdown configuration
  const CATEGORY_NAV_ITEMS: { name: string; subcategories?: string[] }[] = [
    {
      name: 'Berita',
      subcategories: ['Internasional', 'Nasional', 'Daerah', 'Politik'],
    },
    {
      name: 'Hukum',
      subcategories: ['Peradilan', 'Kebijakan', 'Aktivis', 'Kriminal', 'Investigasi'],
    },
    {
      name: 'Ekobis',
      subcategories: ['Industri', 'Bisnis & UMKM', 'Keuangan', 'Perekonomian', 'Investasi', 'Ketenagakerjaan'],
    },
    {
      name: 'Saintek',
      subcategories: ['Pendidikan', 'Teknologi', 'Riset & Sains', 'Inovasi', 'Antariksa'],
    },
    {
      name: 'Lingkungan',
      subcategories: ['Konservasi', 'Iklim', 'Energi & EBT', 'Maritim', 'Kehutanan', 'Satwa & Biodiversitas', 'Bencana'],
    },
    {
      name: 'Sosial',
      subcategories: ['Inspirasi', 'Kemanusiaan', 'Budaya & Tradisi', 'Sejarah', 'Seni & Sastra'],
    },
    {
      name: 'Lifestyle',
      subcategories: ['Religi', 'Pariwisata', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment', 'Game'],
    },
    {
      name: 'Her',
      subcategories: ['Kecantikan', 'Fashion', 'Karier Wanita', 'Kesehatan Wanita', 'Inspirasi Perempuan'],
    },
    {
      name: 'Mom & Baby',
      subcategories: ['Kehamilan', 'Parenting', 'Tumbuh Kembang', 'Gizi Anak', 'Kesehatan Ibu & Anak'],
    },
  ];

  const SUB_CATEGORIES = [
    'SEMUA',
    'Internasional', 'Nasional', 'Daerah', 'Politik',
    'Peradilan', 'Kebijakan', 'Aktivis', 'Kriminal', 'Investigasi',
    'Industri', 'Bisnis & UMKM', 'Keuangan', 'Perekonomian', 'Investasi', 'Ketenagakerjaan',
    'Pendidikan', 'Teknologi', 'Riset & Sains', 'Inovasi', 'Antariksa',
    'Konservasi', 'Iklim', 'Energi & EBT', 'Maritim', 'Kehutanan', 'Satwa & Biodiversitas', 'Bencana',
    'Inspirasi', 'Kemanusiaan', 'Budaya & Tradisi', 'Sejarah', 'Seni & Sastra',
    'Religi', 'Pariwisata', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment', 'Game',
    'Kecantikan', 'Fashion', 'Karier Wanita', 'Kesehatan Wanita', 'Inspirasi Perempuan',
    'Kehamilan', 'Parenting', 'Tumbuh Kembang', 'Gizi Anak', 'Kesehatan Ibu & Anak'
  ];

  // Filtered articles (Comprehensive search)
  const filteredArticles = articles.filter(a => {
    const q = searchQuery.toLowerCase().trim();
    const matchQuery = !q || 
      a.title.toLowerCase().includes(q) || 
      a.content.toLowerCase().includes(q) ||
      (a.author && a.author.toLowerCase().includes(q)) ||
      (a.category && a.category.toLowerCase().includes(q)) ||
      (a.subCategory && a.subCategory.toLowerCase().includes(q)) ||
      (a.location && a.location.toLowerCase().includes(q)) ||
      (a.editor && a.editor.toLowerCase().includes(q)) ||
      (a.bullets && a.bullets.some(b => b.toLowerCase().includes(q)));

    if (selectedCategory === 'SEMUA') {
      return matchQuery;
    }

    const sel = selectedCategory.toLowerCase();
    const artCat = (a.category || '').toLowerCase();
    const artSub = (a.subCategory || '').toLowerCase();
    const artTitle = (a.title || '').toLowerCase();
    const artContent = (a.content || '').toLowerCase();

    // Map parent categories to their relevant keywords/subcategories
    const categoryMap: Record<string, string[]> = {
      'berita': ['berita', 'internasional', 'nasional', 'daerah', 'politik'],
      'hukum': ['hukum', 'peradilan', 'kebijakan', 'aktivis', 'kriminal', 'investigasi'],
      'ekobis': ['ekobis', 'ekonomi', 'industri', 'bisnis & umkm', 'keuangan', 'perekonomian', 'investasi', 'ketenagakerjaan'],
      'saintek': ['saintek', 'pendidikan', 'teknologi', 'riset & sains', 'inovasi', 'antariksa'],
      'lingkungan': ['lingkungan', 'konservasi', 'iklim', 'energi & ebt', 'maritim', 'kehutanan', 'satwa & biodiversitas', 'bencana'],
      'sosial': ['sosial', 'inspirasi', 'kemanusiaan', 'budaya & tradisi', 'sejarah', 'seni & sastra'],
      'lifestyle': ['lifestyle', 'religi', 'pariwisata', 'olahraga', 'kuliner', 'film', 'musik', 'fiksi', 'kesehatan', 'entertainment', 'game'],
      'her': ['her', 'kecantikan', 'fashion', 'karier wanita', 'kesehatan wanita', 'inspirasi perempuan'],
      'mom & baby': ['mom & baby', 'kehamilan', 'parenting', 'tumbuh kembang', 'gizi anak', 'kesehatan ibu & anak']
    };

    const searchTerms = categoryMap[sel] || [sel];

    const matchCat = searchTerms.some(term => 
      artCat.includes(term) || 
      artSub.includes(term) ||
      artTitle.includes(term) ||
      artContent.includes(term)
    );

    return matchCat && matchQuery;
  });

  // Filtered videos (Comprehensive video search)
  const filteredVideos = videos.filter((v) => {
    const q = searchQuery.toLowerCase().trim();
    if (!q) return true;
    return (
      v.title.toLowerCase().includes(q) ||
      v.description.toLowerCase().includes(q) ||
      v.category.toLowerCase().includes(q) ||
      (v.subCategory && v.subCategory.toLowerCase().includes(q)) ||
      v.author.toLowerCase().includes(q)
    );
  });

  const featuredArticle = articles.find(a => a.featured) || articles[0];
  const breakingArticles = articles.filter(a => a.breaking);

  // Ordered deduplication across Home Portal sections so no article repeats between sections
  const usedHomeIds = new Set<string>();
  const takeUnique = (source: Article[], count: number): Article[] => {
    const out: Article[] = [];
    for (const a of source) {
      if (out.length >= count) break;
      if (!a || usedHomeIds.has(a.id)) continue;
      usedHomeIds.add(a.id);
      out.push(a);
    }
    return out;
  };
  const sortedByViews = [...articles].sort((a, b) => (b.views || 0) - (a.views || 0));

  // Section 1: Top 3-Column Editorial Spotlight
  const topTerbaruArticles = takeUnique(articles, 4);
  const topTrendingArticles = (() => {
    const fromPopular = takeUnique(sortedByViews, 3);
    if (fromPopular.length < 3) {
      return [...fromPopular, ...takeUnique(articles, 3 - fromPopular.length)];
    }
    return fromPopular;
  })();
  const topCenterLead = takeUnique(articles, 1)[0] || featuredArticle;
  const topCenterSubs = takeUnique(articles, 2);

  // Section 2: Signature Hero Grid
  const heroFeaturedArticle = takeUnique(
    featuredArticle && !usedHomeIds.has(featuredArticle.id) ? [featuredArticle, ...articles] : articles,
    1
  )[0];
  const sideArticles = takeUnique(articles, 4);

  // Section 3 (Sidebar): Terpopuler
  const popularArticles = (() => {
    const fromPopular = takeUnique(sortedByViews, 5);
    if (fromPopular.length < 5) {
      return [...fromPopular, ...takeUnique(articles, 5 - fromPopular.length)];
    }
    return fromPopular;
  })();

  // Section 3 (Sidebar): Category News Blocks (mutually unique across blocks & prior sections)
  const homeCategoryGroups = [
    { key: 'EKONOMI', label: 'EKONOMI & BISNIS', subFilter: ['Ekonomi', 'Bisnis', 'Investasi', 'Kemandirian Pangan', 'Ekobis'] },
    { key: 'SAINTEK', label: 'PENDIDIKAN & SAINTEK', subFilter: ['Pendidikan', 'Teknologi', 'Saintek', 'Inovasi Pertanian'] },
    { key: 'BUDAYA', label: 'BUDAYA & PARIWISATA', subFilter: ['Budaya', 'Pariwisata', 'Warisan Nusantara', 'Desa Wisata', 'Konservasi Fauna', 'Sosial', 'Lifestyle'] },
  ].map((catGroup) => {
    const matched = articles.filter(
      (a) =>
        !usedHomeIds.has(a.id) &&
        (a.category === catGroup.key ||
          a.category === catGroup.label ||
          (a.subCategory && catGroup.subFilter.some((sf) => a.subCategory?.toLowerCase().includes(sf.toLowerCase()))) ||
          catGroup.subFilter.some((sf) => a.category.toLowerCase().includes(sf.toLowerCase())))
    );
    return {
      ...catGroup,
      displayList: takeUnique(matched, 3),
    };
  });

  // Section 3 (Main Feed): Berita Terkini (only remaining unused articles on default Home view)
  const homeFeedArticles = (selectedCategory === 'SEMUA' && !searchQuery)
    ? (() => {
        const remaining = filteredArticles.filter((a) => !usedHomeIds.has(a.id));
        return remaining.length > 0 ? remaining : filteredArticles;
      })()
    : filteredArticles;

  const CATEGORIES = [
    'SEMUA',
    'NASIONAL',
    'INTERNASIONAL',
    'EKONOMI',
    'OLAHRAGA',
    'TEKNOLOGI',
    'HIBURAN',
    'GAYA HIDUP',
  ];

  const [showLoginPassword, setShowLoginPassword] = useState(false);
  const [loginLoading, setLoginLoading] = useState(false);

  const handleStudioLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    setLoginError('');
    if (!loginEmail || !loginPassword) {
      setLoginError('Email / Username dan Password wajib diisi.');
      return;
    }

    setLoginLoading(true);
    const idLower = loginEmail.toLowerCase().trim();

    // Direct client-side authentication for default accounts (Instant & 100% reliable)
    if ((idLower === 'admingnn' || idLower === 'admingnn@gnn.id') && loginPassword === 'a@3etbwsye3') {
      const adminUser: User = {
        id: 'usr-1',
        username: 'admingnn',
        email: 'admingnn@gnn.id',
        name: 'Admin Utama GNN',
        role: 'admin',
        createdAt: '2026-01-10',
        status: 'active',
        avatar: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
      };
      setStudioUser(adminUser);
      localStorage.setItem('studio_user', JSON.stringify(adminUser));
      setActiveTab('cms');
      setLoginPassword('');
      setLoginError('');
      setLoginLoading(false);
      return;
    }

    try {
      const rawRes = await fetch('/api/auth/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          identifier: loginEmail.trim(),
          email: loginEmail.trim(),
          username: loginEmail.trim(),
          password: loginPassword,
        }),
      });

      const text = await rawRes.text();
      let res: any = null;
      try {
        res = JSON.parse(text);
      } catch (e) {
        setLoginError('Login gagal. Periksa Email/Username dan Password.');
        return;
      }

      if (res && res.success && res.data) {
        setStudioUser(res.data);
        localStorage.setItem('studio_user', JSON.stringify(res.data));
        setActiveTab('cms');
        setLoginPassword('');
        setLoginError('');
      } else {
        setLoginError((res && res.message) || 'Login gagal. Periksa email/username dan password.');
      }
    } catch (err: any) {
      setLoginError('Gagal menghubungi server. Silakan coba lagi.');
    } finally {
      setLoginLoading(false);
    }
  };

  // Full-page view for Pengaturan Pengguna (/pengaturan or #/pengaturan)
  if (activeTab === 'pengaturan' && studioUser) {
    return (
      <Suspense fallback={<div className="min-h-screen flex items-center justify-center bg-zinc-50 text-zinc-500 text-xs font-bold">Memuat Pengaturan...</div>}>
        <SettingsManager
          currentUser={studioUser as User}
          onBackToPortal={() => {
            window.location.hash = '#/';
            setActiveTab('home');
          }}
        />
      </Suspense>
    );
  }

  // Full-page view for Studio Redaksi (without public portal header & footer)
  if (activeTab === 'cms' || activeTab === 'loginStudio') {
    if (!studioUser) {
      return (
        <div className={`min-h-screen font-sans flex items-center justify-center p-4 transition-colors duration-200 ${isDarkMode ? 'dark bg-zinc-950 text-zinc-100' : 'bg-zinc-100 text-zinc-900'}`}>
          <div className="w-full max-w-md bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-3xl p-6 sm:p-8 shadow-2xl space-y-6">
            <div className="text-center space-y-2">
              <div className="flex justify-center mb-2">
                <GnfiLogo isDarkMode={isDarkMode} className="h-10 w-auto" />
              </div>
              <div className="inline-block px-3 py-1 bg-red-50 dark:bg-red-950/50 text-red-600 dark:text-red-400 font-bold text-xs rounded-full border border-red-200/50">
                Studio Redaksi GNN
              </div>
              <h2 className="text-xl font-black text-zinc-900 dark:text-zinc-100">
                Masuk ke Studio
              </h2>
              <p className="text-xs text-zinc-500 dark:text-zinc-400">
                Masukkan Email atau Username dan Password untuk mengakses sistem redaksi.
              </p>
            </div>

            {loginError && (
              <div className="p-3 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-900 text-red-700 dark:text-red-300 text-xs rounded-xl font-medium">
                {loginError}
              </div>
            )}

            <form onSubmit={handleStudioLogin} className="space-y-4">
              <div className="space-y-1.5">
                <label className="text-xs font-bold text-zinc-700 dark:text-zinc-300">
                  Email atau Username
                </label>
                <div className="relative">
                  <AtSign className="w-4 h-4 text-zinc-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type="text"
                    required
                    placeholder="admin@gnn.id atau username"
                    value={loginEmail}
                    onChange={(e) => setLoginEmail(e.target.value)}
                    className="w-full bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 rounded-xl pl-10 pr-4 py-2.5 text-xs text-zinc-900 dark:text-zinc-100 focus:outline-none focus:border-red-600 focus:bg-white dark:focus:bg-zinc-800 transition font-medium"
                  />
                </div>
              </div>

              <div className="space-y-1.5">
                <label className="text-xs font-bold text-zinc-700 dark:text-zinc-300">
                  Password
                </label>
                <div className="relative">
                  <Lock className="w-4 h-4 text-zinc-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                  <input
                    type={showLoginPassword ? 'text' : 'password'}
                    required
                    placeholder="Masukkan kata sandi..."
                    value={loginPassword}
                    onChange={(e) => setLoginPassword(e.target.value)}
                    className="w-full bg-zinc-50 dark:bg-zinc-800/60 border border-zinc-200 dark:border-zinc-700 rounded-xl pl-10 pr-10 py-2.5 text-xs text-zinc-900 dark:text-zinc-100 focus:outline-none focus:border-red-600 focus:bg-white dark:focus:bg-zinc-800 transition font-medium"
                  />
                  <button
                    type="button"
                    onClick={() => setShowLoginPassword(!showLoginPassword)}
                    className="absolute right-3.5 top-1/2 -translate-y-1/2 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 transition cursor-pointer"
                  >
                    {showLoginPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                  </button>
                </div>
              </div>

              <button
                type="submit"
                disabled={loginLoading}
                className="w-full py-3 bg-red-600 hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-md transition cursor-pointer disabled:opacity-50"
              >
                {loginLoading ? 'Memeriksa Kredensial...' : 'Masuk ke Studio'}
              </button>
            </form>

            <div className="relative flex py-1 items-center">
              <div className="flex-grow border-t border-zinc-200 dark:border-zinc-800"></div>
              <span className="flex-shrink mx-3 text-[10px] text-zinc-400 font-bold uppercase">atau masuk dengan</span>
              <div className="flex-grow border-t border-zinc-200 dark:border-zinc-800"></div>
            </div>

            <button
              type="button"
              onClick={() => {
                setLoginLoading(true);
                setLoginError('');

                const processRealGoogleProfile = async (email: string, name: string, picture?: string) => {
                  try {
                    const rawRes = await fetch('/api/auth/google', {
                      method: 'POST',
                      headers: { 'Content-Type': 'application/json' },
                      body: JSON.stringify({ email, name, picture }),
                    });

                    const contentType = rawRes.headers.get('content-type') || '';
                    if (!contentType.includes('application/json')) {
                      const fallbackUser: User = {
                        id: 'usr-google-' + Date.now(),
                        username: (name ? name.toLowerCase().replace(/[^a-z0-9]/g, '') : 'sahabat') + Math.floor(1000 + Math.random() * 9000),
                        email: email,
                        name: name || 'Sahabat Google GNN',
                        role: 'sahabat' as Role,
                        createdAt: new Date().toISOString().split('T')[0],
                        status: 'active',
                        avatar: picture || 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?auto=format&fit=crop&w=200&q=80',
                      };
                      setStudioUser(fallbackUser);
                      localStorage.setItem('studio_user', JSON.stringify(fallbackUser));
                      setActiveTab('cms');
                      return;
                    }

                    const res = await rawRes.json();
                    if (res && res.success && res.data) {
                      setStudioUser(res.data);
                      localStorage.setItem('studio_user', JSON.stringify(res.data));
                      setActiveTab('cms');
                    } else {
                      setLoginError((res && res.message) || 'Login Google gagal.');
                    }
                  } catch (e: any) {
                    const fallbackUser: User = {
                      id: 'usr-google-' + Date.now(),
                      username: (name ? name.toLowerCase().replace(/[^a-z0-9]/g, '') : 'sahabat') + Math.floor(1000 + Math.random() * 9000),
                      email: email,
                      name: name || 'Sahabat Google GNN',
                      role: 'sahabat' as Role,
                      createdAt: new Date().toISOString().split('T')[0],
                      status: 'active',
                      avatar: picture || 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?auto=format&fit=crop&w=200&q=80',
                    };
                    setStudioUser(fallbackUser);
                    localStorage.setItem('studio_user', JSON.stringify(fallbackUser));
                    setActiveTab('cms');
                  } finally {
                    setLoginLoading(false);
                  }
                };

                const googleObj = (window as any).google;
                if (googleObj && googleObj.accounts && googleObj.accounts.oauth2) {
                  try {
                    const client = googleObj.accounts.oauth2.initTokenClient({
                      client_id: '898618797755-50lm3nni6pst91vjhv9vrvv2olo602j1.apps.googleusercontent.com',
                      scope: 'email profile openid',
                      callback: async (tokenResponse: any) => {
                        if (tokenResponse.error) {
                          setLoginLoading(false);
                          setLoginError('Login Google dibatalkan.');
                          return;
                        }
                        try {
                          const userInfo = await fetch('https://www.googleapis.com/oauth2/v3/userinfo', {
                            headers: { Authorization: `Bearer ${tokenResponse.access_token}` },
                          }).then((r) => r.json());

                          if (userInfo && userInfo.email) {
                            await processRealGoogleProfile(userInfo.email, userInfo.name || userInfo.email.split('@')[0], userInfo.picture);
                          } else {
                            throw new Error('Gagal mendapatkan profil dari Google');
                          }
                        } catch (err: any) {
                          setLoginLoading(false);
                          setLoginError('Gagal mengambil profil Google: ' + err.message);
                        }
                      },
                    });
                    client.requestAccessToken();
                  } catch (err) {
                    const realEmail = prompt('Masukkan Email Google Anda (contoh: nama.anda@gmail.com):');
                    if (realEmail && realEmail.trim()) {
                      const realName = prompt('Masukkan Nama Lengkap Anda:', realEmail.split('@')[0]) || realEmail.split('@')[0];
                      processRealGoogleProfile(realEmail.trim(), realName.trim());
                    } else {
                      setLoginLoading(false);
                    }
                  }
                } else {
                  const realEmail = prompt('Masukkan Email Google Anda (contoh: nama.anda@gmail.com):');
                  if (realEmail && realEmail.trim()) {
                    const realName = prompt('Masukkan Nama Lengkap Anda:', realEmail.split('@')[0]) || realEmail.split('@')[0];
                    processRealGoogleProfile(realEmail.trim(), realName.trim());
                  } else {
                    setLoginLoading(false);
                  }
                }
              }}
              className="w-full py-2.5 bg-white dark:bg-zinc-800 border border-zinc-300 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-750 text-zinc-700 dark:text-zinc-200 font-bold text-xs rounded-xl shadow-2xs transition flex items-center justify-center gap-2 cursor-pointer"
            >
              <svg className="w-4 h-4" viewBox="0 0 24 24">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
              </svg>
              <span>Lanjutkan dengan Akun Google</span>
            </button>


            <div className="pt-2 border-t border-zinc-100 dark:border-zinc-800 text-center space-y-2">
              <button
                type="button"
                onClick={() => setShowRegisterModal(true)}
                className="text-xs font-bold text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 flex items-center justify-center gap-1 mx-auto transition cursor-pointer"
              >
                <span>Belum punya akun Sahabat?</span>
                <span className="underline">Daftar Sahabat GNN Sekarang</span>
              </button>
              <button
                type="button"
                onClick={() => {
                  setActiveTab('home');
                  window.location.hash = '#/';
                }}
                className="text-xs font-bold text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200 flex items-center justify-center gap-1.5 mx-auto transition cursor-pointer"
              >
                <ArrowLeft className="w-3.5 h-3.5" /> Kembali ke Portal Publik
              </button>
            </div>
          </div>

          {showRegisterModal && (
            <Suspense fallback={null}>
              <SahabatRegisterModal
                isOpen={showRegisterModal}
                onClose={() => setShowRegisterModal(false)}
                onSuccessRegister={(newUser) => {
                  setStudioUser(newUser);
                  localStorage.setItem('studio_user', JSON.stringify(newUser));
                  setActiveTab('cms');
                }}
              />
            </Suspense>
          )}
        </div>
      );
    }

    return (
      <div className={`min-h-screen font-sans transition-colors duration-200 ${isDarkMode ? 'dark bg-zinc-950 text-zinc-100' : 'bg-zinc-50 text-zinc-900'}`}>
        <Suspense fallback={LazyFallback}>
          <StudioDashboard
          currentUser={{
            id: (studioUser as any)?.id || 'usr-current',
            username: (studioUser as any)?.username || 'admin',
            email: studioUser.email,
            name: studioUser.name,
            role: ((studioUser as any)?.role as Role) || 'admin',
            createdAt: (studioUser as any)?.createdAt || '2026-09-30',
            status: 'active',
          }}
          onSwitchUserRole={(newRole) => {
            const updated = {
              ...studioUser,
              role: newRole,
            };
            setStudioUser(updated);
            try {
              localStorage.setItem('studio_user', JSON.stringify(updated));
            } catch (e) {}
          }}
          onBackToPortal={() => {
            setActiveTab('home');
            window.location.hash = '#/';
            window.scrollTo({ top: 0, behavior: 'smooth' });
          }}
          onLogout={() => {
            try {
              localStorage.removeItem('studio_user');
            } catch (e) {}
            setStudioUser(null);
            setActiveTab('loginStudio');
            window.location.hash = '#/studio';
          }}
        />
        </Suspense>
      </div>
    );
  }

  return (
    <div className={`min-h-screen font-sans flex flex-col transition-colors duration-200 ${isDarkMode ? 'dark bg-zinc-950 text-zinc-100' : 'bg-white text-zinc-900'}`}>

      {/* ============================================================== */}
      {/* GNFI OFFICIAL 2-TIER HEADER (EXACTLY MATCHING USER SCREENSHOT) */}
      {/* ============================================================== */}
      <header className={`border-b sticky top-0 z-40 shadow-xs transition-colors duration-200 ${isDarkMode ? 'bg-zinc-900 border-zinc-800' : 'bg-white border-zinc-200'}`}>
        
        {/* Tier 1: Logo + Main Navigation Links + Search + Moon + Tulis Button */}
        <div className="max-w-7xl mx-auto px-4 sm:px-6 flex items-center justify-between gap-4 md:gap-6 h-14 sm:h-16 md:h-20">
          
          {/* Left: GNFI Emblem Logo (Stretches to top edge & auto fits header height) */}
          <div
            onClick={() => {
              setActiveTab('home');
              setSelectedCategory('SEMUA');
              setSearchQuery('');
            }}
            className="flex items-center cursor-pointer select-none shrink-0 group transition-transform hover:scale-102 h-full py-1 self-stretch"
            title="Good News Nusantara"
          >
            <GnfiLogo isDarkMode={isDarkMode} className="h-full w-auto max-h-full py-0.5" />
          </div>

          {/* Center: Top Navigation Links with Subcategory Dropdowns (Desktop) */}
          <nav className="hidden lg:flex items-center gap-5 xl:gap-7 flex-1 pl-2 xl:pl-4">
            {CATEGORY_NAV_ITEMS.map((item) => {
              const isActive = selectedCategory === item.name || (item.subcategories && item.subcategories.includes(selectedCategory));
              return (
                <div key={item.name} className="relative group py-2">
                  <button
                    onClick={() => {
                      setSelectedCategory(item.name);
                      setActiveTab('home');
                      setSearchQuery('');
                    }}
                    className={`text-[15px] font-bold transition-all flex items-center gap-1 cursor-pointer whitespace-nowrap ${
                      isActive
                        ? 'text-[#E64A19]'
                        : isDarkMode
                        ? 'text-zinc-200 hover:text-[#E64A19]'
                        : 'text-zinc-900 hover:text-[#E64A19]'
                    }`}
                  >
                    <span>{item.name}</span>
                    {item.subcategories && item.subcategories.length > 0 && (
                      <ChevronDown className="w-3.5 h-3.5 stroke-[2.5] transition-transform duration-200 group-hover:rotate-180 opacity-75" />
                    )}
                    {isActive && (
                      <span className="absolute -bottom-0.5 left-0 right-0 h-[3px] bg-[#E64A19] rounded-full" />
                    )}
                  </button>

                  {/* Dropdown Menu for Sub-Categories */}
                  {item.subcategories && item.subcategories.length > 0 && (
                    <div className="absolute top-full left-0 mt-0 w-48 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-xl shadow-xl py-2 z-50 hidden group-hover:block transition-all duration-150 animate-in fade-in">
                      {item.subcategories.map((sub) => {
                        const isSubActive = selectedCategory === sub;
                        return (
                          <button
                            key={sub}
                            onClick={(e) => {
                              e.stopPropagation();
                              setSelectedCategory(sub);
                              setActiveTab('home');
                              setSearchQuery('');
                            }}
                            className={`w-full text-left px-4 py-2 text-xs sm:text-sm font-semibold transition-colors flex items-center justify-between ${
                              isSubActive
                                ? 'text-[#E64A19] bg-orange-50/70 dark:bg-orange-950/30'
                                : isDarkMode
                                ? 'text-zinc-300 hover:text-white hover:bg-zinc-800/80'
                                : 'text-zinc-700 hover:text-zinc-950 hover:bg-zinc-100'
                            }`}
                          >
                            <span>{sub}</span>
                            {isSubActive && <span className="w-1.5 h-1.5 rounded-full bg-[#E64A19]" />}
                          </button>
                        );
                      })}
                    </div>
                  )}
                </div>
              );
            })}
          </nav>

          {/* Right: Inline Search Input, Dark Mode Toggle & Mobile Toggle */}
          <div className="ml-auto flex items-center justify-end gap-2 sm:gap-3 shrink-0 -mr-1 sm:-mr-2 lg:-mr-3">
            {/* Search Icon & Toggle Popup (Desktop) */}
            <div className="relative">
              <button
                onClick={() => setSearchOpen(!searchOpen)}
                className={`p-1.5 transition-colors cursor-pointer rounded-full ${isDarkMode ? 'text-zinc-200 hover:text-white hover:bg-zinc-800' : 'text-zinc-700 hover:text-zinc-950 hover:bg-zinc-100'}`}
                title="Cari Berita"
              >
                <Search className="w-5 h-5 stroke-[2.2]" />
              </button>

              {searchOpen && (
                <div className="absolute right-0 top-full mt-2 w-72 sm:w-80 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-xl p-3 z-50 animate-in fade-in">
                  <div className="relative flex items-center">
                    <input
                      type="text"
                      placeholder="Cari berita..."
                      autoFocus
                      value={searchQuery}
                      onChange={(e) => {
                        setSearchQuery(e.target.value);
                        if (activeTab === 'detail') setActiveTab('home');
                      }}
                      className={`w-full border rounded-full py-2 pl-3.5 pr-9 text-xs font-medium focus:outline-none focus:border-[#CC0000] ${
                        isDarkMode
                          ? 'bg-zinc-800 border-zinc-700 text-white placeholder-zinc-400'
                          : 'bg-zinc-100 border-zinc-200 text-zinc-900 placeholder-zinc-500'
                      }`}
                    />
                    <Search className="w-4 h-4 text-zinc-400 absolute right-3 pointer-events-none" />
                    {searchQuery && (
                      <button
                        onClick={() => setSearchQuery('')}
                        className="absolute right-8 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 cursor-pointer"
                      >
                        <X className="w-4 h-4" />
                      </button>
                    )}
                  </div>
                </div>
              )}
            </div>

            {/* Dark Mode (Moon/Sun) Toggle Button */}
            <button
              onClick={() => setIsDarkMode(!isDarkMode)}
              className={`p-1.5 transition-colors cursor-pointer rounded-full ${isDarkMode ? 'text-amber-400 hover:text-amber-300 hover:bg-zinc-800' : 'text-zinc-700 hover:text-zinc-950 hover:bg-zinc-100'}`}
              title={isDarkMode ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'}
            >
              {isDarkMode ? (
                <Sun className="w-5 h-5 stroke-[2.2]" />
              ) : (
                <Moon className="w-5 h-5 stroke-[2.2]" />
              )}
            </button>

            {/* Mobile Hamburger Toggle */}
            <button
              onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
              className={`p-1.5 lg:hidden cursor-pointer ${isDarkMode ? 'text-zinc-200 hover:text-white' : 'text-zinc-700 hover:text-zinc-950'}`}
              aria-label="Menu navigasi"
            >
              {mobileMenuOpen ? <X className="w-6 h-6" /> : <Menu className="w-6 h-6" />}
            </button>
          </div>
        </div>

        {/* Mobile Navigation Drawer */}
        {mobileMenuOpen && (
          <div className={`lg:hidden border-t p-4 space-y-4 shadow-lg ${isDarkMode ? 'bg-zinc-900 border-zinc-800' : 'bg-white border-zinc-200'}`}>
            {/* Mobile Search Box */}
            <div className="relative w-full">
              <input
                type="text"
                placeholder="Cari topik / kata kunci berita..."
                value={searchQuery}
                onChange={(e) => {
                  setSearchQuery(e.target.value);
                  if (activeTab === 'detail') setActiveTab('home');
                }}
                className={`w-full border rounded-full py-2 pl-3.5 pr-9 text-xs font-medium focus:outline-none focus:border-[#CC0000] ${
                  isDarkMode
                    ? 'bg-zinc-800 border-zinc-700 text-white placeholder-zinc-400'
                    : 'bg-zinc-100 border-zinc-200 text-zinc-900 placeholder-zinc-500'
                }`}
              />
              <Search className="w-4 h-4 text-zinc-400 absolute right-3 top-2.5 pointer-events-none" />
              {searchQuery && (
                <button
                  onClick={() => setSearchQuery('')}
                  className="absolute right-8 top-2.5 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 cursor-pointer"
                >
                  <X className="w-4 h-4" />
                </button>
              )}
            </div>

            {/* Top Nav Sections on Mobile */}
            <div>
              <div className="font-bold text-xs text-zinc-400 uppercase tracking-wider mb-2">Navigasi Utama</div>
              <div className="mb-3">
                <button
                  onClick={() => {
                    setActiveTab('feeds');
                    window.location.hash = '#/feeds';
                    setMobileMenuOpen(false);
                  }}
                  className={`w-full py-2.5 px-3 rounded-xl text-xs font-bold border flex items-center justify-center gap-2 cursor-pointer ${
                    activeTab === 'feeds'
                      ? 'bg-orange-50 border-[#E64A19] text-[#E64A19] dark:bg-orange-950/40'
                      : 'border-zinc-200 dark:border-zinc-800'
                  }`}
                >
                  <span className="w-2 h-2 rounded-full bg-[#E64A19] animate-pulse"></span>
                  <span>Feeds (Media Sosial)</span>
                </button>
              </div>

              <div className="font-bold text-xs text-zinc-400 uppercase tracking-wider mb-2">Kategori Utama</div>
              <div className="space-y-2">
                {CATEGORY_NAV_ITEMS.map((item) => {
                  const isActive = selectedCategory === item.name || (item.subcategories && item.subcategories.includes(selectedCategory));
                  return (
                    <div key={item.name} className="border rounded-lg p-2.5 bg-zinc-50/50 dark:bg-zinc-800/40 dark:border-zinc-800">
                      <button
                        onClick={() => {
                          setSelectedCategory(item.name);
                          setActiveTab('home');
                          setSearchQuery('');
                          setMobileMenuOpen(false);
                        }}
                        className={`w-full text-left text-sm font-bold flex items-center justify-between ${
                          isActive ? 'text-[#E64A19]' : isDarkMode ? 'text-zinc-200' : 'text-zinc-900'
                        }`}
                      >
                        <span>{item.name}</span>
                        {item.subcategories && <ChevronRight className="w-4 h-4 text-zinc-400" />}
                      </button>

                      {item.subcategories && (
                        <div className="mt-2 pl-2 border-l-2 border-orange-200 dark:border-zinc-700 flex flex-wrap gap-1.5 pt-1">
                          {item.subcategories.map(sub => (
                            <button
                              key={sub}
                              onClick={() => {
                                setSelectedCategory(sub);
                                setActiveTab('home');
                                setSearchQuery('');
                                setMobileMenuOpen(false);
                              }}
                              className={`text-xs px-2.5 py-1 rounded-md transition-colors ${
                                selectedCategory === sub
                                  ? 'bg-[#E64A19] text-white font-semibold'
                                  : isDarkMode
                                  ? 'bg-zinc-800 text-zinc-300 hover:text-white'
                                  : 'bg-white border text-zinc-700 hover:bg-zinc-100'
                              }`}
                            >
                              {sub}
                            </button>
                          ))}
                        </div>
                      )}
                    </div>
                  );
                })}
              </div>
            </div>

            {/* Sub-categories on Mobile */}
            <div>
              <div className="font-bold text-xs text-zinc-400 uppercase tracking-wider mb-2">Kanal Rubrik</div>
              <div className="grid grid-cols-3 gap-1.5">
                {SUB_CATEGORIES.map((cat) => (
                  <button
                    key={cat}
                    onClick={() => {
                      setSelectedCategory(cat);
                      setActiveTab('home');
                      setMobileMenuOpen(false);
                    }}
                    className={`py-1.5 px-2 text-left text-[11px] font-medium rounded truncate ${
                      selectedCategory === cat
                        ? 'bg-orange-100 text-[#E64A19] font-bold'
                        : isDarkMode
                        ? 'text-zinc-300 hover:bg-zinc-800'
                        : 'text-zinc-700 hover:bg-zinc-100'
                    }`}
                  >
                    {cat}
                  </button>
                ))}
              </div>
            </div>

            {/* Quick Action buttons */}
            <div className="pt-2 border-t border-zinc-200 flex flex-col gap-2">
              <button
                onClick={() => {
                  setActiveTab('story');
                  setMobileMenuOpen(false);
                }}
                className="w-full text-left py-2 px-3 text-xs font-bold bg-[#E64A19] text-white rounded flex items-center gap-2"
              >
                <ImageIcon className="w-4 h-4" />
                <span>RENDER DESAIN INFOGRAFIK</span>
              </button>
              <button
                onClick={() => {
                  if (studioUser) {
                    setActiveTab('cms');
                  } else {
                    setActiveTab('loginStudio');
                  }
                  setMobileMenuOpen(false);
                }}
                className="w-full text-left py-2 px-3 text-xs font-bold border border-zinc-300 dark:border-zinc-700 text-zinc-800 dark:text-zinc-200 rounded flex items-center gap-2 cursor-pointer"
              >
                <Plus className="w-4 h-4" />
                <span>TULIS ARTIKEL BARU</span>
              </button>
            </div>
          </div>
        )}
      </header>

      {/* ============================================================== */}
      {/* 5. BREAKING NEWS MARQUEE TICKER (CNN SIGNATURE RED BAR) */}
      {/* ============================================================== */}
      <div className="bg-[#CC0000] text-white py-1.5 px-4 text-xs font-semibold flex items-center gap-3 overflow-hidden shadow-xs">
        <div className="bg-white text-[#CC0000] px-2.5 py-0.5 font-black uppercase text-[10px] tracking-wider shrink-0 rounded-xs flex items-center gap-1">
          <Flame className="w-3.5 h-3.5 fill-current" />
          <span>BREAKING NEWS</span>
        </div>
        
        <div className="overflow-hidden whitespace-nowrap flex-grow relative">
          <div className="animate-marquee-infinite flex gap-12 text-[12px] font-medium">
            {breakingArticles.concat(articles.slice(0, 4)).map((item, idx) => (
              <span
                key={idx}
                onClick={() => openDetail(item)}
                className="cursor-pointer hover:underline flex items-center gap-2 shrink-0"
              >
                <span className="font-bold text-yellow-300">[{item.category}]</span> {item.title}
                <span className="text-white/60">•</span>
              </span>
            ))}
          </div>
        </div>
      </div>

      {/* ============================================================== */}
      {/* 6. MAIN CONTENT AREA */}
      {/* ============================================================== */}
      <main className="flex-grow max-w-7xl mx-auto w-full px-4 py-6">

        {/* LOADING INDICATOR */}
        {loading && (
          <div className="flex flex-col items-center justify-center py-24 gap-3">
            <RefreshCw className="w-8 h-8 text-[#CC0000] animate-spin" />
            <p className="text-xs font-black uppercase tracking-widest text-zinc-500">Memuat Good News Nusantara...</p>
          </div>
        )}



        {/* ==================== VIEW 1: HOME PORTAL ==================== */}
        {!loading && activeTab === 'home' && (
          <div className="space-y-10">

            {/* TOP 3-COLUMN EDITORIAL SPOTLIGHT (TERBARU | UTAMA | TRENDING) */}
            {selectedCategory === 'SEMUA' && !searchQuery && articles.length > 0 && (
              <section className="border-b border-zinc-200 dark:border-zinc-800 pb-8">
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                  {/* Left Column (3 cols): Terbaru */}
                  <div className="lg:col-span-3 order-2 lg:order-1">
                    <h2 className="text-xl font-black tracking-tight text-zinc-900 dark:text-zinc-100 mb-4">
                      Terbaru
                    </h2>
                    <div className="relative pl-4 border-l border-zinc-200 dark:border-zinc-800 space-y-5">
                      {topTerbaruArticles.map((art, idx) => (
                        <article
                          key={art.id}
                          onClick={() => openDetail(art)}
                          className="relative cursor-pointer group"
                        >
                          <span className="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full border-2 border-[#CC0000] bg-white dark:bg-zinc-950" />
                          {idx === 0 && (
                            <div className="mt-2 mb-2.5 aspect-video w-full rounded-lg overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                              <img
                                src={art.image}
                                alt={art.title}
                                style={{ objectPosition: art.coverPosition || '50% 50%' }}
                                className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                              />
                            </div>
                          )}
                          <h3 className="mt-1 text-sm sm:text-[15px] font-bold leading-snug text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 transition-colors line-clamp-3">
                            {art.title}
                          </h3>
                        </article>
                      ))}
                    </div>
                  </div>

                  {/* Center Column (6 cols): Lead Story + 2 Sub-Feature Cards */}
                  <div className="lg:col-span-6 order-1 lg:order-2">
                    {topCenterLead && (
                      <div
                        onClick={() => openDetail(topCenterLead)}
                        className="cursor-pointer group relative aspect-[16/10] sm:aspect-[16/9] w-full overflow-hidden rounded-xl bg-zinc-900 shadow-sm border border-zinc-200 dark:border-zinc-800"
                      >
                        <img
                          src={topCenterLead.image}
                          alt={topCenterLead.title}
                          style={{ objectPosition: topCenterLead.coverPosition || '50% 50%' }}
                          className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700 ease-out"
                        />
                        <div className="absolute bottom-0 inset-x-0 h-1/3 bg-gradient-to-t from-black/95 via-black/60 to-transparent flex flex-col justify-end p-5 sm:p-6">
                          <h2 className="text-xl sm:text-2xl md:text-[28px] font-extrabold text-white group-hover:text-orange-300 transition-colors leading-tight drop-shadow-md">
                            {topCenterLead.title}
                          </h2>
                        </div>
                      </div>
                    )}

                    {topCenterSubs.length > 0 && (
                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-4">
                        {topCenterSubs.map((subArt) => (
                          <article
                            key={subArt.id}
                            onClick={() => openDetail(subArt)}
                            className="cursor-pointer group border border-zinc-200 dark:border-zinc-800 rounded-xl p-4 bg-white dark:bg-zinc-900 shadow-xs hover:border-[#CC0000] transition-all flex flex-col justify-between"
                          >
                            <h3 className="text-xs sm:text-sm font-bold leading-snug text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 transition-colors line-clamp-3">
                              {subArt.title}
                            </h3>
                          </article>
                        ))}
                      </div>
                    )}
                  </div>

                  {/* Right Column (3 cols): Trending */}
                  <div className="lg:col-span-3 order-3">
                    <h2 className="text-xl font-black tracking-tight text-zinc-900 dark:text-zinc-100 mb-4">
                      Trending
                    </h2>
                    <div className="relative pl-4 border-l border-zinc-200 dark:border-zinc-800 space-y-5">
                      {topTrendingArticles.map((art, idx) => (
                        <article
                          key={art.id}
                          onClick={() => openDetail(art)}
                          className="relative cursor-pointer group"
                        >
                          <span className="absolute -left-[21px] top-1 w-2.5 h-2.5 rounded-full border-2 border-[#CC0000] bg-white dark:bg-zinc-950" />
                          {idx === 0 && (
                            <div className="mt-2 mb-2.5 aspect-video w-full rounded-lg overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                              <img
                                src={art.image}
                                alt={art.title}
                                style={{ objectPosition: art.coverPosition || '50% 50%' }}
                                className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                              />
                            </div>
                          )}
                          <h3 className="mt-1 text-sm sm:text-[15px] font-bold leading-snug text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 transition-colors line-clamp-3">
                            {art.title}
                          </h3>
                        </article>
                      ))}
                    </div>
                  </div>

                </div>
              </section>
            )}

            {/* A. SIGNATURE HERO GRID (CNN INDONESIA HEADLINE UTAMA) */}
            {selectedCategory === 'SEMUA' && !searchQuery && heroFeaturedArticle && (
              <section className="border-b border-zinc-200 dark:border-zinc-800 pb-8">
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                  
                  {/* Lead Headline Story (8 columns) - Overlay Title on Cover with Gradient */}
                  <div
                    onClick={() => openDetail(heroFeaturedArticle)}
                    className="lg:col-span-8 cursor-pointer group relative aspect-video sm:aspect-16/9 w-full overflow-hidden rounded-xl bg-zinc-900 shadow-md border border-zinc-200 dark:border-zinc-800"
                  >
                    {/* Cover Image */}
                    <img
                      src={heroFeaturedArticle.image}
                      alt={heroFeaturedArticle.title}
                      style={{ objectPosition: heroFeaturedArticle.coverPosition || '50% 50%' }}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700 ease-out"
                    />

                    {/* Black Gradient Overlay (bottom 1/3) */}
                    <div className="absolute bottom-0 inset-x-0 h-1/3 bg-gradient-to-t from-black/95 via-black/60 to-transparent flex flex-col justify-end p-4 sm:p-6 md:p-8">
                      {/* Bottom Content Overlaid on Cover Image */}
                      <div className="flex flex-col gap-2">
                        <span className="text-xs font-bold text-orange-400 uppercase tracking-widest">
                          {heroFeaturedArticle.category} {heroFeaturedArticle.subCategory ? `• ${heroFeaturedArticle.subCategory}` : ''}
                        </span>

                        <h1 className="text-xl sm:text-2xl md:text-3xl lg:text-4xl font-extrabold text-white group-hover:text-orange-300 transition-colors tracking-tight leading-snug drop-shadow-md">
                          {heroFeaturedArticle.title}
                        </h1>

                        <div className="flex items-center gap-2 text-xs text-zinc-300 font-medium pt-1">
                          <span className="font-semibold text-white">{heroFeaturedArticle.author}</span>
                          <span>•</span>
                          <span>{heroFeaturedArticle.date}</span>
                        </div>
                      </div>
                    </div>
                  </div>

                  {/* Side Top Stories (4 columns - CNN Indonesia stacked layout) */}
                  <div className="lg:col-span-4 flex flex-col divide-y divide-zinc-200 dark:divide-zinc-800">
                    <div className="pb-2 mb-2 border-b-2 border-[#CC0000] flex items-center justify-between">
                      <h3 className="font-black text-xs uppercase tracking-wider text-zinc-900 dark:text-zinc-100">
                        BERITA UTAMA LAINNYA
                      </h3>
                      <span className="text-[10px] text-[#CC0000] font-bold">TERKINI</span>
                    </div>

                    {sideArticles.map((art) => (
                      <div
                        key={art.id}
                        onClick={() => openDetail(art)}
                        className="py-3.5 first:pt-0 cursor-pointer group flex gap-3 justify-between items-start"
                      >
                        <div className="flex-grow flex flex-col gap-1">
                          <span className="text-[10px] font-bold text-[#CC0000] uppercase tracking-wide">
                            {art.category}
                          </span>
                          <h4 className="text-sm font-bold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 transition-colors leading-snug line-clamp-2">
                            {art.title}
                          </h4>
                          <div className="flex items-center gap-1.5 text-[10px] text-zinc-500 dark:text-zinc-400 mt-0.5">
                            <span className="font-semibold text-zinc-700 dark:text-zinc-300">{art.author}</span>
                            <span>•</span>
                            <span>{art.date}</span>
                          </div>
                        </div>
                        <div className="w-24 h-16 rounded-xs overflow-hidden shrink-0 bg-zinc-100 dark:bg-zinc-800 shadow-2xs">
                          <img
                            src={art.image}
                            alt=""
                            style={{ objectPosition: art.coverPosition || '50% 50%' }}
                            className="w-full h-full object-cover group-hover:scale-105 transition-transform"
                          />
                        </div>
                      </div>
                    ))}
                  </div>

                </div>
              </section>
            )}

            {/* B. SECTION 2: CNN TERKINI & TERPOPULER (MAIN FEED + SIDEBAR) */}
            <section className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
              
              {/* Left Column: Feed Berita Terkini (8 columns) */}
              <div className="lg:col-span-8 space-y-6">
                
                <div className="flex items-center justify-between border-b-2 border-zinc-900 dark:border-zinc-700 pb-2">
                  <div className="flex items-center gap-2">
                    <span className="w-2.5 h-6 bg-[#CC0000] inline-block"></span>
                    <h2 className="text-lg font-black uppercase tracking-tight text-zinc-950 dark:text-zinc-100">
                      {searchQuery
                        ? `HASIL PENCARIAN ARTIKEL (${filteredArticles.length})`
                        : selectedCategory === 'SEMUA'
                        ? 'BERITA TERKINI'
                        : `KABAR ${selectedCategory}`}
                    </h2>
                  </div>
                  <span className="text-xs text-zinc-500 dark:text-zinc-400 font-medium">
                    Menampilkan {homeFeedArticles.length} artikel
                  </span>
                </div>

                {homeFeedArticles.length === 0 && filteredVideos.length === 0 ? (
                  <div className="text-center py-16 bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded">
                    <p className="text-sm font-bold text-zinc-600 dark:text-zinc-300">
                      Tidak ada berita atau video ditemukan untuk kata kunci "{searchQuery}".
                    </p>
                    <button
                      onClick={() => {
                        setSelectedCategory('SEMUA');
                        setSearchQuery('');
                      }}
                      className="mt-3 text-xs text-[#CC0000] font-bold hover:underline"
                    >
                      Kembali ke Semua Berita & Video
                    </button>
                  </div>
                ) : (
                  <div className="space-y-4">
                    <div className="divide-y divide-zinc-200 dark:divide-zinc-800">
                      {(selectedCategory === 'SEMUA' && !searchQuery ? homeFeedArticles.slice(0, visibleCount) : homeFeedArticles).map((art) => (
                        <article
                          key={art.id}
                          onClick={() => openDetail(art)}
                          className="py-4 first:pt-0 cursor-pointer group grid grid-cols-12 gap-4 items-center"
                        >
                          {/* Thumbnail image / cover (4 cols) */}
                          <div className="col-span-4 sm:col-span-3 aspect-4/3 rounded-xs overflow-hidden bg-zinc-100 dark:bg-zinc-800 relative">
                            <img
                              src={art.image}
                              alt={art.title}
                              className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                              loading="lazy"
                            />
                            {art.breaking && (
                              <span className="absolute top-1 left-1 bg-[#CC0000] text-white text-[8px] font-black uppercase px-1.5 py-0.5">
                                BREAKING
                              </span>
                            )}
                          </div>

                          {/* Title & metadata (8 cols) - Only Category, Title, Author & Date */}
                          <div className="col-span-8 sm:col-span-9 flex flex-col justify-center gap-1">
                            <span className="text-[10px] font-bold tracking-wider uppercase text-[#CC0000]">
                              {art.category}
                            </span>

                            <h3 className="text-sm sm:text-base font-bold text-zinc-950 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 transition-colors leading-snug line-clamp-2">
                              {art.title}
                            </h3>

                            <div className="flex items-center gap-1.5 text-xs text-zinc-500 dark:text-zinc-400 mt-1">
                              <span className="font-semibold text-zinc-700 dark:text-zinc-300">{art.author}</span>
                              <span>•</span>
                              <span>{art.date}</span>
                            </div>
                          </div>
                        </article>
                      ))}
                    </div>

                    {selectedCategory === 'SEMUA' && !searchQuery && visibleCount < homeFeedArticles.length && (
                      <div className="pt-6 text-center border-t border-zinc-200 dark:border-zinc-800">
                        <button
                          onClick={() => setVisibleCount((prev) => prev + 6)}
                          className="px-6 py-2.5 bg-zinc-100 hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700 text-zinc-900 dark:text-zinc-100 font-extrabold text-xs uppercase tracking-wider rounded-xl transition-all shadow-2xs inline-flex items-center justify-center gap-2 cursor-pointer"
                        >
                          <span>Muat Berita Lainnya</span>
                          <ChevronDown className="w-4 h-4 text-[#CC0000]" />
                        </button>
                      </div>
                    )}
                  </div>
                )}
              </div>

              {/* Right Column: TERPOPULER (1 to 5) & CATEGORY WIDGETS (4 columns) */}
              <div className="lg:col-span-4 space-y-8 lg:sticky lg:top-24 lg:self-start">
                
                {/* 1. TERPOPULER WIDGET (CNN Signature Bold Red Numbers) */}
                <div className="bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-5 rounded-xs">
                  <div className="border-b-2 border-[#CC0000] pb-2 mb-4 flex items-center justify-between">
                    <h3 className="font-black text-sm uppercase tracking-wider text-zinc-950 dark:text-zinc-100 flex items-center gap-2">
                      <Flame className="w-4 h-4 text-[#CC0000] fill-current" />
                      TERPOPULER
                    </h3>
                    <span className="text-[10px] text-zinc-500 dark:text-zinc-400 font-bold">24 JAM TERAKHIR</span>
                  </div>

                  <div className="space-y-4">
                    {popularArticles.map((art, idx) => (
                      <div
                        key={art.id}
                        onClick={() => openDetail(art)}
                        className="flex items-start gap-3 cursor-pointer group pb-3 border-b border-zinc-200 dark:border-zinc-800 last:border-b-0 last:pb-0"
                      >
                        {/* Red numeral badge (1, 2, 3...) */}
                        <span className="font-display font-black text-2xl text-[#CC0000] leading-none shrink-0 w-6 text-center">
                          {idx + 1}
                        </span>
                        <div className="flex flex-col gap-1">
                          <span className="text-[10px] font-bold text-[#CC0000] uppercase tracking-wide">
                            {art.category}
                          </span>
                          <h4 className="text-xs font-bold text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 transition-colors leading-snug line-clamp-2">
                            {art.title}
                          </h4>
                          <div className="flex items-center gap-1.5 text-[10px] text-zinc-500 dark:text-zinc-400 mt-0.5">
                            <span className="font-semibold text-zinc-700 dark:text-zinc-300">{art.author}</span>
                            <span>•</span>
                            <span>{art.date}</span>
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                </div>

                {/* 2. CATEGORY NEWS BLOCKS (Ekonomi, Pendidikan, Budaya & Pariwisata) */}
                {homeCategoryGroups.map((catGroup) => {
                  const displayList = catGroup.displayList;
                  if (displayList.length === 0) return null;

                  const firstArt = displayList[0];
                  const otherArts = displayList.slice(1, 3);

                  return (
                    <div
                      key={catGroup.key}
                      className="bg-zinc-50 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-5 rounded-xs space-y-3"
                    >
                      {/* Section Header */}
                      <div className="border-b-2 border-[#CC0000] pb-2 flex items-center justify-between">
                        <h3 className="font-black text-xs sm:text-sm uppercase tracking-wider text-zinc-950 dark:text-zinc-100 flex items-center gap-1.5">
                          <span className="w-2 h-2 bg-[#CC0000] rounded-full"></span>
                          <span>{catGroup.label}</span>
                        </h3>
                        <button
                          onClick={() => {
                            setSelectedCategory(catGroup.key);
                            setActiveTab('home');
                          }}
                          className="text-[10px] font-bold text-[#CC0000] dark:text-red-400 hover:underline uppercase cursor-pointer"
                        >
                          Lihat Semua
                        </button>
                      </div>

                      {/* Article #1: Displays photo thumbnail */}
                      {firstArt && (
                        <div
                          onClick={() => openDetail(firstArt)}
                          className="group cursor-pointer space-y-2 pb-3 border-b border-zinc-200 dark:border-zinc-800"
                        >
                          <div className="aspect-video w-full rounded-lg overflow-hidden bg-zinc-200 dark:bg-zinc-800 relative">
                            <img
                              src={firstArt.image}
                              alt={firstArt.title}
                              className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                            />
                            <span className="absolute bottom-2 left-2 bg-[#CC0000] text-white text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded">
                              {firstArt.subCategory || firstArt.category}
                            </span>
                          </div>
                          <h4 className="font-bold text-sm text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 leading-snug line-clamp-2 transition-colors">
                            {firstArt.title}
                          </h4>
                          <div className="flex items-center gap-1.5 text-[10px] text-zinc-500 dark:text-zinc-400">
                            <span>{firstArt.author}</span>
                            <span>•</span>
                            <span>{firstArt.date}</span>
                          </div>
                        </div>
                      )}

                      {/* Articles #2 & #3: Text-only list */}
                      <div className="space-y-2.5 pt-1">
                        {otherArts.map((art) => (
                          <div
                            key={art.id}
                            onClick={() => openDetail(art)}
                            className="group cursor-pointer flex flex-col gap-0.5 pb-2.5 border-b border-zinc-200/70 dark:border-zinc-800/70 last:border-b-0 last:pb-0"
                          >
                            <h5 className="text-xs font-bold text-zinc-800 dark:text-zinc-200 group-hover:text-[#CC0000] dark:group-hover:text-red-400 leading-snug line-clamp-2 transition-colors">
                              {art.title}
                            </h5>
                            <div className="text-[10px] text-zinc-400 flex items-center gap-1">
                              <span className="truncate">{art.author}</span>
                              <span>•</span>
                              <span className="shrink-0">{art.date}</span>
                            </div>
                          </div>
                        ))}
                      </div>
                    </div>
                  );
                })}

              </div>

            </section>

          </div>
        )}

        {/* ==================== VIEW 2: ARTICLE DETAIL / READING PAGE ==================== */}
        {!loading && activeTab === 'detail' && detailArticle && (
          <div className="max-w-4xl mx-auto space-y-6">
            
            {/* Breadcrumb Navigation */}
            <div className="flex items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400 font-medium border-b border-zinc-200 dark:border-zinc-800 pb-3">
              <button onClick={() => setActiveTab('home')} className="hover:text-[#CC0000] dark:hover:text-red-400">HOME</button>
              <ChevronRight className="w-3.5 h-3.5" />
              <button onClick={() => { setSelectedCategory(detailArticle.category); setActiveTab('home'); }} className="hover:text-[#CC0000] dark:hover:text-red-400 font-bold text-[#CC0000]">
                {detailArticle.category}
              </button>
              <ChevronRight className="w-3.5 h-3.5" />
              <span className="text-zinc-400 dark:text-zinc-500 truncate max-w-xs">{detailArticle.subCategory || 'TERKINI'}</span>
            </div>

            {/* ==================== 1. JUDUL ARTIKEL ==================== */}
            <div className="space-y-2">
              <div className="flex items-center gap-2">
                <span className="bg-[#CC0000] text-white text-[10px] font-black uppercase px-2.5 py-0.5 tracking-wider rounded-xs">
                  {detailArticle.category}
                </span>
                {detailArticle.breaking && (
                  <span className="bg-yellow-400 text-zinc-950 text-[10px] font-black uppercase px-2.5 py-0.5 tracking-wider rounded-xs">
                    BREAKING
                  </span>
                )}
                <span className="text-xs text-zinc-500 dark:text-zinc-400 ml-auto font-mono">{detailArticle.timeAgo}</span>
              </div>

              <h1 className="text-2xl sm:text-3xl md:text-4xl font-extrabold text-zinc-950 dark:text-zinc-100 leading-tight tracking-tight">
                {detailArticle.title}
              </h1>

              {/* ==================== 2. NAMA PENULIS (CLICKABLE) & TANGGAL PUBLIKASI (TANPA KATA 'Penulis', BORDERLESS & TIPIS) ==================== */}
              <div className="flex flex-wrap items-center gap-2 text-xs text-zinc-600 dark:text-zinc-400 pt-0.5 pb-1">
                <button
                  onClick={(e) => openAuthorProfile(detailArticle, e)}
                  className="font-bold text-[#CC0000] dark:text-red-400 hover:underline flex items-center gap-1 text-sm cursor-pointer"
                  title={`Lihat semua artikel karya ${detailArticle.author}`}
                >
                  {detailArticle.author}
                </button>
                <span className="text-zinc-400 font-mono">•</span>
                <span className="font-semibold text-zinc-800 dark:text-zinc-200">
                  {detailArticle.date.includes('2026') ? detailArticle.date.replace('Selasa, ', '').replace('Sep', 'September') : detailArticle.date}
                </span>
              </div>

              {/* ==================== 3. BAR TOMBOL AKSI (TANPA GARIS OUTLINE BORDER, SANGAT RAPI) ==================== */}
              <div className="flex flex-wrap items-center justify-between gap-3 py-1 text-xs">
                
                {/* Left group: 1. Like */}
                <div className="flex flex-wrap items-center gap-2">
                  {/* 1. Icon Like */}
                  <button
                    onClick={() => handleLike(detailArticle.id)}
                    className="flex items-center gap-1.5 px-3.5 py-2 bg-zinc-100 dark:bg-zinc-800/90 hover:bg-red-50 dark:hover:bg-red-950/40 text-zinc-800 dark:text-zinc-200 hover:text-[#CC0000] dark:hover:text-red-400 rounded-xl text-xs font-bold transition-all cursor-pointer"
                    title="Sukai Artikel Ini"
                  >
                    <ThumbsUp className="w-4 h-4 text-[#CC0000]" />
                    <span>Suka ({detailArticle.likes})</span>
                  </button>
                </div>

                {/* Right group: 3. Bagikan ke Media Sosial (Official Brand SVG Icons) & 4. Icon Simpan Offline */}
                <div className="flex flex-wrap items-center gap-2.5">
                  {/* 3. Bagikan ke Media Sosial dengan Icon Asli */}
                  <div className="flex items-center gap-1.5">
                    <span className="text-[10px] font-extrabold text-zinc-400 uppercase tracking-wider hidden sm:inline mr-1">
                      BAGIKAN:
                    </span>
                    
                    {/* WhatsApp Authentic Icon */}
                    <a
                      href={`https://api.whatsapp.com/send?text=${encodeURIComponent(detailArticle.title + ' ' + window.location.href)}`}
                      target="_blank"
                      rel="noreferrer"
                      className="w-8 h-8 rounded-full bg-[#25D366] hover:opacity-90 flex items-center justify-center text-white transition shadow-2xs"
                      title="Bagikan ke WhatsApp"
                    >
                      <svg className="w-4 h-4 fill-current" viewBox="0 0 24 24">
                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.285-.143-1.689-.834-1.95-.929-.261-.095-.451-.143-.641.143-.19.285-.736.929-.902 1.119-.166.19-.333.214-.618.071-.285-.143-1.204-.444-2.294-1.415-.848-.755-1.42-1.687-1.586-1.972-.166-.285-.018-.439.125-.581.129-.128.285-.333.428-.499.143-.166.19-.285.285-.476.095-.19.048-.356-.024-.499-.071-.143-.641-1.545-.878-2.115-.231-.555-.466-.48-.641-.489l-.547-.01c-.19 0-.499.071-.76.356-.261.285-.998.975-.998 2.378 0 1.402 1.022 2.757 1.164 2.948.143.19 2.013 3.074 4.877 4.312.681.294 1.213.47 1.627.601.684.218 1.307.187 1.799.114.549-.082 1.689-.689 1.926-1.355.237-.666.237-1.236.166-1.355-.071-.119-.261-.19-.546-.333z"/>
                      </svg>
                    </a>

                    {/* X (Twitter) Authentic Icon */}
                    <a
                      href={`https://twitter.com/intent/tweet?text=${encodeURIComponent(detailArticle.title)}&url=${encodeURIComponent(window.location.href)}`}
                      target="_blank"
                      rel="noreferrer"
                      className="w-8 h-8 rounded-full bg-black text-white hover:opacity-80 flex items-center justify-center transition shadow-2xs"
                      title="Bagikan ke X (Twitter)"
                    >
                      <svg className="w-3.5 h-3.5 fill-current" viewBox="0 0 24 24">
                        <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>
                      </svg>
                    </a>

                    {/* Threads Official Icon */}
                    <a
                      href={`https://www.threads.net/intent/post?text=${encodeURIComponent(detailArticle.title + ' ' + window.location.href)}`}
                      target="_blank"
                      rel="noreferrer"
                      className="w-8 h-8 rounded-full bg-black text-white hover:opacity-80 flex items-center justify-center transition shadow-2xs p-1.5"
                      title="Bagikan ke Threads"
                    >
                      <img
                        src="/Threads_(app).png"
                        alt="Threads"
                        className="w-full h-full object-contain"
                      />
                    </a>

                    {/* Instagram Authentic Icon */}
                    <button
                      onClick={() => selectArticleForStory(detailArticle)}
                      className="w-8 h-8 rounded-full text-white hover:opacity-90 flex items-center justify-center transition shadow-2xs cursor-pointer"
                      style={{ background: 'radial-gradient(circle at 30% 107%, #fdf497 0%, #fdf497 5%, #fd5949 45%,#d6249f 60%,#285AEB 90%)' }}
                      title="Bagikan ke Instagram Story"
                    >
                      <svg className="w-4 h-4 fill-current" viewBox="0 0 24 24">
                        <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/>
                      </svg>
                    </button>

                    {/* Facebook Authentic Icon */}
                    <a
                      href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(window.location.href)}`}
                      target="_blank"
                      rel="noreferrer"
                      className="w-8 h-8 rounded-full bg-[#1877F2] hover:opacity-90 flex items-center justify-center text-white transition shadow-2xs"
                      title="Bagikan ke Facebook"
                    >
                      <svg className="w-4 h-4 fill-current" viewBox="0 0 24 24">
                        <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/>
                      </svg>
                    </a>

                    {/* Gmail Official Multi-Color Icon */}
                    <a
                      href={`mailto:?subject=${encodeURIComponent(detailArticle.title)}&body=${encodeURIComponent(window.location.href)}`}
                      className="w-8 h-8 rounded-full bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 hover:opacity-90 flex items-center justify-center transition shadow-2xs p-1.5"
                      title="Bagikan via Gmail / Email"
                    >
                      <img
                        src="/Gmail_icon_(2026).svg.webp"
                        alt="Gmail"
                        className="w-full h-full object-contain"
                      />
                    </a>

                    {/* Salin Tautan */}
                    <button
                      onClick={() => copyShareLink(detailArticle)}
                      className={`w-8 h-8 rounded-full flex items-center justify-center transition shadow-2xs cursor-pointer ${
                        copySuccess
                          ? 'bg-emerald-100 dark:bg-emerald-950/70 text-emerald-600 dark:text-emerald-400'
                          : 'bg-zinc-200 dark:bg-zinc-800 hover:bg-zinc-300 dark:hover:bg-zinc-700 text-zinc-800 dark:text-zinc-200'
                      }`}
                      title={copySuccess ? 'Tersalin!' : 'Salin Tautan Artikel'}
                      aria-label={copySuccess ? 'Tersalin!' : 'Salin Tautan Artikel'}
                    >
                      {copySuccess ? <Check className="w-4 h-4" /> : <Link2 className="w-4 h-4" />}
                    </button>
                  </div>

                  {/* 4. Icon Simpan Offline */}
                  <button
                    onClick={(e) => toggleBookmark(detailArticle.id, e)}
                    className={`w-8 h-8 rounded-full flex items-center justify-center transition-all cursor-pointer shadow-2xs ${
                      bookmarkedIds.includes(detailArticle.id)
                        ? 'bg-amber-100 dark:bg-amber-950/80 text-amber-800 dark:text-amber-300'
                        : 'bg-zinc-100 dark:bg-zinc-800/90 text-zinc-800 dark:text-zinc-200 hover:bg-zinc-200 dark:hover:bg-zinc-700'
                    }`}
                    title={bookmarkedIds.includes(detailArticle.id) ? 'Tersimpan Offline' : 'Simpan Bacaan Offline'}
                    aria-label={bookmarkedIds.includes(detailArticle.id) ? 'Tersimpan Offline' : 'Simpan Bacaan Offline'}
                  >
                    <Bookmark className={`w-4 h-4 ${bookmarkedIds.includes(detailArticle.id) ? 'fill-current text-amber-600' : ''}`} />
                  </button>
                </div>
              </div>
            </div>

            {/* ==================== 4. FOTO COVER BERITA ==================== */}
            <div className="space-y-2">
              <div className="aspect-video w-full rounded-2xl overflow-hidden bg-zinc-900 shadow-xl border border-zinc-200 dark:border-zinc-800">
                <img
                  src={detailArticle.image}
                  alt={detailArticle.title}
                  style={{ objectPosition: detailArticle.coverPosition || '50% 50%' }}
                  className="w-full h-full object-cover"
                />
              </div>
              <p className="text-xs text-zinc-500 dark:text-zinc-400 italic px-1">
                {detailArticle.caption || `Ilustrasi liputan ${detailArticle.title}. (Good News Nusantara)`}
              </p>
            </div>

            {/* ==================== 5. KOTA, GNN - ISI ARTIKEL ==================== */}
            {(() => {
              const city = detailArticle.location
                ? (detailArticle.location.includes(',') ? detailArticle.location.split(',')[0] : detailArticle.location).trim()
                : 'Jakarta';
              const rawContent = (detailArticle.content || '').trim();
              const hasHtml = /<\/?(?:p|div|h[1-6]|br|ul|ol|li|blockquote|strong|em)\b/i.test(rawContent);
              const hasDateline = /^\s*(?:<[^>]+>\s*)*[A-Z\s.,-]{2,30},\s*GNN\b/i.test(rawContent);
              const prefix = `<strong style="color:#CC0000;font-weight:900">${city}, GNN &ndash;&ndash; </strong>`;

              const escapeHtmlText = (str: string) =>
                str
                  .replace(/&/g, '&amp;')
                  .replace(/</g, '&lt;')
                  .replace(/>/g, '&gt;');

              let html = `<p>${prefix}</p>`;
              if (rawContent) {
                if (hasHtml) {
                  if (hasDateline) {
                    html = rawContent;
                  } else if (/(<(?:p|h[1-6])[^>]*>)/i.test(rawContent)) {
                    html = rawContent.replace(/(<(?:p|h[1-6])[^>]*>)/i, `$1${prefix}`);
                  } else {
                    html = `<p>${prefix}${rawContent}</p>`;
                  }
                } else {
                  const paragraphs = rawContent
                    .split(/\n{2,}|\r?\n/)
                    .map((line) => line.trim())
                    .filter(Boolean);
                  html = paragraphs
                    .map((line, idx) =>
                      idx === 0 && !hasDateline
                        ? `<p>${prefix}${escapeHtmlText(line)}</p>`
                        : `<p>${escapeHtmlText(line)}</p>`
                    )
                    .join('');
                }
              }

              const truncated = isArticleContentTruncated(rawContent);

              return (
                <div className="space-y-4 pt-2">
                  <div
                    className="prose max-w-none text-zinc-800 dark:text-zinc-200 text-base leading-relaxed space-y-4 [&_p]:mb-4 [&_p]:leading-relaxed [&_h2]:text-xl [&_h2]:font-extrabold [&_h2]:mt-6 [&_h3]:text-lg [&_h3]:font-bold [&_h3]:mt-5 [&_blockquote]:border-l-4 [&_blockquote]:border-[#CC0000] [&_blockquote]:pl-4 [&_blockquote]:italic [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5"
                    dangerouslySetInnerHTML={{ __html: html }}
                  />
                  {loadingFullArticle && truncated && (
                    <p className="text-xs font-medium text-zinc-500 dark:text-zinc-400 animate-pulse">
                      Memuat isi berita lengkap...
                    </p>
                  )}
                  {!loadingFullArticle && fullArticleFailed && truncated && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-200 dark:border-amber-900/60 bg-amber-50 dark:bg-amber-950/30 px-4 py-3 text-xs text-amber-900 dark:text-amber-200">
                      <span>
                        Baru menampilkan ringkasan karena isi berita lengkap belum dapat dimuat dari server sumber.
                      </span>
                      <button
                        type="button"
                        onClick={() => setFullArticleRetryKey((k) => k + 1)}
                        className="px-3 py-1.5 rounded-lg bg-[#CC0000] hover:bg-[#990000] text-white font-bold transition cursor-pointer shrink-0"
                      >
                        Coba Muat Ulang
                      </button>
                    </div>
                  )}
                </div>
              );
            })()}

            {/* ==================== 6. SEKSI KOMENTAR ARTIKEL (TERHUBUNG 1 DATA DENGAN GENTS) ==================== */}
            <div
              ref={articleCommentsRef}
              className="mt-10 pt-8 border-t border-zinc-200 dark:border-zinc-800 space-y-5"
            >
              <div className="flex items-center justify-between">
                <h3 className="text-lg font-extrabold text-zinc-900 dark:text-zinc-100 flex items-center gap-2">
                  <MessageSquare className="w-5 h-5 text-[#E64A19]" />
                  <span>Komentar Pembaca ({detailArticle.comments?.length || 0})</span>
                </h3>
                <span className="text-[11px] font-medium text-zinc-400">
                  Terhubung dengan Feeds
                </span>
              </div>

              {/* Form Tulis Komentar */}
              <form
                onSubmit={handleCommentSubmit}
                className="p-4 rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-900/60 space-y-3"
              >
                {!studioUser && (
                  <input
                    type="text"
                    placeholder="Nama Anda..."
                    value={commentName}
                    onChange={(e) => setCommentName(e.target.value)}
                    required
                    className="w-full text-xs sm:text-sm rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 focus:outline-none focus:border-[#E64A19]"
                  />
                )}
                <div className="flex flex-col sm:flex-row gap-2">
                  <input
                    type="text"
                    placeholder={
                      studioUser
                        ? `Tulis komentar sebagai ${studioUser.name}...`
                        : 'Tulis komentar positif Anda...'
                    }
                    value={commentText}
                    onChange={(e) => setCommentText(e.target.value)}
                    required
                    className="flex-1 text-xs sm:text-sm rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2.5 focus:outline-none focus:border-[#E64A19]"
                  />
                  <button
                    type="submit"
                    disabled={submittingComment || !commentText.trim()}
                    className="px-5 py-2.5 bg-[#E64A19] hover:bg-[#d04215] text-white rounded-xl text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50"
                  >
                    <Send className="w-3.5 h-3.5" />
                    <span>{submittingComment ? 'Mengirim...' : 'Kirim Komentar'}</span>
                  </button>
                </div>
              </form>

              {/* Daftar Komentar */}
              <div className="space-y-3">
                {!detailArticle.comments || detailArticle.comments.length === 0 ? (
                  <p className="text-xs text-zinc-400 italic py-4 text-center">
                    Belum ada komentar. Jadilah yang pertama berkomentar!
                  </p>
                ) : (
                  detailArticle.comments.map((c) => (
                    <div
                      key={c.id}
                      className="p-3.5 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 space-y-1"
                    >
                      <div className="flex items-center justify-between text-xs">
                        <span className="font-bold text-zinc-900 dark:text-zinc-100">{c.user}</span>
                        <span className="text-[11px] text-zinc-400">{c.time}</span>
                      </div>
                      <p className="text-xs sm:text-sm text-zinc-700 dark:text-zinc-300 leading-relaxed whitespace-pre-line">
                        {c.text}
                      </p>
                    </div>
                  ))
                )}
              </div>
            </div>

            {/* Modal Bagikan ke Gents Message */}
            {showShareGentModal && (
              <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
                <div className="w-full max-w-md rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-5 shadow-2xl space-y-4">
                  <div className="flex items-center justify-between">
                    <h4 className="text-sm font-black text-zinc-900 dark:text-zinc-100 flex items-center gap-2">
                      <Send className="w-4 h-4 text-[#E64A19]" />
                      <span>Bagikan ke Feeds</span>
                    </h4>
                    <button
                      type="button"
                      onClick={() => setShowShareGentModal(false)}
                      className="p-1 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 cursor-pointer"
                    >
                      <X className="w-4 h-4" />
                    </button>
                  </div>

                  <form onSubmit={handleShareToGent} className="space-y-3">
                    <textarea
                      rows={3}
                      value={shareGentMessage}
                      onChange={(e) => setShareGentMessage(e.target.value)}
                      placeholder="Tambahkan pesan atau opini Anda tentang artikel ini..."
                      className="w-full text-xs sm:text-sm rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 p-3 focus:outline-none focus:border-[#E64A19]"
                    />
                    <div className="p-3 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/50 flex items-center gap-3">
                      <img
                        src={detailArticle.image}
                        alt={detailArticle.title}
                        className="w-14 h-14 rounded-lg object-cover shrink-0"
                      />
                      <div className="min-w-0">
                        <span className="text-[10px] font-bold text-[#CC0000] uppercase">
                          {detailArticle.category}
                        </span>
                        <p className="text-xs font-bold text-zinc-900 dark:text-zinc-100 line-clamp-2">
                          {detailArticle.title}
                        </p>
                      </div>
                    </div>
                    <div className="flex justify-end gap-2 pt-1">
                      <button
                        type="button"
                        onClick={() => setShowShareGentModal(false)}
                        className="px-4 py-2 rounded-xl border border-zinc-200 dark:border-zinc-700 text-xs font-bold text-zinc-600 dark:text-zinc-300 cursor-pointer"
                      >
                        Batal
                      </button>
                      <button
                        type="submit"
                        disabled={sharingToGent}
                        className="px-5 py-2 rounded-xl bg-[#E64A19] hover:bg-[#d04215] text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                      >
                        {sharingToGent ? 'Membagikan...' : 'Kirim ke Feeds'}
                      </button>
                    </div>
                  </form>
                </div>
              </div>
            )}

            {/* Back Button */}
            <div className="pt-8 text-center border-t border-zinc-200 dark:border-zinc-800">
              <button
                onClick={() => setActiveTab('home')}
                className="px-6 py-2.5 bg-zinc-900 dark:bg-zinc-800 hover:bg-zinc-800 dark:hover:bg-zinc-700 text-white text-xs font-bold uppercase tracking-wider rounded transition-colors cursor-pointer border border-transparent dark:border-zinc-700"
              >
                ← Kembali ke Halaman Utama
              </button>
            </div>

          </div>
        )}

        {/* ==================== VIEW 3: RENDER DESAIN TEMPLATE (GNN / CNN) ==================== */}
        {!loading && activeTab === 'story' && (
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            
            {/* Left Column: Creator Customization Tools (5 cols) */}
            <div className="lg:col-span-5 space-y-5">
              <div className="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded p-5 space-y-4 shadow-xs">
                
                <div className="border-b border-zinc-200 dark:border-zinc-800 pb-3 flex items-center justify-between">
                  <div className="flex items-center gap-2">
                    <ImageIcon className="w-5 h-5 text-[#CC0000]" />
                    <h3 className="font-black text-sm uppercase tracking-wide text-zinc-950 dark:text-zinc-100">
                      Render Desain Postingan
                    </h3>
                  </div>
                  <span className="text-[10px] bg-red-100 dark:bg-red-950/80 text-[#CC0000] dark:text-red-400 font-black px-2 py-0.5 rounded">
                    Template Otomatis
                  </span>
                </div>

                {/* Model Desain Selector (Full Cover Gradient vs Split Card) */}
                <div className="space-y-1.5">
                  <label className="block text-xs font-bold uppercase text-zinc-700 dark:text-zinc-300 flex items-center justify-between">
                    <span>Model Desain Render:</span>
                    <span className="text-[10px] text-[#CC0000] font-black">{storyLayout === 'full-cover' ? 'Full Cover' : 'Split Card'}</span>
                  </label>
                  <div className="grid grid-cols-2 gap-2">
                    <button
                      onClick={() => setStoryLayout('full-cover')}
                      className={`p-2.5 text-left border rounded transition-all cursor-pointer ${
                        storyLayout === 'full-cover'
                          ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold shadow-xs'
                          : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'
                      }`}
                    >
                      <div className="text-xs font-black">Full Cover Gradasi</div>
                      <div className="text-[9px] text-zinc-500 dark:text-zinc-400 mt-0.5 font-medium">Foto Penuh + Teks Rata Kiri</div>
                    </button>

                    <button
                      onClick={() => setStoryLayout('gnn-split')}
                      className={`p-2.5 text-left border rounded transition-all cursor-pointer ${
                        storyLayout === 'gnn-split'
                          ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold shadow-xs'
                          : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'
                      }`}
                    >
                      <div className="text-xs font-black">Split Card</div>
                      <div className="text-[9px] text-zinc-500 dark:text-zinc-400 mt-0.5 font-medium">Foto 2/3 & Teks Rata Tengah</div>
                    </button>
                  </div>
                </div>

                {/* Aspect Ratio Options (1:1, 4:5, 9:16) */}
                <div className="space-y-1.5">
                  <label className="block text-xs font-bold uppercase text-zinc-700 dark:text-zinc-300 flex items-center justify-between">
                    <span>Opsi Ukuran Rasio:</span>
                    <span className="text-[10px] text-[#CC0000] font-black">{storyRatio}</span>
                  </label>
                  <div className="grid grid-cols-3 gap-2">
                    <button
                      onClick={() => setStoryRatio('1:1')}
                      className={`p-2.5 text-center border rounded transition-all cursor-pointer ${
                        storyRatio === '1:1'
                          ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold shadow-xs'
                          : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'
                      }`}
                    >
                      <div className="text-sm font-black">1:1</div>
                      <div className="text-[9px] text-zinc-500 dark:text-zinc-400 mt-0.5 font-medium">Persegi (Feed)</div>
                    </button>

                    <button
                      onClick={() => setStoryRatio('4:5')}
                      className={`p-2.5 text-center border rounded transition-all cursor-pointer ${
                        storyRatio === '4:5'
                          ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold shadow-xs'
                          : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'
                      }`}
                    >
                      <div className="text-sm font-black">4:5</div>
                      <div className="text-[9px] text-zinc-500 dark:text-zinc-400 mt-0.5 font-medium">Potret (Instagram)</div>
                    </button>

                    <button
                      onClick={() => setStoryRatio('9:16')}
                      className={`p-2.5 text-center border rounded transition-all cursor-pointer ${
                        storyRatio === '9:16'
                          ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold shadow-xs'
                          : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'
                      }`}
                    >
                      <div className="text-sm font-black">9:16</div>
                      <div className="text-[9px] text-zinc-500 dark:text-zinc-400 mt-0.5 font-medium">Story / WA</div>
                    </button>
                  </div>
                </div>

                {/* Font Size Selector */}
                <div className="space-y-1.5">
                  <label className="block text-xs font-bold uppercase text-zinc-700 dark:text-zinc-300">Ukuran Teks Judul:</label>
                  <div className="grid grid-cols-3 gap-2">
                    <button
                      onClick={() => setStoryFontSize('sm')}
                      className={`py-1.5 text-center border rounded text-xs cursor-pointer ${storyFontSize === 'sm' ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold' : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'}`}
                    >
                      Kecil
                    </button>
                    <button
                      onClick={() => setStoryFontSize('md')}
                      className={`py-1.5 text-center border rounded text-xs cursor-pointer ${storyFontSize === 'md' ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold' : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'}`}
                    >
                      Sedang
                    </button>
                    <button
                      onClick={() => setStoryFontSize('lg')}
                      className={`py-1.5 text-center border rounded text-xs cursor-pointer ${storyFontSize === 'lg' ? 'border-[#CC0000] bg-red-50 dark:bg-red-950/60 text-[#CC0000] dark:text-red-400 font-bold' : 'border-zinc-200 dark:border-zinc-700 hover:bg-zinc-50 dark:hover:bg-zinc-800 text-zinc-700 dark:text-zinc-300'}`}
                    >
                      Besar
                    </button>
                  </div>
                </div>

                {/* Kredit Gambar Input */}
                <div className="space-y-1.5">
                  <label className="block text-xs font-bold uppercase text-zinc-700 dark:text-zinc-300">Kredit Foto / Sumber:</label>
                  <input
                    type="text"
                    value={storyCreditText}
                    onChange={(e) => setStoryCreditText(e.target.value)}
                    placeholder="Contoh: Unsplash, Antara, Tim Redaksi GNN"
                    className="w-full bg-zinc-50 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded px-3 py-1.5 text-xs font-medium text-zinc-900 dark:text-zinc-100 focus:outline-none focus:border-red-600 transition"
                  />
                </div>

                {/* Download Button */}
                <div className="pt-2">
                  <button
                    onClick={downloadStoryPNG}
                    disabled={isExportingStory}
                    className="w-full py-3 bg-[#CC0000] hover:bg-[#990000] text-white font-bold text-xs uppercase tracking-wider rounded transition-colors flex items-center justify-center gap-2 shadow-sm cursor-pointer"
                  >
                    <Download className="w-4 h-4" />
                    <span>{isExportingStory ? 'Sedang Memproses Render...' : 'Unduh Desain (PNG Resolusi Tinggi)'}</span>
                  </button>
                </div>

              </div>
            </div>

            {/* Right Column: Live Render Canvas (7 cols) */}
            <div className="lg:col-span-7 flex flex-col items-center justify-center">
              
              <div className="text-xs text-zinc-400 font-semibold mb-2 uppercase tracking-wider flex items-center gap-1.5">
                <Eye className="w-3.5 h-3.5" /> Pratinjau Render Desain ({storyRatio})
              </div>

              {/* Card Container */}
              <div
                className={`overflow-hidden rounded-xl shadow-2xl border-4 border-zinc-800 dark:border-zinc-700 bg-black select-none transition-all duration-300 ${
                  storyRatio === '1:1'
                    ? 'w-[340px] sm:w-[390px]'
                    : storyRatio === '4:5'
                    ? 'w-[320px] sm:w-[370px]'
                    : 'w-[280px] sm:w-[330px]'
                }`}
              >
                
                {/* Captured Canvas target matching user template */}
                <div
                  ref={storyPreviewRef}
                  className={`w-full overflow-hidden flex flex-col bg-black text-white relative shadow-2xl select-none ${
                    storyRatio === '1:1'
                      ? 'aspect-square'
                      : storyRatio === '4:5'
                      ? 'aspect-4/5'
                      : 'aspect-9/16'
                  }`}
                  style={{ fontFamily: "'Roboto Serif', Roboto, Georgia, serif" }}
                >
                  
                  {/* 4 ELEMEN PATEN DI 4 SUDUT FRAME */}
                  {/* 1. Kiri Atas: Logo Good News Nusantara */}
                  <div className="absolute top-0 left-4 z-30 flex items-start select-none">
                    <img src="/NewLogoGNN/LogoH-removebg-preview.png" alt="Good News Nusantara" className="h-10 sm:h-12 w-auto object-contain drop-shadow-lg" />
                  </div>

                  {/* 2. Kanan Atas: Kategori */}
                  <div className="absolute top-4 right-6 z-30 flex items-center select-none">
                    <span className="bg-[#FF0000] text-white font-black px-2 py-0.5 rounded-xs uppercase text-[9px] tracking-wider shadow-md">
                      {storyArticle?.category || 'INSPIRASI'}
                    </span>
                  </div>

                  {/* 3. Kiri Bawah: Domain Website */}
                  <div className="absolute bottom-3 left-6 z-30 text-[10px] text-zinc-300 font-semibold tracking-wide drop-shadow-md select-none">
                    www.goodnewsnusantara.my.id
                  </div>

                  {/* 4. Kanan Bawah: Kredit Gambar (Sumber Foto) */}
                  <div className="absolute bottom-3 right-6 z-30 text-[10px] text-zinc-300 font-semibold tracking-wide drop-shadow-md text-right select-none max-w-[50%] truncate">
                    Gambar: {storyCreditText || storyArticle?.imageCredit || 'Unsplash'}
                  </div>

                  {storyLayout === 'full-cover' ? (
                    /* MODEL 1: FULL COVER (Foto Penuh, 1/3 Bawah Gradien & Judul Rata Kiri dari Atas ke Bawah) */
                    <>
                      {/* Full Photo Cover */}
                      <img
                        src={storyCustomImage || storyArticle?.image || 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80'}
                        alt=""
                        className="absolute inset-0 w-full h-full object-cover z-0"
                        crossOrigin="anonymous"
                      />

                      {/* Gradient + Judul di 1/3 Bagian Bawah Frame (Rata Kiri, Alur Atas ke Bawah) */}
                      <div
                        className="absolute inset-x-0 bottom-0 h-[38%] pt-6 pb-10 px-6 sm:px-8 flex flex-col justify-start items-start text-left z-10"
                        style={{
                          background: 'linear-gradient(to top, rgba(0,0,0,0.95) 0%, rgba(0,0,0,0.8) 60%, rgba(0,0,0,0) 100%)'
                        }}
                      >
                        <div
                          contentEditable
                          suppressContentEditableWarning
                          onBlur={(e) => setStoryMainText(e.currentTarget.textContent || '')}
                          className={`font-bold text-white tracking-normal text-left w-full outline-none focus:ring-1 focus:ring-white/30 cursor-text drop-shadow-md ${
                            storyFontSize === 'sm' ? 'text-lg sm:text-xl' : storyFontSize === 'lg' ? 'text-2xl sm:text-3xl' : 'text-xl sm:text-2xl'
                          }`}
                          style={{ fontFamily: "'Roboto Serif', Roboto, Georgia, serif", lineHeight: '1.3' }}
                        >
                          {storyMainText}
                        </div>
                      </div>
                    </>
                  ) : (
                    /* MODEL 2: SPLIT CARD (Foto 2/3 ~67% di Atas, Kartu Hitam 1/3 ~33% di Bawah, Judul Rata Tengah dari Atas ke Bawah) */
                    <div className="relative w-full h-full flex flex-col">
                      {/* Area Foto (2/3 ~ 67% Height) */}
                      <div className="relative w-full h-[67%] overflow-hidden bg-zinc-900 shrink-0">
                        <img
                          src={storyCustomImage || storyArticle?.image || 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80'}
                          alt=""
                          className="w-full h-full object-cover"
                          crossOrigin="anonymous"
                        />
                      </div>

                      {/* Area Teks Hitam (1/3 ~ 33% Height) — judul rata tengah dari atas ke bawah */}
                      <div className="relative w-full h-[33%] bg-black flex flex-col justify-start items-center text-center px-6 pt-4 pb-10 z-10 overflow-hidden">
                        <div
                          contentEditable
                          suppressContentEditableWarning
                          onBlur={(e) => setStoryMainText(e.currentTarget.textContent || '')}
                          className={`font-bold text-white tracking-normal text-center w-full outline-none focus:ring-1 focus:ring-white/30 cursor-text line-clamp-3 ${
                            storyFontSize === 'sm' ? 'text-base sm:text-lg' : storyFontSize === 'lg' ? 'text-xl sm:text-2xl' : 'text-lg sm:text-xl'
                          }`}
                          style={{ fontFamily: "'Roboto Serif', Roboto, Georgia, serif", lineHeight: '1.3' }}
                        >
                          {storyMainText}
                        </div>
                      </div>
                    </div>
                  )}

                </div>

              </div>

            </div>

          </div>
        )}





        {/* ==================== VIEW 5: GNN TV YOUTUBE PORTAL ==================== */}
        {!loading && activeTab === 'tv' && (
          <div className="space-y-8">
            
            {/* Main YouTube Section: Active Player + Playlist Sidebar */}
            {(() => {
              const displayVideos = videos.filter((v) => {
                const matchesCategory = tvCategoryFilter === 'SEMUA' || v.category.toUpperCase() === tvCategoryFilter.toUpperCase();
                const matchesSearch = !searchQuery.trim() || 
                  v.title.toLowerCase().includes(searchQuery.toLowerCase()) || 
                  v.description.toLowerCase().includes(searchQuery.toLowerCase()) ||
                  v.author.toLowerCase().includes(searchQuery.toLowerCase());
                return matchesCategory && matchesSearch;
              });

              const currentActive = activeVideo || displayVideos[0] || videos[0];

              return (
                <div className="space-y-10">
                  
                  {/* Main 2-column layout (Hero Player + Related Sidebar) */}
                  <div ref={playerRef} className="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    
                    {/* Left 8 columns: Large YouTube Embedded Player */}
                    <div className="lg:col-span-8 space-y-4">
                      
                      {currentActive ? (
                        <>
                          {/* YouTube Player Container */}
                          <div className="aspect-video w-full bg-black rounded-2xl overflow-hidden relative shadow-2xl border border-zinc-800">
                            <iframe
                              className="w-full h-full"
                              src={`https://www.youtube-nocookie.com/embed/${currentActive.youtubeId}?autoplay=1&rel=0`}
                              title={currentActive.title}
                              allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                              allowFullScreen
                            ></iframe>
                          </div>

                          {/* Active Video Title & Channel Meta */}
                          <div className="space-y-3 pt-1">
                            <h1 className="text-lg sm:text-xl md:text-2xl font-black text-zinc-950 dark:text-zinc-100 leading-tight">
                              {currentActive.title}
                            </h1>

                            <div className="flex flex-wrap items-center justify-between gap-4 pb-3 border-b border-zinc-200 dark:border-zinc-800 text-xs">
                              {/* Author / Channel info */}
                              <div className="flex items-center gap-3">
                                <div className="w-10 h-10 rounded-full bg-[#CC0000] text-white flex items-center justify-center font-black text-sm uppercase shadow-sm">
                                  {currentActive.author.substring(0, 2)}
                                </div>
                                <div>
                                  <div className="font-bold text-zinc-900 dark:text-zinc-100 text-sm flex items-center gap-1.5">
                                    <span>{currentActive.author}</span>
                                    <span className="bg-red-100 dark:bg-red-950 text-[#CC0000] text-[9px] font-black uppercase px-1.5 py-0.2 rounded">
                                      REDAKSI GNN
                                    </span>
                                  </div>
                                  <div className="text-zinc-500 dark:text-zinc-400 text-[11px]">
                                    {currentActive.date} • Durasi: {currentActive.duration || '05:00'}
                                  </div>
                                </div>
                              </div>

                              {/* Action buttons */}
                              <div className="flex items-center gap-2">
                                <button
                                  onClick={() => {
                                    setTvLikedIds(prev =>
                                      prev.includes(currentActive.id)
                                        ? prev.filter(id => id !== currentActive.id)
                                        : [...prev, currentActive.id]
                                    );
                                  }}
                                  className={`flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer ${
                                    tvLikedIds.includes(currentActive.id)
                                      ? 'bg-red-100 dark:bg-red-950/80 text-[#CC0000]'
                                      : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 hover:bg-zinc-200 dark:hover:bg-zinc-700'
                                  }`}
                                >
                                  <ThumbsUp className={`w-4 h-4 ${tvLikedIds.includes(currentActive.id) ? 'fill-current' : ''}`} />
                                  <span>Suka {tvLikedIds.includes(currentActive.id) ? '(1)' : ''}</span>
                                </button>

                                <button
                                  onClick={() => {
                                    const url = `${window.location.origin}/#tv`;
                                    navigator.clipboard.writeText(url);
                                    setTvCopiedId(currentActive.id);
                                    setTimeout(() => setTvCopiedId(null), 2500);
                                  }}
                                  className="flex items-center gap-1.5 px-4 py-2 bg-zinc-100 dark:bg-zinc-800 hover:bg-zinc-200 dark:hover:bg-zinc-700 text-zinc-800 dark:text-zinc-200 rounded-xl text-xs font-bold transition cursor-pointer"
                                >
                                  <Share2 className="w-4 h-4" />
                                  <span>{tvCopiedId === currentActive.id ? 'Tersalin!' : 'Salin Tautan'}</span>
                                </button>
                              </div>
                            </div>

                            {/* YouTube Style Description Box */}
                            <div className="bg-zinc-100 dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 p-4 rounded-xl text-xs text-zinc-700 dark:text-zinc-300 space-y-2">
                              <div className="font-bold flex items-center justify-between text-zinc-900 dark:text-zinc-100">
                                <span className="uppercase tracking-wider text-[10px] bg-red-600 text-white font-extrabold px-2 py-0.5 rounded">
                                  {currentActive.category}
                                </span>
                                <span className="text-[11px] text-zinc-400 font-mono">ID: {currentActive.youtubeId}</span>
                              </div>
                              <p className="leading-relaxed whitespace-pre-line">
                                {currentActive.description}
                              </p>
                              <div className="pt-2 flex flex-wrap gap-2 text-[11px] font-semibold text-[#CC0000] dark:text-red-400">
                                <span>#GoodNewsNusantara</span>
                                <span>#GNNTV</span>
                                <span>#{currentActive.category}</span>
                                <span>#MakinTahuIndonesia</span>
                              </div>
                            </div>

                          </div>
                        </>
                      ) : (
                        <div className="p-12 text-center text-zinc-500 bg-zinc-100 dark:bg-zinc-900 rounded-2xl">
                          Tidak ada video yang ditemukan.
                        </div>
                      )}

                    </div>

                    {/* Right 4 columns: Video Playlist Sidebar */}
                    <div className="lg:col-span-4 space-y-4">
                      <div className="border-b-2 border-[#CC0000] pb-2 flex items-center justify-between">
                        <h3 className="font-black text-sm uppercase tracking-wider text-zinc-950 dark:text-zinc-100 flex items-center gap-2">
                          <Film className="w-4 h-4 text-[#CC0000]" />
                          <span>DAFTAR VIDEO GNN TV</span>
                        </h3>
                        <span className="text-[10px] text-zinc-500 font-bold">{displayVideos.length} VIDEO</span>
                      </div>

                      <div className="space-y-3 max-h-[600px] overflow-y-auto pr-1">
                        {displayVideos.map((vid) => {
                          const isPlaying = currentActive?.id === vid.id;
                          return (
                            <div
                              key={vid.id}
                              onClick={() => {
                                setActiveVideo(vid);
                                playerRef.current?.scrollIntoView({ behavior: 'smooth' });
                              }}
                              className={`group cursor-pointer p-2 rounded-xl flex gap-3 transition-all ${
                                isPlaying
                                  ? 'bg-red-50 dark:bg-red-950/60 border border-red-300 dark:border-red-900 shadow-sm'
                                  : 'hover:bg-zinc-100 dark:hover:bg-zinc-900 border border-transparent'
                              }`}
                            >
                              {/* Thumbnail with duration badge */}
                              <div className="w-36 aspect-video shrink-0 rounded-lg overflow-hidden relative bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-2xs">
                                <img
                                  src={`https://img.youtube.com/vi/${vid.youtubeId}/hqdefault.jpg`}
                                  alt={vid.title}
                                  className="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                />
                                {/* Play Icon Overlay */}
                                <div className="absolute inset-0 bg-black/30 group-hover:bg-black/10 flex items-center justify-center transition">
                                  <div className={`p-1.5 rounded-full ${isPlaying ? 'bg-[#CC0000] text-white' : 'bg-black/60 text-white group-hover:bg-[#CC0000]'}`}>
                                    <Play className="w-3.5 h-3.5 fill-current ml-0.5" />
                                  </div>
                                </div>
                                {/* Duration Pill */}
                                <span className="absolute bottom-1 right-1 bg-black/80 text-white text-[9px] font-bold px-1 py-0.2 rounded font-mono">
                                  {vid.duration || '04:15'}
                                </span>
                              </div>

                              {/* Video Title & Meta */}
                              <div className="flex flex-col justify-between py-0.5 min-w-0">
                                <div>
                                  {isPlaying && (
                                    <span className="text-[9px] font-black text-[#CC0000] uppercase tracking-wider block mb-0.5">
                                      • SEDANG DIPUTAR
                                    </span>
                                  )}
                                  <h4 className={`text-xs font-bold leading-snug line-clamp-2 transition-colors ${
                                    isPlaying
                                      ? 'text-[#CC0000] dark:text-red-400'
                                      : 'text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000]'
                                  }`}>
                                    {vid.title}
                                  </h4>
                                </div>
                                <div className="text-[10px] text-zinc-500 dark:text-zinc-400 font-medium">
                                  <span>{vid.author}</span>
                                  <span className="mx-1">•</span>
                                  <span>{vid.category}</span>
                                </div>
                              </div>
                            </div>
                          );
                        })}
                      </div>
                    </div>

                  </div>

                  {/* Bottom Section: Full Youtube Video Grid Gallery */}
                  <section className="pt-8 border-t border-zinc-200 dark:border-zinc-800 space-y-6">
                    <div className="flex items-center justify-between">
                      <div>
                        <h3 className="text-lg font-black uppercase tracking-tight text-zinc-950 dark:text-zinc-100 flex items-center gap-2">
                          <Tv className="w-5 h-5 text-[#CC0000]" />
                          <span>JELAJAH KOLEKSI VIDEO GNN TV</span>
                        </h3>
                        <p className="text-xs text-zinc-500 mt-0.5">Semua tayangan dokumenter, berita video, dan liputan khusus.</p>
                      </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-6">
                      {displayVideos.map((vid) => (
                        <div
                          key={vid.id}
                          onClick={() => {
                            setActiveVideo(vid);
                            playerRef.current?.scrollIntoView({ behavior: 'smooth' });
                          }}
                          className="group cursor-pointer bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl overflow-hidden shadow-xs hover:shadow-lg transition duration-300 flex flex-col"
                        >
                          {/* Thumbnail Card */}
                          <div className="aspect-video w-full bg-zinc-900 relative overflow-hidden">
                            <img
                              src={`https://img.youtube.com/vi/${vid.youtubeId}/hqdefault.jpg`}
                              alt={vid.title}
                              className="w-full h-full object-cover group-hover:scale-105 transition duration-500"
                            />
                            <div className="absolute inset-0 bg-black/20 group-hover:bg-black/10 transition flex items-center justify-center">
                              <div className="w-12 h-12 rounded-full bg-[#CC0000]/90 text-white flex items-center justify-center shadow-lg group-hover:scale-110 transition">
                                <Play className="w-5 h-5 fill-current ml-0.5" />
                              </div>
                            </div>
                            <span className="absolute top-2 left-2 bg-[#CC0000] text-white text-[9px] font-black uppercase px-2 py-0.5 rounded-md shadow-xs">
                              {vid.category}
                            </span>
                            <span className="absolute bottom-2 right-2 bg-black/80 text-white text-[10px] font-bold px-1.5 py-0.5 rounded font-mono">
                              {vid.duration || '05:00'}
                            </span>
                          </div>

                          {/* Card Content */}
                          <div className="p-4 flex-grow flex flex-col justify-between space-y-2">
                            <h4 className="font-bold text-sm text-zinc-900 dark:text-zinc-100 group-hover:text-[#CC0000] dark:group-hover:text-red-400 leading-snug line-clamp-2 transition-colors">
                              {vid.title}
                            </h4>
                            <div className="text-[11px] text-zinc-500 dark:text-zinc-400 flex items-center justify-between pt-2 border-t border-zinc-100 dark:border-zinc-800">
                              <span className="font-semibold text-zinc-700 dark:text-zinc-300 truncate max-w-[140px]">{vid.author}</span>
                              <span className="font-mono text-zinc-400">{vid.date}</span>
                            </div>
                          </div>
                        </div>
                      ))}
                    </div>
                  </section>

                </div>
              );
            })()}

          </div>
        )}

        {/* STATIC OFFICIAL PAGES (About Us, Contact, Terms, Privacy, Guidelines) */}
        {!loading && activeTab === 'static' && (
          <Suspense fallback={LazyFallback}>
            <StaticPages
              pageType={staticPageType}
              onBackToHome={() => {
                setActiveTab('home');
                window.location.hash = '#/';
                window.scrollTo({ top: 0, behavior: 'smooth' });
              }}
              onNavigateToPage={(type) => {
                setStaticPageType(type);
                const slugMap: Record<StaticPageType, string> = {
                  about: 'tentang-kami',
                  contact: 'hubungi-kami',
                  terms: 'aturan-layanan',
                  privacy: 'kebijakan-privasi',
                  'guidelines-media': 'pedoman-media-siber',
                  'guidelines-user': 'panduan-pengguna',
                  careers: 'karier'
                };
                window.location.hash = `#/${slugMap[type]}`;
                window.scrollTo({ top: 0, behavior: 'smooth' });
              }}
            />
          </Suspense>
        )}

      </main>

      {/* ============================================================== */}
      {/* 7. CLEAN & MODERN GOOD NEWS NUSANTARA FOOTER */}
      {/* ============================================================== */}
      <footer className="bg-white dark:bg-zinc-950 border-t border-zinc-200 dark:border-zinc-800 mt-16 py-8 transition-colors">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
          {/* Left: Logo + Minimalist Links Bar */}
          <div className="space-y-4">
            <button
              onClick={() => { setActiveTab('home'); setSelectedCategory('SEMUA'); window.location.hash = '#/'; window.scrollTo({ top: 0, behavior: 'smooth' }); }}
              className="inline-flex items-center gap-2 cursor-pointer"
            >
              <GnfiLogo isDarkMode={isDarkMode} className="h-8 w-auto" />
            </button>
            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs sm:text-[13px] text-zinc-700 dark:text-zinc-300 font-medium">
              <button onClick={() => { setStaticPageType('about'); setActiveTab('static'); window.location.hash = '#/tentang-kami'; window.scrollTo({ top: 0, behavior: 'smooth' }); }} className="hover:text-[#CC0000] transition cursor-pointer">Tentang Kami</button>
              <button onClick={() => { setStaticPageType('guidelines-media'); setActiveTab('static'); window.location.hash = '#/pedoman-media-siber'; window.scrollTo({ top: 0, behavior: 'smooth' }); }} className="hover:text-[#CC0000] transition cursor-pointer">Pedoman Media Siber</button>
              <button onClick={() => { setStaticPageType('privacy'); setActiveTab('static'); window.location.hash = '#/kebijakan-privasi'; window.scrollTo({ top: 0, behavior: 'smooth' }); }} className="hover:text-[#CC0000] transition cursor-pointer">Kebijakan Privasi</button>
              <button onClick={() => { setStaticPageType('terms'); setActiveTab('static'); window.location.hash = '#/aturan-layanan'; window.scrollTo({ top: 0, behavior: 'smooth' }); }} className="hover:text-[#CC0000] transition cursor-pointer">Ketentuan Layanan</button>
              <button onClick={() => { setStaticPageType('careers'); setActiveTab('static'); window.location.hash = '#/karir'; window.scrollTo({ top: 0, behavior: 'smooth' }); }} className="hover:text-[#CC0000] transition cursor-pointer">Karir</button>
              <button onClick={() => { setStaticPageType('contact'); setActiveTab('static'); window.location.hash = '#/hubungi-kami'; window.scrollTo({ top: 0, behavior: 'smooth' }); }} className="hover:text-[#CC0000] transition cursor-pointer">Kontak Kami</button>
            </div>
          </div>

          {/* Right: Copyright */}
          <div className="flex flex-col sm:flex-row lg:flex-col sm:items-center lg:items-end justify-between gap-3">
            <p className="text-xs text-zinc-500 dark:text-zinc-400">
              Hak Cipta © {new Date().getFullYear()} - Good News Nusantara
            </p>
          </div>
        </div>
      </footer>

      {/* ============================================================== */}
      {/* VIDEO POPUP MODAL (INTERACTIVE PLAYER) */}
      {/* ============================================================== */}
      {selectedVideoModal && (
        <div
          className="fixed inset-0 z-50 bg-black/80 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
          onClick={() => setSelectedVideoModal(null)}
        >
          <div
            className="bg-zinc-950 text-white rounded-2xl overflow-hidden max-w-4xl w-full border border-zinc-800 shadow-2xl relative flex flex-col"
            onClick={(e) => e.stopPropagation()}
          >
            {/* Header bar */}
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-zinc-800 bg-zinc-900/90">
              <div className="flex items-center gap-2">
                <span className="px-2 py-0.5 bg-[#CC0000] text-white text-[10px] font-black uppercase rounded">
                  {selectedVideoModal.category}
                </span>
                <span className="text-xs font-bold text-zinc-300 truncate max-w-md">
                  {selectedVideoModal.title}
                </span>
              </div>
              <button
                onClick={() => setSelectedVideoModal(null)}
                className="w-8 h-8 rounded-full bg-zinc-800 hover:bg-zinc-700 text-zinc-300 hover:text-white flex items-center justify-center transition cursor-pointer"
                title="Tutup Video"
              >
                <X className="w-4 h-4" />
              </button>
            </div>

            {/* Video Iframe Player */}
            <div className="aspect-video w-full bg-black">
              <iframe
                src={`https://www.youtube-nocookie.com/embed/${selectedVideoModal.youtubeId}?autoplay=1&rel=0`}
                title={selectedVideoModal.title}
                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                allowFullScreen
                className="w-full h-full"
              />
            </div>

            {/* Video Info Details */}
            <div className="p-5 space-y-2 bg-zinc-950">
              <h3 className="text-base sm:text-lg font-extrabold text-white leading-snug">
                {selectedVideoModal.title}
              </h3>
              {selectedVideoModal.description && (
                <p className="text-xs text-zinc-400 leading-relaxed">
                  {selectedVideoModal.description}
                </p>
              )}
              <div className="text-[11px] text-zinc-500 pt-1 flex items-center gap-2">
                <span>Diproduksi oleh: <strong className="text-zinc-300">{selectedVideoModal.author}</strong></span>
                <span>•</span>
                <span>{selectedVideoModal.date}</span>
              </div>
            </div>
          </div>
        </div>
      )}

      {/* Global Sahabat Registration Modal */}
      {showRegisterModal && (
        <Suspense fallback={null}>
          <SahabatRegisterModal
            isOpen={showRegisterModal}
            onClose={() => setShowRegisterModal(false)}
            onSuccessRegister={(newUser) => {
              setStudioUser(newUser);
              localStorage.setItem('studio_user', JSON.stringify(newUser));
              setActiveTab('cms');
            }}
          />
        </Suspense>
      )}

      {/* Pop-up Install PWA (otomatis tersembunyi jika sudah terinstall) */}
      <Suspense fallback={null}>
        <PwaInstallPrompt isDarkMode={isDarkMode} />
      </Suspense>

    </div>
  );
}
