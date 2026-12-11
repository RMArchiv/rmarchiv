<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Tag;
use App\Support\TagHierarchy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class GenreTaxonomyTest extends TestCase
{
    use RefreshDatabase;

    private const URL='/admin/genre-taxonomy';

    private function admin(): \App\Models\User
    {
        $actor=ArchiveFixtures::account('genre-taxonomy-admin','genre-taxonomy-editor');
        $permission=DB::table('user_permissions')->where('name','admin-games')->value('id')
            ?:DB::table('user_permissions')->insertGetId(['name'=>'admin-games']);
        DB::table('permission_user')->insert(['permission_id'=>$permission,'user_id'=>$actor->id,'user_type'=>\App\Models\User::class]);
        return $actor;
    }

    private function tag(string $title,?int $parent=null): int
    {
        return DB::table('tags')->insertGetId(['title'=>$title,'parent_id'=>$parent]);
    }

    private function revision(): int
    {
        return (int)DB::table('genre_taxonomy_state')->where('id',1)->value('revision');
    }

    private function payload(int $tag,?int $parent,?int $revision=null): array
    {
        return ['action'=>'reparent','tag_id'=>$tag,'parent_id'=>$parent,'revision'=>$revision??$this->revision(),'confirm'=>'1'];
    }

    public function test_admin_explicitly_creates_root_and_assigns_existing_tags_without_rewriting_relations(): void
    {
        $admin=$this->admin();
        $member=ArchiveFixtures::account('genre-taxonomy-member');
        $game=ArchiveFixtures::game($member)['game'];
        $a=$this->tag('Synthetic adventure');
        $b=$this->tag('Synthetic action');
        $unrelated=$this->tag('Synthetic unassigned');
        DB::table('tag_relations')->insert(['tag_id'=>$b,'content_type'=>'game','content_id'=>$game]);
        $this->assertSame(0,$this->revision());
        $this->assertEmpty(TagHierarchy::visibleGenres(null));
        $this->get(self::URL)->assertRedirect();
        $this->postJson(self::URL,['action'=>'root','revision'=>0,'confirm'=>'1'])->assertUnauthorized();
        $this->actingAs($member)->getJson(self::URL)->assertForbidden();
        $this->postJson(self::URL,['action'=>'root','revision'=>0,'confirm'=>'1'])->assertForbidden();
        $this->actingAs($admin)->get(self::URL)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')->assertHeader('X-Robots-Tag','noindex, nofollow')
            ->assertSee('data-genre-root-create',false);
        $this->postJson(self::URL,['action'=>'root','revision'=>0])->assertUnprocessable();
        $this->assertDatabaseCount('tags',3);
        $this->post(self::URL,['action'=>'root','revision'=>0,'confirm'=>'1'])->assertStatus(303);
        $root=(int)DB::table('tags')->where('title','Genre')->value('id');
        $this->assertGreaterThan(0,$root);
        $this->assertSame(1,$this->revision());
        $this->assertDatabaseHas('tags',['id'=>$a,'parent_id'=>null]);
        $this->assertDatabaseHas('tags',['id'=>$b,'parent_id'=>null]);
        $this->get(self::URL.'?q=Synthetic')->assertOk()->assertSee('data-genre-reparent',false)
            ->assertSee('Synthetic adventure');
        $this->post(self::URL,$this->payload($a,$root))->assertStatus(303);
        $this->postJson(self::URL,$this->payload($b,$a,1))->assertConflict();
        $this->post(self::URL,$this->payload($b,$a))->assertStatus(303);
        $this->assertSame($root,Tag::findOrFail($a)->parent->id);
        $this->assertSame([$b],Tag::findOrFail($a)->children()->pluck('id')->all());
        $this->assertSame([$a],TagHierarchy::visibleGenres(null)->pluck('id')->all());
        $this->assertDatabaseHas('tag_relations',['tag_id'=>$b,'content_type'=>'game','content_id'=>$game]);
        $this->assertDatabaseHas('tags',['id'=>$unrelated,'parent_id'=>null]);
        $this->post(self::URL,$this->payload($b,null))->assertStatus(303);
        $this->assertEmpty(TagHierarchy::visibleGenres(null));
        $this->assertDatabaseHas('tag_relations',['tag_id'=>$b,'content_type'=>'game','content_id'=>$game]);
    }

    public function test_cycles_depth_invalid_parent_unrelated_branches_and_stale_edits_are_rejected(): void
    {
        $admin=$this->admin();
        $root=$this->tag('Genre');
        $a=$this->tag('A',$root);
        $b=$this->tag('B',$a);
        $c=$this->tag('C',$b);
        $d=$this->tag('D',$c);
        $leaf=$this->tag('Leaf');
        $other=$this->tag('Other root');
        $otherChild=$this->tag('Other child',$other);
        $before=DB::table('tags')->orderBy('id')->pluck('parent_id','id')->all();
        $this->actingAs($admin);
        foreach ([
            $this->payload($a,$b),$this->payload($root,$a),$this->payload($a,$a),
            $this->payload($leaf,$d),$this->payload($a,null),$this->payload($leaf,$other),
            $this->payload($other,$root),$this->payload($otherChild,$root),$this->payload($leaf,999999),
        ] as $payload) {
            $this->postJson(self::URL,$payload)->assertUnprocessable();
        }
        $this->assertSame($before,DB::table('tags')->orderBy('id')->pluck('parent_id','id')->all());
        $this->assertSame(0,$this->revision());
        $missing=$this->payload($d,null);
        unset($missing['parent_id']);
        $this->postJson(self::URL,$missing)->assertUnprocessable();
        $this->post(self::URL,$this->payload($d,$root))->assertStatus(303);
        $this->postJson(self::URL,$this->payload($b,$d,0))->assertConflict();
        $this->post(self::URL,$this->payload($b,$d))->assertStatus(303);
        $this->assertDatabaseHas('tags',['id'=>$b,'parent_id'=>$d]);
        $this->assertDatabaseHas('tags',['id'=>$c,'parent_id'=>$b]);
        $this->assertDatabaseHas('tags',['id'=>$otherChild,'parent_id'=>$other]);
    }

    public function test_hidden_only_tags_are_neither_listed_nor_reparented(): void
    {
        $admin=$this->admin();
        $root=$this->tag('Genre');
        $hidden=$this->tag('Restricted synthetic taxonomy');
        $game=ArchiveFixtures::game($admin)['game'];
        DB::table('games')->where('id',$game)->update(['internal_qa'=>1]);
        DB::table('tag_relations')->insert(['tag_id'=>$hidden,'content_type'=>'game','content_id'=>$game]);
        $this->actingAs($admin)->get(self::URL)->assertOk()->assertDontSee('Restricted synthetic taxonomy');
        $this->postJson(self::URL,$this->payload($hidden,$root))->assertNotFound();
        $this->assertDatabaseHas('tags',['id'=>$hidden,'parent_id'=>null]);
        $this->assertSame(0,$this->revision());
    }

    public function test_pending_migration_ambiguous_root_and_csrf_fail_closed(): void
    {
        $admin=$this->admin();
        $this->actingAs($admin)->withSession(['_token'=>'genre-taxonomy-csrf']);
        $this->app->instance(VerifyCsrfToken::class,new class($this->app,$this->app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests(){return false;}
        });
        $this->postJson(self::URL,['action'=>'root','revision'=>0,'confirm'=>'1'])->assertStatus(419);
        $root=$this->tag('Genre');
        $this->tag('genre');
        $this->get(self::URL)->assertOk()->assertSee('data-genre-taxonomy-ambiguous',false);
        $this->postJson(self::URL,['_token'=>'genre-taxonomy-csrf','action'=>'root','revision'=>0,'confirm'=>'1'])->assertConflict();
        $this->assertSame(0,$this->revision());
        DB::table('migrations')->where('migration','2026_12_11_090000_prepare_genre_taxonomy_admin')->delete();
        $this->get(self::URL)->assertOk()->assertSee('data-genre-taxonomy-pending',false)->assertDontSee('data-genre-reparent',false);
        $this->postJson(self::URL,['_token'=>'genre-taxonomy-csrf','action'=>'root','revision'=>0,'confirm'=>'1'])->assertStatus(503);
        $this->assertDatabaseHas('tags',['id'=>$root,'parent_id'=>null]);
    }
}
