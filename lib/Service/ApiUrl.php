<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Service;

use OCA\AskAnina\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Where the AskAnina API server is (not the web app's frame address, AppUrl): the base this
 * installation's own calendar sync talks to, e.g. https://api.askanina.com/v3. From the build
 * (appinfo/shell.json `apiBase`, written from .env VITE_API_BASE_URL), or an admin override
 * (`occ config:app:set askanina api_url --value=<https address>`) for testing.
 */
class ApiUrl {
    public const CONFIG_KEY = 'api_url';

    public function __construct(private IAppConfig $config) {
    }

    public function base(): ?string {
        $configured = AppUrl::clean($this->config->getValueString(Application::APP_ID, self::CONFIG_KEY, ''));
        if ($configured !== null) {
            return rtrim($configured, '/');
        }
        $build = json_decode((string) @file_get_contents(__DIR__ . '/../../appinfo/shell.json'), true);
        $fromBuild = is_array($build) && is_string($build['apiBase'] ?? null) ? AppUrl::clean($build['apiBase']) : null;
        return $fromBuild === null ? null : rtrim($fromBuild, '/');
    }
}
