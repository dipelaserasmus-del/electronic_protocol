<?php

namespace Tests\Unit;

use App\Support\Mail\MailHtml;
use PHPUnit\Framework\TestCase;

/**
 * Z33 (C19): an e-mail's HTML for the sandboxed frames (inbox, .eml preview): what the CSP does not cover (DNS
 * prefetching, preconnect, refresh, base) and what the sandbox blocks anyway is removed; never the HTML as it was.
 */
class MailHtmlTest extends TestCase
{
    public function test_hints_refresh_base_and_embedded_elements_are_removed(): void
    {
        $html = '<head><meta charset="windows-1253"><link rel="dns-prefetch" href="//t.example"><LINK rel=preconnect href=//t.example>'
            .'<meta http-equiv="refresh" content="0;url=https://t.example"><base href="https://t.example/"><style>p{color:navy}</style></head>'
            .'<body><p>Γεια <a href="https://example.org/linked">linkedin</a></p><script>x()</script><iframe src="//t.example"></iframe>'
            .'<object data="//t.example"></object><embed src="//t.example"><applet code="x"></applet></body>';

        $out = MailHtml::strip($html);

        $this->assertStringNotContainsString('t.example', $out);
        $this->assertStringNotContainsString('x()', $out);
        $this->assertSame('<head><style>p{color:navy}</style></head><body><p>Γεια <a href="https://example.org/linked">linkedin</a></p></applet></body>', $out);
    }

    /** a large e-mail past PCRE's limits: the tags still go (their contents stay as text), never the HTML as it was */
    public function test_tags_go_also_when_the_pattern_gives_up(): void
    {
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '100');
        try {
            $out = MailHtml::strip('<link rel=preconnect href=//t.example><script>'.str_repeat('a ', 500).'<p>κείμενο</p>');
            $this->assertStringNotContainsString('<link', $out);
            $this->assertStringNotContainsString('<script', $out);
            $this->assertStringContainsString('<p>κείμενο</p>', $out);
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }
    }
}
