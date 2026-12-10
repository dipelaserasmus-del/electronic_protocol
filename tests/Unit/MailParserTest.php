<?php

namespace Tests\Unit;

use App\Support\Mail\MailParser;
use PHPUnit\Framework\TestCase;

/**
 * R5a: attachment names split inside a Greek letter (owner's e-mails, 2026-11-16; structure copied, names invented).
 * Horde webmail writes long attachment names as RFC 2231 continuations (filename*0*=, filename*1*=, …) and may cut
 * a 2-byte letter between two sections, plus RFC 2047 encoded words in name="…". Decoding the pieces one by one gave
 * "??" in the attachment name.
 */
class MailParserTest extends TestCase
{
    private const NAME = 'ΑΙΤΗΣΗ ΑΝΑΡΡΩΤΙΚΗΣ ΑΔΕΙΑΣ ΔΟΚΙΜΗ (1).pdf';

    /** Percent-encoded UTF-8 of $text in sections of $size bytes (so letters are cut between sections). */
    private static function sections(string $text, int $size): array
    {
        return array_map(fn ($chunk) => implode('', array_map(fn ($c) => '%'.strtoupper(bin2hex($c)), str_split($chunk))),
            str_split($text, $size));
    }

    private static function partHeaders(string $name, int $size = 20): string
    {
        $lines = [];
        foreach (self::sections($name, $size) as $i => $s) {
            $lines[] = " filename*$i*=".($i === 0 ? "utf-8''" : '').$s.';';
        }
        $lines[count($lines) - 1] = rtrim($lines[count($lines) - 1], ';');
        $words = implode("\r\n ", array_map(fn ($c) => '=?utf-8?b?'.base64_encode($c).'?=', str_split($name, 25)));

        return "Content-Type: application/pdf;\r\n name=\"$words\"\r\n"
            ."Content-Disposition: attachment; size=12;\r\n filename=\"$words\";\r\n".implode("\r\n", $lines)."\r\n"
            ."Content-Transfer-Encoding: base64\r\n";
    }

    private static function email(string $partHeaders, bool $nested = false): string
    {
        $part = "--inner\r\n".$partHeaders."\r\n".base64_encode('%PDF-1.4 fake')."\r\n--inner--\r\n";
        $inner = $nested
            ? "Content-Type: multipart/mixed; boundary=\"inner\"\r\n\r\n".$part
            : '';

        return "From: a@example.org\r\nSubject: test\r\nUser-Agent: Horde Application Framework 5\r\nMIME-Version: 1.0\r\n"
            ."Content-Type: multipart/mixed; boundary=\"=_outer\"\r\n\r\n"
            ."--=_outer\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nΚείμενο filename*0*=x =?utf-8?b?zrE=?= =?utf-8?b?zrE=?=\r\n"
            .'--=_outer'."\r\n".($nested ? $inner : str_replace('--inner', '--=_outer', $part))
            ."--=_outer--\r\n";
    }

    public function test_letter_cut_between_rfc2231_sections_is_decoded(): void
    {
        $cut = false;
        foreach (self::sections(self::NAME, 20) as $s) {
            $cut = $cut || ! mb_check_encoding(rawurldecode($s), 'UTF-8');
        }
        $this->assertTrue($cut, 'the test data really cuts a letter');

        $message = MailParser::parse(self::email(self::partHeaders(self::NAME)));

        $this->assertSame(self::NAME, $message->getAttachmentPart(0)->getFilename());
        $this->assertStringContainsString('=?utf-8?b?zrE=?= =?utf-8?b?zrE=?=', $message->getTextContent(), 'body untouched');
    }

    public function test_parts_inside_nested_multiparts_are_handled_too(): void
    {
        $message = MailParser::parse(self::email(self::partHeaders(self::NAME), nested: true));

        $this->assertSame(self::NAME, $message->getAttachmentPart(0)->getFilename());
    }

    public function test_plain_text_sections_and_other_parameters_are_kept(): void
    {
        $headers = "Content-Type: application/pdf\r\nContent-Disposition: attachment; size=12;\r\n"
            ." filename*0=\"Αίτηση \"; filename*1*=%CE%B3%CE%BF%CE%BD%CE%AD%CE%B1.pdf; creation-date=x\r\n";

        $part = MailParser::parse(self::email($headers))->getAttachmentPart(0);

        $this->assertSame('Αίτηση γονέα.pdf', $part->getFilename());
        $this->assertSame('x', $part->getHeaderParameter('Content-Disposition', 'creation-date'));
    }

    /**
     * Z33 (C14): a text or HTML body without a charset (older Greek systems, scripts using mail()) is read as UTF-8 when
     * it is valid UTF-8, else as Windows-1253, as the headers are (HeaderDecoder); the parser's own default, ISO-8859-1,
     * gave «ÊáëçìÝñá» in the inbox, in Περίληψη and in the HTML frame.
     */
    public function test_bodies_without_a_charset_are_read_as_utf8_or_greek(): void
    {
        $text = 'Καλημέρα σας, ο πίνακας.';
        foreach (['UTF-8' => $text, 'Windows-1253' => iconv('UTF-8', 'WINDOWS-1253', $text)] as $encoding => $bytes) {
            $headers = "From: a@example.org\r\nSubject: test\r\nMIME-Version: 1.0\r\n";
            $plain = MailParser::parse($headers."Content-Type: text/plain\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".$bytes."\r\n");
            $this->assertSame($text, trim($plain->getTextContent()), "$encoding text/plain");

            $alternative = MailParser::parse($headers."Content-Type: multipart/alternative; boundary=\"a\"\r\n\r\n"
                ."--a\r\nContent-Type: text/plain\r\n\r\n$bytes\r\n--a\r\nContent-Type: text/html\r\n\r\n<p>$bytes</p>\r\n--a--\r\n");
            $this->assertSame($text, trim($alternative->getTextContent()), "$encoding text part");
            $this->assertSame("<p>$text</p>", trim($alternative->getHtmlContent()), "$encoding HTML part");

            $old = MailParser::parse("From: a@example.org\r\nSubject: =?UTF-8?B?".base64_encode('Θέμα')."?=\r\n\r\n".$bytes."\r\n");
            $this->assertSame($text, trim($old->getTextContent()), "$encoding without any MIME header");
        }

        // neither UTF-8 nor Windows-1253 (bytes 1253 lacks, as Latin-1 «Ò» and «ÿ»): the parser's own default, as before,
        // never an e-mail that cannot be read (the converter refuses such bytes)
        $other = MailParser::parse("Content-Type: text/plain\r\n\r\nM\xD2ller na\xEFve \xFF\r\n");
        $this->assertSame('MÒller naïve ÿ', trim($other->getTextContent()));

        // a charset that is given is followed, as before
        $latin = MailParser::parse("Content-Type: text/plain; charset=iso-8859-1\r\n\r\ncaf\xE9\r\n");
        $this->assertSame('café', trim($latin->getTextContent()));
    }

    /**
     * Z39: a body that declares a charset its bytes do not fit (UTF-8 Greek labelled windows-1253: UTF-8 «Κ» is CE 9A
     * and «Ϊ» CE AA, and 0x9A, 0xAA are not Windows-1253 characters) made the parser throw UnsupportedCharsetException
     * («Charset CP1253 is not supported»: glibc's iconv refuses the whole text, //IGNORE or not): the inbox listed it as
     * unreadable, /viewEmailHtml gave a 500, registering failed. Such a body is read as UTF-8 when it is valid UTF-8,
     * else as Windows-1253 when it converts, else as ISO-8859-1 (every byte a character): never an exception.
     */
    public function test_bodies_whose_bytes_do_not_fit_their_declared_charset_are_read_anyway(): void
    {
        $text = 'Καλημέρα σας, ο πίνακας της Ϊοκάστης.';
        $this->assertFalse(@iconv('WINDOWS-1253', 'UTF-8', $text), 'the bytes are not Windows-1253');
        $headers = "From: a@example.org\r\nSubject: test\r\nMIME-Version: 1.0\r\n";
        foreach (['windows-1253', 'Windows-1253', 'cp1253', 'x-unknown-8bit'] as $declared) {
            $plain = MailParser::parse($headers."Content-Type: text/plain; charset=$declared\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$text\r\n");
            $this->assertSame($text, trim($plain->getTextContent()), "$declared text/plain");

            $html = MailParser::parse($headers."Content-Type: text/html; charset=\"$declared\"\r\n\r\n<p>$text</p>\r\n");
            $this->assertSame("<p>$text</p>", trim($html->getHtmlContent()), "$declared text/html");

            $alternative = MailParser::parse($headers."Content-Type: multipart/alternative; boundary=\"a\"\r\n\r\n"
                ."--a\r\nContent-Type: text/plain; charset=$declared\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($text))
                ."--a\r\nContent-Type: text/html; charset=$declared\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
                .quoted_printable_encode("<p>$text</p>")."\r\n--a--\r\n");
            $this->assertSame($text, trim($alternative->getTextContent()), "$declared text part");
            $this->assertSame("<p>$text</p>", trim($alternative->getHtmlContent()), "$declared HTML part");
        }

        // an unknown charset over Windows-1253 bytes: read as Windows-1253, as a body without a charset
        $greek = iconv('UTF-8', 'WINDOWS-1253', 'Καλημέρα σας, ο πίνακας.');
        $unknown = MailParser::parse("Content-Type: text/plain; charset=x-unknown-8bit\r\n\r\n$greek\r\n");
        $this->assertSame('Καλημέρα σας, ο πίνακας.', trim($unknown->getTextContent()));

        // neither UTF-8 nor Windows-1253 (Greek with 0xFF, which Windows-1253 lacks): ISO-8859-1, never an exception
        $bytes = iconv('UTF-8', 'WINDOWS-1253', 'Γειά')."\xFF";
        $broken = MailParser::parse("Content-Type: text/html; charset=windows-1253\r\n\r\n<p>$bytes</p>\r\n");
        $this->assertSame('<p>'.mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1').'</p>', trim($broken->getHtmlContent()));
    }

    /**
     * Z39: a declared charset the bytes fit is followed as before: Windows-1253 stays Windows-1253 (also where the same
     * bytes would be valid UTF-8 by chance), and a UTF-8 body with a stray byte stays UTF-8 (mbstring reads it with one
     * replacement character), never the whole text taken for Windows-1253.
     */
    public function test_bodies_that_fit_their_declared_charset_are_read_as_declared(): void
    {
        $text = 'Καλημέρα σας, ο πίνακας «Ά».';
        $greek = MailParser::parse("Content-Type: text/plain; charset=windows-1253\r\n\r\n".iconv('UTF-8', 'WINDOWS-1253', $text)."\r\n");
        $this->assertSame($text, trim($greek->getTextContent()));

        // D3 B6 is «Σ¶» in Windows-1253 and «Ӷ» in UTF-8: the declared charset decides
        $both = MailParser::parse("Content-Type: text/plain; charset=windows-1253\r\n\r\n\xD3\xB6\r\n");
        $this->assertSame('Σ¶', trim($both->getTextContent()));

        $stray = MailParser::parse("Content-Type: text/plain; charset=utf-8\r\n\r\nΚαλημέρα \xFF σας\r\n");
        $this->assertStringStartsWith('Καλημέρα ', $stray->getTextContent());
        $this->assertStringEndsWith(" σας\r\n", $stray->getTextContent());
    }
}
