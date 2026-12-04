# LIC01 — The licence of the new version, and a new «Πληροφορίες» page

Date: 2026-12-04 11:10 (Greek time). Asked by the owner.

## What was asked

The owner asked for a licence model, and a statement on the about page:
- anyone may use the software as it is, and it may be passed on freely;
- no support and no requests are owed, and no liability is taken for damages;
- nobody may modify it and sell a derivative.

The owner also wanted the about page rewritten, keeping the original developers' names for the record.

The owner's answers to the questions that followed (2026-12-04):
- modification is allowed, for the modifier's own internal use only;
- the software is free for public and non-profit bodies only;
- private persons and private schools may test it, but production use needs the owner's explicit permission;
- paid services around it are forbidden unless the owner allows them in writing or by contract;
- it may be hosted only on the public sch.gr infrastructure or on a computer or server on the premises;
- the licence is in Greek;
- the courts of Heraklion have jurisdiction;
- no lawyer review for now.

### What was found

- **The original work is MIT, not GNU GPL.** The `LICENSE` file of the original repository is «MIT License, Copyright (c) 2017 Γεώργιος
  Θεοδώρου», and its `composer.json` says `MIT`. Only a sentence on its about page said «Γενική Άδεια Δημόσιας Χρήσης
  GNU», and this fork had copied that sentence.
- MIT allows the new work to carry its own, stricter licence. The one condition is that the original author's notice
  stays with the parts that came from him.
- A parallel session measured what remains of the original:
  - 5.5% of the meaningful lines (3,500 of 63,955), based on `git blame` at HEAD;
  - 60 files that are byte-identical to the original, such as the 2016 migration of `protocols`;
  - the database schema and its field names, kept on purpose for data compatibility and the way back (P02);
  - the seed data;
  - about 2,400 lines of Laravel's own skeleton, which is Laravel's MIT code, not the original author's.

## What changed

- **`LICENSE`**: replaced by «Άδεια Μη Εμπορικής Χρήσης — Ηλεκτρονικό Πρωτόκολλο», version 1.0, in Greek. It names
  both copyright holders: 2017 Γεώργιος Θεοδώρου for the original parts under MIT, and 2026 thagorastos for the rest.
  Its terms:
  - free use, production use included, by public-sector bodies and by non-profit bodies for their non-profit
    purposes;
  - private persons and private schools may test it with test data only; production use needs written permission;
  - it runs only on the sch.gr infrastructure or on a computer or server on the user's own premises that the user
    controls; any other hosting, the cloud included, needs written permission;
  - modification is allowed for internal use only, and modified versions and derivatives are never distributed;
  - unmodified, complete copies may be passed on free of charge, with `LICENSE` and `NOTICE`;
  - without written permission or a contract, no sale, no use by a business, and no paid services (hosting,
    installation, set-up, data migration, maintenance, support, training); free running on sch.gr for eligible bodies
    is allowed;
  - no support is owed;
  - the software comes «ως έχει», with liability excluded as far as the law allows (Greek law voids exclusions for
    intent and gross negligence, hence the wording);
  - third-party code and the MIT parts keep their own licences;
  - contributions give the author the right to use them under any terms;
  - the rights end automatically on any breach;
  - Greek law applies (ν. 2121/1993), and the courts of Heraklion (Κρήτη) have jurisdiction.
- **`NOTICE`** (new):
  - who holds which rights;
  - the original project, its starting point `2f06ea6`, and what remains of it;
  - the original MIT notice in full;
  - the Laravel skeleton (MIT, Taylor Otwell);
  - that libraries keep their own licences.
- **`composer.json`**: `"license": "proprietary"` (Composer's word for a licence that is not open source; was `MIT`).
  `package.json` is `"private": true` and has no licence field, so it is unchanged.
- **`resources/views/about.blade.php`** (*Πληροφορίες*), rewritten:
  - what the application is, and «Συντήρηση: thagorastos»;
  - *Άδεια χρήσης*: the licence in four lines, with links to `LICENSE` and `NOTICE` on GitHub;
  - *Αποποίηση ευθυνών* and *Υποστήριξη*;
  - *Ιστορικό*: Γεώργιος Θεοδώρου, Παναγιώτης Ζώτος and «Το Στέκι των Πληροφορικών», without e-mail addresses or job
    descriptions;
  - *Λογισμικό τρίτων*: Laravel, Livewire, Bootstrap and Bootstrap Icons, instead of the old jQuery line;
  - removed: the original author's PayPal donation button, his e-mail link and the wrong GNU sentence.
- **`App\Http\Middleware\SecurityHeaders`**: the CSP no longer allows `paypal.com` / `paypalobjects.com`. The button
  was the only reason they were allowed, so the pages now allow no other site at all.
- **README**: a short *Άδεια χρήσης* section under the feature list.
- **Manual**:
  - `sysops/install.md`: where the application may run, and who needs permission;
  - `sysops/security.md`: no outside link any more;
  - `user/sign-in.md`: *Πληροφορίες* also shows the licence.
- **Guides**: BRANDING.md (the about page) and USERS-AND-ACCESS.md (the CSP).

## How it was verified

- PHPUnit: the new `tests/Feature/LicenceTest.php` checks:
  - both copyright lines and the key terms in `LICENSE`;
  - the whole MIT notice in `NOTICE`;
  - `composer.json`;
  - the about page: the licence, the history with both names, the links, and no GNU, `mailto:` or PayPal.

  `SecurityHeadersTest` now asserts that the CSP and the page have no PayPal. Before, it asserted the opposite, because
  the button was there. `WelcomePageTest` still checks that the page is open to visitors and names the original
  developers. `ModernLayoutTest` looks for the page's new heading *Άδεια χρήσης*, because the old one, «Ομάδα
  δημιουργίας», is gone.

  The full suite on MySQL passes: 1,050 tests.
- Browser: `e2e/tests/welcome.spec.js`, test «LIC01 Πληροφορίες: the licence, the disclaimer and the history»;
  screenshot [lic01-about.png](img/LIC01/lic01-about.png).
  - All 8 tests of `welcome.spec.js` pass, and so does `modern-layout.spec.js`.
  - In the cloud sandbox, `security-headers.spec.js` «no page breaks the page rule» could not run through. Its click on
    a list row landed on the Από / Προς link of that sandbox's demo data, before the check of the CSP was reached. The
    change only removes PayPal from the allowed sites, and no page loads anything from it any more. CI runs the spec on
    fresh data.
- Manual: text only (three pages); no picture shows the about page.

## Owner actions

- **Send the e-mail to Γεώργιο Θεοδώρου** (drafted in the session; you send it yourself): it tells him about the new
  version, the wording of the credit, and asks him to confirm that MIT is the licence of his work.
- **What the new licence does not reach**:
  - copies of this repository taken before this change were published with a `LICENSE` file that said MIT;
  - the original author's own parts stay MIT for everyone;
  - GitHub's terms let anyone view and fork a public repository on GitHub.

  The licence binds new versions from 2026-12-04 on.
- **GitHub will show the licence as «Other»**: it no longer recognises a standard licence. This is expected for a
  licence that is not open source. Don't describe the project as «ανοιχτού κώδικα» or «ελεύθερο λογισμικό» from now on.
- **A lawyer's review** (Greek copyright law, ν. 2121/1993): not now (owner, 2026-12-04). Worth it before granting
  written permissions or enforcing the terms.
- Written permissions (private schools in production, other hosting, paid services) are given by you case by case.
  Keep a copy of each.
