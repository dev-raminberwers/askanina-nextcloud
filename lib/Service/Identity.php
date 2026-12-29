<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Service;

use OCP\IURLGenerator;

/**
 * Who a Nextcloud user is to AskAnina, and which appointment is which, without either ever leaving
 * this Nextcloud as anything but a digest (owner's plan 2026-12-21, points 1 and 3). Both are an HMAC
 * keyed with this installation's own secret (InstallSecret): AskAnina's server sees only 64 hex
 * characters it cannot reverse, even knowing this server's address and a common user name.
 */
class Identity {
    public function __construct(private InstallSecret $secret, private IURLGenerator $urls) {
    }

    /** This Nextcloud, for a user, as AskAnina's server will ever see them: 64 lowercase hex characters. */
    public function identityHmac(string $userId): string {
        return hash_hmac('sha256', $this->serverUrl() . '|' . $userId, $this->secret->get());
    }

    /**
     * One appointment, stable across syncs so AskAnina can tell a change from a new one: the user, the
     * calendar and event it came from, and (for one occurrence of a recurring event) which occurrence.
     */
    public function appointmentHmac(string $userId, string $calendarKey, string $eventUid, ?string $recurrenceId): string {
        return hash_hmac('sha256', $userId . '|' . $calendarKey . '|' . $eventUid . '|' . ($recurrenceId ?? ''), $this->secret->get());
    }

    private function serverUrl(): string {
        return rtrim($this->urls->getAbsoluteURL('/'), '/');
    }
}
