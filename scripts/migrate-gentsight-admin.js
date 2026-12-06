import fs from 'fs';
import path from 'path';

// 1. Copy subfiles dari public/gentsight/admin ke public/gentsight/
const adminDir = 'public/gentsight/admin';
const targetDir = 'public/gentsight';

const filesToMove = [
  'proyek-baru.php',
  'proyek-detail.php',
  'keuangan-dompet-baru.php',
  'keuangan-transaksi-baru.php',
  'users-edit.php'
];

for (const f of filesToMove) {
  const src = path.join(adminDir, f);
  const dest = path.join(targetDir, f);
  if (fs.existsSync(src)) {
    let code = fs.readFileSync(src, 'utf8');
    // ganti require_once __DIR__ . '/../includes/
    code = code.replace(/__DIR__\s*\.\s*['"]\/..\/includes\//g, "__DIR__ . '/includes/");
    // ganti header location index.php
    code = code.replace(/header\(["']Location:\s*index\.php/g, 'header("Location: /gentsight/index.php');
    code = code.replace(/header\(["']Location:\s*proyek-detail\.php/g, 'header("Location: /gentsight/proyek-detail.php');
    fs.writeFileSync(dest, code);
    console.log(`Copied & updated: ${f}`);
  }
}
