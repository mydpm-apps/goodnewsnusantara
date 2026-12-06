const fs = require('fs');

console.log('--- Updating public/index.php & App.tsx for dynamic object-position ---');

// 1. public/index.php card-cover styling
let indexPhp = fs.readFileSync('public/index.php', 'utf8');

// Replace card-cover img default center if inline style or data-attribute is provided
indexPhp = indexPhp.replace(
  'object-position: center !important;',
  'object-position: var(--cover-pos, center);'
);

// Detail article featured image
indexPhp = indexPhp.replace(
  'class="w-full h-auto max-h-[500px] object-cover">',
  'style="object-position: <?= htmlspecialchars($article[\'cover_position\'] ?? \'50% 50%\') ?>;" class="w-full h-auto max-h-[500px] object-cover">'
);

// Featured article image on homepage
indexPhp = indexPhp.replace(
  'class="w-full h-full object-cover group-hover:scale-103 transition duration-500">',
  'style="object-position: <?= htmlspecialchars($featuredArticle[\'cover_position\'] ?? \'50% 50%\') ?>;" class="w-full h-full object-cover group-hover:scale-103 transition duration-500">'
);

// List articles in feed
indexPhp = indexPhp.replace(
  'class="w-full h-full object-cover group-hover:scale-105 transition duration-300">',
  'style="object-position: <?= htmlspecialchars($art[\'cover_position\'] ?? \'50% 50%\') ?>;" class="w-full h-full object-cover group-hover:scale-105 transition duration-300">'
);

fs.writeFileSync('public/index.php', indexPhp, 'utf8');
console.log('public/index.php updated with dynamic cover position');

// 2. src/App.tsx
let appTsx = fs.readFileSync('src/App.tsx', 'utf8');

// Detail article view in React
appTsx = appTsx.replace(
  `                  src={detailArticle.image}
                  alt={detailArticle.title}
                  className="w-full h-full object-cover"`,
  `                  src={detailArticle.image}
                  alt={detailArticle.title}
                  style={{ objectPosition: detailArticle.coverPosition || '50% 50%' }}
                  className="w-full h-full object-cover"`
);

// Featured article view in React
appTsx = appTsx.replace(
  `                      src={featuredArticle.image}
                      alt={featuredArticle.title}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700 ease-out"`,
  `                      src={featuredArticle.image}
                      alt={featuredArticle.title}
                      style={{ objectPosition: featuredArticle.coverPosition || '50% 50%' }}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-700 ease-out"`
);

// Feed article list in React
appTsx = appTsx.replace(
  `                            src={art.image}
                            alt=""
                            className="w-full h-full object-cover group-hover:scale-105 transition-transform"`,
  `                            src={art.image}
                            alt=""
                            style={{ objectPosition: art.coverPosition || '50% 50%' }}
                            className="w-full h-full object-cover group-hover:scale-105 transition-transform"`
);

fs.writeFileSync('src/App.tsx', appTsx, 'utf8');
console.log('src/App.tsx updated with dynamic cover position');
