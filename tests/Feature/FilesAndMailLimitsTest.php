<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\ProtocolForm;
use App\Models\Attachment;
use App\Models\Protocol;
use App\Services\Mail\ImapMailbox;
use App\Services\Stamp\Pdf\PdfReader;
use App\Support\FileNames;
use App\Support\Mail\MailParser;
use App\Support\OfficeImages;
use App\Support\PackedFile;
use App\Support\SafeFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * Z17b (second security review): files and e-mails from the internet. Word pictures read from outside the file, archive
 * bombs, the backups folder, blocked names, uploads by readers, colliding stored names, e-mails that took the inbox down.
 */
class FilesAndMailLimitsTest extends FeatureTestCase
{
    private function docx(string $text): string
    {
        $word = new \PhpOffice\PhpWord\PhpWord();
        $word->addSection()->addText($text);
        $file = tempnam(sys_get_temp_dir(), 'doc');
        \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($file);
        $bytes = file_get_contents($file);
        unlink($file);

        return $bytes;
    }

    /** @param array<string, string|null> $entries name => content (null: remove) */
    private function rezip(string $zipBytes, array $entries): string
    {
        $file = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($file, $zipBytes);
        $zip = new \ZipArchive();
        $zip->open($file);
        foreach ($entries as $name => $content) {
            $content === null ? $zip->deleteName($name) : $zip->addFromString($name, $content);
        }
        $zip->close();
        $out = file_get_contents($file);
        unlink($file);

        return $out;
    }

    private function tempFile(string $bytes, string $ext = 'docx'): string
    {
        $file = tempnam(sys_get_temp_dir(), 'f').'.'.$ext;
        file_put_contents($file, $bytes);

        return $file;
    }

    private const PICT = '<w:p><w:r><w:pict><v:shape xmlns:v="urn:schemas-microsoft-com:vml" style="width:10pt;height:10pt">'
        .'<v:imagedata r:id="rIdOut"/></v:shape></w:pict></w:r></w:p>';

    private function external(string $target): string
    {
        return '<Relationship Id="rIdOut" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="'
            .$target.'" TargetMode="External"/>';
    }

    /**
     * Z03's check paired word/_rels/document.xml.rels with word/document.xml only. PhpWord reads the main part named in
     * _rels/.rels (here word/main.xml) with document.xml.rels: the picture came from the server's disk all the same.
     */
    public function test_a_renamed_main_part_cannot_bring_in_a_server_picture(): void
    {
        $secret = imagecreatetruecolor(4, 4);
        ob_start();
        imagepng($secret);
        Storage::put('arxeio/Φ.9/12-20261101_σάρωση.png', ob_get_clean());
        $target = Storage::path('arxeio/Φ.9/12-20261101_σάρωση.png');

        $docx = $this->docx('Κείμενο εγγράφου');
        $zip = new \ZipArchive();
        $zip->open($file = $this->tempFile($docx));
        $document = (string) $zip->getFromName('word/document.xml');
        $rels = (string) $zip->getFromName('word/_rels/document.xml.rels');
        $root = (string) $zip->getFromName('_rels/.rels');
        $zip->close();
        unlink($file);
        $crafted = $this->rezip($docx, [
            'word/main.xml' => preg_replace('~(<w:body>)~', '$1'.self::PICT, $document, 1),
            '_rels/.rels' => str_replace('Target="word/document.xml"', 'Target="word/main.xml"', $root),
            'word/_rels/document.xml.rels' => str_replace('</Relationships>', $this->external($target).'</Relationships>', $rels),
        ]);

        $this->assertTrue(OfficeImages::hasExternal($path = $this->tempFile($crafted)));
        unlink($path);

        $protocol = Protocol::factory()->number(1)->create();
        $a = Attachment::factory()->create(['protocol_id' => $protocol->id, 'name' => 'έγγραφο.docx', 'savedPath' => 'arxeio/test/έγγραφο.docx']);
        Storage::put($a->savedPath, $crafted);
        $html = $this->actingAs($this->admin())->get('/preview/'.$a->id)->assertOk()->getContent();
        $this->assertStringNotContainsString(base64_encode(Storage::get('arxeio/Φ.9/12-20261101_σάρωση.png')), $html);
        $this->assertStringNotContainsString('data:image', $html);
    }

    /** A header in a sub-folder has its relationships in word/_rels/sub/h.xml.rels: Z03's pattern never matched it */
    public function test_a_picture_in_a_part_of_a_sub_folder_is_found(): void
    {
        $crafted = $this->rezip($this->docx('x'), [
            'word/sub/h.xml' => '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
                .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'.self::PICT.'</w:hdr>',
            'word/_rels/sub/h.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .$this->external('http://10.0.0.5/internal.png').'</Relationships>',
        ]);
        $this->assertTrue(OfficeImages::hasExternal($path = $this->tempFile($crafted)));
        unlink($path);

        // review of Z17b: a part is found by its content, not its name (PhpWord reads a header named «header1.png»)
        $png = $this->rezip($this->docx('x'), [
            'word/header1.png' => '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
                .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'.self::PICT.'</w:hdr>',
            'word/_rels/header1.png.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .$this->external('/var/www/html/storage/app/arxeio/x.png').'</Relationships>',
        ]);
        $this->assertTrue(OfficeImages::hasExternal($path = $this->tempFile($png)), 'a header named .png');
        unlink($path);

        // review of Z17b: relationships after a long run of white space, or in UTF-16, are still read
        $rels = '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$this->external('http://10.0.0.5/internal.png').'</Relationships>';
        $header = '<w:hdr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'.self::PICT.'</w:hdr>';
        foreach (['white space' => str_repeat(' ', 600).str_replace('<?xml version="1.0"?>', '', $rels), 'UTF-16' => "\xFF\xFE".mb_convert_encoding(str_replace('version="1.0"', 'version="1.0" encoding="UTF-16"', $rels), 'UTF-16LE', 'UTF-8')] as $case => $xml) {
            $doc = $this->rezip($this->docx('x'), ['word/h.xml' => $header, 'word/_rels/h.xml.rels' => $xml]);
            $this->assertTrue(OfficeImages::hasExternal($path = $this->tempFile($doc)), $case);
            unlink($path);
        }

        // review of Z17b: a large header that begins «<!--ftyp» (a video's signature at byte 4) is still XML: unsafe
        $tricky = $this->rezip($this->docx('x'), ['word/h.xml' => '<!--ftyp-->'.str_repeat(' ', 33 * 1024 * 1024).$header,
            'word/_rels/h.xml.rels' => $rels]);
        $this->assertTrue(OfficeImages::hasExternal($path = $this->tempFile($tricky)));
        unlink($path);

        // review of Z17b: a header named like relationships («header1.xml.rels») is read for pictures too
        $named = $this->rezip($this->docx('x'), ['word/_rels/header1.xml.rels' => $header, 'word/_rels/_rels/header1.xml.rels.rels' => $rels]);
        $this->assertTrue(OfficeImages::hasExternal($path = $this->tempFile($named)));
        unlink($path);

        // a large photo is not a reason to refuse an ordinary document
        $photo = $this->rezip($this->docx('x'), ['word/media/image1.png' => "\x89PNG\r\n\x1A\n".str_repeat("\0", 33 * 1024 * 1024)]);
        $this->assertFalse(OfficeImages::hasExternal($path = $this->tempFile($photo)));
        unlink($path);

        // review of Z17b: a relationship part too large to read counts as unsafe (it is never unpacked here)
        $huge = $this->rezip($this->docx('x'), ['word/_rels/unused/nested.xml.rels' => '<'.str_repeat(' ', 33 * 1024 * 1024).'>']);
        $this->assertTrue(OfficeImages::hasExternal($path = $this->tempFile($huge)));
        unlink($path);

        $plain = $this->tempFile($this->docx('Απλό έγγραφο'));
        $this->assertFalse(OfficeImages::hasExternal($plain), 'an ordinary document is not affected');
        unlink($plain);
    }

    /** A few KB that unpack to more than the limit are not opened: no preview (the server would run out of memory), no stamp */
    public function test_an_archive_bomb_is_neither_previewed_nor_stamped(): void
    {
        config(['attachments.unpacked_max_mb' => 1]);
        $bomb = $this->rezip($this->docx('Βόμβα'), ['word/media/zeros.bin' => str_repeat("\0", 2 * 1024 * 1024)]);
        $this->assertLessThan(100 * 1024, strlen($bomb), 'small on the disk');
        $this->assertTrue(PackedFile::tooLarge($path = $this->tempFile($bomb)));
        unlink($path);
        $this->assertFalse(PackedFile::tooLarge($path = $this->tempFile($this->docx('Κανονικό'))));
        unlink($path);

        $protocol = Protocol::factory()->number(1)->create();
        $a = Attachment::factory()->create(['protocol_id' => $protocol->id, 'name' => 'βόμβα.docx', 'savedPath' => 'arxeio/test/βόμβα.docx']);
        Storage::put($a->savedPath, $bomb);
        $this->actingAs($this->admin())->get('/preview/'.$a->id)->assertOk()->assertSee('πολύ μεγάλο όταν ανοίξει');

        $stamp = app(\App\Services\Protocols\Stamp::class);
        $this->assertTrue($stamp->prepare($protocol));
        $stamp->apply($a->savedPath);
        $this->assertSame($bomb, Storage::get($a->savedPath), 'left as it is');
    }

    public function test_a_pdf_stream_that_unpacks_to_too_much_is_refused(): void
    {
        $was = PdfReader::$maxDecoded;
        PdfReader::$maxDecoded = 1024 * 1024;
        try {
            $stream = new \App\Services\Stamp\Pdf\PdfStream(['Filter' => new \App\Services\Stamp\Pdf\PdfName('FlateDecode')], gzcompress(str_repeat("\0", 2 * 1024 * 1024)));
            $this->expectException(\App\Services\Stamp\Pdf\PdfException::class);
            (new \ReflectionClass(PdfReader::class))->newInstanceWithoutConstructor()->decode($stream);
        } finally {
            PdfReader::$maxDecoded = $was;
        }
    }

    /** a PDF of one cross-reference stream (the reader reads it first, in its constructor) */
    private function xrefStreamPdf(string $dict, string $packed): string
    {
        $head = "%PDF-1.5\n";
        return $head . "1 0 obj\n<< /Type /XRef $dict /Filter /FlateDecode /Length " . strlen($packed) . " >>\nstream\n"
            . $packed . "\nendstream\nendobj\nstartxref\n" . strlen($head) . "\n%%EOF\n";
    }

    /** reads the PDF in another PHP with the server's memory limit: a fatal there is not a PdfException */
    private function readUnderMemoryLimit(string $pdf): string
    {
        $dir = sys_get_temp_dir() . '/z33-pdf-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/crafted.pdf", $pdf);
        file_put_contents("$dir/read.php", '<?php require $argv[1]; try { new App\Services\Stamp\Pdf\PdfReader(file_get_contents($argv[2])); echo "read"; }'
            . ' catch (App\Services\Stamp\Pdf\PdfException $e) { echo "refused: " . $e->getMessage(); }');
        try {
            $p = new \Symfony\Component\Process\Process([PHP_BINARY, '-d', 'memory_limit=256M', "$dir/read.php", base_path('vendor/autoload.php'), "$dir/crafted.pdf"]);
            $p->setTimeout(120)->run();
            return trim($p->getOutput() . ' ' . $p->getErrorOutput());
        } finally {
            @unlink("$dir/crafted.pdf");
            @unlink("$dir/read.php");
            @rmdir($dir);
        }
    }

    /**
     * Z33 (C9): numbers in a small PDF made the reader allocate without bound, a memory fatal that no catch (and no
     * markpdf fail-over) sees: /Columns of a PNG predictor (one row of 1 GB), and /Index counts of a cross-reference
     * stream of one-byte rows (60 million entries). Both are refused as a PDF it can not read.
     */
    public function test_a_pdf_whose_numbers_ask_for_unbounded_memory_is_refused(): void
    {
        $columns = $this->xrefStreamPdf('/Size 3 /W [1 2 1] /DecodeParms << /Predictor 12 /Columns 1000000000 >>', gzcompress(str_repeat("\0", 20)));
        $this->assertStringStartsWith('refused', $this->readUnderMemoryLimit($columns), 'before Z33: Allowed memory size exhausted');

        // the 60 MB of zero bytes compressed a megabyte at a time: the whole string and its copy inside gzcompress() came
        // to 120 MB at once, over the container's memory_limit (256 MB) once the tests before it held a little more
        $z = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
        $zeros = str_repeat("\0", 1_000_000);
        $stream = '';
        for ($i = 0; $i < 60; $i++) {
            $stream .= deflate_add($z, $zeros, ZLIB_NO_FLUSH);
        }
        $stream .= deflate_add($z, '', ZLIB_FINISH);
        $in = inflate_init(ZLIB_ENCODING_DEFLATE);
        $size = 0;
        foreach (str_split($stream, 500) as $piece) {
            $size += strlen(inflate_add($in, $piece));
        }
        $this->assertSame(60_000_000, $size, 'the same stream as before: 60 million zero bytes');
        $entries = $this->xrefStreamPdf('/Size 60000000 /W [1 0 0] /Index [0 60000000]', $stream);
        $this->assertLessThan(100_000, strlen($entries));
        $this->assertStringStartsWith('refused', $this->readUnderMemoryLimit($entries), 'before Z33: Allowed memory size exhausted');
    }

    /** «./backups» is arxeio/backups on the disk: its files showed among the database copies */
    public function test_the_backups_folder_cannot_be_reached_by_another_spelling(): void
    {
        $writer = $this->writer();
        foreach (['./backups', './/backups', ' . /Backups', 'backups/.', './backups/x'] as $folder) {
            $this->assertArrayHasKey('fakelos', $this->saveErrors(fn () => $this->saveProtocol($writer, ['fakelos' => $folder])), $folder);
        }
        $this->assertSame(0, Protocol::count());
    }

    /** «x.js » is stored and opened as x.js: the spaces and dots at the end do not hide the type */
    public function test_spaces_and_dots_at_the_end_do_not_hide_a_blocked_type(): void
    {
        foreach (['faktura.js ', 'faktura.hta.', 'a.vbs . ', 'odigies.chm', 'disk.iso', 'page.mhtml', 'cmd.library-ms'] as $name) {
            $this->assertStringContainsString('δεν επιτρέπεται', (string) SafeFile::refuse(UploadedFile::fake()->createWithContent($name, 'text')), "«{$name}»");
        }
        $this->assertNull(SafeFile::refuse(UploadedFile::fake()->createWithContent('έγγραφο.pdf', '%PDF-1.4')));
    }

    /**
     * Z36 (review of Z35 P2): FileNames::clean() drops invisible characters, so «faktura.js<ZWSP>» is stored as
     * «faktura.js». The check must see the type the stored name will have, not the one the browser sent.
     */
    public function test_invisible_characters_do_not_hide_a_blocked_type(): void
    {
        foreach (["faktura.js\u{200B}", "a.vb\u{200B}s", "x.ps1\u{202E}", "y.bat\u{FEFF}", "z.h\u{2060}ta", "w.cmd\u{200E} "] as $name) {
            $this->assertMatchesRegularExpression('~\.(js|vbs|ps1|bat|hta|cmd)$~', FileNames::clean($name), 'stored as a blocked type');
            $this->assertStringContainsString('δεν επιτρέπεται', (string) SafeFile::refuse(UploadedFile::fake()->createWithContent($name, 'text')), "«{$name}»");
        }
        $this->assertNull(SafeFile::refuse(UploadedFile::fake()->createWithContent("έγγραφο\u{200B}.pdf", '%PDF-1.4')));
    }

    public function test_readers_cannot_upload_and_uploads_need_a_signed_in_user(): void
    {
        $protocol = Protocol::factory()->number(1)->create();
        Livewire::actingAs($this->reader())->test(ProtocolForm::class, ['protocol' => $protocol])
            ->call('_startUpload', 'uploads', [['name' => 'a.pdf', 'size' => 10, 'type' => 'application/pdf']], true)
            ->assertForbidden();
        $this->assertContains('auth', (array) config('livewire.temporary_file_upload.middleware'));
    }

    /** 5/2025 and 5/2026 of one date in one folder: the second's file no longer overwrites the first's on the disk */
    public function test_a_file_of_another_protocol_with_the_same_stored_name_is_kept(): void
    {
        $first = Protocol::factory()->create(['protocolnum' => 5, 'etos' => 2025, 'protocoldate' => '2026-01-02', 'fakelos' => 'Φ.1']);
        Storage::put('arxeio/Φ.1/5-20260102_a.pdf', 'του 2025');
        Attachment::factory()->create(['protocol_id' => $first->id, 'name' => 'a.pdf', 'savedPath' => 'arxeio/Φ.1/5-20260102_a.pdf']);
        $second = Protocol::factory()->create(['protocolnum' => 5, 'etos' => 2026, 'protocoldate' => '2026-01-02', 'fakelos' => 'Φ.1', 'thema' => 'Δεύτερο']);

        $this->saveProtocol($this->admin(), ['protocolnum' => 5, 'etos' => 2026, 'protocoldate' => '02/01/2026', 'fakelos' => 'Φ.1',
            'thema' => 'Δεύτερο', 'att1' => UploadedFile::fake()->createWithContent('a.pdf', 'του 2026')], $second);

        $this->assertSame('του 2025', Storage::get('arxeio/Φ.1/5-20260102_a.pdf'), 'the first protocol keeps its file');
        $this->assertSame('του 2026', Storage::get(Attachment::where('protocol_id', $second->id)->sole()->savedPath));

        // review of Z17b: the same file uploaded again to the second protocol replaces its own «a (2).pdf»
        $this->saveProtocol($this->admin(), ['protocolnum' => 5, 'etos' => 2026, 'protocoldate' => '02/01/2026', 'fakelos' => 'Φ.1',
            'thema' => 'Δεύτερο', 'att1' => UploadedFile::fake()->createWithContent('a.pdf', 'του 2026, νέο')], $second->fresh());
        $own = Attachment::where('protocol_id', $second->id)->sole();
        $this->assertSame('του 2026, νέο', Storage::get($own->savedPath));
        $this->assertSame('arxeio/Φ.1/5-20260102_a (2).pdf', $own->savedPath);
        $this->assertSame('του 2025', Storage::get('arxeio/Φ.1/5-20260102_a.pdf'));

        // review of Z17b: two files «a.pdf» in one save both kept, also while another protocol owns the plain name
        $this->saveProtocol($this->admin(), ['protocolnum' => 5, 'etos' => 2026, 'protocoldate' => '02/01/2026', 'fakelos' => 'Φ.1',
            'thema' => 'Δεύτερο', 'att1' => UploadedFile::fake()->createWithContent('a.pdf', 'πρώτο'),
            'att2' => UploadedFile::fake()->createWithContent('a.pdf', 'δεύτερο')], $second->fresh());
        $contents = Attachment::where('protocol_id', $second->id)->get()->map(fn ($a) => Storage::get($a->savedPath))->sort()->values()->all();
        $this->assertSame(['δεύτερο', 'πρώτο'], $contents, 'both files of the save, each in its own row');
        $this->assertSame('του 2025', Storage::get('arxeio/Φ.1/5-20260102_a.pdf'));
    }

    /**
     * Codex review on #353 (Z41): another protocol owns «Report.pdf», this one «report (2).pdf»: uploading «report.pdf»
     * again replaces this protocol's «(2)», as for the same capitals (Z17b), and does not add «(3)», «(4)» each time.
     */
    public function test_a_file_uploaded_again_in_other_capitals_replaces_its_own_numbered_copy(): void
    {
        $first = Protocol::factory()->create(['protocolnum' => 5, 'etos' => 2025, 'protocoldate' => '2026-01-02', 'fakelos' => 'Φ.1']);
        Storage::put('arxeio/Φ.1/5-20260102_Report.pdf', 'του 2025');
        Attachment::factory()->create(['protocol_id' => $first->id, 'name' => 'Report.pdf', 'savedPath' => 'arxeio/Φ.1/5-20260102_Report.pdf']);
        $second = Protocol::factory()->create(['protocolnum' => 5, 'etos' => 2026, 'protocoldate' => '2026-01-02', 'fakelos' => 'Φ.1', 'thema' => 'Δεύτερο']);
        $save = fn (string $content) => $this->saveProtocol($this->admin(), ['protocolnum' => 5, 'etos' => 2026, 'protocoldate' => '02/01/2026',
            'fakelos' => 'Φ.1', 'thema' => 'Δεύτερο', 'att1' => UploadedFile::fake()->createWithContent('report.pdf', $content)], $second->fresh());

        $save('πρώτο');
        $own = Attachment::where('protocol_id', $second->id)->sole();
        $this->assertSame('arxeio/Φ.1/5-20260102_report (2).pdf', $own->savedPath);
        $save('δεύτερο');
        $this->assertSame([$own->id], Attachment::where('protocol_id', $second->id)->pluck('id')->all(), 'no «(3)»');
        $this->assertSame('δεύτερο', Storage::get($own->savedPath));
        $this->assertSame('του 2025', Storage::get('arxeio/Φ.1/5-20260102_Report.pdf'));
        $this->assertCount(2, Storage::allFiles('arxeio/Φ.1'));
    }

    /**
     * Codex review on #353 (Z41): the protocol's own file is found by its name as well as by its path, so a file stored
     * under an older rule is still replaced when uploaded again: a «(2)» that had to be shortened to fit 160 characters,
     * a name with a dot at its end, a Mac's decomposed name (both cleaned differently now).
     */
    public function test_a_file_stored_under_an_older_rule_is_still_replaced(): void
    {
        $first = Protocol::factory()->create(['protocolnum' => 5, 'etos' => 2025, 'protocoldate' => '2026-01-02', 'fakelos' => 'Φ.1']);
        $long = str_repeat('a', 180).'.pdf';
        $taken = 'arxeio/Φ.1/'.\App\Support\FileNames::fit('5-20260102_', $long, 'arxeio/Φ.1');
        Storage::put($taken, 'του 2025');
        Attachment::factory()->create(['protocol_id' => $first->id, 'name' => $long, 'savedPath' => $taken]);
        $second = Protocol::factory()->create(['protocolnum' => 5, 'etos' => 2026, 'protocoldate' => '2026-01-02', 'fakelos' => 'Φ.1', 'thema' => 'Δεύτερο']);
        $save = fn (string $name, string $content) => $this->saveProtocol($this->admin(), ['protocolnum' => 5, 'etos' => 2026,
            'protocoldate' => '02/01/2026', 'fakelos' => 'Φ.1', 'thema' => 'Δεύτερο', 'att1' => UploadedFile::fake()->createWithContent($name, $content)], $second->fresh());

        // a long name next to another protocol's: its «(2)» is shortened; uploaded again, that one is replaced
        $save($long, 'πρώτο');
        $own = Attachment::where('protocol_id', $second->id)->sole();
        $this->assertStringContainsString(' (2)', $own->savedPath);
        $save($long, 'δεύτερο');
        $this->assertSame([$own->id], Attachment::where('protocol_id', $second->id)->pluck('id')->all(), 'no «(3)»');
        $this->assertSame('δεύτερο', Storage::get($own->savedPath));
        $this->assertSame('του 2025', Storage::get($taken));

        // stored before Z41 with a dot at its end, and decomposed: uploaded again, each is replaced, no second row
        foreach (['invoice.pdf.' => 'invoice.pdf.', \Normalizer::normalize('Αίτηση.pdf', \Normalizer::FORM_D) => 'Αίτηση.pdf'] as $old => $upload) {
            Storage::put("arxeio/Φ.1/5-20260102_$old", 'παλιό');
            $row = Attachment::factory()->create(['protocol_id' => $second->id, 'name' => $old, 'savedPath' => "arxeio/Φ.1/5-20260102_$old"]);
            $count = Attachment::where('protocol_id', $second->id)->count();
            $save($upload, 'νέο');
            $this->assertSame($count, Attachment::where('protocol_id', $second->id)->count(), "$upload: no second row");
            $this->assertSame('νέο', Storage::get($row->fresh()->savedPath));
        }
    }

    /** Thousands of parameters in one header were joined in a loop over the whole header for each: minutes */
    public function test_an_e_mail_with_thousands_of_header_parameters_is_read_quickly(): void
    {
        $params = '';
        for ($i = 0; $i < 6000; $i++) {
            $params .= ";\r\n a{$i}*0=x";
        }
        $raw = "From: a@example.org\r\nSubject: test\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"b\"\r\n\r\n"
            ."--b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nΚείμενο\r\n"
            ."--b\r\nContent-Type: application/pdf; name*0*=utf-8''%CE%B1; name*1=.pdf{$params}\r\nContent-Disposition: attachment\r\n\r\nPDF\r\n--b--\r\n";

        $start = microtime(true);
        $summary = \App\Support\Mail\MailContent::summary(MailParser::parse($raw));
        $this->assertLessThan(3.0, microtime(true) - $start, 'seconds');
        $this->assertSame('α.pdf', $summary['attachments'][0]['name'] ?? null, 'the continued name is still joined');
    }

    /** An e-mail too large to download stands in with its headers; registering it is refused with a reason */
    public function test_an_e_mail_too_large_to_download_is_shown_but_not_registered(): void
    {
        $this->setting('defaultImapEmail', 'default');
        config(['imap.deferred_inbox' => false]);
        $mailbox = FakeMailbox::install($this->app);
        $mailbox->messages = [7 => ImapMailbox::tooLarge("From: Σχολείο <school@example.org>\r\nSubject: Μεγάλο αρχείο\r\nContent-Type: multipart/mixed; boundary=\"x\"\r\n", 60 * 1048576)];

        $writer = $this->writer();
        $page = Livewire::actingAs($writer)->test(EmailInbox::class)->assertSee('Μεγάλο αρχείο')->assertSee('πολύ μεγάλο (60 MB)');
        $page->set('forms.7.fakelos', 'Φ.1')->call('register', 7, false)->assertHasErrors('forms.7.form');
        $this->assertSame(0, Protocol::count());
    }

    /**
     * Z33 (C44): the upload endpoint takes 20 requests a minute per user, and a file over half the limit goes up alone:
     * the 21st large file of a minute was refused with «ίσως είναι πολύ μεγάλο ή διακόπηκε η σύνδεση», which was wrong,
     * and was missing from the protocol. Refused by the throttle, the form now says how long to wait (the page waits and
     * sends that batch again) instead of the misleading message; what the page finally gives up on is named.
     */
    public function test_a_batch_refused_by_the_upload_throttle_waits_and_is_not_called_too_large(): void
    {
        $writer = $this->writer();
        // the endpoint's own throttle (config/livewire.php), on a route of its own, as the upload requests use it
        \Illuminate\Support\Facades\Route::middleware(['web', ...(array) config('livewire.temporary_file_upload.middleware')])
            ->post('/z33-upload-probe', fn () => 'ok');
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($writer)->post('/z33-upload-probe')->assertOk();
        }
        $this->actingAs($writer)->post('/z33-upload-probe')->assertStatus(429);

        $this->assertGreaterThan(0, ProtocolForm::uploadWaitFor($writer));
        $this->assertSame(0, ProtocolForm::uploadWaitFor($this->writer()), 'per user');
        Livewire::actingAs($writer)->test(ProtocolForm::class)
            ->call('newSelection')
            ->call('_uploadErrored', 'picked', null, true)->assertHasNoErrors('picked')
            ->call('uploadWait')->assertReturned(fn ($seconds) => $seconds > 0 && $seconds <= 60)
            ->call('uploadGaveUp', ['σάρωση 21.pdf', 'σάρωση 22.pdf'])->assertHasErrors('picked')
            ->assertSee('Δεν ανέβηκαν, γιατί στάλθηκαν πολλά αρχεία σε λίγο χρόνο: «σάρωση 21.pdf», «σάρωση 22.pdf».');

        // any other failure keeps its message
        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->call('_uploadErrored', 'picked', null, true)->assertHasErrors('picked');
    }

    /**
     * Z33 (C12): an e-mail of several MB with its file, an encoded subject (as almost every e-mail has), invented.
     * $size: bytes of the attached file.
     */
    private static function largeEml(int $size, string $subject): string
    {
        return "From: =?UTF-8?B?".base64_encode('Σχολείο Δοκιμής')."?= <school@example.org>\r\nSubject: =?UTF-8?B?".base64_encode($subject)."?=\r\n"
            ."Date: Thu, 05 Mar 2026 10:15:00 +0200\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"b\"\r\n\r\n"
            ."--b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nΣας στέλνω το αρχείο.\r\n"
            ."--b\r\nContent-Type: application/pdf; name=\"scan.pdf\"\r\nContent-Disposition: attachment; filename=\"scan.pdf\"\r\n"
            ."Content-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode(str_repeat('%PDF-1.4 scan ', intdiv($size, 14))))."--b--\r\n";
    }

    /**
     * Z33 (C12): parsing a large e-mail keeps no second and third copy of it in memory (the line-by-line walk of
     * MailParser::normalize() held about 2.7 times the e-mail: with the page's other e-mails, past memory_limit, a fatal
     * error no catch sees, on every visit).
     */
    public function test_a_large_e_mail_is_parsed_without_copies_of_it_in_memory(): void
    {
        $raw = self::largeEml(6 << 20, 'Σάρωση');
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $summary = \App\Support\Mail\MailContent::summary(MailParser::parse($raw));

        $this->assertLessThan(strlen($raw), memory_get_peak_usage() - $before, 'bytes held beyond the e-mail itself (was 2.7 times it)');
        $this->assertSame('Σάρωση', $summary['subject']);
        $this->assertSame('scan.pdf', $summary['attachments'][0]['name']);
    }

    /**
     * Z33 (C12): a page of large e-mails is read one e-mail at a time (Inbox::load() returned every raw e-mail of the
     * page, also when their summaries were cached already), and a visit with the summaries cached reads none of them.
     */
    public function test_a_page_of_large_e_mails_holds_one_at_a_time(): void
    {
        $mailbox = FakeMailbox::install($this->app);
        $size = 4 << 20;
        foreach (range(1, 4) as $uid) {
            $mailbox->messages[$uid] = self::largeEml($size, "Σάρωση $uid");
        }
        $one = strlen($mailbox->messages[1]);
        $inbox = app(\App\Services\Mail\Inbox::class);
        $open = fn () => $inbox->page($mailbox, now()->subDays(30), 1, 4, false);

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $page = $open();
        $this->assertLessThan(2.5 * $one, memory_get_peak_usage() - $before, 'first visit: one e-mail at a time (was 7 times one)');
        $this->assertSame(['Σάρωση 1', 'Σάρωση 2', 'Σάρωση 3', 'Σάρωση 4'], array_map(fn ($m) => $m->summary['subject'], $page->messages));

        unset($page);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $page = $open();
        $this->assertLessThan(0.5 * $one, memory_get_peak_usage() - $before, 'summaries cached: no e-mail read');
        $this->assertCount(4, $page->messages);
    }
}
