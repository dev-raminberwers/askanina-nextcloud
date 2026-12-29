<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Service;

use OCA\AskAnina\AppInfo\Application;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * One user's synchronisation: read the chosen calendars, send the whole current set, remember how it
 * went for the settings page. A calendar that cannot be read sends nothing at all: a full replace
 * without it would wipe what AskAnina has of it.
 */
class Sync {
    /** The server's own limit (NextcloudAppointments::MAX_PER_SYNC). */
    private const MAX = 500;

    public function __construct(
        private IConfig $config,
        private ITimeFactory $clock,
        private CalendarAppointments $appointments,
        private AskAninaClient $client,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * No notice is made from the sent appointments yet, so nothing is sent for anyone (owner 2026-12-28).
     * The tests switch it on with the app value `notices`.
     */
    public function available(): bool {
        return $this->config->getAppValue(Application::APP_ID, 'notices', '') === '1';
    }

    /** Sending is off until the user switches it on (Settings › Personal). */
    public function enabled(string $userId): bool {
        return $this->available() && $this->config->getUserValue($userId, Application::APP_ID, 'send', '') === '1';
    }

    /** Clears what AskAnina keeps. False: not reached; the server then drops it itself within 25 hours. */
    public function wipe(string $userId): bool {
        return !$this->client->linked($userId) || $this->client->sync($userId, []) !== null;
    }

    public function run(string $userId): void {
        if (!$this->enabled($userId) || !$this->client->linked($userId)) {
            return;
        }
        $chosen = json_decode($this->config->getUserValue($userId, Application::APP_ID, 'calendars', '[]'), true);
        $chosen = is_array($chosen) ? array_values(array_filter($chosen, 'is_string')) : [];
        $now = $this->clock->getTime() * 1000;
        ['appointments' => $list, 'skipped' => $skipped, 'failed' => $failed] = $this->appointments->forUser($userId, $chosen, $now);
        $status = ['failed' => $failed, 'skipped' => $skipped, 'lastSync' => $this->status($userId)['lastSync']];
        if ($failed === []) {
            usort($list, static fn (array $a, array $b): int => $a['startsAt'] <=> $b['startsAt']);
            $refused = $this->client->sync($userId, array_slice($list, 0, self::MAX));
            if ($refused !== null) {
                $status['skipped'] += $refused + max(0, count($list) - self::MAX);
                $status['lastSync'] = $now;
            }
        }
        if ($status['skipped'] > 0) {
            $this->logger->warning('AskAnina skipped ' . $status['skipped'] . ' appointment(s)', ['app' => Application::APP_ID]);
        }
        $this->config->setUserValue($userId, Application::APP_ID, 'status', json_encode($status));
    }

    /** @return array{failed: list<string>, skipped: int, lastSync: int|null} */
    public function status(string $userId): array {
        $stored = json_decode($this->config->getUserValue($userId, Application::APP_ID, 'status', ''), true);
        $stored = is_array($stored) ? $stored : [];

        return [
            'failed' => is_array($stored['failed'] ?? null) ? array_values(array_filter($stored['failed'], 'is_string')) : [],
            'skipped' => is_int($stored['skipped'] ?? null) ? $stored['skipped'] : 0,
            'lastSync' => is_int($stored['lastSync'] ?? null) ? $stored['lastSync'] : null,
        ];
    }
}
