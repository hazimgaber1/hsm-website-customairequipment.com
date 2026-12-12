<?php
/**
 * HSM daily blog, drop-in for PHP websites. The ERP writes one article a day for the website; this file shows them.
 * Latest copy: https://erp.hsmglobal.ca/site-kit/hsm-blog.php
 *
 * Use, from the website's front controller (before its own 404):
 *
 *   require __DIR__ . '/hsm-blog.php';
 *   if (hsm_blog_handle($path, [
 *       'site_key' => getenv('ERP_SITE_KEY'),            // the same key the site's ERP tracking uses
 *       'base_url' => 'https://example.ca',              // no trailing slash
 *       'name'     => 'Example Company',                 // shown as the blog's and articles' publisher
 *       'render'   => function (array $meta, string $html) { ... },  // print the page in the site's own layout
 *   ])) { exit; }
 *
 * $meta has: title, description, canonical, head (extra <head> tags: canonical, Open Graph, JSON-LD, RSS link),
 * and type ('list' or 'article'). $html is the page body, wrapped in <div class="hsm-blog">, with its own small CSS.
 *
 * Pages: /blog, /blog/page/2, /blog/<slug>, /blog/feed.xml (RSS), /blog/sitemap.xml (add it to robots.txt or the
 * site's sitemap index). Articles are cached on disk for 10 minutes, and the last good copy is used if the ERP
 * can't be reached, so the blog never takes the site down.
 */

const HSM_BLOG_API = 'https://erp.hsmglobal.ca/api/blog/';
const HSM_BLOG_TTL = 600;
const HSM_BLOG_PER_PAGE = 12;

function hsm_blog_fetch(string $site_key, string $endpoint, array $query): ?array
{
    // A site key, or "domain:example.ca" for a website that has no key yet.
    $who = str_starts_with($site_key, 'domain:') ? ['domain' => substr($site_key, 7)] : ['site' => $site_key];
    $url = HSM_BLOG_API . $endpoint . '?' . http_build_query($who + $query);
    $dir = sys_get_temp_dir() . '/hsm-blog';
    $file = $dir . '/' . md5($url) . '.json';
    if (is_file($file) && filemtime($file) > time() - HSM_BLOG_TTL) {
        $data = json_decode((string) file_get_contents($file), true);
        if (is_array($data)) {
            return $data;
        }
    }
    $ctx = stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true, 'header' => "Accept: application/json\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    $status = (int) (preg_match('#^HTTP/\S+ (\d{3})#', (string) ($http_response_header[0] ?? ''), $m) ? $m[1] : 0);
    $data = is_string($body) ? json_decode($body, true) : null;
    if ($status === 200 && is_array($data) && !empty($data['ok'])) {
        @mkdir($dir, 0775, true);
        @file_put_contents($file . '.tmp', $body) !== false && @rename($file . '.tmp', $file);
        return $data;
    }
    if ($status === 404) {
        return null;
    }
    // ERP unreachable or erroring: fall back to the last good copy, however old.
    $old = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    return is_array($old) ? $old : null;
}

function hsm_blog_e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function hsm_blog_date(string $iso): string
{
    return date('F j, Y', strtotime($iso));
}

/** Newest articles, for a "From the blog" box elsewhere on the site. */
function hsm_blog_latest(string $site_key, int $n = 3): array
{
    $d = hsm_blog_fetch($site_key, 'posts', ['page' => 1, 'per' => $n]);
    return $d['posts'] ?? [];
}

function hsm_blog_css(): string
{
    return '<style>.hsm-blog{max-width:820px;margin:0 auto;padding:32px 20px 56px;line-height:1.7;overflow-wrap:break-word}.hsm-blog h1{line-height:1.2;margin:0 0 8px}'
        . '.hsm-blog .hsm-blog-meta{opacity:.7;font-size:.9em;margin:0 0 24px}.hsm-blog-list{list-style:none;padding:0;margin:0}'
        . '.hsm-blog-list li{padding:20px 0;border-bottom:1px solid rgba(127,127,127,.25)}.hsm-blog-list h2{margin:0 0 6px;font-size:1.3em;line-height:1.3}'
        . '.hsm-blog-list p{margin:6px 0}.hsm-blog-pager{display:flex;justify-content:space-between;margin-top:24px}'
        . '.hsm-blog article h2{margin-top:1.6em}.hsm-blog table{border-collapse:collapse;width:100%;margin:1em 0}'
        . '.hsm-blog th,.hsm-blog td{border:1px solid rgba(127,127,127,.35);padding:6px 10px;text-align:left}.hsm-blog .table-wrap{overflow-x:auto}'
        . '.hsm-blog-disclaimer{margin-top:2em;font-size:.9em;opacity:.8}.hsm-blog-tags{font-size:.85em;opacity:.75}</style>';
}

/** Handles the blog's addresses. Returns false for any other path so the site carries on as normal. */
function hsm_blog_handle(string $path, array $o): bool
{
    $path = '/' . trim((string) parse_url($path, PHP_URL_PATH), '/');
    if ($path !== '/blog' && !str_starts_with($path, '/blog/')) {
        return false;
    }
    $key = (string) ($o['site_key'] ?? '');
    $base = rtrim((string) ($o['base_url'] ?? ''), '/');
    $name = (string) ($o['name'] ?? '');
    $render = $o['render'];
    $rss = '<link rel="alternate" type="application/rss+xml" title="' . hsm_blog_e($name) . ' blog" href="' . $base . '/blog/feed.xml">';

    if ($path === '/blog/feed.xml' || $path === '/blog/sitemap.xml') {
        $d = hsm_blog_fetch($key, 'posts', ['page' => 1, 'per' => $path === '/blog/feed.xml' ? 30 : 1000]);
        $posts = $d['posts'] ?? [];
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=600');
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        if ($path === '/blog/sitemap.xml') {
            echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
            echo '<url><loc>' . $base . '/blog</loc>' . ($posts ? '<lastmod>' . hsm_blog_e($posts[0]['updated_at']) . '</lastmod>' : '') . '</url>';
            foreach ($posts as $p) {
                echo '<url><loc>' . $base . '/blog/' . hsm_blog_e($p['slug']) . '</loc><lastmod>' . hsm_blog_e($p['updated_at']) . '</lastmod></url>';
            }
            echo '</urlset>';
        } else {
            echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel><title>' . hsm_blog_e($name) . ' blog</title><link>' . $base . '/blog</link>'
                . '<atom:link href="' . $base . '/blog/feed.xml" rel="self" type="application/rss+xml"/><description>' . hsm_blog_e('Articles from ' . $name) . '</description>';
            foreach ($posts as $p) {
                echo '<item><title>' . hsm_blog_e($p['title']) . '</title><link>' . $base . '/blog/' . hsm_blog_e($p['slug']) . '</link><guid>' . $base . '/blog/' . hsm_blog_e($p['slug'])
                    . '</guid><pubDate>' . date(DATE_RSS, strtotime($p['published_at'])) . '</pubDate><description>' . hsm_blog_e($p['summary']) . '</description></item>';
            }
            echo '</channel></rss>';
        }
        return true;
    }

    $page = 1;
    if ($path === '/blog' || preg_match('#^/blog/page/(\d+)$#', $path, $m)) {
        $page = isset($m[1]) ? max(1, (int) $m[1]) : 1;
        $d = hsm_blog_fetch($key, 'posts', ['page' => $page, 'per' => HSM_BLOG_PER_PAGE]);
        $posts = $d['posts'] ?? [];
        if ($page > 1 && !$posts) {
            return false;
        }
        $canon = $base . '/blog' . ($page > 1 ? '/page/' . $page : '');
        $html = hsm_blog_css() . '<div class="hsm-blog"><h1>' . hsm_blog_e($o['heading'] ?? ($name . ' blog')) . '</h1>'
            . '<p class="hsm-blog-meta">Practical articles from ' . hsm_blog_e($name) . ', with a new one every day.</p>';
        if (!$posts) {
            $html .= '<p>The first article is on its way. Check back tomorrow.</p>';
        }
        $html .= '<ul class="hsm-blog-list">';
        foreach ($posts as $p) {
            $html .= '<li><h2><a href="/blog/' . hsm_blog_e($p['slug']) . '">' . hsm_blog_e($p['title']) . '</a></h2>'
                . '<div class="hsm-blog-meta" style="margin:0">' . hsm_blog_date($p['published_at']) . '</div><p>' . hsm_blog_e($p['summary']) . '</p></li>';
        }
        $html .= '</ul><nav class="hsm-blog-pager"><span>' . ($page > 1 ? '<a href="/blog' . ($page > 2 ? '/page/' . ($page - 1) : '') . '">← Newer</a>' : '') . '</span><span>'
            . (($d['total'] ?? 0) > $page * HSM_BLOG_PER_PAGE ? '<a href="/blog/page/' . ($page + 1) . '">Older →</a>' : '') . '</span></nav></div>';
        $title = ($o['heading'] ?? ($name . ' blog')) . ($page > 1 ? ' (page ' . $page . ')' : '');
        $render(['type' => 'list', 'title' => $title, 'description' => 'Practical articles from ' . $name . ', with a new one every day.', 'canonical' => $canon,
            'head' => '<link rel="canonical" href="' . hsm_blog_e($canon) . '">' . $rss], $html);
        return true;
    }

    if (!preg_match('#^/blog/([a-z0-9-]{1,120})$#', $path, $m)) {
        return false;
    }
    $d = hsm_blog_fetch($key, 'post', ['slug' => $m[1]]);
    $p = $d['post'] ?? null;
    if (!$p) {
        return false;
    }
    $canon = $base . '/blog/' . $p['slug'];
    $ld = ['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $p['title'], 'description' => $p['summary'],
        'datePublished' => $p['published_at'], 'dateModified' => $p['updated_at'], 'mainEntityOfPage' => $canon, 'wordCount' => $p['words'],
        'author' => ['@type' => 'Organization', 'name' => $name, 'url' => $base], 'publisher' => ['@type' => 'Organization', 'name' => $name, 'url' => $base],
        'keywords' => implode(', ', $p['tags'])];
    $head = '<link rel="canonical" href="' . hsm_blog_e($canon) . '">' . $rss
        . '<meta property="og:type" content="article"><meta property="og:title" content="' . hsm_blog_e($p['title']) . '">'
        . '<meta property="og:description" content="' . hsm_blog_e($p['summary']) . '"><meta property="og:url" content="' . hsm_blog_e($canon) . '">'
        . '<meta property="article:published_time" content="' . hsm_blog_e($p['published_at']) . '">'
        . '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>';
    $html = hsm_blog_css() . '<div class="hsm-blog"><p class="hsm-blog-meta"><a href="/blog">← All articles</a></p><article><h1>' . hsm_blog_e($p['title']) . '</h1>'
        . '<p class="hsm-blog-meta">' . hsm_blog_date($p['published_at']) . ' · ' . hsm_blog_e($name) . '</p>' . $p['html']
        . ($p['tags'] ? '<p class="hsm-blog-tags">' . hsm_blog_e(implode(' · ', $p['tags'])) . '</p>' : '') . '</article></div>';
    $render(['type' => 'article', 'title' => $p['title'], 'description' => $p['summary'], 'canonical' => $canon, 'head' => $head], $html);
    return true;
}

// --------------------------------------------------------------------------- Ready-made page for any website

/**
 * Serves the blog in the website's own look without touching its templates: it takes one of the site's own pages
 * (its privacy page is on every site), keeps the header, footer, styles and tracking, and swaps in the blog's title,
 * description, <head> tags and the contents of <main>. Use from a blog.php that the web server sends /blog/* to:
 *
 *   require __DIR__ . '/hsm-blog.php';
 *   hsm_blog_serve(['example.ca' => ['key' => 'hsk_...', 'name' => 'Example Company']], '/privacy.php');
 *
 * Optional 'css' per entry: extra CSS for this site (for example when its own h1 style is meant for a dark hero).
 * Several domains served by the same code each get their own entry (their own articles). A template path ending in
 * .html is read from disk; anything else is fetched from this same server (cached 10 minutes).
 */
function hsm_blog_serve(array $sites, string $template): void
{
    $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    $bare = preg_replace('/^www\./', '', $host);
    $conf = $sites[$bare] ?? reset($sites);
    $domain = isset($sites[$bare]) ? $bare : (string) array_key_first($sites);
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/blog'), PHP_URL_PATH);
    $opts = [
        'site_key' => (string) ($conf['key'] ?? '') !== '' ? (string) $conf['key'] : 'domain:' . $domain,
        'base_url' => 'https://' . $domain,
        'name' => (string) $conf['name'],
        'heading' => $conf['heading'] ?? null,
        'render' => function (array $meta, string $html) use ($template, $domain, $conf) {
            $css = (string) ($conf['css'] ?? '');
            echo hsm_blog_wrap(hsm_blog_template($template, $domain), $meta, ($css !== '' ? '<style>' . $css . '</style>' : '') . $html);
        },
    ];
    if (!hsm_blog_handle($path, $opts)) {
        http_response_code(404);
        echo hsm_blog_wrap(hsm_blog_template($template, $domain), ['title' => 'Page not found', 'description' => '', 'head' => '<meta name="robots" content="noindex">'],
            hsm_blog_css() . '<div class="hsm-blog"><h1>Page not found</h1><p>That article isn\'t here. <a href="/blog">See all articles</a>.</p></div>');
    }
}

function hsm_blog_template(string $template, string $domain): string
{
    if (str_ends_with($template, '.html')) {
        foreach ([$_SERVER['DOCUMENT_ROOT'] ?? '', __DIR__] as $root) {
            if ($root !== '' && is_file($root . $template)) {
                return (string) file_get_contents($root . $template);
            }
        }
    }
    $file = sys_get_temp_dir() . '/hsm-blog/template-' . md5($domain . $template) . '.html';
    if (is_file($file) && filemtime($file) > time() - HSM_BLOG_TTL) {
        return (string) file_get_contents($file);
    }
    $html = '';
    foreach (['http://127.0.0.1' . $template, 'https://' . $domain . $template] as $url) {
        $ctx = stream_context_create(['http' => ['timeout' => 6, 'follow_location' => 1, 'max_redirects' => 3, 'ignore_errors' => true,
            'header' => "Host: {$domain}\r\nX-Forwarded-Proto: https\r\nUser-Agent: hsm-blog-template\r\n"]]);
        $body = @file_get_contents($url, false, $ctx);
        if (is_string($body) && stripos($body, '<main') !== false) {
            $html = $body;
            break;
        }
    }
    if ($html !== '') {
        @mkdir(dirname($file), 0775, true);
        @file_put_contents($file, $html);
        return $html;
    }
    return is_file($file) ? (string) file_get_contents($file) : '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title></title></head><body><main></main></body></html>';
}

/** The site's page with the blog's title, description, head tags and <main> contents swapped in. */
function hsm_blog_wrap(string $page, array $meta, string $html): string
{
    $t = hsm_blog_e($meta['title']);
    $d = hsm_blog_e($meta['description'] ?? '');
    // Tags that described the template page.
    $page = preg_replace([
        '#<link[^>]+rel=["\']?(canonical|alternate)["\']?[^>]*>\s*#i',
        '#<meta[^>]+(property|name)=["\']?(og:|twitter:|robots|description)[^>]*>\s*#i',
        '#<script[^>]+application/ld\+json[^>]*>.*?</script>\s*#is',
        // The template page's breadcrumb trail ("Home / Privacy policy").
        '#<nav\b[^>]*(?:aria-label=["\']?breadcrumb|class=["\'][^"\']*(?:breadcrumb|crumbs))[^>]*>.*?</nav>\s*#is',
    ], '', $page);
    $page = preg_replace('#<title>.*?</title>#is', '<title>' . str_replace('$', '\$', $t) . '</title>', $page, 1, $n);
    $head = ($n ? '' : '<title>' . $t . '</title>') . ($d !== '' ? '<meta name="description" content="' . $d . '">' : '') . ($meta['head'] ?? '');
    $page = preg_replace('#</head>#i', str_replace('$', '\$', $head) . '</head>', $page, 1);
    return (string) preg_replace_callback('#(<main\b[^>]*>).*</main>#is', fn($m) => $m[1] . $html . '</main>', $page, 1);
}
