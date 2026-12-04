<?php

namespace upskillpros\churchsync\services;

use Craft;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\StringHelper;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Exception\GuzzleException;
use upskillpros\churchsync\api\PlanningCenterException;
use upskillpros\churchsync\Plugin;
use upskillpros\churchsync\records\ConnectionRecord;
use yii\base\Component;

/**
 * The site's Planning Center connection: starting it, finishing it, keeping
 * the access token fresh, and ending it.
 *
 * Flow (see the church-sync-connect repo for the relay's side):
 *  1. start(): make a PKCE verifier and a state value, keep both in this
 *     admin's session, and send the browser to the relay's confirm page.
 *  2. Planning Center → relay → back to our callback with ?code&state.
 *  3. complete(): state must match the session, then the code and the
 *     verifier go to the relay, which adds the app secret and returns tokens.
 *
 * PKCE is what makes a stolen code useless: the verifier never leaves this
 * server, and Planning Center won't issue tokens for the code without it.
 */
class ConnectionService extends Component
{
    private const SESSION_KEY = 'churchsync.oauth';
    private const START_TTL = 15 * 60;
    // Renew when less than this is left, so a sync never starts with a token
    // that dies halfway through paging.
    private const REFRESH_MARGIN = 5 * 60;
    private const MUTEX = 'church-events-groups-token-refresh';

    public function isConnected(): bool
    {
        return $this->record() !== null;
    }

    /** @return array{organizationName: ?string, connectedAt: DateTimeImmutable, connectedBy: ?string}|null */
    public function status(): ?array
    {
        $r = $this->record();
        if (!$r) {
            return null;
        }
        $user = $r->connectedByUserId ? Craft::$app->getUsers()->getUserById($r->connectedByUserId) : null;
        return [
            'organizationName' => $r->organizationName,
            'connectedAt' => new DateTimeImmutable($r->dateCreated, new DateTimeZone('UTC')),
            'connectedBy' => $user?->getName(),
        ];
    }

    /**
     * @param string $callbackUrl This site's callback action, absolute.
     * @return string Where to send the admin's browser.
     */
    public function start(string $callbackUrl): string
    {
        $verifier = self::b64url(random_bytes(32)); // 43 chars, within PKCE's 43–128
        $state = StringHelper::randomString(32);

        Craft::$app->getSession()->set(self::SESSION_KEY, [
            'state' => $state,
            'verifier' => $verifier,
            'at' => time(),
        ]);

        $settings = Plugin::getInstance()->getSettings();
        return rtrim($settings->connectUrl, '/') . '/start?' . http_build_query([
            'return_to' => $callbackUrl,
            'state' => $state,
            'code_challenge' => self::b64url(hash('sha256', $verifier, true)),
        ]);
    }

    /**
     * @throws PlanningCenterException with a message for the admin
     */
    public function complete(string $code, string $state, ?int $userId): void
    {
        $session = Craft::$app->getSession();
        $pending = $session->get(self::SESSION_KEY);
        // One use only, whatever happens next.
        $session->remove(self::SESSION_KEY);

        if (
            !is_array($pending)
            || !hash_equals((string)($pending['state'] ?? ''), $state)
            || time() - (int)($pending['at'] ?? 0) > self::START_TTL
        ) {
            throw new PlanningCenterException('This connection attempt expired or didn’t start from this browser. Press Connect Planning Center again.');
        }

        $tokens = $this->callRelay('/token', ['code' => $code, 'code_verifier' => $pending['verifier']]);
        $this->save($tokens, $userId, true);
    }

    /**
     * A valid access token, renewed first if it's close to expiring.
     *
     * @throws PlanningCenterException
     */
    public function getAccessToken(bool $forceRefresh = false): string
    {
        $r = $this->record();
        if (!$r) {
            throw new PlanningCenterException('This site isn’t connected to Planning Center. Go to Utilities → Church Events & Groups Sync and press Connect Planning Center.');
        }

        if (!$forceRefresh && !$this->expiresSoon($r)) {
            return $this->decrypt($r->accessToken);
        }

        // The refresh token is likely single-use (Planning Center returns a new
        // one each time). Two syncs refreshing at once would have the second
        // use a spent token and knock the site offline, so refresh under a lock
        // and re-read: whoever waited gets the token the first one just saved.
        $mutex = Craft::$app->getMutex();
        if (!$mutex->acquire(self::MUTEX, 30)) {
            throw new PlanningCenterException('Couldn’t renew the Planning Center connection because another renewal is stuck. Try again in a minute.');
        }
        try {
            $r = $this->record();
            if (!$r) {
                throw new PlanningCenterException('This site isn’t connected to Planning Center.');
            }
            if (!$forceRefresh && !$this->expiresSoon($r)) {
                return $this->decrypt($r->accessToken);
            }
            $tokens = $this->callRelay('/refresh', ['refresh_token' => $this->decrypt($r->refreshToken)]);
            $this->save($tokens, null, false);
            return (string)$tokens['access_token'];
        } finally {
            $mutex->release(self::MUTEX);
        }
    }

    /**
     * Forgets the connection here and asks Planning Center to revoke it.
     * Local removal happens even if revoking fails, so "Disconnect" always
     * disconnects this site.
     */
    public function disconnect(): void
    {
        $r = $this->record();
        if (!$r) {
            return;
        }
        try {
            $this->callRelay('/revoke', ['token' => $this->decrypt($r->refreshToken)]);
        } catch (PlanningCenterException $e) {
            Craft::warning('Planning Center revoke failed during disconnect: ' . $e->getMessage(), 'church-events-groups');
        }
        $r->delete();
    }

    private function expiresSoon(ConnectionRecord $r): bool
    {
        $expires = new DateTimeImmutable($r->expiresAt, new DateTimeZone('UTC'));
        return $expires->getTimestamp() - time() < self::REFRESH_MARGIN;
    }

    private function save(array $tokens, ?int $userId, bool $isNew): void
    {
        if (!is_string($tokens['access_token'] ?? null) || !is_string($tokens['refresh_token'] ?? null)) {
            throw new PlanningCenterException('Planning Center didn’t send back a usable connection. Try connecting again.');
        }

        $r = $isNew ? null : $this->record();
        if ($r === null) {
            // A fresh connection replaces any old one; there's only ever one.
            ConnectionRecord::deleteAll();
            $r = new ConnectionRecord();
            $r->connectedByUserId = $userId;
            $r->organizationName = self::organizationName($tokens['id_token'] ?? null);
        }

        $r->accessToken = $this->encrypt($tokens['access_token']);
        $r->refreshToken = $this->encrypt($tokens['refresh_token']);
        $r->expiresAt = Db::prepareDateForDb(new DateTimeImmutable('@' . (time() + (int)($tokens['expires_in'] ?? 7200))));
        $r->scope = is_string($tokens['scope'] ?? null) ? $tokens['scope'] : $r->scope;
        $r->save(false);
    }

    /**
     * @throws PlanningCenterException
     */
    private function callRelay(string $path, array $body): array
    {
        $url = Plugin::getInstance()->getSettings()->getConnectServerUrl() . $path;
        try {
            $res = Craft::createGuzzleClient(['timeout' => 20])->request('POST', $url, [
                'json' => $body,
                'headers' => ['Accept' => 'application/json'],
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            throw new PlanningCenterException('Couldn’t reach the Planning Center connection service. Check the server’s internet connection and try again.', 0, $e);
        }

        $data = Json::decodeIfJson((string)$res->getBody());
        $data = is_array($data) ? $data : [];
        $status = $res->getStatusCode();

        if ($status >= 200 && $status < 300) {
            return $data;
        }
        if (($data['error'] ?? null) === 'invalid_grant') {
            throw new PlanningCenterException('The Planning Center connection has expired or was removed in Planning Center. Go to Utilities → Church Events & Groups Sync and press Connect Planning Center again.', 401);
        }
        if ($status === 503) {
            throw new PlanningCenterException('The Planning Center connection service isn’t available right now. Try again later.', 503);
        }
        throw new PlanningCenterException('Planning Center couldn’t complete the request. Try again in a few minutes.', $status);
    }

    private function record(): ?ConnectionRecord
    {
        return ConnectionRecord::find()->orderBy(['id' => SORT_DESC])->one();
    }

    /** Encrypted with the site's CRAFT_SECURITY_KEY, so a database dump alone doesn't hand out the tokens. */
    private function encrypt(string $plain): string
    {
        return base64_encode(Craft::$app->getSecurity()->encryptByKey($plain));
    }

    private function decrypt(string $stored): string
    {
        $plain = Craft::$app->getSecurity()->decryptByKey((string)base64_decode($stored, true));
        if (!is_string($plain) || $plain === '') {
            // Usually means the security key changed (e.g. a database copied to
            // another environment). The old tokens can't be read, so reconnect.
            throw new PlanningCenterException('The saved Planning Center connection can’t be read on this server, usually because the site’s security key changed. Press Connect Planning Center again.');
        }
        return $plain;
    }

    /** Display only. Not verified, and never used for access decisions. */
    private static function organizationName(mixed $idToken): ?string
    {
        if (!is_string($idToken) || substr_count($idToken, '.') !== 2) {
            return null;
        }
        $payload = Json::decodeIfJson((string)base64_decode(strtr(explode('.', $idToken)[1], '-_', '+/'), true));
        $name = is_array($payload) ? ($payload['organization_name'] ?? null) : null;
        return is_string($name) && $name !== '' ? mb_substr($name, 0, 255) : null;
    }

    private static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
