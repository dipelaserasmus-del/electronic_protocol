<?php

namespace Tests\Support;

/**
 * Livewire marks every Blade @if / @foreach with a pair of comments and redraws the page by them: a pair split across
 * two elements makes a later redraw fail half-way in the browser («reading 'before'», R5zb). Every element's own child
 * comments must pair up.
 */
trait LivewireBlocks
{
    protected function assertBlocksPair(string $html, string $label): void
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
        libxml_clear_errors();
        $walk = function (\DOMNode $el, string $path) use (&$walk, $label) {
            $open = 0;
            foreach ($el->childNodes as $n) {
                if ($n instanceof \DOMComment) {
                    $open += trim($n->data) === '[if BLOCK]><![endif]' ? 1 : (trim($n->data) === '[if ENDBLOCK]><![endif]' ? -1 : 0);
                }
                if ($n instanceof \DOMElement) {
                    $walk($n, $path.' > '.$n->nodeName.($n->getAttribute('id') ? '#'.$n->getAttribute('id') : ''));
                }
            }
            $this->assertSame(0, $open, "$label: unpaired Livewire block markers in $path");
        };
        $walk($doc->documentElement, 'html');
    }
}
