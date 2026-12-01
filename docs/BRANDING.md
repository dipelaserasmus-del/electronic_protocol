# Η πρώτη σελίδα και το λογότυπο (first page, logo and banner)

Last update: 2026-12-01 12:34 (W02: Πληροφορίες open to all, the manual link; W01)

The first page of the application **is** the sign-in page: the office's banner (logo and lettering), right under it the
sign-in form, and at the bottom *Πληροφορίες* (the about page, open to every visitor since W02) and *Εγχειρίδιο χρήσης*
(the manual's web pages once they are built: [MANUAL-HTML.md](MANUAL-HTML.md); «σύντομα» until then). After signing in,
the office's logo is at the top left of every page, before the application's name. Both are optional: *Ρυθμίσεις →
Υπηρεσία/Οργανισμός → Λογότυπο και banner της υπηρεσίας* (on by default).

- [For users](#for-users)
- [For developers and AI assistants](#for-developers-and-ai-assistants)

## For users

- Open the application's address: the form is there at once (before W01 a picture with a link *Είσοδος* led to a
  second page). `/login` shows the same page.
- A signed-in user who opens the address goes straight on to their home page.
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
| The pictures | `public/images/brand/` |

### The pictures (and how they were made)

All WebP, made from the owner's originals (round logo 1654×1654 PNG, banner 2000×400 PNG; the originals are not in
the repository):

| File | Size | Used |
|---|---|---|
| `logo-48.webp`, `logo-96.webp`, `logo-144.webp` | ~3 / 10 / 17 KB | the top bar (42 px; 32–34 px on phones): `srcset`, the browser takes the one for its pixel density |
| `banner-640.webp`, `banner-1200.webp`, `banner-2000.webp` | ~13 / 28 / 55 KB | the first page: `srcset` + `sizes`, preloaded (`<link rel=preload imagesrcset>`, `fetchpriority=high`) |
| `background.webp` | ~3 KB | the first page's background: the banner's paper with the logo and the letters filled in from the paper around them, blurred, stretched to 1000×600 and `cover`ed over the page |

To use another office's pictures: replace these files with the same names and sizes (a 5:1 banner, a square logo
with a transparent background), or turn the setting off. The banner is drawn with `mix-blend-mode: darken` and edges
faded by a CSS mask, so a banner on a light background melts into the page's background.

### The rules the code keeps

- The form's fields, names and ids are those of the old login page (`#login-form`, `username`, `password`, `remember`,
  `#login-forgot`, `#login-register`): e2e helpers and tests sign in through them.
- The first page fits in the window without scrolling at 1440×900, 1280×720, 820×1180 and 390×844 (e2e
  `welcome.spec.js`).
- Width and height are given on every picture: nothing moves while they load.
- `tests/Feature/WelcomePageTest.php` keeps every picture under a size limit.

### Before changing it

- The manual's pictures show the top bar on almost every page: retake them (`MANUAL=1 ./dev.sh e2e manual-screens.spec.js`).
- W02 (owner, 2026-12-01): `#welcome-about` opens `/about` (`ProtocolController::about`, no sign-in; a visitor gets a
  «← Είσοδος» button back); its text keeps the original developers' names and will be brought up to date later.
  `#welcome-manual` links to `public/manual/index.html` once `manual:build` has run (`App\Support\Manual::url()`).

### Tests

- `tests/Feature/WelcomePageTest.php`, `tests/Feature/SignInPagesTest.php`, `RouteAccessTest` (the snapshot: `GET /`
  has `guest`).
- `e2e/tests/welcome.spec.js` (four screen sizes, signing in, the logo, the setting off), `e2e/tests/sign-in.spec.js`.
