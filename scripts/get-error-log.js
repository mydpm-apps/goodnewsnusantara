import https from 'https';

const host = 'cpanel.shodns.in';
const user = 'gents';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function getErrorLogs() {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2083,
      path: '/execute/Stats/last_visitors?domain=gents.my.id',
      method: 'GET',
      headers: { 'Authorization': `cpanel ${user}:${token}` },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve(b));
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

function getPhpErrorLog() {
  return new Promise((resolve) => {
    const params = new URLSearchParams({
      dir: '/home/gents/public_html',
      file: 'error_log'
    }).toString();

    const req = https.request({
      hostname: host,
      port: 2083,
      path: `/execute/Fileman/get_file_content?${params}`,
      method: 'GET',
      headers: { 'Authorization': `cpanel ${user}:${token}` },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve(b));
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

async function main() {
  console.log('Fetching error_log from /home/gents/public_html...');
  const log = await getPhpErrorLog();
  try {
    const parsed = JSON.parse(log);
    console.log('Error log content:\n', parsed.data?.content?.slice(-1500) || parsed);
  } catch (e) {
    console.log(log.slice(-1500));
  }
}

main();
