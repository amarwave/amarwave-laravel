<?php

declare(strict_types=1);

namespace AmarWave\Laravel\Tests;

use AmarWave\Laravel\AmarWave;
use AmarWave\Laravel\AmarWaveBroadcaster;
use AmarWave\Laravel\AmarWaveClient;
use AmarWave\Laravel\AmarWaveException;
use AmarWave\Laravel\AmarWaveServiceProvider;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Broadcast;
use Orchestra\Testbench\TestCase;

class AmarWaveTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AmarWaveServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('amarwave.app_key', 'test-key');
        $app['config']->set('amarwave.app_secret', 'test-secret');
        $app['config']->set('broadcasting.connections.amarwave', ['driver' => 'amarwave']);
    }

    public function testFacadeSignsPrivateChannel(): void
    {
        $this->assertSame(
            'test-key:3bc65d5cd0a0506fdf791b8ac17654fcca6e5d98675585bcd4744a165f51146b',
            AmarWave::authenticate('123.456', 'private-chat'),
        );
    }

    public function testBroadcastDriverIsRegistered(): void
    {
        $this->assertInstanceOf(AmarWaveBroadcaster::class, Broadcast::connection('amarwave'));
    }

    public function testBroadcastSendsToEveryChannel(): void
    {
        $sent   = [];
        $client = $this->createMock(AmarWaveClient::class);
        $client->method('trigger')->willReturnCallback(function (...$args) use (&$sent) {
            $sent[] = $args;
            return [];
        });

        (new AmarWaveBroadcaster($client))->broadcast(['a', 'b'], 'message', ['text' => 'hi', 'socket' => null]);

        $this->assertSame([['a', 'message', ['text' => 'hi']], ['b', 'message', ['text' => 'hi']]], $sent);
    }

    public function testBroadcastReportsFailure(): void
    {
        $client = $this->createMock(AmarWaveClient::class);
        $client->method('trigger')->willThrowException(new AmarWaveException('server down', 500));

        $this->expectException(BroadcastException::class);
        (new AmarWaveBroadcaster($client))->broadcast(['a'], 'message');
    }
}
