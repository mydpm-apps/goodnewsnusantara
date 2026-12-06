const fs = require('fs');

console.log('--- Updating types and server.ts ---');

// 1. types/studio.ts
let typesStudio = fs.readFileSync('src/types/studio.ts', 'utf8');
if (!typesStudio.includes('coverPosition?:')) {
  typesStudio = typesStudio.replace(
    'imageCredit?: string;',
    'imageCredit?: string;\n  coverPosition?: string;\n  coverZoom?: number;\n  coverOffsetX?: number;\n  coverOffsetY?: number;'
  );
  fs.writeFileSync('src/types/studio.ts', typesStudio, 'utf8');
  console.log('src/types/studio.ts updated');
}

// 2. src/App.tsx
let appTsx = fs.readFileSync('src/App.tsx', 'utf8');
if (!appTsx.includes('coverPosition?:')) {
  appTsx = appTsx.replace(
    'imageCredit?: string;',
    'imageCredit?: string;\n  coverPosition?: string;\n  coverZoom?: number;\n  coverOffsetX?: number;\n  coverOffsetY?: number;'
  );
  fs.writeFileSync('src/App.tsx', appTsx, 'utf8');
  console.log('src/App.tsx updated');
}

// 3. server.ts
let serverTs = fs.readFileSync('server.ts', 'utf8');
if (!serverTs.includes('coverPosition?:')) {
  serverTs = serverTs.replace(
    'imageCredit?: string;',
    'imageCredit?: string;\n  coverPosition?: string;\n  coverZoom?: number;\n  coverOffsetX?: number;\n  coverOffsetY?: number;'
  );
  serverTs = serverTs.replace(
    "imageCredit: row.image_credit || row.imageCredit || '',",
    "imageCredit: row.image_credit || row.imageCredit || '',\n    coverPosition: row.cover_position || row.coverPosition || '50% 50%',\n    coverZoom: typeof row.cover_zoom === 'number' ? row.cover_zoom : 1,\n    coverOffsetX: typeof row.cover_offset_x === 'number' ? row.cover_offset_x : 0,\n    coverOffsetY: typeof row.cover_offset_y === 'number' ? row.cover_offset_y : 0,"
  );
  serverTs = serverTs.replace(
    "image_credit: art.imageCredit,",
    "image_credit: art.imageCredit,\n    cover_position: art.coverPosition || '50% 50%',\n    cover_zoom: art.coverZoom || 1,\n    cover_offset_x: art.coverOffsetX || 0,\n    cover_offset_y: art.coverOffsetY || 0,"
  );
  fs.writeFileSync('server.ts', serverTs, 'utf8');
  console.log('server.ts updated');
}

// 4. public/api/news.php
let newsPhp = fs.readFileSync('public/api/news.php', 'utf8');
if (!newsPhp.includes('cover_position')) {
  newsPhp = newsPhp.replace(
    "$a['imageCredit'] = $a['image_credit'] ?? '';",
    "$a['imageCredit'] = $a['image_credit'] ?? '';\n                $a['coverPosition'] = $a['cover_position'] ?? '50% 50%';\n                $a['coverZoom'] = floatval($a['cover_zoom'] ?? 1);\n                $a['coverOffsetX'] = floatval($a['cover_offset_x'] ?? 0);\n                $a['coverOffsetY'] = floatval($a['cover_offset_y'] ?? 0);"
  );
  fs.writeFileSync('public/api/news.php', newsPhp, 'utf8');
  console.log('public/api/news.php updated');
}
