<?php

class project_popups
{
    private const PASSTHROUGH = ['global_content_path', 'global_img_path', 'global_vid_path'];

    public static function render(array $data = []): string
    {
        $page = is_array($data['post_current_data'] ?? null) ? $data['post_current_data'] : [];
        $host = trim((string) ($data['host'] ?? $page['_id'] ?? ''));
        if ($host === '') return '';
        $shared = array_intersect_key($data, array_flip(self::PASSTHROUGH));
        $posts = self::posts($host);

        $only = trim((string) ($data['fragment'] ?? ''));
        if ($only !== '') {
            foreach ($posts as $post) {
                if ((string) $post['_id'] === $only) return self::fragment($post, $shared);
            }
            return '';
        }

        $dist = ($GLOBALS['render_target'] ?? '') === 'dist';
        $rel = (string) ($GLOBALS['dist_rel_path'] ?? '');
        $folder = $dist && $rel !== '' ? pathinfo($rel, PATHINFO_FILENAME) . '-popups' : '';
        $dir = '';
        if ($folder !== '') {
            $parent = dirname($rel);
            $dir = ENGINE_PROJECT_ROOT . '/dist/' . ($parent === '.' ? '' : $parent . '/') . $folder;
            foreach (glob($dir . '/*.html') ?: [] as $old) @unlink($old);
        }

        $ids = [];
        foreach ($posts as $post) {
            $html = self::fragment($post, $shared);
            if ($html === '') continue;
            $id = (string) $post['_id'];
            $ids[] = $id;
            if ($dir === '') continue;
            if (!is_dir($dir)) mkdir($dir, 0777, true);
            file_put_contents($dir . '/' . $id . '.html', $html);
        }
        if (!$ids) return '';

        if ($folder !== '') {
            $src = $folder . '/{id}.html';
        } else {
            $link = PlatformPathService::post_link($host);
            $src = $link . (str_contains($link, '?') ? '&' : '?') . 'project_popup={id}';
        }

        return '<div class="project-popup" data-project-popups="' . self::e(implode(' ', $ids)) . '" data-project-popups-src="' . self::e($src) . '" role="dialog" aria-modal="true" hidden>'
            . '<div class="project-popup-backdrop" data-project-popup-close></div>'
            . '<div class="project-popup-window">'
            . '<button type="button" class="project-popup-close" data-project-popup-close aria-label="' . self::e(PlatformTextService::ui('close', 'Close')) . '">'
            . PlatformComponentRenderer::render('svg', ['icon' => 'close', 'class' => 'project-popup-close-icon'])
            . '</button>'
            . '<div class="project-popup-scroll"></div>'
            . '</div></div>';
    }

    private static function fragment(array $post, array $shared): string
    {
        $content = '';
        foreach ((array) ($post['content'] ?? []) as $block) {
            $name = str_replace('-', '_', trim((string) ($block['component'] ?? '')));
            if ($name === '') continue;
            $content .= (string) PlatformComponentRenderer::render($name, array_merge(
                is_array($block['data'] ?? null) ? $block['data'] : [],
                $shared,
                [
                    'post_current_data' => $post,
                    'children' => $block['children'] ?? $block['data']['children'] ?? [],
                    'popup' => true,
                ]
            ));
        }
        if (trim($content) === '') return '';

        $title = trim((string) ($post['data']['seo']['title'] ?? $post['_id']));
        $style = (string) PlatformComponentRenderer::value('utility_appearance_colors', ['post_current_data' => $post, 'output' => 'attribute']);
        return '<div class="project-popup-content" data-project-popup-title="' . self::e($title) . '"' . $style . '>' . $content . '</div>';
    }

    private static function posts(string $host): array
    {
        $posts = [];
        foreach (PlatformDataService::get_valid_post_files() as $file) {
            $type = (string) ($file['name'] ?? '');
            if ($type === '') continue;
            foreach (PlatformDataService::get_all_posts_from_file($type) ?: [] as $post) {
                if (trim((string) ($post['settings']['popup'] ?? '')) === $host && isset($post['_id'])) $posts[] = $post;
            }
        }
        return $posts;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
