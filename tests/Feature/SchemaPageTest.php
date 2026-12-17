<?php

namespace Tests\Feature;

use App\Support\SchemaPage;
use Tests\TestCase;

/**
 * The database schema page (pages/schema.html, pages/schema.el.html) stays true to the migrations: a migration that adds,
 * drops or changes a table, column, key or index fails this test until `./dev.sh artisan schema:page` has brought
 * pages/schema.json up to date and every new table and column is described in English and Greek.
 *
 * Starts from a fresh, seeded database (other tests reshape tables into legacy forms and back), and leaves it so.
 */
class SchemaPageTest extends TestCase
{
    private static bool $fresh = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! self::$fresh) {
            $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
            self::$fresh = true;
        }
    }

    public function test_the_page_data_matches_the_migrated_database(): void
    {
        $diff = SchemaPage::differences(SchemaPage::read(), SchemaPage::live());

        $this->assertSame([], $diff, SchemaPage::FILE.' does not match the migrations. Run `./dev.sh artisan schema:page`, '
            .'describe what is new (en and el), then commit the file.');
    }

    public function test_every_table_and_column_is_described_and_every_link_is_real(): void
    {
        $this->assertSame([], SchemaPage::gaps(SchemaPage::read()));
    }

    public function test_the_command_writes_what_it_checks(): void
    {
        $file = SchemaPage::read();
        $merged = SchemaPage::merge($file, SchemaPage::live());

        $this->assertSame([], SchemaPage::differences($merged, SchemaPage::live()));
        $this->assertSame($merged, json_decode(SchemaPage::encode($merged), true), 'encode() loses nothing');
        $this->assertSame(SchemaPage::encode($merged), (string) file_get_contents(base_path(SchemaPage::FILE)),
            'the committed file is exactly what `artisan schema:page` writes');
    }

    public function test_a_new_column_is_reported_and_then_needs_a_description(): void
    {
        $file = SchemaPage::read();
        $live = SchemaPage::live();
        $live['configs']['cols'][] = ['n' => 'note', 'type' => 'text', 'null' => true, 'default' => null, 'key' => '', 'auto' => false];
        $live['brand_new'] = ['cols' => [['n' => 'id', 'type' => 'bigint unsigned', 'null' => false, 'default' => null, 'key' => 'PK', 'auto' => true]], 'indexes' => ['PRIMARY KEY (id)']];

        $diff = SchemaPage::differences($file, $live);
        $this->assertContains('table brand_new is in the database but not in the file', $diff);
        $this->assertContains('configs: columns are now id, key, value, created_at, updated_at, note', $diff);

        $merged = SchemaPage::merge($file, $live);
        $this->assertSame([], SchemaPage::differences($merged, $live));
        $gaps = SchemaPage::gaps($merged);
        $this->assertContains('configs.note: no description (en)', $gaps);
        $this->assertContains('configs.note: no description (el)', $gaps);
        $this->assertContains('brand_new: no area (group), one of '.implode(', ', SchemaPage::GROUPS), $gaps);
        $this->assertSame('Η τιμή της ρύθμισης (κείμενο).', collect(collect($merged['tables'])->firstWhere('name', 'configs')['cols'])->firstWhere('n', 'value')['d']['el'], 'words are kept');
    }

    public function test_check_command_passes(): void
    {
        $this->artisan('schema:page', ['--check' => true])->expectsOutputToContain('is current')->assertSuccessful();
    }
}
