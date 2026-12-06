<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="2.0" 
                xmlns:html="http://www.w3.org/TR/REC-html40"
                xmlns:sitemap="http://www.sitemaps.org/schemas/sitemap/0.9"
                xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"
                xmlns:xsl="http://www.w3.org/1999/XSL/Transform">
  <xsl:output method="html" version="1.0" encoding="UTF-8" indent="yes"/>
  <xsl:template match="/">
    <html xmlns="http://www.w3.org/1999/xhtml" lang="id">
      <head>
        <title>XML Sitemap - Good News Nusantara</title>
        <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <style type="text/css">
          body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            color: #27272a;
            background: #f8fafc;
            margin: 0;
            padding: 24px;
          }
          .container {
            max-width: 1080px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 4px 20px -2px rgba(0,0,0,0.06);
            overflow: hidden;
            border: 1px solid #e4e4e7;
          }
          .header {
            background: #18181b;
            color: #ffffff;
            padding: 24px 32px;
          }
          .header h1 {
            margin: 0 0 6px 0;
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.5px;
          }
          .header h1 span {
            color: #ef4444;
          }
          .header p {
            margin: 0;
            color: #a1a1aa;
            font-size: 13px;
          }
          .count-badge {
            display: inline-block;
            background: #27272a;
            color: #f43f5e;
            padding: 4px 10px;
            border-radius: 9999px;
            font-weight: 700;
            font-size: 12px;
            margin-top: 8px;
          }
          table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
          }
          th {
            background: #f4f4f5;
            color: #52525b;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 12px 16px;
            text-align: left;
            border-bottom: 1px solid #e4e4e7;
          }
          td {
            padding: 12px 16px;
            border-bottom: 1px solid #f4f4f5;
            vertical-align: middle;
          }
          tr:hover td {
            background: #fef2f2;
          }
          a {
            color: #dc2626;
            text-decoration: none;
            font-weight: 600;
            word-break: break-all;
          }
          a:hover {
            text-decoration: underline;
          }
          .badge {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            background: #e4e4e7;
            color: #27272a;
          }
          .badge-prio {
            background: #fee2e2;
            color: #dc2626;
            font-weight: 700;
          }
          .thumb-cell img {
            width: 54px;
            height: 36px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #e4e4e7;
            display: block;
          }
        </style>
      </head>
      <body>
        <div class="container">
          <div class="header">
            <h1>Good News <span>Nusantara</span> - XML Sitemap</h1>
            <p>Peta situs indeks resmi untuk mesin telusur Google, Bing, &amp; Search Engine Indexer.</p>
            <div class="count-badge">
              Total URL terdaftar: <xsl:value-of select="count(sitemap:urlset/sitemap:url)"/>
            </div>
          </div>
          <table>
            <thead>
              <tr>
                <th style="width: 45px;">No</th>
                <th style="width: 60px;">Foto</th>
                <th>Alamat URL</th>
                <th style="width: 140px;">Terakhir Diperbarui</th>
                <th style="width: 80px;">Frekuensi</th>
                <th style="width: 70px;">Prioritas</th>
              </tr>
            </thead>
            <tbody>
              <xsl:for-each select="sitemap:urlset/sitemap:url">
                <tr>
                  <td><xsl:value-of select="position()"/></td>
                  <td class="thumb-cell">
                    <xsl:if test="image:image/image:loc">
                      <img src="{image:image/image:loc}" alt="{image:image/image:title}" loading="lazy"/>
                    </xsl:if>
                  </td>
                  <td>
                    <a href="{sitemap:loc}" target="_blank">
                      <xsl:value-of select="sitemap:loc"/>
                    </a>
                    <xsl:if test="image:image/image:title">
                      <div style="color: #71717a; font-size: 11px; margin-top: 2px;">
                        <xsl:value-of select="image:image/image:title"/>
                      </div>
                    </xsl:if>
                  </td>
                  <td><xsl:value-of select="substring(sitemap:lastmod, 1, 10)"/></td>
                  <td>
                    <span class="badge"><xsl:value-of select="sitemap:changefreq"/></span>
                  </td>
                  <td>
                    <span class="badge badge-prio"><xsl:value-of select="sitemap:priority"/></span>
                  </td>
                </tr>
              </xsl:for-each>
            </tbody>
          </table>
        </div>
      </body>
    </html>
  </xsl:template>
</xsl:stylesheet>
