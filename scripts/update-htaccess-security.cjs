const fs = require('fs');

let ht = fs.readFileSync('public/.htaccess', 'utf8');

const securityRules = `
  # ==============================================================
  # LAYER 1 ANTI-DDOS, BAD BOT & BUFFER OVERFLOW PROTECTION
  # ==============================================================
  # 1. Limit Maximum Request Body to 12MB (Prevents payload flood)
  LimitRequestBody 12582912

  # 2. Block Malicious Exploit Scanners & Aggressive Bad Bots
  RewriteCond %{HTTP_USER_AGENT} (sqlmap|nikto|wpscan|masscan|acunetix|dirbuster|havij|nmap|zgrab|fuzz|morfeus|netsparker) [NC]
  RewriteRule .* - [F,L]

  # 3. Block Dangerous / Unsupported HTTP Methods (Allow GET, POST, PUT, DELETE, OPTIONS, HEAD)
  RewriteCond %{REQUEST_METHOD} ^(TRACE|TRACK|CONNECT) [NC]
  RewriteRule .* - [F,L]

  # 4. Strict HTTP Security Headers
  <IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set X-XSS-Protection "1; mode=block"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
  </IfModule>
`;

if (!ht.includes('LAYER 1 ANTI-DDOS')) {
  ht = ht.replace('RewriteEngine On', 'RewriteEngine On\n' + securityRules);
  fs.writeFileSync('public/.htaccess', ht, 'utf8');
  console.log('public/.htaccess updated successfully with security rules');
} else {
  console.log('public/.htaccess already contains security rules');
}
