<?php

namespace Tests\Unit;

use App\Services\Mail\ImapMailbox;
use PHPUnit\Framework\TestCase;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;

/**
 * R5zj: the text of an e-mail read without marking it read, from what a server really answers (canned lines): an answer
 * the library drops or overwrites must never become an e-mail with an empty text (it would be registered like that).
 */
class ImapPeekTest extends TestCase
{
    /** @param string $answer the server's lines; TAG is the command's own tag */
    private function peek(string $answer, array $uids, ?string &$sent = null): array
    {
        [$ours, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_timeout($ours, 2);
        $protocol = new ImapProtocol(Config::make([]), false, false);
        $protocol->stream = $ours;
        fwrite($server, str_replace('TAG', 'TAG1', $answer));
        try {
            return (new \ReflectionMethod(ImapMailbox::class, 'peek'))->invoke(null, $protocol, $uids);
        } finally {
            stream_set_blocking($server, false);
            $sent = (string) fread($server, 8192);
            $protocol->reset();
        }
    }

    public function test_the_texts_are_read_by_uid_with_peek(): void
    {
        $got = $this->peek("* 1 FETCH (UID 5 BODY[TEXT] {4}\r\nab\r\n)\r\n* 2 FETCH (BODY[TEXT] {3}\r\nxyz UID 7)\r\nTAG OK done\r\n", [5, 7], $sent);
        $this->assertSame([5 => "ab\r\n", 7 => 'xyz'], $got);
        $this->assertStringContainsString('BODY.PEEK[TEXT]', $sent);
        $this->assertStringNotContainsString('RFC822.TEXT', $sent);
    }

    public function test_an_email_whose_text_was_overwritten_is_left_out_not_kept_empty(): void
    {
        // a colleague opened it in the webmail during the download: its flags come after its text, in the same answer
        $got = $this->peek("* 1 FETCH (UID 5 BODY[TEXT] {4}\r\nab\r\n)\r\n* 1 FETCH (FLAGS (\\Seen) UID 5)\r\n* 2 FETCH (UID 7 BODY[TEXT] {3}\r\nxyz)\r\nTAG OK done\r\n", [5, 7]);
        $this->assertSame([7 => 'xyz'], $got);
    }

    public function test_emails_that_left_the_folder_meanwhile_are_not_an_error(): void
    {
        $this->assertSame([], $this->peek("TAG OK done\r\n", [5]));
    }

    public function test_a_refusal_is_an_error(): void
    {
        $this->expectException(\Throwable::class);
        $this->peek("TAG NO not now\r\n", [5]);
    }
}
