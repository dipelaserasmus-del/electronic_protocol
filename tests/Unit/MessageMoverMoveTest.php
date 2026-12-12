<?php

namespace Tests\Unit;

use App\Support\Imap\MessageMover;
use Mockery;
use PHPUnit\Framework\TestCase;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\Config;
use Webklex\PHPIMAP\Connection\Protocols\ImapProtocol;
use Webklex\PHPIMAP\Folder;

/** R5zj: e-mails downloaded in the background are not read: moving one marks it read first; a refused mark does not stop it. */
class MessageMoverMoveTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function sent(string $answers): string
    {
        [$ours, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        stream_set_timeout($ours, 2);
        $protocol = new ImapProtocol(Config::make([]), false, false);
        $protocol->stream = $ours;
        fwrite($server, $answers);
        $folder = fn (string $path) => tap(Mockery::mock(Folder::class), fn ($f) => $f->path = $path);
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('getFolderByPath')->andReturnUsing(fn ($path) => $folder($path));
        $client->shouldReceive('openFolder')->with('INBOX', true)->once()->andReturn([]);
        $client->shouldReceive('getConnection')->andReturn($protocol);
        try {
            MessageMover::move($client, 'INBOX', 5, 'INBOX.inProtocol');
        } finally {
            stream_set_blocking($server, false);
            $sent = (string) fread($server, 8192);
            $protocol->reset();
        }

        return $sent;
    }

    public function test_it_is_marked_read_then_moved(): void
    {
        $this->assertMatchesRegularExpression('~UID STORE 5 \+FLAGS\.SILENT \(\\\\Seen\).*UID MOVE 5 ~s', $this->sent("TAG1 OK\r\nTAG2 OK moved\r\n"));
    }

    public function test_a_refused_mark_does_not_stop_the_move(): void
    {
        // report() needs the application's container: a bare one that takes it
        $app = new \Illuminate\Container\Container;
        $app->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, tap(Mockery::mock(\Illuminate\Contracts\Debug\ExceptionHandler::class), fn ($h) => $h->shouldReceive('report')->once()));
        $before = \Illuminate\Container\Container::getInstance();
        \Illuminate\Container\Container::setInstance($app);
        try {
            $this->assertStringContainsString('UID MOVE 5 ', $this->sent("TAG1 NO read-only\r\nTAG2 OK moved\r\n"));
        } finally {
            \Illuminate\Container\Container::setInstance($before);
        }
    }
}
