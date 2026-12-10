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
use Flarum\User\LoginProvider;
use Flarum\User\RegistrationToken;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class AmazonCallbackTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use PerformsAmazonLogin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-oauth', 'ianm-oauth-amazon');

        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'linked', 'email' => 'linked@machine.local', 'is_email_confirmed' => 1, 'joined_at' => '2021-01-01 00:00:00'],
                ['id' => 4, 'username' => 'existing', 'email' => 'existing@machine.local', 'is_email_confirmed' => 1, 'joined_at' => '2021-01-01 00:00:00'],
            ],
            LoginProvider::class => [
                ['id' => 1, 'user_id' => 3, 'provider' => 'amazon', 'identifier' => 'amzn1.account.LINKED', 'created_at' => '2021-01-01 00:00:00'],
            ],
        ]);

        $this->enableAmazon();
        $this->setting('fof-oauth.update_email_from_provider', 0);
    }

    private function registrationToken(string $location): ?RegistrationToken
    {
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return isset($query['_flarum_auth']) ? RegistrationToken::find($query['_flarum_auth']) : null;
    }

    #[Test]
    public function the_callback_exchanges_the_code_and_reads_the_profile_with_the_configured_client(): void
    {
        $api = $this->fakeAmazon(['user_id' => 'amzn1.account.NEW', 'name' => 'New Comer', 'email' => 'newcomer@example.com']);

        $this->amazonCallback();

        $this->assertCount(2, $api->requests);

        [$tokenRequest, $profileRequest] = $api->requests;

        $this->assertSame('POST', $tokenRequest->getMethod());
        $this->assertSame('https://api.amazon.com/auth/o2/token', (string) $tokenRequest->getUri());
        parse_str((string) $tokenRequest->getBody(), $form);
        $this->assertSame('authorization_code', $form['grant_type'] ?? null);
        $this->assertSame('the-code', $form['code'] ?? null);
        $this->assertSame('the-client-id', $form['client_id'] ?? null);
        $this->assertSame('the-client-secret', $form['client_secret'] ?? null);
        $this->assertSame('http://localhost/auth/amazon', $form['redirect_uri'] ?? null);

        $this->assertSame('GET', $profileRequest->getMethod());
        $this->assertSame('https://api.amazon.com/user/profile?access_token='.urlencode('Atza|access-token'), (string) $profileRequest->getUri());
    }

    #[Test]
    public function a_new_amazon_user_signs_up_with_their_amazon_email_already_confirmed(): void
    {
        $this->fakeAmazon(['user_id' => 'amzn1.account.NEW', 'name' => 'New Comer', 'email' => 'newcomer@example.com']);

        $response = $this->amazonCallback();

        $this->assertSame(302, $response->getStatusCode());
        $this->assertNull($this->loggedInUserId($response));

        $token = $this->registrationToken($response->getHeaderLine('Location'));
        $this->assertNotNull($token);
        $this->assertSame('amazon', $token->provider);
        $this->assertSame('amzn1.account.NEW', $token->identifier);
        $this->assertSame(['email' => 'newcomer@example.com'], $token->user_attributes);

        $signUp = $this->send($this->request('POST', '/api/users', [
            'json' => ['data' => ['type' => 'users', 'attributes' => ['username' => 'newcomer', 'token' => $token->token]]],
        ])->withAttribute('bypassCsrfToken', true));

        $this->assertSame(201, $signUp->getStatusCode(), (string) $signUp->getBody());

        $user = User::where('username', 'newcomer')->firstOrFail();
        $this->assertSame('newcomer@example.com', $user->email);
        $this->assertTrue((bool) $user->is_email_confirmed);
        $this->assertSame($user->id, (int) LoginProvider::where('provider', 'amazon')->where('identifier', 'amzn1.account.NEW')->value('user_id'));
    }

    #[Test]
    public function an_amazon_email_matching_an_account_logs_in_to_it_and_links_amazon(): void
    {
        $this->fakeAmazon(['user_id' => 'amzn1.account.NEW', 'name' => 'Existing', 'email' => 'existing@machine.local']);

        $response = $this->amazonCallback('/d/1');

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/d/1?_flarum_linked=amazon', $response->getHeaderLine('Location'));
        $this->assertSame(4, $this->loggedInUserId($response));
        $this->assertSame(4, (int) LoginProvider::where('provider', 'amazon')->where('identifier', 'amzn1.account.NEW')->value('user_id'));
        $this->assertSame(0, RegistrationToken::query()->count());
    }

    #[Test]
    public function a_linked_amazon_account_logs_in_to_its_own_account_even_when_its_email_belongs_to_another(): void
    {
        $this->fakeAmazon(['user_id' => 'amzn1.account.LINKED', 'name' => 'Linked', 'email' => 'existing@machine.local']);

        $response = $this->amazonCallback();

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/', $response->getHeaderLine('Location'));
        $this->assertSame(3, $this->loggedInUserId($response));
        $this->assertSame(1, LoginProvider::where('provider', 'amazon')->count());
        $this->assertSame('linked@machine.local', User::find(3)->email);
    }

    #[Test]
    public function a_member_can_link_amazon_from_their_account(): void
    {
        $this->fakeAmazon(['user_id' => 'amzn1.account.MEMBER', 'name' => 'Normal', 'email' => 'someone-else@example.com']);

        $response = $this->amazonLinkCallback(2);

        $this->assertSame(302, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame(2, (int) LoginProvider::where('provider', 'amazon')->where('identifier', 'amzn1.account.MEMBER')->value('user_id'));
    }

    #[Test]
    public function a_profile_without_an_email_is_refused(): void
    {
        $api = $this->fakeAmazon(['user_id' => 'amzn1.account.NEW', 'name' => 'No Email']);

        $response = $this->amazonCallback();

        $this->assertCount(2, $api->requests);
        $this->assertSame(401, $response->getStatusCode());
        $this->assertStringContainsString('text/html', $response->getHeaderLine('Content-Type'));
        $this->assertNull($this->loggedInUserId($response));
        $this->assertSame(0, RegistrationToken::query()->count());
        $this->assertFalse(LoginProvider::where('identifier', 'amzn1.account.NEW')->exists());
    }

    #[Test]
    public function a_callback_with_the_wrong_state_never_reaches_amazon(): void
    {
        $api = $this->fakeAmazon(['user_id' => 'amzn1.account.LINKED', 'email' => 'linked@machine.local']);

        $response = $this->amazonCallback('/', 'tampered');

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame([], $api->requests);
        $this->assertNull($this->loggedInUserId($response));
    }

    #[Test]
    public function a_code_amazon_rejects_logs_nobody_in(): void
    {
        $api = $this->fakeAmazon(
            ['user_id' => 'amzn1.account.LINKED', 'email' => 'linked@machine.local'],
            ['error' => 'invalid_grant', 'error_description' => 'The authorization code is invalid or has expired.']
        );

        $response = $this->amazonCallback();

        $this->assertSame(401, $response->getStatusCode());
        $this->assertStringContainsString('text/html', $response->getHeaderLine('Content-Type'));
        $this->assertCount(1, $api->requests);
        $this->assertNull($this->loggedInUserId($response));
        $this->assertSame(0, RegistrationToken::query()->count());
    }
}
