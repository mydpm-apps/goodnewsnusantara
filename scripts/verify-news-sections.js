const res = await fetch('https://gents.my.id/news', {
  headers: { 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36' }
});
const text = await res.text();
console.log('Status:', res.status);
console.log('Has Citizen Journalism:', text.includes('Citizen Journalism'));
console.log('Has Lingkungan:', text.includes('Lingkungan'));
console.log('Order check:',
  text.indexOf('Kabar Berita Terkini') < text.indexOf('Citizen Journalism') &&
  text.indexOf('Citizen Journalism') < text.indexOf('>Lingkungan<') || text.indexOf('Lingkungan') > text.indexOf('Citizen Journalism')
);
