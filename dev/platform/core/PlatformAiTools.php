<?php

class PlatformAiTools
{
    private const KINDS = ['post', 'taxonomy', 'collection'];
    private const MAX_RESULT = 40000;

    public static function definitions(string $mode): array
    {
        $kind = ['type' => 'string', 'description' => 'Content kind', 'enum' => self::KINDS];
        $type = ['type' => 'string', 'description' => 'Content type key from list_content_types, e.g. project, page, category, job'];
        $tools = [
            ['name' => 'list_content_types', 'description' => 'Lists every content type (posts, taxonomies, collections) with its data file, label and whether it is routable.', 'params' => [], 'required' => [], 'write' => false],
            ['name' => 'list_entries', 'description' => 'Lists the entries of one content type: _id, title, render flag, and the total count. Optional search keeps only entries whose JSON contains the text anywhere (title, technologies, plugins, categories, texts), so use it to count or find entries by any property instead of reading them one by one.', 'params' => ['kind' => $kind, 'type' => $type, 'search' => ['type' => 'string', 'description' => 'Optional text searched in the whole entry JSON, e.g. elementor, woocommerce, Web Projects']], 'required' => ['kind', 'type'], 'write' => false],
            ['name' => 'get_entry', 'description' => 'Returns the full JSON of one entry.', 'params' => ['kind' => $kind, 'type' => $type, 'id' => ['type' => 'string', 'description' => 'Entry _id']], 'required' => ['kind', 'type', 'id'], 'write' => false],
            ['name' => 'list_components', 'description' => 'Lists the site components that can be used as content blocks, with a one-line summary and the post types they are meant for.', 'params' => ['post_type' => ['type' => 'string', 'description' => 'Optional post type to filter by']], 'required' => [], 'write' => false],
            ['name' => 'get_component', 'description' => 'Returns component.json of a site component: description of its data options and dependencies.', 'params' => ['name' => ['type' => 'string', 'description' => 'Component folder name']], 'required' => ['name'], 'write' => false],
            ['name' => 'analyze_website', 'description' => 'Opens a live website in a headless browser and returns its title, description, detected technologies, colours, main pages, page text and the best matching existing projects to use as a template. Slow (up to a minute).', 'params' => ['url' => ['type' => 'string', 'description' => 'Website URL']], 'required' => ['url'], 'write' => false],
            ['name' => 'open_project_generator', 'description' => 'Gives the user a link that opens Generate → Project with the website and template filled in, to capture screenshots, logo and create the project there.', 'params' => ['url' => ['type' => 'string', 'description' => 'Website URL'], 'template' => ['type' => 'string', 'description' => 'Optional _id of the template project']], 'required' => ['url'], 'write' => false],
            ['name' => 'preview_link', 'description' => 'Returns the admin preview link of an entry so the user can open the rendered page.', 'params' => ['id' => ['type' => 'string', 'description' => 'Entry _id']], 'required' => ['id'], 'write' => false],
        ];
        if ($mode !== 'agent') return $tools;
        return array_merge($tools, [
            ['name' => 'save_entry', 'description' => 'Creates or replaces one entry in the data file of a content type (default language). Send the complete entry JSON. The user reviews and applies it.', 'params' => ['kind' => $kind, 'type' => $type, 'entry_json' => ['type' => 'string', 'description' => 'The complete entry as a JSON string, with _id'], 'create' => ['type' => 'boolean', 'description' => 'true for a new entry, false to replace the entry with the same _id']], 'required' => ['kind', 'type', 'entry_json', 'create'], 'write' => true],
            ['name' => 'add_content_type', 'description' => 'Adds a new content type to data_settings_types.json and creates its empty data file. The user reviews and applies it.', 'params' => ['kind' => $kind, 'key' => ['type' => 'string', 'description' => 'snake_case type key'], 'config_json' => ['type' => 'string', 'description' => 'Type config JSON (label, file, root, routable, structure, seo, global paths...). file defaults to data_<kind>_<key>.json'], 'singular' => ['type' => 'string', 'description' => 'Singular label'], 'plural' => ['type' => 'string', 'description' => 'Plural label']], 'required' => ['kind', 'key', 'config_json'], 'write' => true],
            ['name' => 'generate_image', 'description' => 'Generates an image with the image model and saves it as WebP under src/content/img/. The user reviews and applies it.', 'params' => ['prompt' => ['type' => 'string', 'description' => 'Detailed image prompt'], 'path' => ['type' => 'string', 'description' => 'Target path inside src/content/img without extension, e.g. projects/zozo/case-study/banner'], 'max_width' => ['type' => 'string', 'description' => 'Optional max width in px, default 1920']], 'required' => ['prompt', 'path'], 'write' => true],
        ]);
    }

    public static function is_write(string $name): bool
    {
        foreach (self::definitions('agent') as $t) {
            if ($t['name'] === $name) return $t['write'];
        }
        return false;
    }

    public static function exists(string $name, string $mode): bool
    {
        foreach (self::definitions($mode) as $t) {
            if ($t['name'] === $name) return true;
        }
        return false;
    }

    public static function system(string $mode, array $context): string
    {
        $types = [];
        foreach (platform_get_content_types() ?? [] as $kind => $list) {
            foreach ((array) $list as $key => $cfg) $types[] = $kind . ':' . $key . ' (' . ($cfg['file'] ?? '') . ')';
        }
        $page = trim(implode(' ', array_map(fn($k, $v) => $k . '=' . $v, array_keys($context), $context)));
        return implode("\n", [
            'You are the assistant inside Portfolio CMS, the file-based CMS and static site generator of Denis Marginas\' portfolio (web developer). Content lives in JSON files; pages are lists of component blocks; the site is rendered to static HTML in dist/.',
            'Entry shape: { "_id": "slug", "data": { "seo": { "title", "description", "keywords", "slug", "index" }, "taxonomy": { "category": [...] }, "media": { "path", "logo", "thumbnail" }, ... }, "content": [ { "component": "name", "data": { ... }, "children": [ ... ] } ], "settings": { "render": true, "search": true } }.',
            'Before writing an entry, read a similar existing entry with get_entry and copy its structure; use only components that exist (list_components / get_component). Keep _id lowercase-with-dashes. New entries should start with settings.render false unless the user asks otherwise.',
            'Content types: ' . implode(', ', $types) . '.',
            'To create a project from a live website (screenshots, logo, thumbnail) use analyze_website and then open_project_generator; the generator tab does the capture.',
            $mode === 'agent'
                ? 'Mode: Agent. You may propose changes with save_entry, add_content_type and generate_image; each change is shown to the user who applies or cancels it. Explain briefly what you change.'
                : 'Mode: Ask. You can read data but cannot change files. If the user wants a change, describe it and tell them to switch to Agent mode.',
            $page !== '' ? 'The user is on the admin page: ' . $page . '.' : '',
            'Answer in the language the user writes in. Be concise.',
        ]);
    }

    public static function run(string $name, array $args): array
    {
        try {
            $result = match ($name) {
                'list_content_types' => self::list_content_types(),
                'list_entries' => self::list_entries((string) ($args['kind'] ?? ''), (string) ($args['type'] ?? ''), (string) ($args['search'] ?? '')),
                'get_entry' => self::get_entry((string) ($args['kind'] ?? ''), (string) ($args['type'] ?? ''), (string) ($args['id'] ?? '')),
                'list_components' => self::list_components((string) ($args['post_type'] ?? '')),
                'get_component' => self::get_component((string) ($args['name'] ?? '')),
                'analyze_website' => self::analyze_website((string) ($args['url'] ?? '')),
                'open_project_generator' => ['link' => '?page=generate&tab=project&url=' . rawurlencode((string) ($args['url'] ?? '')) . (!empty($args['template']) ? '&template=' . rawurlencode((string) $args['template']) : '')],
                'preview_link' => ['link' => 'preview/?_id=' . rawurlencode((string) ($args['id'] ?? ''))],
                'save_entry' => self::save_entry((string) ($args['kind'] ?? ''), (string) ($args['type'] ?? ''), (string) ($args['entry_json'] ?? ''), filter_var($args['create'] ?? false, FILTER_VALIDATE_BOOLEAN)),
                'add_content_type' => self::add_content_type((string) ($args['kind'] ?? ''), (string) ($args['key'] ?? ''), (string) ($args['config_json'] ?? ''), (string) ($args['singular'] ?? ''), (string) ($args['plural'] ?? '')),
                'generate_image' => self::generate_image((string) ($args['prompt'] ?? ''), (string) ($args['path'] ?? ''), (int) ($args['max_width'] ?? 1920)),
                default => ['error' => 'Unknown tool ' . $name],
            };
        } catch (Throwable $e) {
            $result = ['error' => $e->getMessage()];
        }
        return self::limit($result);
    }

    public static function preview(string $name, array $args): array
    {
        if ($name === 'save_entry') {
            $entry = json_decode((string) ($args['entry_json'] ?? ''), true);
            $title = is_array($entry) ? platform_content_title($entry) : '';
            $create = filter_var($args['create'] ?? false, FILTER_VALIDATE_BOOLEAN);
            return ['title' => ($create ? 'Create ' : 'Update ') . ($args['kind'] ?? '') . ':' . ($args['type'] ?? '') . ' · ' . (is_array($entry) ? ($entry['_id'] ?? '?') : 'invalid JSON'), 'detail' => $title, 'json' => is_array($entry) ? $entry : (string) ($args['entry_json'] ?? '')];
        }
        if ($name === 'add_content_type') {
            return ['title' => 'Add content type ' . ($args['kind'] ?? '') . ':' . ($args['key'] ?? ''), 'detail' => trim(($args['singular'] ?? '') . ' / ' . ($args['plural'] ?? ''), ' /'), 'json' => json_decode((string) ($args['config_json'] ?? ''), true) ?? (string) ($args['config_json'] ?? '')];
        }
        if ($name === 'generate_image') {
            return ['title' => 'Generate image → src/content/img/' . self::image_path((string) ($args['path'] ?? '')) . '.webp', 'detail' => (string) ($args['prompt'] ?? ''), 'json' => null];
        }
        return ['title' => $name, 'detail' => '', 'json' => $args];
    }

    private static function limit(array $result): array
    {
        $json = (string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (strlen($json) <= self::MAX_RESULT) return $result;
        return ['truncated' => true, 'json' => mb_substr($json, 0, self::MAX_RESULT)];
    }

    private static function type_config(string $kind, string $type): array
    {
        $cfg = platform_get_content_types()[$kind][$type] ?? null;
        if (!is_array($cfg) || empty($cfg['file'])) throw new RuntimeException('Unknown content type ' . $kind . ':' . $type);
        return $cfg;
    }

    private static function list_content_types(): array
    {
        $out = [];
        foreach (platform_get_content_types() ?? [] as $kind => $list) {
            foreach ((array) $list as $key => $cfg) {
                $labels = platform_content_type_labels((string) $kind, (string) $key);
                $out[] = ['kind' => $kind, 'type' => $key, 'label' => $labels['plural'] ?: ($cfg['label'] ?? $key), 'file' => $cfg['file'] ?? '', 'routable' => $kind === 'collection' ? ($cfg['routable'] ?? false) === true : ($cfg['routable'] ?? true) !== false, 'popup' => $cfg['popup'] ?? null];
            }
        }
        return ['types' => $out];
    }

    private static function list_entries(string $kind, string $type, string $search): array
    {
        $cfg = self::type_config($kind, $type);
        $rows = [];
        $needle = mb_strtolower(trim($search));
        foreach (platform_read_data_file($cfg['file']) ?? [] as $entry) {
            if (!is_array($entry)) continue;
            $id = (string) ($entry['_id'] ?? '');
            $title = platform_content_title($entry, $cfg['title_path'] ?? null);
            if ($needle !== '' && !str_contains(mb_strtolower($id . ' ' . $title . ' ' . json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), $needle)) continue;
            $rows[] = ['_id' => $id, 'title' => $title, 'render' => ($entry['settings']['render'] ?? true) !== false];
        }
        return ['count' => count($rows), 'entries' => array_slice($rows, 0, 300)];
    }

    private static function get_entry(string $kind, string $type, string $id): array
    {
        $cfg = self::type_config($kind, $type);
        foreach (platform_read_data_file($cfg['file']) ?? [] as $entry) {
            if (($entry['_id'] ?? '') === $id) return ['entry' => $entry];
        }
        throw new RuntimeException('No entry ' . $id . ' in ' . $cfg['file']);
    }

    private static function list_components(string $postType): array
    {
        $out = [];
        foreach (glob(ENGINE_PROJECT_ROOT . '/src/components/*/component.json') ?: [] as $file) {
            $c = json_decode((string) file_get_contents($file), true);
            if (!is_array($c)) continue;
            $types = (array) ($c['post_types'] ?? []);
            if ($postType !== '' && $types && !in_array($postType, $types, true)) continue;
            $out[] = ['name' => (string) ($c['name'] ?? basename(dirname($file))), 'summary' => (string) ($c['summary'] ?? $c['title'] ?? ''), 'post_types' => $types];
        }
        return ['components' => $out];
    }

    private static function get_component(string $name): array
    {
        $name = preg_replace('/[^a-z0-9_\-]/i', '', $name);
        $file = ENGINE_PROJECT_ROOT . '/src/components/' . $name . '/component.json';
        if (!is_file($file)) throw new RuntimeException('Unknown component ' . $name);
        return ['component' => json_decode((string) file_get_contents($file), true)];
    }

    private static function analyze_website(string $url): array
    {
        $a = PlatformProjectGenerator::analyze($url);
        if (empty($a['ok'])) throw new RuntimeException($a['message'] ?? 'Analyze failed');
        return [
            'note' => !empty($a['offline']) ? $a['message'] . ' Tell the user to upload screenshots in Generate → Project.' : '',
            'url' => $a['url'], 'brand' => $a['brand'], 'suggested_title' => $a['title'], 'suggested_slug' => $a['slug'],
            'description' => $a['description'], 'lang' => $a['lang'], 'technologies' => array_column($a['tech'], 'text'),
            'colors' => $a['colors'], 'templates' => array_slice($a['templates'], 0, 5),
            'pages' => array_map(fn($l) => $l['path'] . ($l['text'] !== '' ? ' (' . $l['text'] . ')' : ''), array_slice($a['links'], 0, 40)),
            'text' => mb_substr($a['text'], 0, 4000),
        ];
    }

    private static function save_entry(string $kind, string $type, string $json, bool $create): array
    {
        $cfg = self::type_config($kind, $type);
        $entry = json_decode($json, true);
        if (!is_array($entry) || trim((string) ($entry['_id'] ?? '')) === '') throw new RuntimeException('entry_json must be an object with _id');
        $id = (string) $entry['_id'];
        $items = platform_read_data_file($cfg['file']) ?? [];
        $index = null;
        foreach ($items as $i => $item) {
            if (($item['_id'] ?? '') === $id) $index = $i;
        }
        if ($create && $index !== null) throw new RuntimeException('An entry with _id ' . $id . ' already exists');
        if (!$create && $index === null) throw new RuntimeException('No entry with _id ' . $id . ' to update');
        if ($create) $items[] = $entry;
        else $items[$index] = $entry;
        if (!platform_write_data_file($cfg['file'], $items)) throw new RuntimeException('Could not write ' . $cfg['file']);
        return ['saved' => $id, 'file' => $cfg['file'], 'edit' => platform_content_edit_url($kind, $type, $id)];
    }

    private static function add_content_type(string $kind, string $key, string $json, string $singular, string $plural): array
    {
        if (!in_array($kind, self::KINDS, true)) throw new RuntimeException('Unknown kind');
        $key = strtolower((string) preg_replace('/[^a-z0-9_]/i', '_', $key));
        if ($key === '') throw new RuntimeException('key is required');
        $config = json_decode($json, true);
        if (!is_array($config)) throw new RuntimeException('config_json must be an object');
        $path = ENGINE_PROJECT_ROOT . '/src/content/json/data/settings/data_settings_types.json';
        $types = json_decode((string) file_get_contents($path), true);
        if (isset($types[$kind][$key])) throw new RuntimeException('Type ' . $kind . ':' . $key . ' already exists');
        $config['file'] = preg_match('/^data_[a-z0-9_]+\.json$/', (string) ($config['file'] ?? '')) ? $config['file'] : 'data_' . $kind . '_' . $key . '.json';
        $config['label'] = (string) ($config['label'] ?? ($plural ?: ucfirst($key)));
        $types[$kind][$key] = $config;
        file_put_contents($path, json_encode($types, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $dir = platform_default_data_dir() . '/' . $kind;
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        if (!is_file($dir . '/' . $config['file'])) file_put_contents($dir . '/' . $config['file'], "[]");
        $labelsFile = platform_default_data_dir() . '/data_types.json';
        $labels = is_file($labelsFile) ? json_decode((string) file_get_contents($labelsFile), true) : [];
        $labels = is_array($labels) ? $labels : [];
        $labels[$kind]['types'][$key] = ['singular' => $singular ?: ucfirst($key), 'plural' => $plural ?: $config['label']];
        file_put_contents($labelsFile, json_encode($labels, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return ['added' => $kind . ':' . $key, 'file' => $config['file'], 'list' => platform_content_list_url($kind, $key)];
    }

    private static function image_path(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $path = (string) preg_replace('/\.(webp|png|jpe?g)$/i', '', $path);
        $path = (string) preg_replace('#[^a-z0-9_\-/]#i', '-', $path);
        return str_contains($path, '..') ? '' : $path;
    }

    private static function generate_image(string $prompt, string $path, int $maxWidth): array
    {
        $path = self::image_path($path);
        if ($path === '' || trim($prompt) === '') throw new RuntimeException('prompt and path are required');
        $image = PlatformAi::image($prompt);
        $img = @imagecreatefromstring($image['bytes']);
        if (!$img) throw new RuntimeException('The image could not be read');
        $w = imagesx($img);
        $h = imagesy($img);
        $maxWidth = max(64, min(3840, $maxWidth ?: 1920));
        if ($w > $maxWidth) {
            $nh = (int) round($h * $maxWidth / $w);
            $scaled = imagecreatetruecolor($maxWidth, $nh);
            imagealphablending($scaled, false);
            imagesavealpha($scaled, true);
            imagecopyresampled($scaled, $img, 0, 0, 0, 0, $maxWidth, $nh, $w, $h);
            imagedestroy($img);
            $img = $scaled;
        }
        $file = ENGINE_PROJECT_ROOT . '/src/content/img/' . $path . '.webp';
        if (!is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
        if (!imagewebp($img, $file, 82)) throw new RuntimeException('Could not write ' . $path . '.webp');
        imagedestroy($img);
        return ['saved' => 'src/content/img/' . $path . '.webp', 'model' => $image['model'], 'width' => min($w, $maxWidth)];
    }
}
