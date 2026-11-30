<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;

beforeEach(function (): void {
    config()->set('prism.providers.cloudru.api_key', 'test-key');
});

it('returns embeddings with the model dimension', function (): void {
    Http::fake([
        '*foundation-models.api.cloud.ru/v1/embeddings' => Http::response([
            'model' => 'ai-sage/Giga-Embeddings-instruct-480M',
            'data' => [
                ['index' => 0, 'embedding' => array_fill(0, 1024, 0.1)],
                ['index' => 1, 'embedding' => array_fill(0, 1024, 0.2)],
            ],
            'usage' => ['prompt_tokens' => 8, 'total_tokens' => 8],
        ]),
    ]);

    $response = Prism::embeddings()
        ->using(Provider::CloudRu, 'ai-sage/Giga-Embeddings-instruct-480M')
        ->fromArray(['Первый текст', 'Второй текст'])
        ->asEmbeddings();

    Http::assertSent(function (Request $request): bool {
        expect($request->data()['model'])->toBe('ai-sage/Giga-Embeddings-instruct-480M');
        expect($request->data()['input'])->toBe(['Первый текст', 'Второй текст']);

        return true;
    });

    expect($response->embeddings)->toHaveCount(2);
    expect($response->embeddings[0]->embedding)->toHaveCount(1024);
    expect($response->embeddings[0]->embedding[0])->toBe(0.1);
    expect($response->usage->tokens)->toBe(8);
    expect($response->meta->model)->toBe('ai-sage/Giga-Embeddings-instruct-480M');
});
