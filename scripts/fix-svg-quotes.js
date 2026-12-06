import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const brokenSvg = "data:image/svg+xml;utf8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%23cccccc'/%3E%3Ccircle cx='50' cy='36' r='18' fill='%23f5f5f5'/%3E%3Cpath d='M18 90c0-18 14-30 32-30s32 12 32 30z' fill='%23f5f5f5'/%3E%3C/svg%3E";
const safeSvg = "data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20100%20100%22%3E%3Crect%20width%3D%22100%22%20height%3D%22100%22%20fill%3D%22%23cccccc%22%2F%3E%3Ccircle%20cx%3D%2250%22%20cy%3D%2236%22%20r%3D%2218%22%20fill%3D%22%23f5f5f5%22%2F%3E%3Cpath%20d%3D%22M18%2090c0-18%2014-30%2032-30s32%2012%2032%2030z%22%20fill%3D%22%23f5f5f5%22%2F%3E%3C%2Fsvg%3E";

if (content.includes(brokenSvg)) {
  content = content.replaceAll(brokenSvg, safeSvg);
  fs.writeFileSync('public/index.php', content, 'utf8');
  console.log('✅ Replaced broken SVG single-quotes with URL-encoded safe SVG!');
} else {
  console.log('⚠️ brokenSvg not found');
}
