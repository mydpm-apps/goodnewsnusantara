import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const defaultEmptyAvatar = "data:image/svg+xml;utf8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%23cccccc'/%3E%3Ccircle cx='50' cy='36' r='18' fill='%23f5f5f5'/%3E%3Cpath d='M18 90c0-18 14-30 32-30s32 12 32 30z' fill='%23f5f5f5'/%3E%3C/svg%3E";

// Replace all occurrences of the Unsplash default avatar URL
const regex = /https:\/\/images\.unsplash\.com\/photo-1534528741775-53994a69daeb\?[^'"]+/g;
const matches = content.match(regex) || [];
console.log('Found Unsplash fallback occurrences:', matches.length);

content = content.replace(regex, defaultEmptyAvatar);
fs.writeFileSync('public/index.php', content, 'utf8');
console.log('✅ Replaced all default avatar fallbacks with empty profile silhouette!');
