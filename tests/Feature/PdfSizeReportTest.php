<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\Protocol;
use App\Services\Attachments\PdfSizeAnalysis;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PdfBuilder;

/**
 * PC01: `attachments:pdf-report` and PdfSizeAnalysis: which PDFs may be compressed (never a signed one), how much their
 * scanned pictures would shrink at a lower resolution and JPEG quality, totals only; nothing is changed.
 */
class PdfSizeReportTest extends FeatureTestCase
{
    /** a busy picture (shapes and specks), as a scan is: $w × $h pixels */
    private static function picture(int $w, int $h): \GdImage
    {
        mt_srand(7);
        $img = imagecreatetruecolor($w, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 245, 245, 240));
        for ($i = 0; $i < 300; $i++) {
            $c = imagecolorallocate($img, mt_rand(0, 200), mt_rand(0, 200), mt_rand(0, 200));
            imagefilledellipse($img, mt_rand(0, $w), mt_rand(0, $h), mt_rand(5, 80), mt_rand(5, 80), $c);
        }
        for ($i = 0; $i < $w * $h / 12; $i++) {
            $g = mt_rand(0, 255);
            imagesetpixel($img, mt_rand(0, $w - 1), mt_rand(0, $h - 1), imagecolorallocate($img, $g, $g, $g));
        }
        mt_srand();
        return $img;
    }

    private static function jpeg(\GdImage $img, int $quality): string
    {
        ob_start();
        imagejpeg($img, null, $quality);
        return (string) ob_get_clean();
    }

    /** one page of $pageW × $pageH points with one picture over all of it */
    private static function scan(string $imageDict, string $data, int $pageW = 72, int $pageH = 108, string $catalogExtra = '', string $trailerExtra = ''): string
    {
        return PdfBuilder::objects([
            1 => "<< /Type /Catalog /Pages 2 0 R $catalogExtra>>",
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $pageW $pageH] /Resources << /XObject << /Im0 5 0 R >> >> /Contents 4 0 R >>",
            4 => ['<<', "q $pageW 0 0 $pageH 0 0 cm /Im0 Do Q"],
            5 => ["<< /Type /XObject /Subtype /Image $imageDict", $data],
        ], $trailerExtra);
    }

    /** 600 × 900 pixels on a page of 1 × 1.5 inches: a 600 dpi colour scan, JPEG quality 95 */
    private static function scan600(): string
    {
        return self::scan('/Width 600 /Height 900 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode', self::jpeg(self::picture(600, 900), 95));
    }

    public function test_a_high_resolution_scan_is_measured_and_shrinks_when_encoded_again(): void
    {
        $r = (new PdfSizeAnalysis(200, 80))->analyse(self::scan600(), true);

        $this->assertNull($r['skip']);
        $this->assertSame(1, $r['pages']);
        $this->assertCount(1, $r['images']);
        $img = $r['images'][0];
        $this->assertSame('colour-jpeg', $img['kind']);
        $this->assertSame(600.0, $img['dpi']);
        $this->assertSame('colour-jpeg|over 500 dpi', $img['bucket']);
        $this->assertLessThan($img['bytes'] * 0.3, $img['estimate'], 'a third of the resolution, lower quality: far smaller');

        $untried = (new PdfSizeAnalysis(200, 80))->analyse(self::scan600(), false);
        $this->assertNull($untried['images'][0]['estimate'], 'not in the sample: left for the projection');
    }

    public function test_a_scan_already_at_a_modest_resolution_and_quality_saves_little_and_never_grows(): void
    {
        // 600 × 900 pixels on 4 × 6 inches: 150 dpi, JPEG quality 70 (below the target 80)
        $pdf = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode', self::jpeg(self::picture(600, 900), 70), 288, 432);
        $img = (new PdfSizeAnalysis(200, 80))->analyse($pdf, true)['images'][0];

        $this->assertSame(150.0, $img['dpi']);
        $this->assertSame($img['bytes'], $img['estimate'], 'encoding it again would make it larger: counted as it is');
    }

    public function test_an_unpacked_grey_picture_is_rebuilt_through_gd_too(): void
    {
        $img = self::picture(600, 900);
        imagefilter($img, IMG_FILTER_GRAYSCALE);
        $raw = '';
        for ($y = 0; $y < 900; $y++) {
            for ($x = 0; $x < 600; $x++) {
                $raw .= chr(imagecolorat($img, $x, $y) & 0xFF);
            }
        }
        $pdf = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode', gzcompress($raw));
        $r = (new PdfSizeAnalysis(200, 80))->analyse($pdf, true)['images'][0];

        $this->assertSame('grey-raw', $r['kind']);
        $this->assertNotNull($r['estimate']);
        $this->assertLessThan($r['bytes'] * 0.5, $r['estimate']);
    }

    /**
     * Codex review on #303: an unpacked colour picture is measured with its own colours (red and blue not swapped) and
     * not mirrored: exactly what GD makes of the same pixels
     */
    public function test_an_unpacked_colour_picture_is_measured_exactly_as_it_is(): void
    {
        [$w, $h] = [301, 450];   // a row of 903 bytes: not a multiple of 4, so the BMP rows are padded
        $img = imagecreatetruecolor($w, $h);
        mt_srand(11);
        for ($y = 0; $y < $h; $y += 3) {
            for ($x = 0; $x < $w; $x += 3) {
                imagefilledrectangle($img, $x, $y, $x + 2, $y + 2, imagecolorallocate($img, mt_rand(120, 255), mt_rand(0, 40), $x % 256));
            }
        }
        mt_srand();
        $raw = '';
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $raw .= chr(($c >> 16) & 0xFF) . chr(($c >> 8) & 0xFF) . chr($c & 0xFF);
            }
        }
        // 301 × 450 pixels on 1.5 × 2.25 inches: about 200 dpi, so it is not scaled, only saved again as JPEG 80
        $pdf = self::scan("/Width $w /Height $h /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode", gzcompress($raw), 108, 162);
        $r = (new PdfSizeAnalysis(200, 80))->analyse($pdf, true)['images'][0];

        $this->assertSame('colour-raw', $r['kind']);
        $this->assertSame(strlen(self::jpeg($img, 80)), $r['estimate'], 'the same bytes GD writes for the true picture');
    }

    /** Codex review on #303: TIFF Predictor 2 is not undone by the reader, so such a picture is counted as unchanged */
    public function test_a_picture_packed_with_the_tiff_predictor_is_left_as_it_is(): void
    {
        $data = gzcompress(str_repeat("\x01", 600 * 900));
        $plain = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode', $data);
        $tiff = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /DecodeParms << /Predictor 2 /Colors 1 /Columns 600 >>', $data);
        $png = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /DecodeParms [<< /Predictor 12 /Columns 600 >>]', gzcompress(str_repeat("\x00" . str_repeat("\x01", 600), 900)));

        $this->assertSame('grey-raw', (new PdfSizeAnalysis())->analyse($plain, true)['images'][0]['kind']);
        $img = (new PdfSizeAnalysis())->analyse($tiff, true)['images'][0];
        $this->assertSame(['other', strlen($data)], [$img['kind'], $img['estimate']]);
        $this->assertSame('grey-raw', (new PdfSizeAnalysis())->analyse($png, true)['images'][0]['kind'], 'PNG predictors are undone: tried');
    }

    public function test_black_and_white_pictures_are_estimated_by_area_and_other_kinds_left_alone(): void
    {
        $data = str_repeat("\x55", 5000);
        $mono = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceGray /BitsPerComponent 1 /Filter /CCITTFaxDecode', $data);
        $img = (new PdfSizeAnalysis())->analyse($mono, true)['images'][0];
        $this->assertSame('bilevel', $img['kind']);
        $this->assertSame(1250, $img['estimate'], '600 → 300 dpi: a quarter of the area');

        $cmyk = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceCMYK /BitsPerComponent 8 /Filter /DCTDecode', $data);
        $img = (new PdfSizeAnalysis())->analyse($cmyk, true)['images'][0];
        $this->assertSame(['other', 5000], [$img['kind'], $img['estimate']], 'GD cannot rebuild CMYK: unchanged');

        $jpx = self::scan('/Width 600 /Height 900 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /JPXDecode', $data);
        $this->assertSame('other', (new PdfSizeAnalysis())->analyse($jpx, true)['images'][0]['kind']);
    }

    public function test_a_small_logo_on_a_page_is_not_taken_for_a_scan(): void
    {
        // 300 × 100 pixels on an A4 page: at most 300 / 8.3 ≈ 36 dpi against the page
        $pdf = self::scan('/Width 300 /Height 100 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode', self::jpeg(self::picture(300, 100), 95), 595, 842);
        $img = (new PdfSizeAnalysis())->analyse($pdf, true)['images'][0];
        $this->assertLessThan(40, $img['dpi']);
        $this->assertSame('colour-jpeg|up to 160 dpi', $img['bucket']);
    }

    public function test_pictures_inside_forms_are_found_once(): void
    {
        $jpeg = self::jpeg(self::picture(600, 900), 95);
        $pdf = PdfBuilder::objects([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R 7 0 R] /Count 2 /MediaBox [0 0 72 108] >>',
            3 => '<< /Type /Page /Parent 2 0 R /Resources << /XObject << /Fm0 6 0 R >> >> /Contents 4 0 R >>',
            7 => '<< /Type /Page /Parent 2 0 R /Resources << /XObject << /Fm0 6 0 R /Im0 5 0 R >> >> /Contents 4 0 R >>',
            4 => ['<<', '/Fm0 Do'],
            5 => ['<< /Type /XObject /Subtype /Image /Width 600 /Height 900 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode', $jpeg],
            6 => ['<< /Type /XObject /Subtype /Form /BBox [0 0 72 108] /Resources << /XObject << /Im0 5 0 R >> >>', 'q 72 0 0 108 0 0 cm /Im0 Do Q'],
        ]);
        $r = (new PdfSizeAnalysis())->analyse($pdf, false);
        $this->assertSame(2, $r['pages']);
        $this->assertCount(1, $r['images'], 'the same picture on two pages, through a form: counted once');
        $this->assertSame(strlen($jpeg), $r['imageBytes']);
    }

    public function test_a_file_with_a_damaged_index_is_read_by_the_looser_pass(): void
    {
        $good = self::scan600();
        $broken = preg_replace('/startxref\s+\d+/', 'startxref 7', $good);   // the index is not where it says
        $r = (new PdfSizeAnalysis(200, 80))->analyse($broken, true);

        $this->assertNull($r['skip']);
        $this->assertTrue($r['loose']);
        $this->assertSame(1, $r['pages']);
        $strict = (new PdfSizeAnalysis(200, 80))->analyse($good, true);
        $this->assertFalse($strict['loose']);
        $this->assertSame($strict['images'], $r['images'], 'the same picture, resolution and estimate');

        $this->assertSame('signed', (new PdfSizeAnalysis())->analyse($broken . '<< /ByteRange [0 1 2 3] >>', true)['skip']);
        $this->assertSame('encrypted', (new PdfSizeAnalysis())->analyse(str_replace('/Root 1 0 R', '/Root 1 0 R /Encrypt 9 0 R', $broken), true)['skip']);
        $this->assertSame('form', (new PdfSizeAnalysis())->analyse(str_replace('/Type /Catalog', '/Type /Catalog /AcroForm << /Fields [9 0 R] >>', $broken), true)['skip']);
    }

    /** Codex review on #303: PDF/A named only inside a packed metadata stream */
    public function test_pdfa_is_found_also_in_packed_metadata(): void
    {
        $xmp = '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:Description pdfaid:part="2" pdfaid:conformance="B"/></x:xmpmeta>';
        $pdf = PdfBuilder::objects([
            1 => '<< /Type /Catalog /Pages 2 0 R /Metadata 6 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 72 108] /Contents 4 0 R >>',
            4 => ['<<', 'q Q'],
            6 => ['<< /Type /Metadata /Subtype /XML /Filter /FlateDecode', gzcompress($xmp)],
        ]);
        $this->assertStringNotContainsString('pdfaid', $pdf, 'not in the raw bytes');
        $this->assertSame('pdfa', (new PdfSizeAnalysis())->analyse($pdf, true)['skip']);
    }

    /** Codex review on #303: a picture's property that cannot be read makes the file «not understood», nothing more */
    public function test_a_picture_with_an_unreadable_property_makes_the_file_unreadable_not_the_report_fail(): void
    {
        $broken = PdfBuilder::objects([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 72 108] /Resources << /XObject << /Im0 5 0 R >> >> /Contents 4 0 R >>',
            4 => ['<<', '/Im0 Do'],
            5 => ['<< /Type /XObject /Subtype /Image /Width 9 0 R /Height 900 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode', 'x'],
            9 => '@@ not a value',
        ]);
        $this->assertSame('unreadable', (new PdfSizeAnalysis())->analyse($broken, true)['skip']);

        $this->protocol(2026, ['χαλασμένο.pdf' => $broken, 'σάρωση.pdf' => self::scan600()]);
        $this->assertSame(0, Artisan::call('attachments:pdf-report', ['--sample' => 'all']));
        $out = Artisan::output();
        $this->assertMatchesRegularExpression('/not understood by the analysis\s+\| 1 /', $out);
        $this->assertMatchesRegularExpression('/could be compressed\s+\| 1 /', $out);
    }

    /** Codex review on #303: an e-mail kept as .html holds no attachment, so its PDFs are not «also in the e-mail» */
    public function test_an_email_kept_as_html_does_not_count_as_a_second_copy(): void
    {
        $this->protocol(2026, ['σάρωση.pdf' => self::scan600(), 'email_20261201_101500.html' => '<p>κείμενο</p>']);
        Artisan::call('attachments:pdf-report', ['--sample' => 'all']);
        $out = Artisan::output();
        $this->assertMatchesRegularExpression('/stored e-mails \(\.eml \/ \.html\)\s+\| 1 /', $out, 'still counted among the stored e-mails');
        $this->assertStringContainsString('Registered from an e-mail kept as .eml (it holds them again): 0,', $out);
    }

    /** Codex review on #303: an .eml dropped on Νέο keeps its own name, and it holds the attachments too */
    public function test_an_eml_dropped_on_the_form_counts_as_a_stored_email(): void
    {
        $this->protocol(2026, ['Πίνακας Α.pdf' => self::scan600(), 'Αποστολή.eml' => "From: a@b.example\r\n\r\nx"]);
        Artisan::call('attachments:pdf-report', ['--sample' => 'all']);
        $out = Artisan::output();
        $this->assertMatchesRegularExpression('/stored e-mails \(\.eml \/ \.html\)\s+\| 1 /', $out);
        $this->assertStringContainsString('Registered from an e-mail kept as .eml (it holds them again): 1,', $out);
        $this->assertStringNotContainsString('Αποστολή', $out);
    }

    public function test_files_that_must_not_be_rewritten_are_left_alone(): void
    {
        $a = new PdfSizeAnalysis();
        $plain = '/Width 10 /Height 10 /ColorSpace /DeviceGray /BitsPerComponent 8';

        // a signature: found in the raw bytes, even in a file the reader does not understand
        $sig = "<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached /ByteRange [0 100 200 300] /Contents <00> >>";
        $this->assertSame('signed', $a->analyse(self::scan($plain, 'x', catalogExtra: '/AcroForm << /SigFlags 3 >>') . $sig, true)['skip']);
        $this->assertSame('signed', $a->analyse("%PDF-1.7\ngarbage $sig", true)['skip']);
        $this->assertSame('signed', $a->analyse(self::scan($plain, 'x') . '<< /Type /DocTimeStamp /ByteRange [0 1 2 3] >>', true)['skip']);
        $this->assertSame('signed', $a->analyse(self::scan($plain, 'x', catalogExtra: '/Perms << /DocMDP 9 0 R >>'), true)['skip'], 'certified');

        $this->assertFalse(PdfSizeAnalysis::signed(self::scan($plain, 'x')), 'an ordinary file is not signed');

        $this->assertSame('encrypted', $a->analyse(self::scan($plain, 'x', trailerExtra: '/Encrypt << /Filter /Standard >> '), true)['skip']);
        $this->assertSame('form', $a->analyse(self::scan($plain, 'x', catalogExtra: '/AcroForm << /Fields [9 0 R] >>'), true)['skip']);
        $this->assertNull($a->analyse(self::scan($plain, 'x', catalogExtra: '/AcroForm << /Fields [] >>'), true)['skip'], 'an empty form is no form');
        $this->assertSame('embedded', $a->analyse(self::scan($plain, 'x', catalogExtra: '/Names << /EmbeddedFiles << /Names [] >> >>'), true)['skip']);
        $this->assertSame('pdfa', $a->analyse(self::scan($plain, 'x') . "<rdf:Description pdfaid:part=\"1\"/>", true)['skip']);
        $this->assertSame('unreadable', $a->analyse("%PDF-1.4\nnot really a PDF", true)['skip']);
        $this->assertSame('unreadable', $a->analyse('not a PDF at all', true)['skip']);
    }

    /** a protocol with files stored as named; returns the protocol */
    private function protocol(int $year, array $files): Protocol
    {
        $p = Protocol::factory()->create(['etos' => $year]);
        foreach ($files as $name => $bytes) {
            $path = "arxeio/test/{$p->id}_$name";
            if ($bytes !== null) {
                Storage::put($path, $bytes);
            }
            Attachment::factory()->create(['protocol_id' => $p->id, 'name' => $name, 'savedPath' => $path, 'mimeType' => str_ends_with($name, '.pdf') ? 'application/pdf' : 'message/rfc822']);
        }
        return $p;
    }

    public function test_the_report_counts_what_may_be_compressed_and_what_it_saves_totals_only(): void
    {
        $scan = self::scan600();
        $this->protocol(2025, ['Σάρωση Δοκιμής.pdf' => $scan]);
        $this->protocol(2026, ['Απόφαση Υπογεγραμμένη.pdf' => self::scan600() . '<< /Type /Sig /ByteRange [0 1 2 3] >>']);
        $this->protocol(2026, ['Σάρωση από email.pdf' => $scan, 'email_20261201_101500.eml' => "From: a@b.example\r\n\r\n" . base64_encode($scan)]);
        $this->protocol(2026, ['Χαμένο.pdf' => null]);
        $this->protocol(2026, ['Σημείωμα.docx' => 'PK not a pdf']);
        $trashed = $this->protocol(2026, ['Στον κάδο.pdf' => $scan]);
        Attachment::where('protocol_id', $trashed->id)->first()->delete();

        $this->assertSame(0, Artisan::call('attachments:pdf-report', ['--sample' => 'all']));
        $out = Artisan::output();

        $this->assertMatchesRegularExpression('/\| PDF\s+\| 4 /', $out, 'four PDFs, the one in the trash left out');
        $this->assertMatchesRegularExpression('/stored e-mails \(\.eml \/ \.html\)\s+\| 1 /', $out);
        $this->assertMatchesRegularExpression('/file not found on disk\s+\| 1 /', $out);
        $this->assertMatchesRegularExpression('/digitally signed or timestamped\s+\| 1 /', $out);
        $this->assertMatchesRegularExpression('/could be compressed\s+\| 2 /', $out);
        $this->assertStringContainsString('Mostly pictures (scans): 2 of 2. Registered from an e-mail kept as .eml (it holds them again): 1,', $out);
        $this->assertStringContainsString('Tried for real: the pictures of 2 PDFs', $out);
        $this->assertMatchesRegularExpression('/colour, JPEG\s+\| over 500 dpi/', $out);
        $this->assertMatchesRegularExpression('/every PDF that could be compressed\s+\| 2 /', $out);
        $this->assertMatchesRegularExpression('/\| 2025\s+\| 1 /', $out);
        $this->assertMatchesRegularExpression('/\| 2026\s+\| 1 /', $out);
        // the files are small: none saves the default 1 MB; with no minimum both are worth it
        $this->assertMatchesRegularExpression('/worth it \(≥ 25% and ≥ 1 MB\)\s+\| 0 /', $out);
        foreach (['Σάρωση', 'Δοκιμής', 'Υπογεγραμμένη', 'Χαμένο', 'arxeio', 'email_2026', 'a@b.example'] as $private) {
            $this->assertStringNotContainsString($private, $out, 'totals only');
        }

        Artisan::call('attachments:pdf-report', ['--sample' => 'all', '--min-mb' => 0]);
        $out = Artisan::output();
        $this->assertMatchesRegularExpression('/worth it \(≥ 25% and ≥ 0 MB\)\s+\| 2 /', $out);
        $this->assertMatchesRegularExpression('/\| 2026\s+\| 1\s+\| [\d,]+ MB\s+\| 1 /', $out);

        $this->assertSame(1, Attachment::onlyTrashed()->count(), 'nothing changed');
        $this->assertSame($scan, Storage::get(Attachment::where('name', 'Σάρωση Δοκιμής.pdf')->value('savedPath')), 'the files are only read');
    }

    public function test_files_outside_the_sample_are_projected_from_the_tried_ones(): void
    {
        $scan = self::scan600();
        $this->protocol(2026, ['α.pdf' => $scan, 'β.pdf' => $scan, 'γ.pdf' => $scan]);

        Artisan::call('attachments:pdf-report', ['--sample' => 'all', '--min-mb' => 0]);
        preg_match('/every PDF that could be compressed\s+\|\s*3\s*\|\s*([\d,]+) MB\s*\|\s*([\d,]+) MB/', Artisan::output(), $all);

        Artisan::call('attachments:pdf-report', ['--sample' => 1, '--min-mb' => 0]);
        $out = Artisan::output();
        $this->assertStringContainsString('Tried for real: the pictures of 1 PDFs', $out);
        preg_match('/every PDF that could be compressed\s+\|\s*3\s*\|\s*([\d,]+) MB\s*\|\s*([\d,]+) MB/', $out, $projected);
        $this->assertSame($all[2], $projected[2], 'the same files: the projection gives what trying all of them gave');

        Artisan::call('attachments:pdf-report', ['--sample' => 0, '--min-mb' => 0]);
        $out = Artisan::output();
        $this->assertStringContainsString('counted as unchanged', $out, 'nothing tried: nothing to project from');
        $this->assertMatchesRegularExpression('/every PDF that could be compressed\s+\|\s*3\s*\|\s*[\d,]+ MB\s*\|\s*0,0 MB/', $out);
    }

    public function test_wrong_settings_are_refused(): void
    {
        $this->assertSame(1, Artisan::call('attachments:pdf-report', ['--dpi' => 50]));
        $this->assertSame(1, Artisan::call('attachments:pdf-report', ['--quality' => 99]));
        $this->assertSame(1, Artisan::call('attachments:pdf-report', ['--sample' => 'some']));
        $this->assertSame(0, Artisan::call('attachments:pdf-report'));
        $this->assertStringContainsString('No PDF attachments.', Artisan::output());
    }
}
