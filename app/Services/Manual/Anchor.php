<?php

namespace App\Services\Manual;

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * GR01: a named place on a manual page, written in the Markdown as `<a id="backups"></a>` (a link's `#backups` lands
 * there). The manual's raw HTML is otherwise escaped; only this exact form becomes an anchor (ManualBuilder).
 */
final class Anchor extends AbstractInline
{
    public function __construct(public readonly string $id)
    {
        parent::__construct();
    }
}
