<?php

namespace upskillpros\churchsync\api\transports;

use Craft;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\api\TransportInterface;

/**
 * Talks to the real Planning Center API with a Personal Access Token.
 */
class HttpTransport implements TransportInterface
{
    private const BASE_URL = 'https://api.planningcenteronline.com';

    // Planning Center rejects requests without a User-Agent it can contact.
    private const USER_AGENT = 'Church Events & Groups Sync for Craft CMS (https://upskillpros.com)';

    // Planning Center's own sample client caps 429 retries at 5. Past that the
    // church is sharing its rate limit with something busy, and waiting longer
    // inside one queue job just ties up the queue.
    private const MAX_RETRIES = 5;

    private Client $http;

    /** @var callable(int): void Sleeps for N seconds. Swappable so tests don't actually wait. */
    private $sleep;

    public function __construct(
        private readonly string $appId,
        private readonly string $secret,
        ?Client $http = null,
        ?callable $sleep = null,
    ) {
        $this->http = $http ?? Craft::createGuzzleClient([
            'base_uri' => self::BASE_URL,
            'timeout' => 30,
        ]);
        $this->sleep = $sleep ?? static fn(int $s) => sleep($s);
    }

    public function get(string $app, string $path, array $query, string $apiVersion): array
    {
        if ($this->appId === '' || $this->secret === '') {
            throw new PlanningCenterException('Planning Center credentials are missing. Add them in Settings → Plugins → Church Events & Groups Sync.');
        }

        $url = sprintf('/%s/v2/%s', $app, ltrim($path, '/'));

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->http->request('GET', $url, [
                    'auth' => [$this->appId, $this->secret],
                    'query' => $query,
                    'headers' => [
                        'User-Agent' => self::USER_AGENT,
                        'Accept' => 'application/json',
                        'X-PCO-API-Version' => $apiVersion,
                    ],
                    // Status codes are handled below so each gets a message a
                    // church admin can act on, rather than Guzzle's raw dump.
                    'http_errors' => false,
                ]);
            } catch (GuzzleException $e) {
                throw new PlanningCenterException("Couldn't reach Planning Center. Check the server's internet connection and try again.", 0, $e);
            }

            $status = $response->getStatusCode();

            if ($status === 429 && $attempt < self::MAX_RETRIES) {
                $wait = (int)($response->getHeaderLine('Retry-After') ?: 1);
                ($this->sleep)(max(1, min($wait, 60)));
                continue;
            }

            break;
        }

        return match (true) {
            $status >= 200 && $status < 300 => $this->decode((string)$response->getBody()),
            $status === 401 => throw new PlanningCenterException("Planning Center didn't accept the Application ID and Secret. Check that both are copied correctly and that the token hasn't been revoked.", 401),
            $status === 403 => throw new PlanningCenterException("Planning Center denied access to {$app}. Make sure the person who created the token has access to Planning Center " . ucfirst($app) . '.', 403),
            $status === 429 => throw new PlanningCenterException('Planning Center is rate limiting requests right now. The next scheduled sync will try again.', 429),
            default => throw new PlanningCenterException("Planning Center returned an error ({$status}). Try again in a few minutes.", $status),
        };
    }

    private function decode(string $body): array
    {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            throw new PlanningCenterException('Planning Center sent a response the plugin could not read. Try again in a few minutes.');
        }
        return $json;
    }
}
