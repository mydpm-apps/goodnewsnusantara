import fs from 'fs';
const content = fs.readFileSync('public/api/feeds.php', 'utf8');

// Check upload limits and video handling in public/api/feeds.php
const pos = content.indexOf('video_file');
console.log(content.slice(Math.max(0, pos - 200), pos + 1000));
