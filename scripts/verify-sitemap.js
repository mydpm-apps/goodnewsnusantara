const urls = [
  'https://gents.my.id/sitemap.xml',
  'https://gents.my.id/berita/sitemap_news.xml',
  'https://gents.my.id/hukum/sitemap_web.xml',
  'https://gents.my.id/sitemap_pages.xml'
];

for (const u of urls) {
  const res = await fetch(u, { headers: { 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36' } });
  const text = await res.text();
  const count = (text.match(/<(sitemap|url)>/g) || []).length;
  console.log(u, '=> Status:', res.status, 'Items:', count, 'Has <sitemapindex>:', text.includes('<sitemapindex'), 'Has <news:news>:', text.includes('<news:news>'));
}
