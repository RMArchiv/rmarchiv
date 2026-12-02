<?php

namespace App\Services;

use App\Models\Game;
use App\Models\News;
use App\Models\Resource;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class CommentTarget
{
    public const TYPES = ['game', 'news', 'resource', 'event'];

    public static function find(string $type, int $id, bool $publicNewsOnly = false): ?Model
    {
        return self::findForViewer($type, $id, \Auth::user(), $publicNewsOnly);
    }

    public static function findForViewer(string $type, int $id, ?User $viewer, bool $publicNewsOnly = false): ?Model
    {
        $model = match ($type) {
            'game' => Game::class,
            'news' => News::class,
            'resource' => Resource::class,
            'event' => Event::class,
            default => null,
        };
        if (!$model) {
            return null;
        }
        $target = $model === Game::class
            ? Game::visibleTo($viewer)->find($id)
            : $model::find($id);
        if ($target instanceof Event && \Gate::forUser($viewer)->denies('view', $target)) {
            return null;
        }
        if ($target instanceof News && ($publicNewsOnly
            ? (int) $target->approved !== 1
            : \Gate::forUser($viewer)->denies('view', $target))) {
            return null;
        }
        return $target;
    }
}
