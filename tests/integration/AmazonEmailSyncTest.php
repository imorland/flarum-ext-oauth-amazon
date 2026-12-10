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
use Flarum\User\User;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;

class AmazonEmailSyncTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use PerformsAmazonLogin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('fof-oauth', 'ianm-oauth-amazon');

        $this->prepareDatabase([
            User::class => [
                ['id' => 3, 'username' => 'linked', 'email' => 'linked@machine.local', 'is_email_confirmed' => 1, 'joined_at' => '2021-01-01 00:00:00'],
            ],
            LoginProvider::class => [
                ['id' => 1, 'user_id' => 3, 'provider' => 'amazon', 'identifier' => 'amzn1.account.LINKED', 'created_at' => '2021-01-01 00:00:00'],
            ],
        ]);

        $this->enableAmazon();
        $this->setting('mail_driver', 'log');
    }

    private function captureLogs(): TestHandler
    {
        $handler = new TestHandler();

        /** @var Logger $logger */
        $logger = $this->app()->getContainer()->make('log');
        $logger->pushHandler($handler);

        return $handler;
    }

    /**
     * @return string[] the messages sent to `$to` through the log mail driver
     */
    private function mailTo(TestHandler $logs, string $to): array
    {
        $messages = [];

        foreach ($logs->getRecords() as $record) {
            $message = (string) $record['message'];

            if (str_contains($message, 'Subject:') && preg_match('/^To: (.+)$/m', $message, $matches) && str_contains($matches[1], $to)) {
                $messages[] = $message;
            }
        }

        return $messages;
    }

    #[Test]
    public function a_new_amazon_email_asks_the_member_to_confirm_it(): void
    {
        $this->setting('fof-oauth.update_email_from_provider', 1);
        $this->fakeAmazon(['user_id' => 'amzn1.account.LINKED', 'name' => 'Linked', 'email' => 'new@example.com']);
        $logs = $this->captureLogs();

        $response = $this->amazonCallback();

        $this->assertSame(3, $this->loggedInUserId($response));
        $this->assertSame('linked@machine.local', User::find(3)->email);

        $confirmation = $this->mailTo($logs, 'new@example.com');
        $this->assertCount(1, $confirmation);
        $this->assertStringContainsString('/confirm/', $confirmation[0]);
        $this->assertCount(1, $this->mailTo($logs, 'linked@machine.local'));
    }

    #[Test]
    public function nothing_is_sent_when_the_sync_is_off(): void
    {
        $this->setting('fof-oauth.update_email_from_provider', 0);
        $this->fakeAmazon(['user_id' => 'amzn1.account.LINKED', 'name' => 'Linked', 'email' => 'new@example.com']);
        $logs = $this->captureLogs();

        $response = $this->amazonCallback();

        $this->assertSame(3, $this->loggedInUserId($response));
        $this->assertSame('linked@machine.local', User::find(3)->email);
        $this->assertSame([], $this->mailTo($logs, 'new@example.com'));
        $this->assertSame([], $this->mailTo($logs, 'linked@machine.local'));
    }

    #[Test]
    public function nothing_is_sent_when_the_email_is_unchanged(): void
    {
        $this->setting('fof-oauth.update_email_from_provider', 1);
        $this->fakeAmazon(['user_id' => 'amzn1.account.LINKED', 'name' => 'Linked', 'email' => 'linked@machine.local']);
        $logs = $this->captureLogs();

        $response = $this->amazonCallback();

        $this->assertSame(3, $this->loggedInUserId($response));
        $this->assertSame([], $this->mailTo($logs, 'linked@machine.local'));
    }
}
