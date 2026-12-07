# Old years (ΑΡΙΑΔΝΗ)

After some years, a protocol year is no longer used every day, but it must still be searched, opened and printed.
Such years are kept in the **archive**: a folder on another disk, read by a separate application, **ΑΡΙΑΔΝΗ**, which
only reads. Each year becomes a **package**: a folder with all its protocols, their attached files, their history,
and pages that open with **no application at all**.

This page writes the packages. Nothing is removed from the application here: a year stays in it exactly as it was.

## Open the page

1. Click your name at the top right, then *Διαχείριση → Παλαιά έτη (ΑΡΙΑΔΝΗ)*.
2. The page shows the archive folder, whether it is available, and its free space. Then one row per year: how many
   protocols and files it has, and its package in the archive, if it has one.

![The page «Παλαιά έτη (ΑΡΙΑΔΝΗ)»](../img/admin-old-years.png)

If the page says that the archive folder does not exist or cannot be written, ask the system operator: the folder is
set on the server ([the system operator's page](../sysops/old-years-archive.md)).

## Write the package of a year

1. In the row of the year, click *Δημιουργία πακέτου*. Only years that have closed (before the year in use) have it.
2. The row says *Σε αναμονή*, then *Γράφεται* with its progress. A year of about 72 GB takes hours; you can close the
   page: the package is written in the background.
3. When it is ready, the row says *Πακέτο ✓*, with the date, the number of protocols and files, and the folder of the
   package.

While a package is written, no full backup is made; the backup is made right after it.

Before a package is put in its place, every file of it is read again from the archive's disk and compared. If anything
is wrong, the row says *Απέτυχε* and why, and nothing is left in the archive.

If someone registers or changes a protocol of that year while its package is written, the package fails with
«άλλαξε όσο γραφόταν»: click *Δημιουργία πακέτου* again.

### Files that were already missing

A protocol may list a file that the application no longer had (lost before, for example on the old server). The
package says so: «N αρχεία έλειπαν ήδη από την εφαρμογή». They are named on the protocol's page in the package. The
package is written anyway.

## Write it again

*Νέο πακέτο* writes the year again (for example after a correction in that year). The old package stays in its place
until the new one is complete and checked; then the new one replaces it.

## Check a package

*Έλεγχος* reads every file of the package again in the archive folder and compares it with the list of the package.
The row says when it was checked, or what is wrong (a changed or missing file).

## Cancel

*Ακύρωση* stops a package waiting or being written. Nothing is left in the archive folder.

## Look at a package without any application

Open the year's folder in the archive and double-click `index.html`. It opens in the browser, from the disk:

- search by number, words, dates and folder (accents and capitals do not matter);
- each protocol's page with its fields, its files and its history;
- the register month by month, for printing;
- the whole register as `register.csv`, for Excel.

The folder `README.txt` (in Greek) explains the same, and how to check that nothing in the folder has changed.

## Keep the archive safe

The archive folder is **not encrypted**: keep it where only the office can reach it, like the backups, and keep a
**second copy** on another disk.

## ΑΡΙΑΔΝΗ

Once a year's package is in the archive, **ΑΡΙΑΔΝΗ** shows it to everyone in the office: search in all the years,
each protocol with its files, the register by month, printing; read-only, with no sign-in. It is a separate
application, installed by the system operator next to this one. Its manual, for its users, for you (the archive's
state, its safety) and for the system operator:
[ΑΡΙΑΔΝΗ's manual](https://github.com/dipelaserasmus-del/ariadne/blob/master/docs/manual/README.md).

## What comes next

Removing a year from this application once its package is proven is the next step of this feature; this page will
say how. The application is already prepared for it: a year moved to the archive disappears from every list, search,
print, trash and history page, nothing of it can be registered or changed, its numbers lead to ΑΡΙΑΔΝΗ (set its
address in [Ρυθμίσεις → Αρχείο παλαιών ετών](settings.md#archive)), and no restore of an older backup brings it back
([Backups](backups.md#years-in-the-archive)).
