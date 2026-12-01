<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Console\Commands;

use App\Services\PlayerIndexBuilder;
use App\Services\PlayerIndexRejected;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Console\Command;

class PlayerCreateInfo extends Command
{
    protected $signature = 'player:createinfo {file? : Explicit gamefile ID} {--apply : Publish a new validated index} {--review : Report aggregate legacy index differences without writing}';
    protected $description = 'Inspect a single ZIP player index; preview by default';

    public function handle(PlayerIndexBuilder $builder): int
    {
        $file = (string) $this->argument('file');
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/',$file) || (int) $file > 2147483647) {
            $this->error('Specify one valid gamefile ID.');
            return self::FAILURE;
        }
        try {
            $result = $builder->build((int) $file, (bool) $this->option('apply'), (bool) $this->option('review'));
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
        return $result['state'] === 'existing-index-review' ? self::FAILURE : self::SUCCESS;
    }
}
