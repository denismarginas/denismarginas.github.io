<?php

class PlatformAi
{
    public const PROVIDERS = [
        'gemini' => [
            'label' => 'Google Gemini',
            'kind' => 'gemini',
            'base' => 'https://generativelanguage.googleapis.com/v1beta',
            'key' => true,
            'model' => 'gemini-flash-latest',
            'image_model' => 'gemini-3.1-flash-image-preview',
            'keys_url' => 'https://aistudio.google.com/apikey',
            'note' => 'Free tier for the Flash text models. Image models are paid.',
        ],
        'deepseek' => [
            'label' => 'DeepSeek',
            'kind' => 'openai',
            'base' => 'https://api.deepseek.com',
            'key' => true,
            'model' => 'deepseek-chat',
            'image_model' => '',
            'keys_url' => 'https://platform.deepseek.com/api_keys',
            'note' => 'Paid, very cheap. Text only.',
        ],
        'anthropic' => [
            'label' => 'Anthropic Claude',
            'kind' => 'anthropic',
            'base' => 'https://api.anthropic.com/v1',
            'key' => true,
            'model' => 'claude-sonnet-5-5',
            'image_model' => '',
            'keys_url' => 'https://console.anthropic.com/settings/keys',
            'note' => 'Paid. Text only.',
        ],
        'openai' => [
            'label' => 'OpenAI',
            'kind' => 'openai',
            'base' => 'https://api.openai.com/v1',
            'key' => true,
            'model' => 'gpt-5-mini',
            'image_model' => 'gpt-image-1',
            'keys_url' => 'https://platform.openai.com/api-keys',
            'note' => 'Paid. Text and images.',
        ],
        'ollama' => [
            'label' => 'Ollama (local)',
            'kind' => 'openai',
            'base' => 'http://127.0.0.1:11434/v1',
            'key' => false,
            'model' => '',
            'image_model' => '',
            'keys_url' => 'https://ollama.com/library',
            'note' => 'Free, runs on this PC. Use a general model (not translategemma) for chat.',
        ],
    ];

    private const MAX_TOKENS = 8192;

    public static function file(): string
    {
        return __DIR__ . '/../data/ai.json';
    }

    public static function config(): array
    {
        $stored = is_file(self::file()) ? json_decode((string) file_get_contents(self::file()), true) : null;
        $stored = is_array($stored) ? $stored : [];
        $providers = [];
        foreach (self::PROVIDERS as $id => $def) {
            $own = is_array($stored['providers'][$id] ?? null) ? $stored['providers'][$id] : [];
            $providers[$id] = [
                'model' => (string) ($own['model'] ?? $def['model']),
                'image_model' => (string) ($own['image_model'] ?? $def['image_model']),
                'models' => array_values(array_filter((array) ($own['models'] ?? []), 'is_string')),
                'base' => (string) ($own['base'] ?? $def['base']),
            ];
        }
        return [
            'provider' => isset(self::PROVIDERS[$stored['provider'] ?? '']) ? $stored['provider'] : 'gemini',
            'image_provider' => isset(self::PROVIDERS[$stored['image_provider'] ?? '']) ? $stored['image_provider'] : 'gemini',
            'mode' => ($stored['mode'] ?? 'ask') === 'agent' ? 'agent' : 'ask',
            'providers' => $providers,
        ];
    }

    public static function save(array $input): array
    {
        $config = self::config();
        foreach (['provider', 'image_provider'] as $key) {
            if (isset($input[$key]) && isset(self::PROVIDERS[$input[$key]])) $config[$key] = $input[$key];
        }
        if (isset($input['mode'])) $config['mode'] = $input['mode'] === 'agent' ? 'agent' : 'ask';
        foreach ((array) ($input['providers'] ?? []) as $id => $values) {
            if (!isset($config['providers'][$id]) || !is_array($values)) continue;
            foreach (['model', 'image_model', 'base'] as $key) {
                if (isset($values[$key]) && is_string($values[$key])) $config['providers'][$id][$key] = trim($values[$key]);
            }
            if (isset($values['models']) && is_array($values['models'])) $config['providers'][$id]['models'] = array_values(array_filter($values['models'], 'is_string'));
        }
        file_put_contents(self::file(), json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX);
        return $config;
    }

    public static function public_state(): array
    {
        $config = self::config();
        $providers = [];
        foreach (self::PROVIDERS as $id => $def) {
            $providers[$id] = [
                'id' => $id,
                'label' => $def['label'],
                'needs_key' => $def['key'],
                'has_key' => !$def['key'] || PlatformSecrets::has($id),
                'keys_url' => $def['keys_url'],
                'note' => $def['note'],
                'images' => $def['image_model'] !== '' || $id === 'gemini',
            ] + $config['providers'][$id];
        }
        return ['config' => $config, 'providers' => $providers, 'encryption' => PlatformSecrets::method(), 'secrets_dir' => 'dev/dependencies/secrets'];
    }

    public static function models(string $provider): array
    {
        $def = self::def($provider);
        $base = self::config()['providers'][$provider]['base'];
        $key = self::key($provider);
        if ($def['kind'] === 'gemini') {
            $r = PlatformHttp::json('GET', $base . '/models?pageSize=500', ['x-goog-api-key' => $key], null, 30);
            $ids = [];
            foreach ((array) ($r['data']['models'] ?? []) as $m) {
                if (!in_array('generateContent', (array) ($m['supportedGenerationMethods'] ?? []), true)) continue;
                $ids[] = preg_replace('#^models/#', '', (string) $m['name']);
            }
        } elseif ($def['kind'] === 'anthropic') {
            $r = PlatformHttp::json('GET', $base . '/models?limit=100', self::anthropic_headers($key), null, 30);
            $ids = array_map(fn($m) => (string) $m['id'], (array) ($r['data']['data'] ?? []));
        } else {
            $r = PlatformHttp::json('GET', $base . '/models', $key !== '' ? ['Authorization' => 'Bearer ' . $key] : [], null, 30);
            $ids = array_map(fn($m) => (string) $m['id'], (array) ($r['data']['data'] ?? []));
        }
        if ($r['error'] !== '') throw new RuntimeException($r['error']);
        sort($ids, SORT_NATURAL | SORT_FLAG_CASE);
        self::save(['providers' => [$provider => ['models' => $ids]]]);
        return $ids;
    }

    public static function chat(string $provider, string $model, string $system, array $messages, array $tools): array
    {
        $def = self::def($provider);
        $base = self::config()['providers'][$provider]['base'];
        $key = self::key($provider);
        if ($model === '') $model = self::config()['providers'][$provider]['model'];
        if ($model === '') throw new RuntimeException('Choose a model for ' . $def['label'] . ' in Settings → AI Bot.');
        if ($def['kind'] === 'gemini') return self::chat_gemini($base, $key, $model, $system, $messages, $tools);
        if ($def['kind'] === 'anthropic') return self::chat_anthropic($base, $key, $model, $system, $messages, $tools);
        return self::chat_openai($base, $key, $model, $system, $messages, $tools);
    }

    public static function image(string $prompt, ?string $provider = null, ?string $model = null): array
    {
        $config = self::config();
        $provider = $provider ?: $config['image_provider'];
        $def = self::def($provider);
        $model = $model ?: $config['providers'][$provider]['image_model'];
        if ($model === '') throw new RuntimeException('No image model is set for ' . $def['label'] . '.');
        $base = $config['providers'][$provider]['base'];
        $key = self::key($provider);
        if ($def['kind'] === 'gemini') {
            $r = self::post($base . '/models/' . rawurlencode($model) . ':generateContent', ['x-goog-api-key' => $key], [
                'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
                'generationConfig' => ['responseModalities' => ['TEXT', 'IMAGE']],
            ], 180);
            if ($r['error'] !== '') throw new RuntimeException($r['error']);
            foreach ((array) ($r['data']['candidates'][0]['content']['parts'] ?? []) as $part) {
                $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                if (is_array($inline) && !empty($inline['data'])) return ['bytes' => base64_decode($inline['data']), 'mime' => (string) ($inline['mimeType'] ?? $inline['mime_type'] ?? 'image/png'), 'model' => $model];
            }
            throw new RuntimeException('The model answered without an image.');
        }
        if ($provider === 'openai') {
            $r = self::post($base . '/images/generations', ['Authorization' => 'Bearer ' . $key], ['model' => $model, 'prompt' => $prompt, 'size' => '1536x1024', 'n' => 1], 240);
            if ($r['error'] !== '') throw new RuntimeException($r['error']);
            $b64 = (string) ($r['data']['data'][0]['b64_json'] ?? '');
            if ($b64 === '') throw new RuntimeException('The model answered without an image.');
            return ['bytes' => base64_decode($b64), 'mime' => 'image/png', 'model' => $model];
        }
        throw new RuntimeException($def['label'] . ' cannot generate images.');
    }

    public static function read_url(string $url, string $prompt): array
    {
        $config = self::config();
        $model = $config['providers']['gemini']['model'] ?: self::PROVIDERS['gemini']['model'];
        $r = self::post(rtrim($config['providers']['gemini']['base'], '/') . '/models/' . rawurlencode($model) . ':generateContent', ['x-goog-api-key' => self::key('gemini')], [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'tools' => [['url_context' => new stdClass()]],
        ], 120);
        if ($r['error'] !== '') throw new RuntimeException($r['error']);
        $text = '';
        foreach ((array) ($r['data']['candidates'][0]['content']['parts'] ?? []) as $part) {
            if (isset($part['text']) && empty($part['thought'])) $text .= (string) $part['text'];
        }
        $status = (string) ($r['data']['candidates'][0]['urlContextMetadata']['urlMetadata'][0]['urlRetrievalStatus'] ?? $r['data']['candidates'][0]['url_context_metadata']['url_metadata'][0]['url_retrieval_status'] ?? '');
        if ($status !== '' && !str_contains($status, 'SUCCESS')) throw new RuntimeException('Gemini could not open the page (' . $status . ')');
        return ['text' => $text, 'model' => $model];
    }

    private static function post(string $url, array $headers, array $body, int $timeout): array
    {
        for ($try = 0; ; $try++) {
            $r = PlatformHttp::json('POST', $url, $headers, $body, $timeout);
            if ($try >= 2 || !in_array($r['status'], [429, 500, 503], true)) return $r;
            $wait = preg_match('/retry in ([\d.]+)s/i', $r['error'], $m) ? (float) $m[1] : ($r['status'] === 429 ? 20 : 4);
            if ($wait > 45 || str_contains($r['error'], 'per day')) return $r;
            usleep((int) (($wait + 1) * 1000000));
        }
    }

    private static function def(string $provider): array
    {
        if (!isset(self::PROVIDERS[$provider])) throw new RuntimeException('Unknown provider ' . $provider);
        return self::PROVIDERS[$provider];
    }

    private static function key(string $provider): string
    {
        $def = self::def($provider);
        if (!$def['key']) return '';
        $key = PlatformSecrets::get($provider);
        if ($key === '') throw new RuntimeException('No API key saved for ' . $def['label'] . '. Add it in Settings → AI Bot.');
        return $key;
    }

    private static function anthropic_headers(string $key): array
    {
        return ['x-api-key' => $key, 'anthropic-version' => '2023-06-01'];
    }

    private static function args($value): array
    {
        if (is_array($value)) return $value;
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function result_text($result): string
    {
        return is_string($result) ? $result : (string) json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function schema(array $tool): array
    {
        $props = [];
        foreach ($tool['params'] as $name => $p) {
            $props[$name] = ['type' => $p['type'], 'description' => $p['description']];
            if (!empty($p['enum'])) $props[$name]['enum'] = $p['enum'];
        }
        $schema = ['type' => 'object', 'properties' => $props ?: new stdClass()];
        if (!empty($tool['required'])) $schema['required'] = $tool['required'];
        return $schema;
    }

    private static function chat_openai(string $base, string $key, string $model, string $system, array $messages, array $tools): array
    {
        $out = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') $out[] = ['role' => 'user', 'content' => (string) $m['text']];
            elseif ($m['role'] === 'assistant') {
                $msg = ['role' => 'assistant', 'content' => (string) ($m['text'] ?? '')];
                if (!empty($m['calls'])) {
                    $msg['tool_calls'] = array_map(fn($c) => ['id' => $c['id'], 'type' => 'function', 'function' => ['name' => $c['name'], 'arguments' => json_encode((object) $c['args'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]], $m['calls']);
                }
                if (isset($m['reasoning']) && $m['reasoning'] !== '') $msg['reasoning_content'] = $m['reasoning'];
                $out[] = $msg;
            } elseif ($m['role'] === 'tool') {
                foreach ($m['results'] as $r) $out[] = ['role' => 'tool', 'tool_call_id' => $r['id'], 'content' => self::result_text($r['result'])];
            }
        }
        $body = ['model' => $model, 'messages' => $out];
        if ($tools) $body['tools'] = array_map(fn($t) => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => self::schema($t)]], $tools);
        $r = self::post(rtrim($base, '/') . '/chat/completions', $key !== '' ? ['Authorization' => 'Bearer ' . $key] : [], $body, 300);
        if ($r['error'] !== '') throw new RuntimeException($r['error']);
        $msg = $r['data']['choices'][0]['message'] ?? [];
        $calls = [];
        foreach ((array) ($msg['tool_calls'] ?? []) as $i => $c) {
            $calls[] = ['id' => (string) ($c['id'] ?? 'call_' . $i), 'name' => (string) ($c['function']['name'] ?? ''), 'args' => self::args($c['function']['arguments'] ?? '{}')];
        }
        $assistant = ['role' => 'assistant', 'text' => (string) ($msg['content'] ?? ''), 'calls' => $calls];
        if (!empty($msg['reasoning_content'])) $assistant['reasoning'] = (string) $msg['reasoning_content'];
        return ['message' => $assistant, 'usage' => $r['data']['usage'] ?? null];
    }

    private static function chat_anthropic(string $base, string $key, string $model, string $system, array $messages, array $tools): array
    {
        $out = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') $out[] = ['role' => 'user', 'content' => (string) $m['text']];
            elseif ($m['role'] === 'assistant') {
                $blocks = [];
                if (trim((string) ($m['text'] ?? '')) !== '') $blocks[] = ['type' => 'text', 'text' => (string) $m['text']];
                foreach ((array) ($m['calls'] ?? []) as $c) $blocks[] = ['type' => 'tool_use', 'id' => $c['id'], 'name' => $c['name'], 'input' => (object) $c['args']];
                if ($blocks) $out[] = ['role' => 'assistant', 'content' => $blocks];
            } elseif ($m['role'] === 'tool') {
                $out[] = ['role' => 'user', 'content' => array_map(fn($r) => ['type' => 'tool_result', 'tool_use_id' => $r['id'], 'content' => self::result_text($r['result'])], $m['results'])];
            }
        }
        $body = ['model' => $model, 'max_tokens' => self::MAX_TOKENS, 'system' => $system, 'messages' => $out];
        if ($tools) $body['tools'] = array_map(fn($t) => ['name' => $t['name'], 'description' => $t['description'], 'input_schema' => self::schema($t)], $tools);
        $r = self::post(rtrim($base, '/') . '/messages', self::anthropic_headers($key), $body, 300);
        if ($r['error'] !== '') throw new RuntimeException($r['error']);
        $text = '';
        $calls = [];
        foreach ((array) ($r['data']['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') $text .= (string) $block['text'];
            if (($block['type'] ?? '') === 'tool_use') $calls[] = ['id' => (string) $block['id'], 'name' => (string) $block['name'], 'args' => (array) ($block['input'] ?? [])];
        }
        return ['message' => ['role' => 'assistant', 'text' => $text, 'calls' => $calls], 'usage' => $r['data']['usage'] ?? null];
    }

    private static function chat_gemini(string $base, string $key, string $model, string $system, array $messages, array $tools): array
    {
        $contents = [];
        foreach ($messages as $m) {
            if ($m['role'] === 'user') $contents[] = ['role' => 'user', 'parts' => [['text' => (string) $m['text']]]];
            elseif ($m['role'] === 'assistant') {
                $parts = is_array($m['gemini_parts'] ?? null) && $m['gemini_parts'] ? $m['gemini_parts'] : [];
                foreach ($parts as $k => $part) {
                    if (isset($part['functionCall'])) $parts[$k]['functionCall']['args'] = (object) ($part['functionCall']['args'] ?? []);
                }
                if (!$parts) {
                    if (trim((string) ($m['text'] ?? '')) !== '') $parts[] = ['text' => (string) $m['text']];
                    foreach ((array) ($m['calls'] ?? []) as $c) $parts[] = ['functionCall' => ['name' => $c['name'], 'args' => (object) $c['args']], 'thoughtSignature' => 'skip_thought_signature_validator'];
                }
                if ($parts) $contents[] = ['role' => 'model', 'parts' => $parts];
            } elseif ($m['role'] === 'tool') {
                $contents[] = ['role' => 'user', 'parts' => array_map(fn($r) => ['functionResponse' => ['name' => $r['name'], 'response' => ['result' => is_array($r['result']) ? $r['result'] : self::result_text($r['result'])]]], $m['results'])];
            }
        }
        $body = ['systemInstruction' => ['parts' => [['text' => $system]]], 'contents' => $contents];
        if ($tools) $body['tools'] = [['functionDeclarations' => array_map(fn($t) => ['name' => $t['name'], 'description' => $t['description']] + ($t['params'] ? ['parameters' => self::schema($t)] : []), $tools)]];
        $r = self::post(rtrim($base, '/') . '/models/' . rawurlencode($model) . ':generateContent', ['x-goog-api-key' => $key], $body, 300);
        if ($r['error'] !== '') throw new RuntimeException($r['error']);
        $parts = (array) ($r['data']['candidates'][0]['content']['parts'] ?? []);
        if (!$parts && !empty($r['data']['promptFeedback']['blockReason'])) throw new RuntimeException('Blocked: ' . $r['data']['promptFeedback']['blockReason']);
        $text = '';
        $calls = [];
        foreach ($parts as $i => $part) {
            if (isset($part['text']) && empty($part['thought'])) $text .= (string) $part['text'];
            if (isset($part['functionCall'])) $calls[] = ['id' => (string) ($part['functionCall']['id'] ?? 'call_' . $i . '_' . bin2hex(random_bytes(3))), 'name' => (string) $part['functionCall']['name'], 'args' => (array) ($part['functionCall']['args'] ?? [])];
        }
        return ['message' => ['role' => 'assistant', 'text' => $text, 'calls' => $calls, 'gemini_parts' => $parts], 'usage' => $r['data']['usageMetadata'] ?? null];
    }
}
