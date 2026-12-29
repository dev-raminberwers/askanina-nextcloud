<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Service;

use OCA\AskAnina\AppInfo\Application;
use OCP\Http\Client\IClientService;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * This installation's own calls to the AskAnina API server: linking a Nextcloud user to the AskAnina
 * account signed in inside the frame, and the appointment sync. Never the user's Nextcloud password or
 * session. What comes back from linking is a key that can only send appointments, never an AskAnina
 * session; it is kept per Nextcloud user in this app's own preferences.
 */
class AskAninaClient {
    private const PREF_KEY = 'sync_key';

    public function __construct(
        private ApiUrl $apiUrl,
        private Identity $identity,
        private IClientService $clients,
        private IConfig $config,
        private LoggerInterface $logger,
    ) {
    }

    /** Whether this user is linked, so whether appointments can be sent (or are there to clear). */
    public function linked(string $userId): bool {
        return $this->key($userId) !== '';
    }

    /**
     * A one-time code with which the frame starts AskAnina for this user without a registration form.
     * The session it becomes belongs to the frame alone; Nextcloud never holds one.
     *
     * @return array{code: ?string, reason: ?string} reason `alreadyLinked`: sign in instead.
     */
    public function startCode(string $userId): array {
        $base = $this->apiUrl->base();
        if ($base === null) {
            return ['code' => null, 'reason' => 'unavailable'];
        }
        $headers = ['Content-Type' => 'application/json'];
        if ($this->key($userId) !== '') {
            $headers['X-Nextcloud-Key'] = $this->key($userId);
        }
        try {
            $response = $this->clients->newClient()->post($base . '/auth/nextcloud/start-code', [
                'headers' => $headers,
                'body' => json_encode(['identityHmac' => $this->identity->identityHmac($userId)]),
                'timeout' => 15,
            ]);
            $body = json_decode((string) $response->getBody(), true);
            $code = is_array($body) && is_string($body['code'] ?? null) && $body['code'] !== '' ? $body['code'] : null;

            return ['code' => $code, 'reason' => $code === null ? 'unavailable' : null];
        } catch (\Throwable $error) {
            $this->logger->info('AskAnina start failed: ' . $error->getMessage(), ['app' => Application::APP_ID]);

            return ['code' => null, 'reason' => self::status($error) === 409 ? 'alreadyLinked' : 'unavailable'];
        }
    }

    /** Trades the signed-in frame's one-time code for this user's key. */
    public function link(string $userId, string $code): bool {
        $base = $this->apiUrl->base();
        if ($base === null) {
            return false;
        }
        try {
            $response = $this->clients->newClient()->post($base . '/auth/nextcloud/link', [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => json_encode(['identityHmac' => $this->identity->identityHmac($userId), 'code' => $code]),
                'timeout' => 15,
            ]);
            $body = json_decode((string) $response->getBody(), true);
            if (!is_array($body) || !is_string($body['syncKey'] ?? null) || $body['syncKey'] === '') {
                return false;
            }
            $this->config->setUserValue($userId, Application::APP_ID, self::PREF_KEY, $body['syncKey']);

            return true;
        } catch (\Throwable $error) {
            $this->logger->info('AskAnina account link failed: ' . $error->getMessage(), ['app' => Application::APP_ID]);

            return false;
        }
    }

    /**
     * Replaces this user's whole appointment cache on AskAnina's server with exactly what is given
     * (full replace, not a diff: an empty list clears it, see docs/API_CONTRACT.md).
     *
     * @param list<array{hash: string, startsAt: int, endsAt: int, location: string}> $appointments
     * @return int|null how many entries the server left out as not valid; null: not linked, or the sync failed.
     */
    public function sync(string $userId, array $appointments): ?int {
        $base = $this->apiUrl->base();
        $key = $this->key($userId);
        if ($base === null || $key === '') {
            return null;
        }
        try {
            $response = $this->clients->newClient()->post($base . '/nextcloud/appointments/sync', [
                'headers' => ['Content-Type' => 'application/json', 'X-Nextcloud-Key' => $key],
                'body' => json_encode(['appointments' => $appointments]),
                'timeout' => 20,
            ]);
            $body = json_decode((string) $response->getBody(), true);

            return is_array($body) && is_int($body['skipped'] ?? null) ? $body['skipped'] : 0;
        } catch (\Throwable $error) {
            // The account took the link away (or was deleted): the key is worth nothing any more.
            if (self::isUnauthorized($error)) {
                $this->config->deleteUserValue($userId, Application::APP_ID, self::PREF_KEY);
            }
            $this->logger->info('AskAnina appointment sync failed: ' . $error->getMessage(), ['app' => Application::APP_ID]);

            return null;
        }
    }

    private function key(string $userId): string {
        return $this->config->getUserValue($userId, Application::APP_ID, self::PREF_KEY, '');
    }

    private static function isUnauthorized(\Throwable $error): bool {
        return self::status($error) === 401;
    }

    private static function status(\Throwable $error): ?int {
        return method_exists($error, 'getResponse') && $error->getResponse() !== null ? $error->getResponse()->getStatusCode() : null;
    }
}
