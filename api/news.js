export default async function handler(req, res) {
  try {
    const params = new URLSearchParams();
    if (req.query.status) params.set('status', String(req.query.status));
    if (req.query.category) params.set('category', String(req.query.category));
    if (req.query.page) params.set('page', String(req.query.page));
    if (req.query.limit) params.set('limit', String(req.query.limit));

    const qs = params.toString();
    const url = `https://gents.my.id/api/articles_all.php${qs ? `?${qs}` : ''}`;
    const response = await fetch(url);
    if (!response.ok) {
      return res.status(response.status).json({ success: false, data: [] });
    }
    const payload = await response.json();
    const articles = Array.isArray(payload) ? payload : (payload?.data || payload?.articles || []);
    res.setHeader('Cache-Control', 's-maxage=60, stale-while-revalidate=120');
    return res.status(200).json({ success: true, data: articles });
  } catch (err) {
    return res.status(502).json({ success: false, message: 'Gagal mengambil artikel dari Gents API.', data: [] });
  }
}
