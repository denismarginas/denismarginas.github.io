<?php

require_once __DIR__ . '/../../../utility_project_media/assets/php/utility_project_media.php';

class case_study_explorer
{
    private const PASSTHROUGH = ['post_current_data', 'global_content_path', 'global_img_path', 'global_vid_path'];
    private const SPACING = ['xxs', 'xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl'];
    private const VARS = [
        'gap' => '--case-study-gap',
        'gap_mobile' => '--case-study-gap-mobile',
        'items_gap' => '--case-study-items-gap',
        'items_gap_mobile' => '--case-study-items-gap-mobile',
        'list_width' => '--case-study-list-width',
    ];

    public static function render(array $data = []): string
    {
        $shared = array_intersect_key($data, array_flip(self::PASSTHROUGH));
        $items = array_values(array_filter((array) ($data['items'] ?? []), fn ($item): bool => is_array($item) && self::str($item['title'] ?? '') !== ''));
        $total = count($items);
        if ($total === 0) return '';

        $post = is_array($data['post_current_data'] ?? null) ? $data['post_current_data'] : [];
        $mediaDir = 'src/content/img/projects/' . trim(self::str($post['data']['media']['path'] ?? ''), '/') . '/';
        $thumbs = ($data['thumbnails'] ?? true) !== false;

        $links = [];
        $panels = '';
        foreach ($items as $item) {
            $title = self::str($item['title']);
            $caseId = array_key_exists('id', $item) ? self::str($item['id']) : preg_replace('/[^a-z0-9]/', '', strtolower($title));
            if ($caseId === '') continue;
            $label = strtr(utility_project_media::text('case_studies_item', 'Case study {n} / {total}'), [
                '{n}' => self::pad(count($links) + 1),
                '{total}' => self::pad($total),
            ]);
            $item = array_diff_key($item, array_flip(['transition', 'variant', 'class']));
            $panel = trim((string) PlatformComponentRenderer::render('block_highlight', array_merge($item, $shared, [
                'layout' => 'case_panel',
                'label' => $label,
            ])));
            if ($panel === '') continue;
            $panels .= '<div class="case-study-explorer-panel" id="' . self::e($caseId) . '" role="tabpanel" data-case-study-panel' . ($links === [] ? '' : ' hidden') . '>' . $panel . '</div>';
            $image = trim(str_replace('\\', '/', self::str($item['image'] ?? '')), '/');
            $links[] = [
                'id' => $caseId,
                'text' => $title,
                'image' => $thumbs && $image !== '' ? (str_starts_with($image, 'src/') ? $image : $mediaDir . $image) : '',
            ];
        }
        if ($links === []) return '';

        $vars = ['{total}' => (string) count($links)];
        $head = (string) PlatformComponentRenderer::render('section_head', [
            'kicker' => self::opt($data, 'kicker', utility_project_media::text('case_studies_kicker', 'Case studies')),
            'title' => self::opt($data, 'title', utility_project_media::text('case_studies_title', 'How it <em>works</em>')),
            'text' => strtr(self::opt($data, 'text', utility_project_media::text('case_studies_text', 'The custom work behind this project. Pick a case study from the list.')), $vars),
            'count' => strtr(self::opt($data, 'count', utility_project_media::text('case_studies_count', '{total} case studies')), $vars),
        ]);

        $index = (string) PlatformComponentRenderer::render('anchor_index', [
            'items' => $links,
            'min_items' => 1,
            'spy' => false,
            'label' => utility_project_media::text('nav_case_studies', 'Case studies'),
            'class' => 'case-study-explorer-index',
        ]);

        $arrow = fn (string $dir, string $icon, string $label): string => '<button type="button" class="case-study-explorer-arrow case-study-explorer-arrow-' . $dir . '" data-case-study-' . $dir . ' aria-label="' . self::e($label) . '">'
            . PlatformComponentRenderer::render('svg', ['icon' => $icon, 'class' => 'case-study-explorer-arrow-icon'])
            . '</button>';

        $body = '<div class="case-study-explorer" data-case-study-explorer' . self::style($data) . '>'
            . '<div class="case-study-explorer-nav">'
            . $arrow('prev', 'chevron-left', utility_project_media::text('previous', 'Previous'))
            . $index
            . $arrow('next', 'chevron-right', utility_project_media::text('next', 'Next'))
            . '</div>'
            . '<div class="case-study-explorer-stage">' . $panels . '</div>'
            . '</div>';

        return (string) PlatformComponentRenderer::render('section', [
            'id' => array_key_exists('id', $data) ? self::str($data['id']) : 'case-studies',
            'class' => 'project-section case-study-explorer-section',
            'variant' => $data['variant'] ?? '',
            'children' => $head . $body,
        ]);
    }

    private static function style(array $data): string
    {
        $css = '';
        foreach (self::VARS as $key => $var) {
            $value = self::size($data[$key] ?? null);
            if ($value !== '') $css .= $var . ': ' . $value . '; ';
        }
        return $css !== '' ? ' style="' . self::e(trim($css)) . '"' : '';
    }

    private static function size(mixed $value): string
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)))) return ((float) $value) . 'px';
        if (!is_string($value)) return '';
        $value = strtolower(trim($value));
        if (in_array($value, self::SPACING, true)) return 'var(--dm-spacing-' . $value . ')';
        if (preg_match('/^--[a-z0-9-]+$/', $value)) return 'var(' . $value . ')';
        if (preg_match('/^var\(--[a-z0-9-]+\)$/', $value)) return $value;
        return preg_match('/^\d+(\.\d+)?(px|rem|em|vw|vh|%)$/', $value) ? $value : '';
    }

    private static function opt(array $data, string $key, string $default): string
    {
        return array_key_exists($key, $data) ? self::str($data[$key]) : $default;
    }

    private static function pad(int $n): string
    {
        return str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
