<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Prism\Prism\Enums\FinishReason;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Text\Response as TextResponse;

beforeEach(function (): void {
    config()->set('prism.providers.cloudru.api_key', 'test-key');
});

it('can generate text with a prompt', function (): void {
    Http::fake([
        '*foundation-models.api.cloud.ru/v1/chat/completions' => Http::response([
            'id' => 'chatcmpl-cloudru-1',
            'model' => 'GigaChat-3-Pro',
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => 'Привет, я GigaChat.'],
                'finish_reason' => 'stop',
            ]],
            'usage' => [
                'prompt_tokens' => 7,
                'completion_tokens' => 42,
                'total_tokens' => 49,
            ],
        ]),
    ]);

    $response = Prism::text()
        ->using(Provider::CloudRu, 'GigaChat-3-Pro')
        ->withPrompt('Кто ты?')
        ->asText();

    Http::assertSent(function (Request $request): bool {
        expect($request->url())->toBe('https://foundation-models.api.cloud.ru/v1/chat/completions');
        expect($request->data()['model'])->toBe('GigaChat-3-Pro');
        expect($request->data())->not->toHaveKey('tools');
        expect($request->data())->not->toHaveKey('max_tokens');

        return true;
    });

    expect($response)->toBeInstanceOf(TextResponse::class);
    expect($response->text)->toBe('Привет, я GigaChat.');
    expect($response->finishReason)->toBe(FinishReason::Stop);
    expect($response->meta->id)->toBe('chatcmpl-cloudru-1');
    expect($response->meta->model)->toBe('GigaChat-3-Pro');
    expect($response->usage->promptTokens)->toBe(7);
    expect($response->usage->completionTokens)->toBe(42);
    expect($response->usage->cacheReadInputTokens)->toBeNull();
    expect($response->usage->cacheWriteInputTokens)->toBeNull();
    expect($response->usage->thoughtTokens)->toBeNull();
});

it('sends a system prompt as a regular system message', function (): void {
    Http::fake([
        '*foundation-models.api.cloud.ru/v1/chat/completions' => Http::response([
            'id' => 'chatcmpl-cloudru-2',
            'model' => 'GigaChat3-10B-A1.8B',
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => 'Ответ'],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
        ]),
    ]);

    Prism::text()
        ->using(Provider::CloudRu, 'GigaChat3-10B-A1.8B')
        ->withSystemPrompt('Ты новостной редактор.')
        ->withPrompt('Перепиши текст.')
        ->asText();

    Http::assertSent(function (Request $request): bool {
        $messages = $request->data()['messages'];

        expect($messages[0])->toBe([
            'role' => 'system',
            'content' => 'Ты новостной редактор.',
        ]);

        return true;
    });
});
