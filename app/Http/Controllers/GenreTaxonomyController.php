<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\TagVisibility;
use App\Services\GenreTaxonomy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class GenreTaxonomyController extends Controller
{
    public function index(Request $request,GenreTaxonomy $taxonomy)
    {
        Gate::authorize('manage-genre-taxonomy');
        $state=$taxonomy->overview($request->user());
        $data=$request->validate(['q'=>['nullable','string','max:80']]);
        $term=trim($data['q']??'');
        $tags=$state['ready']
            ? TagVisibility::metadata($request->user())->with(['parent'=>fn($q)=>$q->whereIn('tags.id',TagVisibility::metadata($request->user())->select('tags.id'))->select('id','title')])->when($term!=='',fn($q)=>$q->whereRaw('LOCATE(?, title) > 0',[$term]))
                ->orderBy('title')->orderBy('id')->paginate(25)->appends(['q'=>$term])
            : null;
        return response()->view('tags.taxonomy',compact('state','tags','term'))
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow')
            ->header('Referrer-Policy','no-referrer');
    }

    public function store(Request $request,GenreTaxonomy $taxonomy)
    {
        Gate::authorize('manage-genre-taxonomy');
        $data=$request->validate([
            'action'=>['required',Rule::in(['root','reparent'])],
            'revision'=>['required','integer','min:0','max:'.PHP_INT_MAX],
            'tag_id'=>['required_if:action,reparent','nullable','integer','min:1','max:4294967295'],
            'parent_id'=>['nullable','integer','min:1','max:2147483647'],
            'confirm'=>['required','accepted'],
        ]);
        if ($data['action']==='root') {
            abort_if(isset($data['tag_id']) || isset($data['parent_id']),422);
            $taxonomy->createRoot($request->user(),(int)$data['revision']);
        } else {
            // A missing parent field is not an implicit detach operation.
            abort_unless($request->exists('parent_id'),422);
            $taxonomy->reparent($request->user(),(int)$data['tag_id'],isset($data['parent_id'])?(int)$data['parent_id']:null,(int)$data['revision']);
        }
        return redirect()->route('genre-taxonomy.index',[],303)->with('genre_taxonomy_saved',true)
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow')
            ->header('Referrer-Policy','no-referrer');
    }
}
