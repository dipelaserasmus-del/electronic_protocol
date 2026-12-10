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

    /**
     * Z35 (P9, penetration test): the other GET that sent back, a download whose file is missing from the disk (the
     * tester's second pointer; ProtocolController::download), also stays on this site.
     */
    public function test_a_missing_file_never_sends_to_another_site(): void
    {
        $writer = $this->writer();
        $p = \App\Models\Protocol::factory()->number(3)->create(['user_id' => $writer->id]);
        $a = \App\Models\Attachment::create(['protocol_id' => $p->id, 'name' => 'gone.pdf', 'savedPath' => 'arxeio/none/gone.pdf', 'mimeType' => 'application/pdf']);

        $this->actingAs($writer)->withHeader('Referer', self::EVIL)->get("/download/{$a->id}")
            ->assertRedirect(url('/home/list/d'))->assertSessionHas('notification');
        $this->withHeader('Referer', url("/home/{$p->id}"))->get("/download/{$a->id}")->assertRedirect(url("/home/{$p->id}"));
    }

    /** Z35 (P9): no handler is left that sends to the Referer as it is (Laravel's back(), redirect()->back(), previous()) */
    public function test_no_code_sends_back_without_safe_back(): void
    {
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), 'Support/SafeBack.php')) {
                continue;
            }
            $code = preg_replace('~/\*.*?\*/|//[^\n]*~s', '', (string) file_get_contents($file->getPathname()));
            if (preg_match('/\bback\(\)|->back\(|Redirect::back|url\(\)->previous\(|URL::previous/', $code)) {
                $found[] = substr($file->getPathname(), strlen(base_path()) + 1);
            }
        }
        $this->assertSame([], $found, 'use App\\Support\\SafeBack');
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
