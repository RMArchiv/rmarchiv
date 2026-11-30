<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

final class ArchiveFixtureTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixtures_cover_roles_ownership_visibility_reports_and_saves(): void
    {
        $owner = ArchiveFixtures::account('fixture-owner');
        $other = ArchiveFixtures::account('fixture-other');
        $moderator = ArchiveFixtures::account('fixture-moderator', 'moderator');
        $admin = ArchiveFixtures::account('fixture-admin', 'admin');
        $banned = ArchiveFixtures::account('fixture-banned', 'member', true);
        $public = ArchiveFixtures::game($owner);
        $restricted = ArchiveFixtures::game($owner, true, true);
        $report = ArchiveFixtures::report($other, $public['game']);
        $save = ArchiveFixtures::savegame($owner, $public['file']);

        $this->assertNotSame($owner->id, $other->id);
        $this->assertTrue($moderator->hasRole('moderator'));
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertNotNull($banned->banned_at);
        $this->assertDatabaseHas('games', ['id' => $public['game'], 'nsfw' => 0]);
        $this->assertDatabaseHas('games', ['id' => $restricted['game'], 'nsfw' => 1]);
        $this->assertDatabaseHas('games_files', ['id' => $restricted['file'], 'forbidden' => 1]);
        $this->assertDatabaseHas('user_reports', ['id' => $report, 'user_id' => $other->id]);
        $this->assertDatabaseHas('games_savegames', ['id' => $save, 'user_id' => $owner->id]);
        $this->assertSame(2, DB::table('games')->count());
    }
}
