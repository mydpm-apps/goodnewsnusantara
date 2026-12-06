import fs from 'fs';

const feedsFile = 'gnn_feeds_db.json';
const newsFile = 'gnn_news_db.json';

const feeds = JSON.parse(fs.readFileSync(feedsFile, 'utf8'));
const articles = JSON.parse(fs.readFileSync(newsFile, 'utf8'));

const publishedArticles = articles.filter(a => a.status === 'publish');

let added = 0;
for (const art of publishedArticles) {
  const exists = feeds.some(f => f.article_id === art.id);
  if (!exists) {
    const authorUsername = (art.authorEmail || '').split('@')[0].toLowerCase() || 'redaksi';
    const catSlug = (art.category || 'berita').toLowerCase().replace(/[^a-z0-9]+/g, '-');
    const titleSlug = (art.title || art.id).toLowerCase().replace(/[^a-z0-9]+/g, '-');
    const articleUrl = `/${catSlug}/${titleSlug}`;

    feeds.push({
      id: `gent-art-${art.id}`,
      type: 'article',
      author: art.author || 'Redaksi GNN',
      author_username: authorUsername,
      author_avatar: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
      author_role: 'sahabat',
      content: `Mempublikasikan artikel: "${art.title}"`,
      topic_name: art.category,
      article_id: art.id,
      article_title: art.title,
      article_image: art.image,
      article_category: art.category,
      article_url: articleUrl,
      likes: [],
      reposts: [],
      reply_count: 0,
      status: 'active',
      created_at: art.createdAt || new Date().toISOString()
    });
    added++;
  }
}

console.log(`Added ${added} article feeds.`);
if (added > 0) {
  fs.writeFileSync(feedsFile, JSON.stringify(feeds, null, 2));
}
