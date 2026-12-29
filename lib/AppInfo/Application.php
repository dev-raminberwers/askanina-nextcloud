<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\AppInfo;

use OCA\AskAnina\Dashboard\TodayWidget;
use OCA\AskAnina\Listener\DashboardFrameListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;

/**
 * AskAnina in Nextcloud: a frame around the AskAnina web app (README.md), plus the open layer's own
 * calendar reading (owner's plan 2026-12-21, "AskAnina as a native Nextcloud app"). The personal
 * settings page (Settings\CalendarChoice) is registered in appinfo/info.xml, not here: Nextcloud has
 * no IRegistrationContext method for it.
 */
class Application extends App implements IBootstrap {
    public const APP_ID = 'askanina';

    public function __construct(array $urlParams = []) {
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void {
        // "AskAnina Today" on the Dashboard: a small frame of the web app's Today, which the Dashboard
        // may show only with that one origin allowed there.
        $context->registerDashboardWidget(TodayWidget::class);
        $context->registerEventListener(AddContentSecurityPolicyEvent::class, DashboardFrameListener::class);
    }

    public function boot(IBootContext $context): void {
    }
}
