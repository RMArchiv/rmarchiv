<?php

declare(strict_types=1);

namespace Tests;

use App\Services\ResourceFavoriteSchema;
use App\Services\PrivacyDatabaseInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ResourceFavoriteSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_inconsistent_migration_refuses_export_erasure_and_inventory_without_data_loss(): void
    {
        $actor=ArchiveFixtures::account('resource-schema-a');
        $other=ArchiveFixtures::account('resource-schema-b');
        $resource=DB::table('resources')->insertGetId([
            'type'=>'gfx','cat'=>'tiles','user_id'=>$other->id,'title'=>'Synthetic schema favorite',
            'desc_md'=>'','desc_html'=>'','content_type'=>'url','content_path'=>'https://example.invalid/fixture',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        foreach ([$actor,$other] as $user) {
            DB::table(ResourceFavoriteSchema::TABLE)->insert([
                'user_id'=>$user->id,'resource_id'=>$resource,'created_at'=>'2020-03-04 05:06:07',
            ]);
        }
        $this->assertTrue(ResourceFavoriteSchema::available(DB::connection()));
        $this->actingAs($actor)->get('/library/privacy/all')->assertOk()
            ->assertSee('data-resource-favorites-privacy',false);
        $before=DB::table(ResourceFavoriteSchema::TABLE)->orderBy('id')->get()->toJson();
        $migration=DB::table('migrations')->where('migration',ResourceFavoriteSchema::MIGRATION)->first();
        $this->assertNotNull($migration);
        $names=DB::table('information_schema.TABLES')->where('TABLE_SCHEMA',DB::connection()->getDatabaseName())
            ->pluck('TABLE_NAME')->all();
        sort($names,SORT_STRING);
        $pin=hash('sha256',implode("\n",$names)."\n");
        DB::table('migrations')->where('id',$migration->id)->delete();
        try {
            $this->getJson('/library/privacy/all/export')->assertConflict()->assertHeader('Cache-Control','no-store, private');
            $this->postJson('/library/privacy/all/erase',['generation'=>0,'confirm'=>'1'])->assertConflict();
            $this->assertDatabaseMissing('playtime_generations',['user_id'=>$actor->id]);
            $this->assertSame($before,DB::table(ResourceFavoriteSchema::TABLE)->orderBy('id')->get()->toJson());
            $this->assertSame(1,DB::connection()->transactionLevel());
            try {
                app(PrivacyDatabaseInventory::class)->capture(DB::connection(),$pin);
                $this->fail('Inconsistent inventory accepted.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('migration and table disagree',$error->getMessage());
            }
        } finally {
            DB::table('migrations')->insert((array)$migration);
        }
        $this->assertTrue(ResourceFavoriteSchema::available(DB::connection()));
        DB::table('migrations')->insert(['migration'=>ResourceFavoriteSchema::MIGRATION,'batch'=>$migration->batch]);
        try {
            $this->getJson('/library/privacy/all/export')->assertConflict();
            $this->assertSame($before,DB::table(ResourceFavoriteSchema::TABLE)->orderBy('id')->get()->toJson());
        } finally {
            DB::table('migrations')->where('migration',ResourceFavoriteSchema::MIGRATION)->where('id','!=',$migration->id)->delete();
        }
        $this->get('/library/privacy/all/export')->assertOk();
    }
}
