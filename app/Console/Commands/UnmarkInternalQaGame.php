<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\InternalQaClassification;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class UnmarkInternalQaGame extends Command
{
    protected $signature = 'qa:unmark {game : Numeric game ID} {--reason= : Required audit reason} {--force : Apply the change; without this option only preview}';
    protected $description = 'Remove the internal QA mark from one game (dry-run unless --force is supplied)';

    public function handle(InternalQaClassification $classification): int
    {
        if ($this->option('env') !== null) {
            $this->error('The Artisan --env override is not permitted for internal QA commands.');
            return self::FAILURE;
        }

        $refusal = \App\Support\InternalQaCommandEnvironment::refusal();
        if ($refusal !== null) {
            $this->error($refusal);
            return self::FAILURE;
        }

        $id = $this->argument('game');
        if (!is_string($id) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $id) || (int) $id > 4294967295) {
            $this->error('A valid positive game ID is required.');
            return self::INVALID;
        }

        $reason = $this->option('reason');
        if (!is_string($reason) || trim($reason) === '' || mb_strlen(trim($reason), 'UTF-8') > 2000) {
            $this->error('--reason is required and must contain at most 2000 characters.');
            return self::INVALID;
        }

        try {
            if (!$this->option('force')) {
                $game = \App\Models\Game::query()->findOrFail((int) $id);
                $old = (bool) $game->getRawOriginal('internal_qa');
                $this->line(json_encode([
                    'mode' => 'dry-run',
                    'game_id' => (int) $id,
                    'old_internal_qa' => $old,
                    'new_internal_qa' => false,
                    'change_required' => $old,
                    'audit_reason' => trim($reason),
                    'apply_with' => 'add --force',
                ], JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }

            $result = $classification->change((int) $id, false, $reason);
            $this->line(json_encode([
                'mode' => 'apply',
                'game_id' => (int) $id,
                'changed' => $result['changed'],
                'old_internal_qa' => $result['old'],
                'new_internal_qa' => $result['new'],
                'actor' => $result['actor_label'],
                'audit_written' => $result['changed'],
            ], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (ModelNotFoundException) {
            $this->error('Game ID does not exist.');
            return self::INVALID;
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());
            return self::INVALID;
        }
    }
}
