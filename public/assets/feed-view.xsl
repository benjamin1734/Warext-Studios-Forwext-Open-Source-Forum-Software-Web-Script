<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0"
    xmlns:xsl="http://www.w3.org/1999/XSL/Transform"
    xmlns:atom="http://www.w3.org/2005/Atom"
    exclude-result-prefixes="atom">
    <xsl:output method="html" encoding="UTF-8" doctype-system="about:legacy-compat" />

    <xsl:template match="/rss/channel">
        <html lang="tr">
            <head>
                <meta charset="utf-8" />
                <meta name="viewport" content="width=device-width, initial-scale=1" />
                <title><xsl:value-of select="title" /> · Forwext akışı</title>
                <style>
                    :root{color-scheme:light;--ink:#173326;--muted:#62756b;--line:#dce8df;--paper:#f1f6f3;--panel:#fff;--green:#138957;--deep:#0e2b20}
                    *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif}
                    .shell{width:min(100% - 32px,900px);margin:40px auto 64px}.masthead{overflow:hidden;position:relative;padding:34px clamp(22px,5vw,48px);border-radius:18px;background:linear-gradient(118deg,#0d2a1f,#174b35);color:#fff}
                    .masthead:after{content:"";position:absolute;width:310px;height:310px;right:-75px;top:-190px;border:42px solid #ffffff0c;border-radius:50%;pointer-events:none}
                    .brand{display:flex;align-items:center;gap:11px;margin-bottom:24px;font-weight:800}.mark{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:#15945c;color:white;font-size:19px}
                    .eyebrow{margin:0 0 5px;color:#8cdbaf;font-size:12px;font-weight:800;letter-spacing:.09em;text-transform:uppercase}.masthead h1{margin:0;font-size:clamp(27px,5vw,39px);line-height:1.15;letter-spacing:-.035em}.masthead p{max-width:620px;margin:10px 0 0;color:#d1e1d7}
                    .feed-meta{display:flex;flex-wrap:wrap;gap:8px 18px;margin-top:23px;color:#d1e1d7;font-size:13px}.feed-meta strong{color:#fff}
                    .entries{display:grid;gap:12px;margin-top:20px}.entry,.empty{padding:20px 22px;border:1px solid var(--line);border-radius:13px;background:var(--panel);box-shadow:0 8px 24px #183a2510}
                    .entry h2{margin:0;font-size:19px;line-height:1.35;letter-spacing:-.015em}.entry h2 a{color:var(--ink);text-decoration:none}.entry h2 a:hover{text-decoration:underline;text-decoration-color:var(--green);text-underline-offset:4px}
                    .entry p{margin:9px 0 0;color:#43594d;overflow-wrap:anywhere}.entry time{display:block;margin-top:12px;color:var(--muted);font-size:12px}
                    .empty{padding:30px;text-align:center;color:var(--muted)}.footer{display:flex;justify-content:space-between;gap:12px;margin-top:20px;color:var(--muted);font-size:12px}.footer a{color:var(--green);font-weight:700}
                    @media(max-width:560px){.shell{width:calc(100% - 20px);margin:10px auto 30px}.masthead{padding:25px 20px;border-radius:13px}.brand{margin-bottom:18px}.entry,.empty{padding:16px}.entry h2{font-size:17px}.footer{flex-direction:column}}
                </style>
            </head>
            <body>
                <main class="shell">
                    <header class="masthead">
                        <div class="brand"><span class="mark" aria-hidden="true">F</span><span>Forwext</span></div>
                        <p class="eyebrow">Topluluk akışı · RSS 2.0</p>
                        <h1><xsl:value-of select="title" /></h1>
                        <p><xsl:value-of select="description" /></p>
                        <div class="feed-meta"><span><strong><xsl:value-of select="count(item)" /></strong> herkese açık içerik</span><span>Akış okuyucularına da eklenebilir</span></div>
                    </header>
                    <section class="entries" aria-label="Son içerikler">
                        <xsl:choose>
                            <xsl:when test="item">
                                <xsl:for-each select="item">
                                    <article class="entry">
                                        <h2><a><xsl:attribute name="href"><xsl:value-of select="link" /></xsl:attribute><xsl:value-of select="title" /></a></h2>
                                        <p><xsl:value-of select="description" /></p>
                                        <time><xsl:value-of select="pubDate" /></time>
                                    </article>
                                </xsl:for-each>
                            </xsl:when>
                            <xsl:otherwise><div class="empty">Akışta henüz herkese açık içerik yok.</div></xsl:otherwise>
                        </xsl:choose>
                    </section>
                    <footer class="footer"><span>Forwext topluluk akışı</span><a><xsl:attribute name="href"><xsl:value-of select="link" /></xsl:attribute>Ana sayfaya dön</a></footer>
                </main>
            </body>
        </html>
    </xsl:template>

    <xsl:template match="/atom:feed">
        <html lang="tr">
            <head>
                <meta charset="utf-8" />
                <meta name="viewport" content="width=device-width, initial-scale=1" />
                <title><xsl:value-of select="atom:title" /> · Forwext akışı</title>
                <style>
                    :root{color-scheme:light;--ink:#173326;--muted:#62756b;--line:#dce8df;--paper:#f1f6f3;--panel:#fff;--green:#138957}
                    *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:16px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif}.shell{width:min(100% - 32px,900px);margin:40px auto 64px}
                    .masthead{padding:34px clamp(22px,5vw,48px);border-radius:18px;background:linear-gradient(118deg,#0d2a1f,#174b35);color:#fff}.brand{display:flex;align-items:center;gap:11px;margin-bottom:24px;font-weight:800}.mark{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:#15945c;font-size:19px}
                    .eyebrow{margin:0 0 5px;color:#8cdbaf;font-size:12px;font-weight:800;letter-spacing:.09em;text-transform:uppercase}.masthead h1{margin:0;font-size:clamp(27px,5vw,39px);line-height:1.15}.masthead p{margin:10px 0 0;color:#d1e1d7}.meta{margin-top:18px;color:#d1e1d7;font-size:13px}
                    .entries{display:grid;gap:12px;margin-top:20px}.entry,.empty{padding:20px 22px;border:1px solid var(--line);border-radius:13px;background:var(--panel);box-shadow:0 8px 24px #183a2510}.entry h2{margin:0;font-size:19px;line-height:1.35}.entry h2 a{color:var(--ink);text-decoration:none}.entry h2 a:hover{text-decoration:underline;text-decoration-color:var(--green);text-underline-offset:4px}.entry p{margin:9px 0 0;color:#43594d;overflow-wrap:anywhere}.entry time{display:block;margin-top:12px;color:var(--muted);font-size:12px}.empty{padding:30px;text-align:center;color:var(--muted)}.footer{margin-top:20px;color:var(--muted);font-size:12px}
                    @media(max-width:560px){.shell{width:calc(100% - 20px);margin:10px auto 30px}.masthead{padding:25px 20px;border-radius:13px}.entry,.empty{padding:16px}.entry h2{font-size:17px}}
                </style>
            </head>
            <body>
                <main class="shell">
                    <header class="masthead"><div class="brand"><span class="mark" aria-hidden="true">F</span><span>Forwext</span></div>
                        <p class="eyebrow">Topluluk akışı · Atom</p><h1><xsl:value-of select="atom:title" /></h1>
                        <p>Son herkese açık topluluk içerikleri</p><div class="meta"><xsl:value-of select="count(atom:entry)" /> içerik · Akış okuyucularına da eklenebilir</div>
                    </header>
                    <section class="entries" aria-label="Son içerikler">
                        <xsl:choose>
                            <xsl:when test="atom:entry"><xsl:for-each select="atom:entry">
                                <article class="entry"><h2><a><xsl:attribute name="href"><xsl:value-of select="atom:link[1]/@href" /></xsl:attribute><xsl:value-of select="atom:title" /></a></h2>
                                    <p><xsl:value-of select="atom:summary" /></p><time><xsl:value-of select="atom:updated" /></time></article>
                            </xsl:for-each></xsl:when>
                            <xsl:otherwise><div class="empty">Akışta henüz herkese açık içerik yok.</div></xsl:otherwise>
                        </xsl:choose>
                    </section>
                    <footer class="footer">Forwext topluluk akışı · <a><xsl:attribute name="href"><xsl:value-of select="atom:link[1]/@href" /></xsl:attribute>Ana sayfaya dön</a></footer>
                </main>
            </body>
        </html>
    </xsl:template>
</xsl:stylesheet>
