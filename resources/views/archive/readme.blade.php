ΑΡΧΕΙΟ ΠΡΩΤΟΚΟΛΛΟΥ {!! $year !!}{!! $organization ? ' — '.$organization : '' !!}

Αυτός ο φάκελος είναι το αρχείο του πρωτοκόλλου του έτους {!! $year !!}: {!! $m['counts']['protocols'] !!} πρωτόκολλα
και {!! $m['counts']['files'] !!} συνημμένα αρχεία. Γράφτηκε στις {!! substr($m['created_at'], 0, 10) !!} από
«{!! $application !!}» και διαβάζεται από την εφαρμογή ΑΡΙΑΔΝΗ. Είναι μόνο για ανάγνωση: μην αλλάζετε, μην
μετονομάζετε και μην προσθέτετε αρχεία εδώ.

ΧΩΡΙΣ ΚΑΜΙΑ ΕΦΑΡΜΟΓΗ
- Ανοίξτε το index.html με οποιονδήποτε φυλλομετρητή (διπλό κλικ): αναζήτηση, κάθε πρωτόκολλο και τα συνημμένα του.
- Το μητρώο ανά μήνα, για εκτύπωση: φάκελος register.
- Όλο το μητρώο σε πίνακα: register.csv (Excel, LibreOffice).
- Τα συνημμένα: φάκελος files, ανά μήνα και αριθμό πρωτοκόλλου.
- Τα δεδομένα: year.sqlite (ανοίγει π.χ. με το DB Browser for SQLite).

ΕΛΕΓΧΟΣ ΟΤΙ ΔΕΝ ΧΑΛΑΣΕ ΤΙΠΟΤΑ
Το SHA256SUMS έχει το αποτύπωμα (SHA-256) κάθε αρχείου του φακέλου.
- Linux:   cd {!! $year !!} && sha256sum -c --quiet SHA256SUMS      (τίποτα = όλα σωστά)
- macOS:   cd {!! $year !!} && shasum -a 256 -c --quiet SHA256SUMS
- Windows (PowerShell, μέσα σε αυτόν τον φάκελο):
  Get-Content SHA256SUMS | % { $h,$p = $_ -split '  ',2; if ((Get-FileHash -Algorithm SHA256 -LiteralPath $p).Hash -ne $h.ToUpper()) { "ΔΙΑΦΟΡΑ: $p" } }
  (τίποτα = όλα σωστά)

Η μορφή του φακέλου: «year package», μορφή {!! $m['format'] !!} (manifest.json).
