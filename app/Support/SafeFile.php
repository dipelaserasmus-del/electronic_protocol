<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * R4a: files in and out (S06).
 *
 * Out: a stored attachment opens in the browser only when it is a PDF, an image or plain text, and then with the
 * type its extension says, never the type stored at upload (an uploaded .html or .svg used to open as a page of the
 * application and could run script with the user's session). Everything else downloads. The file name is encoded
 * properly (Greek, quotes, ;); the browser may not guess another type (nosniff) or run anything (sandbox).
 *
 * In: uploads larger than config attachments.max_kb, or of a type that runs code (attachments.blocked_extensions,
 * checked on the name and on the content), are refused with a message.
 */
final class SafeFile
{
    /** Response for a file on disk (streamed, not read into memory). */
    public static function download(string $absolutePath, ?string $name, ?string $storedMime = null): BinaryFileResponse
    {
        $name = self::displayName($name, $absolutePath);
        [$disposition, $type] = self::kind($name, $storedMime);
        $type = self::charset($type, fn () => [(string) @file_get_contents($absolutePath, false, null, 0, self::TEXT_SAMPLE),
            (int) @filesize($absolutePath) > self::TEXT_SAMPLE]);
        $response = new BinaryFileResponse($absolutePath, 200, [], false);
        $response->headers->set('Content-Type', $type);
        $response->headers->set('Content-Disposition', self::disposition($disposition, $name));
        return self::harden($response);
    }

    /** Response for content in memory (e.g. an e-mail's attachment, with the charset its part declares). */
    public static function content(string $content, ?string $name, ?string $storedMime = null, ?string $declaredCharset = null): Response
    {
        $name = self::displayName($name);
        [$disposition, $type] = self::kind($name, $storedMime);
        $type = self::charset($type, fn () => [substr($content, 0, self::TEXT_SAMPLE), strlen($content) > self::TEXT_SAMPLE], $declaredCharset);
        $response = new Response($content, 200, ['Content-Type' => $type]);
        $response->headers->set('Content-Disposition', self::disposition($disposition, $name));
        return self::harden($response);
    }

    /** How much of a text file is read for its charset: as much as the preview shows (Attachments\Preview::text()) */
    private const TEXT_SAMPLE = \App\Services\Attachments\Preview::MAX_TEXT_BYTES;

    /**
     * Z33 review (R17): a text file opened in the browser («charset=utf-8» in config attachments.inline) gets the charset
     * of its bytes. Z33 (C13) keeps an e-mail's files as they were sent, so a Greek .txt of an older program is stored
     * and served in Windows-1253, which opened as garbage under «utf-8». UTF-8 when the start of the file (as much as
     * the preview reads, without a character cut at its end) is UTF-8; else the charset the e-mail declared, if it is
     * one browsers know (ISO-8859-7 differs from Windows-1253 in «Ά»); else Windows-1253, as the preview reads it.
     *
     * @param  \Closure(): array{0: string, 1: bool}  $sample  the start of the file, and whether there is more
     */
    private static function charset(string $type, \Closure $sample, ?string $declared = null): string
    {
        if (! preg_match('~^text/[a-z0-9.+-]+; charset=utf-8$~i', $type)) {
            return $type;
        }
        [$bytes, $more] = $sample();
        if (mb_check_encoding($more ? \App\Services\Attachments\Preview::wholeCharacters($bytes) : $bytes, 'UTF-8')) {
            return $type;
        }
        $declared = preg_replace('~^cp(125[0-8])$~', 'windows-$1', strtolower(trim((string) $declared)));
        $charset = preg_match('~^(iso-8859-([1-9]|1[013-6])|windows-125[0-8]|koi8-[ru])$~', $declared) ? $declared : 'windows-1253';

        return preg_replace('~charset=utf-8$~i', 'charset='.$charset, $type);
    }

    /** ['inline'|'attachment', Content-Type] */
    public static function kind(string $name, ?string $storedMime): array
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $inline = config('attachments.inline', []);
        if (isset($inline[$ext])) {
            return ['inline', $inline[$ext]];
        }
        $mime = strtolower(trim((string) $storedMime));
        // whole types only ("officedocument" types contain "xml" and are fine)
        $risky = preg_match('~^(text/html|application/xhtml\+xml|image/svg\+xml|text/xml|application/xml|text/javascript|application/(x-)?(java|ecma)script|application/x-(httpd-)?php|application/x-sh)$~', $mime);
        return ['attachment', ! $risky && preg_match('~^[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*$~', $mime) ? $mime : 'application/octet-stream'];
    }

    /** null when the upload may be stored, otherwise the message for the user */
    public static function refuse(UploadedFile $file): ?string
    {
        $name = (string) $file->getClientOriginalName();
        $maxKb = (int) config('attachments.max_kb', 65536);
        if (! $file->isValid()) {
            return "Το «{$name}» δεν ανέβηκε σωστά. Δοκιμάστε ξανά.";
        }
        if ($file->getSize() > $maxKb * 1024) {
            return "Το «{$name}» είναι μεγαλύτερο από " . FileBadge::size($maxKb * 1024) . '.';
        }
        $blocked = config('attachments.blocked_extensions', []);
        // Z17b: without the spaces and dots at the end, which the stored name loses (FileNames::clean) and Windows ignores:
        // «x.js » was not «js» here but is stored and opened as x.js
        // Z36 (review of Z35 P2): and of the name as it is stored. FileNames::clean() drops invisible characters, so
        // «x.js<zero-width space>» was not «js» here but was stored as x.js. Both names are checked.
        $parts = [];
        foreach ([$name, FileNames::clean($name)] as $spelling) {
            $parts = [...$parts, ...array_map('strtolower', array_map('trim', array_slice(explode('.', rtrim($spelling, " .\t\u{00A0}")), 1)))];   // every extension: "a.pdf.exe"
        }
        // the content too: a program or a web page renamed to .pdf
        $sniffed = self::sniff($file);
        if (array_intersect($parts, $blocked) || preg_match('~^(application/x-(dosexec|msdownload|executable|sharedlib|mach-binary|elf|pie-executable|msi|ms-installer|ms-shortcut)|application/vnd\.microsoft\.portable-executable|text/html|image/svg)~', $sniffed)) {
            return "Το «{$name}» δεν επιτρέπεται: είδος αρχείου που μπορεί να εκτελέσει κώδικα.";
        }
        return null;
    }

    /**
     * The type the content says, as stored with the attachment (mimeType).
     *
     * R1y (owner, 2026-12-04): an e-mail saved by Thunderbird starts with its own «X-Mozilla-Status» lines, which libmagic
     * does not know as mail headers; it then finds the HTML part's «<!DOCTYPE html>» in the first 4 KB (a short text part
     * before it) and calls the whole file text/html, so the e-mail was refused as a file that runs code. A .eml whose
     * content starts with a header block holding From and Date (both required by RFC 5322) is an e-mail. It is never shown
     * as a page: SafeFile::kind() downloads it, and the preview (Preview::mail) shows it sandboxed, without its scripts.
     */
    public static function sniff(UploadedFile $file): string
    {
        $path = (string) $file->getRealPath();
        $sniffed = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($sniffed === 'text/html' && strtolower(pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION)) === 'eml'
            && self::startsWithMailHeaders($path)) {
            return 'message/rfc822';
        }
        return $sniffed;
    }

    /** Every line up to the first empty one a header («Name: value») or its continuation, with From and Date among them */
    private static function startsWithMailHeaders(string $path): bool
    {
        $head = (string) @file_get_contents($path, false, null, 0, 65536);
        if (! preg_match('~\A(.*?)\r?\n\r?\n~s', $head, $m)) {
            return false;
        }
        $names = [];
        foreach (preg_split('~\r?\n~', $m[1]) as $i => $line) {
            if (preg_match('~^([A-Za-z0-9][A-Za-z0-9_-]*)[ \t]*:~', $line, $h)) {
                $names[strtolower($h[1])] = true;
            } elseif ($i === 0 || ! preg_match('~^[ \t]~', $line)) {
                return false;
            }
        }
        return isset($names['from'], $names['date']);
    }

    private static function displayName(?string $name, ?string $path = null): string
    {
        $name = str_replace(['/', '\\', "\r", "\n", "\0"], '_', trim((string) $name));
        return $name !== '' ? $name : ($path ? basename($path) : 'αρχείο');
    }

    private static function disposition(string $type, string $name): string
    {
        $fallback = preg_replace('/[^\x20-\x7E]|["\\\\%\/]/', '_', $name) ?: 'file';
        return HeaderUtils::makeDisposition($type, $name, $fallback);
    }

    private static function harden(Response $response): Response
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store');
        // PDFs and raster images can't run script in the application; Chrome refuses to show a sandboxed PDF.
        // Everything else (text, downloads) gets the sandbox, in case a browser renders it anyway.
        if (! preg_match('~^(application/pdf|image/(png|jpeg|gif|webp))$~', (string) $response->headers->get('Content-Type'))) {
            $response->headers->set('Content-Security-Policy', "sandbox; default-src 'none'");
        }
        return $response;
    }
}
