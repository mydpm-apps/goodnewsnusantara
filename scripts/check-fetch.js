const urls = [
  'https://gents.my.id/news',
  'https://gents.my.id/gents',
  'https://gents.my.id/loker'
];

for (const url of urls) {
  try {
    const res = await fetch(url, {
      headers: {
        'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language': 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7'
      }
    });
    const text = await res.text();
    console.log(url, res.status, {
      hasH1: text.includes('id="top-header-mobile"'),
      hasNav: text.includes('id="mobile-bottom-nav"'),
      hasFAB: text.includes('id="mobile-floating-action-button"')
    });
  } catch (err) {
    console.error(url, err.message);
  }
}
