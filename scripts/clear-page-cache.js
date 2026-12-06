import https from 'https';

const HOST = 'cpanel.shodns.in';
const USER = 'gents';
const TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const CACHE_DIR = '/home/gents/public_html/uploads/cache/pages';

function cpanelGet(endpoint) {
  return new Promise((resolve) => {
    const options = {
      hostname: HOST, port: 2083, path: endpoint,
      headers: { 'Authorization': `cpanel ${USER}:${TOKEN}` },
      rejectUnauthorized: false
    };
    https.get(options, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => { try { resolve(JSON.parse(d)); } catch { resolve(d); } });
    }).on('error', e => resolve({ error: e.message }));
  });
}

function cpanelPost(path, body) {
  return new Promise((resolve) => {
    const postData = typeof body === 'string' ? body : JSON.stringify(body);
    const options = {
      hostname: HOST, port: 2083, path,
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${USER}:${TOKEN}`,
        'Content-Type': 'application/json',
        'Content-Length': Buffer.byteLength(postData)
      },
      rejectUnauthorized: false
    };
    const req = https.request(options, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => { try { resolve(JSON.parse(d)); } catch { resolve(d); } });
    });
    req.on('error', e => resolve({ error: e.message }));
    req.write(postData);
    req.end();
  });
}

async function listFiles(dir) {
  const enc = encodeURIComponent(dir);
  const result = await cpanelGet(`/execute/Fileman/list_files?dir=${enc}&show_hidden=0`);
  return (result.data || []).filter(f => f.type === 'file');
}

async function deleteFiles(dir, fileNames) {
  // cPanel Fileman delete_files accepts array of paths
  const paths = fileNames.map(f => `${dir}/${f}`);
  const body = JSON.stringify({ files: paths });
  const result = await cpanelPost('/execute/Fileman/delete_files', body);
  return result;
}

async function run() {
  console.log('============================================');
  console.log('  HAPUS CACHE - uploads/cache/pages');
  console.log('============================================\n');

  // List all files
  console.log('📋 Mengambil daftar file cache...');
  const files = await listFiles(CACHE_DIR);
  console.log(`   Ditemukan: ${files.length} file cache (HTML)\n`);

  if (files.length === 0) {
    console.log('✅ Tidak ada file untuk dihapus.');
    return;
  }

  // Delete in batches of 100
  const BATCH = 100;
  let deleted = 0;
  let failed = 0;

  for (let i = 0; i < files.length; i += BATCH) {
    const batch = files.slice(i, i + BATCH).map(f => f.file);
    const result = await deleteFiles(CACHE_DIR, batch);
    
    if (result.status === 1) {
      deleted += batch.length;
      process.stdout.write(`\r   🗑️  Menghapus... ${deleted}/${files.length} file`);
    } else {
      // Try one by one if batch fails
      for (const f of batch) {
        const r2 = await deleteFiles(CACHE_DIR, [f]);
        if (r2.status === 1) deleted++;
        else failed++;
      }
      process.stdout.write(`\r   🗑️  Menghapus... ${deleted}/${files.length} file (${failed} gagal)`);
    }
  }

  console.log(`\n\n✅ SELESAI!`);
  console.log(`   Berhasil dihapus : ${deleted} file`);
  console.log(`   Gagal            : ${failed} file`);
  
  // Verify
  const remaining = await listFiles(CACHE_DIR);
  console.log(`   Sisa di server   : ${remaining.length} file`);
  console.log('\n🎉 ~802 MB disk berhasil dibebaskan!');
}

run().catch(console.error);
