<?php

/*
 * This file is part of ianm/oauth-amazon.
 *
 * Copyright (c) 2021 IanM.
 *
 *  For the full copyright and license information, please view the LICENSE.md
 *  file that was distributed with this source code.
 */

namespace IanM\OAuthAmazon\Tests\fixtures;

use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Answers Login with Amazon's token and profile endpoints in place of api.amazon.com, and records each request.
 */
class FakeAmazonApi
{
    /** @var RequestInterface[] */
    public array $requests = [];

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed>|null $tokenError the token endpoint's error body, or null to issue a token
     */
    public function __construct(
        public array $profile,
        public ?array $tokenError = null
    ) {
    }

    public function client(): Client
    {
        return new Client(['handler' => function (RequestInterface $request) {
            $this->requests[] = $request;

            $uri = $request->getUri();
            $endpoint = $uri->getScheme().'://'.$uri->getHost().$uri->getPath();

            return Create::promiseFor(match ($endpoint) {
                'https://api.amazon.com/auth/o2/token' => $this->tokenError === null
                    ? $this->json(200, ['access_token' => 'Atza|access-token', 'refresh_token' => 'Atzr|refresh-token', 'token_type' => 'bearer', 'expires_in' => 3600])
                    : $this->json(400, $this->tokenError),
                'https://api.amazon.com/user/profile' => $this->json(200, $this->profile),
                default => $this->json(404, ['error' => 'unexpected request to '.$endpoint]),
            });
        }]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }
}
