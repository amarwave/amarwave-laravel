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
    protected function getPackageProviders($app)
    {
        return [AmarWaveServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('amarwave.app_key', 'test-key');
        $app['config']->set('amarwave.app_secret', 'test-secret');
        $app['config']->set('broadcasting.connections.amarwave', ['driver' => 'amarwave']);
    }

    public function testFacadeSignsPrivateChannel(): void
    {
        $this->assertSame(
            'test-key:3bc65d5cd0a0506fdf791b8ac17654fcca6e5d98675585bcd4744a165f51146b',
            AmarWave::authenticate('123.456', 'private-chat')
        );
    }

    public function testBroadcastDriverIsRegistered(): void
    {
        $this->assertInstanceOf(AmarWaveBroadcaster::class, Broadcast::connection('amarwave'));
    }

    public function testBroadcastSendsToEveryChannel(): void
    {
        $client = new class('test-key', 'test-secret') extends AmarWaveClient {
            public $sent = [];

            public function trigger(string $channel, string $event, $data = null): array
            {
                $this->sent[] = [$channel, $event, $data];
                return [];
            }
        };

        (new AmarWaveBroadcaster($client))->broadcast(['a', 'b'], 'message', ['text' => 'hi', 'socket' => null]);

        $this->assertSame([['a', 'message', ['text' => 'hi']], ['b', 'message', ['text' => 'hi']]], $client->sent);
    }

    public function testClientSignsPresenceData(): void
    {
        $auth = (new AmarWaveClient('test-key', 'test-secret'))->authenticatePresence('1.2', 'presence-room', ['user_id' => '7']);

        $this->assertSame('{"user_id":"7"}', $auth['channel_data']);
        $this->assertSame('test-key:' . hash_hmac('sha256', '1.2:presence-room:{"user_id":"7"}', 'test-secret'), $auth['auth']);
    }

    public function testAuthEndpointSignsAllowedChannelAndRefusesOthers(): void
    {
        $driver = Broadcast::connection('amarwave');
        $driver->channel('orders.{id}', function ($user, $id) {
            return $id === '1';
        });

        $this->assertSame(
            ['auth' => 'test-key:' . hash_hmac('sha256', '1.2:private-orders.1', 'test-secret')],
            $driver->auth($this->authRequest('private-orders.1', 7))
        );

        $this->expectException(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException::class);
        $driver->auth($this->authRequest('private-orders.2', 7));
    }

    public function testPresenceAuthIncludesMemberDetails(): void
    {
        $driver = Broadcast::connection('amarwave');
        $driver->channel('room', function ($user) {
            return ['name' => 'Rahim'];
        });

        $auth = $driver->auth($this->authRequest('presence-room', 7));

        $this->assertSame('{"user_id":"7","user_info":{"name":"Rahim"}}', $auth['channel_data']);
    }

    /**
     * @dataProvider signedInOnlyChannels
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('signedInOnlyChannels')]
    public function testAuthEndpointRefusesGuests(string $channel): void
    {
        $driver = Broadcast::connection('amarwave');
        $driver->channel('open', function ($user = null) {
            return true;
        });

        $this->expectException(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException::class);
        $driver->auth($this->authRequest($channel, null));
    }

    public static function signedInOnlyChannels(): array
    {
        return [['private-open'], ['presence-open'], ['private-encrypted-open']];
    }

    private function authRequest(string $channel, $userId)
    {
        $request = \Illuminate\Http\Request::create('/broadcasting/auth', 'POST', ['channel_name' => $channel, 'socket_id' => '1.2']);
        $request->setUserResolver(function () use ($userId) {
            return $userId === null ? null : new \Illuminate\Auth\GenericUser(['id' => $userId]);
        });

        return $request;
    }

    public function testBroadcastReportsFailure(): void
    {
        $client = new class('test-key', 'test-secret') extends AmarWaveClient {
            public function trigger(string $channel, string $event, $data = null): array
            {
                throw new AmarWaveException('server down', 500);
            }
        };

        $this->expectException(BroadcastException::class);
        (new AmarWaveBroadcaster($client))->broadcast(['a'], 'message');
    }
}
