<?php

namespace App\Services\Forwarding;

use App\Models\Attachment;
use App\Models\Protocol;
use App\Support\EmailFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * FR08: the e-mail a protocol was registered from, to be forwarded: as it was received, when it is kept as .eml; when it is kept as a
 * page (the setting saveEmailAs), that page with the files the e-mail had. Never the files added to the protocol later: somebody may
 * have put an internal document there.
 */
final class ProtocolEmail
{
    /** The protocol's copy of its e-mail, if it has one */
    public static function file(Protocol $protocol): ?Attachment
    {
        return $protocol->attachments->first(fn (Attachment $a) => EmailFile::is($a->name));
    }

    /** @return list<Attachment> the files that came with the e-mail («<number>-<date>_<key>_<name>», EmailRegistration) */
    private static function files(Protocol $protocol): array
    {
        return $protocol->attachments->filter(fn (Attachment $a) => ! EmailFile::is($a->name)
            && preg_match('~^\d+-\d{8}_\d+(?:-\d+)*_~', basename((string) $a->savedPath)))->values()->all();
    }

    /** @throws ForwardRefused it has none, or a file is not on the disk */
    public static function raw(Protocol $protocol): string
    {
        $mail = self::file($protocol) ?? throw new ForwardRefused('Το πρωτόκολλο δεν έχει αποθηκευμένο e-mail για προώθηση.');
        $content = self::content($mail);
        if (str_ends_with(strtolower((string) $mail->name), '.eml')) {
            return $content;
        }
        $parts = (new Email())->html($content, 'utf-8');
        foreach (self::files($protocol) as $a) {
            $parts->addPart(new DataPart(self::content($a), (string) $a->name, 'application/octet-stream'));
        }

        // no From, Date or Subject: the page says them itself
        return "Message-ID: <protocol.{$protocol->id}@protocol.invalid>\r\nMIME-Version: 1.0\r\n".$parts->getBody()->toString();
    }

    private static function content(Attachment $a): string
    {
        $path = $a->storedFilePath();
        $content = $path === null ? null : Storage::disk()->get($path);

        return $content ?? throw new ForwardRefused("Το αρχείο «{$a->name}» του πρωτοκόλλου δεν βρέθηκε στον διακομιστή: το e-mail δεν προωθήθηκε.");
    }
}
