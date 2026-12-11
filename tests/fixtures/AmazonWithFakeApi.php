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

use Flarum\Settings\SettingsRepositoryInterface;
use IanM\OAuthAmazon\Providers\Amazon;
use League\OAuth2\Client\Provider\AbstractProvider;

/**
 * Keeps the provider's own client configuration under test; only the transport is faked.
 */
class AmazonWithFakeApi extends Amazon
{
    public function __construct(SettingsRepositoryInterface $settings, private FakeAmazonApi $api)
    {
        parent::__construct($settings);
    }

    public function provider(string $redirectUri): AbstractProvider
    {
        $client = parent::provider($redirectUri);
        $client->setHttpClient($this->api->client());

        return $client;
    }
}
