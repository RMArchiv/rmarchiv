<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Developer;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AliasController extends Controller
{
    private function scope(string $kind, int $id, Request $request, bool $lock = false): array
    {
        abort_unless(in_array($kind, ['game', 'developer'], true), 404);
        $developer = $kind === 'developer' ? Developer::whereKey($id)->first() : null;
        if (!$request->user()) {
            if ($developer) Gate::authorize('manageAliases', $developer);
            throw new AuthenticationException();
        }
        if ($kind === 'game') {
            $query = Game::visibleTo($request->user())->whereKey($id);
            if ($lock) $query->lockForUpdate();
            $parent = $query->firstOrFail(['games.id', 'games.title']);
            Gate::authorize('manage-aliases');
            return ['game_aliases', 'game_id', $parent->title, route('games.show', $id)];
        }
        abort_unless($developer, 404);
        Gate::authorize('manageAliases', $developer);
        $query = Developer::visibleTo($request->user())->whereKey($id)
            ->whereExists(DB::table('games_developer as gd')->whereColumn('gd.developer_id', 'developer.id')
                ->whereNull('gd.deleted_at')->whereIn('gd.game_id', Game::visibleTo($request->user())->select('games.id')->toBase()));
        if ($lock) $query->lockForUpdate();
        $parent = $query->first();
        abort_unless($parent, 404);
        Gate::authorize('manage-aliases');
        return ['developer_aliases', 'developer_id', $parent->name, route('developer.show.sorted', $id)];
    }

    private function audit(string $kind, int $id)
    {
        return DB::table('alias_audit')->where('kind', $kind)->where('parent_id', $id);
    }

    public function index(Request $request, string $kind, int $id)
    {
        [$table, $fk, $title, $back] = $this->scope($kind, $id, $request);
        $aliases = DB::table($table)->where($fk, $id)->orderBy('name')->orderBy('id')->paginate(25);
        $latest = $this->audit($kind, $id)->whereIn('alias_id', $aliases->pluck('id'))
            ->selectRaw('MAX(id) as id')->groupBy('alias_id');
        $revisions = $this->audit($kind, $id)->whereIn('id', $latest)->get()->keyBy('alias_id');
        $history = $this->audit($kind, $id)->orderByDesc('id')->paginate(25, ['*'], 'history_page');
        return response()->view('aliases.index', compact('kind','id','title','back','aliases','revisions','history'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request, string $kind, int $id)
    {
        $this->scope($kind, $id, $request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['create','edit','publish','revoke'])],
            'alias_id' => ['required_unless:action,create','nullable','integer','min:1'],
            'revision' => ['required_unless:action,create','nullable','integer','min:0'],
            'name' => ['required_if:action,create,edit','nullable','string','max:255','regex:/\A[^\x00-\x1f\x7f\x{10000}-\x{10ffff}]+\z/u'],
            'source_note' => ['required_if:action,create,edit','nullable','string','max:2000'],
        ]);
        DB::transaction(function () use ($request, $kind, $id, $data) {
            [$table, $fk, $title] = $this->scope($kind, $id, $request, true);
            $action = $data['action'];
            $query = DB::table($table)->where($fk, $id);
            $alias = null;
            $latest = null;
            if ($action !== 'create') {
                $alias = (clone $query)->where('id', $data['alias_id'])->lockForUpdate()->first();
                abort_unless($alias, 404);
                $latest = $this->audit($kind, $id)->where('alias_id', $alias->id)->orderByDesc('id')->first();
                abort_unless((int) $data['revision'] === (int) ($latest->id ?? 0), 409);
            }
            if (in_array($action, ['create','edit'], true)) {
                $name = trim($data['name']);
                $note = trim($data['source_note']);
                if ($name === '' || $note === '' || mb_strtolower($name) === mb_strtolower(trim($title))) {
                    throw ValidationException::withMessages(['name'=>__('aliases.invalid')]);
                }
                $duplicate = (clone $query)->where('name', $name);
                if ($alias) $duplicate->where('id', '<>', $alias->id);
                if ($duplicate->exists()) throw ValidationException::withMessages(['name'=>__('aliases.duplicate')]);
                if ($action === 'create' && (clone $query)->count() >= 50) {
                    throw ValidationException::withMessages(['name'=>__('aliases.limit')]);
                }
                $values = ['name'=>$name, 'published_at'=>null, 'updated_at'=>now()];
                if ($alias) {
                    (clone $query)->where('id', $alias->id)->update($values);
                    $aliasId = $alias->id;
                } else {
                    $aliasId = DB::table($table)->insertGetId($values + [$fk=>$id, 'created_at'=>now()]);
                }
            } else {
                $aliasId = $alias->id;
                $name = $alias->name;
                $note = $latest->source_note ?? '';
                if ($action === 'publish' && (trim($note) === '' || $alias->published_at !== null)) {
                    throw ValidationException::withMessages(['action'=>__('aliases.publish_invalid')]);
                }
                if ($action === 'revoke' && $alias->published_at === null) {
                    throw ValidationException::withMessages(['action'=>__('aliases.revoke_invalid')]);
                }
                (clone $query)->where('id', $aliasId)->update([
                    'published_at'=>$action === 'publish' ? now() : null, 'updated_at'=>now(),
                ]);
            }
            DB::table('alias_audit')->insert([
                'kind'=>$kind, 'parent_id'=>$id, 'alias_id'=>$aliasId, 'actor_id'=>$request->user()->id,
                'action'=>$action, 'name'=>$name, 'source_note'=>$note, 'created_at'=>now(),
            ]);
        });
        return redirect()->route('archive-aliases.index', [$kind,$id])->with('alias_success', __('aliases.saved'));
    }
}
