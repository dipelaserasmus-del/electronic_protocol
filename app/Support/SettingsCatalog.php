<?php

namespace App\Support;

use App\Models\Config;

/**
 * R6c: every setting of "Ρυθμίσεις" in one place: its group, label, help, kind and validation. The page
 * (App\Livewire\SettingsPage) is drawn from this list and saves only these keys (the old page saved whatever was posted).
 *
 * Kinds: text, int, bool (stored "1" / "0"), select (options value => label), color, url. A13: an int with 'unit' => <key>
 * has that select beside it (the select's own definition says 'inline': it is not drawn on its own); 'unitMax' => [unit => max]
 * is the largest number in each unit (R1z: the edit time limit in λεπτά / ώρες / ημέρες the same way).
 * Settings the rebuilt pages no longer read are not shown (searchField1–3, showUserInfo,
 * allowListValuesMatchingInput: see the migration 2026_11_19_000002; wideListProtocol was read only by the old
 * layout, removed in Z01b). R6d (owner, 2026-11-19) also hides updatesAutoCheck (nothing checks for updates since B07),
 * protocolArrowStep (no screen moves by more than 1) and safeNewProtocolNum (the number is always given on
 * save: ProtocolWriter); their stored values stay untouched.
 *
 * What each setting really does (for the manual and for whoever changes one): docs/SETTINGS.md (R6m). Keep it true.
 */
final class SettingsCatalog
{
    /**
     * Each setting: label, kind, rules, 'help' (the line under it) and 'more' (the fuller explanation of its ⓘ:
     * what it does, the default, an example, related settings). 'box' puts settings that work together in one
     * frame; the group's 'boxes' give its title and the line that says how they combine (R6d).
     *
     * R6f (owner, 2026-11-25): grouped as GitHub's settings: SECTIONS says which section (and heading) each setting is in;
     * this list keeps each setting's text and rules (its own groups are only how it was written).
     */
    private static function definitions(): array
    {
        // R6m (owner, 2026-11-27): the owner's texts and grouping from the settings planner (docs/reports/R6m.md)
        return [
            'office' => ['title' => 'Υπηρεσία/Οργανισμός', 'icon' => 'building', 'settings' => [
                'ipiresiasName' => ['label' => 'Όνομα υπηρεσίας / σχολείου', 'kind' => 'text', 'rules' => ['required', 'string', 'max:255'],
                    'help' => 'Εμφανίζεται στο πάνω μέρος της οθόνης στις σελίδες της εφαρμογής, στις εκτυπώσεις, στις αποδείξεις και στη σφραγίδα των συνημμένων.',
                    'more' => 'Αναγράφεται κάτω από το όνομα της εφαρμογής, στην κεφαλίδα των εκτυπώσεων και του αρχείου Excel (και στο όνομά του), '
                        .'στις αποδείξεις καταχώρισης, στα e-mail ανάθεσης και στη σφραγίδα των PDF, docx, odt και των εικόνων JPG / PNG.'],
                'titleColor' => ['label' => 'Χρώμα της πάνω μπάρας στις οθόνες της εφαρμογής', 'kind' => 'color', 'rules' => ['nullable', 'string', 'regex:/^(#[0-9a-fA-F]{3,8}|[a-zA-Z]{3,20})$/'],
                    'help' => 'Κενό = το μπλε της εφαρμογής.',
                    'more' => 'Π.χ. #1f4e79 ή darkgreen. Χρήσιμο για να ξεχωρίζει μια δοκιμαστική εγκατάσταση από την κανονική.'],
                // W01 (owner, 2026-12-01): optional, on by default
                'showLogo' => ['label' => 'Λογότυπο και banner της υπηρεσίας', 'kind' => 'bool', 'default' => '1',
                    'help' => 'Το λογότυπο πάνω αριστερά σε κάθε σελίδα και το banner πάνω από τη φόρμα εισόδου.',
                    'more' => 'Ανοιχτό (προεπιλογή): το λογότυπο φαίνεται πάνω αριστερά, πριν από το όνομα της εφαρμογής, σε όλες τις σελίδες, '
                        .'και το banner της υπηρεσίας πάνω από τη φόρμα εισόδου. Κλειστό: μόνο το όνομα της εφαρμογής. Για τις δικές '
                        .'σας εικόνες: Διαχείριση → Λογότυπο και banner (εκεί και τι εικόνες χρειάζονται).'],
            ]],
            'numbering' => ['title' => 'Αρίθμηση και έλεγχοι', 'icon' => 'hash',
                'boxes' => ['numbering' => ['title' => 'Αρχή αρίθμησης και κενοί αριθμοί',
                    'help' => 'Οι δύο ρυθμίσεις ισχύουν μαζί: ο έλεγχος κενών ξεκινά από τον μεγαλύτερο από τους δύο αριθμούς, '
                        .'τον «Αριθμό για ξεκίνημα» (μόνο για το τρέχον έτος) και τον πρώτο αριθμό του διαστήματος των ελέγχων, '
                        .'και φτάνει μέχρι τον τελευταίο αριθμό του έτους.']],
                'settings' => [
                'yearInUse' => ['label' => 'Ενεργό έτος πρωτοκόλλησης', 'kind' => 'int', 'rules' => ['nullable', 'integer', 'digits:4'],
                    'help' => 'Το έτος των νέων πρωτοκόλλων. Όταν το αλλάξετε σε νέο έτος, η αρίθμηση ξεκινά από το 1 (αν το έτος έχει ήδη πρωτόκολλα, συνεχίζει από τον μεγαλύτερο αριθμό του).',
                    'more' => 'Με έτος (π.χ. 2026): κάθε νέο πρωτόκολλο παίρνει αυτό το έτος και τον επόμενο αριθμό του. Τον Ιανουάριο '
                        .'γράψτε το νέο έτος: η αρίθμηση ξεκινά ξανά από το 1. Εάν είναι ενεργοποιημένοι οι «Έλεγχοι καταχώρισης» και εδώ είναι '
                        .'γραμμένο άλλο έτος από το τρέχον, κανένα νέο πρωτόκολλο δεν αποθηκεύεται (ούτε από τα Εισερχόμενα). Εάν το αφήσετε κενό, '
                        .'το έτος ορίζεται αυτόματα στο τρέχον και η αρίθμηση συνεχίζει χωρίς να ξεκινά ποτέ από την αρχή. Η τιμή αναγράφεται '
                        .'και ως το προεπιλεγμένο έτος στις λειτουργίες της Αναζήτησης και της Εκτύπωσης.'],
                'firstProtocolNum' => ['label' => 'Αριθμός πρωτοκόλλου για ξεκίνημα', 'kind' => 'int', 'rules' => ['nullable', 'integer', 'min:0'], 'box' => 'numbering',
                    'help' => 'Ο αριθμός του πρώτου πρωτοκόλλου, όταν δεν υπάρχει κανένα πρωτόκολλο (κανενός έτους). Για το τρέχον έτος, ο έλεγχος κενών δεν ξεκινά πριν από αυτόν '
                        .'(κενό ή 0 σημαίνει πως η αρίθμηση ξεκινάει από το 1).',
                    'more' => 'Δύο χρήσεις. 1) Όταν δεν υπάρχει κανένα πρωτόκολλο σε κανένα έτος, το πρώτο παίρνει αυτόν τον αριθμό (ένα νέο έτος ξεκινά πάντα από το 1). 2) Στο τρέχον έτος, '
                        .'αριθμοί πριν από αυτόν δεν αναφέρονται ως κενοί (αφορά τον μηχανισμό ελέγχου ασυνεχειών), π.χ. όταν η αρίθμηση της '
                        .'χρονιάς συνεχίζει από άλλο βιβλίο. Παράδειγμα: με 1500, και πρώτο αριθμό του διαστήματος των ελέγχων το 1200, ελέγχονται '
                        .'οι αριθμοί από το 1500. Με 800, ελέγχονται από το 1200: εδώ δεν αλλάζει τίποτα. Τα προηγούμενα έτη δεν επηρεάζονται.'],
                // A13 (owner, 2026-12-03): the period of every check (the list's «Έλεγχοι» line and the page's default range too,
                // were 30 days), in days, weeks or months; the number keeps its old key (the way back reads it as months)
                'gapCheckMonths' => ['label' => 'Έλεγχος κενών αριθμών και ασυνεχειών για το τελευταίο διάστημα', 'kind' => 'int', 'unit' => 'gapCheckUnit', 'unitMax' => \App\Services\Integrity\CheckPeriod::MAX,
                    'rules' => ['nullable', 'integer', 'min:1', 'max:'.\App\Services\Integrity\CheckPeriod::MAX['days']], 'box' => 'numbering',
                    'help' => 'Πόσο πίσω κοιτούν οι έλεγχοι: οι κενοί αριθμοί και τα «ευρήματα» της λίστας, και η σελίδα «Έλεγχοι» '
                        .'όταν ανοίγει (κενό = 6 μήνες).',
                    'more' => 'Ένας αριθμός και η μονάδα του: ημέρες, εβδομάδες ή μήνες (έως 730 ημέρες, 104 εβδομάδες ή 24 μήνες). '
                        .'Το διάστημα τελειώνει σήμερα. Ο έλεγχος κενών ξεκινά από τον πρώτο αριθμό με ημερομηνία μέσα σε αυτό το διάστημα (ή από τον «Αριθμό για '
                        .'ξεκίνημα», αν είναι μεγαλύτερος) και φτάνει στον τελευταίο αριθμό του έτους. Αν το διάστημα πιάνει και την '
                        .'προηγούμενη χρονιά, ελέγχεται κι εκείνη. Οι κενοί αριθμοί εμφανίζονται στη λίστα για χρήστες με ρόλο '
                        .'Διαχειριστή και Αναθέτοντα, ως πράσινες γραμμές «ΚΕΝΟ». Οι υπόλοιποι έλεγχοι (ημερομηνίες εκτός σειράς, διπλότυπα, '
                        .'χωρίς συνημμένο κ.λπ.) μετρούν τα ευρήματα του ίδιου διαστήματος στη γραμμή «Έλεγχοι» πάνω από τη λίστα, και η σελίδα '
                        .'«Έλεγχοι» ανοίγει με αυτό το διάστημα (εκεί μπορείτε να διαλέξετε και άλλο).'],
                'gapCheckUnit' => ['label' => 'Μονάδα του διαστήματος των ελέγχων', 'kind' => 'select', 'inline' => true, 'default' => 'months', 'box' => 'numbering',
                    'options' => array_map(fn (array $u) => $u[0], \App\Services\Integrity\CheckPeriod::UNITS),
                    'rules' => ['required', 'in:'.implode(',', array_keys(\App\Services\Integrity\CheckPeriod::UNITS))]],
            ]],
            'display' => ['title' => 'Λίστες και αναζήτηση', 'icon' => 'layout-text-window', 'settings' => [
                'minutesRefreshInterval' => ['label' => 'Αυτόματη ανανέωση της λίστας πρωτοκόλλων ανά Ν λεπτά', 'kind' => 'int', 'rules' => ['required', 'numeric', 'min:0', 'max:1440'],
                    'help' => 'Η λίστα πρωτοκόλλων ανανεώνεται αυτόματα. Αλλιώς συμπληρώστε 0 για απενεργοποίηση της αυτόματης ανανέωσης.',
                    'more' => 'Χρήσιμο όταν καταχωρίζουν πολλοί μαζί: τα νέα πρωτόκολλα εμφανίζονται χωρίς επαναφόρτωση. Δεκτοί και '
                        .'δεκαδικοί με τελεία (0.5 = κάθε 30 δευτερόλεπτα). Η ρύθμιση εφαρμόζεται μόνο στην αρχική οθόνη με τη Λίστα Πρωτοκόλλων.'],
                'showRowsInPage' => ['label' => 'Αριθμός πρωτοκόλλων που εμφανίζονται ανά σελίδα', 'kind' => 'int', 'rules' => ['required', 'integer', 'min:5', 'max:1000'],
                    'help' => 'Πόσα πρωτόκολλα εμφανίζονται κάθε σελίδα της λίστας πρωτοκόλλων. Πιθανές τιμές: από 5 έως 1000.',
                    'more' => 'Αφορά μόνο τη λίστα πρωτοκόλλων (αρχική οθόνη της εφαρμογής).'],
                'maxRowsInFindPage' => ['label' => 'Αριθμός αποτελεσμάτων αναζήτησης ανά σελίδα', 'kind' => 'int', 'rules' => ['nullable', 'integer', 'min:1', 'max:100000'],
                    'help' => 'Ρυθμίζει τον αριθμό των αποτελεσμάτων που εμφανίζονται ανά σελίδα στη λειτουργία της Αναζήτησης (κενό = 30).',
                    'more' => 'Δεν αποτελεί όριο στα αποτελέσματα αναζήτησης αλλά επηρεάζει μόνο τη σελιδοποίηση αυτών. Ισχύει για τη '
                        .'Σύνθετη αναζήτηση αλλά και για τα αποτελέσματα στο πλαίσιο αναζήτησης.'],
            ]],
            'registration' => ['title' => 'Καταχώριση', 'icon' => 'journal-check',
                // R6m (owner, 2026-11-27): the field suggestions' two values, on the page for the first time
                'boxes' => ['suggestions' => ['title' => 'Προτάσεις κατά την πληκτρολόγηση',
                    'help' => 'Οι δύο ρυθμίσεις ισχύουν μαζί: από τα τελευταία πρωτόκολλα που μπορεί να δει ο χρήστης προτείνονται οι πιο '
                        .'συχνές τιμές των πεδίων Τόπος έκδοσης, Αρχή έκδοσης, Παραλήπτης και Απευθύνεται σε.']],
                'settings' => [
                'protocolValidate' => ['label' => 'Έλεγχοι-περιορισμοί καταχώρισης', 'kind' => 'bool',
                    'help' => 'Επιπλέον έλεγχοι των πεδίων πριν από την αποθήκευση. Κλειστό: ο Διαχειριστής επιλέγει αριθμό, έτος και ημερομηνία.',
                    'more' => 'Ανοιχτό: η συμπλήρωση του Θέματος απαιτείται. Τα στοιχεία του εισερχομένου (αριθμός, ημερομηνία, τόπος, αρχή '
                        .'έκδοσης, παραλήπτης) και του εξερχομένου συμπληρώνονται μαζί (σε e-mail ο τόπος δεν χρειάζεται). Με ανάθεση για Διεκπεραίωση και '
                        .'συμπληρωμένο Εξερχόμενο χρειάζεται και η ημερομηνία διεκπεραίωσης. Το έτος του νέου πρωτοκόλλου πρέπει να είναι το τρέχον. '
                        .'Κλειστό: κανένας από αυτούς τους ελέγχους· ο Διαχειριστής έχει το δικαίωμα να επιλέγει αριθμό, έτος και ημερομηνία, '
                        .'διαγράφει από τη φόρμα και καταχωρίζει έναν κενό αριθμό πρωτοκόλλου από τη λίστα.'],
                'saveCycleSxetiko' => ['label' => 'Σχετικοί αριθμοί και στα δύο πρωτόκολλα', 'kind' => 'bool',
                    'help' => 'Ο σχετικός αριθμός γράφεται και στο άλλο πρωτόκολλο.',
                    'more' => 'Όταν στους «Σχετικούς αριθμούς» γράφετε π.χ. 125/2026 και αυτό το πρωτόκολλο υπάρχει, το 125/2026 παίρνει '
                        .'στους δικούς του σχετικούς τον αριθμό που αποθηκεύετε (και τους άλλους σχετικούς του· οι αριθμοί χωρίζονται με κόμμα). Δεν γράφεται '
                        .'αν εκεί το πεδίο θα ξεπερνούσε τους 255 χαρακτήρες. Εάν το ενεργοποιήσετε τώρα, θα ισχύει από εδώ και πέρα, σε κάθε αποθήκευση '
                        .'(νέου ή διορθωμένου πρωτοκόλλου). '
                        .'Μπορεί να εφαρμοστεί για τα παλιότερα-υπάρχοντα πατώντας «Εφαρμογή και στα υπάρχοντα πρωτόκολλα…» (το κουμπί '
                        .'εμφανίζεται αφού ενεργοποιήσετε τη ρύθμιση και πατήσετε Αποθήκευση).'],
                'rowsToSearchGiaSimplirosi' => ['label' => 'Προτάσεις: από πόσα πρόσφατα πρωτόκολλα', 'kind' => 'int', 'box' => 'suggestions',
                    'rules' => ['nullable', 'integer', 'min:1', 'max:50000'],
                    'help' => 'Οι προτάσεις βγαίνουν από τα τελευταία Ν πρωτόκολλα (κενό = 1000).',
                    'more' => 'Ισχύει στη φόρμα πρωτοκόλλου, στα Εισερχόμενα και στη Σύνθετη αναζήτηση. Κάθε χρήστης παίρνει προτάσεις μόνο από τα '
                        .'πρωτόκολλα που μπορεί να δει («Περιορισμός λίστας»). Περισσότερα πρωτόκολλα δίνουν περισσότερες και παλαιότερες '
                        .'προτάσεις, αλλά η σελίδα ανοίγει πιο αργά.'],
                'rowsToShowGiaSimplirosi' => ['label' => 'Προτάσεις: πόσες τιμές ανά πεδίο', 'kind' => 'int', 'box' => 'suggestions',
                    'rules' => ['nullable', 'integer', 'min:1', 'max:1000'],
                    'help' => 'Οι Ν πιο συχνές τιμές κάθε πεδίου (κενό = 50).',
                    'more' => 'Από τα πρωτόκολλα της προηγούμενης ρύθμισης, κάθε πεδίο (Τόπος έκδοσης, Αρχή έκδοσης, Παραλήπτης, Απευθύνεται σε) '
                        .'προτείνει τις Ν τιμές που γράφτηκαν συχνότερα, με αλφαβητική σειρά, καθώς πληκτρολογείτε.'],
            ]],
            'rights' => ['title' => 'Δικαιώματα', 'icon' => 'shield-lock', 'settings' => [
                'allowWriterUpdateProtocol' => ['label' => 'Δικαιώματα τροποποίησης πρωτοκόλλων', 'kind' => 'select',
                    'options' => ['0' => 'Κανένας', '1' => 'Μόνο όποιος το καταχώρισε', '2' => 'Όλοι οι Συγγραφείς και Αναθέτοντες'], 'rules' => ['required', 'in:0,1,2'],
                    'help' => 'Ορίζει τους ρόλους με δικαίωμα τροποποίησης υπαρχόντων πρωτοκόλλων. Ο Διαχειριστής διαθέτει πάντα το δικαίωμα.',
                    'more' => 'Οι Αναγνώστες δεν μπορούν να έχουν δικαίωμα τροποποίησης. Εξαιρέσεις: ένα πρωτόκολλο χωρίς θέμα μπορούν να το '
                        .'τροποποιούν όλοι οι Συγγραφείς και Αναθέτοντες. Χρήστες στους οποίους έχει ανατεθεί ένα πρωτόκολλο για Διεκπεραίωση συμπληρώνουν τα πεδία στην '
                        .'ενότητα Εξερχόμενο και την ημερομηνία διεκπεραίωσης (οι Αναγνώστες μόνο την ημερομηνία). Συμπληρωματική ρύθμιση: το χρονικό όριο ορίζεται στο επόμενο '
                        .'πεδίο στις Ρυθμίσεις.'],
                // R1z (owner, 2026-12-04): in minutes, hours or days, as the checks' period (A13); the number keeps its
                // old key (the way back reads it as minutes)
                'allowWriterUpdateProtocolTimeInMinutes' => ['label' => 'Χρονικό όριο που επιτρέπεται η τροποποίηση πρωτοκόλλου', 'kind' => 'int',
                    'unit' => 'allowWriterUpdateProtocolTimeUnit', 'unitMax' => \App\Services\Protocols\EditTimeLimit::MAX,
                    'rules' => ['nullable', 'integer', 'min:0', 'max:'.\App\Services\Protocols\EditTimeLimit::MAX['minutes']],
                    'help' => 'Πόσος χρόνος μετά την καταχώριση ή την τελευταία αλλαγή επιτρέπεται η τροποποίηση ενός πρωτοκόλλου (κενό ή 0 = χωρίς όριο).',
                    'more' => 'Ένας αριθμός και η μονάδα του: λεπτά, ώρες ή ημέρες (έως ένα έτος: 525600 λεπτά, 8760 ώρες ή 365 ημέρες). '
                        .'Ισχύει για όσους έχουν ήδη δικαίωμα τροποποίησης πρωτοκόλλων. Δεν επηρεάζει τους χρήστες με ρόλο Διαχειριστή. '
                        .'Κάθε επακόλουθη Αποθήκευση επανεκκινεί το χρονόμετρο για τα μέρη που επιτρέπεται να τροποποιηθούν. Μετά την '
                        .'παρέλευση του εν λόγω χρόνου, το πρωτόκολλο κλειδώνει για τους χρήστες (εκτός Διαχειριστή). Πρωτόκολλα χωρίς θέμα '
                        .'παραμένουν ανοιχτά.'],
                'allowWriterUpdateProtocolTimeUnit' => ['label' => 'Μονάδα του χρονικού ορίου τροποποίησης', 'kind' => 'select', 'inline' => true, 'default' => 'minutes',
                    'options' => array_map(fn (array $u) => $u[0], \App\Services\Protocols\EditTimeLimit::UNITS),
                    'rules' => ['required', 'in:'.implode(',', array_keys(\App\Services\Protocols\EditTimeLimit::UNITS))]],
                'allowWriterChangeDate' => ['label' => 'Δικαίωμα τροποποίησης ημερομηνίας πρωτοκόλλων', 'kind' => 'bool',
                    'help' => 'Συγγραφείς και Αναθέτοντες μπορούν να τροποποιούν την ημερομηνία πρωτοκόλλων. Αλλιώς ένα νέο πρωτόκολλο παίρνει αυτόματα τη σημερινή και ένα υπάρχον κρατά τη δική του.',
                    'more' => 'Π.χ. για πρωτόκολλο που καταχωρίστηκε χθες. Ο Διαχειριστής μπορεί να τροποποιεί ελεύθερα την ημερομηνία, όταν '
                        .'οι «Έλεγχοι καταχώρισης» είναι κλειστοί. Όταν είναι ανοιχτοί, χρειάζεται κι αυτός αυτή τη ρύθμιση. Η καταχώριση '
                        .'από τα Εισερχόμενα χρησιμοποιεί πάντα τη σημερινή ημερομηνία.'],
                'limitProtocolAccessList' => ['label' => 'Περιορισμός λίστας', 'kind' => 'bool',
                    'help' => 'Συγγραφείς και Αναγνώστες βλέπουν μόνο τα πρωτόκολλα που καταχώρισαν ή τους ανατέθηκαν (για Διεκπεραίωση ή Ενημέρωση).',
                    'more' => 'Ισχύει στη λίστα, στην αναζήτηση και στις προτάσεις των πεδίων· άλλο πρωτόκολλο δεν ανοίγει ούτε με τη '
                        .'διεύθυνσή του. Η Εκτύπωση δεν τους εμφανίζεται. Διαχειριστές και Αναθέτοντες βλέπουν όλα τα πρωτόκολλα.'],
                'allowUserChangeKeepSelect' => ['label' => 'Ελεύθερη επιλογή χρόνου διατήρησης', 'kind' => 'bool',
                    'help' => 'Ναι = ο καταχωρητής ορίζει ελεύθερα τον χρόνο διατήρησης, αλλιώς ο χρόνος είναι προκαθορισμένος και ορίζεται από τον φάκελο (Φ).',
                    'more' => 'Ο χρόνος διατήρησης των πρωτοκόλλων ορίζεται ανά φάκελο (Φ). Ναι = ο καταχωρητής ορίζει ελεύθερα τον χρόνο '
                        .'διατήρησης. Όχι = ο χρόνος διατήρησης ορίζεται από τον διαχειριστή ανά φάκελο (Φ).'],
            ]],
            'files' => ['title' => 'Συνημμένα', 'icon' => 'paperclip', 'settings' => [
                // R4i: each user chooses; this is the choice of those who have not chosen
                'putStamp' => ['label' => 'Ηλεκτρονική-έντυπη σφραγίδα στα συνημμένα (αρχική επιλογή)', 'kind' => 'bool',
                    'help' => 'Η αρχική επιλογή (default) «Με σφραγίδα» για όσους χρήστες δεν έχουν ορίσει τη ρύθμιση στον λογαριασμό τους. '
                        .'Κάθε χρήστης μπορεί να αλλάξει τη ρύθμιση κατά την προεπισκόπηση και εκτύπωση συνημμένων για τον λογαριασμό του.',
                    'more' => 'Η εν λόγω σφραγίδα δεν αποτελεί ψηφιακή σφραγίδα αλλά προστίθεται ως γραφικό σε μορφές συνημμένων που '
                        .'υποστηρίζονται. Κάθε χρήστης μπορεί να ενεργοποιήσει ή απενεργοποιήσει το «Με σφραγίδα» για τον λογαριασμό του. '
                        .'Η παρούσα ρύθμιση ορίζει μόνο την αρχική επιλογή (default).'],
                'diavgeiaUrl' => ['label' => 'Διεύθυνση Διαύγειας', 'kind' => 'url', 'rules' => ['nullable', 'url:https,http', 'max:255'],
                    'help' => 'Ένα ΑΔΑ γίνεται σύνδεσμος σε αυτή τη διεύθυνση (στη Λίστα και στη φόρμα πρωτοκόλλου).',
                    'more' => 'Το ΑΔΑ προστίθεται στο τέλος της διεύθυνσης, γι\' αυτό αυτή τελειώνει σε /, π.χ. '
                        .'https://diavgeia.gov.gr/doc/. Κενό: το ΑΔΑ φαίνεται χωρίς σύνδεσμο.'],
                // R2r (owner, 2026-11-25): the e-mail's own file (registered from the inbox) first or last in the list's files
                'emailFileFirst' => ['label' => 'Τα συνημμένα αρχεία EML ή HTML να εμφανίζονται πρώτα στη λίστα πρωτοκόλλων', 'kind' => 'bool',
                    'help' => 'Αλλάζει τη σειρά εμφάνισης των συνημμένων αρχείων στην οθόνη Λίστα πρωτοκόλλων. Κλειστό: το e-mail (EML) '
                        .'να εμφανίζεται μετά τα συνημμένα του πρωτοκόλλου.',
                    'more' => 'Ένα πρωτόκολλο που καταχωρίζεται από τα Εισερχόμενα περιλαμβάνει πάντοτε ως συνημμένο το ίδιο το e-mail ως '
                        .'αρχείο (email_ημερομηνία_ώρα.eml). Στη Λίστα εμφανίζεται ως «12/11/2026 · 10:36:26». Κλειστό: το EML, ως '
                        .'συνημμένο, εμφανίζεται μετά τα υπόλοιπα συνημμένα, εκτός αν είναι το μόνο συνημμένο. Ορίζεται μόνο από τον διαχειριστή.'],
                'saveEmailAs' => ['label' => 'Μορφή αποθήκευσης των αρχείων email', 'kind' => 'select', 'options' => ['' => 'σελίδα html', 'eml' => 'αρχείο e-mail eml'], 'rules' => ['nullable', 'in:eml'],
                    'help' => 'Μορφή αρχείου στην οποία αποθηκεύεται ως συνημμένο ένα e-mail μαζί με το πρωτόκολλο.',
                    'more' => 'Αρχείο eml: αποθήκευση στην αρχική του μορφή: ανοίγει με το Thunderbird ή το Outlook. Αρχείο html: ανοίγει '
                        .'σε κάθε φυλλομετρητή, με το κείμενο του e-mail. Και στις δύο περιπτώσεις, το αντίγραφο δεν υποστηρίζει ηλεκτρονική σφραγίδα.'],
            ]],
            // FS02 (owner, 2026-11-30): the suggested folder; learning only when an administrator asks (Φάκελοι → Προτεινόμενος φάκελος)
            'suggestions' => ['title' => 'Προτεινόμενος φάκελος', 'icon' => 'lightbulb', 'settings' => [
                'folderSuggestMode' => ['label' => 'Προτεινόμενος φάκελος κατά την καταχώριση', 'kind' => 'select',
                    'options' => ['' => 'Ανενεργό', 'rules' => 'Μόνο από κανόνες', 'learn' => 'Από κανόνες και από εκμάθηση'], 'rules' => ['nullable', 'in:rules,learn'],
                    'help' => 'Κάτω από το πεδίο Φάκελος (στα Εισερχόμενα και στη φόρμα) εμφανίζεται ένας προτεινόμενος φάκελος· με ένα κλικ επιλέγεται.',
                    'more' => 'Οι κανόνες τους γράφει ο διαχειριστής (αν αυτό, τότε εκείνο). Η εκμάθηση μαθαίνει από τα υπάρχοντα πρωτόκολλα '
                        .'(λέξεις του θέματος, ονόματα συνημμένων, αποστολέας) και τρέχει μόνο όταν το ζητήσει ένας διαχειριστής, από τη '
                        .'σελίδα Φάκελοι → Προτεινόμενος φάκελος. Ο κανόνας προηγείται της εκμάθησης.'],
                'folderSuggestMinConfidence' => ['label' => 'Ελάχιστη βεβαιότητα της εκμάθησης (%)', 'kind' => 'int', 'rules' => ['nullable', 'integer', 'min:0', 'max:100'],
                    'help' => 'Μια πρόταση από την εκμάθηση εμφανίζεται μόνο όταν είναι τουλάχιστον τόσο βέβαιη (κενό = 70).',
                    'more' => 'Μεγαλύτερος αριθμός: λιγότερες προτάσεις, πιο συχνά σωστές· μικρότερος: περισσότερες προτάσεις, πιο συχνά '
                        .'λάθος (μια λάθος πρόταση απλώς δεν επιλέγεται). Η βεβαιότητα δεν εμφανίζεται στους χρήστες.'],
                'folderSuggestLearnOnSave' => ['label' => 'Εκμάθηση σε κάθε καταχώριση', 'kind' => 'bool',
                    'help' => 'Κάθε νέο πρωτόκολλο με φάκελο προστίθεται αμέσως σε ό,τι έχει μάθει η εφαρμογή.',
                    'more' => 'Κλειστό: η εφαρμογή μαθαίνει μόνο όταν ζητηθεί «Εκμάθηση τώρα». Ανοιχτό: οι προτάσεις ακολουθούν και τα '
                        .'νέα θέματα, με ελάχιστο κόστος σε κάθε καταχώριση. Οι αλλαγές και οι διαγραφές πρωτοκόλλων λαμβάνονται υπόψη στην '
                        .'επόμενη «Εκμάθηση τώρα».'],
            ]],
            'trash' => ['title' => 'Κάδος', 'icon' => 'trash3', 'settings' => [
                'trashRetentionDays' => ['label' => 'Αυτόματη εκκαθάριση του κάδου μετά από Ν ημέρες', 'kind' => 'int', 'rules' => ['nullable', 'integer', 'min:0', 'max:3650'],
                    'help' => 'Αφήστε το πεδίο κενό ώστε η αυτόματη εκκαθάριση του κάδου να γίνεται μετά από 30 μέρες. Συμπληρώστε με μηδέν (0) '
                        .'ώστε να απενεργοποιηθεί η αυτόματη εκκαθάριση.',
                    'more' => 'Τα συνημμένα και τα πρωτόκολλα που διαγράφονται πάνε στον Κάδο (Διαχείριση → Κάδος) με δυνατότητα επαναφοράς '
                        .'από εκεί. Μετά από Ν ημέρες διαγράφονται οριστικά· ο έλεγχος γίνεται μία φορά την ημέρα. Όσα ήταν ήδη στον κάδο '
                        .'πριν από την αναβάθμιση μετρούν από την ημέρα της αναβάθμισης.'],
            ]],
            'email' => ['title' => 'E-mail', 'icon' => 'envelope', 'settings' => [
                'defaultImapEmail' => ['label' => 'Λογαριασμός εισερχομένων', 'kind' => 'select', 'options' => self::imapAccounts(),
                    'rules' => ['nullable', 'in:'.implode(',', array_keys(self::imapAccounts()))],
                    'help' => 'Κενό: χωρίς Εισερχόμενα. Οι λογαριασμοί ορίζονται στο .env (IMAP_HOST, IMAP_USERNAME, IMAP_PASSWORD …).',
                    'more' => 'Ο λογαριασμός e-mail που ανοίγουν τα Εισερχόμενα (και που μετρά ο αριθμός δίπλα τους στο μενού). Με κενό, τα Εισερχόμενα '
                        .'κρύβονται για όλους, και για τους Διαχειριστές.'],
                'allowedEmailUsers' => ['label' => 'Χρήστες με δικαίωμα καταχώρισης email', 'kind' => 'text', 'rules' => ['nullable', 'string', 'max:2000'],
                    'help' => 'Τα ονόματα χρηστών (usernames) όσων έχουν δικαίωμα πρόσβασης και καταχώρισης στα Εισερχόμενα (κενό = όλοι).',
                    // R6m (owner, 2026-11-27): administrators always have the inbox (InboxAccess), listed or not
                    'more' => 'Χωρίστε τα με κενό, κόμμα ή ερωτηματικό· κεφαλαία και πεζά δεν μετρούν. Οι Διαχειριστές έχουν πάντα '
                        .'πρόσβαση, χωρίς να χρειάζεται να είναι στη λίστα. Οι χρήστες με ρόλο Αναγνώστη δεν μπορούν να έχουν πρόσβαση στα '
                        .'Εισερχόμενα.'],
                'daysToCheckEmailBack' => ['label' => 'Να εμφανίζονται email των τελευταίων N ημερών', 'kind' => 'int', 'rules' => ['nullable', 'integer', 'min:1', 'max:3650'],
                    'help' => 'Τα Εισερχόμενα περιλαμβάνουν τα email που έχουν παραληφθεί μέσα στις τελευταίες Ν ημέρες (κενό = μόνο τα σημερινά).',
                    'more' => 'Π.χ. 7: Σημερινά έως και 7 μέρες πριν. Αφορά emails που δεν έχουν καταχωριστεί ακόμη ούτε σημειωθεί ως «Αναγνωσμένο». '
                        .'Ισχύει και για τον αριθμό δίπλα στα Εισερχόμενα στο μενού.'],
                'emailNumFetch' => ['label' => 'Αριθμός emails που να εμφανίζονται ανά σελίδα', 'kind' => 'int', 'rules' => ['nullable', 'integer', 'min:1', 'max:200'],
                    'help' => 'Ρύθμιση για το πόσα emails εμφανίζονται ανά σελίδα στην οθόνη των Εισερχομένων (κενό = 1).',
                    'more' => 'Ο αριθμός των email ανά σελίδα επηρεάζει άμεσα τον χρόνο φόρτωσης (και άρα αναμονής) της σελίδας των '
                        .'Εισερχομένων. Προτεινόμενο εύρος: 5 έως 10.'],
                'emailFetchOrderDesc' => ['label' => 'Ταξινόμηση email στα Εισερχόμενα', 'kind' => 'select', 'options' => ['1' => 'Νεότερα πρώτα', '0' => 'Παλαιότερα πρώτα'], 'rules' => ['required', 'in:0,1'],
                    'help' => 'Η αρχική σειρά των e-mail στα Εισερχόμενα· κάθε χρήστης την αλλάζει για τον εαυτό του με το ↑/↓ στα Εισερχόμενα.',
                    'more' => 'Παλαιότερα πρώτα: καταχωρίζετε με τη σειρά που ήρθαν. Νεότερα πρώτα: βλέπετε αμέσως τα τελευταία.'],
                // R5p (owner, 2026-11-23): each e-mail in an envelope; three looks to choose from
                // R5q (owner, 2026-11-25): each user chooses in their menu; this is the choice of those who have not chosen
                'inboxEnvelope' => ['label' => 'Διακόσμηση των email (αρχική επιλογή) στη σελίδα των Εισερχομένων', 'kind' => 'select',
                    'options' => ['airmail' => 'Αεροπορικός φάκελος', 'paper' => 'Χάρτινος φάκελος με γραμματόσημο', 'plain' => 'Λιτός φάκελος', 'none' => 'Καμία (μόνο μια γραμμή)'],
                    'rules' => ['nullable', 'in:airmail,paper,plain,none'],
                    'help' => 'Προεπιλεγμένη διακόσμηση γραφικών στα Εισερχόμενα ώστε να ξεχωρίζουν τα μηνύματα μεταξύ τους. Η ρύθμιση '
                        .'ορίζεται και από τον ίδιο τον χρήστη.',
                    'more' => 'Εμφανίζει γραφικά γύρω από το πλαίσιο κάθε e-mail με διαθέσιμες τις εξής επιλογές: Αεροπορικός: ριγέ '
                        .'κόκκινο-μπλε περίγραμμα. Χάρτινος: χρώμα χαρτιού, πτερύγιο και γραμματόσημο με τον αριθμό. Λιτός: λευκός, με ριγέ '
                        .'μόνο στο πάνω μέρος. Καμία: μόνο μια λεπτή γραμμή με «↓ N από M ↓» ανάμεσα στα e-mail. Ο κάθε χρήστης μπορεί να το '
                        .'ορίσει για τον λογαριασμό του.'],
                // HD01 (owner, 2026-12-02): the envelopes' small seasonal touch, on unless an administrator turns it off
                'inboxSeasonal' => ['label' => 'Εποχικός στολισμός των φακέλων στα Εισερχόμενα', 'kind' => 'bool', 'default' => '1',
                    'help' => 'Στις γιορτές οι φάκελοι των e-mail αλλάζουν λίγο: ένα χρώμα στις ρίγες και ένα μικρό σχέδιο.',
                    'more' => 'Χριστούγεννα (1 Δεκεμβρίου – 15 Ιανουαρίου), Πάσχα (από 15 μέρες πριν ως τη Δευτέρα του Πάσχα) και '
                        .'καλοκαίρι (1 Ιουνίου – 30 Αυγούστου). Ανοιχτό (προεπιλογή): κάθε χρήστης το κλείνει για τον εαυτό του από το ⚙ '
                        .'των Εισερχομένων ως την επόμενη περίοδο. Κλειστό: κανείς δεν το βλέπει. Η επιλογή «Καμία» δεν αλλάζει ποτέ.'],
                'sendEmailOnDiekperaiosiChange' => ['label' => 'Αποστολή email σε όποιον ανατίθεται πρωτόκολλο', 'kind' => 'bool',
                    'help' => 'Αποστολή email σε χρήστες στους οποίους ανατίθεται ένα πρωτόκολλο.',
                    'more' => 'Για Διεκπεραίωση και για Ενημέρωση, και για τις αυτόματες αναθέσεις των φακέλων. Αποστέλλεται μόνο για νέες '
                        .'αναθέσεις και όχι για τα ήδη ανατεθειμένα πρωτόκολλα. Κάθε αποστολή σημειώνεται στις Παρατηρήσεις. Η λειτουργία «Ανάθεση» '
                        .'στη φόρμα στέλνει e-mail ούτως ή άλλως.'],
                // R5s (owner, 2026-11-25): «Ο Φάκελος χρειάζεται για κάθε e-mail» is gone: every e-mail needs a folder
                'alwaysSendReceitForEmails' => ['label' => 'Αποστολή απόδειξης για κάθε e-mail που καταχωρίζεται', 'kind' => 'bool',
                    'help' => 'Κατά την καταχώριση Εισερχόμενων να αποστέλλεται πάντοτε απόδειξη στον αποστολέα.',
                    'more' => 'Το κουμπί «Καταχώριση» αντικαθίσταται από το «Καταχώριση και απόδειξη». Εάν ένα e-mail δεν έχει δηλωμένη '
                        .'διεύθυνση απάντησης, συμπληρώνεται αυτόματα η διεύθυνση αποστολέα· αν δεν βρεθεί καμία, για να πρωτοκολληθεί το email '
                        .'απαιτείται να τη συμπληρώσετε ώστε να αποσταλεί απόδειξη.'],
            ]],
            // S06 (owner, 2026-12-03): two-step sign-in, off by default
            'security' => ['title' => 'Ασφάλεια σύνδεσης', 'icon' => 'shield-check', 'settings' => [
                'twoFactor' => ['label' => 'Έλεγχος δύο βημάτων (κωδικός από εφαρμογή στο κινητό)', 'kind' => 'bool', 'default' => '0',
                    'help' => 'Μετά τον κωδικό πρόσβασης ζητείται και ένας 6ψήφιος κωδικός από εφαρμογή στο κινητό (Authy, Google ή '
                        .'Microsoft Authenticator), για όσους χρήστες τον έχουν ενεργοποιήσει ή τον έχει ορίσει υποχρεωτικό ο Διαχειριστής.',
                    'more' => 'Κλειστό (προεπιλογή): δεν ζητείται σε κανέναν· όσοι τον είχαν ενεργοποιήσει τον κρατούν για όταν ξανανοίξει. '
                        .'Ανοιχτό: κάθε χρήστης μπορεί να τον ενεργοποιήσει από το μενού του («Έλεγχος δύο βημάτων…»), και ο Διαχειριστής '
                        .'τον ορίζει υποχρεωτικό ανά χρήστη στους Χρήστες, όπου τον επαναφέρει κιόλας αν κάποιος χάσει το κινητό του. '
                        .'Ένας υπολογιστής μπορεί να μη ρωτηθεί ξανά για '.\App\Services\Auth\TwoFactor::TRUST_DAYS.' ημέρες.'],
            ]],
            // R6m (owner, 2026-11-27): «Μέγιστες γραμμές εκτύπωσης και Excel» and «Διαδρομή του mysqldump» are no longer
            // settings: PRINT_MAX_ROWS (config app.print_max_rows) and MYSQLDUMP_PATH (config database.mysqldump_path)
        ];
    }

    /**
     * R6f (owner, 2026-11-25): the page as GitHub's settings: a menu of small sections under headings, one section shown at
     * a time and saved on its own. section => [heading (null: the first, untitled), title, icon, what it is for, keys].
     * R6m (owner, 2026-11-27): the owner's grouping from the settings planner; «Εκτυπώσεις και Excel», «Καταχώριση e-mail»
     * and «Συντήρηση / Αντίγραφα ασφαλείας» are gone.
     * R6n (owner, 2026-12-02): three pages of the user menu are sections here (PAGES): «Λογότυπο και banner» after
     * «Υπηρεσία/Οργανισμός», «Έντυπη σφραγίδα» after «Συνημμένα» (no settings of their own), and the page «Προτεινόμενος
     * φάκελος» under the settings of the same name.
     */
    public const SECTIONS = [
        'office' => [null, 'Υπηρεσία/Οργανισμός', 'building', 'Το όνομα της υπηρεσίας ή του Οργανισμού σας, το χρώμα της πάνω μπάρας και το λογότυπο.',
            ['ipiresiasName', 'titleColor', 'showLogo']],
        'branding' => [null, 'Λογότυπο και banner', 'image', 'Οι δικές σας εικόνες: το λογότυπο πάνω αριστερά σε κάθε σελίδα και το banner της πρώτης σελίδας.',
            []],
        // S06 (owner, 2026-12-03)
        'security' => [null, 'Ασφάλεια σύνδεσης', 'shield-check', 'Ο έλεγχος δύο βημάτων: ένας κωδικός από εφαρμογή στο κινητό μετά τον κωδικό πρόσβασης.',
            ['twoFactor']],
        'numbering' => ['Πρωτόκολλο', 'Αρίθμηση και έλεγχοι', 'hash', 'Το έτος των νέων πρωτοκόλλων, από ποιον αριθμό ξεκινά και πόσο πίσω ελέγχονται οι κενοί αριθμοί.',
            ['yearInUse', 'firstProtocolNum', 'gapCheckMonths', 'gapCheckUnit']],
        'display' => ['Πρωτόκολλο', 'Λίστες και αναζήτηση', 'layout-text-window', 'Πόσες γραμμές δείχνουν η λίστα και η αναζήτηση, και κάθε πότε ανανεώνεται η λίστα.',
            ['minutesRefreshInterval', 'showRowsInPage', 'maxRowsInFindPage']],
        'registration' => ['Πρωτόκολλο', 'Καταχώριση', 'journal-check', 'Τι ελέγχεται και τι επιτρέπεται όταν αποθηκεύεται ένα πρωτόκολλο, και τι προτείνεται στα πεδία.',
            ['protocolValidate', 'saveCycleSxetiko', 'rowsToSearchGiaSimplirosi', 'rowsToShowGiaSimplirosi']],
        'suggestions' => ['Πρωτόκολλο', 'Προτεινόμενος φάκελος', 'lightbulb', 'Ο φάκελος που προτείνεται κατά την καταχώριση: από κανόνες ή από όσα έμαθε η εφαρμογή από τα υπάρχοντα πρωτόκολλα.',
            ['folderSuggestMode', 'folderSuggestMinConfidence', 'folderSuggestLearnOnSave']],
        'rights' => ['Πρωτόκολλο', 'Δικαιώματα', 'shield-lock', 'Τι μπορούν να αλλάξουν οι Συγγραφείς και οι Αναθέτοντες, ποια πρωτόκολλα βλέπουν στη λίστα και ποιος ορίζει τον χρόνο διατήρησης.',
            ['allowWriterUpdateProtocol', 'allowWriterUpdateProtocolTimeInMinutes', 'allowWriterUpdateProtocolTimeUnit', 'allowWriterChangeDate', 'limitProtocolAccessList', 'allowUserChangeKeepSelect']],
        'files' => ['Αρχεία', 'Συνημμένα', 'paperclip', 'Η σφραγίδα, η Διαύγεια, και πώς φυλάσσεται και πού φαίνεται το αρχείο του e-mail.',
            ['putStamp', 'diavgeiaUrl', 'emailFileFirst', 'saveEmailAs']],
        'stamp' => ['Αρχεία', 'Έντυπη σφραγίδα', 'patch-check', 'Πώς φαίνεται η σφραγίδα που μπαίνει στα συνημμένα: μέγεθος, χρώμα, κείμενα και θέση στη σελίδα.',
            []],
        'trash' => ['Αρχεία', 'Κάδος', 'trash3', 'Πόσο μένουν στον κάδο τα διαγραμμένα συνημμένα και πρωτόκολλα.',
            ['trashRetentionDays']],
        'mailbox' => ['E-mail', 'Λογαριασμός εισερχομένων', 'inbox', 'Από ποιον λογαριασμό έρχονται τα εισερχόμενα και ποιοι τα καταχωρίζουν.',
            ['defaultImapEmail', 'allowedEmailUsers']],
        'inbox' => ['E-mail', 'Εισερχόμενα', 'envelope', 'Πόσο πίσω φαίνονται τα e-mail, πόσα ανά σελίδα, με ποια σειρά και πώς ξεχωρίζουν.',
            ['daysToCheckEmailBack', 'emailNumFetch', 'emailFetchOrderDesc', 'inboxEnvelope', 'inboxSeasonal']],
        'notifications' => ['E-mail', 'Ειδοποιήσεις', 'bell', 'Τα e-mail που στέλνει η εφαρμογή: στους χρήστες για τις αναθέσεις και στον αποστολέα ως απόδειξη.',
            ['sendEmailOnDiekperaiosiChange', 'alwaysSendReceitForEmails']],
    ];

    /**
     * R6n (owner, 2026-12-02): the sections drawn by a page of their own (a Livewire component, under the section's
     * settings if it has any); these were pages of the user menu (/branding, /stamp, /folder-suggestions now redirect here).
     */
    public const PAGES = ['branding' => 'branding-page', 'suggestions' => 'folder-suggestions', 'stamp' => 'stamp-designer'];

    /**
     * The sections in their order, each with its settings (definitions in SECTIONS' order) and the boxes they use.
     *
     * @return array<string, array{heading: ?string, title: string, icon: string, description: string, settings: array<string, array>, boxes: array<string, array{title: string, help: string}>}>
     */
    public static function groups(): array
    {
        $defs = [];
        $boxes = [];
        foreach (self::definitions() as $g) {
            $defs += $g['settings'];
            $boxes += $g['boxes'] ?? [];
        }
        $sections = [];
        foreach (self::SECTIONS as $id => [$heading, $title, $icon, $description, $keys]) {
            $settings = array_intersect_key(array_replace(array_flip($keys), $defs), array_flip($keys));
            $sections[$id] = ['heading' => $heading, 'title' => $title, 'icon' => $icon, 'description' => $description,
                'settings' => $settings, 'boxes' => array_intersect_key($boxes, array_flip(array_filter(array_column($settings, 'box'))))];
        }

        return $sections;
    }

    /** R6f: the section a setting is in (null: not a setting of the page) */
    public static function sectionOf(string $key): ?string
    {
        foreach (self::SECTIONS as $id => $section) {
            if (in_array($key, $section[4], true)) {
                return $id;
            }
        }

        return null;
    }

    /** @return array<string, array> key => definition (with 'group') */
    public static function all(): array
    {
        $all = [];
        foreach (self::groups() as $group => $g) {
            foreach ($g['settings'] as $key => $def) {
                $all[$key] = $def + ['group' => $group, 'rules' => ['nullable']];
            }
        }

        return $all;
    }

    /** @return array<string, string> the values as the page edits them */
    public static function values(): array
    {
        $stored = Config::getConfigValues();
        $values = [];
        foreach (self::all() as $key => $def) {
            $v = $stored[$key] ?? ($def['default'] ?? null);   // W01: 'default' for a setting never stored
            $values[$key] = $def['kind'] === 'bool' ? ($v ? '1' : '0') : (string) $v;
        }

        return $values;
    }

    /** @return array<string, array> validation rules for values.<key> */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::all() as $key => $def) {
            $rules['values.'.$key] = $def['kind'] === 'bool' ? ['required', 'in:0,1'] : $def['rules'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return collect(self::all())->mapWithKeys(fn ($d, $k) => ['values.'.$k => '«'.$d['label'].'»'])->all();
    }

    /** @return array<string, string> '' => none, then the accounts of config/imap.php (their 'label', else the name) */
    public static function imapAccounts(): array
    {
        $accounts = ['' => '—'];
        foreach ((array) config('imap.accounts', []) as $name => $account) {
            $accounts[(string) $name] = (string) ($account['label'] ?? $name);
        }

        return $accounts;
    }
}
