# Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: manual

The manual of the electronic protocol registry, in three parts. Each part is a set of short pages, each answering
«how do I …», linked to each other. The pictures are in `img/`.

| Part | For | Start here |
|---|---|---|
| **User manual** | the office staff who register, find and print protocols, and everyone who is assigned protocols | [user/index.md](user/index.md) |
| **Administrator's manual** | the application's administrators: users, settings, folders, the stamp, the logo, the inbox's mail, backups, the old years (ΑΡΙΑΔΝΗ), the trash, checks, history, logs | [admin/index.md](admin/index.md) |
| **System operator's manual** | whoever installs, runs, updates, backs up and repairs the server | [sysops/index.md](sysops/index.md) |

## About this folder

- Everything the manual needs is inside this folder (`docs/manual/`): it can be copied anywhere (a shared drive, a
  wiki, a USB stick) and read with any Markdown viewer, or as a website by GitHub.
- The application shows both editions as web pages at `/manual/` (*Εγχειρίδιο χρήσης* on the first page), built from
  this folder by `./dev.sh artisan manual:build` into `public/manual`; after a change here, build them again and commit
  `public/manual` (a test checks it).
- The screens are in Greek; their labels are quoted exactly as they appear, in italics (*Αποθήκευση*).
- The pictures show invented demo data. They are taken by a browser test from the running application:
  `./dev.sh reset && MANUAL=1 ./dev.sh e2e manual-screens.spec.js` (on a development computer) takes them all again
  after the screens change.
- Two editions with the same pages: this one in English, and the Greek one in `el/`
  ([Ελληνική έκδοση](el/README.md)). A change is made in both. The repository's wiki shows both, generated from this
  folder.
