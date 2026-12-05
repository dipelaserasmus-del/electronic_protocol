<?php
/*
* File:     imap.php
* Category: config
* Author:   M. Goldenbaum
* Created:  24.09.16 22:36
* Updated:  -
*
* Description:
*  -
*/

/*
| The old app (PHP's imap extension) read "tls" as STARTTLS, and production's .env says IMAP_PORT=143 with
| IMAP_ENCRYPTION=tls. This library reads "tls" as TLS from the first byte, which fails on 143. So "tls" on any
| port but 993 means STARTTLS here too (L03), and the same .env keeps working after the migration.
*/
$imapEncryption = function (mixed $encryption, mixed $port): mixed {
    if (is_string($encryption) && strtolower(trim($encryption)) === 'tls' && (int) $port !== 993) {
        return 'starttls';
    }

    return $encryption;
};

return [

    /*
    |--------------------------------------------------------------------------
    | IMAP default account
    |--------------------------------------------------------------------------
    |
    | The default account identifier. It will be used as default for any missing account parameters.
    | If however the default account is missing a parameter the package default will be used.
    | Set to 'false' [boolean] to disable this functionality.
    |
    */
    'default' => env('IMAP_DEFAULT_ACCOUNT', 'default'),

    // R5m/R5n: the inbox page is drawn at once (last check's e-mails from the cache) and then asks the mail server
    // (EmailInbox::connect); tests of the loaded page switch it off
    'deferred_inbox' => true,

    /*
    | R7c: the folders an e-mail moves to once it is registered or marked «Αναγνωσμένο» (created on first use). The
    | folder the inbox reads is a setting (Ρυθμίσεις → Λογαριασμός εισερχομένων, App\Services\Mail\MailFolders),
    | INBOX by default. Was config/imapFolders.php, which had to be edited in the code.
    */
    'folders' => [
        'registered' => env('IMAP_FOLDER_REGISTERED', 'INBOX.inProtocol'),
        'read' => env('IMAP_FOLDER_READ', 'INBOX.beenRead'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Available IMAP accounts
    |--------------------------------------------------------------------------
    |
    | Every value comes from .env (IMAP_…): nothing here is edited for an installation. R7c removed the old
    | 'gmail' and 'sch' accounts, whose server and password had to be written into this file; a setting that named
    | one of them now names 'default' (migration 2026_12_05_000005).
    |
    */
    'accounts' => array_filter([

        'default' => [ // account identifier
            'host'  => env('IMAP_HOST', 'localhost'),
            'port'  => env('IMAP_PORT', 993),
            'protocol'  => env('IMAP_PROTOCOL', 'imap'), //might also use imap, [pop3 or nntp (untested)]
            'encryption'    => $imapEncryption(env('IMAP_ENCRYPTION', 'ssl'), env('IMAP_PORT', 993)), // false, 'ssl', 'starttls'; 'tls' see above
            'validate_cert' => env('IMAP_VALIDATE_CERT', true),
            'username' => env('IMAP_USERNAME', ''),
            'password' => env('IMAP_PASSWORD', ''),
            // R5m: seconds the server is given to connect and for each reply (busy mornings: raise it, e.g. 60)
            'timeout' => (int) env('IMAP_TIMEOUT', 30),
        ],

        /*
        | L03: optional test account (a real mailbox kept only for trying things out). Present only when
        | TEST_IMAP_HOST is set: the local real-data copy reads it from local-data/test-mailbox.env
        | (./dev.sh real up). Chosen in Ρυθμίσεις → E-mail → «Λογαριασμός εισερχομένων».
        */
        'test' => env('TEST_IMAP_HOST') ? [
            'label' => 'Δοκιμαστικός λογαριασμός'.(env('TEST_IMAP_USERNAME') ? ' ('.env('TEST_IMAP_USERNAME').')' : ''),
            'host' => env('TEST_IMAP_HOST'),
            'port' => env('TEST_IMAP_PORT', 993),
            'protocol' => 'imap',
            'encryption' => $imapEncryption(env('TEST_IMAP_ENCRYPTION', 'ssl'), env('TEST_IMAP_PORT', 993)), // ssl (993) or tls/starttls (143)
            'validate_cert' => env('TEST_IMAP_VALIDATE_CERT', true),
            'username' => env('TEST_IMAP_USERNAME', ''),
            'password' => env('TEST_IMAP_PASSWORD', ''),
            'timeout' => (int) env('TEST_IMAP_TIMEOUT', env('IMAP_TIMEOUT', 30)),
        ] : null,

    ]),

    /*
    | Header decoding. ext-imap is not installed (removed from PHP core, unmaintained), so a
    | custom decoder handles RFC 2047 words and Greek legacy charsets (see App\Support\Imap\HeaderDecoder).
    */
    'decoding' => [
        'options' => [
            'header' => 'utf-8',
            'message' => 'utf-8',
            'attachment' => 'utf-8',
        ],
        'decoder' => [
            'header' => \App\Support\Imap\HeaderDecoder::class,
            'message' => \Webklex\PHPIMAP\Decoder\MessageDecoder::class,
            'attachment' => \Webklex\PHPIMAP\Decoder\AttachmentDecoder::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Available IMAP options
    |--------------------------------------------------------------------------
    |
    | Available php imap config parameters are listed below
    |   -Delimiter (optional):
    |       This option is only used when calling $oClient->
    |       You can use any supported char such as ".", "/", (...)
    |   -Fetch option:
    |       IMAP::FT_UID  - Message marked as read by fetching the message
    |       IMAP::FT_PEEK - Fetch the message without setting the "read" flag
    |   -Body download option
    |       Default TRUE
    |   -Attachment download option
    |       Default TRUE
    |   -Flag download option
    |       Default TRUE
    |   -Message key identifier option
    |       You can choose between 'id', 'number' or 'list'
    |       'id'     - Use the MessageID as array key (default, might cause hickups with yahoo mail)
    |       'number' - Use the message number as array key (isn't always unique and can cause some interesting behavior)
    |       'list'   - Use the message list number as array key (incrementing integer (does not always start at 0 or 1)
    |   -Fetch order
    |       'asc'  - Order all messages ascending (probably results in oldest first)
    |       'desc' - Order all messages descending (probably results in newest first)
    |   -Open IMAP options:
    |       DISABLE_AUTHENTICATOR - Disable authentication properties.
    |                               Use 'GSSAPI' if you encounter the following
    |                               error: "Kerberos error: No credentials cache
    |                               file found (try running kinit) (...)"
    |                               or ['GSSAPI','PLAIN'] if you are using outlook mail
    |   -Decoder options (currently only the message subject and attachment name decoder can be set)
    |       'utf-8' - Uses imap_utf8($string) to decode a string
    |       'mimeheader' - Uses mb_decode_mimeheader($string) to decode a string
    |
    */
    'options' => [
        //'delimiter' => '/',
        'fetch' => \Webklex\PHPIMAP\IMAP::FT_UID,
        'fetch_body' => true,
        'fetch_attachment' => true,
        'fetch_flags' => true,
        'message_key' => 'id',
        'fetch_order' => 'asc',
        'open' => [
            // 'DISABLE_AUTHENTICATOR' => 'GSSAPI'
        ],
        'decoder' => [
            'message' => [
                'subject' => 'utf-8' // mimeheader
            ],
            'attachment' => [
                'name' => 'utf-8' // mimeheader
            ]
        ]
    ],

    /*
    |--------------------------------------------------------------------------
    | Available masking options
    |--------------------------------------------------------------------------
    |
    | By using your own custom masks you can implement your own methods for
    | a better and faster access and less code to write.
    |
    | Checkout the two examples custom_attachment_mask and custom_message_mask
    | for a quick start.
    |
    | The provided masks below are used as the default masks.
     */
    'masks' => [
        'message' => \Webklex\PHPIMAP\Support\Masks\MessageMask::class,
        'attachment' => \Webklex\PHPIMAP\Support\Masks\AttachmentMask::class
    ]
];
