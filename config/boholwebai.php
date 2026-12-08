<?php
/**
 * BoholwebCMS — BoholwebAI, the AI template builder.
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

return [

    // Turn the whole feature off (floating chat, MCP endpoint, settings page).
    'enabled' => env('CMS_AI_ENABLED', true),

    // API keys can also come from .env; a key set here wins over the one saved in Configuration → BoholwebAI.
    'keys' => [
        'anthropic' => env('CMS_AI_ANTHROPIC_KEY'),
        'openai'    => env('CMS_AI_OPENAI_KEY'),
        'codex'     => env('CMS_AI_CODEX_KEY', env('CMS_AI_OPENAI_KEY')),
        'gemini'    => env('CMS_AI_GEMINI_KEY'),
        'openrouter' => env('CMS_AI_OPENROUTER_KEY'),
        'ollama'    => env('CMS_AI_OLLAMA_KEY'),     // only when Ollama sits behind an authenticating proxy
        'deepseek'  => env('CMS_AI_DEEPSEEK_KEY'),
        'mistral'   => env('CMS_AI_MISTRAL_KEY'),
        'xai'       => env('CMS_AI_XAI_KEY'),
        'groq'      => env('CMS_AI_GROQ_KEY'),
        'cerebras'  => env('CMS_AI_CEREBRAS_KEY'),
        'together'  => env('CMS_AI_TOGETHER_KEY'),
        'qwen'      => env('CMS_AI_QWEN_KEY'),
        'kimi'      => env('CMS_AI_KIMI_KEY'),
    ],

    // Ollama server (Configuration → BoholwebAI can change it) and its context window in tokens.
    'ollama_url' => env('CMS_AI_OLLAMA_URL'),
    'ollama_context' => (int) env('CMS_AI_OLLAMA_CONTEXT', 32768),

    // The providers offered in Settings. Model names are only defaults: the settings screen
    // loads the live list from each provider ("Load models"), and any model id can be typed.
    'providers' => [
        'anthropic' => ['group' => 'main', 'label' => 'Claude (Anthropic)', 'default_model' => 'claude-sonnet-5-5', 'key_url' => 'https://console.anthropic.com/settings/keys'],
        'openai'    => ['group' => 'main', 'label' => 'ChatGPT (OpenAI)',   'default_model' => 'gpt-5.5',           'key_url' => 'https://platform.openai.com/api-keys'],
        'codex'     => ['group' => 'main', 'label' => 'Codex (OpenAI)',     'default_model' => 'gpt-5.3-codex',     'key_url' => 'https://platform.openai.com/api-keys'],
        'gemini'    => ['group' => 'main', 'label' => 'Gemini (Google)',    'default_model' => 'gemini-pro-latest', 'key_url' => 'https://aistudio.google.com/apikey'],
        // Free options:
        'openrouter' => ['group' => 'free', 'label' => 'OpenRouter (free models available)', 'default_model' => '', 'key_url' => 'https://openrouter.ai/settings/keys',
            'note' => 'One key for many models. Models marked “free” cost nothing (with daily limits).'],
        'ollama'    => ['group' => 'local', 'label' => 'Ollama (free, runs on your own server)', 'default_model' => '', 'needs_key' => false, 'key_url' => 'https://ollama.com/download',
            'base_url' => 'http://localhost:11434',
            'note' => 'Runs open models on your computer or server. Use a model with tool support (qwen3, qwen2.5-coder, llama3.1 …); bigger models build better templates.'],

        // OpenAI-compatible APIs ('api' => 'chat'): App\Cms\Ai\Providers\CompatibleProvider.
        //   endpoint   API base URL · regions: choices shown in Settings (label => URL) · max_tokens: output cap
        //   tool_then_user: the API rejects a user message right after a tool result · group: where Settings lists it
        'groq'      => ['label' => 'Groq', 'group' => 'free', 'api' => 'chat', 'endpoint' => 'https://api.groq.com/openai/v1',
            'default_model' => 'openai/gpt-oss-120b', 'max_tokens' => 32768, 'key_url' => 'https://console.groq.com/keys',
            'note' => 'Very fast open models (GPT-OSS, Llama, Qwen, Kimi). Has a free tier with rate limits.'],
        'cerebras'  => ['label' => 'Cerebras', 'group' => 'free', 'api' => 'chat', 'endpoint' => 'https://api.cerebras.ai/v1',
            'default_model' => 'gpt-oss-120b', 'max_tokens' => 32768, 'key_url' => 'https://cloud.cerebras.ai/',
            'note' => 'Very fast open models. Has a free tier with daily limits.'],
        'deepseek'  => ['label' => 'DeepSeek', 'group' => 'more', 'api' => 'chat', 'endpoint' => 'https://api.deepseek.com',
            'default_model' => 'deepseek-chat', 'max_tokens' => 8192, 'key_url' => 'https://platform.deepseek.com/api_keys',
            'note' => 'Low-cost models that are strong at code.'],
        'mistral'   => ['label' => 'Mistral AI', 'group' => 'more', 'api' => 'chat', 'endpoint' => 'https://api.mistral.ai/v1',
            'default_model' => 'mistral-medium-latest', 'tool_then_user' => true, 'key_url' => 'https://console.mistral.ai/api-keys',
            'note' => 'European models (Mistral, Devstral, Codestral). The free “Experiment” plan works for testing.'],
        'xai'       => ['label' => 'Grok (xAI)', 'group' => 'more', 'api' => 'chat', 'endpoint' => 'https://api.x.ai/v1',
            'default_model' => '', 'key_url' => 'https://console.x.ai/'],
        'together'  => ['label' => 'Together AI', 'group' => 'more', 'api' => 'chat', 'endpoint' => 'https://api.together.xyz/v1',
            'default_model' => '', 'key_url' => 'https://api.together.ai/settings/api-keys',
            'note' => 'Many open models (Qwen, DeepSeek, Llama, Kimi) behind one key.'],
        'qwen'      => ['label' => 'Qwen (Alibaba Cloud)', 'group' => 'more', 'api' => 'chat', 'endpoint' => 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1',
            'regions' => ['International (Singapore)' => 'https://dashscope-intl.aliyuncs.com/compatible-mode/v1',
                'United States (Virginia)' => 'https://dashscope-us.aliyuncs.com/compatible-mode/v1',
                'China (Beijing)' => 'https://dashscope.aliyuncs.com/compatible-mode/v1'],
            'default_model' => 'qwen3-coder-plus', 'key_url' => 'https://modelstudio.console.alibabacloud.com/',
            'note' => 'Qwen models from Alibaba Cloud Model Studio. Pick the region your key was created in.'],
        'kimi'      => ['label' => 'Kimi (Moonshot AI)', 'group' => 'more', 'api' => 'chat', 'endpoint' => 'https://api.moonshot.ai/v1',
            'regions' => ['International' => 'https://api.moonshot.ai/v1', 'China' => 'https://api.moonshot.cn/v1'],
            'default_model' => '', 'key_url' => 'https://platform.moonshot.ai/console/api-keys',
            'note' => 'Kimi K2 models with long context. Pick the region your key was created in.'],
    ],

    // Agent loop limits.
    'max_output_tokens'          => (int) env('CMS_AI_MAX_OUTPUT_TOKENS', 16000),
    'max_turns_per_message'      => (int) env('CMS_AI_MAX_TURNS', 80),   // AI turns allowed for one owner message
    'request_time_budget'        => 100,      // seconds one admin request may spend before handing back to the browser
    'http_timeout'               => 240,      // seconds to wait for the AI provider
    'context_char_budget'        => 450000,   // older tool output is trimmed above this (≈110k tokens)
    'tool_result_max_chars'      => 40000,

    // Building templates. Node 20+ runs the real template kit (`node template-kit/build-all.mjs <slug>`).
    // build_mode: auto   — on the server when Node 20+ and the kit's packages ("npm ci") are there, otherwise in
    //                      the admin's browser (esbuild in WebAssembly; nothing to install on the server)
    //             server — server only (needs Node + "npm ci")
    //             browser — always in the admin's browser
    'build_mode'    => env('CMS_AI_BUILD_MODE', 'auto'),
    'browser_bundle_max_bytes' => 3 * 1024 * 1024,
    'node_binary'   => env('CMS_AI_NODE_BINARY', 'node'),
    'build_timeout' => 240,
    'template' => [
        'max_file_bytes' => 400_000,
        'max_files'      => 120,
    ],

    // Analysing a reference site the owner sends in the chat.
    'reference' => [
        'timeout'        => 20,
        'max_bytes'      => 2_000_000,
        'max_css_files'  => 4,
        'max_redirects'  => 3,
        'allow_private_hosts' => env('CMS_AI_ALLOW_PRIVATE_HOSTS', false), // never true in production
    ],

    // Signed preview / probe links expire after this many seconds.
    'preview_ttl' => 1800,

    // MCP endpoint: POST /api/boholwebai/v1/mcp (Streamable HTTP, JSON responses). Off until enabled in Settings.
    'mcp' => [
        'protocol_versions' => ['2025-06-18', '2025-03-26', '2024-11-05'],
    ],

    // Everything BoholwebAI changes in core goes through one class (templates, menus, widgets, Reading,
    // FlexiBuild). Point this at your own App\Cms\Ai\Bridge\CoreBridge implementation to change how.
    'bridge' => App\Cms\Ai\Bridge\DefaultCoreBridge::class,
];
