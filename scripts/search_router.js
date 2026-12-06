// scripts/search_router.js
import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');
const lines = content.split('\n');

for (let i = 0; i < lines.length; i++) {
  if (lines[i].includes("viewParam = 'author'") || lines[i].includes("case 'profil':") || lines[i].includes("'/profil/'") || lines[i].includes("'/u/'")) {
    console.log((i+1) + ': ' + lines[i].trim().substring(0, 120));
  }
}
