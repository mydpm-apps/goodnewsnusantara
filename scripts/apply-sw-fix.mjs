import fs from 'fs';

// 1. Read public/index.php
let content = fs.readFileSync('public/index.php', 'utf8');

// 2. Fix the SW registration conflict
const swRegisterRegex = /if \('serviceWorker' in navigator\) \{\s*window\.addEventListener\('load', function\(\) \{\s*navigator\.serviceWorker\.register\('\/sw\.js\?v=<\?= GNN_SYSTEM_VERSION \?>'\)\.then\(function\(reg\) \{[\s\S]*?\}\)\.catch\(function\(err\) \{[\s\S]*?\}\);\s*\}\);\s*\}/;

if (swRegisterRegex.test(content)) {
  console.log('Found SW registration block, removing it to prevent registration/unregistration fight...');
  content = content.replace(swRegisterRegex, `// Service Worker unregistered to avoid cache conflicts with real-time updates`);
} else {
  console.log('SW registration regex did not match directly, trying manual string replace...');
}

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('SW fix applied to public/index.php');
