<?php

namespace Tests\Feature;

use App\Models\Protocol;
use App\Services\Stamp\StampTemplate;

/**
 * R7a (owner, 2026-12-03): the receipt e-mail is laid out as the printable receipt: «Ο/Η παραλαβών/ούσα» shows
 * «Παρελήφθη από:», and «Σφραγίδα» the office's stamp with the protocol's number and date (an inline picture), or
 * stays empty when no stamp is set up.
 */
class ReceiptMailTest extends FeatureTestCase
{
    private function sendReceipt(Protocol $p): \Symfony\Component\Mime\Email
    {
        \Livewire\Livewire::actingAs($this->writer())->test(\App\Livewire\ProtocolForm::class, ['protocol' => $p])
            ->set('receiptEmail', 'sender@example.test')->call('sendReceipt')->assertDispatched('toast', type: 'success');
        $this->assertCount(1, $this->sentMails());

        return $this->sentMails()->first()->getOriginalMessage();
    }

    private function protocol(): Protocol
    {
        return Protocol::factory()->number(42)->incoming()->create([
            'protocoldate' => '2026-03-05', 'thema' => 'Δοκιμαστικό θέμα', 'in_paraliptis' => 'Παραλήπτρια Δοκιμή',
        ]);
    }

    private function inlineParts(\Symfony\Component\Mime\Email $email): array
    {
        return array_values(array_filter($email->getAttachments(), fn ($a) => $a->getDisposition() === 'inline'));
    }

    public function test_the_receiver_and_the_stamp_with_number_and_date(): void
    {
        $this->setting('putStamp', 1);
        $email = $this->sendReceipt($this->protocol());
        $html = (string) $email->getHtmlBody();

        $this->assertStringContainsString('42/', $html);
        $this->assertStringContainsString('05/03/2026', $html);
        $this->assertStringContainsString('Δοκιμαστικό θέμα', $html);
        $this->assertMatchesRegularExpression('/Παραλήπτρια Δοκιμή<\/div>\s*<div[^>]*>Ο\/Η παραλαβών\/ούσα/u', $html);

        $parts = $this->inlineParts($email);
        $this->assertCount(1, $parts, 'the stamp travels inside the e-mail');
        $this->assertSame('image/png', $parts[0]->getMediaType().'/'.$parts[0]->getMediaSubtype());
        $this->assertSame("\x89PNG", substr($parts[0]->getBody(), 0, 4));
        $this->assertStringContainsString('alt="Σφραγίδα: 42 / 05/03/2026"', $html);
        $this->assertStringContainsString('src="cid:stamp.png"', $html, 'resolved to the part when sent');
    }

    public function test_a_saved_stamp_design_counts_as_set_up(): void
    {
        $this->setting('putStamp', 0);
        StampTemplate::defaults()->save();

        $this->assertCount(1, $this->inlineParts($this->sendReceipt($this->protocol())));
    }

    public function test_without_a_stamp_the_place_stays_empty(): void
    {
        $this->setting('putStamp', 0);
        $email = $this->sendReceipt($this->protocol());
        $html = (string) $email->getHtmlBody();

        $this->assertSame([], $this->inlineParts($email));
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('>Σφραγίδα</td>', $html, 'the empty box, as on paper');
    }

    public function test_without_a_receiver_the_line_stays_blank(): void
    {
        $p = $this->protocol();
        $p->in_paraliptis = null;
        $p->save();

        $html = (string) $this->sendReceipt($p)->getHtmlBody();
        $this->assertMatchesRegularExpression('/padding-bottom:6px;"><\/div>\s*<div[^>]*>Ο\/Η παραλαβών\/ούσα/u', $html);
    }
}
