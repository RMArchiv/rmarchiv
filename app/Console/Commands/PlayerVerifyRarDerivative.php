<?php

namespace App\Console\Commands;

use App\Services\PlayerIndexRejected;
use App\Services\RarDerivativeCandidate;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PlayerVerifyRarDerivative extends Command
{
    protected $signature = 'player:verify-rar-derivative {file : Explicit original gamefile ID} {candidate : Private candidate ID} {image : Independently approved immutable image ID}';
    protected $description = 'Read-only review of a private RAR-to-ZIP candidate; never publishes or activates it';

    public function handle(RarDerivativeCandidate $verifier): int
    {
        $file = (string) $this->argument('file');
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/',$file) || (int) $file > 2147483647) {
            $this->error('Specify one valid gamefile ID.');
            return self::FAILURE;
        }
        try {
            $result = $verifier->verify((int) $file,(string) $this->argument('candidate'),(string) $this->argument('image'));
        } catch (PlayerIndexRejected $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        } catch (ModelNotFoundException | HttpExceptionInterface) {
            $this->error('No eligible original or derivative member rejected.');
            return self::FAILURE;
        } catch (\Throwable) {
            $this->error('Candidate verification failed; no publication performed.');
            return self::FAILURE;
        }
        $this->line(json_encode($result,JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
