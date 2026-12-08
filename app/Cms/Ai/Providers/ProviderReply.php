<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Providers;

final class ProviderReply
{
    /**
     * @param list<array> $content   neutral blocks (text, tool_use)
     * @param mixed       $raw       provider-specific output to replay on the next turn (or null)
     */
    public function __construct(
        public readonly array $content,
        public readonly mixed $raw = null,
        public readonly string $stopReason = '',
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
    ) {
    }

    /** @return list<array{type:string,id:string,name:string,input:array}> */
    public function toolCalls(): array
    {
        return array_values(array_filter($this->content, fn ($b) => ($b['type'] ?? '') === 'tool_use'));
    }

    public function text(): string
    {
        return trim(implode("\n\n", array_map(
            fn ($b) => $b['text'],
            array_filter($this->content, fn ($b) => ($b['type'] ?? '') === 'text')
        )));
    }

    public function truncated(): bool
    {
        return in_array($this->stopReason, ['max_tokens', 'MAX_TOKENS', 'max_output_tokens', 'incomplete'], true);
    }
}
