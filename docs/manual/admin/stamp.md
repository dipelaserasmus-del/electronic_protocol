# The file stamp

The section *Έντυπη σφραγίδα* of *Ρυθμίσεις* is where you design the stamp that the application puts on attached files: the protocol
number, the date and your office's name.

Open *Ρυθμίσεις* from the user menu, then *Έντυπη σφραγίδα* on the left, under *Συνημμένα*. Only administrators see
it.

![Ρυθμίσεις → Έντυπη σφραγίδα, with the preview on the right](../img/admin-stamp.png)

## How the stamp works

- The stamp is a drawing on the page, like a rubber stamp. It is not a digital signature.
- The application puts the stamp on a **copy** of the file each time a user opens, downloads or prints it. **The stored
  file never changes.** Users can always get the original file.
- If you change the design, every file shows the new stamp from the next time it is opened. If a protocol's number or
  date changes, its files show the new values.
- The stamp is put on attachments of protocols in these formats: PDF, Word (docx), OpenDocument (odt), and pictures
  JPG and PNG. It is not put on other formats, on encrypted PDFs, on very large pictures (over 30 megapixels), or on
  the file of a registered e-mail.
- Files saved by the old version of the application already have a stamp inside them. They are shown as they are,
  with the note «Η σφραγίδα είναι μέσα στο αρχείο», and do not get a second stamp.

## The stamp on receipt e-mails

A receipt sent by e-mail shows the stamp, with the protocol's number and date, in its *Σφραγίδα* box, once the stamp
is set up: you have saved a design here, or *Ηλεκτρονική-έντυπη σφραγίδα στα συνημμένα* is on. Until then the box
stays empty. See [Printing](../user/printing.md#send-the-receipt-by-e-mail).

## Who sees the stamp («Με σφραγίδα»)

Every user has a button *Με σφραγίδα* (a rubber stamp, purple when on): in the attachments of the protocol form, in
the Inbox, and in the preview window of a file. An e-mail's attachments in the Inbox show the button greyed out until the e-mail is registered: the
stamp needs the protocol number (tooltip «Η σφραγίδα θα είναι διαθέσιμη αφού αποδοθεί αριθμός πρωτοκόλλου.»).

- On: files open, download and print with the stamp.
- Off: files open as they were stored.

Each user's choice is kept with the user's account. Users who never touched the switch follow the setting
*Ηλεκτρονική-έντυπη σφραγίδα στα συνημμένα (αρχική επιλογή)* in *Ρυθμίσεις* → *Συνημμένα*. See
[Settings](settings.md).

In the preview window, a user can also move the stamp on one file when it hides something (top left, centre, right),
and choose a see-through or a white stamp for that file. This applies to that file only, for everyone; readers
(*Αναγνώστης*) cannot do it.

## Design the stamp

The preview on the right changes while you type. It shows the stamp with example values and its place on an A4 page.
Nothing is saved until you click *Αποθήκευση*.

### Γενικά

- *Πλάτος (mm)*: the width of the stamp, from 20 to 120 mm.
- *Χρώμα*: the colour of the text and the frame.
- *Απόσταση γραμμών (mm)*: the space between lines.
- *Πλαίσιο γύρω από τη σφραγίδα*: a frame around the stamp.

### Έμβλημα

An emblem (for example the Greek coat of arms) can go at the top centre of the stamp.

1. Under *Εικόνα* (*Αλλαγή εικόνας* once there is one), choose a picture: PNG, JPG or WEBP, up to 5 MB and about
   36 megapixels (6000 × 6000). A picture with more pixels, or one that cannot be read, is refused with
   «Η εικόνα δεν διαβάζεται ή είναι πολύ μεγάλη (έως 6000 × 6000).» A high-resolution PNG with a transparent
   background looks best.
2. Set its *Ύψος (mm)*.
3. *Εμφάνιση εμβλήματος* shows or hides it. *Στο χρώμα της σφραγίδας* paints it in the colour of the stamp.
4. *Αφαίρεση* removes the picture.

### Γραμμές

Each line of the stamp has a text and its own look. Click *Γραμμή* to add a line, and use the arrows to move a line
up or down, or the × to delete it. A stamp can have up to 12 lines.

In the text, these fields are replaced by the protocol's values:

| Field | Becomes |
|---|---|
| `{αριθμός}` | the protocol number |
| `{ημερομηνία}` | the protocol date |
| `{έτος}` | the protocol year |
| `{υπηρεσία}` | the name in *Όνομα υπηρεσίας / σχολείου* (in *Ρυθμίσεις*) |

For each line:

- *Μέγεθος (pt)*: the size of the letters.
- *Στοίχιση*: *Αριστερά*, *Κέντρο* or *Δεξιά*.
- *Αραίωση (%)*: more space between the letters.
- *Πλάτος (%)*: narrower letters, to fit a long text.
- *Έντονα*: bold letters.
- *Με τελείες*: the label on the left and the value on a dotted line up to the end, for example
  `ΑΡΙΘΜ. ΠΡΩΤ. {αριθμός}`.

### Θέση στη σελίδα

- *Γωνία*: *Πάνω δεξιά*, *Πάνω αριστερά*, *Κάτω δεξιά* or *Κάτω αριστερά*.
- *Από το πλάι (mm)* and *Από πάνω (mm)* (or *Από κάτω (mm)*): the distance from the edges of the page.
- *Μόνο στην πρώτη σελίδα*: on, the stamp is put only on the first page; off, on every page.

## Save, or go back to the start

- Click *Αποθήκευση* to save the design. From then on every file shows the new stamp.
- *Αρχική σφραγίδα* puts back the application's original design. It is saved only when you click *Αποθήκευση*.

Each saved change is recorded in [Action history](history.md).

## Check the result

1. Open a protocol that has a PDF file.
2. Open the file in the preview window, with *Με σφραγίδα* on.
3. Check the text, the size and the place of the stamp. If needed, change the design and save again.

## See also

- [Settings](settings.md): the starting choice of *Με σφραγίδα* and the office's name.
- [User manual](../user/index.md): opening and printing files.
- [Administrator's manual](index.md)
