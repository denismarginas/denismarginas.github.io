<?php

function platform_render_ai_chat(): string
{
    platform_asset('css', 'components/ai-chat/assets/css/ai-chat.css');
    platform_asset('js', 'components/ai-chat/assets/js/ai-chat.js');
    $icon = static fn(string $name, int $size = 14): string => PlatformSvg::render(['name' => $name, 'size' => $size]);

    return '<div class="platform-ai-chat" data-ai-chat data-ai-api="api/ai.php">'
        . '<button class="platform-ai-chat-toggle" type="button" data-ai-chat-toggle aria-label="AI Bot" title="AI Bot (Ctrl+I)">' . $icon('generate', 18) . '</button>'
        . '<section class="platform-ai-chat-panel" data-ai-chat-panel hidden>'
        . '<header class="platform-ai-chat-head">'
        . '<select class="platform-input" data-ai-chat-provider aria-label="Provider"></select>'
        . '<input class="platform-input" data-ai-chat-model list="platform-ai-chat-models" placeholder="model" aria-label="Model">'
        . '<datalist id="platform-ai-chat-models"></datalist>'
        . '<div class="platform-ai-chat-mode" role="group" aria-label="Mode">'
        . '<button type="button" data-ai-chat-mode="ask">Ask</button><button type="button" data-ai-chat-mode="agent">Agent</button>'
        . '</div>'
        . '<button class="platform-button platform-button-sm platform-button-ghost" type="button" data-ai-chat-new title="New chat">' . $icon('add') . '</button>'
        . '<button class="platform-button platform-button-sm platform-button-ghost" type="button" data-ai-chat-close title="Close">' . $icon('close') . '</button>'
        . '</header>'
        . '<div class="platform-ai-chat-log" data-ai-chat-log></div>'
        . '<form class="platform-ai-chat-form" data-ai-chat-form>'
        . '<textarea class="platform-input" rows="2" placeholder="Ask about your content, or switch to Agent to let it create entries…" data-ai-chat-input></textarea>'
        . '<button class="platform-button" type="submit" data-ai-chat-send>Send</button>'
        . '</form>'
        . '</section>'
        . '</div>';
}
