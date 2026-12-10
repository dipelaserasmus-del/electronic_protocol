<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\ProtocolForm;
use App\Models\Attachment;
use App\Models\Protocol;
use App\Services\Protocols\ProtocolWriter;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/**
 * Z35 (P2, P5, penetration test): invisible Unicode characters in names and texts. A file name with a zero-width space,
 * a left-to-right mark (common in names from Windows), a right-to-left override or a byte-order mark could not be
 * stored (Flysystem refuses any \p{C} in a path): an e-mail with such an attachment was not registered at all, and in
 * Νέο the file was dropped. The bidi controls also let a name or subject be shown reordered («Report<RLO>cod.pdf»
 * read as «Reportfdp.doc»). Invented data only.
 */
class InvisibleCharactersTest extends FeatureTestCase
{
    /** The characters the testers used, each in a name of its own */
    public const SAMPLES = [
        'zero-width space' => "\u{200B}",
        'left-to-right mark' => "\u{200E}",
        'right-to-left override' => "\u{202E}",
        'byte-order mark' => "\u{FEFF}",
    ];

    private static function attachmentEml(string $subject, string $fromName, array $names): string
    {
        $lines = ['From: =?UTF-8?B?'.base64_encode($fromName).'?= <grafeio@example.org>', 'To: protocol@example.org',
            'Subject: =?UTF-8?B?'.base64_encode($subject).'?=', 'Date: Thu, 05 Mar 2026 10:15:00 +0200', 'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="b"', '', '--b', 'Content-Type: text/plain; charset=utf-8', '', 'Καλημέρα'];
        foreach ($names as $name) {
            array_push($lines, '--b', 'Content-Type: application/pdf',
                "Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($name), 'Content-Transfer-Encoding: base64', '',
                base64_encode("%PDF-1.4\n$name\n%%EOF\n"));
        }
        $lines[] = '--b--';

        return implode("\r\n", $lines)."\r\n";
    }

    private function assertStored(Protocol $protocol, int $files): void
    {
        $rows = Attachment::where('protocol_id', $protocol->id)->where('name', 'like', '%.pdf')->get();
        $this->assertCount($files, $rows);
        foreach ($rows as $row) {
            $this->assertDoesNotMatchRegularExpression('/\p{C}/u', $row->name, 'the name shown');
            $this->assertDoesNotMatchRegularExpression('/\p{C}/u', $row->savedPath, 'the stored path');
            $this->assertStringStartsWith('Αίτηση', $row->name, 'the Greek text kept');
            Storage::assertExists($row->savedPath);
        }
    }

    public function test_an_e_mail_whose_attachments_have_invisible_characters_is_registered_with_its_files(): void
    {
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 3);
        $this->setting('inboxSeasonal', '0');
        config(['imap.deferred_inbox' => false]);
        $mailbox = FakeMailbox::install($this->app);
        $names = [];
        foreach (array_values(self::SAMPLES) as $i => $char) {
            $names[] = "Αίτηση $i{$char}άδειας.pdf";
        }
        $mailbox->messages = [5 => self::attachmentEml("Αίτηση \u{202E}fdp.exe", "Σχολείο\u{2066} Δοκιμής\u{2069}", $names)];

        $page = Livewire::actingAs($this->writer())->test(EmailInbox::class);
        // the bidi controls are not shown (they would reorder the text on screen)
        $this->assertStringNotContainsString("\u{202E}", $page->html());
        $this->assertStringNotContainsString("\u{2066}", $page->html());
        $page->assertSee('Σχολείο Δοκιμής');

        $page->set('forms.5.fakelos', 'Φ.1')->call('register', 5, false)->assertHasNoErrors()
            ->assertDontSee('Δεν ήταν δυνατή η αποθήκευση');
        $protocol = Protocol::sole();
        $this->assertSame('Αίτηση fdp.exe', $protocol->thema, 'subject without the override, its text kept');
        $this->assertSame([[5, 'INBOX.inProtocol']], $mailbox->moves);
        $this->assertStored($protocol, count(self::SAMPLES));
    }

    public function test_a_file_with_an_invisible_character_in_its_name_is_stored_from_the_new_form(): void
    {
        $this->setting('protocolValidate', 0);
        $uploads = [];
        foreach (array_values(self::SAMPLES) as $i => $char) {
            $uploads[] = UploadedFile::fake()->createWithContent("Αίτηση $i{$char}.pdf", "%PDF-1.4 $i");
        }

        Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('form.thema', 'Αίτηση με ονόματα αρχείων από τα Windows')->set('form.fakelos', 'Φ.1')->set('uploads', $uploads)
            ->call('save')->assertHasNoErrors()->assertRedirect()
            ->assertDontSee('δεν αποθηκεύτηκε');

        $protocol = Protocol::where('thema', 'Αίτηση με ονόματα αρχείων από τα Windows')->sole();
        $this->assertStored($protocol, count(self::SAMPLES));
    }

    /** The rename of an attachment (R4d) went through the same cleaning: «Invoice<RLO>xcod» was kept */
    public function test_a_rename_drops_the_bidi_controls(): void
    {
        $this->setting('protocolValidate', 0);
        $admin = $this->admin();
        $writer = app(ProtocolWriter::class);
        $protocol = $writer->create($admin, $this->protocolForm(['fakelos' => 'Φ.1']),
            [['file' => UploadedFile::fake()->createWithContent('Αίτηση.pdf', '%PDF-1.4'), 'ada' => null]])->protocol;

        $name = $writer->renameAttachment($admin, $protocol->attachments()->sole(), "Αίτηση\u{202E}xcod\u{2067}");

        $this->assertSame('Αίτησηxcod.pdf', $name);
        $this->assertSame('Αίτησηxcod.pdf', $protocol->attachments()->sole()->name);
    }

    public function test_the_mail_summary_shows_names_and_subjects_without_bidi_controls(): void
    {
        $raw = self::attachmentEml("Θέμα\u{202A} με\u{200F} \u{061C}κρυφά\u{2068}", "Γραφείο\u{202D} Β\u{200B}", ["Αίτηση\u{202E}cod.pdf"]);

        $summary = MailContent::summary(MailParser::parse($raw));

        $this->assertSame('Θέμα με κρυφά', $summary['subject']);
        $this->assertSame('Γραφείο Β', $summary['from_name']);
        $this->assertSame('Αίτησηcod.pdf', $summary['attachments'][0]['name']);
    }
}
