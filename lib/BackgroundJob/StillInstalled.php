<?php
/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\BackgroundJob;

use OCA\AskAnina\Service\AppUrl;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;

/**
 * Once a day, while this app is installed: tells the AskAnina service "still installed here" (owner 2026-12-02), so a
 * Nextcloud that removed AskAnina no longer counts as a user of it. Sends only a one-way hash of this Nextcloud's
 * instance id (the same key the frame passes once, AppUrl::installKey): no user, no name, no address.
 */
class StillInstalled extends TimedJob {
    public function __construct(ITimeFactory $time, private AppUrl $appUrl, private IClientService $clients, private LoggerInterface $logger) {
        parent::__construct($time);
        $this->setInterval(24 * 3600);
        $this->setTimeSensitivity(self::TIME_INSENSITIVE);
    }

    protected function run($argument): void {
        $url = $this->appUrl->aliveUrl();
        $key = $this->appUrl->installKey();
        if ($url === null || $key === null) {
            return;
        }
        try {
            $this->clients->newClient()->post($url, [
                'headers' => ['Content-Type' => 'application/json'],
                'body' => json_encode(['instance' => $key]),
                'timeout' => 10,
            ]);
        } catch (\Throwable $error) {
            // Silent: tomorrow it tries again; three days without it the service counts this Nextcloud as removed.
            $this->logger->info('AskAnina still-installed ping failed: ' . $error->getMessage(), ['app' => 'askanina']);
        }
    }
}
