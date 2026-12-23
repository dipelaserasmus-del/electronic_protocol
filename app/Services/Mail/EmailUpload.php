<?php

namespace App\Services\Mail;

use App\Models\User;
use App\Support\Mail\MailContent;
use App\Support\Mail\MailParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * R1r (owner, 2026-12-01): an e-mail saved from the user's mail program (.eml) and chosen or dropped in the new protocol
 * form fills the form in as the inbox does (EmailRegistration::defaults()), so e-mails can be registered from any mail
 * program. The form is only filled in: the user checks it, changes what they want and saves it as usual.
 *
 * What is read: the same summary as the inbox (MailParser → MailContent: Greek charsets, winmail.dat), the e-mail's
 * date (email_date: the receipt says «the message you sent on …» and Τόπος έκδοσης is not asked for, as in the inbox),
 * and its attachments, each made a new file of the form (a Livewire temporary upload, as if the user had chosen it), so
 * the user removes the ones not wanted as with any other new file.
 */
final class EmailUpload
{
    /** The fields the e-mail fills in, when empty, and the access they need (ProtocolAccess: head / in). */
    public const FIELDS = ['thema' => 'head', 'paratiriseis' => 'head', 'in_num' => 'in', 'in_date' => 'in',
        'in_arxi_ekdosis' => 'in', 'in_paraliptis' => 'in', 'in_perilipsi' => 'in'];

    /** An e-mail saved as a file: by its extension (.eml), as every mail program names it. */
    public static function is(UploadedFile $file): bool
    {
        return strtolower(pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION)) === 'eml';
    }

    /**
     * The form's values, the e-mail's date, the reply address and its attachments; null when it is not an e-mail
     * that can be read (no headers at all, or the parser gave up).
     *
     * @return array{fields: array<string, string>, email_date: string, sender: string, reply_to: string, subject: string,
     *               files: list<TemporaryUploadedFile>}|null
     */
    public static function read(UploadedFile $file, User $user): ?array
    {
        $raw = @file_get_contents((string) $file->getRealPath());
        if ($raw === false || trim($raw) === '') {
            return null;
        }
        try {
            $mail = MailParser::parse($raw);
            $summary = MailContent::summary($mail);
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
        if (($summary['from_email'] ?? '') === '' && trim((string) $summary['subject']) === '' && $summary['date'] === null) {
            return null;   // not an e-mail: a text file named .eml
        }

        $defaults = EmailRegistration::defaults($summary, $user);
        $fields = array_intersect_key($defaults, self::FIELDS);
        $fields['paratiriseis'] = 'παρελήφθη με email';   // what the inbox writes on save when Παρατηρήσεις is empty
        $date = MailContent::date($mail) ?? new \DateTimeImmutable();

        $files = [];
        foreach ($summary['attachments'] as $attachment) {
            $part = MailContent::attachment($mail, (string) $attachment['key']);
            if ($part !== null) {
                // the name the inbox shows (a nameless part gets one from its type)
                $files[] = self::temporary((string) $attachment['name'], (string) $part['mime'], (string) $part['content']);
            }
        }

        return [
            'fields' => array_map('strval', $fields),
            'email_date' => $date->setTimezone(EmailRegistration::zone())->format('d/m/Y H:i:s'),
            'sender' => MailContent::sender($summary),   // FR11: as the e-mail has it, before SenderNames
            'reply_to' => (string) $defaults['reply_to_email'],
            'subject' => (string) $summary['subject'],
            'files' => $files,
        ];
    }

    /** A file kept by Livewire as if the browser had uploaded it (its disk and folder, with the name in its meta file). */
    private static function temporary(string $name, string $mime, string $content): TemporaryUploadedFile
    {
        $disk = Storage::disk(FileUploadConfiguration::disk());
        $stored = Str::random(40).'.bin';
        $disk->put(FileUploadConfiguration::path($stored), $content);
        $disk->put(FileUploadConfiguration::path($stored.'.json'), json_encode([
            'name' => $name !== '' ? $name : 'αρχείο',
            'type' => $mime !== '' ? $mime : 'application/octet-stream',
            'size' => strlen($content),
            'hash' => $stored,
        ], JSON_UNESCAPED_UNICODE));

        return TemporaryUploadedFile::createFromLivewire($stored);
    }
}
