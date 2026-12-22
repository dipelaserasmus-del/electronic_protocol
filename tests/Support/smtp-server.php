<?php

/**
 * R5zl: a small SMTP server for ReceiptRetriesTest, as a process of its own. Arguments: a folder. It writes its port to
 * <folder>/port, reads <folder>/mode at every connection and appends the subject of each accepted e-mail to <folder>/mails.
 * Modes: ok | silent (never greets) | hang-rcpt | refuse (550 to RCPT) | policy (550 5.7.1 to RCPT) | limit (550 without a code to RCPT) | rate (421 to RCPT) | later (451 to RCPT)
 * FR04: <folder>/addresses (JSON, address => answer to its RCPT) goes before the mode; <folder>/envelopes gets the recipients of each accepted
 * e-mail (a JSON list a line) and <folder>/text the last one's text.
 * | spam (554 after the e-mail) | data-later (takes the e-mail, then 451) | unsure (takes the e-mail, never answers) | login (535)
 */
[, $dir] = $argv;
$server = stream_socket_server('tcp://127.0.0.1:0');
file_put_contents("$dir/port.tmp", substr(strrchr(stream_socket_get_name($server, false), ':'), 1));
rename("$dir/port.tmp", "$dir/port");
$held = [];
while (($c = @stream_socket_accept($server, 120)) !== false) {
    $mode = trim((string) file_get_contents("$dir/mode"));
    file_put_contents("$dir/connections", "$mode\n", FILE_APPEND);
    if ($mode === 'silent') {
        $held[] = $c;   // open, and not a word
        continue;
    }
    $say = fn (string $line) => fwrite($c, $line."\r\n");
    $say('220 test');
    $to = [];
    $special = is_file("$dir/addresses") ? (array) json_decode((string) file_get_contents("$dir/addresses"), true) : [];
    while (($line = fgets($c)) !== false) {
        $verb = strtoupper(substr(trim($line), 0, 4));
        if ($verb === 'RCPT') {
            $address = strtolower(trim(substr(trim($line), 8), '<> '));
            if (isset($special[$address])) {
                $say($special[$address]);
                continue;
            }
            $to[] = $address;
            if ($mode === 'hang-rcpt') {
                $held[] = $c;
                break;
            }
            $say(['refuse' => '550 5.1.1 no such user', 'policy' => '550 5.7.1 too many recipients', 'limit' => '550 Daily user sending limit exceeded', 'later' => '451 4.3.0 try later', 'rate' => '421 4.7.0 Too many messages, rate limited'][$mode] ?? '250 ok');
        } elseif ($verb === 'DATA') {
            $say('354 go on');
            $subject = $id = $text = '';
            while (($l = fgets($c)) !== false && rtrim($l) !== '.') {
                $text .= str_starts_with($l, '..') ? substr($l, 1) : $l;
                $id = stripos($l, 'Message-ID:') === 0 ? trim(substr($l, 11)) : $id;
                $subject = stripos($l, 'To:') === 0 ? trim(substr($l, 3)) : $subject;
            }
            if ($mode === 'spam') {
                file_put_contents("$dir/refused", "$subject\n", FILE_APPEND);
                $say('554 5.7.1 rejected as spam');
                continue;
            }
            file_put_contents("$dir/mails", "$subject\n", FILE_APPEND);
            file_put_contents("$dir/ids", "$id\n", FILE_APPEND);
            file_put_contents("$dir/envelopes", json_encode($to)."\n", FILE_APPEND);
            file_put_contents("$dir/text", $text);
            $to = [];
            if ($mode === 'data-later') {
                $say('451 4.3.0 try later');
                continue;
            }
            if ($mode === 'unsure') {
                $held[] = $c;
                break;
            }
            $say('250 ok');
        } elseif ($verb === 'MAIL' && $mode === 'login') {
            $say('535 5.7.8 authentication');
        } elseif ($verb === 'QUIT') {
            $say('221 bye');
            break;
        } else {
            $say('250 ok');
        }
    }
}
