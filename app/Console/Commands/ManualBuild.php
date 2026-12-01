<?php

namespace App\Console\Commands;

use App\Services\Manual\ManualBuilder;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * W02 (owner, 2026-12-01): `php artisan manual:build` makes the HTML manual (public/manual) from docs/manual.
 * The owner says when: the Markdown is being read first. After a run the first page's «Εγχειρίδιο χρήσης» links to it.
 * Guide: docs/MANUAL-HTML.md.
 */
class ManualBuild extends Command
{
    protected $signature = 'manual:build
        {--source= : the Markdown folder (default: docs/manual)}
        {--target= : the HTML folder (default: public/manual; emptied first, only if this command made it)}';

    protected $description = 'Build the HTML manual (public/manual) from the Markdown in docs/manual';

    public function handle(ManualBuilder $builder): int
    {
        $source = $this->option('source') ?: base_path('docs/manual');
        $target = $this->option('target') ?: public_path('manual');
        try {
            $done = $builder->build($source, $target);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Manual built: {$done['pages']} pages, {$done['files']} other files (pictures) → $target");

        return self::SUCCESS;
    }
}
