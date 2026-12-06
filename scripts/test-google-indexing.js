import fs from 'fs';
import crypto from 'crypto';
import https from 'https';

const key = JSON.parse(fs.readFileSync('public/api/google-indexing-key.json', 'utf8'));

function base64Url(str) {
  return Buffer.from(str).toString('base64').replace(/=/g, '').replace(/\+/g, '-').replace(/\//g, '_');
}

const header = { alg: 'RS256', typ: 'JWT' };
const now = Math.floor(Date.now() / 1000);
const payload = {
  iss: key.client_email,
  scope: 'https://www.googleapis.com/auth/indexing',
  aud: 'https://oauth2.googleapis.com/token',
  exp: now + 3600,
  iat: now
};

const data = base64Url(JSON.stringify(header)) + '.' + base64Url(JSON.stringify(payload));
const sign = crypto.createSign('RSA-SHA256');
sign.update(data);
const signature = sign.sign(key.private_key, 'base64').replace(/=/g, '').replace(/\+/g, '-').replace(/\//g, '_');
const jwt = data + '.' + signature;

const postData = 'grant_type=urn%3Aietf%3Aparams%3Aoauth%3Agrant-type%3Ajwt-bearer&assertion=' + jwt;

const req = https.request('https://oauth2.googleapis.com/token', {
  method: 'POST',
  headers: {
    'Content-Type': 'application/x-www-form-urlencoded',
    'Content-Length': Buffer.byteLength(postData)
  }
}, (res) => {
  let body = '';
  res.on('data', d => body += d);
  res.on('end', () => {
    const json = JSON.parse(body);
    console.log('OAuth2 Status:', res.statusCode);
    if (json.access_token) {
      console.log('✅ Access token obtained successfully!');
      
      const notifyUrl = 'https://gnn.web.id/peneliti-indonesia-dan-jerman-temukan-8-spesies-baru-krustasea-di-laut-sulawesi-utara';
      const notifyBody = JSON.stringify({
        url: notifyUrl,
        type: 'URL_UPDATED'
      });
      
      const req2 = https.request('https://indexing.googleapis.com/v3/urlNotifications:publish', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + json.access_token,
          'Content-Length': Buffer.byteLength(notifyBody)
        }
      }, (res2) => {
        let body2 = '';
        res2.on('data', d2 => body2 += d2);
        res2.on('end', () => {
          console.log('Google Indexing API Status:', res2.statusCode);
          console.log('Response:', body2);
        });
      });
      req2.write(notifyBody);
      req2.end();
    } else {
      console.error('❌ Error getting token:', json);
    }
  });
});
req.write(postData);
req.end();
