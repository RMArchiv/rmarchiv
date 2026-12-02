<?php
namespace App\Http\Controllers;

use App\Models\News;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;

class NewsController extends Controller
{
    public function index()
    {
        $query = News::query();
        $user = Auth::user();
        if (!$user || !$user->hasRole(['admin', 'owner', 'moderator'])) {
            $query->where(function ($q) use ($user) {
                $q->where('approved', 1);
                if ($user) {
                    $q->orWhere('user_id', $user->id);
                }
            });
        }
        return view('news.index', ['news' => $query->orderByDesc('created_at')->paginate(25)]);
    }

    public function create()
    {
        $this->authorize('create', News::class);
        return view('news.create');
    }

    public function store(Request $request)
    {
        $this->authorize('create', News::class);
        $data = $this->validatedContent($request);
        $news = \DB::transaction(function () use ($data) {
            $news = News::create([...$data, 'user_id' => Auth::id(), 'approved' => 0]);
            app(\App\Services\ContentAttachments::class)->bind($news, Auth::user());
            return $news;
        });
        return redirect()->action('NewsController@show', $news->id);
    }

    public function show($id)
    {
        $news = News::findOrFail($id);
        abort_unless(Gate::allows('view', $news), 404);
        return view('news.show', ['news' => $news]);
    }

    public function edit($id)
    {
        $news = News::findOrFail($id);
        $this->authorize('update', $news);
        return view('news.edit', ['news' => $news]);
    }

    public function update(Request $request, $id)
    {
        $news = News::findOrFail($id);
        $this->authorize('update', $news);
        $data = $this->validatedContent($request);
        \DB::transaction(function () use ($id, $data) {
            $news = News::lockForUpdate()->findOrFail($id);
            $this->authorize('update', $news);
            $news->update($data);
            app(\App\Services\ContentAttachments::class)->bind($news, Auth::user());
        });
        Cache::forget('home.news');
        return redirect()->action('NewsController@show', $id);
    }

    public function destroy($id)
    {
        $news = News::findOrFail($id);
        $this->authorize('delete', $news);
        $news->delete();
        Cache::forget('home.news');
        return redirect()->action('NewsController@index');
    }

    public function approve($id, $approve)
    {
        $news = News::findOrFail($id);
        $this->authorize('approve', $news);
        abort_unless(in_array((string) $approve, ['0', '1'], true), 404);
        $news->approved = (int) $approve;
        $news->save();
        Cache::forget('home.news');
        return redirect()->action('NewsController@show', $id);
    }

    private function validatedContent(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'cat' => 'required|string|max:255',
            'msg' => 'required|string|max:9999',
        ]);
        $html = (string) \Markdown::convert($data['msg']);
        abort_if(mb_strlen($html) > 9999, 422);
        return ['title' => $data['title'], 'news_category' => $data['cat'], 'news_md' => $data['msg'], 'news_html' => $html];
    }
}
