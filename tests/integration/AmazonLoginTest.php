<?php

/*
 * This file is part of ianm/oauth-amazon.
 *
 * Copyright (c) 2021 IanM.
 *
 *  For the full copyright and license information, please view the LICENSE.md
 *  file that was distributed with this source code.
 */

namespace IanM\OAuthAmazon\Tests\integration;

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

class AmazonLoginTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-oauth', 'ianm-oauth-amazon');

        $this->setting('fof-oauth.amazon', 1);
        $this->setting('fof-oauth.amazon.client_id', 'the-client-id');
        $this->setting('fof-oauth.amazon.client_secret', 'the-client-secret');
    }

    #[Test]
    public function login_redirects_to_amazon(): void
    {
        $response = $this->send($this->request('GET', '/auth/amazon'));

        $this->assertSame(302, $response->getStatusCode());

        $url = parse_url($response->getHeaderLine('Location'));
        parse_str($url['query'] ?? '', $query);

        $this->assertSame('https', $url['scheme'] ?? null);
        $this->assertSame('www.amazon.com', $url['host'] ?? null);
        $this->assertSame('/ap/oa', $url['path'] ?? null);
        $this->assertSame('the-client-id', $query['client_id'] ?? null);
        $this->assertSame('http://localhost/auth/amazon', $query['redirect_uri'] ?? null);
        $this->assertNotEmpty($query['state'] ?? null);
    }

    #[Test]
    public function forum_lists_the_enabled_provider(): void
    {
        $response = $this->send($this->request('GET', '/api'));

        $this->assertSame(200, $response->getStatusCode());

        $providers = json_decode((string) $response->getBody(), true)['data']['attributes']['fof-oauth'] ?? null;

        $this->assertIsArray($providers);
        $this->assertContains('amazon', array_column($providers, 'name'));
    }

    #[Test]
    public function disabled_provider_is_not_listed(): void
    {
        $this->setting('fof-oauth.amazon', 0);

        $response = $this->send($this->request('GET', '/api'));

        $this->assertSame(200, $response->getStatusCode());

        $providers = json_decode((string) $response->getBody(), true)['data']['attributes']['fof-oauth'] ?? null;

        $this->assertIsArray($providers);
        $this->assertNotContains('amazon', array_column($providers, 'name'));
    }
}
