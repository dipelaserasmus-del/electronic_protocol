<?php

namespace Tests\Unit;

use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use App\Support\Mail\SummaryText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** R5zu (owner, 2026-12-22): Περίληψη from an e-mail: 1,000 characters, long lists of recipients shortened. Invented e-mails. */
class SummaryTextTest extends TestCase
{
    /** @return list<string> «Σχολείο 1 <s1@example.test>», … */
    private static function people(int $n): array
    {
        return array_map(fn ($i) => "Σχολείο $i <s$i@example.test>", range(1, $n));
    }

    public function test_at_most_a_thousand_characters_with_the_mark_included(): void
    {
        $this->assertSame(str_repeat('α', 1000), SummaryText::cut("\n ".str_repeat('α', 1000)." \n"));
        $long = SummaryText::cut(str_repeat('α', 1001));
        $this->assertSame(1000, mb_strlen($long));
        $this->assertStringEndsWith('α…', $long);
        $this->assertSame('', SummaryText::of(['text' => '']));
    }

    /** name => [text with 40 recipients, what it becomes] */
    public static function forwarded(): array
    {
        $forty = self::people(40);
        $two = 'Σχολείο 1 <s1@example.test>, Σχολείο 2 <s2@example.test>';
        $gmail = fn ($to) => "Προς ενημέρωση.\n\n---------- Forwarded message ---------\nFrom: Διεύθυνση <d@example.test>\nDate: Mon, 7 Dec 2026 at 09:15\nSubject: Εγκύκλιος\nTo: $to\n\n\nΚαλημέρα σας,\nτο κείμενο.";
        $thunderbird = fn ($to) => "-------- Προωθημένο μήνυμα --------\nΘέμα: \tΕγκύκλιος\nΗμερομηνία: \tMon, 7 Dec 2026 09:15:00 +0200\nΑπό: \tΔιεύθυνση <d@example.test>\nΠρος: \t$to\n\nΤο κείμενο.";
        $outlook = fn ($to, $cc) => "________________________________\nΑπό: Διεύθυνση <d@example.test>\nΣτάλθηκε: Δευτέρα, 7 Δεκεμβρίου 2026 9:15\nΠρος: $to\nΚοιν.: $cc\nΘέμα: Εγκύκλιος\n\nΤο κείμενο.";
        $names = fn ($n) => implode('; ', array_map(fn ($i) => "Επώνυμο$i, Όνομα", range(1, $n)));

        return [
            'Gmail' => [$gmail(implode(', ', $forty)), $gmail("$two … και άλλοι 38")],
            'Gmail, bare addresses, folded' => [$gmail("a1@example.test,\n<a2@example.test>, a3@example.test,\na4@example.test"), $gmail('a1@example.test, <a2@example.test> … και άλλοι 2')],
            'Gmail, the names in bold marks' => [
                "---------- Forwarded message ---------\n*From:* d@example.test\n*To:* ".implode(', ', $forty)."\n*Subject:* x",
                "---------- Forwarded message ---------\n*From:* d@example.test\n*To:* $two … και άλλοι 38\n*Subject:* x"],
            'Thunderbird, Greek' => [$thunderbird(implode(', ', $forty)), str_replace("Προς: \t", 'Προς: ', $thunderbird("$two … και άλλοι 38"))],
            'Thunderbird, folded inside a name' => [
                "-------- Forwarded Message --------\nSubject: x\nDate: Mon\nFrom: d@example.test\nTo: Σχολείο 1 <s1@example.test>, Σχολείο\n2 <s2@example.test>, Σχολείο 3\n<s3@example.test>\n\nΚείμενο",
                "-------- Forwarded Message --------\nSubject: x\nDate: Mon\nFrom: d@example.test\nTo: $two … και άλλος 1\n\nΚείμενο"],
            'Outlook, names only, both lists' => [$outlook($names(12), $names(3)), $outlook('Επώνυμο1, Όνομα; Επώνυμο2, Όνομα … και άλλοι 10', 'Επώνυμο1, Όνομα; Επώνυμο2, Όνομα … και άλλος 1')],
            'Outlook, English, with a blank line after the separator' => [
                "-----Original Message-----\n\nFrom: d@example.test\nSent: Monday\nTo: 'a@example.test' <a@example.test>; b@example.test <mailto:b@example.test>; Γ [mailto:c@example.test]\nSubject: x",
                "-----Original Message-----\n\nFrom: d@example.test\nSent: Monday\nTo: 'a@example.test' <a@example.test>; b@example.test <mailto:b@example.test> … και άλλος 1\nSubject: x"],
            'Apple Mail' => [
                "Begin forwarded message:\n\nFrom: d@example.test\nSubject: x\nDate: 7 December 2026\nTo: ".implode(', ', $forty)."\n\nText",
                "Begin forwarded message:\n\nFrom: d@example.test\nSubject: x\nDate: 7 December 2026\nTo: $two … και άλλοι 38\n\nText"],
            'every level, with quote marks' => [
                $gmail(implode(', ', $forty))."\n\n> ---------- Forwarded message ---------\n> From: a@example.test\n> To: ".implode(', ', array_slice($forty, 0, 3)).",\n> ".implode(', ', array_slice($forty, 3))."\n> Cc: a@example.test, b@example.test, c@example.test\n> \n> Παλιό κείμενο",
                $gmail("$two … και άλλοι 38")."\n\n> ---------- Forwarded message ---------\n> From: a@example.test\n> To: $two … και άλλοι 38\n> Cc: a@example.test, b@example.test … και άλλος 1\n> \n> Παλιό κείμενο"],
            'a comma inside a quoted name' => [
                $gmail('"Δοκιμή, Άννα" <a@example.test>, "Δοκιμή, Βασίλης" <b@example.test>, "Δοκιμή, Γιώργος" <c@example.test>'),
                $gmail('"Δοκιμή, Άννα" <a@example.test>, "Δοκιμή, Βασίλης" <b@example.test> … και άλλος 1')],
            'the text right under the list' => [
                "---------- Forwarded message ---------\nFrom: d@example.test\nTo: ".implode(', ', $forty)."\nΚαλημέρα σας, το κείμενο.",
                "---------- Forwarded message ---------\nFrom: d@example.test\nTo: $two … και άλλοι 38\nΚαλημέρα σας, το κείμενο."],
            'names, the text right below' => [
                "-----Original Message-----\nFrom: d@example.test\nSent: Monday\nTo: Alice; Bob; Carol\nPlease approve the purchase.",
                "-----Original Message-----\nFrom: d@example.test\nSent: Monday\nTo: Alice; Bob … και άλλος 1\nPlease approve the purchase."],
            'no separator, but From, Date and To with addresses' => [
                "From: d@example.test\nDate: Monday\nTo: ".implode(', ', $forty)."\nSubject: x",
                "From: d@example.test\nDate: Monday\nTo: $two … και άλλοι 38\nSubject: x"],
        ];
    }

    #[DataProvider('forwarded')]
    public function test_a_long_list_of_recipients_is_shortened_and_nothing_else(string $text, string $expected): void
    {
        $this->assertSame($expected, SummaryText::shortenRecipients($text));
        $this->assertSame($expected, SummaryText::shortenRecipients(str_replace("\n", "\r\n", $text)));
        $this->assertSame($expected, SummaryText::shortenRecipients($expected), 'again: no change');
    }

    /** @return array<string, array{0: string}> */
    public static function untouched(): array
    {
        $many = implode(', ', self::people(5));
        return [
            'two recipients' => ["---------- Forwarded message ---------\nFrom: d@example.test\nTo: a@example.test, b@example.test\nCc: \"Α, Β, Γ\" <c@example.test>\n\nΚείμενο"],
            'a lone «Προς:» in a letter' => ["Καλημέρα.\nΠρος: $many\nΤο κείμενο της επιστολής."],
            "a letter's own heading" => ["Από: Σχολείο Δοκιμής\nΠρος: Διεύθυνση, Συμβούλους, Γονείς\nΚοιν.: Δήμο, Σύλλογο, Ένωση\nΘέμα: Εκδρομή"],
            "a letter's heading with a date and names" => ["Από: Σχολείο\nΗμερομηνία: 7/12/2026\nΠρος: Διεύθυνση; Συμβούλους; Γονείς\nΘέμα: Εκδρομή"],
            'a list not understood' => ["---------- Forwarded message ---------\nFrom: d@example.test\nTo: a@example.test, κάποιοι άλλοι, b@example.test, c@example.test\n"],
            'a list going on in a way not understood' => ["---------- Forwarded message ---------\nFrom: d@example.test\nTo: a@example.test, b@example.test, c@example.test,\nκάποιοι άλλοι και ακόμη\n"],
            'names ending in «;», the text right below' => ["-----Original Message-----\nFrom: d@example.test\nSent: Monday\nTo: Alice; Bob; Carol;\nPlease approve the purchase."],
            'the same with a Greek question' => ["________________________________\nΑπό: Δ\nΣτάλθηκε: Δευτέρα\nΠρος: Άννα; Βασίλης; Γιώργος;\nΘα έρθετε την Πέμπτη; Στείλτε στο a@example.test"],
            'text with such words' => ["Στείλτε το προς: όλους, γονείς, μαθητές.\nΘέμα: το ταξίδι\nΑπό: Δευτέρα\nΑπό: Τρίτη"],
            'not UTF-8' => ["To: \xC1\xC2, a@example.test, b@example.test, c@example.test"],
        ];
    }

    #[DataProvider('untouched')]
    public function test_when_unsure_nothing_changes(string $text): void
    {
        $this->assertSame($text, SummaryText::shortenRecipients($text));
    }

    public function test_html_becomes_text(): void
    {
        $html = "<!DOCTYPE html><html><head><title>Τίτλος</title><style>p { color: red }</style></head><body>\n<!-- <p>όχι</p> --><header>Επικεφαλίδα</header>\n"
            ."<p>Καλημέρα&nbsp;σας,<br>το <b>κείμενο</b>\n  συνεχίζεται.</p><script>alert(1)</script>\n<table><tr><th>Προς:</th><td>Α &lt;a@example.test&gt;</td></tr><tr><td>1</td><td>2</td></tr></table>"
            ."<ul><li>ένα</li><li>δύο</li></ul><pre>γραμμή 1\nγραμμή 2</pre><div>α</div><div><br></div><div>β</div></body></html>";
        $this->assertSame("Επικεφαλίδα\nΚαλημέρα σας,\nτο κείμενο συνεχίζεται.\nΠρος: Α <a@example.test>\n1 2\nένα\nδύο\nγραμμή 1\nγραμμή 2\nα\n\nβ",
            SummaryText::fromHtml($html));
        // Outlook: a paragraph per line, an empty one for a blank line
        $this->assertSame("α\nβ\n\nγ", SummaryText::fromHtml('<p class=MsoNormal>α</p>  <p class=MsoNormal>β<o:p></o:p></p><p class=MsoNormal><o:p>&nbsp;</o:p></p><p class=MsoNormal>γ</p>'));
        $this->assertSame('κείμενο', SummaryText::fromHtml('<style>'.str_repeat('a{b:c} ', 400000).'</style><p>κείμενο</p>'), 'a very large style');
    }

    public function test_an_html_only_email_has_a_summary_and_its_recipients_are_shortened(): void
    {
        $to = implode(', ', array_map(fn ($i) => "Σχολείο $i &lt;<a href=\"mailto:s$i@example.test\">s$i@example.test</a>&gt;", range(1, 40)));
        $body = "<div>Προς ενημέρωση</div><div class=\"gmail_quote\"><div class=\"gmail_attr\">---------- Forwarded message ---------<br>From: <b>Διεύθυνση</b> <span>&lt;d@example.test&gt;</span><br>Date: Δευ 7 Δεκ 2026<br>Subject: Εγκύκλιος<br>To: $to<br></div><br><br><p>Το κείμενο.</p></div>";
        $summary = MailContent::summary(MailParser::parse("From: a@example.test\r\nSubject: Fwd\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\n\r\n$body\r\n"));
        $this->assertSame('', trim($summary['text']), 'the page still knows that there is no text part');
        $text = SummaryText::of($summary);
        $this->assertStringContainsString("From: Διεύθυνση <d@example.test>\nDate: Δευ 7 Δεκ 2026\nSubject: Εγκύκλιος\nTo: Σχολείο 1 <s1@example.test>, Σχολείο 2 <s2@example.test> … και άλλοι 38\n", $text);
        $this->assertStringEndsWith('Το κείμενο.', $text);
    }

    public function test_a_very_long_list_is_quick(): void
    {
        $text = "---------- Forwarded message ---------\nFrom: d@example.test\nTo: ".implode(",\n", self::people(3000))."\n\nΚείμενο";
        $start = microtime(true);
        $this->assertSame(mb_substr($text, 0, MailContent::TEXT_MAX), SummaryText::shortenRecipients(mb_substr($text, 0, MailContent::TEXT_MAX)), 'folded on thousands of lines: left as it is');
        $line = str_replace(",\n", ', ', $text);
        $this->assertStringContainsString('… και άλλοι 2998', SummaryText::shortenRecipients($line));
        $this->assertLessThan(3, microtime(true) - $start);
    }
}
