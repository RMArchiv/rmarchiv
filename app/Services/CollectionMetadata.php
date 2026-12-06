<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CollectionMetadata
{
    /** A form opened before a content or visibility change must not overwrite it. */
    public static function revision(UserList $list): string
    {
        return hash('sha256', serialize([$list->title,$list->desc_md,$list->desc_html,(bool)$list->is_public]));
    }

    private function validated(array $input, bool $creating = false, bool $requireDescription = false): array
    {
        // Accept valid Unicode scalar values, not control characters or
        // malformed UTF-8. The storage transport is explicitly byte-safe.
        return Validator::make($input, [
            'title'=>[...($creating ? ['required'] : ['sometimes','required']),'string','max:255','regex:/\A[\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+\z/u'],
            'desc'=>[$requireDescription ? 'required' : 'sometimes','nullable','string','max:5000','regex:/\A[\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]*\z/u'],
        ])->validate();
    }

    private function apply(UserList $list, array $data): void
    {
        if (array_key_exists('title',$data)) {
            $title = trim($data['title']);
            if ($title === '') throw ValidationException::withMessages(['title'=>__('collections.invalid_title')]);
            $list->title = $title;
        }
        if (array_key_exists('desc',$data)) {
            $description = $data['desc'] ?? '';
            if ($description !== $list->desc_md) {
                $html = $description === '' ? '' : (string)\Markdown::convert($description);
                if (mb_strlen($html,'UTF-8') > 6000) {
                    throw ValidationException::withMessages(['desc'=>__('collections.description_too_large')]);
                }
                $list->desc_md = $description;
                $list->desc_html = $html;
            }
        }
    }

    private function recordPublicRevisions(UserList $list, User $actor, string $now): void
    {
        foreach (['title','desc_md','desc_html'] as $field) {
            if (!$list->isDirty($field)) continue;
            $old = $list->getRawOriginal($field);
            $new = $list->{$field};
            DB::insert('INSERT INTO revisions (revisionable_type,revisionable_id,user_id,`key`,old_value,new_value,created_at,updated_at)
                VALUES (?,?,?,?,CONVERT(UNHEX(?) USING utf8mb4),CONVERT(UNHEX(?) USING utf8mb4),?,?)',
                [$list->getMorphClass(),$list->id,$actor->id,$field,$old === null ? null : bin2hex($old),bin2hex($new),$now,$now]);
            $revisionId = (int)DB::getPdo()->lastInsertId();
            $stored = DB::table('revisions')->where('id',$revisionId)
                ->selectRaw('CAST(old_value AS BINARY) AS old_value, CAST(new_value AS BINARY) AS new_value')->first();
            if (!$stored || $stored->old_value !== $old || $stored->new_value !== $new) {
                throw new \RuntimeException('Collection revision did not round-trip losslessly.');
            }
        }
    }

    private function verified(UserList $list): UserList
    {
        $stored = UserList::findOrFail($list->id);
        if ($stored->title !== $list->title || $stored->desc_md !== $list->desc_md || $stored->desc_html !== $list->desc_html) {
            throw new \RuntimeException('Collection metadata did not round-trip losslessly.');
        }
        return $stored;
    }

    public function create(User $actor, array $input, bool $requireDescription = false): UserList
    {
        $data = $this->validated($input,true,$requireDescription);
        $visibility = Validator::make($input,['visibility'=>'sometimes|required|in:private,public'])->validate();
        return DB::transaction(function () use ($actor,$data,$visibility) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless(Gate::forUser($actor)->allows('create',UserList::class),403);
            $list = new UserList(['user_id'=>$actor->id,'desc_md'=>'','desc_html'=>'']);
            $list->is_public = ($visibility['visibility'] ?? 'public') === 'public';
            $this->apply($list,$data);
            abort_if($list->isQaFixture() && $list->is_public, 422);
            $now = now()->format('Y-m-d H:i:s');
            DB::insert('INSERT INTO user_lists (user_id,is_public,title,desc_md,desc_html,created_at,updated_at)
                VALUES (?,?,CONVERT(UNHEX(?) USING utf8mb4),CONVERT(UNHEX(?) USING utf8mb4),CONVERT(UNHEX(?) USING utf8mb4),?,?)',
                [$actor->id,(int)$list->is_public,bin2hex($list->title),bin2hex($list->desc_md),bin2hex($list->desc_html),$now,$now]);
            $list->id = (int)DB::getPdo()->lastInsertId();
            $list = $this->verified($list);
            app(ContentAttachments::class)->bind($list,$actor);
            return $list;
        },3);
    }

    /**
     * Web and legacy API share one locked metadata update. The API can omit
     * either field; omitted fields are read from the locked row, not a stale snapshot.
     */
    public function update(User $actor, int $id, array $input, ?string $revision = null): UserList
    {
        return DB::transaction(function () use ($actor,$id,$input,$revision) {
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $list = UserList::visibleTo($actor)->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('update',$list);
            abort_if($revision !== null && !hash_equals(self::revision($list),$revision),409,__('collections.conflict'));

            $wasQa = $list->isQaFixture();
            $this->apply($list,$this->validated($input));
            abort_if($wasQa && !$list->isQaFixture(), 422);
            abort_if($list->isQaFixture() && $list->is_public, 422);

            if ($list->isDirty()) {
                $now = now()->format('Y-m-d H:i:s');
                DB::update('UPDATE user_lists SET title=CONVERT(UNHEX(?) USING utf8mb4),
                    desc_md=CONVERT(UNHEX(?) USING utf8mb4),desc_html=CONVERT(UNHEX(?) USING utf8mb4),updated_at=? WHERE id=?',
                    [bin2hex($list->title),bin2hex($list->desc_md),bin2hex($list->desc_html),$now,$list->id]);
                // Preserve the existing public revision history with exactly the
                // same byte-safe transport. Never record private draft content.
                if ($list->isPubliclyVisible()) $this->recordPublicRevisions($list,$actor,$now);
                $list = $this->verified($list);
            }
            app(ContentAttachments::class)->bind($list,$actor);
            return $list;
        },3);
    }
}
