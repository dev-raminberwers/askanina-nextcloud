<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Repair;

use OCA\AskAnina\AppInfo\Application;
use OCA\AskAnina\Service\Sync;
use OCP\IConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Nextcloud runs this when the app is disabled or removed: clear what AskAnina keeps for everyone who
 * had sending on. The choice itself stays, so enabling the app again (or an update that disabled it
 * for a moment) carries on as the user left it.
 */
class ClearServerData implements IRepairStep {
    public function __construct(private IConfig $config, private Sync $sync) {
    }

    public function getName(): string {
        return 'Clear the appointments AskAnina keeps';
    }

    public function run(IOutput $output): void {
        foreach ($this->config->getUsersForUserValue(Application::APP_ID, 'send', '1') as $userId) {
            if (!$this->sync->wipe($userId)) {
                $output->warning('AskAnina could not be reached; appointments it received earlier are deleted within 25 hours.');
            }
        }
    }
}
