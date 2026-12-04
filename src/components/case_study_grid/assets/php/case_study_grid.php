<?php

require_once __DIR__ . '/../../../utility_project_media/assets/php/utility_project_media.php';

class case_study_grid
{
    private const PASSTHROUGH = ['post_current_data', 'global_content_path', 'global_img_path', 'global_vid_path'];
    private const SPACING = ['xxs', 'xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl'];
    private const VARS = ['gap' => '--case-study-grid-gap', 'gap_mobile' => '--case-study-grid-gap-mobile'];

    public static function render(array $data = []): string
    {
        $shared = array_intersect_key($data, array_flip(self::PASSTHROUGH));
        $items = array_values(array_filter((array) ($data['items'] ?? []), fn ($item): bool => is_array($item) && self::str($item['title'] ?? '') !== ''));
        if ($items === []) return '';

        $wide = array_values(array_filter($items, fn ($item): bool => ($item['grid_wide'] ?? false) === true));
        $rest = array_values(array_filter($items, fn ($item): bool => ($item['grid_wide'] ?? false) !== true));
        if ($wide === [] && count($rest) % 2 === 1) $wide[] = array_pop($rest);
        $ordered = array_merge(
            array_map(fn ($item) => [$item, true], $wide),
            array_map(fn ($item) => [$item, false], $rest)
        );

        $cards = '';
        $count = 0;
        foreach ($ordered as [$item, $isWide]) {
            $title = self::str($item['title']);
            $caseId = array_key_exists('id', $item) ? self::str($item['id']) : preg_replace('/[^a-z0-9]/', '', strtolower($title));
            $hasVideo = !empty($item['video']);
            $label = array_key_exists('label', $item) ? self::str($item['label']) : ($hasVideo
                ? utility_project_media::text('case_study_label_video', 'Showreel')
                : utility_project_media::text('case_study_label', 'Case study'));
            $item = array_diff_key($item, array_flip(['transition', 'variant', 'class']));
            $panel = trim((string) PlatformComponentRenderer::render('block_highlight', array_merge($item, $shared, [
                'layout' => 'case_panel',
                'label' => $label,
            ])));
            if ($panel === '') continue;
            $cards .= '<article class="case-study-grid-card project-panel-surface' . ($isWide ? ' case-study-grid-card-wide' : '') . '"' . ($caseId !== '' ? ' id="' . self::e($caseId) . '"' : '') . '>' . $panel . '</article>';
            $count++;
        }
        if ($cards === '') return '';

        $vars = ['{total}' => (string) $count];
        $head = (string) PlatformComponentRenderer::render('section_head', [
            'kicker' => self::opt($data, 'kicker', utility_project_media::text('case_studies_kicker', 'Case studies')),
            'title' => self::opt($data, 'title', utility_project_media::text('case_studies_title', 'How it <em>works</em>')),
            'text' => strtr(self::opt($data, 'text', ''), $vars),
            'count' => strtr(self::opt($data, 'count', utility_project_media::text('case_studies_count', '{total} case studies')), $vars),
        ]);

        return (string) PlatformComponentRenderer::render('section', [
            'id' => array_key_exists('id', $data) ? self::str($data['id']) : 'case-studies',
            'class' => 'project-section case-study-grid-section',
            'variant' => $data['variant'] ?? '',
            'children' => $head . '<div class="case-study-grid"' . self::style($data) . '>' . $cards . '</div>',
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

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
