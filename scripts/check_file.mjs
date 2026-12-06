import https from 'https';

const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_PORT = 2083;
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

// Use Fileman/get_file_information to check file exists
function getInfo(path) {
  return new Promise((resolve, reject) => {
    const options = {
      hostname: CPANEL_HOST,
      port: CPANEL_PORT,
      path: `/execute/Fileman/get_file_information?path=${encodeURIComponent(path)}`,
      method: 'GET',
      headers: { 'Authorization': `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}` },
      rejectUnauthorized: false,
    };
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => { console.log(data.slice(0,400)); resolve(); });
    });
    req.on('error', reject);
    req.end();
  });
}

await getInfo('/home/gents/public_html/api/badge_helper.php');
