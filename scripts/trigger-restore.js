import https from 'https';

const host = 'cpanel.shodns.in';
const user = 'gents';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function triggerViaPhpCli() {
  return new Promise((resolve) => {
    // We can run via cPanel UAPI or via local PHP CLI if installed, or via HTTP
    // Let's check cPanel API for terminal/shell or execute
    resolve();
  });
}

function testApiDirect() {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: 'gents.my.id',
      port: 443,
      path: '/api/restore-runner.php',
      method: 'GET',
      headers: {
        'Host': 'gents.my.id'
      },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve({ status: res.statusCode, body: b }));
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.setTimeout(10000, () => {
      req.destroy();
      resolve({ error: 'timeout' });
    });
    req.end();
  });
}

async function main() {
  console.log('Testing direct HTTP to gents.my.id/api/restore-runner.php...');
  const res = await testApiDirect();
  console.log('Direct HTTP result:', res);
}

main();
