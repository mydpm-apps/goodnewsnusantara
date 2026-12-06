import { readFileSync } from 'fs';
import https from 'https';

const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_PORT = 2083;
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

// save_file_content requires 'file' (filename) and 'dir' and 'content' as separate params
// Try with form-encoded body
function saveFileContent(dir, filename, localPath) {
  return new Promise((resolve, reject) => {
    const content = readFileSync(localPath, 'utf8');
    
    // Build URL-encoded body
    const params = new URLSearchParams({
      dir: dir,
      file: filename,
      content: content,
    });
    const payload = params.toString();
    const payloadBuf = Buffer.from(payload, 'utf8');
    
    const options = {
      hostname: CPANEL_HOST,
      port: CPANEL_PORT,
      path: `/execute/Fileman/save_file_content`,
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}`,
        'Content-Type': 'application/x-www-form-urlencoded',
        'Content-Length': payloadBuf.length,
      },
      rejectUnauthorized: false,
    };
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => {
        console.log(`${dir}/${filename} → ${data.slice(0, 300)}`);
        try {
          const j = JSON.parse(data);
          if (j.status === 1) resolve(j);
          else reject(new Error(data.slice(0, 300)));
        } catch(e) { reject(e); }
      });
    });
    req.on('error', reject);
    req.write(payloadBuf);
    req.end();
  });
}

(async () => {
  try {
    console.log('Saving badge_helper.php...');
    await saveFileContent(
      '/home/gents/public_html/api',
      'badge_helper.php',
      'c:\\Users\\user\\antigravity\\GNN-site\\public\\api\\badge_helper.php'
    );

    console.log('\nSaving index.php...');
    await saveFileContent(
      '/home/gents/public_html',
      'index.php',
      'c:\\Users\\user\\antigravity\\GNN-site\\public\\index.php'
    );

    console.log('\n✅ Done!');
  } catch(e) {
    console.error('\n❌ Error:', e.message.slice(0, 300));
    process.exit(1);
  }
})();
