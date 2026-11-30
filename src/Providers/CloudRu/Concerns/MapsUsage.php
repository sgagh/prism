<?php

declare(strict_types=1);

namespace Prism\Prism\Providers\CloudRu\Concerns;

use Prism\Prism\ValueObjects\Usage;

trait MapsUsage
{
    /**
     * Cloud.ru's `prompt_tokens` includes the tokens read from the cache and the
     * tokens written to it, so the prompt bucket is what remains once both are
     * taken out. A replayed response can report more cache tokens than prompt
     * tokens, hence the floor at zero.
     *
     * @param  array<string, mixed>  $usage
     */
    protected function mapUsage(array $usage): Usage
    {
        $cacheReadTokens = $this->reportedTokenCount($usage, 'prompt_tokens_details.cached_tokens');
        $cacheWriteTokens = $this->reportedTokenCount($usage, 'prompt_tokens_details.created_cache_tokens');

        return new Usage(
            promptTokens: max(
                0,
                (int) data_get($usage, 'prompt_tokens', 0) - (int) $cacheReadTokens - (int) $cacheWriteTokens
            ),
            completionTokens: (int) data_get($usage, 'completion_tokens', 0),
            cacheWriteInputTokens: $cacheWriteTokens,
            cacheReadInputTokens: $cacheReadTokens,
            thoughtTokens: $this->reportedTokenCount($usage, 'completion_tokens_details.reasoning_tokens'),
        );
    }

    /**
     * @param  array<string, mixed>  $usage
     */
    protected function reportedTokenCount(array $usage, string $key): ?int
    {
        $tokens = data_get($usage, $key);

        return $tokens === null ? null : (int) $tokens;
    }
}
