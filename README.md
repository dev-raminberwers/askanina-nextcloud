# AskAnina for Nextcloud (open layer)

AskAnina inside Nextcloud: this app shows the AskAnina web app in Nextcloud's own page, with
Nextcloud's left menu and an "AskAnina Today" widget on the Dashboard - and, new in this layer,
can read your own calendars from inside Nextcloud itself, with no app password.

**Status: not yet in the App Store.** It replaces the earlier `askanina` app (`nextcloud/store`) once it
is published there.

## What this app is

* A thin frame for AskAnina itself: the AskAnina web app is loaded from its own address in a frame.
  This app contains none of AskAnina's code, and the frame and this app only talk by `postMessage`,
  each checking the other's origin and window. No Nextcloud session or password ever reaches
  AskAnina through the frame.
* Not thin for your calendars: the reading happens here, inside Nextcloud, with Nextcloud's own
  internal API (`OCP\Calendar\IManager`) and your own, already signed-in session. Nothing like a
  Nextcloud app password or Login Flow is ever asked for.

## Exactly what leaves your Nextcloud

Appointment titles, attendees and notes are never sent.

**Files: one folder only.** The app reads, and only reads, the ride routes in your folder `AskAnina/Trips`
(one file per ride, saved there by the AskAnina app on your phone, encrypted). It reads nothing else of
your files and writes nothing. The routes are shown in your browser and are not sent to AskAnina's server.

The rest depends on what you do:

| What | When |
| --- | --- |
| A one-way hash of this Nextcloud's address and your user id, keyed with a random secret made once for this installation and never sent | When you start AskAnina inside Nextcloud without an account form, or are signed in there, to link that account |
| Your home address, and the places and times of your appointments with a location (read by your browser from the calendars you tick) | When AskAnina is open inside Nextcloud, to work out travel and leave times |

Nothing is sent before you start or sign in to AskAnina inside Nextcloud. What Nextcloud keeps of your
AskAnina account is a key that cannot read anything.

**How long AskAnina keeps it.**

* Your trips of today and the next days (where each part starts and ends, how you travel, departure and
  arrival times), to warn you about delays and to help you if you contact support: until 7 days after
  arrival.

AskAnina passes places (never titles or your name) to Photon, OSRM and HERE to work out the route.

## Settings

Settings › Personal › "AskAnina: which calendars": the calendars AskAnina shows (every own calendar except
one that looks like it holds birthdays).

**Admins, optional** - the frame's address and the AskAnina API address come with the app; to point
them elsewhere:

    occ config:app:set askanina frame_url --value=https://app.example.com/embed.html
    occ config:app:set askanina api_url --value=https://api.example.com/v3

Only `https` addresses are accepted (plain `http` only for `localhost`).

## Tests

    php tests/run.php

The calendar reader against `tests/fixtures/search-rows.php`, captured from a real Nextcloud 35.

## Licence

This app - everything in this folder - is open source under the GNU Affero General Public License,
version 3 or later (`LICENSE`). This covers both the frame around AskAnina and the calendar reading:
the whole of what runs inside your Nextcloud.

The AskAnina service and the AskAnina web app it shows are **not** part of this app and are
proprietary: © Ramin Berwers. All rights reserved. Using them is subject to the terms at
https://askanina.com.
