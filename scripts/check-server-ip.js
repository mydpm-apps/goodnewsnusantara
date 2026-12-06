import https from 'https';

const host = 'cpanel.shodns.in';
const user = 'gents';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function getIpAndSsl() {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2083,
      path: '/execute/SSL/installed_hosts',
      method: 'GET',
      headers: { 'Authorization': `cpanel ${user}:${token}` },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => {
        try {
          resolve(JSON.parse(b));
        } catch (e) {
          resolve(b);
        }
      });
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

getIpAndSsl().then(res => {
  console.log('SSL hosts:', JSON.stringify(res, null, 2));
});
