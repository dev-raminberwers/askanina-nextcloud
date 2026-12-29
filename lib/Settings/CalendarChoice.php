<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Settings;

use OCA\AskAnina\AppInfo\Application;
use OCA\AskAnina\Service\AskAninaClient;
use OCA\AskAnina\Service\CalendarAppointments;
use OCA\AskAnina\Service\Sync;
use OCP\IDateTimeFormatter;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use OCP\IUserSession;
use OCP\Settings\ISettings;
use OCP\Util;

/**
 * "AskAnina: which calendars" in Settings › Personal: the switch for sending (off by default), the
 * calendars it may read (default every own calendar except birthdays) and how the last
 * synchronisation went.
 */
class CalendarChoice implements ISettings {
    private const PREF_CALENDARS = 'calendars';

    public function __construct(
        private IUserSession $session,
        private IInitialState $state,
        private CalendarAppointments $appointments,
        private IConfig $config,
        private Sync $sync,
        private IDateTimeFormatter $formatter,
        private AskAninaClient $client,
    ) {
    }

    public function getForm(): TemplateResponse {
        $userId = $this->session->getUser()?->getUID();
        $calendars = $userId !== null ? $this->appointments->calendars($userId) : [];
        $stored = $userId !== null ? $this->config->getUserValue($userId, Application::APP_ID, self::PREF_CALENDARS, '') : '';
        $decoded = $stored !== '' ? json_decode($stored, true) : null;
        $chosen = is_array($decoded) ? $decoded : ($userId !== null ? $this->appointments->defaultChoice($userId) : []);
        $status = $userId !== null ? $this->sync->status($userId) : ['failed' => [], 'skipped' => 0, 'lastSync' => null];
        $this->state->provideInitialState('calendars', ['calendars' => $calendars, 'chosen' => $chosen, 'send' => $userId !== null && $this->sync->enabled($userId)]);
        // The store build names it with its content hash (appinfo/build.json), as the other scripts.
        $build = json_decode((string) @file_get_contents(__DIR__ . '/../../appinfo/build.json'), true);
        Util::addScript(Application::APP_ID, is_array($build) && is_string($build['calendars'] ?? null) ? $build['calendars'] : 'askanina-calendars');

        return new TemplateResponse(Application::APP_ID, 'settings/calendars', [
            'linked' => $userId !== null && $this->client->linked($userId),
            'notices' => $this->sync->available(),
            'skipped' => $status['skipped'],
            'failed' => $status['failed'],
            'lastSync' => $status['lastSync'] === null ? null : $this->formatter->formatDateTime(intdiv($status['lastSync'], 1000)),
        ], TemplateResponse::RENDER_AS_BLANK);
    }

    public function getSection(): string {
        return 'additional';
    }

    public function getPriority(): int {
        return 50;
    }
}
