<?php

class PlatformProjectGenerator
{
    public const LOGO_MAX = 300;
    private const DATA_FILE = 'data_post_project.json';

    private const TECH = [
        'wordpress'      => ['platform', 'Wordpress', '/wp-content\/|wp-includes\/|content="WordPress/i'],
        'shopify'        => ['platform', 'Shopify', '/cdn\.shopify\.com|Shopify\.theme/i'],
        'wix'            => ['platform', 'Wix', '/static\.wixstatic\.com|wix-code|content="Wix\.com/i'],
        'prestashop'     => ['platform', 'PrestaShop', '/prestashop|\/modules\/ps_/i'],
        'webflow'        => ['platform', 'Webflow', '/webflow\.(js|css)|data-wf-page/i'],
        'elementor'      => ['plugins', 'Elementor Website Builder Pro', '/elementor/i'],
        'woocommerce'    => ['plugins', 'WooCommerce', '/woocommerce/i'],
        'yoast-seo'      => ['plugins', 'Yoast SEO', '/yoast/i'],
        'rank-math'      => ['plugins', 'Rank Math SEO', '/rank-math|rankmath/i'],
        'contact-form-7' => ['plugins', 'Contact Form 7', '/wpcf7|contact-form-7/i'],
        'wpml'           => ['plugins', 'WPML', '/wpml/i'],
        'html'           => ['technology', 'HTML', '/<html/i'],
        'css'            => ['technology', 'CSS', '/<link[^>]+stylesheet|<style/i'],
        'js'             => ['technology', 'JS', '/<script/i'],
        'jquery'         => ['technology', 'jQuery', '/jquery/i'],
        'php'            => ['technology', 'PHP', '/wp-content\/|\.php[\'"?]/i'],
        'sql'            => ['technology', 'SQL', '/wp-content\//i'],
        'react'          => ['technology', 'React', '/data-reactroot|__NEXT_DATA__|react-dom/i'],
        'bootstrap'      => ['technology', 'Bootstrap', '/bootstrap(\.min)?\.(css|js)/i'],
        'gsap'           => ['technology', 'GSAP', '/gsap/i'],
    ];

    public static function images_dir(string $slug = ''): string
    {
        return PlatformConfig::get('img_dir') . '/projects' . ($slug !== '' ? '/' . $slug : '');
    }

    public static function slugify(string $text): string
    {
        $text = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) ?: $text), '-'));
        return $text;
    }

    public static function status(): array
    {
        $node = self::node();
        $core = is_file(self::capture_prefix() . '/node_modules/playwright-core/package.json');
        $errors = [];
        if ($node === '') $errors[] = 'Node.js was not found.';
        if (!$core) $errors[] = 'playwright-core is not installed.';
        if (!extension_loaded('gd') || !function_exists('imagewebp')) $errors[] = 'PHP GD with WebP is required.';
        return [
            'ready' => $errors === [],
            'node' => $node,
            'playwright' => $core,
            'errors' => $errors,
            'install' => 'dev\\platform\\require\\install-site-capture.bat',
            'settings' => self::settings(),
        ];
    }

    public const DEFAULTS = [
        'cover' => ['width' => 1280, 'height' => 720],
        'desktop' => ['width' => 1920, 'max_height' => 16000],
        'phone' => ['width' => 420, 'height' => 1000, 'split' => true],
        'phone_first' => ['width' => 420, 'height' => 1000],
        'limits' => ['presentation' => [10, 5], 'shop' => [20, 10], 'none' => [0, 0]],
        'quality' => ['screenshots' => 35, 'logo' => 35],
        'hide_widgets' => true,
        'freeze_header' => true,
        'hide_fixed' => true,
        'css' => '',
        'js' => '',
    ];

    private static function settings_file(): string
    {
        return ENGINE_PROJECT_ROOT . '/dev/platform/data/generate-project.json';
    }

    public static function settings(): array
    {
        $stored = is_file(self::settings_file()) ? json_decode((string) file_get_contents(self::settings_file()), true) : null;
        return self::clean_settings(is_array($stored) ? $stored : []);
    }

    public static function save_settings(array $input): array
    {
        $settings = self::clean_settings(array_replace_recursive(self::settings(), $input));
        file_put_contents(self::settings_file(), json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
        return $settings;
    }

    private static function clean_settings(array $in): array
    {
        $d = self::DEFAULTS;
        $int = static fn($v, int $def, int $min, int $max): int => is_numeric($v) ? max($min, min($max, (int) $v)) : $def;
        $limits = [];
        foreach ($d['limits'] as $kind => [$dd, $dp]) {
            $limits[$kind] = [$int($in['limits'][$kind][0] ?? $dd, $dd, 0, 200), $int($in['limits'][$kind][1] ?? $dp, $dp, 0, 200)];
        }
        return [
            'cover' => ['width' => $int($in['cover']['width'] ?? null, 1280, 320, 3840), 'height' => $int($in['cover']['height'] ?? null, 720, 200, 2160)],
            'desktop' => ['width' => $int($in['desktop']['width'] ?? null, 1920, 800, 3840), 'max_height' => $int($in['desktop']['max_height'] ?? null, 16000, 1000, 16000)],
            'phone' => ['width' => $int($in['phone']['width'] ?? null, 420, 280, 1000), 'height' => $int($in['phone']['height'] ?? null, 1000, 400, 4000), 'split' => (bool) ($in['phone']['split'] ?? true)],
            'phone_first' => ['width' => $int($in['phone_first']['width'] ?? null, 420, 280, 1000), 'height' => $int($in['phone_first']['height'] ?? null, 1000, 300, 4000)],
            'limits' => $limits,
            'quality' => ['screenshots' => $int($in['quality']['screenshots'] ?? null, 35, 0, 100), 'logo' => $int($in['quality']['logo'] ?? null, 35, 0, 100)],
            'hide_widgets' => (bool) ($in['hide_widgets'] ?? true),
            'freeze_header' => (bool) ($in['freeze_header'] ?? true),
            'hide_fixed' => (bool) ($in['hide_fixed'] ?? true),
            'css' => mb_substr((string) ($in['css'] ?? ''), 0, 20000),
            'js' => mb_substr((string) ($in['js'] ?? ''), 0, 20000),
        ];
    }

    private static function registry_file(): string
    {
        return ENGINE_PROJECT_ROOT . '/dev/platform/data/generated-projects.json';
    }

    private static function registry(): array
    {
        $data = is_file(self::registry_file()) ? json_decode((string) file_get_contents(self::registry_file()), true) : null;
        return is_array($data) ? $data : [];
    }

    private static function register(string $slug, ?array $info): void
    {
        $data = self::registry();
        if ($info === null) unset($data[$slug]);
        else $data[$slug] = $info;
        file_put_contents(self::registry_file(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", LOCK_EX);
    }

    public static function is_generated(string $slug): bool
    {
        return isset(self::registry()[$slug]);
    }

    public static function extension_dir(): string
    {
        return str_replace('/', DIRECTORY_SEPARATOR, ENGINE_PROJECT_ROOT . '/dev/platform/tools/browser-extension');
    }

    public static function open_extension_setup(): array
    {
        $dir = self::extension_dir();
        if (PHP_OS_FAMILY !== 'Windows') return ['ok' => true, 'path' => $dir, 'chrome' => false];
        $chrome = '';
        foreach ([getenv('ProgramFiles'), getenv('ProgramFiles(x86)'), getenv('LOCALAPPDATA')] as $base) {
            $file = rtrim((string) $base, '\\') . '\\Google\\Chrome\\Application\\chrome.exe';
            if ($base && is_file($file)) {
                $chrome = $file;
                break;
            }
        }
        $script = '$ErrorActionPreference = "SilentlyContinue"; '
            . 'if ($env:DM_CHROME) { Start-Process -FilePath $env:DM_CHROME -ArgumentList "chrome://extensions/" }; '
            . 'Start-Process -FilePath "explorer.exe" -ArgumentList (\'"\' + $env:DM_EXT_DIR + \'"\')';
        $r = PlatformProcess::run(['powershell', '-NoProfile', '-NonInteractive', '-WindowStyle', 'Hidden', '-Command', $script], '', 20, ['DM_CHROME' => $chrome, 'DM_EXT_DIR' => $dir]);
        return ['ok' => true, 'path' => $dir, 'chrome' => $chrome !== '', 'output' => trim($r['stderr'])];
    }

    public static function install(): array
    {
        $bat = ENGINE_PROJECT_ROOT . '/dev/platform/require/install-site-capture.bat';
        if (PHP_OS_FAMILY !== 'Windows') return ['ok' => false, 'message' => 'Run ' . $bat . ' on Windows.'];
        $result = PlatformProcess::run(['cmd', '/c', $bat, 'auto'], '', 900);
        $output = trim($result['stdout'] . "\n" . $result['stderr']);
        $ready = self::status()['ready'];
        return ['ok' => $ready, 'output' => $output, 'message' => $ready ? 'Installed' : 'Install did not finish: ' . mb_substr($output, -400)];
    }

    public static function templates(): array
    {
        $out = [];
        foreach (platform_read_data_file(self::DATA_FILE) ?? [] as $post) {
            $out[] = [
                '_id' => (string) ($post['_id'] ?? ''),
                'title' => (string) ($post['data']['seo']['title'] ?? $post['_id'] ?? ''),
                'categories' => array_values((array) ($post['data']['taxonomy']['category'] ?? [])),
                'render' => ($post['settings']['render'] ?? true) !== false,
                'generated' => self::is_generated((string) ($post['_id'] ?? '')),
            ];
        }
        usort($out, fn($a, $b) => strcasecmp($a['title'], $b['title']));
        return $out;
    }

    public static function analyze(string $url): array
    {
        $url = self::normalize_url($url);
        $res = self::capture(['action' => 'analyze', 'url' => $url], 180);
        $headed = false;
        if (empty($res['ok']) && self::refused((string) ($res['message'] ?? ''))) {
            $retry = self::capture(['action' => 'analyze', 'url' => $url, 'headed' => true], 180);
            if (!empty($retry['ok'])) {
                $res = $retry;
                $headed = true;
            }
        }
        if (empty($res['ok'])) {
            $reason = self::explain((string) ($res['message'] ?? ''));
            $page = self::fetch_page($url);
            if (!empty($page['ok'])) {
                $result = self::process($page);
                $result['offline'] = true;
                $result['via'] = 'http';
                $result['message'] = 'The browsers were refused, so the page was downloaded without a browser: texts, links, logo and colours are filled in. For screenshots install the Chrome extension (button above) or upload them below.';
                return $result;
            }
            $manual = self::manual($url, $reason);
            $ai = self::ai_read($url);
            if (!empty($ai['ok'])) {
                $manual['via'] = 'ai';
                $manual['description'] = $ai['description'];
                $manual['overview'] = $ai['overview'];
                if ($ai['brand'] !== '') {
                    $manual['brand'] = $ai['brand'];
                    $manual['title'] = self::title_from_template($ai['brand'], $manual['template']);
                    $manual['slug'] = self::unique_slug(self::slugify($manual['title']));
                }
                $manual['colors'] = $ai['colors'];
                $manual['tech'] = $ai['tech'];
                if ($ai['tech']) {
                    $manual['templates'] = self::rank($ai['tech']);
                    $manual['template'] = $manual['templates'][0]['_id'] ?? $manual['template'];
                    $manual['title'] = self::title_from_template($manual['brand'], $manual['template']);
                    $manual['slug'] = self::unique_slug(self::slugify($manual['title']));
                }
                $manual['message'] = 'The site refused the browsers and the plain download, so ' . $ai['model'] . ' read it through Google: check the texts and colours. For screenshots install the Chrome extension (button above) or upload them below.';
            }
            return $manual;
        }
        $result = self::process($res);
        $result['headed'] = $headed;
        return $result;
    }

    public static function fetch_page(string $url): array
    {
        $headers = ['User-Agent' => 'Mozilla/5.0 (compatible; PortfolioCMS/1.0; +https://denismarginas.github.io/)', 'Accept' => 'text/html,application/xhtml+xml', 'Accept-Language' => 'en,he;q=0.8,ro;q=0.6'];
        $r = PlatformHttp::get($url, $headers, 30);
        if ($r['error'] !== '' || stripos($r['type'], 'html') === false || strlen($r['body']) < 200) return ['ok' => false, 'message' => $r['error'] ?: 'Not an HTML page'];
        $final = $r['url'];
        $origin = (string) preg_replace('#^(https?://[^/]+).*$#', '$1', $final);
        $html = $r['body'];
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);
        $meta = static function (string $q) use ($xp): string {
            $n = $xp->query($q)->item(0);
            return $n instanceof DOMElement ? trim($n->getAttribute('content')) : '';
        };
        $abs = static function (string $href) use ($final): string {
            $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($href === '' || preg_match('#^(mailto|tel|javascript|data):#i', $href)) return '';
            if (preg_match('#^https?://#i', $href)) return $href;
            if (str_starts_with($href, '//')) return 'https:' . $href;
            $base = (string) preg_replace('#^(https?://[^/]+).*$#', '$1', $final);
            if (str_starts_with($href, '/')) return $base . $href;
            if (str_starts_with($href, '#')) return '';
            return rtrim((string) preg_replace('#[^/]*$#', '', $final), '/') . '/' . $href;
        };
        $links = [];
        foreach ($xp->query('//a[@href]') as $a) {
            $href = $abs($a->getAttribute('href'));
            if ($href === '') continue;
            $menu = $xp->query('ancestor::nav | ancestor::header | ancestor::*[contains(@class,"menu")]', $a)->length > 0;
            $links[] = ['href' => $href, 'text' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $a->textContent)), 0, 80), 'menu' => $menu];
        }
        $logos = [];
        foreach ($xp->query('//header//img | //*[contains(@class,"logo") or contains(@id,"logo")]//img | //img[contains(@class,"logo")] | //a[contains(@class,"custom-logo-link")]//img') as $img) {
            $src = $abs($img->getAttribute('src') ?: $img->getAttribute('data-src'));
            if ($src === '' || isset($logos[$src])) continue;
            $isLogo = preg_match('/logo/i', $img->getAttribute('class') . ' ' . $img->getAttribute('alt') . ' ' . $src . ' ' . ($img->parentNode instanceof DOMElement ? $img->parentNode->getAttribute('class') : ''));
            $logos[$src] = ['type' => 'img', 'src' => $src, 'width' => (int) $img->getAttribute('width'), 'height' => (int) $img->getAttribute('height'), 'score' => $isLogo ? 2 : 0];
        }
        foreach ($xp->query('//*[contains(@class,"logo") or contains(@id,"logo")]//svg | //header//a//svg') as $svg) {
            $markup = $doc->saveHTML($svg);
            if (strlen($markup) < 100 || strlen($markup) > 300000) continue;
            if (!str_contains($markup, 'xmlns')) $markup = preg_replace('/<svg/i', '<svg xmlns="http://www.w3.org/2000/svg"', $markup, 1);
            $logos['svg' . count($logos)] = ['type' => 'svg', 'markup' => $markup, 'width' => (int) $svg->getAttribute('width'), 'height' => (int) $svg->getAttribute('height'), 'score' => 2];
            break;
        }
        $logos = array_values($logos);
        usort($logos, fn($a, $b) => $b['score'] <=> $a['score']);
        $logos = array_slice($logos, 0, 4);
        foreach ($logos as $i => $logo) {
            if ($logo['type'] !== 'img') continue;
            $img = PlatformHttp::get($logo['src'], ['User-Agent' => $headers['User-Agent']], 20, 3000000);
            if ($img['error'] === '' && $img['body'] !== '') $logos[$i]['data'] = 'data:' . (strtok($img['type'], ';') ?: 'image/png') . ';base64,' . base64_encode($img['body']);
        }
        $icons = [];
        foreach ($xp->query('//link[contains(@rel,"icon")]') as $l) $icons[] = ['href' => $abs($l->getAttribute('href')), 'sizes' => $l->getAttribute('sizes')];
        $generator = [];
        foreach ($xp->query('//meta[@name="generator"]') as $m) $generator[] = $m->getAttribute('content');
        $css = '';
        foreach ($xp->query('//style') as $st) $css .= $st->textContent . "\n";
        $sheets = 0;
        foreach ($xp->query('//link[@rel="stylesheet"][contains(@href,"elementor/css/post-") or contains(@href,"global")]') as $l) {
            if ($sheets++ >= 4) break;
            $sheet = PlatformHttp::get($abs($l->getAttribute('href')), ['User-Agent' => $headers['User-Agent']], 15, 1500000);
            if ($sheet['error'] === '') $css .= $sheet['body'] . "\n";
        }
        $vars = [];
        if (preg_match_all('/--e-global-color-([a-z0-9]+)\s*:\s*(#[0-9a-f]{3,8}|rgba?\([^)]+\))/i', $css, $m, PREG_SET_ORDER)) {
            foreach ($m as $v) $vars[strtolower($v[1])] ??= $v[2];
        }
        foreach ($xp->query('//script | //style | //noscript | //svg') as $n) $n->parentNode->removeChild($n);
        foreach ($xp->query('//p | //h1 | //h2 | //h3 | //h4 | //h5 | //h6 | //li | //div | //section | //br | //a | //button | //td') as $n) $n->appendChild($doc->createTextNode("\n"));
        $main = $xp->query('//main')->item(0) ?? $xp->query('//body')->item(0);
        $text = $main ? trim((string) preg_replace("/\n{2,}/", "\n", (string) preg_replace('/[ \t]*\n[ \t\n]*/u', "\n", (string) preg_replace('/[ \t]+/u', ' ', $main->textContent)))) : '';
        $titleNode = $xp->query('//title')->item(0);
        return [
            'ok' => true,
            'url' => $final,
            'origin' => $origin,
            'html' => mb_substr($html, 0, 600000),
            'title' => $titleNode ? trim($titleNode->textContent) : '',
            'description' => $meta('//meta[@name="description"]') ?: $meta('//meta[@property="og:description"]'),
            'site_name' => $meta('//meta[@property="og:site_name"]'),
            'og_image' => $meta('//meta[@property="og:image"]'),
            'theme_color' => $meta('//meta[@name="theme-color"]'),
            'generator' => implode(' | ', $generator),
            'lang' => (string) $doc->documentElement?->getAttribute('lang'),
            'links' => $links,
            'logos' => $logos,
            'icons' => $icons,
            'sitemap' => self::fetch_sitemap($origin, $headers['User-Agent']),
            'colors' => [
                'buttons' => array_values(array_filter([$vars['accent'] ?? '', $vars['primary'] ?? '', $vars['secondary'] ?? ''])),
                'header' => '', 'link' => $vars['text'] ?? '', 'logo_bg' => '', 'header_text' => '',
            ],
            'text' => mb_substr($text, 0, 8000),
        ];
    }

    private static function fetch_sitemap(string $origin, string $ua): array
    {
        $queue = [$origin . '/sitemap_index.xml', $origin . '/sitemap.xml', $origin . '/wp-sitemap.xml'];
        $seen = [];
        $found = [];
        while ($queue && count($seen) < 8) {
            $url = array_shift($queue);
            if (isset($seen[$url])) continue;
            $seen[$url] = true;
            $r = PlatformHttp::get($url, ['User-Agent' => $ua], 15, 2000000);
            if ($r['error'] !== '') continue;
            preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $r['body'], $m);
            $locs = array_map(fn($l) => str_replace('&amp;', '&', $l), $m[1] ?? []);
            if (stripos($r['body'], '<sitemapindex') !== false) {
                usort($locs, fn($a, $b) => (int) (stripos($b, 'page') !== false) <=> (int) (stripos($a, 'page') !== false));
                foreach (array_slice(array_filter($locs, fn($l) => !preg_match('/(post_tag|category|author|product_cat|attachment)/i', $l)), 0, 5) as $l) $queue[] = $l;
            } else {
                $found = array_merge($found, $locs);
            }
            if ($found) break;
        }
        return $found;
    }

    public static function ai_read(string $url): array
    {
        if (!PlatformSecrets::has('gemini')) return ['ok' => false];
        $prompt = 'Open ' . $url . ' and read the homepage. Answer with JSON only, no markdown: {"brand": "company or site name", "description": "SEO description of the website, one sentence, max 160 characters, in English", "overview": "2-4 sentences in English describing what the website presents and its sections, written as a portfolio overview of the website (for example: Presentation website for X, with ...)", "colors": {"primary": "#hex main brand colour", "secondary": "#hex readable text colour on primary", "canvas_primary": "#hex background behind the logo", "canvas_secondary": "#hex text colour on that background"}}. Use colours from the page code (CSS variables, theme-color, inline styles) or, if you cannot see the code, your best estimate of the brand colours from the logo and design. Also add "technologies": the platform, page builder and plugins you can recognise (for example WordPress, Elementor, WooCommerce, Yoast SEO, Wix, Shopify), as a list of names.';
        try {
            $answer = PlatformAi::read_url($url, $prompt);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $json = json_decode((string) preg_replace('/^[^{]*|[^}]*$/s', '', $answer['text']), true);
        if (!is_array($json)) return ['ok' => false, 'message' => 'Unreadable AI answer'];
        $colors = [];
        foreach (['primary', 'secondary', 'canvas_primary', 'canvas_secondary'] as $key) {
            $hex = self::hex((string) ($json['colors'][$key] ?? ''));
            if ($hex !== '') $colors[$key] = $hex;
        }
        $tech = [];
        $names = strtolower(implode(' | ', array_map('strval', (array) ($json['technologies'] ?? []))));
        foreach (self::TECH as $svg => [$group, $text]) {
            if ($names !== '' && str_contains($names, strtolower(str_replace(' Website Builder Pro', '', $text)))) $tech[] = ['svg' => $svg, 'text' => $text, 'group' => $group];
        }
        if (array_intersect(array_column($tech, 'svg'), ['wordpress'])) {
            foreach (['html' => 'HTML', 'css' => 'CSS', 'js' => 'JS', 'php' => 'PHP', 'sql' => 'SQL'] as $svg => $text) $tech[] = ['svg' => $svg, 'text' => $text, 'group' => 'technology'];
        }
        return [
            'ok' => true,
            'model' => $answer['model'],
            'tech' => $tech,
            'brand' => trim((string) ($json['brand'] ?? '')),
            'description' => self::plain((string) ($json['description'] ?? '')),
            'overview' => self::plain((string) ($json['overview'] ?? '')),
            'colors' => $colors,
        ];
    }

    public static function analyze_data(string $url, array $data): array
    {
        $url = self::normalize_url((string) ($data['url'] ?? '') ?: $url);
        $data['url'] = $url;
        $data['origin'] = (string) preg_replace('#^(https?://[^/]+).*$#', '$1', $url);
        $result = self::process($data);
        $result['via'] = 'extension';
        return $result;
    }

    private static function process(array $res): array
    {
        $html = (string) ($res['html'] ?? '');
        $tech = self::detect($html . ' ' . ($res['generator'] ?? ''));
        $origin = (string) $res['origin'];
        $links = self::links($origin, (array) ($res['sitemap'] ?? []), (array) ($res['links'] ?? []));
        $brand = self::brand($res);
        $ranking = self::rank($tech);
        $template = $ranking[0]['_id'] ?? '';
        $title = self::title_from_template($brand, $template);
        $slug = self::unique_slug(self::slugify($title));

        return [
            'ok' => true,
            'url' => (string) $res['url'],
            'origin' => $origin,
            'host' => (string) parse_url($origin, PHP_URL_HOST),
            'brand' => $brand,
            'title' => $title,
            'slug' => $slug,
            'description' => self::plain((string) ($res['description'] ?? '')),
            'overview' => self::plain((string) ($res['overview'] ?? $res['description'] ?? '')),
            'site_title' => (string) ($res['title'] ?? ''),
            'lang' => (string) ($res['lang'] ?? ''),
            'tech' => $tech,
            'colors' => self::colors($res),
            'logos' => array_values((array) ($res['logos'] ?? [])),
            'icons' => array_values((array) ($res['icons'] ?? [])),
            'og_image' => (string) ($res['og_image'] ?? ''),
            'links' => $links,
            'templates' => $ranking,
            'template' => $template,
            'text' => mb_substr((string) ($res['text'] ?? ''), 0, 6000),
        ];
    }

    public static function manual(string $url, string $reason = ''): array
    {
        $url = self::normalize_url($url);
        $host = preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST));
        $brand = ucfirst(explode('.', $host)[0] ?? '');
        $ranking = self::rank([]);
        $template = $ranking[0]['_id'] ?? '';
        $title = self::title_from_template($brand !== '' ? $brand : 'New', $template);
        return [
            'ok' => true, 'offline' => true, 'message' => $reason,
            'url' => $url, 'origin' => (string) preg_replace('#^(https?://[^/]+).*$#', '$1', $url), 'host' => $host,
            'brand' => $brand, 'title' => $title, 'slug' => self::unique_slug(self::slugify($title)),
            'description' => '', 'site_title' => '', 'lang' => '', 'tech' => [], 'colors' => [],
            'logos' => [], 'icons' => [], 'og_image' => '',
            'links' => [['url' => $url, 'path' => (string) (parse_url($url, PHP_URL_PATH) ?: '/'), 'text' => 'Home', 'menu' => true, 'sitemap' => false, 'home' => true]],
            'templates' => $ranking, 'template' => $template, 'text' => '',
        ];
    }

    public static function save_upload(string $slug, string $slot, int $index, string $bytes, int $phoneIndex = 1, int $phoneMax = 0): array
    {
        $check = self::check_slug($slug);
        if ($check !== '') return ['ok' => false, 'message' => $check];
        if ($bytes === '') return ['ok' => false, 'message' => 'Empty file'];
        $index = max(1, $index);
        $dir = self::images_dir($slug);
        if ($slot === 'logo_svg') {
            if (!preg_match('/<svg[\s>]/i', substr($bytes, 0, 4000)) || strlen($bytes) > 2000000) return ['ok' => false, 'message' => 'Not an SVG file'];
            if (!is_dir($dir . '/logo')) mkdir($dir . '/logo', 0777, true);
            file_put_contents($dir . '/logo/logo.svg', $bytes);
            return ['ok' => true, 'files' => [self::relative($dir . '/logo/logo.svg')]];
        }
        if (!in_array($slot, ['logo', 'desktop', 'phone', 'cover'], true)) return ['ok' => false, 'message' => 'Unknown slot ' . $slot];
        $tmp = self::tmp_dir() . '/upload';
        file_put_contents($tmp, $bytes);
        if ($slot === 'logo') {
            $saved = self::to_webp($tmp, $dir . '/logo/logo.webp', self::LOGO_MAX, self::LOGO_MAX, 'fit');
            $files = $saved === null ? null : [$saved];
        } else {
            $files = self::save_shot($tmp, $slug, $slot, $index, $phoneIndex, $phoneMax);
            $coverFile = $dir . '/web/website/desktop/web_desktop_0.webp';
            if ($files !== null && $slot === 'desktop' && $index === 1 && !is_file($coverFile)) {
                $set = self::settings();
                $cover = self::to_webp($tmp, $coverFile, $set['cover']['width'], $set['cover']['height'], 'cover');
                if ($cover !== null) $files[] = $cover;
            }
        }
        @unlink($tmp);
        @rmdir(dirname($tmp));
        if ($files === null) return ['ok' => false, 'message' => 'Could not read the image (PNG, JPG, WebP or GIF)'];
        return ['ok' => true, 'files' => $files, 'phones' => $slot === 'phone' ? count($files) : 0];
    }

    public static function images(string $slug): array
    {
        $dir = self::images_dir(self::slugify($slug));
        $groups = ['logo' => 'logo', 'desktop' => 'web/website/desktop', 'phone' => 'web/website/phone', 'thumbnail' => 'thumbnail'];
        $out = [];
        foreach ($groups as $group => $sub) {
            $out[$group] = [];
            foreach (glob($dir . '/' . $sub . '/*.{webp,png,jpg,jpeg,svg}', GLOB_BRACE) ?: [] as $file) {
                $size = $group === 'logo' && str_ends_with($file, '.svg') ? [0, 0] : (@getimagesize($file) ?: [0, 0]);
                $out[$group][] = ['file' => self::relative($file), 'name' => basename($file), 'width' => (int) $size[0], 'height' => (int) $size[1], 'kb' => round(filesize($file) / 1024, 1), 'mtime' => filemtime($file)];
            }
            usort($out[$group], fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        }
        return ['ok' => true, 'images' => $out];
    }

    public static function delete_image(string $slug, string $file): array
    {
        $slug = self::slugify($slug);
        $base = str_replace('\\', '/', realpath(self::images_dir($slug)) ?: '');
        $path = str_replace('\\', '/', realpath(ENGINE_PROJECT_ROOT . '/' . ltrim($file, '/')) ?: '');
        if ($slug === '' || $base === '' || $path === '' || !str_starts_with($path, $base . '/') || !is_file($path)) return ['ok' => false, 'message' => 'Image not found in img/projects/' . $slug];
        $owned = is_file(self::images_dir($slug) . '/.generated') || self::is_generated($slug);
        if (!$owned) return ['ok' => false, 'message' => 'Only images of generated projects can be removed here'];
        @unlink($path);
        return ['ok' => true, 'removed' => self::relative($path)];
    }


    private static function refused(string $message): bool
    {
        return (bool) preg_match('/ERR_HTTP2_PROTOCOL_ERROR|ERR_CONNECTION_(RESET|CLOSED)|ERR_EMPTY_RESPONSE|403|Access denied|blocked/i', $message);
    }

    private static function explain(string $message): string
    {
        if (self::refused($message)) {
            return 'This site refused the automated browser, hidden and visible (bot protection on the site or its host). Install the Chrome extension (button above) so the screenshots are taken in your own Chrome, upload your own screenshots below, or allow the capture on the site for a few minutes and analyze again.';
        }
        if (preg_match('/ERR_NAME_NOT_RESOLVED|ERR_INTERNET_DISCONNECTED|ERR_ADDRESS_UNREACHABLE/i', $message)) {
            return 'The site could not be reached (check the address and the internet connection). You can still upload screenshots below.';
        }
        if (preg_match('/Timeout|timed out/i', $message)) {
            return 'The site took too long to load. Try again, or upload screenshots below.';
        }
        return 'The site could not be opened: ' . mb_substr($message, 0, 200) . ' You can upload screenshots below instead.';
    }

    public static function capture_page(string $slug, string $url, int $index, int $phoneIndex = 1, int $phoneMax = 0, bool $cover = false, string $css = '', string $js = '', bool $headed = false): array
    {
        $check = self::check_slug($slug);
        if ($check !== '') return ['ok' => false, 'message' => $check];
        $set = self::settings();
        $tmp = self::tmp_dir();
        $shots = [['name' => 'desktop', 'device' => 'desktop', 'full' => true, 'width' => $set['desktop']['width'], 'height' => 1080, 'max_height' => $set['desktop']['max_height']]];
        if ($phoneMax !== 0) $shots[] = ['name' => 'phone', 'device' => 'phone', 'full' => $set['phone']['split'], 'width' => $set['phone']['width'], 'height' => $set['phone']['height'], 'max_height' => $set['phone']['height'] * 40];
        if ($cover) $shots[] = ['name' => 'cover', 'device' => 'desktop', 'full' => false, 'width' => $set['cover']['width'], 'height' => $set['cover']['height']];

        $res = self::capture(['action' => 'shots', 'url' => self::normalize_url($url), 'dir' => $tmp, 'shots' => $shots, 'css' => mb_substr($css, 0, 40000), 'js' => mb_substr($js, 0, 20000), 'freeze' => $set['freeze_header'], 'hide_fixed' => $set['hide_fixed'], 'headed' => $headed], 420);
        if (empty($res['ok'])) return ['ok' => false, 'message' => $url . ': ' . self::explain((string) ($res['message'] ?? ''))];

        $files = [];
        $phones = 0;
        foreach ((array) $res['files'] as $shot) {
            $saved = self::save_shot((string) $shot['file'], $slug, (string) $shot['name'], $index, $phoneIndex, $phoneMax);
            @unlink((string) $shot['file']);
            if ($saved === null) return ['ok' => false, 'message' => 'Could not convert the ' . $shot['name'] . ' screenshot'];
            if ($shot['name'] === 'phone') $phones += count($saved);
            $files = array_merge($files, $saved);
        }
        @rmdir($tmp);
        return ['ok' => true, 'files' => $files, 'phones' => $phones];
    }

    private static function save_shot(string $source, string $slug, string $slot, int $index, int $phoneIndex, int $phoneMax): ?array
    {
        $set = self::settings();
        $dir = self::images_dir($slug) . '/web/website';
        if ($slot === 'phone') return self::split_phone($source, $slug, max(1, $phoneIndex), $phoneMax, $index === 1);
        if ($slot === 'cover') {
            $saved = self::to_webp($source, $dir . '/desktop/web_desktop_0.webp', $set['cover']['width'], $set['cover']['height'], 'cover');
            return $saved === null ? null : [$saved];
        }
        $saved = self::to_webp($source, $dir . '/desktop/web-' . str_pad((string) $index, 2, '0', STR_PAD_LEFT) . '.webp', $set['desktop']['width'], $set['desktop']['max_height'], 'width');
        return $saved === null ? null : [$saved];
    }

    private static function phone_target(string $slug, int $n): string
    {
        return self::images_dir($slug) . '/web/website/phone/' . ($n === 1 ? 'web_phone_0' : 'web-phone-' . str_pad((string) $n, 2, '0', STR_PAD_LEFT)) . '.webp';
    }

    private static function split_phone(string $source, string $slug, int $start, int $max, bool $home = false): ?array
    {
        $set = self::settings();
        $w = $set['phone']['width'];
        $h = $set['phone']['height'];
        @ini_set('memory_limit', '2048M');
        $img = @imagecreatefromstring((string) @file_get_contents($source));
        if (!$img) return null;
        $sw = imagesx($img);
        $sh = imagesy($img);
        $files = [];
        $n = $start;
        $y = 0;
        $save = static function ($out, int $n) use ($slug, &$files): void {
            $target = self::phone_target($slug, $n);
            if (!is_dir(dirname($target))) mkdir(dirname($target), 0777, true);
            if (imagewebp($out, $target, self::settings()['quality']['screenshots'])) $files[] = self::relative($target);
            imagedestroy($out);
        };
        if ($home && $max !== 0) {
            $fw = $set['phone_first']['width'];
            $fh = $set['phone_first']['height'];
            $region = (int) round($sw * $fh / $fw);
            $take = min($region, $sh);
            $out = imagecreatetruecolor($fw, max(1, (int) round($take * $fw / $sw)));
            imagecopyresampled($out, $img, 0, 0, 0, 0, $fw, imagesy($out), $sw, $take);
            $save($out, $n++);
            $y = $region;
            if ($max > 0) $max--;
            if ($max === 0 || !$set['phone']['split']) {
                imagedestroy($img);
                return $files;
            }
        }
        $scale = $w / $sw;
        $slice = (int) round($h / $scale);
        $rest = $sh - $y;
        $count = $rest <= 0 ? 0 : ($y === 0 && $rest < $slice ? 1 : (int) floor($rest / $slice));
        if (!$set['phone']['split']) $count = min($count, 1);
        if ($max > 0) $count = min($count, $max);
        for ($k = 0; $k < $count; $k++) {
            $height = min($slice, $rest);
            $out = imagecreatetruecolor($w, max(1, (int) round($height * $scale)));
            imagecopyresampled($out, $img, 0, 0, 0, $y + $k * $slice, $w, imagesy($out), $sw, $height);
            $save($out, $n++);
        }
        imagedestroy($img);
        return $files;
    }

    public static function capture_logo(string $slug, string $url, array $logo, bool $headed = false): array
    {
        $check = self::check_slug($slug);
        if ($check !== '') return ['ok' => false, 'message' => $check];
        $tmp = self::tmp_dir();
        $res = self::capture(['action' => 'logo', 'url' => self::normalize_url($url), 'logo' => $logo, 'out' => $tmp . '/logo.png', 'max' => self::LOGO_MAX, 'headed' => $headed], 180);
        if (empty($res['ok'])) return $res;
        $target = self::images_dir($slug) . '/logo/logo.webp';
        $saved = self::to_webp((string) $res['file'], $target, self::LOGO_MAX, self::LOGO_MAX, 'fit');
        @unlink((string) $res['file']);
        @rmdir($tmp);
        if ($saved === null) return ['ok' => false, 'message' => 'Could not convert the logo'];
        if (!empty($res['svg_markup'])) file_put_contents(dirname($target) . '/logo.svg', (string) $res['svg_markup']);
        return ['ok' => true, 'file' => $saved, 'svg' => !empty($res['svg'])];
    }

    public static function create(array $input): array
    {
        $slug = self::slugify((string) ($input['slug'] ?? ''));
        if ($slug === '') return ['ok' => false, 'message' => 'slug is required'];
        $items = platform_read_data_file(self::DATA_FILE);
        if ($items === null) return ['ok' => false, 'message' => self::DATA_FILE . ' not found'];
        foreach ($items as $item) {
            if (($item['_id'] ?? '') === $slug) return ['ok' => false, 'message' => 'A project with _id "' . $slug . '" already exists'];
        }

        $template = [];
        foreach ($items as $item) {
            if (($item['_id'] ?? '') === (string) ($input['template'] ?? '')) $template = $item;
        }
        if (!$template) return ['ok' => false, 'message' => 'Template project not found'];

        $entry = $template;
        $entry['_id'] = $slug;
        $title = trim((string) ($input['title'] ?? '')) ?: $slug;
        $description = trim((string) ($input['description'] ?? ''));
        $today = date('Y-m-d');
        $url = self::normalize_url((string) ($input['url'] ?? ''));
        $host = (string) parse_url($url, PHP_URL_HOST);

        $entry['settings']['render'] = false;
        unset($entry['settings']['generated']);
        $colors = [];
        foreach (['primary', 'secondary', 'canvas_primary', 'canvas_secondary'] as $key) {
            $hex = self::hex((string) ($input['colors'][$key] ?? ''));
            if ($hex !== '') $colors[$key] = $hex;
        }
        if ($colors) $entry['settings']['appearance']['colors'] = array_merge((array) ($entry['settings']['appearance']['colors'] ?? []), $colors);

        $entry['data']['seo']['title'] = $title;
        $entry['data']['seo']['description'] = $description !== '' ? $description : (string) ($template['data']['seo']['description'] ?? '');
        $entry['data']['seo']['slug'] = $slug;
        $entry['data']['date'] = ['start' => $today, 'end' => $today, 'publish' => $today];
        $entry['data']['web']['urls'] = $host !== '' ? [['url' => $host, 'svg' => 'web']] : [];
        foreach (['platform', 'plugins', 'technology'] as $group) {
            $list = (array) ($entry['data']['web'][$group] ?? []);
            $keys = array_map(fn($x) => (string) ($x['svg'] ?? ''), $list);
            foreach ((array) ($input['tech'] ?? []) as $tech) {
                if (($tech['group'] ?? '') === $group && !in_array($tech['svg'], $keys, true)) {
                    $list[] = ['svg' => (string) $tech['svg'], 'text' => (string) $tech['text']];
                    $keys[] = $tech['svg'];
                }
            }
            if ($list) $entry['data']['web'][$group] = array_values($list);
        }
        $entry['data']['media'] = ['path' => $slug];
        if (is_file(self::images_dir($slug) . '/logo/logo.webp')) $entry['data']['media']['logo'] = ['img' => $slug . '/logo/logo.webp'];
        if (is_file(self::images_dir($slug) . '/thumbnail/thumbnail.webp')) $entry['data']['media']['thumbnail'] = ['default' => $slug . '/thumbnail/thumbnail.webp'];

        $overview = trim((string) ($input['overview'] ?? '')) ?: $entry['data']['seo']['description'];
        foreach ($entry['content'] ?? [] as $i => $block) {
            if (($block['component'] ?? '') === 'project_page' && isset($block['data']['overview'])) {
                $entry['content'][$i]['data']['overview']['text'] = $overview;
            }
        }

        $items[] = $entry;
        if (!platform_write_data_file(self::DATA_FILE, $items)) return ['ok' => false, 'message' => 'Could not write ' . self::DATA_FILE];
        @unlink(self::images_dir($slug) . '/.generated');
        self::register($slug, ['from' => $url, 'template' => (string) $template['_id'], 'at' => $today]);
        PlatformDataService::clear_cache();
        return ['ok' => true, 'entry' => $entry, 'edit_url' => platform_content_edit_url('post', 'project', $slug)];
    }

    public static function thumbnail(string $slug): array
    {
        $result = PlatformThumbnailBuilder::generate($slug, 'default', false, true);
        if (!empty($result['success'])) {
            $items = platform_read_data_file(self::DATA_FILE) ?? [];
            foreach ($items as $i => $item) {
                if (($item['_id'] ?? '') === $slug) {
                    $items[$i]['data']['media']['thumbnail'] = ['default' => $slug . '/thumbnail/thumbnail.webp'];
                    platform_write_data_file(self::DATA_FILE, $items);
                    break;
                }
            }
        }
        if (!empty($result['file'])) $result['file'] = self::relative(self::images_dir($slug) . '/thumbnail/thumbnail.webp');
        return ['ok' => !empty($result['success'])] + $result;
    }

    public static function remove(string $slug): array
    {
        $slug = self::slugify($slug);
        $items = platform_read_data_file(self::DATA_FILE) ?? [];
        $found = false;
        foreach ($items as $i => $item) {
            if (($item['_id'] ?? '') !== $slug) continue;
            if (!self::is_generated($slug) && !isset($item['settings']['generated'])) return ['ok' => false, 'message' => 'Only projects made by Generate → Project can be removed here'];
            array_splice($items, $i, 1);
            $found = true;
            break;
        }
        if ($found && !platform_write_data_file(self::DATA_FILE, $items)) return ['ok' => false, 'message' => 'Could not write ' . self::DATA_FILE];
        if ($found) {
            foreach (glob(ENGINE_PROJECT_ROOT . '/src/content/json/data/*/post/' . self::DATA_FILE) ?: [] as $file) {
                if (realpath($file) === realpath(platform_find_data_file(self::DATA_FILE))) continue;
                $list = json_decode((string) file_get_contents($file), true);
                if (!is_array($list)) continue;
                $kept = array_values(array_filter($list, fn($item) => ($item['_id'] ?? '') !== $slug));
                if (count($kept) !== count($list)) file_put_contents($file, json_encode($kept, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
            }
        }
        $dir = self::images_dir($slug);
        $removedDir = false;
        if ($slug !== '' && is_dir($dir) && ($found || is_file($dir . '/.generated'))) {
            self::rmdir($dir);
            $removedDir = true;
        }
        if ($found) self::register($slug, null);
        if (!$found && !$removedDir) return ['ok' => false, 'message' => 'Nothing generated with the slug "' . $slug . '"'];
        PlatformDataService::clear_cache();
        return ['ok' => true, 'entry' => $found, 'folder' => $removedDir];
    }

    private static function check_slug(string $slug): string
    {
        if ($slug === '' || $slug !== self::slugify($slug)) return 'invalid slug';
        foreach (platform_read_data_file(self::DATA_FILE) ?? [] as $item) {
            if (($item['_id'] ?? '') !== $slug) continue;
            return self::is_generated($slug) || isset($item['settings']['generated']) ? '' : 'The project ' . $slug . ' already exists';
        }
        $dir = self::images_dir($slug);
        if (is_dir($dir) && !is_file($dir . '/.generated') && count(scandir($dir) ?: []) > 2) return 'The folder img/projects/' . $slug . ' already exists';
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        if (!is_file($dir . '/.generated')) file_put_contents($dir . '/.generated', date('c'));
        return '';
    }

    private static function to_webp(string $source, string $target, int $maxW, int $maxH, string $mode): ?string
    {
        if (!is_file($source)) return null;
        @ini_set('memory_limit', '2048M');
        $img = @imagecreatefromstring((string) file_get_contents($source));
        if (!$img) return null;
        $w = imagesx($img);
        $h = imagesy($img);
        $sx = 0;
        $sy = 0;
        $sw = $w;
        $sh = $h;
        if ($mode === 'fit') {
            $scale = min(1, $maxW / $w, $maxH / $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
        } elseif ($mode === 'cover') {
            $scale = max($maxW / $w, $maxH / $h);
            $sw = min($w, (int) round($maxW / $scale));
            $sh = min($h, (int) round($maxH / $scale));
            $sx = (int) floor(($w - $sw) / 2);
            $nw = $maxW;
            $nh = $maxH;
        } else {
            $scale = min(1, $maxW / $w);
            $nw = max(1, (int) round($w * $scale));
            $sh = min($h, (int) floor($maxH / $scale));
            $nh = max(1, (int) round($sh * $scale));
        }
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, $sx, $sy, $nw, $nh, $sw, $sh);
        if (!is_dir(dirname($target))) mkdir(dirname($target), 0777, true);
        $quality = self::settings()['quality'][str_contains(str_replace('\\', '/', $target), '/logo/') ? 'logo' : 'screenshots'];
        $ok = imagewebp($out, $target, $quality);
        imagedestroy($img);
        imagedestroy($out);
        return $ok ? self::relative($target) : null;
    }

    private static function detect(string $html): array
    {
        $out = [];
        foreach (self::TECH as $svg => [$group, $text, $pattern]) {
            if (preg_match($pattern, $html)) $out[] = ['svg' => $svg, 'text' => $text, 'group' => $group];
        }
        return $out;
    }

    private static function rank(array $tech): array
    {
        $found = [];
        foreach ($tech as $t) $found[$t['svg']] = $t['group'];
        $rows = [];
        foreach (platform_read_data_file(self::DATA_FILE) ?? [] as $post) {
            if (self::is_generated((string) ($post['_id'] ?? ''))) continue;
            $web = (array) ($post['data']['web'] ?? []);
            $score = 0;
            $matched = [];
            foreach (['platform' => 4, 'plugins' => 3, 'technology' => 1] as $group => $weight) {
                foreach ((array) ($web[$group] ?? []) as $item) {
                    $key = (string) ($item['svg'] ?? '');
                    if (isset($found[$key])) {
                        $score += $weight;
                        $matched[] = $key;
                    } elseif ($group !== 'technology') {
                        $score -= 1;
                    }
                }
            }
            $cats = (array) ($post['data']['taxonomy']['category'] ?? []);
            if (in_array('Web Projects', $cats, true)) $score += 2;
            $types = implode(' ', (array) ($post['data']['project']['types'] ?? []));
            if (stripos($types, 'presentation') !== false) $score += 2;
            if (($post['settings']['render'] ?? true) !== false) $score += 1;
            $year = (int) substr((string) ($post['data']['date']['publish'] ?? '2000'), 0, 4);
            $score += max(0, min(3, $year - 2022)) * 0.5;
            $rows[] = ['_id' => (string) $post['_id'], 'title' => (string) ($post['data']['seo']['title'] ?? $post['_id']), 'score' => $score, 'matched' => array_values(array_unique($matched))];
        }
        usort($rows, fn($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($rows, 0, 8);
    }

    private static function links(string $origin, array $sitemap, array $links): array
    {
        $out = [];
        $add = static function (string $href, string $text, string $source) use (&$out, $origin) {
            $href = preg_replace('/#.*$/', '', trim($href));
            if ($href === '' || stripos($href, $origin) !== 0) return;
            $path = (string) parse_url($href, PHP_URL_PATH);
            if (preg_match('/\.(pdf|jpe?g|png|gif|webp|svg|zip|docx?|xlsx?|mp4|mp3|xml)$/i', $path)) return;
            if (preg_match('#/(wp-admin|wp-login|wp-json|feed|cart|checkout|my-account|tag|author)(/|$)#i', $path)) return;
            if (str_contains($href, '?')) return;
            $key = rtrim(strtolower($href), '/');
            if (isset($out[$key])) {
                if ($text !== '' && $out[$key]['text'] === '') $out[$key]['text'] = $text;
                if ($source === 'menu') $out[$key]['menu'] = true;
                return;
            }
            $out[$key] = ['url' => $href, 'path' => $path === '' ? '/' : $path, 'text' => $text, 'menu' => $source === 'menu', 'sitemap' => $source === 'sitemap'];
        };
        $add($origin . '/', 'Home', 'menu');
        foreach ($links as $l) $add((string) ($l['href'] ?? ''), (string) ($l['text'] ?? ''), !empty($l['menu']) ? 'menu' : 'page');
        foreach ($sitemap as $l) $add((string) $l, '', 'sitemap');
        $rows = array_values($out);
        foreach ($rows as $i => $row) $rows[$i]['home'] = $i === 0;
        usort($rows, fn($a, $b) => [$b['home'], $b['menu'], substr_count($a['path'], '/')] <=> [$a['home'], $a['menu'], substr_count($b['path'], '/')]);
        return array_slice($rows, 0, 150);
    }

    private static function brand(array $res): string
    {
        $name = trim((string) ($res['site_name'] ?? ''));
        if ($name === '') {
            $parts = preg_split('/\s*[|\-–—:·]\s*/u', (string) ($res['title'] ?? ''));
            usort($parts, fn($a, $b) => mb_strlen($a) <=> mb_strlen($b));
            $name = trim((string) ($parts[0] ?? ''));
        }
        if ($name === '' || !preg_match('/[a-z]/i', $name)) {
            $host = preg_replace('/^www\./', '', (string) parse_url((string) ($res['origin'] ?? ''), PHP_URL_HOST));
            $name = ucfirst(explode('.', $host)[0]);
        }
        return $name;
    }

    private static function title_from_template(string $brand, string $templateId): string
    {
        $kinds = ['presentation', 'website', 'web', 'online', 'shop', 'store', 'landing', 'application', 'app', 'platform', 'e-commerce', 'ecommerce', 'blog', 'portfolio', 'booking', 'plugin', 'maintenance', 'media', 'redesign'];
        foreach (platform_read_data_file(self::DATA_FILE) ?? [] as $post) {
            if (($post['_id'] ?? '') !== $templateId) continue;
            $words = preg_split('/\s+/', trim((string) ($post['data']['seo']['title'] ?? '')));
            for ($i = 1; $i < count($words); $i++) {
                if (in_array(strtolower($words[$i]), $kinds, true)) return $brand . ' ' . implode(' ', array_slice($words, $i));
            }
        }
        return $brand . ' Website';
    }

    private static function unique_slug(string $slug): string
    {
        $ids = array_map(fn($p) => (string) ($p['_id'] ?? ''), platform_read_data_file(self::DATA_FILE) ?? []);
        $base = $slug;
        for ($i = 2; in_array($slug, $ids, true) || (is_dir(self::images_dir($slug)) && !is_file(self::images_dir($slug) . '/.generated')); $i++) $slug = $base . '-' . $i;
        return $slug;
    }

    public static function hex(string $css): string
    {
        $css = trim($css);
        if (preg_match('/^#([0-9a-f]{6})$/i', $css, $m)) return '#' . strtolower($m[1]);
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $css, $m)) return '#' . strtolower($m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
        if (!preg_match('/rgba?\(\s*(\d+)[,\s]+(\d+)[,\s]+(\d+)(?:[,\s\/]+([\d.]+))?/i', $css, $m)) return '';
        if (isset($m[4]) && (float) $m[4] < 0.5) return '';
        return sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
    }

    private static function light(string $hex): bool
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160;
    }

    private static function contrast(string $a, string $b): float
    {
        $lum = static function (string $hex): float {
            $c = array_map(static function ($v) { $v /= 255; return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4; }, sscanf($hex, '#%02x%02x%02x'));
            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        $x = $lum($a);
        $y = $lum($b);
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function colors(array $res): array
    {
        $c = (array) ($res['colors'] ?? []);
        $primary = '';
        foreach (array_merge([(string) ($res['theme_color'] ?? '')], (array) ($c['buttons'] ?? []), [(string) ($c['header'] ?? ''), (string) ($c['link'] ?? '')]) as $css) {
            $h = self::hex((string) $css);
            if ($h === '' || in_array($h, ['#ffffff', '#000000'], true)) continue;
            $primary = $h;
            break;
        }
        $canvas = self::hex((string) ($c['logo_bg'] ?? '')) ?: self::hex((string) ($c['header'] ?? '')) ?: '#ffffff';
        $canvasText = self::hex((string) ($c['header_text'] ?? ''));
        if ($canvasText === '' || self::contrast($canvas, $canvasText) < 3) $canvasText = self::light($canvas) ? '#1b1b1b' : '#ffffff';
        if ($primary === '') $primary = $canvas !== '#ffffff' ? $canvas : '#1b2b3a';
        return [
            'primary' => $primary,
            'secondary' => self::light($primary) ? '#1b1b1b' : '#ffffff',
            'canvas_primary' => $canvas,
            'canvas_secondary' => $canvasText,
        ];
    }

    private static function capture(array $job, int $timeout): array
    {
        $node = self::node();
        if ($node === '') return ['ok' => false, 'message' => 'Node.js was not found. Run ' . self::status()['install']];
        $script = ENGINE_PROJECT_ROOT . '/dev/platform/tools/site-capture/capture.mjs';
        @set_time_limit($timeout + 30);
        $result = PlatformProcess::run([$node, $script], json_encode($job), $timeout, ['PW_PREFIX' => self::capture_prefix()]);
        $data = json_decode(trim($result['stdout']), true);
        if (!is_array($data)) return ['ok' => false, 'message' => trim($result['stderr']) ?: 'No answer from the capture script (exit ' . $result['code'] . ')'];
        return $data;
    }

    private static function node(): string
    {
        $local = ENGINE_PROJECT_ROOT . '/dev/dependencies/node/' . (PHP_OS_FAMILY === 'Windows' ? 'node.exe' : 'bin/node');
        if (is_file($local)) return $local;
        $env = getenv('DM_NODE');
        if ($env && is_file($env)) return $env;
        $which = PHP_OS_FAMILY === 'Windows' ? 'where node 2>nul' : 'command -v node 2>/dev/null';
        $found = trim((string) @shell_exec($which));
        return $found === '' ? '' : trim(strtok($found, "\r\n"));
    }

    private static function capture_prefix(): string
    {
        return getenv('DM_PW_PREFIX') ?: ENGINE_PROJECT_ROOT . '/dev/dependencies/site-capture';
    }

    private static function tmp_dir(): string
    {
        $dir = sys_get_temp_dir() . '/dm-capture-' . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        return $dir;
    }

    private static function normalize_url(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
        return $url;
    }

    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function relative(string $file): string
    {
        return ltrim(str_replace('\\', '/', substr($file, strlen(ENGINE_PROJECT_ROOT))), '/');
    }

    private static function rmdir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') continue;
            $path = $dir . '/' . $name;
            is_dir($path) ? self::rmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
