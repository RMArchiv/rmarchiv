<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class SiteNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function nav(string $path = '/games'): \DOMXPath
    {
        $response = $this->get($path)->assertOk();
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NONET);
        return new \DOMXPath($doc);
    }

    private function link(\DOMXPath $dom, string $path, bool $visible = true): void
    {
        $count = $dom->query('//header[contains(concat(" ", normalize-space(@class), " "), " rm-site-header ")]//a[@href="'.url($path).'"]')->length;
        $this->assertSame($visible, $count > 0, $path);
    }

    private function grant(string $role, array $permissions): void
    {
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        foreach ($permissions as $permission) {
            $id = DB::table('user_permissions')->where('name', $permission)->value('id')
                ?: DB::table('user_permissions')->insertGetId(['name' => $permission]);
            DB::table('user_permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $id]);
        }
    }

    public function test_guest_navigation_has_one_search_and_all_public_destinations(): void
    {
        $dom = $this->nav();
        foreach (['/', '/games', '/news', '/resources', '/developer', '/makers', '/awards', '/users', '/board', '/faq', '/tags', '/stats', '/cdc', '/search', '/login', '/register'] as $path) {
            $this->link($dom, $path);
        }
        foreach (['/messages', '/user_settings', '/games/create', '/users/perm/role', '/reported/comments', '/submit'] as $path) {
            $this->link($dom, $path, false);
        }
        $this->assertSame(1, $dom->query('//header//input[@id="rm-global-term"]')->length);
        $this->assertSame(1, $dom->query('//header//form[@action="'.url('/search').'"][@method="POST"]//input[@name="_token"]')->length);
        $this->assertSame(1, $dom->query('//header//a[@href="'.url('/games').'"][@aria-current="page"]')->length);
        $this->assertSame(1, $dom->query('//main[@id="rm-main-content"]')->length);
        $this->assertSame(1, $dom->query('//footer//a[@href="'.url('/users/online').'"]')->length);
        $register = $this->nav('/register');
        $this->assertSame(1, $register->query('//div[contains(@class,"rm-captcha")]/img[@alt]')->length);
        $this->assertNotSame('', $register->query('//div[contains(@class,"rm-captcha")]/img')->item(0)->getAttribute('alt'));
        $ids = [];
        foreach ($dom->query('//header[contains(@class,"rm-site-header")]//*[@id]') as $element) {
            $ids[] = $element->getAttribute('id');
        }
        $this->assertSame($ids, array_values(array_unique($ids)));
        foreach (['en', 'es'] as $locale) {
            $this->assertSame(array_keys(require lang_path('de/navigation.php')), array_keys(require lang_path($locale.'/navigation.php')));
        }
    }

    public function test_message_shortcut_counts_unread_individual_messages_for_current_account_only(): void
    {
        $reader = ArchiveFixtures::account('navigation-pn-reader');
        $sender = ArchiveFixtures::account('navigation-pn-sender');
        $outsider = ArchiveFixtures::account('navigation-pn-outsider');
        $thread = \Cmgmyr\Messenger\Models\Thread::create(['subject' => 'Navigation PN fixture']);
        $thread->addParticipant([$reader->id, $sender->id]);
        foreach (['First', 'Second'] as $body) {
            \Cmgmyr\Messenger\Models\Message::create(['thread_id' => $thread->id, 'user_id' => $sender->id, 'body' => $body]);
        }
        \Cmgmyr\Messenger\Models\Message::create(['thread_id' => $thread->id, 'user_id' => $reader->id, 'body' => 'Own']);
        $deleted = \Cmgmyr\Messenger\Models\Message::create(['thread_id' => $thread->id, 'user_id' => $sender->id, 'body' => 'Deleted']);
        $deleted->delete();
        $this->actingAs($reader);
        $dom = $this->nav();
        $shortcut = $dom->query('//a[contains(@class,"rm-message-shortcut")]')->item(0);
        $this->assertSame(url('/messages'), $shortcut->getAttribute('href'));
        $this->assertSame('2 unread messages', $shortcut->getAttribute('aria-label'));
        $this->assertSame('2', trim($shortcut->textContent));
        $this->assertSame(1, $dom->query('.//i[contains(@class,"fa-envelope")][@aria-hidden="true"]', $shortcut)->length);
        $this->actingAs($outsider);
        $dom = $this->nav();
        $this->assertSame(0, $dom->query('//a[contains(@class,"rm-message-shortcut")]//span[contains(@class,"rm-message-count")]')->length);
        $thread->markAsRead($reader->id);
        $this->actingAs($reader);
        $dom = $this->nav();
        $this->assertSame(0, $dom->query('//a[contains(@class,"rm-message-shortcut")]//span[contains(@class,"rm-message-count")]')->length);
    }

    public function test_contribution_hub_respects_policies_and_links_to_archive_gaps(): void
    {
        $this->get('/submit')->assertRedirect(route('login'));
        $member = ArchiveFixtures::account('contribute-member');
        $editor = ArchiveFixtures::account('contribute-editor', 'contribute-editor');
        $this->grant('contribute-editor', ['create-games']);
        $this->actingAs($member)->get('/submit')->assertOk()
            ->assertSee('rm-contribute-action', false)->assertSee('id="rm-contribute-gaps"', false)
            ->assertSee(url('submit/logo'))->assertSee(url('news/create'))->assertSee(url('missing/notags'))
            ->assertDontSee(url('games/create'))->assertDontSee(url('resources/create'))
            ->assertDontSee('id="rm-contribute-admin"', false);
        $this->actingAs($editor)->get('/submit')->assertOk()
            ->assertSee(url('games/create'))->assertSee(url('resources/create'))
            ->assertSee(url('awards/create'))->assertDontSee(url('users/perm/role'));
    }

    public function test_member_editor_and_moderator_see_only_eligible_actions(): void
    {
        $member = ArchiveFixtures::account('navigation-member');
        $editor = ArchiveFixtures::account('navigation-editor', 'navigation-editor');
        $moderator = ArchiveFixtures::account('navigation-moderator', 'moderator');
        $admin = ArchiveFixtures::account('navigation-admin', 'admin');
        $this->grant('navigation-editor', ['create-games']);
        $this->grant('admin', ['admin-user', 'admin-board', 'admin-cdc', 'create-faq', 'create-games', 'admin-games']);
        $this->actingAs($member);
        $dom = $this->nav();
        foreach (['/messages', '/messages/create', '/lists/'.$member->id, '/savegames/manager', '/reports', '/user_settings', '/news/create', '/submit', '/submit/logo', '/logo/vote', '/missing/gamescreens', '/missing/gamefiles', '/missing/gamedesc', '/missing/notags'] as $path) {
            $this->link($dom, $path);
        }
        foreach (['/games/create', '/resources/create', '/users/perm/role', '/board/create', '/cdc/create', '/faq/create', '/awards/create', '/reported/comments', '/logo/admin'] as $path) {
            $this->link($dom, $path, false);
        }
        $this->assertSame(1, $dom->query('//header//form[@action="'.route('logout').'"][@method="POST"]//input[@name="_token"]')->length);
        $this->actingAs($editor);
        $dom = $this->nav();
        foreach (['/games/create','/resources/create','/awards/create'] as $path) $this->link($dom, $path);
        $this->link($dom, '/users/perm/role', false);
        $this->actingAs($moderator);
        $dom = $this->nav();
        $this->link($dom, '/reported/comments');
        $this->link($dom, '/users/perm/role', false);
        $this->actingAs($admin);
        $dom = $this->nav();
        foreach (['/users/perm/role','/board/create','/cdc/create','/faq/create','/awards/create','/reported/comments','/logo/admin'] as $path) $this->link($dom, $path);
    }
}
