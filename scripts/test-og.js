import https from 'https';

https.get('https://s.shopee.co.id/20wjQrCzwU', {
  headers: { 'User-Agent': 'WhatsApp/2.21.12.21 A' }
}, (res) => {
  let d = '';
  res.on('data', c => d += c);
  res.on('end', () => {
    console.log('HTML Length:', d.length);
    const title = d.match(/<title>(.*?)<\/title>/i);
    const ogTitle = d.match(/<meta property="og:title" content="(.*?)"/i);
    const ogImage = d.match(/<meta property="og:image" content="(.*?)"/i);
    const ogDesc = d.match(/<meta property="og:description" content="(.*?)"/i);
    console.log('Title:', title ? title[1] : null);
    console.log('ogTitle:', ogTitle ? ogTitle[1] : null);
    console.log('ogImage:', ogImage ? ogImage[1] : null);
    console.log('ogDesc:', ogDesc ? ogDesc[1] : null);
  });
});
