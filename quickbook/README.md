# Quick Booking

A Nextcloud app that adds a one-page booking flow for the appointment schedules
of the Calendar app:

**pick date & time → enter details → review & confirm → booked → confirmation email**

The visitor does not have to confirm by email first. The Calendar app itself still
writes the event, creates the Talk room (if configured) and sends the booking
emails with the `.ics` attachment, so everything else behaves like a normal
Calendar appointment.

Nextcloud and the Calendar app are not modified.

## Screenshots

![Step 1: pick a date and a free time](../docs/screenshots/1-date-time.png)

| Your details | Review & confirm |
| --- | --- |
| ![Step 2: name, email and an optional comment](../docs/screenshots/2-details.png) | ![Step 3: check the booking and confirm](../docs/screenshots/3-review.png) |

| Booked | On a phone |
| --- | --- |
| ![Booked: the confirmation email is on its way](../docs/screenshots/4-booked.png) | ![The booking page on a phone](../docs/screenshots/5-phone.png) |

## Features

- **Share the usual Calendar link**: the Calendar's own booking link
  (`https://<cloud>/apps/calendar/appointment/<token>`, "Copy link" in the Calendar
  app) opens the Quick Booking page. When Quick Booking is switched off, disabled
  or removed, the same link shows the Calendar's own booking page, so a shared
  link never breaks. To always get the Calendar's own page (with email
  confirmation), add `?qb=fallback` to the link.
  The Quick Booking page itself is `https://<cloud>/apps/quickbook/book/<token>`;
  don't share that one, it gives a 404 when the app is not installed.
- **One-time appointment schedules**: appointments on one or more chosen dates
  instead of every week, e.g. parent-teacher conferences. In the Calendar app they
  have their own section, **One-time appointment schedules**, below "Appointment
  schedules", with the same **+** and the same actions per schedule (Preview, Copy
  link, Duplicate, Edit, Delete). The form follows the Calendar's own appointment
  form: name, location, Talk room, description, duration and increments, booking
  calendar, calendars to check for conflicts, visibility and the planning
  restrictions. In place of weekly availability it takes **booking dates**, each with
  its own times. Each slot can be booked once. Share the link it shows, which is a
  normal Calendar booking link.
  - It is a normal Calendar schedule underneath. Quick Booking stores the exact
    dates (table `quickbook_onetime`) and gives the Calendar schedule the closest
    weekly rules plus a start and end date. If the dates are more than a week apart,
    the weekly rules also cover the days in between. Quick Booking never offers
    those days and refuses bookings on them. The Calendar's own booking page (the
    fallback) can still show them; such a booking is refused when the visitor
    confirms it by email, so it never reaches the calendar.
  - One-time schedules are hidden from the Calendar's own list (matched by name: if a
    weekly schedule has the same name, both stay visible there, and Edit or
    Duplicate still opens the one-time form).
  - If the schedule is saved in the Calendar's own editor anyway (which clears the
    start and end date), the next time it is opened Quick Booking puts the dates back.
  - Talk rooms: offered under the same conditions as in the Calendar's own form.
  - "Limit how far in the future" is left out: the dates are fixed.
  - Past dates stay in the schedule; nothing is deleted automatically.
  - If a Calendar update changes the code this feature uses, only the one-time
    section disappears from the Calendar (see the self-check). Bookings keep working.
- **CC and BCC for the confirmation email**: the Calendar's own "Create appointment
  schedule" form (and Edit, Duplicate) and the one-time form get a **Booking
  confirmation email** section with **CC** and **BCC** fields (up to 10 addresses
  each, separated by commas). These addresses receive the same confirmation email,
  with the `.ics` file, that the Calendar sends to the person who books; CC addresses
  are visible to that person, BCC addresses are not. They are never shown on the
  booking page.
  - It works for bookings through Quick Booking and through the Calendar's own booking
    page (the fallback), once the visitor has confirmed. The "please confirm" email
    and the organizer's email get no copies.
  - Stored by Quick Booking (table `quickbook_recipients`, linked to the schedule's
    token). Quick Booking adds them to the Calendar's email just before Nextcloud
    sends it (Nextcloud's `BeforeMessageSent` event); nothing in the Calendar changes.
    This reads the email's recipients through methods that are not part of Nextcloud's
    public API. The self-check has a row for them ("Confirmation email copies"): if a
    Nextcloud update removes them, that row shows a warning and only the copies stop.
  - In the Calendar's own form the fields are saved right after the Calendar saved the
    schedule, with the id it answers with. If the Calendar saved a schedule and the
    addresses could not be saved with it, a message says so. They are shown only when the form is opened
    from the Calendar's list (**+**, Edit, Duplicate), so they never show empty for a
    schedule that has addresses. While the Quick Booking section is not on the Calendar
    page (see the self-check), the fields are not there either; saved addresses keep
    getting their copies.
- **Minimum notice**: use the Calendar's own "Minimum time before next slot"
  setting of the schedule; Quick Booking follows it.
- **Rate limit**: 5 bookings per visitor per hour (Nextcloud's built-in rate
  limiter). Change it in `config.php` without touching the code:
  ```php
  'ratelimit_overwrite' => [
      'quickbook.bookingapi.book' => [
          'anon' => ['limit' => 5, 'period' => 3600],
          'user' => ['limit' => 5, 'period' => 3600],
      ],
  ],
  ```
- **Limit per email address**: at most 3 bookings per email address per 24 hours,
  wherever they come from (also through Nextcloud's rate limiter). This stops
  someone with many IP addresses from flooding a stranger with booking emails.
  Change it with `occ config:app:set quickbook email_limit --value=5 --type=integer`
  and `email_period` (seconds); `0` switches it off.
- **Clean names**: invisible characters (bidi overrides, zero-width characters) are
  removed from names and comments, and names with `@`, `<` or `>` are refused, so a
  booking cannot look like a different name or email address in the organizer's mail.
- **Self-check** (see below).

## Self-check: what happens when the Calendar app or Nextcloud changes

Quick Booking uses internal (non-public) code of the Calendar app. It does not
switch itself off just because a version changed; it switches off only when
it sees that something is broken. The maximum Nextcloud version in `info.xml`
(required by the App Store) is set generously for the same reason: within that
range, the self-check decides.

| When | What is checked |
| --- | --- |
| First request after a Calendar, Nextcloud or Quick Booking update | Quick check: all Calendar classes, methods, parameters and fields used still exist |
| Background job, daily and within 15 minutes after updates | Full check: Quick Booking's own parts load on this Nextcloud version, quick check, Calendar services load, real slot lookup on an existing schedule, test booking stored and removed |
| Every real booking | On an unexpected error (missing method, wrong type, unexpected return value) the quick check runs again. If it fails, the Calendar code changed: off. If it passes, the error may have come from that visitor's request, so it only switches off when bookings from 3 different networks fail within an hour. |

When something breaks:

- shared booking links show the **standard Calendar booking page** (with email
  confirmation), and visitors already on the Quick Booking page are sent there,
  so bookings keep working;
- admins get a Nextcloud notification, and the reason is shown under
  Settings → Administration → Quick Booking;
- while it is off, the full check repeats every 15 minutes. If the self-check
  found the problem, Quick Booking switches back on as soon as the check passes.
  If it was switched off because bookings from several networks failed (while the
  check passed), it waits for an update or for an admin to run the check
  manually (button in the admin settings, or `occ quickbook:check`).

One-time appointment schedules use a few more Calendar methods (creating and
changing a schedule). Those are checked separately ("One-time schedules" in the
check). When only they fail, the one-time option disappears from the Calendar
app and bookings keep going through Quick Booking.

Ordinary failures (slot just taken, a database hiccup) never switch anything off.
Requests are validated before they reach the Calendar code (exact appointment
length, start between now and the booking horizon, named timezones only), so a
single visitor cannot switch Quick Booking off.

## Install on your server

From the App Store: Apps → Organization → Quick Booking → Download and enable, then
continue with step 4.

By hand:

1. `make package` → `dist/quickbook-<version>.tar.gz` and its checksum file.
   Copy both to the server and run `sha256sum -c quickbook-<version>.tar.gz.sha256`;
   it must say `OK`.
2. Unpack it into your Nextcloud's `custom_apps/` folder (so you get `custom_apps/quickbook/`),
   owned by the web server user.
3. `occ app:enable quickbook`
4. `occ quickbook:check` to verify it works with your Calendar version.

5. **Check the visitor address (rate limit).** The booking limits count per IP
   address. If Nextcloud doesn't know your reverse proxy, every visitor gets the
   proxy's address and they all share one limit (5 bookings per hour for everyone).
   Open Settings → Administration → Quick Booking from outside your network, for
   example on a phone using mobile data: "Nextcloud sees your address as" must
   show the phone's public IP, not a `172.x`/`10.x`/`192.168.x` address.
   - Nextcloud AIO sets this up for its own built-in proxy. If you put another
     proxy in front of it (nginx, Caddy, Traefik, Cloudflare Tunnel, …), add that
     proxy's address to `trusted_proxies` and check again:
     `occ config:system:set trusted_proxies 0 --value=<proxy IP or range>`
     (on AIO: `docker exec --user www-data nextcloud-aio-nextcloud php occ …`).
   - Settings → Administration → Overview also warns about a wrong proxy setup.

Update: replace the folder and run `occ upgrade` if the version number changed.
Remove: `occ app:disable quickbook`; the Calendar's own booking page keeps working.

If Quick Booking itself fails on a new Nextcloud version in a way the checks miss,
its booking page sends visitors to the Calendar's booking page instead of showing
an error, and the Calendar link stops redirecting as soon as Quick Booking is off.

## Development

Requires Docker. Everything runs in containers; no PHP or Node on the host.

```sh
make dev     # Nextcloud 34.0.5 + Calendar + Mailpit, app mounted from ./quickbook
make lint    # PHP syntax check
make l10n    # update the translations (see below)
```

### Release to the App Store

1. Bump `<version>` in `appinfo/info.xml` (and `max-version` when a new Nextcloud
   major is out and `occ quickbook:check` passes on it), describe the changes
   under that version in `CHANGELOG.md` (the App Store shows it), commit.
2. `make release` (dev environment running): builds `dist/quickbook-<version>.tar.gz`
   from the committed code, code-signed with `occ integrity:sign-app`, plus
   `.sha256` and the archive signature `.sig`. Key and certificate are read from
   `~/.nextcloud/certificates/quickbook.{key,crt}`; never commit them.
3. `gh release create v<version> dist/quickbook-<version>.tar.gz dist/quickbook-<version>.tar.gz.sha256`
4. https://apps.nextcloud.com/developer/apps/releases/new: download URL of the
   `.tar.gz` asset from step 3, signature = contents of the `.sig` file.

- Nextcloud: http://localhost:8080 (user `admin`, password in `dev/.env`)
- Mailpit (all outgoing email): http://localhost:8025

The frontend is plain JavaScript and CSS (`js/`, `css/`), so there is no build step.

### Translations

Quick Booking is translated the way Nextcloud apps are: the code uses English
texts through `t()`/`n()` (PHP: `$l->t()`, JS: `t('quickbook', '…')`), and
Nextcloud shows each user, and each visitor of the public page (browser language),
the translation from `l10n/<language>.json` and `.js`. English is the fallback.

- `translationfiles/<language>/quickbook.po` (repository root): the translations.
  Edit these, by hand or with a PO editor such as Poedit.
- `translationfiles/templates/quickbook.pot`: all texts found in the code (generated).
- `quickbook/l10n/`: what Nextcloud loads (generated; commit it, it is part of the release).

`make l10n` runs Nextcloud's own
[translationtool](https://github.com/nextcloud/docker-ci/tree/master/translations/translationtool)
in a container: it collects the texts from the code, adds new ones to every
`.po` file (and reports how many are still untranslated), and writes `l10n/`.
Run it after changing texts in the code or in a `.po` file.

Included are the 57 languages that Nextcloud 34 offers in its language setting
(the ones Nextcloud's own core is translated into). Apart from Dutch they were
translated with AI and not reviewed by native speakers; they use the wording of
Nextcloud's Calendar app where that has the same text or term. Corrections are
welcome: change the `.po` file of the language and run `make l10n`.

Add a language with its Nextcloud code, e.g. Welsh: `make l10n LANGS="cy_GB"`, then
translate `translationfiles/cy_GB/quickbook.po` and run `make l10n` again.

The summary and description on the Apps page and in the App Store are read from
`<summary lang="…">` and `<description lang="…">` in `appinfo/info.xml`. `make l10n`
writes those from the `.po` files too: change the English ones in `info.xml`, and
the translations in the `.po` files. The App Store has its own language codes
(`pt-br`, `zh-hans`, …) and allows 128 characters for a summary; `make l10n` maps the
codes, leaves out languages the store does not know and stops when a summary is too long.

Not translated on purpose: log entries, `occ quickbook:check` and the details of
the self-check report (the same texts go to the log and into bug reports).

### Code map

- `lib/Calendar/CalendarBridge.php`: the **only** code that touches the Calendar app
- `lib/Calendar/ContractCheck.php`: the list of Calendar internals relied on
- `lib/Health/`: on/off state, full self-check, admin notifications
- `lib/Middleware/CalendarLinkMiddleware.php`: Calendar booking link → Quick Booking
- `lib/Service/BookingFlowService.php`: validation, limit per email address, per-schedule lock
- `lib/OneTime/`: one-time schedules (exact dates, Calendar settings derived from them, repair)
- `lib/Listener/`: the one-time section on the Calendar page, the booking guard for one-time dates, CC/BCC of the confirmation email (noting the booking, adding the addresses to the email), user removal
- `lib/Service/CopyRecipientsService.php`: CC/BCC addresses: checks and storage
- `lib/Service/PendingCopies.php`: the addresses waiting for a confirmation email; the only code loaded for every email Nextcloud sends
- `lib/Controller/CalendarUserController.php`: shared base of the endpoints used from the Calendar page
- `js/booking.js`, `css/booking.css`: the public booking page
- `js/calendar-onetime.js`, `css/calendar-onetime.css`: the one-time section and form in the Calendar app, and the CC/BCC fields in both forms
- `l10n/`: translations (generated from `../translationfiles/`, see Translations)
