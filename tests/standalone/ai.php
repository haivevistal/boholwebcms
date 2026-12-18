<?php
/**
 * BoholwebCMS — BoholwebAI framework-free smoke tests:  php tests/standalone/ai.php
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

declare(strict_types=1);

$root = dirname(__DIR__, 2);
spl_autoload_register(function (string $class) use ($root) {
    $prefix = 'App\\Cms\\Ai\\';
    if (str_starts_with($class, $prefix)) {
        $file = $root.'/app/Cms/Ai/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// Minimal stand-ins for the CMS SDK and Laravel helpers, only when running outside the app.
if (! class_exists('App\Sdk\Hook')) {
    eval('namespace App\Sdk; final class Hook { public static function process($n, $v, ...$a) { return $v; } public static function trigger(...$a) {} public static function on(...$a) {} public static function modify(...$a) {} }');
    eval('namespace App\Sdk; final class Site { public static function url() { return "https://site.test"; } public static function version() { return "2.0.0"; } }');
    eval('namespace App\Sdk; final class Account { public static $meta = []; public static function meta($k, $d = null) { return self::$meta[$k] ?? $d; } public static function setMeta($k, $v) { self::$meta[$k] = $v; } public static function can($p) { return true; } public static function loggedIn() { return true; } public static function id() { return 1; } }');
}
if (! function_exists('config')) {
    function config($key = null, $default = null) {
        $c = ['boholwebai.mcp.protocol_versions' => ['2025-06-18', '2025-03-26'], 'boholwebai.tool_result_max_chars' => 40000, 'boholwebai.context_char_budget' => 3000];

        return $c[$key] ?? $default;
    }
}
if (! function_exists('__')) {
    function __($s, $r = []) { foreach ($r as $k => $v) { $s = str_replace(':'.$k, (string) $v, $s); } return $s; }
}

use App\Cms\Ai\Agent\Agent;
use App\Cms\Ai\Content\HtmlToFlexiBuild;
use App\Cms\Ai\Content\PageHtml;
use App\Cms\Ai\Content\Placeholder;
use App\Cms\Ai\Providers\AnthropicProvider;
use App\Cms\Ai\Providers\GeminiProvider;
use App\Cms\Ai\Providers\OpenAiProvider;
use App\Cms\Ai\Template\TemplateFileException;
use App\Cms\Ai\Template\TemplateFiles;
use App\Cms\Ai\Template\TemplateValidator;
use App\Cms\Ai\Web\ReferenceFetcher;

$pass = 0;
$fail = 0;
function ok(bool $cond, string $name): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "  ✗ {$name}\n";
    }
}
function throws(callable $fn, string $name): void
{
    try {
        $fn();
        ok(false, $name.' (no exception)');
    } catch (\Throwable) {
        ok(true, $name);
    }
}
function section(string $s): void { echo "· {$s}\n"; }

/* ── Template files ─────────────────────────────────────────────────── */
section('TemplateFiles');
$tmp = sys_get_temp_dir().'/bwai-test-'.bin2hex(random_bytes(4));
mkdir($tmp.'/aurora', 0755, true);
file_put_contents($tmp.'/aurora/template.json', '{"name":"Aurora","version":"2.0.0"}');
mkdir($tmp.'/aurora/src');
file_put_contents($tmp.'/aurora/src/index.jsx', 'export default {}');
$files = new TemplateFiles($tmp, 1000, 5);

ok(TemplateFiles::validSlug('harbor'), 'valid slug');
ok(! TemplateFiles::validSlug('Harbor'), 'uppercase slug rejected');
ok(! TemplateFiles::validSlug('../x'), 'traversal slug rejected');
throws(fn () => TemplateFiles::normalize('../functions.php'), 'normalize rejects ..');
throws(fn () => TemplateFiles::normalize('/etc/passwd'), 'normalize rejects absolute');
throws(fn () => TemplateFiles::normalize('src/../../x.js'), 'normalize rejects nested ..');
ok(TemplateFiles::normalize('./src/index.jsx') === 'src/index.jsx', 'normalize strips ./');
ok(TemplateFiles::writable('src/components/Header.jsx'), 'src jsx writable');
ok(TemplateFiles::writable('assets/img/logo.svg'), 'assets svg writable');
ok(! TemplateFiles::writable('dist/template.js'), 'dist not writable');
ok(! TemplateFiles::writable('inc/evil.php'), 'other php not writable');
ok(! TemplateFiles::writable('.htaccess'), '.htaccess not writable');
ok(! TemplateFiles::writable('assets/x.png'), 'binary not writable');

throws(fn () => $files->write('aurora', 'src/index.jsx', 'x'), 'cannot write a non-AI template');
$files->create('harbor', ['build_id' => 7]);
ok($files->isAiTemplate('harbor'), 'created AI template');
ok($files->write('harbor', 'template.json', '{"name":"Harbor"}') > 0, 'write template.json');
ok($files->read('harbor', 'template.json') === '{"name":"Harbor"}', 'read back');
ok($files->read('aurora', 'src/index.jsx') === 'export default {}', 'read another template');
throws(fn () => $files->write('harbor', 'src/big.js', str_repeat('a', 1001)), 'size limit');
throws(fn () => $files->create('aurora', []), 'cannot claim an existing template');
@symlink('/etc', $tmp.'/harbor/src');
throws(fn () => $files->write('harbor', 'src/passwd.js', 'x'), 'symlinked folder blocked');
@unlink($tmp.'/harbor/src');
foreach (['a', 'b', 'c', 'd'] as $f) {
    try { $files->write('harbor', "src/{$f}.js", 'x'); } catch (\Throwable) {}
}
throws(fn () => $files->write('harbor', 'src/z.js', 'x'), 'file count limit');
$files->removeTemplate('harbor');
ok(! is_dir($tmp.'/harbor'), 'remove template');

/* ── Validator ──────────────────────────────────────────────────────── */
section('TemplateValidator');
$v = new TemplateValidator();
$good = "<?php\ndefined('CMS_LOADED') || exit;\nuse App\\Sdk\\{Hook, Template};\nTemplate::support('logo');\nHook::modify('front:title', fn (string \$t) => \$t);\n";
ok($v->validatePhp($good)['errors'] === [], 'clean functions.php passes');
ok((bool) $v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\nexec('ls');")['errors'], 'exec blocked');
ok((bool) $v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\n\\shell_exec('ls');")['errors'], 'qualified shell_exec blocked');
ok((bool) $v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\n\$f='system'; \$f('ls');")['errors'], 'variable call blocked');
ok((bool) $v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\ninclude 'x.php';")['errors'], 'include blocked');
ok((bool) $v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\necho `ls`;")['errors'], 'backticks blocked');
ok((bool) $v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\nDB::table('users')->delete();")['errors'], 'DB facade blocked');
ok((bool) $v->validatePhp("<?php\nHook::on('x', fn () => 1);")['errors'], 'missing CMS_LOADED guard');
$syntax = $v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\nfunction (");
ok(str_contains($syntax['errors'][0] ?? '', 'syntax error'), 'syntax error reported');
ok($v->validatePhp("<?php\ndefined('CMS_LOADED') || exit;\n\$o->exec('x'); Foo::system();")['errors'] === [], 'methods named like blocked functions are fine');
ok($v->validateManifest('{"name":"H","version":"1.0.0","menus":{"primary":"Primary"},"regions":{"sidebar":"Sidebar"}}', 'h')['errors'] === [], 'good manifest');
ok((bool) $v->validateManifest('{"name":"H"}', 'h')['errors'], 'manifest needs version');
ok((bool) $v->validateManifest('{"name":"H","version":"1.0.0","text_domain":"x"}', 'h')['errors'], '1.x key rejected');
ok((bool) $v->validateManifest('{"name":"H","version":"1.0.0","menus":["primary"]}', 'h')['errors'], 'menus must be an object');
ok((bool) $v->validateScript('eval("x")', 'a.js')['errors'], 'eval in JS blocked');
ok((bool) $v->validateScript('const c = document.cookie', 'a.js')['errors'], 'cookie access blocked');
ok((bool) $v->validateCss('a{color:red', 'a.css')['errors'], 'unbalanced CSS');

/* ── Providers ──────────────────────────────────────────────────────── */
section('Providers');
$tools = [['name' => 'get_site_overview', 'description' => 'd', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass()]],
    ['name' => 'write', 'description' => 'd', 'input_schema' => ['type' => 'object', 'properties' => ['files' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['path' => ['type' => 'string']], 'additionalProperties' => false]]], 'required' => ['files']]]];
$conv = [
    ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Build me a site']]],
    ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => 'Looking'], ['type' => 'tool_use', 'id' => 'call_1', 'name' => 'get_site_overview', 'input' => []]]],
    ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'call_1', 'name' => 'get_site_overview', 'content' => '{"ok":1}', 'is_error' => false]]],
];

$a = new AnthropicProvider('k', 'claude-sonnet-5-5');
$req = $a->buildRequest('sys', $conv, $tools, 1000);
ok($req['body']['messages'][1]['content'][1]['type'] === 'tool_use', 'anthropic tool_use');
ok(json_encode($req['body']['messages'][1]['content'][1]['input']) === '{}', 'anthropic empty input is {}');
ok(isset($req['body']['tools'][1]['cache_control']), 'anthropic caches tools');
ok(isset($req['body']['messages'][2]['content'][0]['cache_control']), 'anthropic caches history');
$r = $a->parseResponse(['content' => [['type' => 'text', 'text' => 'Hi'], ['type' => 'tool_use', 'id' => 't', 'name' => 'write', 'input' => ['files' => []]]], 'stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 5, 'output_tokens' => 3]]);
ok(count($r->toolCalls()) === 1 && $r->text() === 'Hi', 'anthropic parse');
$merged = $a->buildRequest('s', [['role' => 'user', 'content' => [['type' => 'text', 'text' => 'a']]], ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'b']]]], [], 10);
ok(count($merged['body']['messages']) === 1, 'anthropic merges same-role messages');

$o = new OpenAiProvider('k', 'gpt-5.5', 'openai');
$req = $o->buildRequest('sys', $conv, $tools, 1000);
$types = array_map(fn ($i) => $i['type'] ?? $i['role'], $req['body']['input']);
ok($types === ['user', 'assistant', 'function_call', 'function_call_output'], 'openai input order: '.implode(',', $types));
ok($req['body']['store'] === false && in_array('reasoning.encrypted_content', $req['body']['include'], true), 'openai stateless reasoning');
$r = $o->parseResponse(['status' => 'completed', 'output' => [
    ['type' => 'reasoning', 'id' => 'rs_1', 'encrypted_content' => 'xx', 'summary' => []],
    ['type' => 'function_call', 'call_id' => 'c9', 'name' => 'write', 'arguments' => '{"files":[]}'],
], 'usage' => ['input_tokens' => 1, 'output_tokens' => 2]]);
ok($r->toolCalls()[0]['id'] === 'c9', 'openai function call parsed');
ok(! isset($r->raw['data'][0]['id']) && $r->raw['data'][0]['type'] === 'reasoning', 'openai raw keeps reasoning without id');
$replay = $o->buildRequest('s', [['role' => 'assistant', 'content' => $r->content, 'raw' => $r->raw]], [], 10);
ok($replay['body']['input'][0]['type'] === 'reasoning', 'openai replays raw items');
ok(count((new OpenAiProvider('k', 'x', 'codex'))->parseModels(['data' => [['id' => 'gpt-5.3-codex'], ['id' => 'gpt-5.5']]])) === 1, 'codex model filter');

$g = new GeminiProvider('k', 'gemini-pro-latest');
$req = $g->buildRequest('sys', $conv, $tools, 1000);
ok($req['body']['contents'][1]['role'] === 'model' && isset($req['body']['contents'][1]['parts'][1]['functionCall']), 'gemini functionCall');
ok($req['body']['contents'][2]['parts'][0]['functionResponse']['name'] === 'get_site_overview', 'gemini functionResponse name');
ok(! isset($req['body']['tools'][0]['functionDeclarations'][0]['parameters']), 'gemini omits empty parameters');
ok(! isset($req['body']['tools'][0]['functionDeclarations'][1]['parameters']['properties']['files']['items']['additionalProperties']), 'gemini schema cleaned');
ok(str_ends_with($req['url'], '/models/gemini-pro-latest:generateContent'), 'gemini url');
$r = $g->parseResponse(['candidates' => [['content' => ['parts' => [['text' => 'thinking', 'thought' => true], ['functionCall' => ['name' => 'write', 'args' => ['files' => []]], 'thoughtSignature' => 'sig']]], 'finishReason' => 'STOP']]]);
ok(count($r->toolCalls()) === 1 && $r->text() === '', 'gemini parse skips thoughts');
$replay = $g->buildRequest('s', [['role' => 'assistant', 'content' => $r->content, 'raw' => $r->raw]], [], 10);
ok(($replay['body']['contents'][0]['parts'][1]['thoughtSignature'] ?? '') === 'sig', 'gemini replays thought signature');
ok(GeminiProvider::cleanSchema(['type' => ['string', 'null']]) === ['type' => 'string', 'nullable' => true], 'gemini nullable type');


section('OpenRouter & Ollama');
$or = new App\Cms\Ai\Providers\OpenRouterProvider('k', 'qwen/qwen3-coder:free');
$req = $or->buildRequest('sys', $conv, $tools, 1000);
$roles = array_column($req['body']['messages'], 'role');
ok($roles === ['system', 'user', 'assistant', 'tool'], 'openrouter message order: '.implode(',', $roles));
ok($req['body']['messages'][2]['tool_calls'][0]['function']['arguments'] === '{}', 'openrouter empty args are {}');
ok($req['body']['messages'][3]['tool_call_id'] === 'call_1', 'openrouter tool result id');
ok(str_ends_with($req['url'], 'openrouter.ai/api/v1/chat/completions') && $req['headers']['X-Title'] === 'BoholwebAI', 'openrouter url + headers');
ok($req['body']['tools'][1]['function']['parameters']['required'] === ['files'], 'openrouter tools');
$r = $or->parseResponse(['choices' => [['message' => ['content' => 'Hi', 'tool_calls' => [['id' => 'x1', 'type' => 'function', 'function' => ['name' => 'write', 'arguments' => '{"files":[]}']]]], 'finish_reason' => 'tool_calls']], 'usage' => ['prompt_tokens' => 3, 'completion_tokens' => 4]]);
ok($r->text() === 'Hi' && $r->toolCalls()[0]['input'] === ['files' => []] && $r->outputTokens === 4, 'openrouter parse');
$models = $or->parseModels(['data' => [
    ['id' => 'a/paid', 'name' => 'Paid', 'pricing' => ['prompt' => '0.000001', 'completion' => '0.000002'], 'supported_parameters' => ['tools']],
    ['id' => 'b/free:free', 'name' => 'Free', 'pricing' => ['prompt' => '0', 'completion' => '0'], 'supported_parameters' => ['tools', 'temperature'], 'context_length' => 131072],
    ['id' => 'c/notools', 'name' => 'No tools', 'pricing' => ['prompt' => '0', 'completion' => '0'], 'supported_parameters' => ['temperature']],
]]);
ok(array_column($models, 'id') === ['b/free:free', 'a/paid'] && $models[0]['free'] && ! $models[1]['free'], 'openrouter models: tools only, free first');
throws(fn () => $or->parseResponse(['error' => ['message' => 'Rate limit']]), 'openrouter error surfaces');

$ol = new App\Cms\Ai\Providers\OllamaProvider('', 'qwen3:14b', 'http://gpu.local:11434/v1/', 40000);
$req = $ol->buildRequest('sys', $conv, $tools, 2000);
ok($req['url'] === 'http://gpu.local:11434/api/chat' && ! isset($req['headers']['Authorization']), 'ollama native url, no key');
ok($req['body']['options']['num_ctx'] === 40000 && $req['body']['stream'] === false, 'ollama context window set');
ok(is_object($req['body']['messages'][2]['tool_calls'][0]['function']['arguments']) && ! isset($req['body']['messages'][3]['tool_call_id']), 'ollama native tool call format');
$r = $ol->parseResponse(['message' => ['content' => '<think>hmm</think>Done', 'tool_calls' => [['function' => ['name' => 'write', 'arguments' => ['files' => []]]]]], 'done_reason' => 'stop', 'eval_count' => 9]);
ok($r->text() === 'Done' && $r->toolCalls()[0]['name'] === 'write' && $r->toolCalls()[0]['id'] !== '', 'ollama parse (thinking stripped, id generated)');
ok(array_column($ol->parseModels(['models' => [['name' => 'qwen3:14b', 'details' => ['parameter_size' => '14.8B']], ['name' => 'nomic-embed-text']]]), 'id') === ['qwen3:14b'], 'ollama models (embeddings skipped)');
throws(fn () => $ol->parseResponse(['error' => 'registry.ollama.ai/library/gemma:2b does not support tools']), 'ollama no-tools error');

section('OpenAI-compatible providers');
use App\Cms\Ai\Providers\CompatibleProvider as CP;
$ds = new CP('k', 'deepseek-reasoner', 'deepseek', 'https://api.deepseek.com/', ['max_tokens' => 8192]);
$req = $ds->buildRequest('sys', $conv, $tools, 16000);
ok($req['url'] === 'https://api.deepseek.com/chat/completions' && $req['headers']['Authorization'] === 'Bearer k', 'compatible: url and key');
ok($req['body']['max_tokens'] === 8192, 'output capped to the provider limit');
$r = $ds->parseResponse(['choices' => [['message' => ['content' => '', 'reasoning_content' => 'Let me think', 'tool_calls' => [['id' => 'c9', 'type' => 'function', 'function' => ['name' => 'write', 'arguments' => '{}']]]], 'finish_reason' => 'tool_calls']]]);
ok(($r->raw['reasoning_content'] ?? '') === 'Let me think' && $r->toolCalls()[0]['id'] === 'c9', 'reasoning_content kept with the reply');
$withRaw = [['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Go']]],
    ['role' => 'assistant', 'content' => $r->content, 'raw' => $r->raw],
    ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'c9', 'name' => 'write', 'content' => 'ok', 'is_error' => false]]]];
$req = $ds->buildRequest('sys', $withRaw, $tools, 4000);
ok(($req['body']['messages'][2]['reasoning_content'] ?? '') === 'Let me think', 'reasoning sent back with that assistant turn');
$other = new CP('k', 'm', 'groq', 'https://api.groq.com/openai/v1');
ok(! isset($other->buildRequest('sys', $withRaw, $tools, 4000)['body']['messages'][2]['reasoning_content']), 'another provider\'s reasoning is not sent');

$mi = new CP('k', 'mistral-medium-latest', 'mistral', 'https://api.mistral.ai/v1', ['tool_then_user' => true, 'tokens_param' => 'max_completion_tokens']);
$conv2 = [...$withRaw, ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Make it blue']]]];
$roles = array_column($mi->buildRequest('sys', $conv2, $tools, 1000)['body']['messages'], 'role');
ok($roles === ['system', 'user', 'assistant', 'tool', 'assistant', 'user'], 'assistant turn inserted between tool and user: '.implode(',', $roles));
$body = $mi->buildRequest('sys', $conv2, $tools, 1000)['body'];
ok(isset($body['max_completion_tokens']) && ! isset($body['max_tokens']), 'tokens_param renames max_tokens');

$tries = [];
$gq = new CP('k', 'llama-3.3-70b-versatile', 'groq', 'https://api.groq.com/openai/v1', [], function ($req) use (&$tries) {
    $tries[] = $req['body']['max_tokens'];
    if (count($tries) === 1) {
        throw new App\Cms\Ai\Providers\ProviderException('groq: `max_tokens` must be less than or equal to `32768`, the maximum value for `max_tokens` is less than the `context_window` for this model', 400);
    }
    return ['choices' => [['message' => ['content' => 'OK'], 'finish_reason' => 'stop']]];
});
ok($gq->send('sys', $conv, [], 64000)->text() === 'OK' && $tries === [64000, 32768], 'retried once with the provider\'s output limit: '.implode(',', $tries));
ok(CP::limitFrom('max_tokens: must be at most 8192') === 8192 && CP::limitFrom('Invalid API key') === null, 'limit read from error text');

$list = $ds->parseModels([
    ['id' => 'Qwen/Qwen3-Coder', 'type' => 'chat', 'display_name' => 'Qwen3 Coder', 'context_length' => 262144],
    ['id' => 'BAAI/bge-large', 'type' => 'embedding'],
    ['id' => 'black-forest-labs/FLUX.1', 'type' => 'image'],
]);
ok(array_column($list, 'id') === ['Qwen/Qwen3-Coder'] && str_contains($list[0]['label'], '262k'), 'bare-list models (Together): chat only');
$list = $ds->parseModels(['data' => [
    ['id' => 'whisper-large-v3', 'active' => true], ['id' => 'openai/gpt-oss-120b', 'active' => true, 'context_window' => 131072],
    ['id' => 'old-model', 'active' => false], ['id' => 'mistral-embed'], ['id' => 'codestral', 'capabilities' => ['function_calling' => false]],
    ['id' => 'meta-llama/llama-guard-4-12b'], ['id' => 'mistral-medium-latest', 'capabilities' => ['function_calling' => true, 'completion_chat' => true]],
]]);
ok(array_column($list, 'id') === ['mistral-medium-latest', 'openai/gpt-oss-120b'], 'non-chat, inactive and no-tool models dropped: '.implode(',', array_column($list, 'id')));

/* ── Page HTML & FlexiBuild ─────────────────────────────────────────── */
section('Pages');
$dirty = '<section class="hero"><h1 onclick="x()">Hi</h1><script>alert(1)</script><a href="javascript:alert(1)">x</a><iframe src="https://evil.test"></iframe><iframe src="https://www.youtube.com/embed/abc"></iframe><img src="data:text/html,x" alt="a"></section>';
$clean = PageHtml::clean($dirty);
ok(! str_contains($clean, '<script') && ! str_contains($clean, 'onclick') && ! str_contains($clean, 'javascript:'), 'scripts/handlers/js urls removed');
ok(! str_contains($clean, 'evil.test') && str_contains($clean, 'youtube.com/embed'), 'only allowed iframes kept');
ok(str_contains($clean, 'class="hero"'), 'classes kept');
ok(! str_contains($clean, 'data:text/html'), 'data: html url removed');
ok(PageHtml::excerpt('<h1>Title</h1><p>One two three four</p>', 3) === 'One two three…', 'excerpt skips headings');

$html = '<section class="hero"><h1>Welcome</h1><p>Intro <strong>text</strong>.</p><p><a class="button" href="/contact">Contact</a> <a class="button secondary" href="/about">About</a></p></section>'
    .'<section><h2>Services</h2><div class="grid"><div class="card"><h3>A</h3><p>a</p></div><div class="card"><h3>B</h3><p>b</p></div></div><p>[contact_form id="1"]</p><form><input name="x"></form></section>';
$tree = (new HtmlToFlexiBuild())->convert($html);
ok(count($tree) === 2 && $tree[0]['type'] === 'section', 'two sections');
ok($tree[0]['children'][0]['type'] === 'heading' && $tree[0]['children'][0]['content']['tag'] === 'h1', 'heading node');
ok($tree[0]['children'][1]['type'] === 'text', 'text node');
ok(($tree[0]['children'][1]['content']['html'] ?? '') !== '' && str_contains($tree[0]['children'][1]['content']['html'], '<strong>text</strong>'), 'text kept in content.html (FlexiBuild field)');
ok($tree[0]['children'][2]['type'] === 'button' && $tree[0]['children'][3]['type'] === 'button', 'paragraph of buttons → buttons');
ok($tree[0]['children'][3]['content']['variant'] === 'secondary' && $tree[0]['children'][3]['content']['link']['url'] === '/about', 'secondary button with link');
$s2 = $tree[1]['children'];
ok($s2[1]['type'] === 'div' && count($s2[1]['children']) === 2 && ($s2[1]['advanced']['cssClasses'] ?? '') === 'grid', 'grid → box with its classes');
ok($s2[2]['type'] === 'shortcode' && $s2[2]['content']['code'] === '[contact_form id="1"]', 'shortcode in content.code');
ok($s2[3]['type'] === 'code', 'form kept as code');
ok(($tree[0]['advanced']['cssClasses'] ?? '') === 'hero', 'section classes in advanced.cssClasses');
$built = (new HtmlToFlexiBuild())->build($html, '.hero{color:red}');
ok(str_contains($built['html'], 'flx-text__inner') && str_contains($built['html'], 'Intro <strong>text</strong>') && str_contains($built['html'], 'flx:dyn:'), 'saved markup has text and shortcode');
ok(str_starts_with($built['css'], '/*flx:2*/') && ($built['data'][0]['advanced']['customCss'] ?? '') === '.hero{color:red}', 'page CSS kept on the first element');
$ids = [];
array_walk_recursive($tree, function ($v, $k) use (&$ids) { if ($k === 'id') { $ids[] = $v; } });
ok(count($ids) === count(array_unique($ids)), 'unique node ids');

$svg = Placeholder::svg(800, 400, 'Team <photo>', '#0e7490', 'nope');
ok(@simplexml_load_string($svg) !== false && ! str_contains($svg, '<photo>'), 'placeholder svg valid & escaped');

/* ── Reference fetcher (offline parts) ──────────────────────────────── */
section('ReferenceFetcher');
foreach (['127.0.0.1', '10.1.2.3', '192.168.0.1', '169.254.169.254', '100.64.1.1', '::1', 'fd00::1', 'fe80::1', '::ffff:127.0.0.1', '0.0.0.0'] as $ip) {
    ok(! ReferenceFetcher::publicIp($ip), "private {$ip} blocked");
}
ok(ReferenceFetcher::publicIp('93.184.216.34') && ReferenceFetcher::publicIp('2606:4700::1111'), 'public IPs allowed');
$f = new ReferenceFetcher();
throws(fn () => $f->checkUrl('file:///etc/passwd'), 'file: scheme blocked');
throws(fn () => $f->checkUrl('http://127.0.0.1/'), 'loopback blocked');
throws(fn () => $f->checkUrl('http://user:pw@example.com/'), 'credentials blocked');
throws(fn () => $f->checkUrl('http://example.com:6379/'), 'odd port blocked');
ok(ReferenceFetcher::absolute('/a', 'https://x.test/b/c') === 'https://x.test/a', 'absolute root');
ok(ReferenceFetcher::absolute('d', 'https://x.test/b/c') === 'https://x.test/b/d', 'absolute relative');
ok(ReferenceFetcher::absolute('//cdn.test/a.css', 'https://x.test/') === 'https://cdn.test/a.css', 'protocol relative');
$page = '<html lang="en"><head><title>Dive Co</title><meta name="description" content="Dives"><link rel="stylesheet" href="/s.css"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter"><style>:root{--brand-primary:#0e7490}body{color:#222;font-family:Inter,sans-serif}</style></head>'
    .'<body><header class="site-header sticky"><img src="/logo.png" class="logo" alt="Dive Co"><nav><ul><li><a href="/">Home</a></li><li><a href="/trips">Trips</a><ul><li><a href="/trips/day">Day</a></li></ul></li></ul></nav></header>'
    .'<main><section class="hero"><h1>Explore the reef</h1><a class="btn" href="/book">Book</a></section><section><h2>Trips</h2><div class="grid"><div>1</div><div>2</div><div>3</div></div></section></main>'
    .'<footer><nav><a href="/privacy">Privacy</a></nav></footer></body></html>';
$sum = ReferenceFetcher::extract($page, 'https://dive.test/');
ok($sum['title'] === 'Dive Co' && $sum['lang'] === 'en', 'title & lang');
ok($sum['outline'][0] === 'h1: Explore the reef', 'outline');
ok($sum['navigation'][0]['where'] === 'header' && $sum['navigation'][0]['items'][2]['depth'] === 2, 'nav with depth');
ok($sum['stylesheets'] === ['https://dive.test/s.css'] && count($sum['font_links']) === 1, 'stylesheets vs fonts');
ok($sum['has_sticky_header_hint'] === true, 'sticky header hint');
ok(count($sum['sections']) >= 3, 'sections found');
ok($sum['images'][0]['logo_like'] === true, 'logo detected');
$d = ReferenceFetcher::cssDesign($sum['_inline_css']);
ok(isset($d['custom_properties']['--brand-primary']) && isset($d['colors']['#0e7490']) && isset($d['colors']['#222222']), 'palette & custom properties');

/* ── Agent context compaction ───────────────────────────────────────── */
section('Template name');
use App\Cms\Ai\Tools\TemplateTools as TT;
ok(TT::slugFromName('Coral Reef') === 'coral-reef', 'slug from name');
ok(TT::slugFromName('Café Ñoño!') === 'cafe-nono', 'accents transliterated: '.TT::slugFromName('Café Ñoño!'));
ok(TemplateFiles::validSlug(TT::slugFromName('★')), 'symbols-only name still gives a valid folder: '.TT::slugFromName('★'));
ok(TemplateFiles::validSlug(TT::slugFromName(str_repeat('Long name ', 20))), 'long names give a valid folder');
ok(TT::cleanName('  "<b>Harbor</b>"  ') === 'Harbor', 'name cleaned of tags, quotes and spaces');
ok(TT::chosenName(['template_name' => ' ']) === null && TT::chosenName(['template_name' => 'Tide']) === 'Tide', 'chosen name read from the plan');

section('Agent::compact');
$msgs = [];
$msgs[] = ['role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => 'w', 'name' => 'write_template_files', 'input' => ['files' => [['path' => 'a.css', 'content' => str_repeat('x', 5000)]]]]], 'raw' => ['provider' => 'openai', 'data' => []]];
$msgs[] = ['role' => 'user', 'content' => [['type' => 'tool_result', 'tool_use_id' => 'w', 'name' => 'x', 'content' => str_repeat('y', 5000), 'is_error' => false]]];
for ($i = 0; $i < 6; $i++) {
    $msgs[] = ['role' => $i % 2 ? 'user' : 'assistant', 'content' => [['type' => 'text', 'text' => 'recent']]];
}
$c = Agent::compact($msgs);
ok(str_contains($c[0]['content'][0]['input']['files'][0]['content'], 'omitted') && $c[0]['raw'] === null, 'old file contents dropped');
ok(strlen($c[1]['content'][0]['content']) < 500, 'old tool output trimmed over budget');
ok($c[7]['content'][0]['text'] === 'recent', 'recent messages untouched');

ok(is_array(Agent::compact([['id' => 1, 'role' => 'assistant', 'content' => [['type' => 'tool_use', 'id' => 'a', 'name' => 'write_template_files', 'input' => ['files' => '[{"path":"x.css","content":"a{}"}]']]]]])[0]['content'][0]['input']['files']), 'compact repairs a history with string "files"');

section('Tool input clean-up');
$reg = new App\Cms\Ai\Tools\ToolRegistry();
$in = $reg->coerce('write_template_files', ['files' => '[{"path":"src/a.css","content":"a{}"}]']);
ok(($in['files'][0]['path'] ?? '') === 'src/a.css', 'JSON-string array argument decoded');
ok(($reg->coerce('write_template_files', ['files' => ['path' => 'b.css', 'content' => '']])['files'][0]['path'] ?? '') === 'b.css', 'single object wrapped in a list');
ok(($reg->coerce('write_template_files', '{"files":[{"path":"c.css","content":""}]}')['files'][0]['path'] ?? '') === 'c.css', 'whole input as a JSON string decoded');
ok($reg->coerce('plan_menu', ['location' => 'primary', 'items' => '[{"title":"Home","page_id":1}]'])['items'][0]['title'] === 'Home', 'menu items decoded');
ok($reg->coerce('create_template', ['name' => '[not json'])['name'] === '[not json', 'plain strings left alone');

/* ── MCP ────────────────────────────────────────────────────────────── */
section('MCP');
$registry = new App\Cms\Ai\Tools\ToolRegistry();
$mcp = new App\Cms\Ai\Mcp\McpServer($registry,
    (new ReflectionClass(App\Cms\Ai\Agent\Store::class))->newInstanceWithoutConstructor(),
    new class implements App\Cms\Ai\Bridge\CoreBridge {
        public function activeTemplate(): string { return 'aurora'; }
        public function activateTemplate(string $slug): void {}
        public function templatesPath(): string { return '/tmp'; }
        public function templates(): array { return []; }
        public function activeTemplateSetting(): string { return 'active_template'; }
        public function menuLocations(?string $t = null): array { return []; }
        public function menus(): array { return []; }
        public function saveMenu(string $n, string $l, array $i): int|string { return 1; }
        public function deleteMenu(int|string $id): void {}
        public function widgetAreas(?string $t = null): array { return []; }
        public function widgetTypes(): array { return []; }
        public function saveWidgets(string $a, array $w): void {}
        public function reading(): array { return []; }
        public function setReading(string $m, ?int $f, ?int $b): void {}
        public function snapshot(): array { return []; }
        public function restore(array $s): void {}
        public function flexibuild(): array { return ['state' => 'missing']; }
        public function saveFlexiBuild(int $e, array $t, string $h, string $c = ''): void {}
        public function flexibuildEditorUrl(int $e): ?string { return null; }
    },
    new TemplateFiles($tmp), (new ReflectionClass(App\Cms\Ai\Template\TemplateBuilder::class))->newInstanceWithoutConstructor(), 1);
$init = $mcp->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-03-26']]);
ok($init['result']['protocolVersion'] === '2025-03-26' && $init['result']['serverInfo']['name'] === 'boholwebai', 'initialize negotiates version');
$init2 = $mcp->handle(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'initialize', 'params' => ['protocolVersion' => '1999-01-01']]);
ok($init2['result']['protocolVersion'] === '2025-06-18', 'initialize falls back to latest');
ok($mcp->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']) === null, 'notification gets no response');
$list = $mcp->handle(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list']);
$names = array_column($list['result']['tools'], 'name');
ok(in_array('create_template', $names, true) && in_array('request_activation', $names, true) && count($names) >= 20, 'tools/list ('.count($names).' tools)');
ok(isset($list['result']['tools'][0]['inputSchema']['type']), 'tools have inputSchema');
ok($mcp->handle(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'nope'])['error']['code'] === -32601, 'unknown method');
ok($mcp->handle(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'nope']])['error']['code'] === -32602, 'unknown tool');
ok($mcp->handle(['foo' => 'bar'])['error']['code'] === -32600, 'invalid request');
ok(json_encode($mcp->handle(['jsonrpc' => '2.0', 'id' => 6, 'method' => 'ping'])['result']) === '{}', 'ping returns {}');
$batch = $mcp->handle([['jsonrpc' => '2.0', 'id' => 7, 'method' => 'ping'], ['jsonrpc' => '2.0', 'method' => 'notifications/initialized']]);
ok(count($batch) === 1, 'batch skips notifications');

// Every tool schema must be valid for all three providers.
foreach ($registry->all() as $tool) {
    ok(($tool->schema['type'] ?? '') === 'object', "{$tool->name} schema is an object");
    ok(preg_match('/^[a-z_]{3,64}$/', $tool->name) === 1, "{$tool->name} name format");
    ok(strlen($tool->description) > 20, "{$tool->name} has a description");
}

@array_map('unlink', glob($tmp.'/aurora/src/*') ?: []);
@rmdir($tmp.'/aurora/src');
@unlink($tmp.'/aurora/template.json');
@rmdir($tmp.'/aurora');
@rmdir($tmp);

echo "\n".($fail ? "FAILED: {$fail} failed, {$pass} passed\n" : "OK: {$pass} passed\n");
exit($fail ? 1 : 0);
