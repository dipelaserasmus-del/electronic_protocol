<?php

namespace Tests\Unit;

use App\Support\Imap\MessageMover;
use Mockery;
use PHPUnit\Framework\TestCase;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\Folder;

/**
 * R7c (found by the browser test): the setting «Φάκελος εισερχομένων» stores a folder as the server lists it, modified
 * UTF-7 for a Greek name («INBOX.&A6MDxwO,A7sDtQOvA7E-» = INBOX.Σχολεία). webklex's getFolderByPath($path, false)
 * encodes it once more, so the folder was «not found» while it was there. A name written in Greek (.env) still works.
 */
class MessageMoverFolderTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_a_folder_is_found_as_the_server_lists_it_then_as_written_in_greek(): void
    {
        $listed = 'INBOX.&A6MDxwO,A7sDtQOvA7E-';
        $folder = Mockery::mock(Folder::class);
        $client = Mockery::mock(Client::class);
        $client->shouldReceive('getFolderByPath')->with($listed, true, true)->andReturn($folder);
        $this->assertSame($folder, MessageMover::folder($client, $listed));

        $client = Mockery::mock(Client::class);
        $client->shouldReceive('getFolderByPath')->with('INBOX.Σχολεία', true, true)->andReturnNull();
        $client->shouldReceive('getFolderByPath')->with('INBOX.Σχολεία', false, true)->andReturn($folder);   // encoded by webklex
        $this->assertSame($folder, MessageMover::folder($client, 'INBOX.Σχολεία'));

        $client = Mockery::mock(Client::class);
        $client->shouldReceive('getFolderByPath')->andReturnNull();
        $client->shouldReceive('getFolderByName')->with('Παλιός', true)->andReturnNull();
        $this->assertNull(MessageMover::folder($client, 'Παλιός'));
    }
}
