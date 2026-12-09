<?php

namespace Tests\Feature;

use App\Models\Config;
use App\Models\FolderAssignment;
use App\Models\Keepvalue;
use App\Models\Protocol;
use App\Services\Folders\FolderCatalog;
use App\Support\FolderRules;

/**
 * Z31 (D08, owner: «the dot after Φ is optional and never counts; protocols keep their code as written»): search and
 * folder merges already followed it; the folder's rules, its retention, its protocol count, the delete guard and
 * «apply the rules to existing protocols» compared the code exactly, so an old protocol written «Φ12» was not in Φ.12.
 */
class FolderSpellingTest extends FeatureTestCase
{
    public function test_a_code_written_without_the_dot_finds_the_lists_folder_unless_ambiguous(): void
    {
        $f = Keepvalue::create(['fakelos' => 'Φ.812', 'keep' => 5]);

        $this->assertSame($f->id, Keepvalue::forCode('Φ.812')?->id);
        $this->assertSame($f->id, Keepvalue::forCode('Φ812')?->id);
        $this->assertSame($f->id, Keepvalue::forCode(' φ 812 ')?->id);
        $this->assertNull(Keepvalue::forCode('Φ81.2'), 'a dot inside the number counts');
        $this->assertNull(Keepvalue::forCode(''));
        $this->assertSame('5', Keepvalue::retentionOf('Φ812'));

        // both spellings in the list: each is its own folder, exactly
        $g = Keepvalue::create(['fakelos' => 'Φ812']);
        $this->assertSame($g->id, Keepvalue::forCode('Φ812')?->id);
        $this->assertSame($f->id, Keepvalue::forCode('Φ.812')?->id);
        $this->assertNull(Keepvalue::forCode('Φ 812'), 'two folders match: none is guessed');
    }

    public function test_the_folders_rules_apply_to_a_protocol_written_without_the_dot(): void
    {
        $handler = $this->assigner();
        $f = Keepvalue::create(['fakelos' => 'Φ.813']);
        FolderAssignment::create(['keepvalue_id' => $f->id, 'user_id' => $handler->id, 'type' => 'd']);

        $this->assertSame([['user_id' => $handler->id, 'type' => 'd']], FolderRules::for('Φ813'));
    }

    public function test_count_delete_guard_and_existing_protocols_include_the_other_spelling(): void
    {
        $handler = $this->assigner();
        $f = Keepvalue::create(['fakelos' => 'Φ.814']);
        FolderAssignment::create(['keepvalue_id' => $f->id, 'user_id' => $handler->id, 'type' => 'd']);
        $old = Protocol::factory()->create(['fakelos' => 'Φ814']);   // an old protocol, as it was written
        Protocol::factory()->create(['fakelos' => 'Φ.814']);
        Protocol::factory()->create(['fakelos' => 'Φ81.4']);   // another folder

        $catalog = app(FolderCatalog::class);
        $this->assertSame(2, $catalog->protocolCount('Φ.814'));
        $this->assertSame(2, $catalog->protocolCounts()[mb_strtolower('Φ.814')] ?? 0);
        $this->assertArrayNotHasKey(mb_strtolower('Φ814'), $catalog->protocolCounts());
        $this->assertNotNull($catalog->cannotDelete($f), 'a folder used only by its other spelling is not deleted');
        $this->assertEqualsCanonicalizing(['Φ814', 'Φ.814'], $catalog->spellings('Φ.814'));

        $catalog->applyRulesToExisting($f, 'all');
        $this->assertSame(["d{$handler->id}"], $old->fresh()->assignments->map(fn ($a) => $a->type.$a->user_id)->all());
        $this->assertSame('Φ814', $old->fresh()->fakelos, 'the protocol keeps its code as written');
    }

    public function test_with_both_spellings_listed_each_keeps_its_own_protocols(): void
    {
        Keepvalue::create(['fakelos' => 'Φ.815']);
        Keepvalue::create(['fakelos' => 'Φ815']);
        Protocol::factory()->create(['fakelos' => 'Φ815']);
        Protocol::factory()->count(2)->create(['fakelos' => 'Φ.815']);

        $catalog = app(FolderCatalog::class);
        $this->assertSame(2, $catalog->protocolCount('Φ.815'));
        $this->assertSame(1, $catalog->protocolCount('Φ815'));
        $counts = $catalog->protocolCounts();
        $this->assertSame(2, $counts[mb_strtolower('Φ.815')]);
        $this->assertSame(1, $counts[mb_strtolower('Φ815')]);
    }

    public function test_saving_an_old_protocol_keeps_its_folders_retention_on_new_files(): void
    {
        Config::setConfigValueOf('allowUserChangeKeepSelect', 0);
        $this->assertSame('', Keepvalue::retentionOf('Φ816'), 'no folder: nothing');
        Keepvalue::create(['fakelos' => 'Φ.816', 'keep_alt' => 'Μόνιμα']);
        $this->assertSame('Μόνιμα', Keepvalue::retentionOf('Φ816'));
    }
}
