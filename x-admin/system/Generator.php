<?php
/**
 * X-admin v0.1.6 静态 HTML 生成器
 *
 * 将后台内容渲染为主题模板并写入站点根目录，
 * 前端由 Nginx/Apache 直出静态 HTML，完全不经过 PHP。
 *
 * 支持全量生成与智能增量生成：
 * - generateAll()             全量重建
 * - generateContent($id)      发布/更新单篇时增量生成（文章页+所属分类+标签+首页+索引+RSS+Sitemap）
 * - deleteContent($row)       删除内容时清理静态文件并重建受影响的列表页
 * - generateSearchIndex()     生成 search-index.json 供前端纯静态检索
 */

class StaticGenerator
{
    private $theme;
    private $themePath;
    private $site;
    private $nav;
    private $perPage;
    private $assetsDir;
    /** 分类/作者查询缓存（全量生成时避免每篇文章重复查库，消除 N+1） */
    private $catCache = [];
    private $authorCache = [];
    public  $log = [];

    public function __construct()
    {
        $this->theme    = setting('theme', DEFAULT_THEME) ?: DEFAULT_THEME;
        $this->themePath = THEMES_PATH . '/' . $this->theme;
        $this->perPage  = max(1, (int)(setting('posts_per_page', 10) ?: 10));
        $this->site = [
            'title'       => setting('site_title', 'X-admin'),
            'description' => setting('site_description', ''),
            'keywords'    => setting('site_keywords', ''),
            'url'         => rtrim(setting('site_url', SITE_URL) ?: SITE_URL, '/'),
            'icp'         => setting('site_icp', ''),
            'footer'      => setting('site_footer', ''),
            'status'      => (int)setting('site_status', 1),
            'version'     => XA_VERSION,
            'links'       => $this->links(),
        ];
        $this->nav = $this->buildNav();
        $this->assetsDir = CONTENT_PATH . '/assets/' . $this->theme;
    }

    /** 一次性全量生成（每个子方法独立 try-catch，一个失败不中断其余） */
    public function generateAll()
    {
        $this->prepareDirs();
        $this->copyAssets();
        hook()->fire('static.before', ['scope' => 'all']);

        $safe = function(callable $fn, string $label) {
            try { $fn(); } catch (Throwable $e) { $this->log[] = "[skip] $label: " . $e->getMessage(); }
        };

        $safe(fn() => $this->generateIndex(),       'generateIndex');
        $safe(fn() => $this->generateCategories(),   'generateCategories');
        $safe(fn() => $this->generateTags(),         'generateTags');
        $safe(fn() => $this->generateArticles(),    'generateArticles');
        $safe(fn() => $this->generatePages(),        'generatePages');
        $safe(fn() => $this->generateSitemap(),      'generateSitemap');
        $safe(fn() => $this->generateRss(),          'generateRss');
        $safe(fn() => $this->generateRobots(),       'generateRobots');
        $safe(fn() => $this->generateSearchIndex(),  'generateSearchIndex');
        $safe(fn() => $this->generateSearch(),       'generateSearch');
        $safe(fn() => $this->generate404(),          'generate404');

        hook()->fire('static.after', ['scope' => 'all', 'log' => &$this->log]);
        return $this->log;
    }

    /** 准备输出目录 */
    private function prepareDirs()
    {
        $dirs = [
            CONTENT_PATH,
            CONTENT_PATH . '/article',
            CONTENT_PATH . '/category',
            CONTENT_PATH . '/tag',
            CONTENT_PATH . '/page',
            CONTENT_PATH . '/assets',
            $this->assetsDir,
        ];
        foreach ($dirs as $d) {
            if (!is_dir($d)) @mkdir($d, 0755, true);
        }
    }

    /** 拷贝主题资源（css/js/img）到静态目录 */
    private function copyAssets()
    {
        foreach (['style.css', 'js', 'img', 'fonts'] as $res) {
            $src = $this->themePath . '/' . $res;
            if (!file_exists($src)) continue;
            $dst = $this->assetsDir . '/' . $res;
            if (is_dir($src)) {
                if (is_dir($dst)) rrmdir($dst);
                rcopy($src, $dst);
            } else {
                @copy($src, $dst);
            }
        }
    }

    /** 加载主题 functions.php（仅一次，避免重复声明/重复注册钩子） */
    private static $themeFnLoaded = false;
    private function loadThemeFunctions()
    {
        if (self::$themeFnLoaded) return;
        self::$themeFnLoaded = true;
        $f = $this->themePath . '/functions.php';
        if (is_file($f)) include $f;
    }

    /** 渲染主题模板
     * @param string $tpl 模板文件名
     * @param array $vars 模板变量
     * @param int $depth 页面相对站点根目录的深度（0=根, 1=一级子目录）
     */
    private function render($tpl, array $vars = [], $depth = 0)
    {
        $this->loadThemeFunctions();
        // 相对路径基础：根页面用 '.'，子目录页面用 '..'、'../..' 等
        $base = $depth === 0 ? '.' : str_repeat('../', $depth - 1) . '..';
        $vars['site'] = array_merge($this->site, ['url' => $base]);
        // 渲染导航菜单的最终 URL（相对路径）—— 独立方法，避免循环变量污染模板作用域
        $vars['nav'] = $this->renderNav($base);
        $vars['theme'] = $this->theme;
        $vars['assets'] = $base . '/assets/' . $this->theme;
        $vars['year'] = date('Y');
        // 模板辅助类（暴露为 $t）—— 使用相对路径，静态 HTML 不依赖域名
        $XA = new XATplHelpers($base, $this->nav, $this->theme);
        $vars['t'] = $XA;

        // 头尾分离
        $header = $this->themePath . '/header.php';
        $footer = $this->themePath . '/footer.php';
        $body   = $this->themePath . '/' . $tpl;

        if (!is_file($body)) {
            // 回退到通用 list/single
            if (in_array($tpl, ['category.php', 'tag.php'])) $body = $this->themePath . '/list.php';
            elseif (in_array($tpl, ['article.php', 'page.php'])) $body = $this->themePath . '/single.php';
            if (!is_file($body)) $body = $this->themePath . '/404.php';
        }

        ob_start();
        try {
            extract($vars, EXTR_SKIP);
            if (is_file($header)) include $header;
            include $body;
            if (is_file($footer)) include $footer;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        $html = ob_get_clean();

        // 插件可对最终 HTML 做过滤
        $html = hook()->filter('static.html', $html, $tpl, $vars);

        if (HTML_MINIFY) {
            // 先保护空白敏感区域（代码块/多行文本/脚本/样式），否则正则压缩会破坏 pre 代码块格式
            $protected = [];
            $html = preg_replace_callback('/<(pre|textarea|script|style)\b.*?<\/\1>/is', function ($m) use (&$protected) {
                $protected[] = $m[0];
                return "\x00XA_KEEP" . (count($protected) - 1) . "\x00";
            }, $html);
            $html = preg_replace('/<!--(?!\[if).*?-->/s', '', $html);
            $html = preg_replace('/\s{2,}/', ' ', $html);
            $html = preg_replace('/>\s+</', '><', $html);
            $html = trim($html);
            // 还原保护区
            $html = preg_replace_callback('/\x00XA_KEEP(\d+)\x00/', function ($m) use ($protected) {
                return $protected[(int)$m[1]];
            }, $html);
        }
        return $html;
    }

    /** 将导航菜单项的 url 渲染为相对路径（独立方法隔离作用域，避免与模板变量冲突） */
    private function renderNav($base)
    {
        $nav = [];
        foreach ($this->nav as $n) {
            $u = $n['url'] ?? '';
            if ($u === '' || $u === '/') {
                $final = $base . '/';
            } elseif (preg_match('#^https?://#i', $u)) {
                $final = $u;  // 外部链接，原样使用
            } else {
                $final = $base . '/' . ltrim($u, '/');  // 内部路径，拼接相对基础
            }
            $n['url'] = $final;
            $nav[] = $n;
        }
        return $nav;
    }

    /** 写文件 */
    private function writeFile($path, $content)
    {
        $dir = dirname($path);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        file_put_contents($path, $content, LOCK_EX);
        $this->log[] = str_replace(WEB_ROOT, '', $path);
    }

    /** 构建导航：优先读取 menus 表，为空回退到分类（兼容旧安装） */
    private function buildNav()
    {
        // 优先：自定义导航菜单
        try {
            $menus = db()->all("SELECT id,name,url,target,parent_id,sort,status FROM menus WHERE status=1 ORDER BY sort ASC, id ASC");
            if ($menus) return $menus;
        } catch (Throwable $e) { /* menus 表未建则回退 */ }
        // 回退：从分类生成导航
        $cats = db()->all("SELECT * FROM categories ORDER BY sort ASC, id ASC");
        $nav = [];
        foreach ($cats as $c) {
            $nav[] = [
                'id'        => (int)$c['id'],
                'name'      => $c['name'],
                'url'       => 'category/' . $c['slug'] . '.html',
                'target'    => '_self',
                'parent_id' => 0,
                'sort'      => (int)$c['sort'],
                'status'    => 1,
            ];
        }
        return $nav;
    }

    /** 友情链接 */
    private function links()
    {
        return db()->all("SELECT * FROM links WHERE status=1 ORDER BY sort ASC, id ASC");
    }

    /** 首页（含分页） */
    public function generateIndex()
    {
        $total = db()->count('contents', "type='article' AND status='published'");
        $pages = max(1, (int)ceil($total / $this->perPage));
        for ($p = 1; $p <= $pages; $p++) {
            $offset = ($p - 1) * $this->perPage;
            $items = db()->all(
                "SELECT c.*, cat.name AS cat_name, cat.slug AS cat_slug
                 FROM contents c LEFT JOIN categories cat ON cat.id=c.category_id
                 WHERE c.type='article' AND c.status='published'
                 ORDER BY c.sort ASC, c.published_at DESC, c.id DESC
                 LIMIT :lim OFFSET :off",
                [':lim' => $this->perPage, ':off' => $offset]
            );
            $items = $this->attachTags($items);
            $vars = [
                'title'   => $this->site['title'] . ($p > 1 ? ' - 第' . $p . '页' : ''),
                'items'   => $items,
                'page'    => $p,
                'pages'   => $pages,
                'type'    => 'index',
            ];
            $html = $this->render('index.php', $vars);
            $file = $p == 1 ? CONTENT_PATH . '/index.html' : CONTENT_PATH . '/index-' . $p . '.html';
            $this->writeFile($file, $html);
        }
        // 清理多余分页文件（文章数减少时旧分页不再需要）
        $this->cleanPagination(CONTENT_PATH, 'index', $pages);
        return $this->log;
    }

    /** 清理多余的分页文件（前缀匹配，保留 1..$pages 页） */
    private function cleanPagination($dir, $prefix, $pages)
    {
        if (!is_dir($dir)) return;
        foreach (glob($dir . '/' . $prefix . '-*.html') as $f) {
            // 从文件名提取页码
            if (preg_match('#/' . preg_quote($prefix, '#') . '-(\d+)\.html$#', $f, $m)) {
                if ((int)$m[1] > $pages) @unlink($f);
            }
        }
    }

    /** 分类列表页 */
    public function generateCategories($onlyId = null)
    {
        $w = $onlyId ? " AND id=" . (int)$onlyId : "";
        $cats = db()->all("SELECT * FROM categories WHERE 1=1" . $w);
        foreach ($cats as $cat) {
            $total = db()->count('contents', "type='article' AND status='published' AND category_id=:cid", [':cid' => $cat['id']]);
            $pages = max(1, (int)ceil($total / $this->perPage));
            for ($p = 1; $p <= $pages; $p++) {
                $offset = ($p - 1) * $this->perPage;
                $items = db()->all(
                    "SELECT c.*, cat.name AS cat_name, cat.slug AS cat_slug
                     FROM contents c LEFT JOIN categories cat ON cat.id=c.category_id
                     WHERE c.type='article' AND c.status='published' AND c.category_id=:cid
                     ORDER BY c.sort ASC, c.published_at DESC, c.id DESC
                     LIMIT :lim OFFSET :off",
                    [':cid' => $cat['id'], ':lim' => $this->perPage, ':off' => $offset]
                );
                $items = $this->attachTags($items);
                $vars = [
                    'title'   => $cat['name'] . ($p > 1 ? ' - 第' . $p . '页' : ''),
                    'category'=> $cat,
                    'items'   => $items,
                    'page'    => $p,
                    'pages'   => $pages,
                    'type'    => 'category',
                ];
                $html = $this->render('category.php', $vars, 1);
                $file = $p == 1
                    ? CONTENT_PATH . '/category/' . $cat['slug'] . '.html'
                    : CONTENT_PATH . '/category/' . $cat['slug'] . '-' . $p . '.html';
                $this->writeFile($file, $html);
            }
            // 清理该分类的多余分页
            $this->cleanPagination(CONTENT_PATH . '/category', $cat['slug'], $pages);
        }
        return $this->log;
    }

    /** 标签列表页 */
    public function generateTags($onlyId = null)
    {
        $w = $onlyId ? " AND id=" . (int)$onlyId : "";
        $tags = db()->all("SELECT * FROM tags WHERE 1=1" . $w);
        foreach ($tags as $tag) {
            $total = db()->val("SELECT COUNT(*) FROM content_tags ct JOIN contents c ON c.id=ct.content_id WHERE ct.tag_id=:tid AND c.type='article' AND c.status='published'", [':tid' => $tag['id']]);
            $pages = max(1, (int)ceil((int)$total / $this->perPage));
            for ($p = 1; $p <= $pages; $p++) {
                $offset = ($p - 1) * $this->perPage;
                $items = db()->all(
                    "SELECT c.*, cat.name AS cat_name, cat.slug AS cat_slug
                     FROM contents c
                     JOIN content_tags ct ON ct.content_id=c.id
                     LEFT JOIN categories cat ON cat.id=c.category_id
                     WHERE ct.tag_id=:tid AND c.type='article' AND c.status='published'
                     ORDER BY c.published_at DESC, c.id DESC
                     LIMIT :lim OFFSET :off",
                    [':tid' => $tag['id'], ':lim' => $this->perPage, ':off' => $offset]
                );
                $items = $this->attachTags($items);
                $vars = [
                    'title' => '标签：' . $tag['name'] . ($p > 1 ? ' - 第' . $p . '页' : ''),
                    'tag'   => $tag,
                    'items' => $items,
                    'page'  => $p,
                    'pages' => $pages,
                    'type'  => 'tag',
                ];
                $html = $this->render('tag.php', $vars, 1);
                $file = $p == 1
                    ? CONTENT_PATH . '/tag/' . $tag['slug'] . '.html'
                    : CONTENT_PATH . '/tag/' . $tag['slug'] . '-' . $p . '.html';
                $this->writeFile($file, $html);
            }
            // 清理该标签的多余分页
            $this->cleanPagination(CONTENT_PATH . '/tag', $tag['slug'], $pages);
        }
        return $this->log;
    }

    /** 文章页 */
    public function generateArticles($onlyId = null)
    {
        $w = $onlyId ? " AND id=" . (int)$onlyId : "";
        $rows = db()->all("SELECT * FROM contents WHERE type='article'" . $w);
        foreach ($rows as $row) {
            if ($row['status'] !== 'published') continue;
            $this->writeSingle($row, 'article');
        }
        return $this->log;
    }

    /** 单页 */
    public function generatePages($onlyId = null)
    {
        $w = $onlyId ? " AND id=" . (int)$onlyId : "";
        $rows = db()->all("SELECT * FROM contents WHERE type='page'" . $w);
        foreach ($rows as $row) {
            if ($row['status'] !== 'published') continue;
            $this->writeSingle($row, 'page');
        }
        return $this->log;
    }

    /** 写单个内容页 */
    private function writeSingle($row, $type)
    {
        // 分类/作者走请求内缓存（全量生成时同一分类/作者只查一次）
        $cid = (int)($row['category_id'] ?? 0);
        if ($cid && !array_key_exists($cid, $this->catCache)) {
            $this->catCache[$cid] = db()->one('SELECT * FROM categories WHERE id=:id', [':id' => $cid]);
        }
        $cat = $cid ? ($this->catCache[$cid] ?: null) : null;
        $tags = db()->all("SELECT t.* FROM tags t JOIN content_tags ct ON ct.tag_id=t.id WHERE ct.content_id=:cid", [':cid' => $row['id']]);
        $aid = (int)($row['author_id'] ?? 0);
        if (!array_key_exists($aid, $this->authorCache)) {
            $this->authorCache[$aid] = db()->one('SELECT nickname,username FROM users WHERE id=:id', [':id' => $aid]);
        }
        $author = $this->authorCache[$aid] ?: null;
        // 上一篇/下一篇
        $prev = db()->one("SELECT slug,title FROM contents WHERE type='article' AND status='published' AND id<:id ORDER BY id DESC LIMIT 1", [':id' => $row['id']]);
        $next = db()->one("SELECT slug,title FROM contents WHERE type='article' AND status='published' AND id>:id ORDER BY id ASC LIMIT 1", [':id' => $row['id']]);

        $vars = [
            'title'   => $row['seo_title'] ?: $row['title'],
            'item'    => $row,
            'content' => $row,
            'category'=> $cat,
            'tags'    => $tags,
            'author'  => $author,
            'prev'    => $prev,
            'next'    => $next,
            'type'    => $type,
        ];
        $html = $this->render($type . '.php', $vars, 1);
        $file = CONTENT_PATH . '/' . $type . '/' . $row['slug'] . '.html';
        $this->writeFile($file, $html);
    }

    /** 给文章列表附加 tags */
    private function attachTags(array $items)
    {
        if (empty($items)) return $items;
        $ids = array_column($items, 'id');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = db()->all(
            "SELECT ct.content_id, t.id, t.name, t.slug FROM content_tags ct JOIN tags t ON t.id=ct.tag_id WHERE ct.content_id IN ($in)",
            $ids
        );
        $map = [];
        foreach ($rows as $r) $map[$r['content_id']][] = $r;
        foreach ($items as &$it) $it['tags'] = $map[$it['id']] ?? [];
        unset($it);
        return $items;
    }

    /** sitemap.xml */
    public function generateSitemap()
    {
        $base = $this->site['url'];
        $urls = [['loc' => $base . '/', 'lastmod' => '']];
        $rows = db()->all("SELECT type,slug,updated_at FROM contents WHERE status='published'");
        foreach ($rows as $r) {
            // 按内容类型拼 URL：文章在 /article/，单页在 /page/
            $dir = ($r['type'] === 'page') ? 'page' : 'article';
            $urls[] = ['loc' => $base . '/' . $dir . '/' . $r['slug'] . '.html', 'lastmod' => $r['updated_at'] ?? ''];
        }
        $cats = db()->all("SELECT slug FROM categories");
        foreach ($cats as $c) $urls[] = ['loc' => $base . '/category/' . $c['slug'] . '.html', 'lastmod' => ''];
        $tags = db()->all("SELECT slug FROM tags");
        foreach ($tags as $t) $urls[] = ['loc' => $base . '/tag/' . $t['slug'] . '.html', 'lastmod' => ''];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>' . e($u['loc']) . '</loc>';
            if (!empty($u['lastmod'])) {
                $ts = strtotime($u['lastmod']);
                if ($ts) $xml .= '<lastmod>' . date('Y-m-d', $ts) . '</lastmod>';
            }
            $xml .= '</url>' . "\n";
        }
        $xml .= '</urlset>';
        $this->writeFile(CONTENT_PATH . '/sitemap.xml', $xml);
    }

    /** RSS */
    public function generateRss()
    {
        $base = $this->site['url'];
        $items = db()->all("SELECT * FROM contents WHERE type='article' AND status='published' ORDER BY published_at DESC, id DESC LIMIT 20");
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<rss version=\"2.0\" xmlns:atom=\"http://www.w3.org/2005/Atom\">\n<channel>\n";
        $xml .= '<title>' . e($this->site['title']) . '</title><link>' . e($base) . '</link><description>' . e($this->site['description']) . '</description>' . "\n";
        $xml .= '<atom:link href="' . e($base . '/rss.xml') . '" rel="self" type="application/rss+xml" />';
        $xml .= '<lastBuildDate>' . date('r') . '</lastBuildDate>' . "\n";
        foreach ($items as $it) {
            $link = $base . '/article/' . $it['slug'] . '.html';
            $xml .= '<item><title>' . e($it['title']) . '</title><link>' . e($link) . '</link>'
                  . '<guid isPermaLink="true">' . e($link) . '</guid>'
                  . '<description>' . e($it['excerpt']) . '</description><pubDate>' . date('r', strtotime($it['published_at'] ?: $it['created_at'])) . '</pubDate></item>' . "\n";
        }
        $xml .= '</channel></rss>';
        $this->writeFile(CONTENT_PATH . '/rss.xml', $xml);
    }

    /** robots.txt */
    public function generateRobots()
    {
        $base = $this->site['url'];
        $txt = "User-agent: *\nAllow: /\nSitemap: " . $base . "/sitemap.xml\n";
        $this->writeFile(CONTENT_PATH . '/robots.txt', $txt);
    }

    /** 生成前端搜索索引 search-index.json（纯静态检索，无需 PHP）
     *  索引结构：[{title,url,date,category,tags,excerpt,text}]
     *  text 为去标签的纯文本（用于全文匹配），体积可控
     */
    public function generateSearchIndex()
    {
        $rows = db()->all(
            "SELECT c.id,c.type,c.title,c.slug,c.excerpt,c.content_html,c.published_at,c.created_at,
                    cat.name AS cat_name, cat.slug AS cat_slug
             FROM contents c LEFT JOIN categories cat ON cat.id=c.category_id
             WHERE c.status='published'
             ORDER BY c.published_at DESC, c.id DESC"
        );
        // 一次性取出所有标签关联
        $tagMap = [];
        if ($rows) {
            $ids = array_column($rows, 'id');
            $in = implode(',', array_fill(0, count($ids), '?'));
            $tg = db()->all("SELECT ct.content_id, t.name FROM content_tags ct JOIN tags t ON t.id=ct.tag_id WHERE ct.content_id IN ($in)", $ids);
            foreach ($tg as $t) $tagMap[(int)$t['content_id']][] = $t['name'];
        }

        $index = [];
        foreach ($rows as $r) {
            // 纯文本：去标签、去脚本、压缩空白
            $text = strip_tags($r['content_html']);
            $text = preg_replace('/\s+/', ' ', $text);
            // 索引体积控制：默认 0 = 全文索引（与「全文检索」文档一致）；
            // 大站可在 settings 表设置 search_text_limit（字符数）截断正文以控制 search-index.json 体积
            $textLimit = (int)setting('search_text_limit', 0);
            if ($textLimit > 0) $text = mb_substr($text, 0, $textLimit);
            $url = $r['type'] . '/' . rawurlencode($r['slug']) . '.html';
            $index[] = [
                'title'    => $r['title'],
                'url'      => $url,
                'type'     => $r['type'],
                'date'     => $r['published_at'] ?: $r['created_at'],
                'category' => $r['cat_name'] ?? '',
                'tags'     => $tagMap[(int)$r['id']] ?? [],
                'excerpt'  => $r['excerpt'] ?: mb_substr($text, 0, 120),
                'text'     => $text,
            ];
        }
        $json = json_encode($index, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->writeFile(CONTENT_PATH . '/search-index.json', $json);
        return $this->log;
    }

    /** 生成静态搜索页 search.html（壳页面，JS 运行时加载 search-index.json 检索） */
    public function generateSearch()
    {
        $vars = [
            'title' => '搜索',
            'type'  => 'search',
        ];
        $html = $this->render('search.php', $vars);  // depth=0，位于根目录
        $this->writeFile(CONTENT_PATH . '/search.html', $html);
        return $this->log;
    }

    /** 生成 404.html（主题为 404.php 模板；Nginx/Apache/GitHub Pages 均可配置为错误页） */
    public function generate404()
    {
        if (!is_file($this->themePath . '/404.php')) return $this->log;  // 主题无 404 模板则跳过
        $html = $this->render('404.php', ['title' => '页面不存在', 'type' => '404']);
        $this->writeFile(CONTENT_PATH . '/404.html', $html);
        return $this->log;
    }

    /** 智能增量生成：发布/更新单篇内容时，仅重建受影响的页面
     * @param int $contentId       内容 ID
     * @param string|null $oldSlug 旧别名（slug 变更时传入，用于清理旧静态文件）
     * @param int $oldCategoryId   旧分类 ID（分类变更时传入，用于重建旧分类页）
     * @param array $oldTagIds     旧标签 ID 列表（标签变更时传入，用于重建被移除的旧标签页）
     * @return array 生成日志
     */
    public function generateContent($contentId, $oldSlug = null, $oldCategoryId = 0, array $oldTagIds = [])
    {
        $row = db()->one('SELECT * FROM contents WHERE id=:id', [':id' => (int)$contentId]);
        if (!$row) return [];
        $this->prepareDirs();
        // 增量路径跳过资源全量重拷（rrmdir+rcopy 每篇一次开销大）；仅在资源缺失时补拷
        if (!is_dir($this->assetsDir) || !is_file($this->assetsDir . '/style.css')) {
            $this->copyAssets();
        }
        // slug 变更：清理旧静态文件
        if ($oldSlug && $oldSlug !== $row['slug']) {
            $oldFile = CONTENT_PATH . '/' . $row['type'] . '/' . $oldSlug . '.html';
            if (is_file($oldFile)) @unlink($oldFile);
        }

        if ($row['status'] === 'published') {
            // 生成内容详情页
            $this->writeSingle($row, $row['type'] === 'page' ? 'page' : 'article');
        } else {
            // 草稿/未发布：删除可能存在的旧静态文件
            $f = CONTENT_PATH . '/' . $row['type'] . '/' . $row['slug'] . '.html';
            if (is_file($f)) @unlink($f);
        }

        // 每个子生成方法独立 try-catch，避免一个失败导致其余全部跳过
        $safe = function(callable $fn, string $label) {
            try { $fn(); } catch (Throwable $e) { $this->log[] = "[skip] $label: " . $e->getMessage(); }
        };

        // 重建首页（含分页清理）
        $safe(fn() => $this->generateIndex(), 'generateIndex');

        if ($row['type'] === 'article') {
            $catId = (int)$row['category_id'];
            // 重建新分类页
            if ($catId) $safe(fn() => $this->generateCategories($catId), "generateCategories($catId)");
            // 重建旧分类页（分类变更时，旧分类的文章列表需更新）
            if ($oldCategoryId && $oldCategoryId !== $catId) {
                $safe(fn() => $this->generateCategories($oldCategoryId), "generateCategories(old:$oldCategoryId)");
            }
            // 重建当前关联的所有标签页
            $tags = db()->all("SELECT t.id FROM tags t JOIN content_tags ct ON ct.tag_id=t.id WHERE ct.content_id=:cid", [':cid' => $row['id']]);
            $curTagIds = array_map(fn($t) => (int)$t['id'], $tags);
            foreach ($curTagIds as $tid) {
                $safe(fn() => $this->generateTags($tid), "generateTags($tid)");
            }
            // 重建被移除的旧标签页（标签变更时，旧标签的文章列表需更新）
            $removedTagIds = array_diff($oldTagIds, $curTagIds);
            foreach ($removedTagIds as $tid) {
                $safe(fn() => $this->generateTags($tid), "generateTags(old:$tid)");
            }
            // 重建上一篇/下一篇邻居的文章（邻居链接可能变化）
            $safe(fn() => $this->regenerateNeighbors($row), 'regenerateNeighbors');
        }
        $safe(fn() => $this->generateSitemap(),     'generateSitemap');
        $safe(fn() => $this->generateRss(),          'generateRss');
        $safe(fn() => $this->generateSearchIndex(),  'generateSearchIndex');
        return $this->log;
    }

    /** 删除内容时清理静态文件并重建受影响列表页
     * @param array $row 被删除的内容行（含 type/slug/category_id）
     */
    public function deleteContent(array $row)
    {
        $this->prepareDirs();
        // 删除该内容静态文件（含分页变体，简单处理：删除 slug 开头的文件）
        $dir = CONTENT_PATH . '/' . $row['type'];
        $slug = $row['slug'] ?? '';
        if ($slug && is_dir($dir)) {
            foreach (glob($dir . '/' . preg_quote($slug, '/') . '*.html') as $f) @unlink($f);
        }
        // 重建受影响列表（独立异常保护）
        $safe = function(callable $fn, string $label) {
            try { $fn(); } catch (Throwable $e) { $this->log[] = "[skip] $label: " . $e->getMessage(); }
        };
        $safe(fn() => $this->generateIndex(), 'generateIndex');
        if (($row['type'] ?? '') === 'article') {
            if (!empty($row['category_id'])) $safe(fn() => $this->generateCategories((int)$row['category_id']), 'generateCategories');
            // 重建该文章曾关联的标签页（行已删，无法查 content_tags；全量重建标签页以保稳妥）
            $safe(fn() => $this->generateTags(), 'generateTags');
            // 重建邻居文章
            $safe(fn() => $this->regenerateNeighbors($row, true), 'regenerateNeighbors');
        }
        $safe(fn() => $this->generateSitemap(),    'generateSitemap');
        $safe(fn() => $this->generateRss(),         'generateRss');
        $safe(fn() => $this->generateSearchIndex(), 'generateSearchIndex');
        return $this->log;
    }

    /** 重建某文章的上一篇/下一篇邻居（邻居的 prev/next 链接可能因当前文章变化而改变） */
    private function regenerateNeighbors($row, $isDelete = false)
    {
        $id = (int)($row['id'] ?? 0);
        if (!$id) return;
        // 上一篇邻居
        $prev = db()->one("SELECT * FROM contents WHERE type='article' AND status='published' AND id<:id ORDER BY id DESC LIMIT 1", [':id' => $id]);
        if ($prev) $this->writeSingle($prev, 'article');
        // 下一篇邻居
        $next = db()->one("SELECT * FROM contents WHERE type='article' AND status='published' AND id>:id ORDER BY id ASC LIMIT 1", [':id' => $id]);
        if ($next) $this->writeSingle($next, 'article');
    }
}

/**
 * 模板辅助类（暴露为 $t）
 */
class XATplHelpers
{
    public $url;
    public $nav;
    public $theme;
    public function __construct($url, $nav, $theme) { $this->url = $url; $this->nav = $nav; $this->theme = $theme; }
    public function asset($p) { return $this->url . '/assets/' . $this->theme . '/' . ltrim($p, '/'); }
    public function article($slug) { return $this->url . '/article/' . rawurlencode($slug) . '.html'; }
    public function category($slug) { return $this->url . '/category/' . rawurlencode($slug) . '.html'; }
    public function tag($slug) { return $this->url . '/tag/' . rawurlencode($slug) . '.html'; }
    public function page($slug) { return $this->url . '/page/' . rawurlencode($slug) . '.html'; }
    public function home() { return $this->url . '/'; }
    public function pager($type, $slug, $p, $pages)
    {
        if ($pages <= 1) return '';
        $base = $this->url;
        $link = function ($n) use ($type, $slug, $base) {
            if ($type === 'index') return $n == 1 ? $base . '/index.html' : $base . '/index-' . $n . '.html';
            return $n == 1 ? $base . '/' . $type . '/' . $slug . '.html' : $base . '/' . $type . '/' . $slug . '-' . $n . '.html';
        };
        $html = '<nav class="pagination">';
        if ($p > 1) $html .= '<a href="' . $link($p - 1) . '" class="prev">上一页</a>';
        for ($i = 1; $i <= $pages; $i++) {
            if ($i == $p) $html .= '<span class="current">' . $i . '</span>';
            else $html .= '<a href="' . $link($i) . '">' . $i . '</a>';
        }
        if ($p < $pages) $html .= '<a href="' . $link($p + 1) . '" class="next">下一页</a>';
        $html .= '</nav>';
        return $html;
    }
}
