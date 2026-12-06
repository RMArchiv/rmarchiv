<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\InternalQaClassification;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class RehearseHistoricalQa extends Command
{
    protected $signature = 'qa:historical-fixtures {owner : Verified synthetic fixture owner ID} {--force : Apply only in isolated CI}';
    protected $description = 'Validate the exact historical QA games and developers, then rehearse their audited transfer in CI';

    public function handle(InternalQaClassification $classification): int
    {
        if ($this->option('env') !== null || InternalQaCommandEnvironment::refusal() !== null) {
            $this->error('Unsupported QA environment.');
            return self::FAILURE;
        }
        $apply = (bool)$this->option('force');
        if ($apply && (!app()->environment('testing') || getenv('RMARCHIV_TEST_ISOLATED') !== '1'
            || config('database.default') !== 'mysql'
            || DB::connection()->getDatabaseName() !== 'rmarchiv_test'
            || config('database.connections.mysql.username') !== 'rmarchiv_test'
            || !in_array(config('database.connections.mysql.host'), ['127.0.0.1','rmarchiv-test-db'], true))) {
            $this->error('Transfer writes are permitted only against the isolated test database.');
            return self::FAILURE;
        }
        $owner = (string)$this->argument('owner');
        if (!ctype_digit($owner) || (int)$owner < 1) return self::INVALID;
        try {
            $changes=DB::transaction(function () use ($owner,$apply,$classification) {
                $games=[3794=>'RMArchiv-QA-TEST-570 GAME',3795=>'RMArchiv-QA-TEST-581 VOTE ONLY'];
                $developers=[2579=>'RMArchiv-QA-TEST-570 TEAM',2580=>'RMArchiv-QA-TEST-573 TEAM'];
                $gameRows=DB::table('games')->whereIn('id',array_keys($games))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $devRows=DB::table('developer')->whereIn('id',array_keys($developers))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                foreach ([$games,$developers] as $i=>$expected) {
                    $rows=$i===0?$gameRows:$devRows;
                    foreach ($expected as $id=>$label) {
                        $row=$rows->get($id);
                        $actual=$i===0?($row->title??null):($row->name??null);
                        if (!$row || (int)$row->user_id !== (int)$owner || $row->deleted_at !== null
                            || !in_array($actual,[$label,$label.' (synthetic)'],true)) {
                            throw new RuntimeException('Historical fixture identity mismatch at ID '.$id);
                        }
                    }
                }
                foreach ($developers as $id=>$label) {
                    $relations=DB::table('games_developer')->where('developer_id',$id)->whereNull('deleted_at')->lockForUpdate()->pluck('game_id')->map(fn ($value)=>(int)$value)->unique()->values()->all();
                    if ($relations !== [3794]) throw new RuntimeException('Unexpected developer relations at ID '.$id);
                }
                $changes=['games'=>0,'developers'=>0];
                foreach ($gameRows as $id=>$row) {
                    if ($row->internal_qa) continue;
                    $changes['games']++;
                    if ($apply) $classification->change((int)$id,true,'Historical QA fixture rehearsal #617');
                }
                foreach ($devRows as $id=>$row) {
                    if ($row->internal_qa) continue;
                    $changes['developers']++;
                    if ($apply) {
                        if (DB::table('developer')->where('id',$id)->where('internal_qa',0)->update(['internal_qa'=>1]) !== 1) {
                            throw new RuntimeException('Developer classification changed concurrently.');
                        }
                        DB::table('internal_qa_developer_audit')->insert(['developer_id'=>$id,'old_value'=>0,'new_value'=>1,'reason'=>'Historical QA fixture rehearsal #617','created_at'=>now()]);
                    }
                }
                return $changes;
            },3);
            $this->line(json_encode(['mode'=>$apply?'isolated-apply':'dry-run','changes'=>$changes],JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
    }
}
