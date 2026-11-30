<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;

beforeEach(function (): void {
    config()->set('prism.providers.cloudru.api_key', 'test-key');
});

it('subtracts cached and created cache tokens from the prompt bucket', function (): void {
    Http::fake([
        '*foundation-models.api.cloud.ru/v1/chat/completions' => Http::response([
            'id' => 'chatcmpl-cloudru-usage',
            'model' => 'GigaChat-3-Pro',
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => 'Ответ'],
                'finish_reason' => 'stop',
            ]],
            'usage' => [
                'prompt_tokens' => 700,
                'completion_tokens' => 50,
                'total_tokens' => 750,
                'prompt_tokens_details' => [
                    'cached_tokens' => 400,
                    'created_cache_tokens' => 200,
                ],
                'completion_tokens_details' => [
                    'reasoning_tokens' => 30,
                ],
            ],
        ]),
    ]);

    $response = Prism::text()
        ->using(Provider::CloudRu, 'GigaChat-3-Pro')
        ->withPrompt('тест')
        ->asText();

    expect($response->usage->promptTokens)->toBe(100);
    expect($response->usage->completionTokens)->toBe(50);
    expect($response->usage->cacheReadInputTokens)->toBe(400);
    expect($response->usage->cacheWriteInputTokens)->toBe(200);
    expect($response->usage->thoughtTokens)->toBe(30);
});

it('never reports a negative prompt bucket', function (): void {
    Http::fake([
        '*foundation-models.api.cloud.ru/v1/chat/completions' => Http::response([
            'id' => 'chatcmpl-cloudru-usage-floor',
            'model' => 'GigaChat-3-Pro',
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => 'Ответ'],
                'finish_reason' => 'stop',
            ]],
            'usage' => [
                'prompt_tokens' => 10,
                'completion_tokens' => 5,
                'prompt_tokens_details' => [
                    'cached_tokens' => 8,
                    'created_cache_tokens' => 5,
                ],
            ],
        ]),
    ]);

    $response = Prism::text()
        ->using(Provider::CloudRu, 'GigaChat-3-Pro')
        ->withPrompt('тест')
        ->asText();

    expect($response->usage->promptTokens)->toBe(0);
    expect($response->usage->cacheReadInputTokens)->toBe(8);
    expect($response->usage->cacheWriteInputTokens)->toBe(5);
});
