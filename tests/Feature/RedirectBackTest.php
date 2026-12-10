<?php

namespace Tests\Feature;

/**
 * Z33 (C43, third security review): «back» goes only to a page of this site. Laravel's back() takes the browser's
 * Referer as it is, so a link on another site to a page that sends the user back (a number that does not exist, a
 * printout refused by «Περιορισμός λίστας», the inbox without access) sent a signed-in user on to that other site:
 * an open redirect, a copy of the sign-in page one click away from the school's own address.
 */
class RedirectBackTest extends FeatureTestCase
{
    private const EVIL = 'https://evil.example/login';

    public function test_a_number_that_does_not_exist_never_sends_to_another_site(): void
    {
        $user = $this->writer();
        $this->actingAs($user)->withHeader('Referer', self::EVIL)->get('/goto/2026/999999?find=1')
            ->assertRedirect(url('/home/list/d'))->assertSessionHas('notification');

        $this->withHeader('Referer', url('/home/list?page=2'))->get('/goto/2026/999999?find=1')
            ->assertRedirect(url('/home/list?page=2'));
    }

    public function test_a_refused_printout_and_inbox_never_send_to_another_site(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        $this->setting('defaultImapEmail', 'office@example.test');
        $this->setting('allowedEmailUsers', 'someone-else');   // the inbox: not for this writer
        $writer = $this->writer();
        foreach (['/print', '/printed?etosForMany=2026', '/printAttachments', '/inbox'] as $page) {
            $this->actingAs($writer)->withHeader('Referer', self::EVIL)->get($page)->assertRedirect(url('/home/list/d'));
        }
        $this->withHeader('Referer', url('/home/list'))->get('/print')->assertRedirect(url('/home/list'));
    }

    public function test_a_look_alike_address_is_another_site(): void
    {
        $this->setting('limitProtocolAccessList', 1);
        $this->actingAs($this->writer());
        foreach ([url('/').'.evil.example/', url('/').'@evil.example/', '//evil.example/'] as $referer) {
            $this->withHeader('Referer', $referer)->get('/print')->assertRedirect(url('/home/list/d'));
        }
    }
}
