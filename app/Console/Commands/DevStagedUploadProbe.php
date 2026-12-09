<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\StagedUpload;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DevStagedUploadProbe extends Command
{
    protected $signature = 'qa:staged-upload-probe {game} {marker} {--discard : Remove the exact unpublished synthetic probe only}';
    protected $description = 'Verify or discard one explicitly marked DEV widget probe, never an archive original';

    public function handle(StagedUpload $staged): int
    {
        try {
            if ($this->option('env')!==null || app()->environment('testing','production')
                || InternalQaCommandEnvironment::refusal()!==null
                || config('app.url')!=='https://dev.rmarchiv.de' || config('app.debug')!==false
                || config('database.default')!=='mysql') {
                throw new \RuntimeException('DEV only.');
            }
            $owner = User::where('name','RMArchiv-QA')->sole();
            if ($owner->isBanned() || !$owner->hasRole('owner') || !$owner->hasPermission('create-games')) {
                throw new \RuntimeException('QA identity mismatch.');
            }
            $game = DB::table('games')->where('id',$this->argument('game'))
                ->where('title','RMArchiv-QA-TEST archive lifecycle 462')
                ->where('user_id',$owner->id)->where('internal_qa',1)->where('client_visible',0)
                ->whereNull('deleted_at')->sole();
            $stats = $staged->qaWidgetProbe((int)$owner->id,(int)$game->id,
                (string)$this->argument('marker'),(bool)$this->option('discard'));
            $this->line(json_encode(['synthetic_only'=>true,'game_versions'=>DB::table('games_files')
                ->where('game_id',$game->id)->count(),...$stats],JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('DEV staged upload probe refused or failed.');
            return self::FAILURE;
        }
    }
}
