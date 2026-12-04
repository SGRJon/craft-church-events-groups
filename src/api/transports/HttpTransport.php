<?php

namespace upskillpros\churchsync\api\transports;

use Craft;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\api\TransportInterface;
use upskillpros\churchsync\services\ConnectionService;

/**
 * Talks to the real Planning Center API with the site's OAuth connection.
 */
class HttpTransport implements TransportInterface
{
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
        private readonly ConnectionService $connection,
        string $baseUrl = 'https://api.planningcenteronline.com',
        ?Client $http = null,
        ?callable $sleep = null,
    ) {
        $this->http = $http ?? Craft::createGuzzleClient([
            'base_uri' => rtrim($baseUrl, '/'),
            'timeout' => 30,
        ]);
        $this->sleep = $sleep ?? static fn(int $s) => sleep($s);
    }

    public function get(string $app, string $path, array $query, string $apiVersion): array
    {
        $token = $this->connection->getAccessToken();
        $refreshedAfter401 = false;
        $url = sprintf('/%s/v2/%s', $app, ltrim($path, '/'));

        for ($attempt = 0; ; $attempt++) {
            try {
                $response = $this->http->request('GET', $url, [
                    'headers' => [
                        'Authorization' => 'Bearer ' . $token,
                        'User-Agent' => self::USER_AGENT,
                        'Accept' => 'application/json',
                        'X-PCO-API-Version' => $apiVersion,
                    ],
                    'query' => $query,
                    // Status codes are handled below so each gets a message a
                    // church admin can act on, rather than Guzzle's raw dump.
                    'http_errors' => false,
                ]);
            } catch (GuzzleException $e) {
                throw new PlanningCenterException("Couldn't reach Planning Center. Check the server's internet connection and try again.", 0, $e);
            }

            $status = $response->getStatusCode();

            // A token can be revoked or rotated between our expiry check and
            // this request. Renew once and retry before telling anyone.
            if ($status === 401 && !$refreshedAfter401) {
                $refreshedAfter401 = true;
                $token = $this->connection->getAccessToken(true);
                continue;
            }

            if ($status === 429 && $attempt < self::MAX_RETRIES) {
                $wait = (int)($response->getHeaderLine('Retry-After') ?: 1);
                ($this->sleep)(max(1, min($wait, 60)));
                continue;
            }

            break;
        }

        return match (true) {
            $status >= 200 && $status < 300 => $this->decode((string)$response->getBody()),
            $status === 401 => throw new PlanningCenterException('Planning Center no longer accepts this site’s connection. Go to Utilities → Church Events & Groups Sync and press Connect Planning Center again.', 401),
            $status === 403 => throw new PlanningCenterException("Planning Center denied access to {$app}. Reconnect using a Planning Center login that has access to " . ucfirst($app) . '.', 403),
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
