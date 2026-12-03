<?php

namespace App\Services\Protocols;

use App\Models\Config;
use App\Models\Protocol;
use App\Services\Stamp\StampRenderer;
use App\Services\Stamp\StampTemplate;

/**
 * R7a (owner, 2026-12-03): the receipt e-mail, laid out as the printable receipt (/receipt/{id}, R2v): the number and
 * the date large, the details, «Ο/Η παραλαβών/ούσα» with the name of «Παρελήφθη από:» and, in the place of
 * «Σφραγίδα», the office's stamp with this protocol's number and date (empty, as on paper, when no stamp is set up).
 *
 * The stamp travels as an inline picture (`cid:`): mail programs block `data:` pictures. One view for both kinds of
 * receipt: a protocol's (the form's button, a save with "send receipt") and an e-mail's registered from the inbox.
 */
final class ReceiptMail
{
    public const STAMP_NAME = 'stamp.png';

    /** the stamp in the e-mail: sharp enough on high-density screens, small enough to send */
    public const STAMP_DPI = 300;

    /**
     * @return array{subject: string, html: string, inline: array<string, array{data: string, mime: string}>}
     */
    public static function build(Protocol $protocol, ?string $emaildate = null, ?string $sender = null): array
    {
        $stamp = self::stamp($protocol);
        $html = view('emails.receipt', [
            'protocol' => $protocol,
            'emaildate' => $emaildate,
            'office' => (string) Config::getConfigValueOf('ipiresiasName'),
            'sender' => $sender,
            'stamp' => $stamp === null ? null : ['src' => 'cid:'.self::STAMP_NAME, 'width' => $stamp['width']],
        ])->render();

        return [
            'subject' => $emaildate === null ? 'Καταχώριση στο Ηλεκτρονικό Πρωτόκολλο.' : 'Καταχώριση email στο Ηλεκτρονικό Πρωτόκολλο.',
            'html' => $html,
            'inline' => $stamp === null ? [] : [self::STAMP_NAME => ['data' => $stamp['png'], 'mime' => 'image/png']],
        ];
    }

    /**
     * The office uses the stamp when its template was saved (Ρυθμίσεις → Σφραγίδα) or the attachments get it
     * (setting putStamp); otherwise the place stays empty.
     */
    public static function stampIsSetUp(): bool
    {
        $template = Config::getConfigValueOf(StampTemplate::SETTING);

        return (is_string($template) && trim($template) !== '') || (bool) Config::getConfigValueOf('putStamp');
    }

    /** @return array{png: string, width: int}|null the picture and its width on screen (CSS pixels, the template's mm) */
    private static function stamp(Protocol $protocol): ?array
    {
        if (! self::stampIsSetUp()) {
            return null;
        }
        try {
            $template = StampTemplate::current();
            $image = (new StampRenderer())->render($template, StampTemplate::valuesFor($protocol), self::STAMP_DPI);
            ob_start();
            imagepng($image, null, 9);
            $png = (string) ob_get_clean();
        } catch (\Throwable $e) {
            report($e);   // a stamp that cannot be drawn must not stop the receipt

            return null;
        }

        return $png === '' ? null : ['png' => $png, 'width' => (int) round($template->width * 96 / 25.4)];
    }
}
