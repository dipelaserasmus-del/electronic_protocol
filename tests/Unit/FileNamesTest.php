<?php

namespace Tests\Unit;

use App\Support\FileNames;
use PHPUnit\Framework\TestCase;

/** F08: stored attachment names fit Linux's 255 bytes and the 255-character savedPath column. */
class FileNamesTest extends TestCase
{
    private const PREFIX = '1234-20261116_12_';

    public function test_short_names_are_unchanged(): void
    {
        $this->assertSame(self::PREFIX.'Πρόσκληση.pdf', FileNames::fit(self::PREFIX, 'Πρόσκληση.pdf'));
    }

    /** @return iterable<string, array{string}> */
    public static function longNames(): iterable
    {
        yield 'Greek, no spaces' => [str_repeat('Αίτηση', 40).'.pdf'];
        yield 'Greek with spaces' => [str_repeat('Αίτηση άδειας ', 30).'.docx'];
        yield 'emoji (4 bytes)' => [str_repeat('📎🎉', 80).'.pdf'];
        yield 'mixed, odd lengths' => ['α'.str_repeat('β😀γ ', 50).'.xlsx'];
        yield 'ASCII' => [str_repeat('a', 300).'.pdf'];
        yield 'no extension' => [str_repeat('Αίτηση', 40)];
        yield 'long "extension"' => ['Αίτηση.'.str_repeat('α', 200)];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('longNames')]
    public function test_long_names_fit_in_bytes_and_characters_and_keep_the_extension(string $name): void
    {
        $fitted = FileNames::fit(self::PREFIX, $name);

        $this->assertLessThanOrEqual(FileNames::MAX_BYTES, strlen($fitted));
        $this->assertLessThanOrEqual(FileNames::MAX_PATH_CHARS, mb_strlen($fitted));
        $this->assertTrue(mb_check_encoding($fitted, 'UTF-8'), 'no character cut in half');
        $this->assertStringStartsWith(self::PREFIX, $fitted);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        if ($extension !== '' && strlen($extension) <= 10) {
            $this->assertStringEndsWith('.'.$extension, $fitted);
        }
        $this->assertGreaterThan(strlen(self::PREFIX) + 20, strlen($fitted), 'as much of the name as fits is kept');
    }

    /** Review finding: shortening the shown name must keep its extension. */
    public function test_clean_keeps_the_extension_of_a_long_name(): void
    {
        $clean = FileNames::clean(str_repeat('a', 201).'.pdf');
        $this->assertSame(FileNames::MAX_CHARS, mb_strlen($clean));
        $this->assertStringEndsWith('.pdf', $clean);
        $this->assertStringEndsWith('.pdf', FileNames::clean(str_repeat('Αίτηση ', 40).'.pdf'));
    }

    /** Review finding: folder + "/" + stored name must fit the 255-character savedPath column, also for long folders. */
    public function test_stored_path_fits_the_column_with_a_long_folder(): void
    {
        foreach ([1, 47, 80, 150] as $folderLength) {
            $dir = 'arxeio/'.str_repeat('Φ', $folderLength);
            $fitted = FileNames::fit(self::PREFIX, str_repeat('a', 190).'.pdf', $dir);
            $this->assertLessThanOrEqual(FileNames::MAX_PATH_CHARS, mb_strlen("$dir/$fitted"), "folder of $folderLength");
            $this->assertLessThanOrEqual(FileNames::MAX_BYTES, strlen($fitted));
            $this->assertStringEndsWith('.pdf', $fitted);
        }
    }

    public function test_clean_replaces_unsafe_characters_as_before(): void
    {
        $this->assertSame('a-b-c-d.pdf', FileNames::clean('a/b\\c:d.pdf'));
        $traversal = FileNames::clean('../../etc/passwd');
        $this->assertStringNotContainsString('/', $traversal);
        $this->assertDoesNotMatchRegularExpression('/^[.-]/', $traversal, 'no leading dots');
        $this->assertSame('Αίτηση 📎 άδειας.pdf', FileNames::clean('Αίτηση 📎 άδειας.pdf'));
    }

    /**
     * Z35 (P2, P5, penetration test): no \p{C} code point (control, format, private use, unassigned) is left, so the name
     * always passes Flysystem's path check and no bidi control reorders it on screen. Controls become "-" as before; the
     * invisible ones are dropped. Greek, emoji and normal spaces stay.
     */
    public function test_clean_leaves_no_invisible_or_control_character(): void
    {
        $this->assertSame('Reportcod.pdf', FileNames::clean("Report\u{202E}cod.pdf"));
        $this->assertSame('Αίτηση άδειας.pdf', FileNames::clean("\u{FEFF}Αίτηση\u{200B} \u{200E}άδειας\u{200F}.pdf"));
        $this->assertSame('a-b.pdf', FileNames::clean("a\u{0085}b.pdf"), 'a C1 control, as the C0 ones');
        $this->assertSame('συνημμένο.pdf', FileNames::clean("\u{202E}\u{2066}.pdf"), 'nothing visible left');
        foreach (['200B', '200C', '200D', '200E', '200F', '202A', '202B', '202C', '202D', '202E', '2060', '2066', '2067', '2068',
            '2069', 'FEFF', '061C', '00AD', 'E000', 'F8FF', '0378', 'FFF9', '0080', '009F'] as $hex) {
            $char = mb_chr(hexdec($hex), 'UTF-8');
            $clean = FileNames::clean("Αίτηση{$char}σχολείου 2026.pdf");
            $this->assertDoesNotMatchRegularExpression('/\p{C}/u', $clean, "U+$hex");
            $this->assertMatchesRegularExpression('/^Αίτηση-?σχολείου 2026\.pdf$/u', $clean, "U+$hex");
        }
        $this->assertSame('Αίτηση 👩💼.pdf', FileNames::clean('Αίτηση 👩‍💼.pdf'), 'an emoji loses only its joiner');
    }

    public function test_names_without_usable_characters_get_a_name_and_keep_or_get_an_extension(): void
    {
        $this->assertSame('συνημμένο.pdf', FileNames::clean('???.pdf'));
        $this->assertSame('συνημμένο.pdf', FileNames::clean(null, 'application/pdf'));
        $this->assertSame('συνημμένο.docx', FileNames::clean('', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
        $this->assertSame('συνημμένο', FileNames::clean(null));
        $this->assertSame('συνημμένο', FileNames::clean('...'));
    }

    /**
     * Z40 (owner, 2026-12-10: «the same no matter the file system and OS»): Windows drops dots and spaces at the end of a
     * name, so «Αίτηση.» stored on Linux could not be copied to a Windows disk as it is (copied as «Αίτηση», or refused).
     * A name never ends in a dot or a space, also after shortening; a name of dots only gets a name of its own.
     */
    public function test_a_name_never_ends_in_a_dot_or_a_space(): void
    {
        $this->assertSame('Αίτηση', FileNames::clean('Αίτηση.'));
        $this->assertSame('Αίτηση', FileNames::clean('Αίτηση. '));
        $this->assertSame('Αίτηση', FileNames::clean('Αίτηση . . '));
        $this->assertSame('Αίτηση.pdf', FileNames::clean('Αίτηση.pdf.'));
        $this->assertSame('Αίτηση.pdf', FileNames::clean("Αίτηση.pdf .\u{200B}"));
        $this->assertSame('συνημμένο.pdf', FileNames::clean('. .', 'application/pdf'));
        $this->assertSame('Αίτηση άδειας.pdf', FileNames::clean('Αίτηση άδειας.pdf'), 'dots and spaces inside stay');
        $this->assertSame('a. b.pdf', FileNames::clean('a. b.pdf'));
        foreach (['Αίτηση.', str_repeat('Αίτηση ', 60).'.', str_repeat('α', 300).'. .'] as $name) {
            $clean = FileNames::clean($name);
            $this->assertDoesNotMatchRegularExpression('/[ .]$/u', $clean, $name);
            $this->assertDoesNotMatchRegularExpression('/[ .]$/u', FileNames::fit(self::PREFIX, $clean, 'arxeio/Φ.12'), $name);
        }
    }

    /**
     * Z40: a name typed on a Mac (or sent by its Mail) often comes decomposed (NFD: «ί» as ι + a combining accent). Kept
     * so, it was another name than the same one typed on Windows or Linux (NFC): two files «Αίτηση.pdf» side by side, a
     * search by name that missed it, a copy that depends on the file system's own normalization. Names are stored NFC.
     */
    public function test_a_name_is_stored_in_one_unicode_form(): void
    {
        $nfc = 'Αίτηση άδειας ΰ ϊ.pdf';
        $nfd = \Normalizer::normalize($nfc, \Normalizer::FORM_D);
        $this->assertNotSame($nfc, $nfd);
        $this->assertSame($nfc, FileNames::clean($nfd));
        $this->assertSame($nfc, FileNames::clean($nfc));
        $this->assertSame(FileNames::fit(self::PREFIX, FileNames::clean($nfc)), FileNames::fit(self::PREFIX, FileNames::clean($nfd)));
        $long = str_repeat('Αίτηση άδειας ', 30).'.pdf';   // shortened: whole letters, NFC
        $this->assertTrue(\Normalizer::isNormalized(FileNames::fit(self::PREFIX, FileNames::clean(\Normalizer::normalize($long, \Normalizer::FORM_D)))));
    }

    /** Z40: names compared as Windows compares them: capitals ignored, Greek too (final ς as σ, ά as Ά), NFC. */
    public function test_names_are_compared_as_windows_compares_them(): void
    {
        $this->assertSame(FileNames::windowsKey('arxeio/Φ.1/Report.pdf'), FileNames::windowsKey('arxeio/φ.1/REPORT.PDF'));
        $this->assertSame(FileNames::windowsKey('Αίτηση μετάθεσης.pdf'), FileNames::windowsKey('ΑΊΤΗΣΗ ΜΕΤΆΘΕΣΗΣ.pdf'));
        $this->assertSame(FileNames::windowsKey('αιτήσεως'), FileNames::windowsKey('αιτήσεωσ'), 'final ς is σ');
        $this->assertSame(FileNames::windowsKey('έγγραφο'), FileNames::windowsKey(\Normalizer::normalize('έγγραφο', \Normalizer::FORM_D)));
        $this->assertNotSame(FileNames::windowsKey('Αίτηση.pdf'), FileNames::windowsKey('Αιτηση.pdf'), 'accents count, as on Windows');
    }

    /**
     * Codex review on #353: with the shorter Z40 budget more names are cut, and two names cut alike became one stored
     * name (the second upload «replaced» the first, R4f). A cut name ends in a mark of the whole name («~3fa9c1»): two
     * names stay two, the same name gives the same stored name again.
     */
    public function test_two_long_names_cut_alike_stay_two_stored_names(): void
    {
        $start = str_repeat('Πρόσκληση σε επιμορφωτική ημερίδα ', 5);
        $a = FileNames::fit(self::PREFIX, FileNames::clean($start.'Α.pdf'), 'arxeio/Φ.12');
        $b = FileNames::fit(self::PREFIX, FileNames::clean($start.'Β.pdf'), 'arxeio/Φ.12');
        $this->assertNotSame($a, $b);
        $this->assertSame($a, FileNames::fit(self::PREFIX, FileNames::clean($start.'Α.pdf'), 'arxeio/Φ.12'));
        foreach ([$a, $b] as $fitted) {
            $this->assertLessThanOrEqual(FileNames::PORTABLE_PATH_CHARS, mb_strlen('arxeio/Φ.12/'.$fitted));
            $this->assertMatchesRegularExpression('/~[0-9a-f]{6}\.pdf$/', $fitted);
        }
        $this->assertSame(self::PREFIX.'Πρόσκληση.pdf', FileNames::fit(self::PREFIX, 'Πρόσκληση.pdf', 'arxeio/Φ.12'), 'a name that fits is kept as it is');
    }

    /** Codex review on #353: a folder that leaves no room still keeps part of each name: two files never share one. */
    public function test_a_folder_that_leaves_no_room_still_keeps_names_apart(): void
    {
        $dir = 'arxeio/Φ.'.str_repeat('a', 140);
        $invoice = FileNames::fit('1-20261210_', 'invoice.pdf', $dir);
        $contract = FileNames::fit('1-20261210_', 'contract.pdf', $dir);
        $this->assertNotSame($invoice, $contract);
        $this->assertStringContainsString('invoice', $invoice);
        $this->assertLessThanOrEqual(FileNames::MAX_PATH_CHARS, mb_strlen("$dir/$invoice"));
    }

    /**
     * Codex review on #353: a folder code accepted before Z40 can be very long (up to 255 characters). There the stored
     * path is never longer than before Z40, and never past the 255-character column: a short name is kept whole when it
     * fits the column, and when nothing else fits, the rule before Z40 is used.
     */
    public function test_a_very_long_old_folder_is_never_worse_than_before(): void
    {
        foreach ([140, 200, 225, 235] as $letters) {
            $dir = 'arxeio/Φ.'.str_repeat('a', $letters);
            foreach (['a.pdf', 'Πρόσκληση σε ημερίδα.pdf', str_repeat('β', 120).'.pdf'] as $name) {
                $now = FileNames::fit('1-20261210_', $name, $dir);
                $before = FileNames::fit('1-20261210_', $name, $dir, FileNames::MAX_PATH_CHARS, false);
                if (mb_strlen("$dir/$before") <= FileNames::MAX_PATH_CHARS) {   // it fitted the column before Z40: it still does
                    $this->assertLessThanOrEqual(FileNames::MAX_PATH_CHARS, mb_strlen("$dir/$now"), "$letters: $name → $now");
                }
            }
        }
        $this->assertSame('1-20261210_a.pdf', FileNames::fit('1-20261210_', 'a.pdf', 'arxeio/Φ.'.str_repeat('a', 225)), 'a short name fitting the column stays whole');
    }
}
