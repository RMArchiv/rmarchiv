<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Console\Commands;

use App\Services\PlayerIndexBuilder;
use App\Services\PlayerIndexRejected;
use App\Services\PlayerIndexReconcile;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Console\Command;

class PlayerCreateInfo extends Command
{
    protected $signature = 'player:createinfo {file? : Explicit gamefile ID} {--apply : Publish a new validated index} {--review : Report aggregate legacy index differences without writing} {--reconcile : Preview narrowly scoped EasyRPG index reconciliation} {--retain-native : Preserve verified legacy root EXE/DLL rows during reconciliation} {--retain-collision-choice : Keep only an exact existing choice for each colliding key} {--retain-collision-set : Preserve complete exact historical collision groups unchanged} {--retain-graphic-sources : Preserve exact existing legacy graphic source entries} {--confirm-reconcile= : Apply exactly the previewed reconciliation token}';
    protected $description = 'Inspect a single ZIP player index; preview by default';

    public function handle(PlayerIndexBuilder $builder, PlayerIndexReconcile $reconcile): int
    {
        $file = (string) $this->argument('file');
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/',$file) || (int) $file > 2147483647) {
            $this->error('Specify one valid gamefile ID.');
            return self::FAILURE;
        }
        try {
            $repair = (bool) $this->option('reconcile');
            $confirmation = $this->option('confirm-reconcile');
            $retainNative = (bool) $this->option('retain-native');
            $retainCollisionChoice = (bool) $this->option('retain-collision-choice');
            $retainCollisionSet = (bool) $this->option('retain-collision-set');
            $retainGraphicSources = (bool) $this->option('retain-graphic-sources');
            if (($repair && ($this->option('apply') || $this->option('review')))
                || (!$repair && ($confirmation !== null || $retainNative || $retainCollisionChoice || $retainCollisionSet || $retainGraphicSources))
                || ($retainCollisionChoice && $retainCollisionSet)) {
                throw new PlayerIndexRejected('Reconciliation requires its own preview or confirmed mode.');
            }
            $result = $repair
                ? $reconcile->reconcile((int) $file, $confirmation, $retainNative, $retainCollisionChoice, $retainCollisionSet, $retainGraphicSources)
                : $builder->build((int) $file, (bool) $this->option('apply'), (bool) $this->option('review'));
        } catch (PlayerIndexRejected $e) {
            // Only fixed, application-authored validation messages.
            $this->error($e->getMessage());
            return self::FAILURE;
        } catch (ModelNotFoundException) {
            $this->error('No eligible active ZIP archive for this gamefile ID.');
            return self::FAILURE;
        } catch (HttpExceptionInterface) {
            $this->error('Archive or member path rejected.');
            return self::FAILURE;
        } catch (\Throwable) {
            // Unexpected archive-controlled exceptions may contain paths.
            $this->error('Player index failed; verify index state before retrying.');
            return self::FAILURE;
        }
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        return in_array($result['state'], ['existing-index-review', 'reconcile-blocked'], true) ? self::FAILURE : self::SUCCESS;
    }
}
