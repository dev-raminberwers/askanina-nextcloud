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
 * This Nextcloud's own random secret (owner's plan 2026-12-21, "AskAnina as a native Nextcloud app",
 * point 1): made once, kept only in this app's own config, never sent anywhere. Identity (who this
 * Nextcloud user is) is an HMAC keyed with it (Identity::identityHmac), so AskAnina's server never
 * sees more than a digest it cannot reverse, even knowing this server's address and a common user
 * name.
 */
class InstallSecret {
    private const SECRET_KEY = 'install_secret';

    public function __construct(private IAppConfig $config) {
    }

    /** 32 random bytes as 64 lowercase hex characters, made once per installation. */
    public function get(): string {
        $value = $this->config->getValueString(Application::APP_ID, self::SECRET_KEY, '');
        if (preg_match('/^[0-9a-f]{64}$/', $value) === 1) {
            return $value;
        }
        $value = bin2hex(random_bytes(32));
        $this->config->setValueString(Application::APP_ID, self::SECRET_KEY, $value, sensitive: true);

        return $value;
    }

}
