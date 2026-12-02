<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Monolog\Handler\NullHandler;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Aucun test ne doit appeler un vrai serveur (Keycloak…) : tout appel HTTP doit être simulé
        Http::preventStrayRequests();

        // Les SMS du pilote « journal » ne s'écrivent pas dans storage/logs/sms.log pendant les tests
        config(['logging.channels.sms' => ['driver' => 'monolog', 'handler' => NullHandler::class]]);
    }
}
