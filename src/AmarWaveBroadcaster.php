<?php

declare(strict_types=1);

namespace AmarWave\Laravel;

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Laravel Broadcasting driver for AmarWave.
 *
 * Enables `broadcast(new YourEvent)` to push events to AmarWave channels.
 *
 * Setup — add to config/broadcasting.php:
 *   'connections' => [
 *       'amarwave' => ['driver' => 'amarwave'],
 *   ],
 *
 * Then set BROADCAST_CONNECTION=amarwave in .env.
 *
 * Channel authorization is handled via routes/channels.php (same as Pusher).
 */
class AmarWaveBroadcaster extends Broadcaster
{
    /** @var AmarWaveClient */
    private $client;

    public function __construct(AmarWaveClient $client)
    {
        $this->client = $client;
    }

    // -------------------------------------------------------------------------
    // Broadcaster contract
    // -------------------------------------------------------------------------

    /**
     * Authenticate an incoming channel subscription request.
     *
     * @return mixed
     *
     * @throws AccessDeniedHttpException
     */
    public function auth($request)
    {
        $channelName = (string) $request->input('channel_name', '');
        $normalised  = $this->normaliseChannelName($channelName);

        // Private and presence channels are for signed-in users only.
        if ($normalised !== $channelName && ! $this->channelUser($request, $normalised)) {
            throw new AccessDeniedHttpException();
        }

        // Runs the rule in routes/channels.php, then validAuthenticationResponse().
        return $this->verifyUserCanAccessChannel($request, $normalised);
    }

    /**
     * Sign the channel once the rule in routes/channels.php has allowed it.
     *
     * @param  mixed $result  What the rule returned: true, or the member's details.
     * @return array
     */
    public function validAuthenticationResponse($request, $result)
    {
        $channelName = (string) $request->input('channel_name', '');
        $socketId    = (string) $request->input('socket_id', '');

        if (strpos($channelName, 'presence-') === 0) {
            $user = $this->channelUser($request, $this->normaliseChannelName($channelName));

            return $this->client->authenticatePresence($socketId, $channelName, [
                'user_id'   => $user ? (string) $user->getAuthIdentifier() : '',
                'user_info' => is_array($result) ? $result : [],
            ]);
        }

        return ['auth' => $this->client->authenticate($socketId, $channelName)];
    }

    /**
     * Broadcast the given event on all specified channels.
     *
     * @param  string[] $channels
     * @param  string   $event
     * @param  array    $payload
     *
     * @throws BroadcastException
     */
    public function broadcast(array $channels, $event, array $payload = []): void
    {
        unset($payload['socket']); // strip framework-internal socket_id key

        foreach ($channels as $channel) {
            $name = (string) $channel;

            try {
                $this->client->trigger($name, $event, $payload);
            } catch (AmarWaveException $e) {
                throw new BroadcastException(
                    "AmarWave broadcast failed on channel '{$name}': {$e->getMessage()}"
                );
            }
        }
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * The signed-in user, using the channel's own guards where Laravel has them.
     *
     * @return mixed
     */
    private function channelUser($request, string $channel)
    {
        return method_exists($this, 'retrieveUser')
            ? $this->retrieveUser($request, $channel)
            : $request->user();
    }

    private function normaliseChannelName(string $channel): string
    {
        foreach (['private-encrypted-', 'private-', 'presence-'] as $prefix) {
            if (strpos($channel, $prefix) === 0) {
                return substr($channel, strlen($prefix));
            }
        }
        return $channel;
    }
}
