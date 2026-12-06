import https from 'https';

https.get('https://gents.my.id/tulis?nocache=' + Date.now(), {
  headers: {
    'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36',
    'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'
  },
  rejectUnauthorized: false
}, res => {
  let html = '';
  res.on('data', c => html += c);
  res.on('end', () => {
    console.log('Includes publicSelectCategory:', html.includes('id="publicSelectCategory"'));
    console.log('Includes publicSelectSubCategory:', html.includes('id="publicSelectSubCategory"'));
    console.log('Includes publicCategoryMapping:', html.includes('publicCategoryMapping'));
    console.log('Includes updatePublicSubCategories:', html.includes('updatePublicSubCategories'));
  });
});
