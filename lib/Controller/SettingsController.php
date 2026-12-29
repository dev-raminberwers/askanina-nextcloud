<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Controller;

use OCA\AskAnina\AppInfo\Application;
use OCA\AskAnina\Service\AskAninaClient;
use OCA\AskAnina\Service\Sync;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Saves this user's own choices (Settings\CalendarChoice): whether to send at all, and from which
 * calendars. Both take effect at once: on sends now, off clears now.
 */
class SettingsController extends Controller {
    public function __construct(string $appName, IRequest $request, private IUserSession $session, private IConfig $config, private Sync $sync, private AskAninaClient $client) {
        parent::__construct($appName, $request);
    }

    /**
     * The one-time code of the AskAnina account signed in inside the frame (js/askanina-shell.js):
     * links it to this Nextcloud user. Nextcloud's own request token is checked (no NoCSRFRequired).
     */
    #[NoAdminRequired]
    public function link(): JSONResponse {
        $userId = $this->session->getUser()?->getUID();
        if ($userId === null) {
            return new JSONResponse(['ok' => false], 401);
        }
        $code = $this->request->getParam('code');
        if (!is_string($code) || preg_match('/^[0-9a-f]{48}$/', $code) !== 1 || !$this->client->link($userId, $code)) {
            return new JSONResponse(['ok' => false], 400);
        }
        $this->sync->run($userId);

        return new JSONResponse(['ok' => true]);
    }

    /** A code to start without a registration form, asked for by the frame (Nextcloud's request token checked). */
    #[NoAdminRequired]
    public function start(): JSONResponse {
        $userId = $this->session->getUser()?->getUID();
        if ($userId === null) {
            return new JSONResponse(['code' => null, 'reason' => 'unavailable'], 401);
        }

        return new JSONResponse($this->client->startCode($userId));
    }

    #[NoAdminRequired]
    public function save(): JSONResponse {
        $userId = $this->session->getUser()?->getUID();
        if ($userId === null) {
            return new JSONResponse(['ok' => false], 401);
        }
        $given = $this->request->getParam('calendars');
        $calendars = is_array($given) ? array_values(array_filter($given, 'is_string')) : [];
        $send = $this->sync->available() && $this->request->getParam('send') === true;
        $wasOn = $this->sync->enabled($userId);
        $this->config->setUserValue($userId, Application::APP_ID, 'calendars', json_encode($calendars));
        $this->config->setUserValue($userId, Application::APP_ID, 'send', $send ? '1' : '0');
        if ($send) {
            $this->sync->run($userId);

            return new JSONResponse(['ok' => true]);
        }

        return new JSONResponse(['ok' => true, 'cleared' => !$wasOn || $this->sync->wipe($userId)]);
    }
}
