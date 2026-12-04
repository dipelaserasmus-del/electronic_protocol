<?php

namespace Tests\Feature;

use App\Livewire\ProtocolForm;
use App\Models\Protocol;
use App\Support\SafeFile;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\PdfBuilder;

/**
 * R1y (owner, 2026-12-04): an e-mail saved by Thunderbird was refused when dropped in a new protocol («δεν επιτρέπεται:
 * είδος αρχείου που μπορεί να εκτελέσει κώδικα»), its PDF on its own was not. The file starts with Thunderbird's
 * «X-Mozilla-Status» lines, libmagic does not take them for mail headers, finds the HTML part's «<!DOCTYPE html>»
 * in the first 4 KB and says text/html. Invented e-mail, with the same layout.
 */
class ThunderbirdEmlTest extends FeatureTestCase
{
    /** Thunderbird's «Αποθήκευση ως»: its own lines first, a short text part, then the HTML part early in the file */
    private function thunderbird(string $headersOnTop = "X-Mozilla-Status: 0001\r\nX-Mozilla-Status2: 00000000\r\n"): string
    {
        $pdf = chunk_split(base64_encode(PdfBuilder::make()), 76, "\r\n");
        return $headersOnTop
            ."Return-Path: <school@example.test>\r\n"
            ."Message-ID: <tb1@example.test>\r\n"
            ."Date: Fri, 4 Dec 2026 07:35:43 +0200\r\n"
            ."MIME-Version: 1.0\r\n"
            ."User-Agent: Mozilla Thunderbird\r\n"
            ."Subject: =?UTF-8?B?".base64_encode('Fwd: ΑΔΕΙΑ ΔΟΚΙΜΗΣ')."?=\r\n"
            ."To: protocol@school.test\r\n"
            ."From: =?UTF-8?B?".base64_encode('Σχολείο Δοκιμής')."?= <school@example.test>\r\n"
            ."Content-Type: multipart/mixed; boundary=\"mix\"\r\n\r\n"
            ."This is a multi-part message in MIME format.\r\n"
            ."--mix\r\nContent-Type: multipart/alternative; boundary=\"alt\"\r\n\r\n"
            ."--alt\r\nContent-Type: text/plain; charset=UTF-8; format=flowed\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
            ."-------- Προωθημένο μήνυμα --------\r\nΘέμα: ΑΔΕΙΑ ΔΟΚΙΜΗΣ\r\n\r\n"
            ."--alt\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n"
            ."<!DOCTYPE html>\r\n<html>\r\n  <head>\r\n    <meta http-equiv=\"content-type\" content=\"text/html; charset=UTF-8\">\r\n  </head>\r\n"
            ."  <body>\r\n    <p>Σας διαβιβάζουμε την αίτηση άδειας.</p>\r\n  </body>\r\n</html>\r\n"
            ."--alt--\r\n\r\n"
            ."--mix\r\nContent-Type: application/pdf; name=\"aitisi.pdf\"\r\nContent-Disposition: attachment; filename=\"aitisi.pdf\"\r\n"
            ."Content-Transfer-Encoding: base64\r\n\r\n".$pdf."--mix--\r\n";
    }

    private function file(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_libmagic_takes_the_thunderbird_file_for_a_web_page(): void
    {
        // the cause, so this test notices if libmagic changes; without Thunderbird's lines it knows the e-mail
        $saved = $this->file('a.eml', $this->thunderbird());
        $plain = $this->file('b.eml', $this->thunderbird(''));
        $this->assertSame('text/html', (new \finfo(FILEINFO_MIME_TYPE))->file($saved->getRealPath()));
        $this->assertSame('message/rfc822', (new \finfo(FILEINFO_MIME_TYPE))->file($plain->getRealPath()));
    }

    public function test_an_email_saved_by_thunderbird_is_accepted(): void
    {
        $file = $this->file('Fwd_ ΑΔΕΙΑ.eml', $this->thunderbird());

        $this->assertNull(SafeFile::refuse($file), 'before R1y: «δεν επιτρέπεται: είδος αρχείου που μπορεί να εκτελέσει κώδικα»');
        $this->assertSame('message/rfc822', SafeFile::sniff($file));
        // with LF line ends too (a copy edited on Linux)
        $this->assertNull(SafeFile::refuse($this->file('lf.eml', str_replace("\r\n", "\n", $this->thunderbird()))));
    }

    public function test_dropped_in_a_new_protocol_it_fills_the_form_and_is_stored_as_an_email(): void
    {
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [$this->file('Fwd_ ΑΔΕΙΑ.eml', $this->thunderbird())])->assertHasNoErrors();

        $this->assertSame('Fwd: ΑΔΕΙΑ ΔΟΚΙΜΗΣ', $form->get('form.thema'));
        $this->assertSame(['Fwd_ ΑΔΕΙΑ.eml', 'aitisi.pdf'],
            array_map(fn ($f) => $f->getClientOriginalName(), array_values((array) $form->get('uploads'))));

        $form->set('form.fakelos', 'Φ.1')->call('save')->assertHasNoErrors();
        $eml = Protocol::firstOrFail()->attachments()->where('name', 'like', '%.eml')->firstOrFail();
        $this->assertSame('message/rfc822', $eml->mimeType, 'not text/html');
        $this->assertSame(['attachment', 'message/rfc822'], SafeFile::kind($eml->name, $eml->mimeType), 'downloaded, never a page');
    }

    public function test_a_web_page_named_eml_is_still_refused(): void
    {
        $page = "<!DOCTYPE html>\n<html><body><script>fetch('/users')</script></body></html>\n";
        $cases = [
            'σελίδα.eml' => $page,
            // Thunderbird's line, then headers that are not an e-mail's: From without Date, a page before the empty line, no
            // empty line at all (a file that starts with «From:» is taken for mail by libmagic itself, as before R1y)
            'χωρίς ημερομηνία.eml' => "X-Mozilla-Status: 0001\nFrom: a@example.test\nSubject: x\n\n".$page,
            'σελίδα στις κεφαλίδες.eml' => "X-Mozilla-Status: 0001\nFrom: a@example.test\nDate: Fri, 4 Dec 2026 07:35:43 +0200\n".$page."\n\n",
            'κεφαλίδες χωρίς τέλος.eml' => "X-Mozilla-Status: 0001\nFrom: a@example.test\nDate: Fri, 4 Dec 2026 07:35:43 +0200\n".$page,
        ];
        foreach ($cases as $name => $content) {
            $this->assertStringContainsString('δεν επιτρέπεται', (string) SafeFile::refuse($this->file($name, $content)), $name);
        }
        // only the extension .eml: the same e-mail under another name is judged by its content as before
        $this->assertStringContainsString('δεν επιτρέπεται', (string) SafeFile::refuse($this->file('μήνυμα.txt', $this->thunderbird())));
        $this->assertStringContainsString('δεν επιτρέπεται', (string) SafeFile::refuse($this->file('μήνυμα.html.eml', $this->thunderbird())));
    }
}
