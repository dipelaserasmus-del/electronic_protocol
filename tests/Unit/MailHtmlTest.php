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

    /**
     * Z33 review (R15): removing a tag never joins what was around it into a new one. A browser reads
     * `<li<link>nk rel=preconnect …>` as one harmless tag named «li<link»; deleting the inner `<link>` alone left a
     * working `<link rel=preconnect>` (and so a `<meta http-equiv=refresh>`, a `<base>` or, with a container, a `<script>`).
     */
    public function test_removing_a_tag_never_joins_the_text_around_it_into_a_new_one(): void
    {
        foreach ([
            '<li<link>nk rel="preconnect" href="https://u123.t.example">',
            '<LI<LINK>NK rel=dns-prefetch href=//u123.t.example>',
            '<me<meta>ta http-equiv="refresh" content="0;url=https://t.example/x">',
            '<ba<base>se href="https://t.example/">',
            '<li<li<li<link>nk>nk>nk rel=preconnect href=//t.example>',
            '<li<script>x()</script>nk rel=preconnect href=//t.example>',
            '<li<scr<script></script>ipt>nk rel=preconnect href=//t.example>',
            '<<link>link rel=preconnect href=//t.example>',
            '<p><style></sty<link>le><link rel=preconnect href=//t.example></style></p>',
        ] as $html) {
            $out = MailHtml::strip('<p>Καλημέρα</p>'.$html);
            foreach (['link', 'meta', 'base', 'script'] as $tag) {
                $this->assertDoesNotMatchRegularExpression("~<$tag\\b~i", $out, "$html gave $out");
            }
            $this->assertDoesNotMatchRegularExpression('~</style~i', substr($out, 0, (int) strrpos($out, '</style>')), "$html gave $out");
            $this->assertStringStartsWith('<p>Καλημέρα</p>', $out);
        }
    }

    /**
     * Z33 review (R16): the work grows with the size of the HTML, not with its square. A container that never closes
     * (`<embed>` is void) made the pattern look for its end through the rest of the e-mail, for each one: 60,000
     * `<embed>` (420 KB) kept a PHP worker busy for about 12 s on every view of the e-mail (larger ones reached PCRE's
     * limit and took the fallback).
     */
    public function test_many_unclosed_containers_take_linear_time(): void
    {
        foreach (['<embed src=x>', '<frame>', '<iframe src=x>', '<li<link>', '<script>'] as $tag) {
            $html = '<p>αρχή</p>'.str_repeat($tag, 50000).'<p>τέλος</p>';
            $start = hrtime(true);
            $out = MailHtml::strip($html);
            $seconds = (hrtime(true) - $start) / 1e9;
            $this->assertLessThan(2.0, $seconds, "$tag: {$seconds}s");
            $this->assertDoesNotMatchRegularExpression('~<(embed|frame|iframe|link|script)\\b~i', $out);
            $this->assertStringEndsWith('<p>τέλος</p>', $out);
        }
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
