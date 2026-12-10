<?php

/*
 * This file is part of ianm/oauth-amazon.
 *
 * Copyright (c) 2021 IanM.
 *
 *  For the full copyright and license information, please view the LICENSE.md
 *  file that was distributed with this source code.
 */

namespace IanM\OAuthAmazon\Tests\unit\Providers;

use Flarum\Forum\Auth\Registration;
use Flarum\Settings\SettingsRepositoryInterface;
use FoF\OAuth\Errors\AuthenticationException;
use IanM\OAuthAmazon\Providers\Amazon;
use Luchianenco\OAuth2\Client\Provider\Amazon as AmazonProvider;
use Luchianenco\OAuth2\Client\Provider\AmazonResourceOwner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AmazonTest extends TestCase
{
    private function amazon(array $settings = []): Amazon
    {
        $repository = $this->createStub(SettingsRepositoryInterface::class);
        $repository->method('get')->willReturnCallback(fn (string $key) => $settings[$key] ?? null);

        return new Amazon($repository);
    }

    private function owner(array $response): AmazonResourceOwner
    {
        return new AmazonResourceOwner($response);
    }

    #[Test]
    public function email_is_provided_as_trusted(): void
    {
        $registration = new Registration();
        $response = ['user_id' => 'amzn1.account.ABC', 'name' => 'Jane Doe', 'email' => 'jane@example.com'];

        $this->amazon()->suggestions($registration, $this->owner($response), 'token');

        $this->assertSame('jane@example.com', $registration->getProvided()['email'] ?? null);
        $this->assertArrayNotHasKey('email', $registration->getSuggested());
        $this->assertSame($response, $registration->getPayload());
    }

    #[Test]
    public function missing_email_is_rejected(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->amazon()->suggestions(new Registration(), $this->owner(['user_id' => 'amzn1.account.ABC']), 'token');
    }

    #[Test]
    public function empty_email_is_rejected(): void
    {
        $this->expectException(AuthenticationException::class);

        $this->amazon()->suggestions(new Registration(), $this->owner(['user_id' => 'amzn1.account.ABC', 'email' => '']), 'token');
    }

    #[Test]
    public function verified_email_is_the_profile_email(): void
    {
        $this->assertSame('jane@example.com', $this->amazon()->getProviderVerifiedEmail($this->owner(['email' => 'jane@example.com']), 'token'));
        $this->assertNull($this->amazon()->getProviderVerifiedEmail($this->owner([]), 'token'));
        $this->assertNull($this->amazon()->getProviderVerifiedEmail($this->owner(['email' => '']), 'token'));
    }

    #[Test]
    public function there_is_no_avatar(): void
    {
        $this->assertNull($this->amazon()->avatarUrl($this->owner(['email' => 'jane@example.com']), 'token'));
    }

    #[Test]
    public function client_uses_the_configured_credentials_and_redirect_uri(): void
    {
        $client = $this->amazon([
            'fof-oauth.amazon.client_id'     => 'the-client-id',
            'fof-oauth.amazon.client_secret' => 'the-client-secret',
        ])->provider('https://forum.example.com/auth/amazon');

        $this->assertInstanceOf(AmazonProvider::class, $client);

        $url = parse_url($client->getAuthorizationUrl());
        parse_str($url['query'] ?? '', $query);

        $this->assertSame('www.amazon.com', $url['host'] ?? null);
        $this->assertSame('the-client-id', $query['client_id'] ?? null);
        $this->assertSame('https://forum.example.com/auth/amazon', $query['redirect_uri'] ?? null);
        $this->assertSame('profile', $query['scope'] ?? null);
    }
}
