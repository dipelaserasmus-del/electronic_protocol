<?php

namespace App\Support\Mail;

/**
 * R5zv (owner, 2026-12-22): the «Fwd: / Re: / ΠΡΘ: / ΑΠ:» in front of a subject, one or several, as one mark (↪ ↩), to leave
 * room for the subject itself in the inbox's list. Only shown there: the subject of the e-mail and of the protocol stay.
 */
final class SubjectMark
{
    private const FORWARD = 'Fwd|Fw|ΠΡΘ|ΠΡΟΩΘ';

    private const REPLY = 'Re|ΑΠ|ΣΧΕΤ';

    /** @return array{mark: 'forward'|'reply'|null, subject: string} the mark of the outermost; the subject without them */
    public static function split(string $subject): array
    {
        $one = '(?:'.self::FORWARD.'|'.self::REPLY.')\s*(?:\[\d+\])?\s*:\s*';
        if (preg_match("~^\s*(?:$one)+(?=\S)~iu", $subject, $m) !== 1) {
            return ['mark' => null, 'subject' => $subject];
        }

        return ['mark' => preg_match('~^\s*(?:'.self::FORWARD.')~iu', $subject) === 1 ? 'forward' : 'reply',
            'subject' => substr($subject, strlen($m[0]))];
    }
}
