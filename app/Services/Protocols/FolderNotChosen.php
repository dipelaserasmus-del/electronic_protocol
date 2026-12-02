<?php

namespace App\Services\Protocols;

/**
 * R1t (owner, 2026-12-02): a new protocol from the form, otherwise ready to be saved, has no folder although it normally
 * would (ProtocolWriter::asksForFolder()). Nothing was saved; the form shows its warning under «Φάκελος» and the user
 * chooses a folder or «Καταχώριση χωρίς φάκελο».
 */
final class FolderNotChosen extends \RuntimeException
{
}
