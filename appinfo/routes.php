<?php

/*
 * SPDX-FileCopyrightText: Ramin Berwers
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

// The AskAnina page (a frame of the AskAnina web app), the check the framed app asks, and the
// personal settings page's own save (Settings\CalendarChoice, Controller\SettingsController).
return [
    'routes' => [
        ['name' => 'page#index', 'url' => '/', 'verb' => 'GET'],
        // The framed app asks this (CORS, no cookies) to learn that this Nextcloud frames it.
        ['name' => 'page#check', 'url' => '/check', 'verb' => 'GET'],
        ['name' => 'settings#start', 'url' => '/start', 'verb' => 'POST'],
        ['name' => 'settings#link', 'url' => '/link', 'verb' => 'POST'],
        ['name' => 'settings#save', 'url' => '/settings/calendars', 'verb' => 'POST'],
    ],
];
