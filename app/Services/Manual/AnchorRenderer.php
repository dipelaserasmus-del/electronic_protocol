<?php

namespace App\Services\Manual;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/** GR01: `<a id="…"></a>`, the id already checked (letters of any alphabet, digits, `-`, `_`). */
final class AnchorRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        Anchor::assertInstanceOf($node);

        return new HtmlElement('a', ['id' => $node->id], '');
    }
}
