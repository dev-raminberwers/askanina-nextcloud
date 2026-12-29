<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\BackgroundJob;

use OCA\AskAnina\AppInfo\Application;
use OCA\AskAnina\Service\Sync;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * Every 15 minutes, for every user who switched sending on: one Sync::run. Time sensitive, or Nextcloud
 * would hold it back until its nightly maintenance window.
 */
class SyncAppointments extends TimedJob {
    public function __construct(ITimeFactory $time, private IConfig $config, private Sync $sync, private LoggerInterface $logger) {
        parent::__construct($time);
        $this->setInterval(15 * 60);
        $this->setTimeSensitivity(self::TIME_SENSITIVE);
    }

    protected function run($argument): void {
        foreach ($this->config->getUsersForUserValue(Application::APP_ID, 'send', '1') as $userId) {
            try {
                $this->sync->run($userId);
            } catch (\Throwable $error) {
                // One user's trouble never stops the others'. Only the type: the message could quote content.
                $this->logger->warning('AskAnina synchronisation failed: ' . $error::class, ['app' => Application::APP_ID]);
            }
        }
    }
}
