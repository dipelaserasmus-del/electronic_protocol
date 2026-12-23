<?php

namespace App\Services\Forwarding;

use App\Models\Forward;
use App\Services\Mail\EmailRegistration;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * FR04: the e-mail that goes out: a new one from the office's account, with the original's text (and HTML, with its pictures), its
 * attachments, and above them who sent it, when and its subject. Never with the original sender as «From»: mail servers would take it
 * for a forgery, and answers are for the office.
 */
final class ForwardMessage
{
    /** @param list<Address> $to one recipient sees their own address; several are not shown to each other: the office stands there */
    public static function build(string $raw, string $subject, ?string $note, string $token, array $to = [], ?string $link = null): Email
    {
        $mail = MailParser::parse($raw);
        $summary = MailContent::summary($mail);
        $office = new Address((string) config('mail.from.address'), (string) config('mail.from.name'));
        $host = substr((string) strrchr($office->getAddress(), '@'), 1) ?: 'localhost';

        $email = (new Email())->from($office)->replyTo($office)->to(...($to ?: [$office]))->subject($subject);
        $email->getHeaders()->addIdHeader('Message-ID', self::messageId($token));

        $head = array_filter(['Από' => MailContent::sender($summary),
            'Ημερομηνία' => $summary['date'] === null ? '' : (new \DateTimeImmutable($summary['date']))->setTimezone(EmailRegistration::zone())->format('d/m/Y H:i'),
            'Θέμα' => $summary['subject']], fn ($v) => $v !== '');
        $note = trim((string) $note);
        $open = $link === null ? '' : 'Στην εφαρμογή του πρωτοκόλλου: '.$link;   // FR08: only to users who got the protocol
        $text = MailContent::text($mail);
        $email->text(($note !== '' ? $note."\n\n" : '').($open !== '' ? $open."\n\n" : '')."---------- Προωθημένο e-mail ----------\n"
            .implode("\n", array_map(fn ($k, $v) => "$k: $v", array_keys($head), $head))."\n\n".(trim($text) !== '' ? $text : $summary['html_text']), 'utf-8');

        $html = MailContent::html($mail);
        foreach ($summary['attachments'] as $i => $a) {
            $file = MailContent::attachment($mail, $a['key']);
            if ($file === null) {
                continue;
            }
            // an e-mail inside the e-mail, or a type that is not one: a plain file, opened by its name
            $mime = preg_match('~^(?!message/|multipart/)[a-z0-9.+-]+/[a-z0-9.+-]+$~i', $file['mime']) ? $file['mime'] : 'application/octet-stream';
            $part = new DataPart($file['content'], $a['name'], $mime);
            $cid = ctype_digit($a['key']) ? trim((string) $mail->getAttachmentPart((int) $a['key'])?->getContentId(), '<> ') : '';
            if ($html !== null && $cid !== '' && stripos($html, 'cid:'.$cid) !== false) {
                $new = "p$i.$token@$host";
                $html = str_ireplace('cid:'.$cid, 'cid:'.$new, $html);
                $part->setContentId($new)->asInline();
            }
            $email->addPart($part);
        }
        if ($html !== null && trim($html) !== '') {
            $html = (string) preg_replace('~<meta\b[^>]*charset[^>]*>~i', '', $html);   // it is UTF-8 now
            // FR07: «!important» here wins over any style sheet of the e-mail, which could hide these lines
            $show = 'display:block!important;visibility:visible!important;opacity:1!important;position:static!important;font-size:14px!important;';
            $block = '<div style="'.$show.'font-family:sans-serif">'.($note !== '' ? '<p style="'.$show.'">'.nl2br(e($note)).'</p>' : '')
                .($link !== null ? '<p style="'.$show.'"><a href="'.e($link).'">Άνοιγμα στην εφαρμογή του πρωτοκόλλου</a></p>' : '')
                .'<p style="'.$show.'color:#555!important;border-top:1px solid #bbb;padding-top:8px">Προωθημένο e-mail<br>'
                .implode('<br>', array_map(fn ($k, $v) => "$k: ".e($v), array_keys($head), $head)).'</p></div>';
            $at = self::bodyStart($html);
            $email->html(substr($html, 0, $at).$block.substr($html, $at), 'utf-8');
        }

        return $email;
    }

    /**
     * FR07: where the page's content begins: after its «<body>», when only what belongs to a page's head stands before it. In any other
     * e-mail (one without a body, or made so that a «<body>» stands inside a comment or an attribute, where our lines would not be seen): 0.
     */
    private static function bodyStart(string $html): int
    {
        $attributes = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*+';
        $head = '\s++|<!--(?!-?>).*?-->|<!doctype[^>]*+>|<\?xml[^>]*+>|<!\[[^>]*+>|<(title|style|script|noscript|xml)\b'.$attributes.'>.*?</\1\s*+>|</?(?:html|head|meta|link|base)\b'.$attributes.'>';

        return preg_match('~^\xEF?\xBB?\xBF?(?>'.$head.')*+<body\b'.$attributes.'>~is', $html, $m) === 1 ? strlen($m[0]) : 0;
    }

    /** The same for every batch: a mail program that gets it twice knows it as one e-mail; and the sent copy is found by it */
    public static function messageId(string $token): string
    {
        return 'forward.'.$token.'@'.(substr((string) strrchr((string) config('mail.from.address'), '@'), 1) ?: 'localhost');
    }

    public static function of(Forward $forward, string $raw, bool $linked = false): Email
    {
        $only = $forward->total === 1 ? $forward->recipients()->first() : null;

        return self::build($raw, $forward->subject, $forward->note, $forward->token, $only === null ? [] : [new Address($only->address, (string) $only->name)],
            $linked ? url('/home/'.$forward->protocol_id) : null);
    }

    public static function size(Email $email): int
    {
        $bytes = 0;
        foreach ($email->toIterable() as $chunk) {
            $bytes += strlen($chunk);
        }

        return $bytes;
    }
}
