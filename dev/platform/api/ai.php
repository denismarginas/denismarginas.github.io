<?php

header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../preview/engine-bridge.php';
require_once __DIR__ . '/../core/autoload.php';

ini_set('display_errors', '0');
@set_time_limit(600);

function platform_ai_send(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

function platform_ai_clean_messages(array $messages): array
{
    $out = [];
    foreach ($messages as $m) {
        if (!is_array($m) || !in_array($m['role'] ?? '', ['user', 'assistant', 'tool'], true)) continue;
        if ($m['role'] === 'user') $out[] = ['role' => 'user', 'text' => (string) ($m['text'] ?? '')];
        elseif ($m['role'] === 'assistant') {
            $msg = ['role' => 'assistant', 'text' => (string) ($m['text'] ?? ''), 'calls' => []];
            foreach ((array) ($m['calls'] ?? []) as $c) $msg['calls'][] = ['id' => (string) ($c['id'] ?? ''), 'name' => (string) ($c['name'] ?? ''), 'args' => (array) ($c['args'] ?? [])];
            if (!empty($m['gemini_parts']) && is_array($m['gemini_parts'])) $msg['gemini_parts'] = $m['gemini_parts'];
            if (!empty($m['reasoning'])) $msg['reasoning'] = (string) $m['reasoning'];
            $out[] = $msg;
        } else {
            $results = [];
            foreach ((array) ($m['results'] ?? []) as $r) $results[] = ['id' => (string) ($r['id'] ?? ''), 'name' => (string) ($r['name'] ?? ''), 'result' => $r['result'] ?? null];
            $out[] = ['role' => 'tool', 'results' => $results];
        }
    }
    return $out;
}

function platform_ai_loop(string $provider, string $model, string $mode, array $messages, array $context): array
{
    $tools = PlatformAiTools::definitions($mode);
    $system = PlatformAiTools::system($mode, $context);
    $added = [];
    for ($step = 0; $step < 12; $step++) {
        $answer = PlatformAi::chat($provider, $model, $system, array_merge($messages, $added), $tools);
        $assistant = $answer['message'];
        $added[] = $assistant;
        if (!$assistant['calls']) return ['messages' => $added, 'pending' => []];

        $pending = [];
        foreach ($assistant['calls'] as $call) {
            if (PlatformAiTools::exists($call['name'], $mode) && PlatformAiTools::is_write($call['name'])) {
                $pending[] = ['id' => $call['id'], 'name' => $call['name'], 'args' => $call['args'], 'preview' => PlatformAiTools::preview($call['name'], $call['args'])];
            }
        }
        if ($pending) return ['messages' => $added, 'pending' => $pending];

        $results = [];
        foreach ($assistant['calls'] as $call) {
            $result = PlatformAiTools::exists($call['name'], $mode) ? PlatformAiTools::run($call['name'], $call['args']) : ['error' => 'Tool not available in ' . $mode . ' mode'];
            $results[] = ['id' => $call['id'], 'name' => $call['name'], 'result' => $result];
        }
        $added[] = ['role' => 'tool', 'results' => $results];
    }
    $added[] = ['role' => 'assistant', 'text' => 'I stopped after 12 tool steps. Tell me how to continue.', 'calls' => []];
    return ['messages' => $added, 'pending' => []];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET') {
    platform_ai_send(['ok' => true] + PlatformAi::public_state());
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    platform_ai_send(['ok' => false, 'message' => 'Expected JSON'], 400);
    exit;
}

try {
    $action = (string) ($input['action'] ?? '');
    if ($action === 'settings') {
        PlatformAi::save((array) ($input['settings'] ?? []));
        platform_ai_send(['ok' => true] + PlatformAi::public_state());
        exit;
    }
    if ($action === 'key') {
        $provider = (string) ($input['provider'] ?? '');
        if (!isset(PlatformAi::PROVIDERS[$provider])) throw new RuntimeException('Unknown provider');
        if (!PlatformSecrets::set($provider, (string) ($input['key'] ?? ''))) throw new RuntimeException('Could not save the key');
        platform_ai_send(['ok' => true] + PlatformAi::public_state());
        exit;
    }
    if ($action === 'models') {
        $models = PlatformAi::models((string) ($input['provider'] ?? ''));
        platform_ai_send(['ok' => true, 'models' => $models] + PlatformAi::public_state());
        exit;
    }
    if ($action === 'test') {
        $provider = (string) ($input['provider'] ?? '');
        $answer = PlatformAi::chat($provider, (string) ($input['model'] ?? ''), 'Answer in one short sentence.', [['role' => 'user', 'text' => 'Say hello and name the model you are.']], []);
        platform_ai_send(['ok' => true, 'text' => $answer['message']['text']]);
        exit;
    }

    $config = PlatformAi::config();
    $provider = isset(PlatformAi::PROVIDERS[$input['provider'] ?? '']) ? (string) $input['provider'] : $config['provider'];
    $model = (string) ($input['model'] ?? '') ?: $config['providers'][$provider]['model'];
    $mode = ($input['mode'] ?? 'ask') === 'agent' ? 'agent' : 'ask';
    $context = array_filter(array_map('strval', (array) ($input['context'] ?? [])), fn($v) => $v !== '' && strlen($v) < 200);
    $messages = platform_ai_clean_messages((array) ($input['messages'] ?? []));

    if ($action === 'chat') {
        platform_ai_send(['ok' => true] + platform_ai_loop($provider, $model, $mode, $messages, $context));
        exit;
    }

    if ($action === 'resume') {
        $last = end($messages);
        if (!$last || $last['role'] !== 'assistant' || !$last['calls']) throw new RuntimeException('Nothing to resume');
        $decisions = (array) ($input['decisions'] ?? []);
        $results = [];
        foreach ($last['calls'] as $call) {
            if (!PlatformAiTools::exists($call['name'], $mode)) {
                $result = ['error' => 'Tool not available in ' . $mode . ' mode'];
            } elseif (PlatformAiTools::is_write($call['name'])) {
                $result = ($decisions[$call['id']] ?? '') === 'apply' ? PlatformAiTools::run($call['name'], $call['args']) : ['cancelled' => true, 'message' => 'The user did not apply this change.'];
            } else {
                $result = PlatformAiTools::run($call['name'], $call['args']);
            }
            $results[] = ['id' => $call['id'], 'name' => $call['name'], 'result' => $result];
        }
        $toolMessage = ['role' => 'tool', 'results' => $results];
        $next = platform_ai_loop($provider, $model, $mode, array_merge($messages, [$toolMessage]), $context);
        $next['messages'] = array_merge([$toolMessage], $next['messages']);
        platform_ai_send(['ok' => true] + $next);
        exit;
    }

    if ($action === 'image') {
        $image = PlatformAi::image((string) ($input['prompt'] ?? ''));
        platform_ai_send(['ok' => true, 'data_uri' => 'data:' . $image['mime'] . ';base64,' . base64_encode($image['bytes']), 'model' => $image['model']]);
        exit;
    }

    platform_ai_send(['ok' => false, 'message' => 'Unknown action'], 400);
} catch (Throwable $e) {
    platform_ai_send(['ok' => false, 'message' => $e->getMessage()], 422);
}
