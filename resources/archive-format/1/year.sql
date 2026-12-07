-- Year package, format 1: the tables of year.sqlite (AR00; the spec: docs/ARCHIVE-PACKAGE.md).
-- One protocol year, self-contained: every name is written in (no ids of the application that wrote it).
-- Dates are text 'YYYY-MM-DD', times 'YYYY-MM-DDTHH:MM:SS+HH:MM' (Europe/Athens offset); empty = NULL.
-- Readers open it read-only and immutable (file:year.sqlite?mode=ro&immutable=1) and never write to it.

PRAGMA user_version = 1;    -- the format

-- The package itself: format, year, created_at, application, version, organization (copies of manifest.json).
CREATE TABLE package (
    key   TEXT PRIMARY KEY,
    value TEXT
);

-- The columns of the register in their order, with their Greek labels: what any reader shows as headings.
CREATE TABLE columns (
    position INTEGER PRIMARY KEY,
    name     TEXT NOT NULL UNIQUE,     -- a column of protocols
    label    TEXT NOT NULL             -- e.g. 'Αρ. πρωτοκόλλου'
);

-- The register: one row per protocol of the year (the protocols that existed when the package was written).
CREATE TABLE protocols (
    number         INTEGER PRIMARY KEY,   -- Αρ. πρωτοκόλλου (unique within the year)
    date           TEXT,                  -- Ημ/νία πρωτοκόλλου
    folder         TEXT,                  -- Φάκελος (a code of folders.code, as typed)
    subject        TEXT,                  -- Θέμα
    in_number      TEXT,                  -- Αρ. εισερχομένου
    in_date        TEXT,                  -- Ημ/νία εισερχομένου
    in_place       TEXT,                  -- Τόπος έκδοσης
    in_authority   TEXT,                  -- Αρχή έκδοσης
    recipient      TEXT,                  -- Παραλήπτης
    in_summary     TEXT,                  -- Περίληψη εισερχομένου
    due_date       TEXT,                  -- Διεκπεραίωση έως
    out_date       TEXT,                  -- Ημ/νία εξερχομένου
    out_to         TEXT,                  -- Απευθύνεται
    out_summary    TEXT,                  -- Περίληψη εξερχομένου
    done_date      TEXT,                  -- Διεκπεραιώθηκε την
    related        TEXT,                  -- Σχετικοί αριθμοί (as typed; may name other years)
    keywords       TEXT,                  -- Λέξεις κλειδιά
    remarks        TEXT,                  -- Παρατηρήσεις
    handlers       TEXT,                  -- Διεκπεραίωση (χρήστες): names, ', ' between them
    informed       TEXT,                  -- Ενημέρωση (χρήστες): names, ', ' between them
    registered_by  TEXT,                  -- Καταχωρίστηκε από (name)
    registered_at  TEXT,                  -- Καταχωρίστηκε
    changed_at     TEXT,                  -- Τελευταία αλλαγή
    ada            TEXT,                  -- ΑΔΑ of its attachments, ', ' between them
    page           TEXT NOT NULL,         -- its page in the package: 'protocols/00123.html'
    search         TEXT NOT NULL          -- every text column above, folded (see the spec: fold) and joined by ' '
);
CREATE INDEX protocols_date ON protocols (date);
CREATE INDEX protocols_folder ON protocols (folder);

-- Full-text search over protocols.search (already folded: the tokenizer must not fold again).
CREATE VIRTUAL TABLE protocols_fts USING fts5 (
    search,
    content = 'protocols',
    content_rowid = 'number',
    tokenize = 'unicode61 remove_diacritics 0'
);

-- Who handled or was informed of each protocol (the names also in protocols.handlers / informed).
CREATE TABLE assignments (
    number INTEGER NOT NULL REFERENCES protocols (number),
    user   TEXT NOT NULL,               -- name
    type   TEXT NOT NULL CHECK (type IN ('handle', 'inform'))
);
CREATE INDEX assignments_number ON assignments (number);

-- Every file of the year: the protocols' attachments, also those in the trash (deleted_at set) and those of deleted
-- protocols (number NULL, deleted_protocol set). The file itself is at path, inside the package.
CREATE TABLE attachments (
    id               INTEGER PRIMARY KEY,   -- order of the package, not of the application
    number           INTEGER REFERENCES protocols (number),
    deleted_protocol INTEGER REFERENCES deleted_protocols (id),
    name             TEXT NOT NULL,         -- the name the users saw (any characters)
    path             TEXT NOT NULL UNIQUE,  -- 'files/2019-03/00123/1-name.pdf' (safe for Windows)
    mime             TEXT,
    size             INTEGER NOT NULL,
    sha256           TEXT NOT NULL,
    ada              TEXT,
    added_at         TEXT,
    deleted_at       TEXT,                  -- in the trash since (NULL: a live attachment)
    deleted_by       TEXT,                  -- name
    keep             TEXT,                  -- how long it is kept (the folder's rule, as written)
    expires          TEXT
);
CREATE INDEX attachments_number ON attachments (number);

-- Attachments the application lists but whose file was already gone when the package was written (lost before; the
-- package says so instead of failing the year or hiding it).
CREATE TABLE missing_files (
    number           INTEGER,
    deleted_protocol INTEGER,
    name             TEXT NOT NULL,
    added_at         TEXT,
    deleted_at       TEXT
);

-- Protocols of the year deleted before the package was written (the trash of protocols): what they were.
CREATE TABLE deleted_protocols (
    id         INTEGER PRIMARY KEY,
    number     INTEGER NOT NULL,          -- its number then (may have been given again to another protocol)
    date       TEXT,
    subject    TEXT,
    folder     TEXT,
    registered_by TEXT,
    deleted_by TEXT,
    deleted_at TEXT,
    data       TEXT                       -- JSON: every field it had, labels as in columns
);

-- The history of the year's protocols (who did what, when). No IP addresses.
CREATE TABLE history (
    id      INTEGER PRIMARY KEY,
    at      TEXT NOT NULL,
    user    TEXT,                         -- name (or username when the user no longer exists)
    action  TEXT NOT NULL,                -- e.g. 'protocol.created', 'protocol.updated', 'attachment.trashed'
    label   TEXT NOT NULL,                -- the same in Greek, as the application showed it: 'Πρωτόκολλο: Αλλαγή'
    number  INTEGER,                      -- the protocol's number, when it is about one
    deleted_protocol INTEGER,             -- set when it is about a deleted protocol (deleted_protocols.id): its number
                                          -- may have been given again to a live protocol of the year
    changes TEXT,                         -- JSON
    context TEXT                          -- JSON
);
CREATE INDEX history_number ON history (number);

-- The folders (Φάκελοι) as they were when the package was written.
CREATE TABLE folders (
    code        TEXT PRIMARY KEY,         -- e.g. 'Φ.2.1'
    description TEXT,
    keep_years  INTEGER,                  -- how many years its documents are kept (NULL: for ever)
    keep_text   TEXT,
    remarks     TEXT
);

-- The users named in the package (names only: no e-mails, no passwords).
CREATE TABLE users (
    name     TEXT PRIMARY KEY,
    username TEXT
);
