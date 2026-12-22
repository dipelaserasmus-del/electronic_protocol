# V01–V11 — Versions of the platform, frameworks and libraries

Last update: 2026-12-22 15:41 (project pages refreshed: eleven patch releases not taken yet, none a security fix; Ubuntu's PHP `8.5.4-0ubuntu1.9`; `composer audit` (CI on `master`) and `npm audit` (app, e2e) 0). 2026-12-22 09:12 (V11: league/commonmark 2.11.1, the security release of 22 December; `composer audit` clean). 2026-12-17 09:55 (project pages refreshed: Guzzle 8.8.1 (V10) current; sass 2.1.0, a new major version, 🟠; `composer audit` and `npm audit` (app, e2e) 0). 2026-12-17 08:20 (V10: Guzzle 8.8.1, the security release of 17 December; `composer audit` clean). 2026-12-16 19:20 (project pages refreshed again: Laravel 13.48.0 out today, the newest now, not taken; `composer audit` and `npm audit` (app, e2e) 0; servers, images and actions as checked at 13:45). 2026-12-16 13:45 (project pages refreshed: ten releases of 10–16 December not taken yet, none a security fix; servers, images and actions unchanged). 2026-12-16 12:25 (V09: Symfony 8.2.2, the security releases of 16 December; `composer audit` clean). 2026-12-13 09:53 (V08: guzzlehttp/guzzle 8.7.0 and league/commonmark 2.10.12, both of 10 December, no security fixes; nothing else behind, servers and images unchanged). 2026-12-11 01:32 (V07: fruitcake/laravel-debugbar removed, owner: no longer needed; with it php-debugbar/php-debugbar and php-debugbar/symfony-bridge). 2026-12-10 19:00 (V06: Guzzle 8.6.5 is still the newest, and the advisory it closes, GHSA-q8xj-qg45-4pvq (low), is now noted in its row and in V05's, which said no security fix; filp/whoops 2.19.4, development only). 2026-12-10 15:26 (V05: the patch releases found on 2026-12-10 taken — Laravel 13.46.0, Livewire 4.4.12, Symfony 8.2.1, Guzzle 8.6.5, PHPUnit 13.5.2, Vite 8.4.2, sass 1.109.0; GreenMail stays at 2.1.16 (2.1.17 garbles the 8-bit headers of a test e-mail); the image rebuilt with Node 26.15.0 and Ubuntu's php8.5 8.5.4-0ubuntu1.8; rows for google2fa and bacon-qr-code (S06) added; everything 🟢 except document-watermark). 2026-12-10 14:00 (Z38: maennchen/zipstream-php 3.2.2 a direct requirement, MIT). 2026-12-05 15:50 (Greek time). **V04 (2026-12-05): checked again against `master` and brought in line with the
[artifact page](https://claude.ai/artifact/RcJieW2JyUHXu2b8sJsnrB)** (same rows, flags and upgrade lists). Current rows:
🔴 0, 🟠 3 (document-watermark, kept on purpose; sass 2 and the two GitHub Actions that publish the project site, new major versions), 🟡 11 (patch releases not taken yet), 🟢 the rest. PHPUnit, the one newer release found, was upgraded to 13.5.1 (owner).
**V03 (2026-12-03): everything brought to the current versions** except
the server's PHP 8.5 and MySQL 8.4 (both supported for years; owner's choice), see [below](#v03-2026-12-03-the-upgrades-the-owner-asked-for).
**V02: the versions of the release**, after Batch 10 (Z01 old code removed,
Z02 headers, Z03 security review and patch updates). V01 was written on 2026-11-27.

What the app ran on before the rebuild, what it runs on now (the release), and what is the newest version available.
V01 checked on 2026-11-26/27 with `composer audit`, `npm audit`, Packagist, npm and the projects' release / support
pages; V02 checked the packages again on 2026-11-28 (`composer outdated`, `npm view`, the running containers); V03 on
2026-12-03, V04 on 2026-12-05 and V05 on 2026-12-10 the same way (`composer audit` and `npm audit` clean each time;
V05 also the images' newest tags and Ubuntu's archive). Checked again on 2026-12-16 after V09 the same way (also the GitHub Actions' tags).

## Legend

| Flag | Meaning |
|---|---|
| 🔴 | **End of life, or known serious (critical / high) vulnerabilities not fixed** in this version |
| 🟠 | **Outdated**: a newer major version exists, or the project is unmaintained |
| 🟡 | **Behind on patches / to check**: a newer patch or minor release exists, or the version depends on an image rebuild |
| 🟢 | Current and supported |

**Original** = the upstream repository `g-theodoroy/electronic_protocol`, branch `master` (same `composer.json` /
`composer.lock` as commit `2f06ea6`, 2025-01-09), and the production server as the owner described it on 2026-11-16
(Windows 11, XAMPP 3.3.0). The rebuild itself started on 2026-11-12 from `92eb910`, after the upstream author's
Laravel 13 upgrade of 2026-11-10; that upgrade never reached the production server.
**Current** = `master` on 2026-12-10 (`composer.lock`, `package-lock.json`, `Dockerfile`,
`docker-compose*.yml`, `.github/workflows/ci.yml`, and the versions the containers report).
**Newest supported** = the newest version this app's stack accepts, where it differs from the newest release.

## Summary

| | Original | Current |
|---|---|---|
| Known PHP-package vulnerabilities (`composer audit`) | 🔴 **86 advisories in 19 packages** (5 critical: Laravel, PhpSpreadsheet ×2, webklex laravel-imap, webklex php-imap) | 🟢 **0** (2026-12-22) |
| Known npm vulnerabilities (`npm audit`, app + e2e) | not measured (Laravel Mix 4 / webpack 4, no lock file) | 🟢 0 (2026-12-22) |
| PHP | 🔴 8.1 (end of life since 2025-12-31) | 🟢 8.5 in the image, Ubuntu's newest package at each build (`8.5.4-0ubuntu1.9` on 2026-12-22); CI tests 8.4, 8.5 and 8.6 |
| Framework | 🔴 Laravel 8 (security fixes ended 2023-01-24) | 🟢 Laravel 13.46.0 (13.48.0 out on 2026-12-16; supported until 2028-03-17) |
| Database | 🔴 MariaDB 10.4 (end of life 2024-06-18) / MySQL 8.0 in Docker (end of life 2026-04) | 🟢 MySQL 8.4 LTS |
| Old browser code still served | 🔴 jQuery 1.9 / 3.1, Bootstrap 3.3.7, Vue 1 on every page | 🟢 **none** (Z01, 2026-11-28): every page, sign-in included, on Bootstrap 5 |
| Outside requests from the pages | CDN stylesheets, Google fonts | 🟢 none (Z02: the page rule allows only this site, plus PayPal's donation button on *Σχετικά*) |

## 1. Servers and runtime

| Component | Original | Current | Newest available | Status | Notes |
|---|---|---|---|---|---|
| [Operating system](#c-operating-system "The system the application server runs on. Before the rebuild, production ran directly on Windows 11 through XAMPP (a bundle of Apache, PHP and MariaDB for Windows). The rebuilt app runs in a Docker container based on Ubuntu Linux, so production, development and CI all use the same system and get Ubuntu's security updates.") | Production: Windows 11 + XAMPP 3.3.0. Upstream Docker: `php:8.1-fpm` (Debian) | Docker `ubuntu:26.04` LTS (`Dockerfile`) | Ubuntu 26.04 LTS | 🟢 | Ubuntu security updates until 2031. Production moves to this Docker stack at deployment. |
| [PHP](#c-php "The programming language the whole application is written in. Every page, every save and every e-mail goes through the PHP interpreter. Each PHP version gets two years of bug fixes and two more of security fixes; after that, holes found in it stay open.") | 🔴 Production 8.1.25 (ZTS, Apache module); upstream Docker 8.1 | Docker image: Ubuntu's `php8.5`, the newest package at each build: **8.5.4-0ubuntu1.9** (in the archive on 2026-12-22; 1.8 in V05: resolute-security, the fixes of 2026-11-19 and USN-9185-1 of 2026-11-23 back-ported, CVE-2026-129289 included; 1.6 in V02); CI: 8.4, 8.5 and 8.6 (newest patch via setup-php, V03); `composer.json` platform 8.4.1 | **8.6.1**; **8.5.14 / 8.4.29** (2026-12-17); Ubuntu `8.5.4-0ubuntu1.9` | 🔴 original / 🟢 current | 8.1 is end of life (2025-12-31) and gets none of the 2026 fixes, among them the critical ones of October ("PHP2Shell") and 2026-11-19 (e.g. CVE-2026-129289, PHP-FPM request smuggling, 9.2). Ubuntu keeps the version number and back-ports the fixes: rebuild the image for later ones. The image stays on 8.5 (owner, V03): Ubuntu back-ports its fixes until 2031, and CI already runs the tests on 8.6. |
| [PHP IMAP](#c-php-imap "How the app reads the mailbox for the Εισερχόμενα (inbox) page. The original used PHP's ext-imap extension, built on the old c-client library. The rebuilt app uses a PHP library that talks to the mail server directly, so no extension is needed.") | 🔴 `ext-imap` (c-client) | none: `webklex/php-imap` speaks IMAP over sockets | — | 🟢 | `ext-imap` left PHP core in 8.4; c-client is unmaintained. |
| [PHP extensions](#c-php-extensions "Optional parts of PHP the app needs: the MySQL driver (pdo_mysql), text in Greek and other alphabets (mbstring, intl), ZIP and Office files (zip, xml), images and the stamp (gd), compressed files (bz2), and web requests (curl). They come with PHP and have the same version.") | pdo_mysql, mbstring, zip, exif, pcntl, gd, bz2, imap | pdo_mysql, sqlite3, mbstring, xml, zip, gd, intl, bcmath, bz2, curl | — | 🟢 | Ubuntu packages, same version as PHP. |
| [Database](#c-database "Where every protocol, user, folder, setting and assignment is stored. The old production server uses MariaDB (a MySQL offshoot shipped with XAMPP). The new stack uses MySQL 8.4, a long-term-support release; the owner's data is moved into it at deployment.") | 🔴 Production **MariaDB 10.4.32**; upstream Docker **MySQL 8.0** | **MySQL 8.4.13** LTS (`mysql:8.4`, newest 8.4.x at pull; CI the same) | 8.4.13 (LTS); **9.7.4** (newest LTS, 2026-10-20); 26.10 (innovation) | 🔴 original / 🟢 current | MariaDB 10.4: end of life 2024-06-18. MySQL 8.0: end of life 2026-04. MySQL 8.4: premier support until 2029-04, extended until 2032-04. 9.7 LTS is a later option (needs a test run). CI also starts a MariaDB 10.4 service, only for the «Way back» test (P02: the export must load into the old version's database). |
| [Web server](#c-web-server "The program that receives the browser's requests and hands them to PHP. Production runs Apache with PHP built in (XAMPP). The new stack uses nginx in front of PHP-FPM, PHP's own process manager.") | 🔴 Production **Apache 2.4.58** (XAMPP 8.1.25 bundle); upstream Docker `nginx:latest` | `nginx:stable` (**1.30.9** at a pull on 2026-12-10) + PHP-FPM | nginx **1.30.9** stable; Apache 2.4.72 | 🔴 original / 🟢 current | Apache 2.4.58 misses the security fixes of 2.4.59–2.4.70 (several high ones, e.g. HTTP/2 and mod_rewrite). `stable` is a moving tag: `docker compose pull` gets the patches. |
| [Node.js (build only)](#c-node-js-build-only "A JavaScript runtime used only while building the image: it compiles the styles and scripts of the new pages into the files the browser downloads. Nothing runs on Node.js when the app is in use.") | Laravel Mix 4 (webpack 4); version not recorded | Image: **Node 26.15.0** from the official `node:26` image (V03; 26.15.0, a security release of 2026-12-07, since the V05 rebuild); CI: Node 26 | 26.15.1 (Active LTS since 2026-10-28) | 🟢 | Used only to build the CSS/JS; nothing runs on Node in production. Ubuntu 26.04's own Node 22 (end of life 2027-04-30) is no longer installed (V03). |
| [npm (build only)](#c-npm-build-only "Node's package installer. During the image build it installs the browser libraries listed in package-lock.json (Bootstrap, Vite and so on) at exactly the recorded versions.") | — | npm 11.21.3 (with Node 26, V03) | 11.21.3 with Node 26 (npm 12 comes with Node 27) | 🟢 | Only installs from `package-lock.json` at build time. |
| [Mail test servers (dev only)](#c-mail-test-servers-dev-only "Pretend mail servers for development and the browser tests. GreenMail plays the inbox the app reads; Mailpit catches the e-mails the app sends, so no real message leaves the test setup. They are not part of production.") | — | GreenMail `2.1.16` (V03); Mailpit `latest` | GreenMail 2.1.18 (2026-12-13) | 🟡 | Not part of production. 2.1.17 held back (V05): it serves the raw 8-bit Greek headers of the preloaded test e-mail 08 as mojibake, so a browser test fails; 2.1.16 serves them as they are. Newer GreenMail 2.1.18 (2026-12-13) not taken yet: no advisory; for the next patch update. |

## 2. PHP framework and libraries (`composer.json`)

| Package | Original | Current | Newest available | Status | Notes |
|---|---|---|---|---|---|
| [laravel/framework](#c-laravel-framework "The framework the application is built on. It handles web addresses (routes), log-in and sessions, the database layer, e-mail, scheduled jobs, validation and security protections such as CSRF tokens. Most of the app's code is written on top of it.") | 🔴 8.83.27 | **13.46.0** (V05) | 13.48.0 (2026-12-16) | 🔴 original / 🟡 current | Laravel 8: 7 advisories (1 critical, 2 high), security fixes ended 2023-01-24. Laravel 13: bug fixes until Q3 2027, security until 2028-03-17; Laravel 14 expected Q1 2027. Newer 13.48.0 (2026-12-16) not taken yet: no advisory; for the next patch update. |
| [symfony/* (Laravel's base)](#c-symfony-laravel-s-base "A set of components Laravel is built from: reading HTTP requests and writing responses, the router, sending e-mail (mailer), MIME types, console commands, translations. Their security fixes reach the app through Laravel.") | 🔴 5.4.23 | **8.2.2** (V09, security; 8.2.1 since V05; 8.2.0 since V02, 8.1.12 since N06) | 8.2.2 | 🔴 original / 🟢 current | Original: 17 advisories across http-foundation, http-kernel, mime, process, routing. CVE-2026-133743 (http-kernel), CVE-2026-133751 / -133755 (mailer, STARTTLS man-in-the-middle), CVE-2026-133746 / -133754 (routing, URLs to another host), published 2026-11-25, were closed by 8.1.12 (N06, PR #147). |
| [livewire/livewire (+ Alpine)](#c-livewire-livewire-alpine-js "Makes the rebuilt pages interactive without a separate JavaScript application: forms, the list, the inbox and the settings update in place when you click or type, while the logic stays in PHP. It brings Alpine.js, a small library for behaviour inside the page.") | — | **4.4.12** (V05) | 4.4.13 (2026-12-14) | 🟡 | New pages (N03). Newer 4.4.13 (2026-12-14) not taken yet: no advisory; for the next patch update. |
| [laravel/ui](#c-laravel-ui "Laravel's older ready-made log-in, registration and password-reset screens. Its screens were replaced by the new layout (Z01b); its code checked the sign-in and sent the password-reset e-mail until S05 (2026-12-03) moved that into the app's own controllers and removed the package.") | 3.4.6 | **removed** (S05) | 4.6.3 | 🟢 | No longer needed: the sign-in and password controllers use Laravel's own Auth, RateLimiter and password broker (S05, 2026-12-03). |
| [laravel/tinker](#c-laravel-tinker "An interactive console for running PHP commands against the app (php artisan tinker). Used for maintenance and investigation, never by the web pages.") | 2.8.1 | **3.2.0** | 3.2.0 | 🟢 | Console only. |
| [maatwebsite/excel](#c-maatwebsite-excel "Exports to Excel: the protocol book and the lists saved as .xlsx files. It sits on top of PhpSpreadsheet.") | 🔴 3.1.48 | **4.0.7** | 4.0.8 (2026-12-17) | 🔴 original / 🟡 current | Original: 1 high advisory. Newer 4.0.8 (2026-12-17) not taken yet: no advisory; for the next patch update. |
| [phpoffice/phpspreadsheet](#c-phpoffice-phpspreadsheet "Reads and writes spreadsheets (Excel and LibreOffice). The app uses it for the Excel exports and to show the in-app preview of attached spreadsheets.") | 🔴 1.28.0 | **5.12.0** | 5.13.0 (2026-12-14) | 🔴 original / 🟡 current | Original: **31 advisories (2 critical, 17 high)**. Newer 5.13.0 (2026-12-14) not taken yet: no advisory; for the next patch update. |
| [phpoffice/phpword](#c-phpoffice-phpword "Reads and writes Word documents. The app uses it to put the protocol stamp into .docx attachments and to show the in-app preview of Word files.") | 0.18.3 | 1.4.0 | 1.4.0 | 🟢 | Word stamp and preview (R4c, R4e). Z03: a picture linked outside the file is never loaded (`App\Support\OfficeImages`). |
| [webklex/laravel-imap + php-imap](#c-webklex-laravel-imap-php-imap "Connects to the mailbox over IMAP for the Εισερχόμενα page: lists the e-mails, reads their text and attachments, and marks them as read, so they can be registered as protocols.") | 🔴 2.4.0 / 2.7.2 | 6.2.0 | 6.2.0 (2025-04-25) | 🔴 original / 🟢 current | Original: 1 critical advisory each. Upstream releases are slow (last 2025-04); watch it. |
| [zbateson/mail-mime-parser](#c-zbateson-mail-mime-parser "Takes a raw e-mail apart: sender, subject, text in any encoding (Greek included), and each attachment. Used when inbox e-mails are shown and registered.") | 🔴 2.4.0 | 4.0.9 | 4.0.9 | 🔴 original / 🟢 current | Original: 2 high advisories. |
| [maennchen/zipstream-php](#c-maennchen-zipstream-php "Writes a zip file a piece at a time, without holding it or its files on disk. The app uses it for the full backups' year archives (Z38), so an encrypted one is encrypted as it is written. It came already with phpspreadsheet; a direct requirement since Z38.") | — | 3.2.2 | 3.2.2 | 🟢 current | MIT. Added 2026-12-10 (Z38). |
| [pragmarx/google2fa](#c-pragmarx-google2fa "Makes and checks the six-digit codes of a phone authenticator app (TOTP), for the optional two-step sign-in (S06). The app keeps each user's secret encrypted.") | — | 9.1.0 (S06) | 9.1.0 | 🟢 | MIT. Added 2026-12-03 (S06); with paragonie/constant_time_encoding 3.1.5. |
| [bacon/bacon-qr-code](#c-bacon-bacon-qr-code "Draws the QR code that a phone authenticator app scans when a user turns on two-step sign-in (S06), as a picture made on the server, so no outside site sees the secret.") | — | 3.1.1 (S06) | 3.1.1 | 🟢 | BSD-2-Clause. Added 2026-12-03 (S06); with dasprid/enum 1.0.7. |
| [yasapurnama/document-watermark](#c-yasapurnama-document-watermark "The original app's tool for putting the stamp on PDF files (through the markpdf program). Since R4e the app has its own PDF stamper; this library is kept only as a fallback for PDFs the new stamper cannot read.") | 1.0.1 | `dev-main` of the fork `g-theodoroy/document-watermark` (da116bc, 2026-11-10) | upstream 1.0.1 (2022) | 🟠 | Unmaintained upstream. **Kept on purpose, only as the fail-over** (markpdf) for the rare PDF the app's own stamper cannot read (owner, 2026-12-03, V03): not a candidate for removal. The pin stays at da116bc: the fork's newer commit (2538f18) changes how it stamps (first page only, position, new binaries); moving it is a task of its own. |
| [guzzlehttp/guzzle (via Laravel)](#c-guzzlehttp-guzzle-via-laravel "An HTTP client: lets PHP code call other web services. Laravel uses it for outgoing web requests; the app itself makes few or none.") | — (only `guzzlehttp/psr7` 2.5.0 🔴) | **8.8.1** (V10; with psr7 3.7.0, promises 3.2) | 8.8.1 (2026-12-17) | 🟢 | Required directly since V03 so that Laravel takes version 8; 8.7.0 (2026-12-10, minor) since V08; 8.8.1 since V10, which closes GHSA-jxpx-53gf-mvvw (high: a `Proxy` request header taken as the HTTP proxy on CLI application servers; affects 8.0.0–8.8.0, published 2026-12-17); 8.6.5 closed advisory GHSA-q8xj-qg45-4pvq (low: response header lines misread as separate headers; affects < 8.6.4; Z39, V05). The app makes no HTTP calls of its own. Original `guzzlehttp/psr7` 2.5.0: 4 medium advisories. |
| [league/commonmark (via Laravel)](#c-league-commonmark-via-laravel "Turns Markdown text into HTML. Laravel uses it for its own formatted messages, for example in e-mails written in Markdown.") | 🔴 2.4.0 | **2.11.1** (V11) | 2.11.1 (2026-12-22) | 🔴 original / 🟢 current | Original: 15 advisories (9 high). GHSA-3jp3-hwvj-8g9p (medium, 2026-12-22) closed by 2.11.1. |
| [league/flysystem (via Laravel)](#c-league-flysystem-via-laravel "The file-storage layer behind Laravel's Storage: it saves, moves, reads and deletes the attachment files in the archive and the trash.") | 🔴 1.1.10 | 3.36.0 | 3.36.0 | 🔴 original / 🟢 current | Flysystem 1 is unmaintained; 1 low advisory. |
| [monolog/monolog](#c-monolog-monolog "Writes the application log (storage/logs): errors, warnings and notices, which the Αρχεία καταγραφής page shows.") | 2.9.1 | **3.13.0** | 3.14.0 (2026-12-15) | 🟡 | Newer 3.14.0 (2026-12-15) not taken yet: no advisory; for the next patch update. |
| [nesbot/carbon](#c-nesbot-carbon "Date and time handling: protocol dates, «σήμερα / χθες / εβδομάδα» searches, retention days for the trash, and dates shown in Greek.") | 🔴 2.66.0 | 3.15.2 | 3.16.1 (2026-12-21) | 🔴 original / 🟡 current | Original: 1 medium advisory. Newer 3.16.1 (2026-12-21) not taken yet: no advisory; for the next patch update. |
| [psy/psysh](#c-psy-psysh "The interactive shell inside laravel/tinker. Console only.") | 🔴 0.11.18 | 0.12.24 | 0.12.24 | 🟢 | Original: 1 medium advisory. |

**Removed since the original** (not needed or abandoned): `fideloper/proxy` (built into Laravel), `fruitcake/laravel-cors`
(abandoned, built into Laravel), `joshrainwater/active-users` (replaced by the app's own `TouchUserActivity`),
`swiftmailer/swiftmailer` (abandoned → `symfony/mailer`), `facade/ignition` (abandoned), `barryvdh/laravel-debugbar` →
`fruitcake/laravel-debugbar`, itself removed in V07 (2026-12-11), PHP `ext-imap`, `laravel/ui` (S05, 2026-12-03: sign-in and
password reset are the app's own controllers).

## 3. Browser libraries

### New pages (`package.json`, built by Vite)

| Package | Original | Current | Newest available | Status | Notes |
|---|---|---|---|---|---|
| [Bootstrap](#c-bootstrap "The look of the pages: layout grid, buttons, forms, menus, dialogs and tooltips. The new pages use Bootstrap 5; the old ones used Bootstrap 3.") | 🔴 3.3.7 (served) / ^4 in package.json | 5.3.9 | 5.3.9 | 🟢 | Bootstrap 3 and 4 are end of life. |
| [Bootstrap Icons](#c-bootstrap-icons "The small icons on buttons and menus (trash can, paper clip, eye for the preview and so on).") | — | 1.13.2 | 1.13.2 | 🟢 | |
| [@popperjs/core](#c-popperjs-core "Positions pop-ups next to the element they belong to: Bootstrap's drop-down menus, tooltips and popovers use it.") | popper.js 1.x | 2.11.8 | 2.11.8 | 🟢 | The version Bootstrap 5 needs. |
| [Vite](#c-vite "The build tool: it bundles and minifies the new pages' scripts and styles at image build time. It is not shipped to the browser and not used while the app runs.") | Laravel Mix 4 (webpack 4) | **8.4.2** (V05) | 8.4.5 (2026-12-21) | 🟡 | Build tool only; the built files have the same entries and inlined drawings as with Vite 7. Newer 8.4.5 (2026-12-21) not taken yet: no advisory; for the next patch update. |
| [laravel-vite-plugin](#c-laravel-vite-plugin "Connects Vite to Laravel, so pages load the right built files (with their version hashes) and development reloads them automatically.") | — | **3.2.1** (V03) | 3.2.1 | 🟢 | Goes with Vite 8. |
| [sass](#c-sass "Compiles the stylesheets written in SCSS (variables, nesting) into ordinary CSS during the build.") | 1.x | 1.109.0 (V05) | 2.3.0 (2026-12-22) | 🟠 | Sass 2 came out on 2026-12-16, a new major version: its changes are to be checked before taking it (build only; the built CSS must stay the same). 1.109.0 is the last 1.x. |

### Old pages (`public/js`, `public/css`, `layouts/app.blade.php`): all removed in Z01 (2026-11-28)

No page uses the old layout any more: the sign-in, registration and password-reset pages moved to Bootstrap 5 in Z01b,
and these files went with it. The rows stay to show what the original served.

| Library | Original | Current | Newest available | Status | Notes |
|---|---|---|---|---|---|
| [jQuery (inside public/js/app.js)](#c-jquery-inside-public-js-app-js "An older JavaScript library for changing the page and sending requests; the original app's scripts were built on it. Removed in Z01b (2026-11-28): no page loads it.") | 3.1.0 | removed | 4.1.0 | 🟢 | Removed with `public/js/app.js` (Z01b, 2026-11-28); it had CVE-2019-11358, CVE-2020-11022, CVE-2020-11023 (XSS). `public/js/jquery.min.js` 1.9.1, which no page loaded, was removed in Z01a. |
| [Bootstrap 3 JS + CSS (app.js, bootstrap.min.css)](#c-bootstrap-3-js-css "The original app's look and its menus, dialogs and tooltips. Bootstrap 3 has had no updates since 2019.") | 3.3.7 | removed | 5.3.9 | 🟢 | Removed (Z01b, 2026-11-28), with Vue **1**.0.26 (not 2, as listed before) and lodash 4.14 that the same `app.js` bundled; it was end of life (CVE-2018-14040, -14041, -14042, CVE-2019-8331, XSS). |
| [Vue (inside app.js)](#c-vue-inside-app-js "A JavaScript framework bundled into the original app's script file. Removed in Z01b (2026-11-28).") | 1.0.26 (listed as 2.x in V01) | removed | 3.x | 🟢 | Removed with `public/js/app.js` (Z01b). |
| [bootstrap-select](#c-bootstrap-select "The original app's searchable drop-down lists (for example choosing a folder or a user).") | 1.12.2 | removed | 1.13.18 | 🟢 | Removed (Z01b); it had CVE-2019-20921 (XSS). |
| [bootstrap-datepicker](#c-bootstrap-datepicker "The original app's calendar pop-up for choosing dates.") | 1.7.0-dev | removed | 1.10.1 | 🟢 | Removed (Z01b). |
| [jasny-bootstrap (fileinput)](#c-jasny-bootstrap-fileinput "The original app's file-picker fields for attachments.") | 3.1.3 | removed | 4.0.0 | 🟢 | Removed (Z01b). |
| [toastr](#c-toastr "The original app's small pop-up notices («Αποθηκεύτηκε», errors) in the corner of the screen.") | 2.1.x | removed | 2.1.4 (2018) | 🟢 | Removed (Z01b). |
| [Bootstrap 3.3.7 CSS from maxcdn in viewEmail.blade.php](#c-bootstrap-3-3-7-css-in-viewemail-blade-php "The stylesheet link inside the HTML copy of an e-mail that the app saves when an inbox e-mail is registered. It only styles that saved copy and runs no script.") | yes | removed | — | 🟢 | Replaced by the copy's own few styles (Z02, 2026-11-28): opening a copy saved from then on asks no outside site. Copies saved before still name the CDN; the page rule (CSP) of the application does not cover a downloaded file. |

## 4. Development and test tools

| Tool | Original | Current | Newest available | Status | Notes |
|---|---|---|---|---|---|
| [PHPUnit](#c-phpunit "Runs the automated tests of the PHP code (more than 1,000 of them) on every pull request, against a real MySQL database.") | 🔴 9.6.8 | **13.5.2** (V05) | 13.5.5 (2026-12-22) | 🔴 original / 🟡 current | Original: 1 high advisory; 9.x is end of life. 13.5.1 (V04) and 13.5.2 (V05): bug-fix releases, development only. Newer 13.5.5 (2026-12-22) not taken yet: no advisory; for the next patch update. |
| [nunomaduro/collision](#c-nunomaduro-collision "Shows clear, readable error reports in the console when a command or test fails.") | 5.11.0 | **8.9.6** | 8.10.0 (2026-12-18) | 🟡 | Newer 8.10.0 (2026-12-18) not taken yet: no advisory; for the next patch update. |
| [fruitcake/laravel-debugbar (dev)](#c-fruitcake-laravel-debugbar "A toolbar shown only in development: the database queries, timings and memory of each page. Never in production. Removed in V07 (2026-12-11).") | 🔴 barryvdh 3.7.0 (maximebf/debugbar 1.18.2) | **removed** (V07) | 4.4.5 | 🟢 | Original: 2 medium advisories. Development only; removed with php-debugbar/php-debugbar and php-debugbar/symfony-bridge (owner, 2026-12-10: no longer needed). |
| [beyondcode/laravel-query-detector](#c-beyondcode-laravel-query-detector "Warns during development when a page runs the same database query again and again (the 'N+1' problem), which makes long lists slow.") | 1.7.0 | 2.3.0 | 2.3.0 | 🟢 | |
| [fakerphp/faker](#c-fakerphp-faker "Generates invented test data (names, subjects, dates), so the tests and the demo never need real protocols.") | 1.22.0 | 1.24.1 | 1.24.1 | 🟢 | |
| [mockery/mockery](#c-mockery-mockery "Lets tests replace a real service (for example the mail server) with a stand-in whose answers the test controls.") | 1.5.1 | 1.6.15 | 1.6.15 | 🟢 | |
| [Playwright (e2e/)](#c-playwright-e2e "Drives a real browser through the running app (log in, register a protocol, use the inbox) and saves screenshots as evidence for each task.") | — | 1.65.2 (V03) | 1.66.1 (2026-12-17) | 🟡 | Newer 1.66.1 (2026-12-17) not taken yet: no advisory; for the next patch update. |
| [GitHub Actions (checkout, cache, setup-node, setup-python, upload-artifact)](#c-github-actions "The steps GitHub runs on every pull request: check out the code, cache packages, set up PHP / Node / Python, upload test results.") | — | checkout, setup-node, setup-python, upload-artifact `@v7`, cache `@v6`; setup-php `@v2` (V03); deploy-pages, upload-pages-artifact `@v4` | the same; deploy-pages, upload-pages-artifact `@v5` | 🟠 | The `@v7` actions run on GitHub's Node 24 runtime. The two actions that publish the project site have a newer major version, to check on its own; the application does not use them. |

## Upgrades: done, left, and kept on purpose

The «should» list of 2 December was carried out on 3 December (tasks V03 and S05). What is left waits for a date or a
release.

**Done** (checked in CI: PHP 8.4 / 8.5 / 8.6, browser tests, image builds)

| When | What | Details |
|---|---|---|
| V03, 2026-12-03 | Patch releases | Laravel 13.45.0, Livewire 4.4.11, Carbon 3.15.2, commonmark 2.10.11, Playwright 1.65.2, GreenMail 2.1.16; `composer audit` and `npm audit` clean. |
| V03 | GitHub Actions to current majors | checkout, setup-node, setup-python, upload-artifact `@v7`, cache `@v6`. CI also tests PHP 8.6 now. |
| V03 | Node 26 LTS, Vite 8, laravel-vite-plugin 3, Guzzle 8 | Node from the official image instead of Ubuntu's Node 22; the build output is unchanged. |
| S05 | laravel/ui removed | Sign-in and password reset are the app's own code. |
| V04, 2026-12-05 | PHPUnit 13.5.1 | The one release newer than V03's check (development only). |
| V05, 2026-12-10 | Patch releases of 2026-12-10 | Laravel 13.46.0, Livewire 4.4.12, Symfony 8.2.1, Guzzle 8.6.5, PHPUnit 13.5.2, Vite 8.4.2, sass 1.109.0; Guzzle 8.6.5 also closes advisory GHSA-q8xj-qg45-4pvq (low; Z39 took the same version), the others are no security fixes. GreenMail 2.1.17 tried and held back (it garbles raw 8-bit headers in preloaded e-mails). The image rebuilt: Node 26.15.0 (security release), Ubuntu's php8.5 `8.5.4-0ubuntu1.8`. |
| V06, 2026-12-10 | Checked again | Guzzle 8.6.5 still the newest (advisory GHSA-q8xj-qg45-4pvq, low, closed by it, now noted); filp/whoops 2.19.3 → 2.19.4 (the error page in development, via Laravel's dev tools). |
| V07, 2026-12-11 | Removed | fruitcake/laravel-debugbar 4.4.5 (dev), with php-debugbar/php-debugbar and php-debugbar/symfony-bridge: the development toolbar at the bottom of each page, no longer needed (owner, 2026-12-10). |
| V08, 2026-12-13 | Two releases of 10 December | guzzlehttp/guzzle 8.6.5 → 8.7.0 (minor; came out just after V06's check), league/commonmark 2.10.11 → 2.10.12; no security fix (no advisory for the old ones), nothing else moved. |
| V09, 2026-12-16 | Symfony security releases | symfony/* 8.2.1 → **8.2.2** (console, error-handler, finder, http-foundation, http-kernel, mailer, mime, process, routing, string, translation): the advisories of 2026-12-16 (CVE-2026-149628, -149601, -149602, -149603, -149622, -149630, -150267, -151222, -151726: http-foundation, error-handler and others; fixed in 8.2.2) made CI's dependency audit fail; `composer audit` clean again. |
| V10, 2026-12-17 | Guzzle security release | guzzlehttp/guzzle 8.7.0 → **8.8.1**, guzzlehttp/psr7 3.6.1 → 3.7.0: GHSA-jxpx-53gf-mvvw (high, published 2026-12-17) failed CI's dependency audit on every PR (found on F11's, #419); the app makes no HTTP calls of its own |
| V11, 2026-12-22 | commonmark security release | league/commonmark 2.10.12 → **2.11.1**: GHSA-3jp3-hwvj-8g9p (medium, published 2026-12-22) failed CI's dependency audit on every PR (found on #437); the app's own code uses it only to build the manual. |

**Left** (each waits for its moment)

| When | What | Details |
|---|---|---|
| at the move | Build the image fresh and pull `mysql:8.4` / `nginx:stable` | `docker compose build --pull`: brings Ubuntu's newest PHP fixes and the newest 8.4.x / 1.30.x; then every few months. Already in the deployment guide. The old server (PHP 8.1, Apache 2.4.58, MariaDB 10.4, Laravel 8 code with 86 known advisories) is replaced then, not before (owner's rule of 2026-11-16); until then keep it reachable only from the internal network. |
| Q1–Q3 2027 | Laravel 14 | Expected Q1 2027; its own task, before Laravel 13's bug fixes end (Q3 2027). |
| watch | New patch releases | On 2026-12-22 eleven releases of 13–22 December are not taken yet (the 🟡 rows): none a security fix, one patch update takes them. Sass 2 and the two Pages actions are new major versions, to check on their own. Repeat the check before the move. |

**Kept on purpose** (the owner's decisions, V03)

| What | Why |
|---|---|
| PHP 8.5 in the image, not 8.6 | Ubuntu back-ports PHP 8.5's fixes until 2031; CI already proves the code on 8.6. |
| MySQL 8.4 LTS, not 9.7 | Supported to 2032; the data has just been moved. |
| markpdf (document-watermark) as the fail-over | Kept for the rare PDF the app's stamper cannot read; the only orange row left. |

## V03 (2026-12-03): the upgrades the owner asked for

The owner's answer to question 6: «keep markpdf as a backup mechanism for those rare cases … and bring everything
else to current versions». PHP 8.6 and MySQL 9.7 were offered and declined (PHP 8.5 and MySQL 8.4 LTS stay supported
for years); CI runs the tests on PHP 8.6 too, so the code is ready when the image moves.

| Component | Before | After |
|---|---|---|
| Node.js (image, CI) | Ubuntu's 22.22, npm 9.2 | **26.14** from the official image, npm 11.21 |
| Vite, laravel-vite-plugin | 7.3.8, 2.1.0 | **8.4.1, 3.2.1** |
| Guzzle (psr7, promises) | 7.16.1 (2.13, 2.6) | **8.7.0** (3.6.1, 3.2) |
| Laravel, Livewire, commonmark, Carbon … | 13.44.1, 4.4.10 … | 13.45.0, 4.4.11 … (newest patches) |
| Playwright, GreenMail | 1.63.0, 2.1.3 | 1.65.2, 2.1.16 |
| GitHub Actions | `@v4` / `@v5` | `@v7` (cache `@v6`) |
| CI PHP legs | 8.4, 8.5 | 8.4, 8.5, **8.6** |
| document-watermark (markpdf) | fallback, «candidate for removal» | **kept as the fail-over**, pin unchanged |

Details and how it was checked: [V03.md](V03.md).

## The forecast of 27 November, checked (V02, 2026-11-28)

What V01 expected Batch 10 to change, and what the release showed. Later changes: laravel/ui was removed in S05 and
Node 26 / Vite 8 / Guzzle 8 came in V03 (see above).

| Component | V01 (2026-11-27) | Forecast | Release (V02) |
|---|---|---|---|
| jQuery, Bootstrap 3, Vue, bootstrap-select, bootstrap-datepicker, jasny-bootstrap, toastr | 🔴 / 🟠 on the sign-in pages | removed | ✅ **removed** (Z01b), with `public/js`, `public/css` and the glyphicons |
| Bootstrap 3 CSS link in `viewEmail.blade.php` | 🟠 | removed or inline | ✅ **replaced by its own styles** (Z02); copies saved before keep the link |
| laravel/ui | 🟢 4.6.3 | removed | ➖ **kept**: its traits still run the sign-in and password controllers; the pages are new (Z01b) |
| yasapurnama/document-watermark | 🟠 dev-main | removed or kept | ➖ **kept** as the PDF stamp's fallback (removing it is the owner's call); its import in the old controller went (Z01a) |
| Laravel, Livewire, PhpSpreadsheet, Excel, Symfony, commonmark, monolog, tinker, PHPUnit, collision | 🟡 a patch / minor behind | newest patch releases | ✅ **all at the newest** (Z03, V02); Symfony 8.2.0 |
| PHP in the image | 🟡 rebuild pending | 8.5 with the 2026-11-19 fixes | ✅ **8.5.4-0ubuntu1.6** carries them |
| MySQL 8.4, nginx stable, GreenMail | 🟢 / 🟡 | newest 8.4.x, 1.30.x | ✅ 8.4.13, 1.30.6; GreenMail 2.1.3 (development only) |
| GitHub Actions | 🟡 | perhaps newer | ➖ unchanged (still working) |
| New features (checks, history, headers) | — | no new libraries | ✅ **none added**: built on Laravel itself |
| PHP 8.6, Laravel 14, MySQL 9.7, Node 24/26, Vite 8, Guzzle 8 | as V01 | unchanged | ✅ unchanged, as planned |

**Rows of the current column:** red 4 → **0**; orange: npm, Vite 8, laravel-vite-plugin 3, Guzzle 8 and
document-watermark remain (build tools, a major version, the fallback); the yellow package rows are green.

## What each component does

Point at a component's name in the tables above to read this as a tooltip; on a phone, tap the name to jump here.

<a id="c-operating-system"></a>**Operating system** — The system the application server runs on. Before the rebuild, production ran directly on Windows 11 through XAMPP (a bundle of Apache, PHP and MariaDB for Windows). The rebuilt app runs in a Docker container based on Ubuntu Linux, so production, development and CI all use the same system and get Ubuntu's security updates.

<a id="c-php"></a>**PHP** — The programming language the whole application is written in. Every page, every save and every e-mail goes through the PHP interpreter. Each PHP version gets two years of bug fixes and two more of security fixes; after that, holes found in it stay open.

<a id="c-php-imap"></a>**PHP IMAP** — How the app reads the mailbox for the Εισερχόμενα (inbox) page. The original used PHP's ext-imap extension, built on the old c-client library. The rebuilt app uses a PHP library that talks to the mail server directly, so no extension is needed.

<a id="c-php-extensions"></a>**PHP extensions** — Optional parts of PHP the app needs: the MySQL driver (pdo_mysql), text in Greek and other alphabets (mbstring, intl), ZIP and Office files (zip, xml), images and the stamp (gd), compressed files (bz2), and web requests (curl). They come with PHP and have the same version.

<a id="c-database"></a>**Database** — Where every protocol, user, folder, setting and assignment is stored. The old production server uses MariaDB (a MySQL offshoot shipped with XAMPP). The new stack uses MySQL 8.4, a long-term-support release; the owner's data is moved into it at deployment.

<a id="c-web-server"></a>**Web server** — The program that receives the browser's requests and hands them to PHP. Production runs Apache with PHP built in (XAMPP). The new stack uses nginx in front of PHP-FPM, PHP's own process manager.

<a id="c-node-js-build-only"></a>**Node.js (build only)** — A JavaScript runtime used only while building the image: it compiles the styles and scripts of the new pages into the files the browser downloads. Nothing runs on Node.js when the app is in use.

<a id="c-npm-build-only"></a>**npm (build only)** — Node's package installer. During the image build it installs the browser libraries listed in package-lock.json (Bootstrap, Vite and so on) at exactly the recorded versions.

<a id="c-mail-test-servers-dev-only"></a>**Mail test servers (dev only)** — Pretend mail servers for development and the browser tests. GreenMail plays the inbox the app reads; Mailpit catches the e-mails the app sends, so no real message leaves the test setup. They are not part of production.

<a id="c-laravel-framework"></a>**laravel/framework** — The framework the application is built on. It handles web addresses (routes), log-in and sessions, the database layer, e-mail, scheduled jobs, validation and security protections such as CSRF tokens. Most of the app's code is written on top of it.

<a id="c-symfony-laravel-s-base"></a>**symfony/* (Laravel's base)** — A set of components Laravel is built from: reading HTTP requests and writing responses, the router, sending e-mail (mailer), MIME types, console commands, translations. Their security fixes reach the app through Laravel.

<a id="c-livewire-livewire-alpine-js"></a>**livewire/livewire (+ Alpine)** — Makes the rebuilt pages interactive without a separate JavaScript application: forms, the list, the inbox and the settings update in place when you click or type, while the logic stays in PHP. It brings Alpine.js, a small library for behaviour inside the page.

<a id="c-laravel-ui"></a>**laravel/ui** — Laravel's older ready-made log-in, registration and password-reset screens. Its screens were replaced by the new layout (Z01b); its code still checks the sign-in and sends the password-reset e-mail.

<a id="c-laravel-tinker"></a>**laravel/tinker** — An interactive console for running PHP commands against the app (php artisan tinker). Used for maintenance and investigation, never by the web pages.

<a id="c-maatwebsite-excel"></a>**maatwebsite/excel** — Exports to Excel: the protocol book and the lists saved as .xlsx files. It sits on top of PhpSpreadsheet.

<a id="c-phpoffice-phpspreadsheet"></a>**phpoffice/phpspreadsheet** — Reads and writes spreadsheets (Excel and LibreOffice). The app uses it for the Excel exports and to show the in-app preview of attached spreadsheets.

<a id="c-phpoffice-phpword"></a>**phpoffice/phpword** — Reads and writes Word documents. The app uses it to put the protocol stamp into .docx attachments and to show the in-app preview of Word files.

<a id="c-webklex-laravel-imap-php-imap"></a>**webklex/laravel-imap + php-imap** — Connects to the mailbox over IMAP for the Εισερχόμενα page: lists the e-mails, reads their text and attachments, and marks them as read, so they can be registered as protocols.

<a id="c-zbateson-mail-mime-parser"></a>**zbateson/mail-mime-parser** — Takes a raw e-mail apart: sender, subject, text in any encoding (Greek included), and each attachment. Used when inbox e-mails are shown and registered.

<a id="c-maennchen-zipstream-php"></a>**maennchen/zipstream-php** — Writes a zip file a piece at a time, without holding it or its files on disk. The app uses it for the full backups' year archives (Z38), so an encrypted one is encrypted as it is written. It came already with phpspreadsheet; a direct requirement since Z38.

<a id="c-pragmarx-google2fa"></a>**pragmarx/google2fa** — Makes and checks the six-digit codes of a phone authenticator app (TOTP), for the optional two-step sign-in (S06). The app keeps each user's secret encrypted.

<a id="c-bacon-bacon-qr-code"></a>**bacon/bacon-qr-code** — Draws the QR code that a phone authenticator app scans when a user turns on two-step sign-in (S06), as a picture made on the server, so no outside site sees the secret.

<a id="c-yasapurnama-document-watermark"></a>**yasapurnama/document-watermark** — The original app's tool for putting the stamp on PDF files (through the markpdf program). Since R4e the app has its own PDF stamper; this library is kept only as a fallback for PDFs the new stamper cannot read.

<a id="c-guzzlehttp-guzzle-via-laravel"></a>**guzzlehttp/guzzle (via Laravel)** — An HTTP client: lets PHP code call other web services. Laravel uses it for outgoing web requests; the app itself makes few or none.

<a id="c-league-commonmark-via-laravel"></a>**league/commonmark (via Laravel)** — Turns Markdown text into HTML. Laravel uses it for its own formatted messages, for example in e-mails written in Markdown.

<a id="c-league-flysystem-via-laravel"></a>**league/flysystem (via Laravel)** — The file-storage layer behind Laravel's Storage: it saves, moves, reads and deletes the attachment files in the archive and the trash.

<a id="c-monolog-monolog"></a>**monolog/monolog** — Writes the application log (storage/logs): errors, warnings and notices, which the Αρχεία καταγραφής page shows.

<a id="c-nesbot-carbon"></a>**nesbot/carbon** — Date and time handling: protocol dates, «σήμερα / χθες / εβδομάδα» searches, retention days for the trash, and dates shown in Greek.

<a id="c-psy-psysh"></a>**psy/psysh** — The interactive shell inside laravel/tinker. Console only.

<a id="c-bootstrap"></a>**Bootstrap** — The look of the pages: layout grid, buttons, forms, menus, dialogs and tooltips. The new pages use Bootstrap 5; the old ones used Bootstrap 3.

<a id="c-bootstrap-icons"></a>**Bootstrap Icons** — The small icons on buttons and menus (trash can, paper clip, eye for the preview and so on).

<a id="c-popperjs-core"></a>**@popperjs/core** — Positions pop-ups next to the element they belong to: Bootstrap's drop-down menus, tooltips and popovers use it.

<a id="c-vite"></a>**Vite** — The build tool: it bundles and minifies the new pages' scripts and styles at image build time. It is not shipped to the browser and not used while the app runs.

<a id="c-laravel-vite-plugin"></a>**laravel-vite-plugin** — Connects Vite to Laravel, so pages load the right built files (with their version hashes) and development reloads them automatically.

<a id="c-sass"></a>**sass** — Compiles the stylesheets written in SCSS (variables, nesting) into ordinary CSS during the build.

<a id="c-jquery-inside-public-js-app-js"></a>**jQuery (inside `public/js/app.js`)** — An older JavaScript library for changing the page and sending requests; the original app's scripts were built on it. Removed in Z01b (2026-11-28): no page loads it.

<a id="c-bootstrap-3-js-css"></a>**Bootstrap 3 JS + CSS (`app.js`, `bootstrap.min.css`)** — The original app's look and its menus, dialogs and tooltips. Bootstrap 3 has had no updates since 2019.

<a id="c-vue-inside-app-js"></a>**Vue (inside `app.js`)** — A JavaScript framework bundled into the original app's script file. Removed in Z01b (2026-11-28).

<a id="c-bootstrap-select"></a>**bootstrap-select** — The original app's searchable drop-down lists (for example choosing a folder or a user).

<a id="c-bootstrap-datepicker"></a>**bootstrap-datepicker** — The original app's calendar pop-up for choosing dates.

<a id="c-jasny-bootstrap-fileinput"></a>**jasny-bootstrap (fileinput)** — The original app's file-picker fields for attachments.

<a id="c-toastr"></a>**toastr** — The original app's small pop-up notices («Αποθηκεύτηκε», errors) in the corner of the screen.

<a id="c-bootstrap-3-3-7-css-in-viewemail-blade-php"></a>**Bootstrap 3.3.7 CSS from maxcdn in `viewEmail.blade.php`** — The stylesheet link inside the HTML copy of an e-mail that the app saves when an inbox e-mail is registered. It only styles that saved copy and runs no script.

<a id="c-phpunit"></a>**PHPUnit** — Runs the automated tests of the PHP code (more than 1,000 of them) on every pull request, against a real MySQL database.

<a id="c-nunomaduro-collision"></a>**nunomaduro/collision** — Shows clear, readable error reports in the console when a command or test fails.

<a id="c-fruitcake-laravel-debugbar"></a>**fruitcake/laravel-debugbar (dev)** — A toolbar shown only in development: the database queries, timings and memory of each page. Never in production. Removed in V07 (2026-12-11, owner: no longer needed).

<a id="c-beyondcode-laravel-query-detector"></a>**beyondcode/laravel-query-detector** — Warns during development when a page runs the same database query again and again (the 'N+1' problem), which makes long lists slow.

<a id="c-fakerphp-faker"></a>**fakerphp/faker** — Generates invented test data (names, subjects, dates), so the tests and the demo never need real protocols.

<a id="c-mockery-mockery"></a>**mockery/mockery** — Lets tests replace a real service (for example the mail server) with a stand-in whose answers the test controls.

<a id="c-playwright-e2e"></a>**Playwright (`e2e/`)** — Drives a real browser through the running app (log in, register a protocol, use the inbox) and saves screenshots as evidence for each task.

<a id="c-github-actions"></a>**GitHub Actions (checkout, cache, setup-node, setup-python, upload-artifact)** — The steps GitHub runs on every pull request: check out the code, cache packages, set up PHP / Node / Python, upload test results.
## How it was checked

- `composer audit --locked` on the current lock file and on the upstream lock file (2026-11-26).
- `npm audit` in the root and in `e2e/` (0 vulnerabilities).
- Newest versions: Packagist (`repo.packagist.org/p2/…`), `npm view`, php.net, Laravel's release policy, MySQL /
  nginx / Node.js release pages, Ubuntu package lists.
- Old browser libraries: version strings in the files under `public/` and the scripts `layouts/app.blade.php` loads.
- V02 (2026-11-28): `composer audit` and `npm audit` (0), `composer outdated --direct` and `composer show -l`,
  `npm view`, the containers' own versions (`php`, `mysql --version`, `nginx -v`, `node -v`) and the PHP package's
  changelog in the image.
- No real data was used.
