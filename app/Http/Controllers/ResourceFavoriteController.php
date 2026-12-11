<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PlaytimeGeneration;
use App\Services\ResourceFavorites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ResourceFavoriteController extends Controller
{
    public function index(Request $request,ResourceFavorites $favorites,PlaytimeGeneration $generations)
    {
        $favorites->requireEnabledFor($request->user());
        abort_if(array_diff(array_keys($request->query()),['page']),422);
        $page=$request->query('page','1');
        abort_unless(is_string($page) && preg_match('/\A[1-9][0-9]{0,5}\z/D',$page) && (int)$page<=100000,422);
        $actor=$request->user();
        // Read the fence first. If erasure intervenes, a later write with this
        // older generation is rejected while holding the common actor lock.
        $generation=$generations->current($actor);
        $rows=$favorites->overview($actor,(int)$page);
        if (!$request->expectsJson() && $request->acceptsHtml()) {
            // Bounded public metadata projection for this owner's page only.
            $resources=DB::table('resources')->whereIn('id',$rows->getCollection()->pluck('resource_id'))
                ->get(['id','type','cat','title'])->keyBy('id');
            return response()->view('resources.favorites',compact('rows','resources','generation'));
        }
        return response()->json([
            'generation'=>(string)$generation,
            'page'=>$rows->currentPage(),'total'=>$rows->total(),'per_page'=>$rows->perPage(),
            'favorites'=>$rows->getCollection()->map(fn($row)=>[
                'resource_id'=>(int)$row->resource_id,'created_at'=>$row->created_at,
            ])->values()->all(),
        ]);
    }

    public function replace(Request $request,string $resource,ResourceFavorites $favorites)
    {
        $favorites->requireEnabledFor($request->user());
        abort_if($request->query()!==[] || array_diff(array_keys($request->all()),['_token','value','generation']),422);
        $value=$request->input('value');
        $generation=$request->input('generation');
        abort_unless(is_string($resource) && preg_match('/\A[1-9][0-9]{0,9}\z/D',$resource) && (int)$resource<=4294967295,422);
        abort_unless(is_string($value) && in_array($value,['0','1'],true)
            && is_string($generation) && preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D',$generation)
            && (string)(int)$generation===$generation,422);
        if ($value==='1') $favorites->add($request->user(),(int)$resource,(int)$generation);
        else $favorites->remove($request->user(),(int)$resource,(int)$generation);
        if (!$request->expectsJson() && $request->acceptsHtml()) {
            return redirect()->route('resource-favorites.index',[],303)->with('resource_favorite_saved',true);
        }
        return response()->json(['resource_id'=>(int)$resource,'favorite'=>$value==='1']);
    }
}
