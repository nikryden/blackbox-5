<?php
declare(strict_types=1);

namespace BlackBox\Server\Api;

use BlackBox\Server\Db;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Security\RequestSigner;
use BlackBox\Server\Security\Validate;
use BlackBox\Server\Settings;
use function BlackBox\Server\now;

/** Checks the signature, timestamp, nonce and approval status of an API request. */
final class ApiAuth
{
    public function __construct(private readonly Db $db, private readonly Settings $settings)
    {
    }

    /** Does the admin approve each computer (the old way), or is a signed-in user enough? */
    public function approvalRequired(): bool
    {
        return $this->settings->bool(Settings::REQUIRE_APP_APPROVAL);
    }

    /**
     * Returns the calling app. Pending apps are accepted where $allowPending is true (status checks), and
     * always when the admin does not require approving computers. Rejected and revoked apps never are.
     * @return array<string, mixed>
     */
    public function authenticate(Request $request, bool $allowPending = false): array
    {
        $appId = Validate::guid($request->header('X-BB-App'));
        if ($appId === null) {
            throw new HttpError(401, 'Unauthorized', 'Missing or invalid X-BB-App header.');
        }
        $app = $this->db->one('SELECT * FROM apps WHERE id = ?', [$appId]);
        if ($app === null || $app['public_key'] === '') {
            throw new HttpError(401, 'Unauthorized', 'Unknown app. Register it first.');
        }

        $this->checkSignature($request, $appId, (string)$app['public_key']);

        $pendingOk = $allowPending || !$this->approvalRequired();
        if ($app['status'] !== 'approved' && !($pendingOk && $app['status'] === 'pending')) {
            throw new HttpError(403, 'Forbidden', match ($app['status']) {
                'pending' => 'This app is waiting for approval by the administrator.',
                'rejected' => 'This app was not approved.',
                default => 'Access for this app has been revoked.',
            }, ['appStatus' => (string)$app['status']]);
        }

        if ($app['last_seen_at'] === null || strtotime((string)$app['last_seen_at'] . ' UTC') < time() - 60) {
            $this->db->run('UPDATE apps SET last_seen_at = ? WHERE id = ?', [now(), $appId]);
        }
        return $app;
    }

    /** Verifies the request headers against a public key and records the nonce (replay protection). */
    public function checkSignature(Request $request, string $appId, string $publicKeyPem): void
    {
        $timestamp = $request->header('X-BB-Timestamp');
        $nonce = $request->header('X-BB-Nonce');
        $signature = $request->header('X-BB-Signature');
        if (!preg_match('/^\d{9,12}$/', $timestamp) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $nonce) || $signature === '') {
            throw new HttpError(401, 'Unauthorized', 'Missing or invalid signature headers.');
        }
        if (abs(time() - (int)$timestamp) > RequestSigner::MAX_SKEW_SECONDS) {
            throw new HttpError(401, 'Unauthorized', 'Request timestamp is too far from the server time. Check the computer clock.', ['serverTime' => (string)time()]);
        }
        $canonical = RequestSigner::canonical($request->method, $request->uri, $timestamp, $nonce, $request->body());
        if (!RequestSigner::verify($publicKeyPem, $canonical, $signature)) {
            throw new HttpError(401, 'Unauthorized', 'Invalid request signature.');
        }

        // A nonce may be used once. Old nonces are removed once they are outside the time window.
        try {
            $this->db->run('INSERT INTO nonces (app_id, nonce, created_at) VALUES (?, ?, UTC_TIMESTAMP())', [$appId, $nonce]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new HttpError(401, 'Unauthorized', 'This request was already used (replay).');
            }
            throw $e;
        }
        if (random_int(1, 50) === 1) {
            $this->db->run('DELETE FROM nonces WHERE created_at < UTC_TIMESTAMP() - INTERVAL 15 MINUTE');
        }
    }
}
