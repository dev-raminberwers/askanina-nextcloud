<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\AskAnina\Service;

use OCP\Calendar\ICalendar;
use OCP\Calendar\IManager;
use Psr\Log\LoggerInterface;

/**
 * Reads a Nextcloud user's own chosen calendars and reduces them to AskAnina's exact minimum (owner's
 * plan 2026-12-21, point 2 and 3): per appointment with a location, only a stable hashed id, its
 * start and end, and the location itself. Never a title, attendee or note: they are never put into
 * the array this returns.
 *
 * The shape of ICalendar::search()'s answer (tests/fixtures/search-rows.php, captured from a real
 * Nextcloud): one row per calendar object, its `objects` a LIST of components (a repeating event has
 * one per occurrence in the asked range), each property `[value, parameters]`, dates as
 * DateTimeImmutable.
 */
class CalendarAppointments {
    public const WINDOW_MS = 14 * 24 * 3_600_000;

    /** A calendar's name that says it holds birthdays (the app's own data-flows heuristic, not reused code). */
    private const BIRTHDAY_CALENDAR = '/birthday|verjaardag|geburtstag|anniversaire|cumplea|compleann|anivers/i';

    public function __construct(private IManager $manager, private Identity $identity, private LoggerInterface $logger) {
    }

    /** @return array<string, string> calendar key => display name, for the settings page's checkbox list. */
    public function calendars(string $userId): array {
        $out = [];
        foreach ($this->manager->getCalendarsForPrincipal('principals/users/' . $userId) as $calendar) {
            $out[$calendar->getKey()] = (string) ($calendar->getDisplayName() ?? $calendar->getKey());
        }

        return $out;
    }

    /**
     * The folder names (URI) of the calendars with these keys: what the window in Nextcloud may read
     * (the checkboxes of the settings page count for it too, owner 2026-12-28).
     *
     * @param list<string> $keys
     * @return list<string>
     */
    public function uris(string $userId, array $keys): array {
        $chosen = array_flip($keys);
        $out = [];
        foreach ($this->manager->getCalendarsForPrincipal('principals/users/' . $userId) as $calendar) {
            if (isset($chosen[$calendar->getKey()])) {
                $out[] = $calendar->getUri();
            }
        }

        return $out;
    }

    /** Calendar keys this user has never chosen a setting for yet: every own calendar except birthdays. */
    public function defaultChoice(string $userId): array {
        $chosen = [];
        foreach ($this->manager->getCalendarsForPrincipal('principals/users/' . $userId) as $calendar) {
            $name = (string) ($calendar->getDisplayName() ?? '');
            if (preg_match(self::BIRTHDAY_CALENDAR, $name) === 1 || preg_match(self::BIRTHDAY_CALENDAR, $calendar->getKey()) === 1) {
                continue;
            }
            $chosen[] = $calendar->getKey();
        }

        return $chosen;
    }

    /**
     * Every appointment with a location, in the next 14 days, from this user's chosen calendars only.
     *
     * `skipped` counts the appointments that could not be read; one left out on purpose (no location,
     * outside the window) is not counted.
     *
     * @param list<string> $chosenKeys
     * @return array{appointments: list<array{hash: string, startsAt: int, endsAt: int, location: string}>, skipped: int, failed: list<string>} `failed`: names of the calendars that could not be read.
     */
    public function forUser(string $userId, array $chosenKeys, int $nowMs): array {
        $skipped = 0;
        $failed = [];
        $chosen = array_flip($chosenKeys);
        $start = new \DateTimeImmutable('@' . intdiv($nowMs, 1000));
        $end = new \DateTimeImmutable('@' . intdiv($nowMs + self::WINDOW_MS, 1000));
        $out = [];
        foreach ($this->manager->getCalendarsForPrincipal('principals/users/' . $userId) as $calendar) {
            if (!isset($chosen[$calendar->getKey()])) {
                continue;
            }
            $items = $this->fromCalendar($userId, $calendar, $start, $end, $nowMs);
            if ($items === null) {
                $failed[] = (string) ($calendar->getDisplayName() ?? $calendar->getKey());
                continue;
            }
            foreach ($items as $item) {
                if ($item === false) {
                    $skipped++;
                } else {
                    $out[] = $item;
                }
            }
        }

        return ['appointments' => $out, 'skipped' => $skipped, 'failed' => $failed];
    }

    /** @return list<array{hash: string, startsAt: int, endsAt: int, location: string}|false>|null false: one appointment could not be read; null: the calendar could not. */
    private function fromCalendar(string $userId, ICalendar $calendar, \DateTimeImmutable $start, \DateTimeImmutable $end, int $nowMs): ?array {
        try {
            // LOCATION, not SUMMARY: an appointment without a title counts just as much.
            $rows = $calendar->search('', ['LOCATION'], ['timerange' => ['start' => $start, 'end' => $end], 'types' => ['VEVENT']]);
        } catch (\Throwable $error) {
            // Only the error's type: its message could quote the calendar's own content.
            $this->logger->warning('AskAnina could not read a calendar: ' . $error::class, ['app' => 'askanina']);

            return null;
        }
        $out = [];
        foreach ($rows as $row) {
            $objects = is_array($row) && is_array($row['objects'] ?? null) ? $row['objects'] : [];
            if ($objects === [] || !array_is_list($objects)) {
                $out[] = false;
                continue;
            }
            $seen = [];
            foreach ($objects as $object) {
                $item = $this->fromObject($userId, $calendar->getKey(), (string) ($row['uid'] ?? ''), is_array($object) ? $object : [], $nowMs);
                if ($item === null) {
                    continue;
                }
                // Two occurrences without their own RECURRENCE-ID must still not share one id.
                if ($item !== false && isset($seen[$item['hash']])) {
                    $item['hash'] = $this->identity->appointmentHmac($userId, $calendar->getKey(), (string) $row['uid'], 'at:' . $item['startsAt']);
                }
                if ($item !== false) {
                    $seen[$item['hash']] = true;
                }
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * One appointment, or one occurrence of a repeating one. The id follows RECURRENCE-ID (the moment
     * the series first gave that occurrence), so it stays the same when the occurrence is moved.
     *
     * @return array{hash: string, startsAt: int, endsAt: int, location: string}|false|null null: left out on purpose; false: could not be read.
     */
    private function fromObject(string $userId, string $calendarKey, string $uid, array $object, int $nowMs): array|false|null {
        if (self::value($object, 'STATUS') === 'CANCELLED') {
            return null;
        }
        $location = self::value($object, 'LOCATION');
        if ($location === null || $location === '') {
            return null;
        }
        $startsAt = self::epochMs(self::value($object, 'DTSTART'));
        if (!is_string($location) || $uid === '' || $startsAt === null) {
            return false;
        }
        if ($startsAt > $nowMs + self::WINDOW_MS) {
            return null;
        }
        // DTEND is optional in RFC 5545 (a DURATION may stand in instead): without it, never guess a
        // length - skip, rather than send a wrong window to a leave-time calculation.
        $endsAt = self::epochMs(self::value($object, 'DTEND'));
        if ($endsAt === null || $endsAt <= $startsAt) {
            return false;
        }
        if ($endsAt <= $nowMs) {
            return null;
        }
        $occurrence = self::epochMs(self::value($object, 'RECURRENCE-ID'));

        return [
            'hash' => $this->identity->appointmentHmac($userId, $calendarKey, $uid, $occurrence === null ? null : (string) $occurrence),
            'startsAt' => $startsAt,
            'endsAt' => $endsAt,
            'location' => mb_substr(trim($location), 0, 500),
        ];
    }

    /** A property's value: search() gives `[value, parameters]`. */
    private static function value(array $object, string $name): mixed {
        return is_array($object[$name] ?? null) ? ($object[$name][0] ?? null) : null;
    }

    private static function epochMs(mixed $value): ?int {
        return $value instanceof \DateTimeInterface ? $value->getTimestamp() * 1000 : null;
    }
}
