<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Prism\Prism\Enums\Provider;
use Prism\Prism\Facades\Prism;
use Prism\Prism\Facades\Tool;
use Prism\Prism\Schema\BooleanSchema;
use Prism\Prism\Schema\ObjectSchema;
use Prism\Prism\Schema\StringSchema;
use Prism\Prism\Structured\Response as StructuredResponse;

beforeEach(function (): void {
    config()->set('prism.providers.cloudru.api_key', 'test-key');
});

it('returns structured output through json_schema', function (): void {
    Http::fake([
        '*foundation-models.api.cloud.ru/v1/chat/completions' => Http::response([
            'id' => 'chatcmpl-cloudru-structured',
            'model' => 'GigaChat-3-Pro',
            'choices' => [[
                'index' => 0,
                'message' => [
                    'role' => 'assistant',
                    'content' => json_encode([
                        'weather' => '75º',
                        'game_time' => '3pm',
                        'coat_required' => false,
                    ]),
                ],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 59, 'completion_tokens' => 26],
        ]),
    ]);

    $schema = new ObjectSchema(
        'output',
        'the output object',
        [
            new StringSchema('weather', 'The weather forecast'),
            new StringSchema('game_time', 'The tigers game time'),
            new BooleanSchema('coat_required', 'whether a coat is required'),
        ],
        ['weather', 'game_time', 'coat_required']
    );

    $response = Prism::structured()
        ->withSchema($schema)
        ->using(Provider::CloudRu, 'GigaChat-3-Pro')
        ->withSystemPrompt('The tigers game is at 3pm in Detroit')
        ->withPrompt('What time is the tigers game today?')
        ->withMaxTokens(500)
        ->asStructured();

    Http::assertSent(function (Request $request): bool {
        $data = $request->data();

        expect($data['response_format']['type'])->toBe('json_schema');
        expect($data['response_format']['json_schema']['name'])->toBe('output');
        expect($data['response_format']['json_schema']['strict'])->toBeTrue();
        expect($data['response_format']['json_schema']['schema']['properties'])->toHaveKeys([
            'weather',
            'game_time',
            'coat_required',
        ]);
        expect($data['max_tokens'])->toBe(500);
        expect($data)->not->toHaveKey('max_completion_tokens');
        expect($data)->not->toHaveKey('structured_outputs');
        expect($data)->not->toHaveKey('tools');
        expect($data)->not->toHaveKey('tool_choice');
        expect($data['messages'][0])->toBe([
            'role' => 'system',
            'content' => 'The tigers game is at 3pm in Detroit',
        ]);

        return true;
    });

    expect($response)->toBeInstanceOf(StructuredResponse::class);
    expect($response->structured)->toBe([
        'weather' => '75º',
        'game_time' => '3pm',
        'coat_required' => false,
    ]);
    expect($response->usage->promptTokens)->toBe(59);
    expect($response->usage->completionTokens)->toBe(26);
});

it('runs a tool before returning structured output', function (): void {
    Http::fake([
        '*foundation-models.api.cloud.ru/v1/chat/completions' => Http::sequence()
            ->push([
                'id' => 'chatcmpl-cloudru-tool',
                'model' => 'GigaChat-3-Pro',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => null,
                        'tool_calls' => [[
                            'id' => 'call_1',
                            'type' => 'function',
                            'function' => [
                                'name' => 'weather',
                                'arguments' => '{"city":"Moscow"}',
                            ],
                        ]],
                    ],
                    'finish_reason' => 'tool_calls',
                ]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
            ])
            ->push([
                'id' => 'chatcmpl-cloudru-tool-result',
                'model' => 'GigaChat-3-Pro',
                'choices' => [[
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => json_encode(['weather' => 'sunny']),
                    ],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 20, 'completion_tokens' => 6],
            ]),
    ]);

    $tool = Tool::as('weather')
        ->for('returns the weather for a city')
        ->withStringParameter('city', 'The city to check')
        ->using(fn (string $city): string => 'sunny');

    $response = Prism::structured()
        ->using(Provider::CloudRu, 'GigaChat-3-Pro')
        ->withSchema(new ObjectSchema('output', 'the output object', [
            new StringSchema('weather', 'The weather forecast'),
        ], ['weather']))
        ->withTools([$tool])
        ->withMaxSteps(2)
        ->withPrompt('What is the weather in Moscow?')
        ->asStructured();

    expect($response->structured)->toBe(['weather' => 'sunny']);

    Http::assertSent(function (Request $request): bool {
        expect($request->data()['tools'])->toHaveCount(1);

        return true;
    });
    Http::assertSent(fn (Request $request): bool => collect($request->data()['messages'])->contains(
        fn (array $message): bool => $message === [
            'role' => 'tool',
            'tool_call_id' => 'call_1',
            'content' => 'sunny',
        ]
    ));
});
