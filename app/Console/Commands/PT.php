<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Console\Commands;

use App\Services\PlayerHashBuilder;
use App\Services\PlayerIndexRejected;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PT extends Command
{
    protected $signature = 'player:test {file? : Explicit gamefile ID} {--apply : Publish verified hash relations} {--reconcile : Preview additions to an exact historical subset} {--confirm-reconcile= : Apply exactly the previewed hash reconciliation token}';
    protected $description = 'Inspect one EasyRPG archive and derive verified content hashes; preview by default';

    public function handle(PlayerHashBuilder $builder): int
    {
        $file = (string) $this->argument('file');
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/',$file) || (int) $file > 2147483647) {
            $this->error('Specify one valid gamefile ID.');
            return self::FAILURE;
        }
        try {
            $reconcile = (bool) $this->option('reconcile');
            $confirmation = $this->option('confirm-reconcile');
            if (($reconcile && $this->option('apply')) || (!$reconcile && $confirmation !== null)) {
                throw new PlayerIndexRejected('Reconciliation requires its own preview or confirmed mode.');
            }
            $result = $builder->build((int) $file, (bool) $this->option('apply'), $reconcile, $confirmation);
        } catch (PlayerIndexRejected $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        } catch (ModelNotFoundException | HttpExceptionInterface) {
            $this->error('No eligible archive or archive member rejected.');
            return self::FAILURE;
        } catch (\Throwable) {
            $this->error('Hash indexing failed; verify relation state before retrying. Complete unreferenced derivatives may remain.');
            return self::FAILURE;
        }
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));
        return $result['state'] === 'reconcile-blocked' ? self::FAILURE : self::SUCCESS;
    }
}
