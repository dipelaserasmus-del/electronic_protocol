# Η πρώτη σελίδα και το λογότυπο (first page, logo and banner)

Last update: 2026-12-15 13:54 (the Latin names Theseus and Ariadne, and the LAN addresses, owner); 2026-12-13 10:43 (W06: the manual and the installed version on the about page); 2026-12-06 17:24 (TH02: the name in the licence, the e-mails, MAIL_FROM_NAME and the operator's output; TH01: the name ΘΗΣΕΑΣ, the ship behind the form and on the about page, no credit line; LIC01: the about page rewritten with the licence; Z16: R6n's move into Ρυθμίσεις recorded in this stamp; R6n: the upload page is a section of Ρυθμίσεις; W03: the administrator's own pictures; W02: Πληροφορίες open to all, the manual link; W01)

The first page of the application **is** the sign-in page: the office's banner (logo and lettering), right under it the
sign-in form, and at the bottom *Πληροφορίες* (the about page, open to every visitor since W02) and *Εγχειρίδιο χρήσης*
(the manual's web pages once they are built: [MANUAL-HTML.md](MANUAL-HTML.md); «σύντομα» until then). After signing in,
the office's logo is at the top left of every page, before the application's name. Both are optional: *Ρυθμίσεις →
Υπηρεσία/Οργανισμός → Λογότυπο και banner της υπηρεσίας* (on by default). An administrator puts the office's own
pictures in *Ρυθμίσεις → Λογότυπο και banner* (W03; R6n: a section of the settings, after *Υπηρεσία/Οργανισμός*); the page says what pictures are needed.

- [For users](#for-users)
- [For developers and AI assistants](#for-developers-and-ai-assistants)

## For users

- Open the application's address: the form is there at once (before W01 a picture with a link *Είσοδος* led to a
  second page). `/login` shows the same page.
- A signed-in user who opens the address goes straight on to their home page.
- Own pictures: *Ρυθμίσεις → Λογότυπο και banner*: logo square, best 512 × 512 (at least 144); banner a strip
  3:1–8:1, best 2000 × 400 (at least 1200 wide); PNG / JPG / WEBP up to 5 MB and 6000 × 6000; *Επαναφορά της
  αρχικής* per picture. Manual: [Logo and banner](manual/admin/branding.md).
- Manual: [Signing in and out](manual/user/sign-in.md), [The screen](manual/user/the-screen.md),
  [Settings](manual/admin/settings.md).

## For developers and AI assistants

### Where the code is

| What | Where |
|---|---|
| The first page = sign-in form | `resources/views/welcome.blade.php` (own HTML page, only `app.scss`: no JavaScript, no Livewire) |
| Routes | `routes/web.php`: `GET /` and `GET login` → `LoginController::showLoginForm` (its `guest` middleware sends a signed-in user to `Navigation::landing()`) |
| The setting | `App\Support\Branding::showLogo()` (`showLogo`, never stored = on); `SettingsCatalog` (`'default' => '1'`) |
| The logo in the top bar | `resources/views/components/brand-logo.blade.php`, used in `layouts/modern.blade.php` (also the other sign-in pages: register, forgotten / reset password) |
| Styles | `resources/modern/app.scss`, the `W01` block (`.welcome*`, `.brand-logo`) |
| The pictures | `public/images/brand/` (the application's own); W03: `storage/app/brand/` (the administrator's own) |
| W03: the upload page, R6n: the section `/settings?section=branding` (`/branding` redirects there) | `app/Livewire/BrandingPage.php`, `resources/views/livewire/branding-page.blade.php` (administrators: `boot()` checks the role), drawn by `SettingsPage` (`SettingsCatalog::PAGES`) |
| W03: checking and making the files | `app/Services/Branding/BrandImages.php` (`problem()`, `preview()`, `store()`, `reset()`) |
| W03: which file a page uses | `App\Support\Branding::asset()` / `own()` / `bannerSize()`; settings rows `brandLogo`, `brandBanner` (JSON: version, the banner's size and paper colour; empty = the application's own) |
| W03: serving them | `GET /brand/{file}` → `app/Http/Controllers/BrandImageController.php` (public, only the known names, `Cache-Control: immutable`, the version in `?v=`) |

### The name and the ship (TH01)

The application is «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ» (owner, 2026-12-06); the short name «Ηλ. Πρωτόκολλο ΘΗΣΕΑΣ» is
`APP_NAME` (`config('app.name')`: the top bar, titles), which each installation's `.env` sets (with its own tag, e.g.
«(DEV)»). Its emblem is the ship of Theseus, `resources/modern/img/theseus-ship.svg` (one colour, 9 KB, referenced
only from `app.scss`, so Vite gives it a hashed name): `#welcome-ship` inside `.welcome-card-wrap` on the first page
(centred on the form, up to 1080 px wide, opacity .2; below 768 px under the form), `#about-ship` on *Πληροφορίες*.
It is the application's, not the office's: the administrator's pictures (W03) do not replace it. The form
(`.welcome-card`) is half see-through with a 1 px blur so that the sail shows; a stronger blur or more white hides it.
The ship takes no room (`position: absolute`, `.welcome { overflow: hidden }`): the four-sizes rule below holds.
Not renamed: sentences about the office's registry (the receipts and their e-mails) and the `application` value in
backup manifests. TH02: `LICENSE`, `NOTICE` and the about page's licence sentence, the application's own e-mails,
`MAIL_FROM_NAME` in the templates and the first line of the operator's output files carry the new name (`LicenceTest`);
the original work is always «Ηλεκτρονικό Πρωτόκολλο» του Γεωργίου Θεοδώρου.
The first page has no credit line («GΘ © Laravel» removed); *Πληροφορίες → Συντήρηση* links to the maintainer's two
GitHub profiles (`#about-maintainer`).

### The names in Latin letters (owner, 2026-12-15)

Where Greek letters cannot go (network addresses, file and folder names, identifiers), the two applications are
**Theseus** (ΘΗΣΕΑΣ) and **Ariadne** (ΑΡΙΑΔΝΗ): the English spellings of the myth, which keep the pair recognisable
(*Theseus and Ariadne*), not the ELOT 743 transliteration (*Thiseas*, *Ariadni*). The code already says `ariadne`
(`ARIADNE_INTERNAL_URL`, `ariadne:check`, the repository) and `theseus-ship.svg`. On screens, in e-mails and in the
manual the names stay Greek. The LAN addresses are `theseus.protokollo.local` and `ariadne.protokollo.local`
(task P20, [BACKLOG.md](plan/BACKLOG.md#the-lan-names-owner-2026-12-15-p20)).

### The pictures (and how they were made)

All WebP, made from the owner's originals (round logo 1654×1654 PNG, banner 2000×400 PNG; the originals are not in
the repository):

| File | Size | Used |
|---|---|---|
| `logo-48.webp`, `logo-96.webp`, `logo-144.webp` | ~3 / 10 / 17 KB | the top bar (42 px; 32–34 px on phones): `srcset`, the browser takes the one for its pixel density |
| `banner-640.webp`, `banner-1200.webp`, `banner-2000.webp` | ~13 / 28 / 55 KB | the first page: `srcset` + `sizes`, preloaded (`<link rel=preload imagesrcset>`, `fetchpriority=high`) |
| `background.webp` | ~3 KB | the first page's background: the banner's paper with the logo and the letters filled in from the paper around them, blurred, stretched to 1000×600 and `cover`ed over the page |

To use another office's pictures: *Ρυθμίσεις → Λογότυπο και banner* (W03) makes the same files from one upload
each, under `storage/app/brand/` (kept by backups of `storage/app` and across updates; `public/` is never written).
The logo: centred on a transparent square, 48 / 96 / 144 px. The banner: 640 / 1200 / 2000 px wide, its own height;
`background.webp` is a gradient from the colour of its left edge to that of its right edge (transparent parts count as
white), and the page's colour is their average. The uploaded file is not kept. The banner is drawn with `mix-blend-mode: darken` and edges
faded by a CSS mask, so a banner on a light background melts into the page's background.

### The rules the code keeps

- The form's fields, names and ids are those of the old login page (`#login-form`, `username`, `password`, `remember`,
  `#login-forgot`, `#login-register`): e2e helpers and tests sign in through them.
- The first page fits in the window without scrolling at 1440×900, 1280×720, 820×1180 and 390×844 (e2e
  `welcome.spec.js`).
- Width and height are given on every picture: nothing moves while they load.
- `tests/Feature/WelcomePageTest.php` keeps every picture under a size limit.
- W03: a picture is checked by its content (`getimagesize`, then GD must decode it all: a damaged file with an intact
  header is refused too, review of W03), not its name: PNG / JPG / WEBP only (no SVG: it could
  carry scripts), at most 5 MB and 36 megapixels (GD's memory); refused with the reason under the field, never stored.
- W03: `/brand/{file}` serves only the seven known names (the route's pattern); nothing else under `storage/app`.
- W03: Livewire's temporary preview links stay off (`config/livewire.php`): the preview is a small WebP made on the
  server, as a `data:` address.
- W03: a change of picture is a settings row change, so the audit log records who did it.
- W03: a settings row without its files (a database restored elsewhere) counts as none: the application's own pictures.

### Before changing it

- The manual's pictures show the top bar on almost every page: retake them (`MANUAL=1 ./dev.sh e2e manual-screens.spec.js`).
- W02 (owner, 2026-12-01): `#welcome-about` opens `/about` (`ProtocolController::about`, no sign-in; a visitor gets a
  «← Είσοδος» button back). LIC01 (owner, 2026-12-04): its text is the new version's: what it is, *Άδεια χρήσης*
  (the summary of `LICENSE`, links to `LICENSE` / `NOTICE` on GitHub), *Αποποίηση ευθυνών*, *Υποστήριξη*, *Ιστορικό*
  (the original developers stay named, without e-mail addresses), *Λογισμικό τρίτων*; no donation button
  (`LicenceTest`). A change to the licence changes `LICENSE`, this page, the README section and `LicenceTest` together.
  `#welcome-manual` links to `public/manual/index.html` once `manual:build` has run (`App\Support\Manual::url()`).
- W06 (owner, 2026-12-13): the about page links to the manual too (`#about-manual`, same `Manual::url()`), and tells
  **signed-in users only** the installed version (`#about-version`, `AppVersion::label()`): the date and short id of the
  last commit, as `./ops.sh update` prints them. Nothing to bump at a release. `AppVersion::commit()` is also the
  backups' (manifest): it stays the full id. Without git's answer the id alone; without a readable `.git` no line.

### Tests

- W06: `tests/Feature/AboutPageTest.php`; `e2e/tests/welcome.spec.js` (W06).
- `tests/Feature/WelcomePageTest.php`, `tests/Feature/SignInPagesTest.php`, `RouteAccessTest` (the snapshot: `GET /`
  has `guest`; W03: `GET brand/{file}` public).
- W03: `tests/Feature/BrandingTest.php` (administrators only, the files and their sizes, served to everyone, refused
  pictures with the reason, restore); `e2e/tests/branding.spec.js` (invented pictures in `e2e/fixtures/brand/`).
- `e2e/tests/welcome.spec.js` (four screen sizes, signing in, the logo, the setting off); TH01: the ship behind the form and on the about page, the name, no credit line, `e2e/tests/sign-in.spec.js`.
