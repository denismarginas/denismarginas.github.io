<?php

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../preview/engine-bridge.php';
require_once __DIR__ . '/../core/autoload.php';

ini_set('display_errors', '0');

function platform_project_send(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    platform_project_send(['ok' => true, 'status' => PlatformProjectGenerator::status(), 'templates' => PlatformProjectGenerator::templates()]);
    exit;
}

if (($_GET['action'] ?? '') === 'upload') {
    try {
        $result = PlatformProjectGenerator::save_upload((string) ($_GET['slug'] ?? ''), (string) ($_GET['slot'] ?? ''), (int) ($_GET['index'] ?? 1), (string) file_get_contents('php://input'), (int) ($_GET['phone_index'] ?? 1), (int) ($_GET['phone_max'] ?? 0));
        platform_project_send($result, !empty($result['ok']) ? 200 : 422);
    } catch (Throwable $e) {
        platform_project_send(['ok' => false, 'message' => $e->getMessage()], 500);
    }
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    platform_project_send(['ok' => false, 'message' => 'Expected JSON'], 400);
    exit;
}

try {
    $slug = (string) ($input['slug'] ?? '');
    $url = (string) ($input['url'] ?? '');
    switch ((string) ($input['action'] ?? '')) {
        case 'save_settings':
            $result = ['ok' => true, 'settings' => PlatformProjectGenerator::save_settings((array) ($input['settings'] ?? []))];
            break;
        case 'extension_setup':
            $result = PlatformProjectGenerator::open_extension_setup();
            break;
        case 'install':
            $result = PlatformProjectGenerator::install();
            break;
        case 'analyze':
            $result = PlatformProjectGenerator::analyze($url);
            break;
        case 'analyze_data':
            $result = PlatformProjectGenerator::analyze_data($url, (array) ($input['data'] ?? []));
            break;
        case 'capture':
            $result = PlatformProjectGenerator::capture_page($slug, $url, max(1, (int) ($input['index'] ?? 1)), max(1, (int) ($input['phone_index'] ?? 1)), (int) ($input['phone_max'] ?? 0), !empty($input['cover']), (string) ($input['css'] ?? ''), (string) ($input['js'] ?? ''), !empty($input['headed']));
            break;
        case 'images':
            $result = PlatformProjectGenerator::images($slug);
            break;
        case 'delete_image':
            $result = PlatformProjectGenerator::delete_image($slug, (string) ($input['file'] ?? ''));
            break;
        case 'logo':
            $result = PlatformProjectGenerator::capture_logo($slug, $url, (array) ($input['logo'] ?? []), !empty($input['headed']));
            break;
        case 'create':
            $result = PlatformProjectGenerator::create($input);
            break;
        case 'thumbnail':
            $result = PlatformProjectGenerator::thumbnail($slug);
            break;
        case 'remove':
            $result = PlatformProjectGenerator::remove($slug);
            break;
        default:
            $result = ['ok' => false, 'message' => 'Unknown action'];
    }
    platform_project_send($result, !empty($result['ok']) ? 200 : 422);
} catch (Throwable $e) {
    platform_project_send(['ok' => false, 'message' => $e->getMessage()], 500);
}
