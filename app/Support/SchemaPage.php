<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The database schema page (pages/schema.html, pages/schema.el.html) reads pages/schema.json. Its structure (tables,
 * columns, types, keys, indexes) comes from the migrated database; its words (each table's area and description, each
 * column's description, the links the application keeps between tables) are written by hand in English and Greek.
 *
 * `artisan schema:page` merges the live structure into the file and keeps the words; SchemaPageTest fails when a
 * migration changed the structure and the file was not regenerated, or a table or column has no description.
 */
class SchemaPage
{
    public const FILE = 'pages/schema.json';

    /** the areas a table can belong to (the page's colours and legend) */
    public const GROUPS = ['proto', 'people', 'folder', 'mail', 'backup', 'archive', 'system'];

    /** fk: a FOREIGN KEY in the database; logical: an id column the application keeps; code: a code or value; actor: who did it */
    public const KINDS = ['fk', 'logical', 'code', 'actor'];

    /** @return array<string, array{cols: list<array>, indexes: list<string>}> the current database, table => structure */
    public static function live(): array
    {
        $db = DB::getDatabaseName();
        $tables = [];
        $columns = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', $db)
            ->orderBy('TABLE_NAME')->orderBy('ORDINAL_POSITION')
            ->get(['TABLE_NAME', 'COLUMN_NAME', 'COLUMN_TYPE', 'IS_NULLABLE', 'COLUMN_DEFAULT', 'EXTRA']);
        $stats = DB::table('information_schema.STATISTICS')->where('TABLE_SCHEMA', $db)
            ->orderBy('TABLE_NAME')->orderBy('INDEX_NAME')->orderBy('SEQ_IN_INDEX')
            ->get(['TABLE_NAME', 'INDEX_NAME', 'NON_UNIQUE', 'COLUMN_NAME']);
        $fks = DB::table('information_schema.KEY_COLUMN_USAGE as k')
            ->join('information_schema.REFERENTIAL_CONSTRAINTS as r', function ($j) {
                $j->on('r.CONSTRAINT_SCHEMA', '=', 'k.CONSTRAINT_SCHEMA')->on('r.CONSTRAINT_NAME', '=', 'k.CONSTRAINT_NAME');
            })
            ->where('k.TABLE_SCHEMA', $db)->whereNotNull('k.REFERENCED_TABLE_NAME')
            ->orderBy('k.TABLE_NAME')->orderBy('k.COLUMN_NAME')
            ->get(['k.TABLE_NAME', 'k.COLUMN_NAME', 'k.REFERENCED_TABLE_NAME', 'k.REFERENCED_COLUMN_NAME', 'r.DELETE_RULE']);

        $index = [];   // table => index name => [unique, columns]
        foreach ($stats as $s) {
            $index[$s->TABLE_NAME][$s->INDEX_NAME] ??= ['unique' => ! $s->NON_UNIQUE, 'cols' => []];
            $index[$s->TABLE_NAME][$s->INDEX_NAME]['cols'][] = $s->COLUMN_NAME;
        }
        $fkOf = [];
        foreach ($fks as $f) {
            $fkOf[$f->TABLE_NAME][$f->COLUMN_NAME] = $f;
        }

        foreach ($columns as $c) {
            $t = $c->TABLE_NAME;
            $key = '';
            foreach ($index[$t] ?? [] as $name => $i) {
                if (! in_array($c->COLUMN_NAME, $i['cols'], true)) {
                    continue;
                }
                $rank = $name === 'PRIMARY' ? 'PK' : ($i['unique'] ? 'UQ' : 'IX');
                if ($key === '' || array_search($rank, ['PK', 'UQ', 'IX'], true) < array_search($key, ['PK', 'UQ', 'IX'], true)) {
                    $key = $rank;
                }
            }
            if ($key !== 'PK' && isset($fkOf[$t][$c->COLUMN_NAME])) {
                $key = 'FK';
            }
            $default = $c->COLUMN_DEFAULT;
            if (is_string($default) && preg_match("/^'(.*)'$/s", $default, $m)) {
                $default = $m[1];   // MariaDB quotes string defaults; MySQL does not
            }
            $tables[$t]['cols'][] = [
                'n' => $c->COLUMN_NAME,
                'type' => strtolower($c->COLUMN_TYPE),
                'null' => $c->IS_NULLABLE === 'YES',
                'default' => $default === null || strtoupper((string) $default) === 'NULL' ? null : (string) $default,
                'key' => $key,
                'auto' => str_contains(strtolower((string) $c->EXTRA), 'auto_increment'),
            ];
        }

        foreach ($tables as $t => &$table) {
            $list = [];
            $indexes = $index[$t] ?? [];
            uksort($indexes, fn ($a, $b) => [$a !== 'PRIMARY', $a] <=> [$b !== 'PRIMARY', $b]);   // the primary key first
            foreach ($indexes as $name => $i) {
                $list[] = ($name === 'PRIMARY' ? 'PRIMARY KEY' : ($i['unique'] ? 'UNIQUE' : 'INDEX')).' ('.implode(', ', $i['cols']).')';
            }
            foreach ($fkOf[$t] ?? [] as $col => $f) {
                $list[] = "FOREIGN KEY ($col) → {$f->REFERENCED_TABLE_NAME}.{$f->REFERENCED_COLUMN_NAME} ON DELETE {$f->DELETE_RULE}";
            }
            $table['indexes'] = $list;
        }
        unset($table);

        return $tables;
    }

    /** @return array the file's contents, or an empty schema */
    public static function read(?string $path = null): array
    {
        $path ??= base_path(self::FILE);
        if (! is_file($path)) {
            return ['tables' => [], 'relations' => []];
        }

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * The file's words over the live structure: tables in the file's order (new ones at the end, with empty words),
     * columns in the database's order; a table gone from the database is dropped.
     */
    public static function merge(array $file, array $live): array
    {
        $out = [];
        $seen = [];
        foreach ($file['tables'] ?? [] as $t) {
            $seen[$t['name']] = true;
            if (! isset($live[$t['name']])) {
                continue;
            }
            $out[] = self::mergeTable($t, $live[$t['name']]);
        }
        foreach ($live as $name => $structure) {
            if (! isset($seen[$name])) {
                $out[] = self::mergeTable(['name' => $name, 'group' => '', 'desc' => ['en' => '', 'el' => '']], $structure);
            }
        }

        return ['tables' => $out, 'relations' => $file['relations'] ?? []];
    }

    private static function mergeTable(array $t, array $structure): array
    {
        $words = [];
        foreach ($t['cols'] ?? [] as $c) {
            $words[$c['n']] = $c['d'] ?? ['en' => '', 'el' => ''];
        }
        $cols = array_map(fn ($c) => $c + ['d' => $words[$c['n']] ?? ['en' => '', 'el' => '']], $structure['cols']);
        return ['name' => $t['name'], 'group' => $t['group'] ?? '', 'desc' => $t['desc'] ?? ['en' => '', 'el' => '']] + ['indexes' => $structure['indexes'], 'cols' => $cols];
    }

    /** @return list<string> what the file says that the database does not (empty: the file is current) */
    public static function differences(array $file, array $live): array
    {
        $want = self::merge($file, $live);
        $have = $file['tables'] ?? [];
        $byName = fn (array $tables) => array_column($tables, null, 'name');
        $w = $byName($want['tables']);
        $h = $byName($have);
        $out = [];
        foreach (array_diff_key($w, $h) as $name => $_) {
            $out[] = "table $name is in the database but not in the file";
        }
        foreach (array_diff_key($h, $w) as $name => $_) {
            $out[] = "table $name is in the file but not in the database";
        }
        foreach (array_intersect_key($w, $h) as $name => $t) {
            if (($t['indexes'] ?? null) !== ($h[$name]['indexes'] ?? null)) {
                $out[] = "$name: keys and indexes changed";
            }
            $hc = array_column($h[$name]['cols'] ?? [], null, 'n');
            $wc = array_column($t['cols'], null, 'n');
            if (array_keys($hc) !== array_keys($wc)) {
                $out[] = "$name: columns are now ".implode(', ', array_keys($wc));
            }
            foreach (array_intersect_key($wc, $hc) as $col => $c) {
                foreach (['type', 'null', 'default', 'key', 'auto'] as $f) {
                    if (($c[$f] ?? null) !== ($hc[$col][$f] ?? null)) {
                        $out[] = "$name.$col: $f is now ".json_encode($c[$f] ?? null, JSON_UNESCAPED_UNICODE);
                    }
                }
            }
        }

        return $out;
    }

    /** @return list<string> missing words and broken links (empty: every table and column is described) */
    public static function gaps(array $file): array
    {
        $out = [];
        $cols = [];
        foreach ($file['tables'] ?? [] as $t) {
            if (! in_array($t['group'] ?? '', self::GROUPS, true)) {
                $out[] = "{$t['name']}: no area (group), one of ".implode(', ', self::GROUPS);
            }
            foreach (['en', 'el'] as $l) {
                if (trim($t['desc'][$l] ?? '') === '') {
                    $out[] = "{$t['name']}: no description ($l)";
                }
            }
            foreach ($t['cols'] ?? [] as $c) {
                $cols["{$t['name']}.{$c['n']}"] = true;
                foreach (['en', 'el'] as $l) {
                    if (trim($c['d'][$l] ?? '') === '') {
                        $out[] = "{$t['name']}.{$c['n']}: no description ($l)";
                    }
                }
            }
        }
        foreach ($file['relations'] ?? [] as $r) {
            foreach (['from', 'to'] as $end) {
                if (! isset($cols[$r[$end] ?? ''])) {
                    $out[] = 'link '.($r['from'] ?? '?').' → '.($r['to'] ?? '?').": no column {$r[$end]}";
                }
            }
            if (! in_array($r['kind'] ?? '', self::KINDS, true)) {
                $out[] = "link {$r['from']} → {$r['to']}: kind must be one of ".implode(', ', self::KINDS);
            }
            foreach (['en', 'el'] as $l) {
                if (trim($r['note'][$l] ?? '') === '') {
                    $out[] = "link {$r['from']} → {$r['to']}: no note ($l)";
                }
            }
        }

        return $out;
    }

    /** The file as written: one table or link per block, one column per line, so a change reads well in a diff */
    public static function encode(array $schema): string
    {
        $j = fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $tables = [];
        foreach ($schema['tables'] as $t) {
            $head = $t;
            unset($head['cols']);
            $lines = [];
            foreach ($head as $k => $v) {
                $lines[] = '   '.$j($k).': '.$j($v);
            }
            $lines[] = '   "cols": ['."\n".implode(",\n", array_map(fn ($c) => '    '.$j($c), $t['cols'] ?? []))."\n   ]";
            $tables[] = "  {\n".implode(",\n", $lines)."\n  }";
        }
        $relations = array_map(fn ($r) => '  '.$j($r), $schema['relations'] ?? []);

        return "{\n \"tables\": [\n".implode(",\n", $tables)."\n ],\n \"relations\": [\n".implode(",\n", $relations)."\n ]\n}\n";
    }
}
