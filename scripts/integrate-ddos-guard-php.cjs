const fs = require('fs');

console.log('--- Integrating DDoS Guard to PHP Entry Points ---');

// 1. public/index.php (Public portal views - 100 reqs/min, burst 180)
let indexPhp = fs.readFileSync('public/index.php', 'utf8');
if (!indexPhp.includes('ddos-guard.php')) {
  indexPhp = indexPhp.replace(
    "require_once __DIR__ . '/api/config.php';",
    "require_once __DIR__ . '/api/ddos-guard.php';\n// Layer 2 DDoS & Flood Guard (100 req/min for public browsing)\nGnnDDoSGuard::protect(100, 60, 200);\n\nrequire_once __DIR__ . '/api/config.php';"
  );
  fs.writeFileSync('public/index.php', indexPhp, 'utf8');
  console.log('public/index.php integrated with DDoS Guard');
}

// 2. public/studio/index.php (Studio & login - stricter protection 40 reqs/min, burst 80)
let studioPhp = fs.readFileSync('public/studio/index.php', 'utf8');
if (!studioPhp.includes('ddos-guard.php')) {
  studioPhp = studioPhp.replace(
    "require_once __DIR__ . '/../api/config.php';",
    "require_once __DIR__ . '/../api/ddos-guard.php';\n// Layer 2 DDoS & Brute Force Guard for Studio (40 req/min)\nGnnDDoSGuard::protect(40, 60, 90);\n\nrequire_once __DIR__ . '/../api/config.php';"
  );
  fs.writeFileSync('public/studio/index.php', studioPhp, 'utf8');
  console.log('public/studio/index.php integrated with DDoS Guard');
}

// 3. public/api/config.php (REST API endpoints - 60 reqs/min, burst 120)
let configPhp = fs.readFileSync('public/api/config.php', 'utf8');
if (!configPhp.includes('ddos-guard.php')) {
  configPhp = configPhp.replace(
    "header(\"Access-Control-Allow-Origin: *\");",
    "require_once __DIR__ . '/ddos-guard.php';\n// Layer 2 DDoS & API Scraping Guard (60 req/min for API endpoints)\nGnnDDoSGuard::protect(60, 60, 140);\n\nheader(\"Access-Control-Allow-Origin: *\");"
  );
  fs.writeFileSync('public/api/config.php', configPhp, 'utf8');
  console.log('public/api/config.php integrated with DDoS Guard');
}
