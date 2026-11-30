<?php

namespace App\Services\Folders\Suggestions;

use App\Models\Protocol;
use App\Services\Protocols\ProtocolWriter;
use App\Support\FolderCode;
use Illuminate\Support\Facades\DB;

/**
 * FS01: the protocols a folder suggestion learns from: those with a folder, oldest first, by protocol date (optionally
 * from / to a date). Left out: protocols without a folder (on hold) and placeholders (ΕΛΕΥΘΕΡΟ). Attachments in the
 * trash do not count. The folder is its key (FolderCode::key), so «Φ12» and «Φ.12» are one folder.
 */
final class TrainingSet
{
    /**
     * @return list<array{date: string, folder: string, features: list<string>}>
     */
    public static function load(?string $from = null, ?string $to = null): array
    {
        $names = [];
        DB::table('attachments')->whereNull('deleted_at')->whereNotNull('name')
            ->when($from, fn ($q) => $q->whereIn('protocol_id', self::ids($from, $to)))
            ->orderBy('id')->select(['protocol_id', 'name'])
            ->lazyById(2000)->each(function ($a) use (&$names) {
                $names[$a->protocol_id][] = (string) $a->name;
            });

        $out = [];
        self::query($from, $to)->select(['id', 'protocoldate', 'fakelos', 'thema', 'in_arxi_ekdosis'])
            ->orderBy('protocoldate')->orderBy('id')->cursor()->each(function ($p) use (&$out, $names) {
                if (ProtocolWriter::isPlaceholder(new Protocol(['thema' => (string) $p->thema]))) {
                    return;
                }
                $out[] = ['date' => (string) $p->protocoldate, 'folder' => FolderCode::key((string) $p->fakelos),
                    'features' => Features::of($p->thema, $p->in_arxi_ekdosis, $names[$p->id] ?? [])];
            });

        return $out;
    }

    private static function query(?string $from, ?string $to)
    {
        return DB::table('protocols')->whereNotNull('fakelos')->whereRaw("TRIM(fakelos) <> ''")->whereNotNull('protocoldate')
            ->when($from, fn ($q) => $q->where('protocoldate', '>=', $from))
            ->when($to, fn ($q) => $q->where('protocoldate', '<=', $to));
    }

    private static function ids(?string $from, ?string $to)
    {
        return self::query($from, $to)->select('id');
    }
}
