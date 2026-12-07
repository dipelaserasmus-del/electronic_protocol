<?php

namespace Tests\Feature;

/**
 * LIC01 (owner, 2026-12-04): the new work is under «Άδεια Μη Εμπορικής Χρήσης» (LICENSE, Greek), the original
 * author's parts stay MIT (NOTICE keeps his notice), and «Πληροφορίες» says the same in short.
 */
class LicenceTest extends FeatureTestCase
{
    private function file(string $name): string
    {
        // the texts wrap their lines: compare with every run of white space as one space
        return preg_replace('/\s+/u', ' ', file_get_contents(base_path($name)));
    }

    public function test_the_licence_names_both_copyright_holders_and_the_owner_s_terms(): void
    {
        $licence = $this->file('LICENSE');
        $this->assertStringContainsString('Copyright (c) 2017 Γεώργιος Θεοδώρου', $licence);
        $this->assertStringContainsString('Copyright (c) 2026 thagorastos', $licence);
        foreach (['ΑΔΕΙΑ ΜΗ ΕΜΠΟΡΙΚΗΣ ΧΡΗΣΗΣ', 'Πανελλήνιου Σχολικού Δικτύου (sch.gr)', 'αποκλειστικά για δοκιμή',
            'ΑΠΑΓΟΡΕΥΣΗ ΕΜΠΟΡΙΚΗΣ ΧΡΗΣΗΣ', '«ως έχει»', 'δικαστήρια του Ηρακλείου', 'NOTICE'] as $term) {
            $this->assertStringContainsString($term, $licence);
        }
        $this->assertStringNotContainsString('Permission is hereby granted', $licence, 'the MIT text lives in NOTICE');
    }

    /** TH02 (owner, 2026-12-06): the licence, NOTICE and the about page name the work «Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ» */
    public function test_the_licence_names_the_work_theseus_and_the_original_work_keeps_its_name(): void
    {
        $licence = $this->file('LICENSE');
        $this->assertStringContainsString('ΑΔΕΙΑ ΜΗ ΕΜΠΟΡΙΚΗΣ ΧΡΗΣΗΣ — ΗΛΕΚΤΡΟΝΙΚΟ ΠΡΩΤΟΚΟΛΛΟ ΘΗΣΕΑΣ', $licence);
        $this->assertStringContainsString('Το Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ (https://github.com/dipelaserasmus-del/electronic_protocol)', $licence);
        $this->assertStringContainsString('αρχικό έργο «Ηλεκτρονικό Πρωτόκολλο» του Γεωργίου Θεοδώρου', $licence);
        $this->assertStringContainsString('Έκδοση 1.0, 4 Δεκεμβρίου 2026', $licence, 'the terms did not change: same version and date');

        $notice = $this->file('NOTICE');
        $this->assertStringContainsString('«Άδεια Μη Εμπορικής Χρήσης — Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ» (αρχείο LICENSE)', $notice);
        $this->assertStringContainsString('fork του έργου «Ηλεκτρονικό Πρωτόκολλο» του Γεωργίου Θεοδώρου', $notice);

        $this->get('/about')->assertOk()->assertSee('Το Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ διατίθεται');
    }

    /** TH02: the application's own e-mails (not the receipts, which speak of the office's registry) carry the new name */
    public function test_the_applications_own_e_mails_carry_the_new_name(): void
    {
        $views = array_merge(glob(resource_path('views/emails/*.blade.php')), [
            resource_path('views/diekpInformMail.blade.php'), resource_path('views/diekperaiosiMail.blade.php'),
        ]);
        $named = 0;
        foreach ($views as $view) {
            if (basename($view) === 'receipt.blade.php') {
                continue;
            }
            $text = file_get_contents($view);
            $this->assertSame(
                substr_count($text, 'Ηλεκτρονικό Πρωτόκολλο'), substr_count($text, 'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ'), basename($view)
            );
            $named += substr_count($text, 'Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ');
        }
        $this->assertSame(9, $named, 'seven backup e-mails (AR01c: the detached years\' one) and the two assignment e-mails');
    }

    public function test_the_notice_keeps_the_original_mit_notice_whole(): void
    {
        $notice = $this->file('NOTICE');
        $this->assertStringContainsString('Copyright (c) 2017 Γεώργιος Θεοδώρου', $notice);
        $this->assertStringContainsString('Permission is hereby granted, free of charge', $notice);
        $this->assertStringContainsString('The above copyright notice and this permission notice shall be included', $notice);
        $this->assertStringContainsString('https://github.com/g-theodoroy/electronic_protocol', $notice);
        // LIC02 (owner, 2026-12-05): the date from which LICENSE applies, worded without reading the older licence file
        $this->assertStringContainsString('ισχύει για τις εκδόσεις από τις 4 Δεκεμβρίου 2026 (PR #266) και μετά', $notice);
        $this->assertStringContainsString('Για παλαιότερες εκδόσεις ισχύει το αρχείο άδειας που τις συνόδευε.', $notice);
    }

    public function test_composer_no_longer_says_mit(): void
    {
        $this->assertSame('proprietary', json_decode($this->file('composer.json'), true)['license']);
    }

    public function test_the_about_page_states_the_licence_and_keeps_the_original_developers(): void
    {
        $page = $this->get('/about')->assertOk();
        $page->assertSee('id="about-licence"', false)->assertSee('id="about-history"', false)
            ->assertSee('Άδεια χρήσης')->assertSee('sch.gr')->assertSee('Αποποίηση ευθυνών')->assertSee('Υποστήριξη')
            ->assertSee('thagorastos')->assertSee('Γεώργιος Θεοδώρου')->assertSee('Παναγιώτης Ζώτος')
            ->assertSee('electronic_protocol/blob/master/LICENSE', false);
        // the old texts: the wrong licence, the original author's e-mail and donation button
        $page->assertDontSee('GNU')->assertDontSee('mailto:', false)->assertDontSee('paypal', false);
    }

    /** RD01 (owner, 2026-12-05): Claude Code is named as the programmer of the new version, on the page and in the README */
    public function test_the_about_page_and_the_readme_name_claude_code_as_the_programmer(): void
    {
        $this->get('/about')->assertOk()
            ->assertSee('id="about-programming"', false)
            ->assertSeeInOrder(['Συντήρηση:', 'thagorastos', 'Προγραμματισμός:', 'Claude Code', 'Anthropic'])
            ->assertSee('href="https://claude.com/claude-code"', false);
        $readme = $this->file('README.md');
        $this->assertStringContainsString('## Συντελεστές', $readme);
        $this->assertStringContainsString('Claude Code', $readme);
        $this->assertStringContainsString('Γεώργιος Θεοδώρου', $readme);
    }
}
