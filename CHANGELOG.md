# Changelog

All notable changes to the AskAnina Nextcloud open layer are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/).

This is the open layer that replaces the earlier AskAnina app: it installs over it as an update.

## 0.5.0 - 2026-12-29

### Added
- Your Nextcloud calendar now shows in AskAnina, with leave times and live traffic. Start without a
  form. You choose which calendars.
- The server side of starting without a registration form: a one-time code from this app for the frame.
- Settings › Personal › "AskAnina: which calendars": the calendars AskAnina shows (every own calendar
  except one that looks like it holds birthdays). No app password.
- Sign in to AskAnina inside Nextcloud once and your own account is linked; existing accounts keep
  everything.
- Your driven routes on the map: the app reads the folder AskAnina/Trips in your files (only that
  folder, read only), where your phone saves them encrypted.
- Licence: AGPL-3.0-or-later.
