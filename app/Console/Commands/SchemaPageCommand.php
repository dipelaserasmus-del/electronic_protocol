<?php

namespace App\Console\Commands;

use App\Support\SchemaPage;
use Illuminate\Console\Command;

/** The schema page's data (pages/schema.json) from the migrated database: run it after a migration, then describe what is new */
class SchemaPageCommand extends Command
{
    protected $signature = 'schema:page
        {--check : only report whether the file matches the database and is fully described (exit 1 if not)}';

    protected $description = 'Schema page: brings pages/schema.json up to the migrated database, keeping its descriptions';

    public function handle(): int
    {
        $file = SchemaPage::read();
        $live = SchemaPage::live();

        if ($this->option('check')) {
            $problems = array_merge(SchemaPage::differences($file, $live), SchemaPage::gaps($file));
            foreach ($problems as $p) {
                $this->line("  $p");
            }
            $this->line($problems ? 'Not current: run `artisan schema:page`, then describe what is new in '.SchemaPage::FILE.' (en and el).' : SchemaPage::FILE.' is current.');

            return $problems ? self::FAILURE : self::SUCCESS;
        }

        $changes = SchemaPage::differences($file, $live);
        $merged = SchemaPage::merge($file, $live);
        file_put_contents(base_path(SchemaPage::FILE), SchemaPage::encode($merged));
        foreach ($changes as $c) {
            $this->line("  $c");
        }
        $gaps = SchemaPage::gaps($merged);
        foreach ($gaps as $g) {
            $this->line("  to write: $g");
        }
        $this->info(SchemaPage::FILE.': '.count($merged['tables']).' tables, '.count($changes).' change(s), '.count($gaps).' description(s) to write.');

        return self::SUCCESS;
    }
}
