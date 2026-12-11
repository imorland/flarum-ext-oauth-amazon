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

use Dflydev\FigCookies\SetCookies;
use Flarum\Settings\SettingsRepositoryInterface;
use IanM\OAuthAmazon\Providers\Amazon;
use IanM\OAuthAmazon\Tests\fixtures\AmazonWithFakeApi;
use IanM\OAuthAmazon\Tests\fixtures\FakeAmazonApi;
use Psr\Http\Message\ResponseInterface;

trait PerformsAmazonLogin
{
    protected function enableAmazon(): void
    {
        $this->setting('fof-oauth.amazon', 1);
        $this->setting('fof-oauth.amazon.client_id', 'the-client-id');
        $this->setting('fof-oauth.amazon.client_secret', 'the-client-secret');
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed>|null $tokenError
     */
    protected function fakeAmazon(array $profile, ?array $tokenError = null): FakeAmazonApi
    {
        $api = new FakeAmazonApi($profile, $tokenError);
        $container = $this->app()->getContainer();

        $container->instance(Amazon::class, new AmazonWithFakeApi($container->make(SettingsRepositoryInterface::class), $api));

        return $api;
    }

    protected function amazonCallback(string $returnTo = '/', ?string $state = null): ResponseInterface
    {
        $init = $this->send($this->request('GET', '/auth/amazon')->withQueryParams(['returnTo' => $returnTo]));

        $this->assertSame(302, $init->getStatusCode(), 'Expected a redirect to Amazon');

        parse_str((string) parse_url($init->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        return $this->send(
            $this->request('GET', '/auth/amazon')
                ->withQueryParams(['code' => 'the-code', 'state' => $state ?? $query['state']])
                ->withCookieParams($this->cookiesFrom($init))
        );
    }

    protected function amazonLinkCallback(int $userId): ResponseInterface
    {
        $init = $this->requestAsUser(
            $this->request('GET', '/auth/amazon')->withQueryParams(['linkTo' => $userId, 'returnTo' => '/settings']),
            $userId
        );

        $response = $this->send($init);

        $this->assertSame(302, $response->getStatusCode(), 'Expected a redirect to Amazon');

        parse_str((string) parse_url($response->getHeaderLine('Location'), PHP_URL_QUERY), $query);

        // The init request's remember cookie must be kept: a new token would end the session holding the state.
        return $this->send(
            $this->request('GET', '/auth/amazon')
                ->withQueryParams(['code' => 'the-code', 'state' => $query['state']])
                ->withCookieParams(array_merge($init->getCookieParams(), $this->cookiesFrom($response)))
        );
    }

    /**
     * The user the forum sees on the next request made with the response's cookies, or null for a guest.
     */
    protected function loggedInUserId(ResponseInterface $response): ?int
    {
        $next = $this->send($this->request('GET', '/api')->withCookieParams($this->cookiesFrom($response)));

        $this->assertSame(200, $next->getStatusCode());

        $actor = json_decode((string) $next->getBody(), true)['data']['relationships']['actor']['data'] ?? null;

        return $actor === null ? null : (int) $actor['id'];
    }

    /**
     * @return array<string, string>
     */
    protected function cookiesFrom(ResponseInterface $response): array
    {
        $cookies = [];

        foreach (SetCookies::fromResponse($response)->getAll() as $cookie) {
            $cookies[$cookie->getName()] = (string) $cookie->getValue();
        }

        return $cookies;
    }
}
