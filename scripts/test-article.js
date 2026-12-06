import https from 'https';

https.get('https://gnn.web.id/peneliti-indonesia-dan-jerman-temukan-8-spesies-baru-krustasea-di-laut-sulawesi-utara', (res) => {
  console.log('HTTP Status:', res.statusCode);
  let html = '';
  res.on('data', chunk => { html += chunk; });
  res.on('end', () => {
    console.log('HTML Length:', html.length);
    console.log('Contains Roboto Serif:', html.includes('Roboto+Serif'));
    console.log('Contains &lt;div&gt;:', html.includes('&lt;div&gt;'));
    console.log('Contains raw div code:', html.includes('&lt;div&gt;&lt;br&gt;&lt;/div&gt;'));
    const idx = html.indexOf('prose max-w-none');
    if (idx !== -1) {
      console.log('Prose Excerpt:\n', html.substring(idx, idx + 400));
    }
  });
}).on('error', (err) => {
  console.error('Request failed:', err.message);
});
