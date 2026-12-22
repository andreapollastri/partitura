<?php

declare(strict_types=1);

namespace FernwayDemo;

use Symfony\Component\HttpClient\Response\MockResponse;

final class StripeStub
{
    public function __invoke(): MockResponse
    {
        return new MockResponse(json_encode(['error' => [
            'message' => 'No such API key: sk_test_FernwayDemoNotALiveKey',
            'type' => 'invalid_request_error',
        ]], \JSON_THROW_ON_ERROR), ['http_code' => 401]);
    }
}
