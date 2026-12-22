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
    /** Attachments read at a time (a property so a test can cross the chunks). */
    public static int $chunk = 2000;

    /**
     * @return list<array{date: string, folder: string, features: list<string>}>
     */
    public static function load(?string $from = null, ?string $to = null): array
    {
        $names = [];
        DB::table('attachments')->whereNull('deleted_at')->whereNotNull('name')
            ->when($from, fn ($q) => $q->whereIn('protocol_id', self::ids($from, $to)))
            ->select(['id', 'protocol_id', 'name'])   // lazyById continues from the last row's id
            ->lazyById(self::$chunk)->each(function ($a) use (&$names) {
                $names[$a->protocol_id][] = (string) $a->name;
            });

        $out = [];
        self::query($from, $to)->select(['id', 'protocoldate', 'fakelos', 'thema', 'in_arxi_ekdosis'])
            ->orderBy('protocoldate')->orderBy('id')->cursor()->each(function ($p) use (&$out, $names) {
                if (ProtocolWriter::isPlaceholder(new Protocol(['thema' => (string) $p->thema]))) {
                    return;
                }
                $out[] = ['date' => (string) $p->protocoldate, 'folder' => FolderCode::key((string) $p->fakelos),
                    'features' => Features::ofListed($p->thema, $p->in_arxi_ekdosis, $names[$p->id] ?? [])];
            });

        return $out;
    }

    private static function query(?string $from, ?string $to)
    {
        return DB::table('protocols')->whereNotNull('fakelos')->whereRaw("TRIM(fakelos) <> ''")->whereNotNull('protocoldate')
            ->when(($hidden = \App\Services\Archive\DetachedYears::hidden()) !== [], fn ($q) => $q->whereNotIn('etos', $hidden))   // AR01c
            ->when($from, fn ($q) => $q->where('protocoldate', '>=', $from))
            ->when($to, fn ($q) => $q->where('protocoldate', '<=', $to));
    }

    private static function ids(?string $from, ?string $to)
    {
        return self::query($from, $to)->select('id');
    }
}
