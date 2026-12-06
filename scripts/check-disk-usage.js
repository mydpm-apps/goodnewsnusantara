import https from 'https';

const HOST = 'cpanel.shodns.in';
const USER = 'gents';
const TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function cpanelGet(endpoint) {
  return new Promise((resolve) => {
    const options = {
      hostname: HOST,
      port: 2083,
      path: endpoint,
      headers: { 'Authorization': `cpanel ${USER}:${TOKEN}` },
      rejectUnauthorized: false
    };
    https.get(options, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => {
        try { resolve(JSON.parse(d)); } catch { resolve(d); }
      });
    }).on('error', e => resolve({ error: e.message }));
  });
}

async function listFiles(dir) {
  const enc = encodeURIComponent(dir);
  const result = await cpanelGet(`/execute/Fileman/list_files?dir=${enc}&show_hidden=0`);
  return result.data || [];
}

async function checkDir(dir, label) {
  const items = await listFiles(dir);
  const files = items.filter(f => f.type === 'file');
  const dirs = items.filter(f => f.type === 'dir');
  
  let totalBytes = 0;
  files.forEach(f => { totalBytes += parseInt(f.size) || 0; });
  
  console.log(`\n📁 ${label} (${dir})`);
  console.log(`   ${files.length} file, ${dirs.length} subfolder | Total file: ${(totalBytes/1024/1024).toFixed(1)} MB`);
  
  // Show top 5 biggest files
  const sorted = files.sort((a, b) => parseInt(b.size) - parseInt(a.size)).slice(0, 5);
  sorted.forEach(f => {
    if (parseInt(f.size) > 100000) {
      console.log(`   📄 ${f.humansize}\t${f.file}`);
    }
  });
  
  return { files: files.length, dirs: dirs.length, bytes: totalBytes, subdirs: dirs };
}

async function run() {
  console.log('============================================');
  console.log('  ANALISIS PENGGUNAAN DISK - gents.my.id');
  console.log('============================================\n');

  const root = await checkDir('/home/gents/public_html', 'public_html (root)');
  const covers = await checkDir('/home/gents/public_html/uploads/covers', 'uploads/covers');
  const cache = await checkDir('/home/gents/public_html/uploads/cache', 'uploads/cache');
  
  // Check if gentsight has big files
  const gs = await checkDir('/home/gents/public_html/gentsight', 'gentsight');
  
  // Check cache subdirs
  const cacheItems = await listFiles('/home/gents/public_html/uploads/cache');
  for (const d of cacheItems.filter(f => f.type === 'dir')) {
    await checkDir('/home/gents/public_html/uploads/cache/' + d.file, 'uploads/cache/' + d.file);
  }
  
  console.log('\n============================================');
  console.log('  RINGKASAN TEMUAN');
  console.log('============================================');
  console.log(`covers: ${covers.files} file`);
  console.log(`\n⚠️  Besar kemungkinan 866 MB ada di folder uploads/covers atau cache.`);
  console.log(`    Total covers yang terhitung: ${(covers.bytes/1024/1024).toFixed(1)} MB`);
}

run();
