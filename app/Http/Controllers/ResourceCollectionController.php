<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PlaytimeGeneration;
use App\Services\ResourceCollections;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ResourceCollectionController extends Controller
{
    private function html(Request $request): bool
    {
        return !$request->expectsJson() && $request->acceptsHtml();
    }

    private function number(mixed $value,int $min=0,int $max=PHP_INT_MAX): int
    {
        abort_unless(is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D',$value)
            && (string)(int)$value===$value && (int)$value>=$min && (int)$value<=$max,422);
        return (int)$value;
    }

    private function page(Request $request): int
    {
        abort_if(array_diff(array_keys($request->query()),['page']),422);
        return $this->number($request->query('page','1'),1,100000);
    }

    private function body(Request $request,array $fields): void
    {
        abort_if($request->query()!==[] || $request->allFiles()!==[]
            || array_diff(array_keys($request->all()),['_token',...$fields]),422);
        foreach ($fields as $field) abort_unless(is_string($request->input($field)),422);
    }

    private function metadata(object $row): array
    {
        return ['id'=>(string)$row->id,'title'=>$row->title,'revision'=>(string)$row->revision,
            'created_at'=>$row->created_at,'updated_at'=>$row->updated_at];
    }

    public function index(Request $request,ResourceCollections $collections,PlaytimeGeneration $generations)
    {
        $collections->requireEnabledFor($request->user());
        $page=$this->page($request);
        $actor=$request->user();
        $generation=$generations->current($actor);
        $rows=$collections->overview($actor,$page);
        if ($this->html($request)) return response()->view('resources.collections.index',compact('rows','generation'));
        return response()->json(['generation'=>(string)$generation,'page'=>$rows->currentPage(),
            'total'=>$rows->total(),'per_page'=>$rows->perPage(),
            'collections'=>$rows->getCollection()->map(fn($row)=>$this->metadata($row))->values()->all()]);
    }

    public function show(Request $request,string $collection,ResourceCollections $collections,PlaytimeGeneration $generations)
    {
        $collections->requireEnabledFor($request->user());
        $id=$this->number($collection,1);
        $page=$this->page($request);
        $actor=$request->user();
        // Fence and revision precede the item snapshot, so stale forms cannot
        // claim a newer erasure or collection revision.
        $generation=$generations->current($actor);
        $metadata=$collections->metadata($actor,$id);
        $rows=$collections->items($actor,$id,$page);
        if ($this->html($request)) {
            $resources=DB::table('resources')->whereIn('id',$rows->getCollection()->pluck('resource_id'))
                ->get(['id','type','cat','title'])->keyBy('id');
            return response()->view('resources.collections.show',compact('metadata','rows','generation','resources'));
        }
        return response()->json(['generation'=>(string)$generation,'collection'=>$this->metadata($metadata),
            'page'=>$rows->currentPage(),'total'=>$rows->total(),'per_page'=>$rows->perPage(),
            'items'=>$rows->getCollection()->map(fn($row)=>[
                'resource_id'=>(int)$row->resource_id,'created_at'=>$row->created_at,
            ])->values()->all()]);
    }

    public function create(Request $request,ResourceCollections $collections)
    {
        $collections->requireEnabledFor($request->user());
        $this->body($request,['title','generation']);
        $id=$collections->create($request->user(),$request->input('title'),$this->number($request->input('generation')));
        if ($this->html($request)) return redirect()->route('resource-collections.show',[$id],303)->with('resource_collection_saved',true);
        return response()->json(['id'=>(string)$id],201);
    }

    public function rename(Request $request,string $collection,ResourceCollections $collections)
    {
        $collections->requireEnabledFor($request->user());
        $this->body($request,['title','revision','generation']);
        $id=$this->number($collection,1);
        $collections->rename($request->user(),$id,$request->input('title'),
            $this->number($request->input('revision')),$this->number($request->input('generation')));
        if ($this->html($request)) return redirect()->route('resource-collections.show',[$id],303)->with('resource_collection_saved',true);
        return response()->json(['id'=>(string)$id]);
    }

    public function remove(Request $request,string $collection,ResourceCollections $collections)
    {
        $collections->requireEnabledFor($request->user());
        if ($this->html($request)) {
            $this->body($request,['revision','generation','confirm']);
            abort_unless($request->input('confirm')==='1',422);
        } else {
            $this->body($request,['revision','generation']);
        }
        $id=$this->number($collection,1);
        $collections->delete($request->user(),$id,$this->number($request->input('revision')),
            $this->number($request->input('generation')));
        if ($this->html($request)) return redirect()->route('resource-collections.index',[],303)->with('resource_collection_saved',true);
        return response()->json(['id'=>(string)$id,'deleted'=>true]);
    }

    public function replaceItem(Request $request,string $collection,string $resource,ResourceCollections $collections)
    {
        $collections->requireEnabledFor($request->user());
        $this->body($request,['value','generation']);
        $id=$this->number($collection,1);
        $resourceId=$this->number($resource,1,4294967295);
        $value=$request->input('value');
        abort_unless(in_array($value,['0','1'],true),422);
        $collections->replaceItem($request->user(),$id,$resourceId,$value==='1',
            $this->number($request->input('generation')));
        if ($this->html($request)) return redirect()->route('resource-collections.show',[$id],303)->with('resource_collection_saved',true);
        return response()->json(['id'=>(string)$id,'resource_id'=>$resourceId,'selected'=>$value==='1']);
    }
}
