import https from 'https';

const host = 'cpanel.shodns.in';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function testConnection(authHeader) {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2083,
      path: '/execute/Variables/get_user_information',
      method: 'GET',
      headers: {
        'Authorization': authHeader
      },
      rejectUnauthorized: false
    }, (res) => {
      let body = '';
      res.on('data', chunk => body += chunk);
      res.on('end', () => {
        resolve({ status: res.statusCode, body });
      });
    });

    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

async function main() {
  console.log('Testing cpanel user:token...');
  // Let's test with cpanel token direct
  let res1 = await testConnection(`cpanel ${token}`);
  console.log('Result cpanel token:', res1);

  // If token has format USER:TOKEN, or needs username
  // Let's also check whoami or whm api
}

main();
