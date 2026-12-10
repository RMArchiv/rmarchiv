<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Synthetic fixtures matching the real migration chain.
 * Raw inserts intentionally avoid search indexing and domain-side effects.
 */
final class ArchiveFixtures
{
    public static function account(string $name, string $role = 'member', bool $banned = false): User
    {
        $now = now();
        $id = DB::table('users')->insertGetId([
            'name' => $name, 'email' => $name.'@example.invalid',
            'password' => Hash::make('fixture-password-not-for-deployment'),
            'is_admin' => (int) ($role === 'admin'), 'banned_at' => $banned ? $now : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $roleId = DB::table('user_roles')->where('name', $role)->value('id');
        if (!$roleId) {
            $roleId = DB::table('user_roles')->insertGetId([
                'name' => $role, 'display_name' => ucfirst($role), 'description' => 'Synthetic fixture',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        DB::table('user_role_user')->insert([
            'user_id' => $id, 'role_id' => $roleId, 'user_type' => User::class,
        ]);
        DB::table('user_settings')->insert([
            'user_id' => $id, 'is_admin' => (int) ($role === 'admin'),
            'is_moderator' => (int) ($role === 'moderator'),
            'is_banned' => (int) $banned, 'avatar_path' => '', 'language' => 'en',
            'download_template' => '', 'created_at' => $now, 'updated_at' => $now,
        ]);

        return User::findOrFail($id);
    }

    public static function forumThread(User $owner, int $count, string $stamp): array
    {
        $cat = DB::table('board_cats')->insertGetId([
            'order' => 1, 'title' => 'Synthetic read category', 'desc' => 'Fixture',
            'last_user_id' => $owner->id, 'last_created_at' => $stamp, 'created_at' => $stamp,
        ]);
        $thread = DB::table('board_threads')->insertGetId([
            'cat_id' => $cat, 'user_id' => $owner->id, 'title' => 'Synthetic read thread',
            'closed' => 0, 'pinned' => 0, 'last_user_id' => $owner->id,
            'last_created_at' => $stamp, 'created_at' => $stamp,
        ]);
        $posts = [];
        for ($i = 0; $i < $count; $i++) {
            $posts[] = DB::table('board_posts')->insertGetId([
                'cat_id' => $cat, 'thread_id' => $thread, 'user_id' => $owner->id,
                'content_md' => 'Synthetic post '.$i, 'content_html' => '<p>Synthetic post '.$i.'</p>',
                'created_at' => $stamp,
            ]);
        }
        return compact('cat', 'thread', 'posts');
    }

    /** Isolated synthetic machine identity, never shared with a real environment. */
    public static function backupToken(User $actor): string
    {
        config(['backup.profile_enabled'=>true]);
        DB::table('permission_user')->insertOrIgnore([
            'permission_id'=>app(\App\Services\BackupPermission::class)->id(),
            'user_id'=>$actor->id,'user_type'=>User::class,
        ]);
        return app(\App\Services\BackupTokens::class)->rotate((int)$actor->id);
    }

    public static function zipBytes(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rm-fixture-');
        try {
            $zip = new \ZipArchive();
            if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Cannot create ZIP fixture.');
            }
            $zip->addFromString('fixture.txt', $content);
            $zip->close();
            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }

    /** @return array{game:int,file:int} */
    public static function game(User $owner, bool $nsfw = false, bool $forbidden = false): array
    {
        $now = now();
        $maker = DB::table('makers')->insertGetId([
            'title' => 'Fixture Maker', 'short' => 'fixture', 'website_url' => '',
            'user_id' => $owner->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $language = DB::table('languages')->insertGetId(['name' => 'English', 'short' => 'en']);
        $license = DB::table('licenses')->insertGetId(['title' => 'Fixture', 'icon' => '']);
        // A release type is a shared lookup, not a per-game entity. Auto-increment
        // counters survive transaction rollbacks and can otherwise allocate 99,
        // which the home discovery query reserves for unknown releases.
        $type = 1;
        if (!DB::table('games_files_types')->where('id', $type)->exists()) {
            DB::table('games_files_types')->insert(['id'=>$type, 'title'=>'Fixture full version', 'short'=>'full']);
        }
        $game = DB::table('games')->insertGetId([
            'title' => $nsfw ? 'Synthetic Restricted Game' : 'Synthetic Public Game',
            'subtitle' => '', 'desc_md' => 'Synthetic description', 'desc_html' => '<p>Synthetic description</p>',
            'website_url' => '', 'user_id' => $owner->id, 'views' => 0,
            'release_date' => '2000-01-01', 'maker_id' => $maker, 'lang_id' => $language,
            'license_id' => $license, 'is_banned' => 0, 'is_banned_reason' => '',
            'is_banned_at' => '2000-01-01 00:00:00', 'invisible_on_start_page' => 0,
            'client_visible' => 1, 'nsfw' => (int) $nsfw, 'comments' => 0,
            'voteup' => 0, 'votedown' => 0, 'avg' => '0',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $file = DB::table('games_files')->insertGetId([
            'game_id' => $game, 'filesize' => 12, 'extension' => 'zip', 'release_type' => $type,
            'release_version' => '1.0', 'release_year' => 2000, 'release_month' => 1, 'release_day' => 1,
            'user_id' => $owner->id, 'filename' => 'fixtures/synthetic-'.$game.'.zip',
            'downloadcount' => 0, 'forbidden' => (int) $forbidden,
            'reason' => $forbidden ? 'Synthetic restriction' : null,
            'language_id' => $language, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return ['game' => $game, 'file' => $file];
    }

    public static function report(User $reporter, int $game): int
    {
        return DB::table('user_reports')->insertGetId([
            'user_id' => $reporter->id, 'content_id' => $game, 'content_type' => 'game',
            'reason' => 'Synthetic report', 'closed' => 0, 'closed_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function savegame(User $owner, int $file, int $slot = 1): int
    {
        return DB::table('games_savegames')->insertGetId([
            'user_id' => $owner->id, 'gamefile_id' => $file, 'slot_id' => $slot,
            'save_data' => 'synthetic-save-data', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
