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
        // Until the full Unicode storage contract is deployed, never silently
        // truncate a character on the historic utf8mb3 connection.
        return Validator::make($input, [
            'title'=>[...($creating ? ['required'] : ['sometimes','required']),'string','max:255','regex:/\A[\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+\z/u'],
            'desc'=>[$requireDescription ? 'required' : 'sometimes','nullable','string','max:5000','regex:/\A[\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]*\z/u'],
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
            $actor = User::findOrFail($actor->id);
            abort_unless(Gate::forUser($actor)->allows('create',UserList::class),403);
            $list = new UserList(['user_id'=>$actor->id,'desc_md'=>'','desc_html'=>'']);
            $list->is_public = ($visibility['visibility'] ?? 'public') === 'public';
            $this->apply($list,$data);
            // Private metadata must not enter the legacy revision log.
            $list->is_public ? $list->save() : $list->saveQuietly();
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
            $actor = User::findOrFail($actor->id);
            $list = UserList::visibleTo($actor)->lockForUpdate()->findOrFail($id);
            Gate::forUser($actor)->authorize('update',$list);
            abort_if($revision !== null && !hash_equals(self::revision($list),$revision),409,__('collections.conflict'));

            $this->apply($list,$this->validated($input));

            // Do not write private text into the legacy revision log. Existing
            // public revision history is retained; public edits keep that behavior.
            if ($list->isDirty()) {
                if ($list->is_public) {
                    $list->save();
                } else {
                    DB::table('user_lists')->where('id',$list->id)->update($list->getDirty()+['updated_at'=>now()]);
                }
                $list = $this->verified($list);
            }
            app(ContentAttachments::class)->bind($list,$actor);
            return $list;
        },3);
    }
}
