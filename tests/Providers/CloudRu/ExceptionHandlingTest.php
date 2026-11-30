<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Prism\Prism\Exceptions\PrismException;
use Prism\Prism\Exceptions\PrismProviderOverloadedException;
use Prism\Prism\Exceptions\PrismRateLimitedException;
use Prism\Prism\Exceptions\PrismRequestTooLargeException;
use Prism\Prism\Providers\CloudRu\CloudRu;

beforeEach(function (): void {
    $this->provider = new CloudRu(
        apiKey: 'test-key',
        url: 'https://foundation-models.api.cloud.ru/v1'
    );
});

function createCloudRuMockResponse(int $statusCode, array $json = []): Response
{
    $mockResponse = Mockery::mock(Response::class);
    $mockResponse->shouldReceive('getStatusCode')->andReturn($statusCode);
    $mockResponse->shouldReceive('status')->andReturn($statusCode);
    $mockResponse->shouldReceive('json')->andReturn($json);
    $mockResponse->shouldReceive('toPsrResponse')->andReturn(new PsrResponse($statusCode));

    return $mockResponse;
}

it('shows the top-level message', function (): void {
    $exception = new RequestException(createCloudRuMockResponse(422, [
        'message' => 'Model is not available',
    ]));

    expect(fn () => $this->provider->handleRequestException('GigaChat-3-Pro', $exception))
        ->toThrow(PrismException::class, 'Cloud.ru Error [422]: Model is not available');
});

it('shows the first detail message when the top-level message is missing', function (): void {
    $exception = new RequestException(createCloudRuMockResponse(422, [
        'detail' => [['msg' => 'Input is too long']],
    ]));

    expect(fn () => $this->provider->handleRequestException('GigaChat-3-Pro', $exception))
        ->toThrow(PrismException::class, 'Cloud.ru Error [422]: Input is too long');
});

it('keeps the error type when Cloud.ru sends one', function (): void {
    $exception = new RequestException(createCloudRuMockResponse(400, [
        'type' => 'invalid_request_error',
        'message' => 'Invalid request parameters',
    ]));

    expect(fn () => $this->provider->handleRequestException('GigaChat-3-Pro', $exception))
        ->toThrow(PrismException::class, 'Cloud.ru Error [400]: invalid_request_error - Invalid request parameters');
});

it('converts rate limits to the standard Prism exception', function (): void {
    $exception = new RequestException(createCloudRuMockResponse(429));

    expect(fn () => $this->provider->handleRequestException('GigaChat-3-Pro', $exception))
        ->toThrow(PrismRateLimitedException::class);
});

it('converts request-too-large responses to the standard Prism exception', function (): void {
    $exception = new RequestException(createCloudRuMockResponse(413));

    expect(fn () => $this->provider->handleRequestException('GigaChat-3-Pro', $exception))
        ->toThrow(PrismRequestTooLargeException::class);
});

it('converts overloaded responses to the standard Prism exception', function (): void {
    $exception = new RequestException(createCloudRuMockResponse(529));

    expect(fn () => $this->provider->handleRequestException('GigaChat-3-Pro', $exception))
        ->toThrow(PrismProviderOverloadedException::class);
});
