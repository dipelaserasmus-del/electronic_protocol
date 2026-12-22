<?php

namespace Tests\Feature;

use App\Livewire\EmailInbox;
use App\Livewire\ProtocolForm;
use App\Models\Protocol;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\FakeMailbox;

/** R5zu (owner, 2026-12-22): Περίληψη offered in the inbox and for a dropped .eml: up to 1,000 characters. Invented e-mails. */
class InboxSummaryTest extends FeatureTestCase
{
    private function email(string $type, string $body): string
    {
        return "From: Δοκιμαστής <tester@example.test>\r\nTo: protocol@school.test\r\nDate: Wed, 04 Nov 2026 10:10:00 +0200\r\n"
            ."MIME-Version: 1.0\r\nSubject: Long\r\nContent-Type: $type; charset=utf-8\r\n\r\n$body\r\n";
    }

    private function inbox(array $messages): \Livewire\Features\SupportTesting\Testable
    {
        $this->setting('defaultImapEmail', 'default');
        $this->setting('emailNumFetch', 5);
        $this->setting('emailFetchOrderDesc', 0);
        config(['imap.deferred_inbox' => false]);
        FakeMailbox::install($this->app)->messages = $messages;

        return Livewire::actingAs($this->writer())->test(EmailInbox::class);
    }

    public function test_the_first_thousand_characters_are_offered_and_saved(): void
    {
        $text = 'Αρχή. '.str_repeat('κείμενο ', 200);
        $page = $this->inbox([1 => $this->email('text/plain', $text), 2 => $this->email('text/plain', 'Σύντομο κείμενο.')]);
        $offered = $page->get('forms.1.in_perilipsi');
        $this->assertLessThanOrEqual(1000, mb_strlen($offered));
        $this->assertGreaterThan(985, mb_strlen($offered));
        $this->assertStringEndsWith('…', $offered);
        $this->assertSame('Σύντομο κείμενο.', $page->get('forms.2.in_perilipsi'));

        $page->set('forms.1.fakelos', 'Φ.1')->call('register', 1)->assertHasNoErrors();
        $this->assertSame($offered, Protocol::sole()->in_perilipsi);
    }

    public function test_an_html_only_email_offers_its_text(): void
    {
        $page = $this->inbox([1 => $this->email('text/html', '<p>Καλημέρα σας,</p><p>σας στέλνουμε το <b>πρόγραμμα</b>.</p>')]);
        $this->assertSame("Καλημέρα σας,\nσας στέλνουμε το πρόγραμμα.", $page->get('forms.1.in_perilipsi'));
    }

    public function test_a_dropped_eml_offers_the_same(): void
    {
        $body = "Προς ενημέρωση.\r\n\r\n---------- Forwarded message ---------\r\nFrom: Διεύθυνση <d@example.test>\r\nDate: Mon, 7 Dec 2026\r\nSubject: Εγκύκλιος\r\nTo: "
            .implode(', ', array_map(fn ($i) => "s$i@example.test", range(1, 40)))."\r\n\r\nΤο κείμενο.";
        $form = Livewire::actingAs($this->writer())->test(ProtocolForm::class)
            ->set('picked', [UploadedFile::fake()->createWithContent('a.eml', $this->email('text/plain', $body))])->assertHasNoErrors();
        $summary = $form->get('form.in_perilipsi');
        $this->assertStringContainsString("From: Διεύθυνση <d@example.test>\nDate: Mon, 7 Dec 2026\nSubject: Εγκύκλιος\nTo: s1@example.test, s2@example.test … και άλλοι 38\n", $summary);
        $this->assertStringEndsWith('Το κείμενο.', $summary);
    }
}
