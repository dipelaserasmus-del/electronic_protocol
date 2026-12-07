<?php

namespace Tests\Unit;

use App\Services\Attachments\PdfSizeAnalysis;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** PC01: a signature must never be missed, not even when the pattern engine gives up on a large file. */
class PdfSignedCheckTest extends TestCase
{
    #[RunInSeparateProcess]
    public function test_the_pattern_engine_failing_counts_as_signed(): void
    {
        // in a fresh process, so the pattern is compiled here without JIT (a JIT-compiled one ignores the limit)
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        $subject = '/Type' . str_repeat(' ', 5000) . 'x';
        $this->assertFalse(@preg_match('~/Type\s*/Sig\b|/Perms\s*<<~', $subject), 'the engine does give up here');
        $this->assertTrue(PdfSizeAnalysis::signed($subject));
    }

    public function test_the_marks_of_a_signature(): void
    {
        $this->assertTrue(PdfSizeAnalysis::signed('<< /ByteRange [0 1 2 3] >>'));
        $this->assertTrue(PdfSizeAnalysis::signed('<< /Type /DocTimeStamp >>'));
        $this->assertTrue(PdfSizeAnalysis::signed("<< /Type\n/Sig /Filter /Adobe.PPKLite >>"));
        $this->assertTrue(PdfSizeAnalysis::signed('<< /Perms << /DocMDP 9 0 R >> >>'));
        $this->assertFalse(PdfSizeAnalysis::signed('<< /Type /Page /Signature (text) >>'));
        $this->assertFalse(PdfSizeAnalysis::signed('<< /Type /Signature >>'), '/Sig as a whole name only');
    }
}
