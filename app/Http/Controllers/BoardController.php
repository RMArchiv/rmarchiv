<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Events\Obyx;
use App\Models\BoardCat;
use App\Models\BoardPoll;
use App\Models\BoardPost;
use App\Models\BoardThread;
use Illuminate\Http\Request;
use App\Models\BoardPollVote;
use App\Models\BoardPollAnswer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BoardController extends Controller
{
    public function index()
    {
        $cats = BoardCat::with('last_user:id,name')->withCount('posts')
            ->orderBy('order')->orderBy('id')->get();

        // Preserve the historic sections without assuming that their rows still
        // exist. Every additional category belongs to the catch-all section.
        $sections = $cats->groupBy(static function (BoardCat $cat): string {
            return match ((int) $cat->id) {
                1 => 'organization',
                2, 3, 4, 5, 6 => 'maker',
                7, 8 => 'community',
                default => 'other',
            };
        });

        return view('board.index', [
            'cats' => $cats,
            'sections' => $sections,
        ]);
    }

    public function search(Request $request)
    {
        $page = \App\Support\SearchPagination::page($request);
        $raw = $request->query('term', '');
        $scope = $request->query('category_id');
        abort_unless(is_string($raw), 422);
        $term = \App\Support\GameSearch::term($raw);
        abort_if($term !== '' && mb_strlen($term) < 2, 422);
        abort_unless($scope === null || (is_string($scope)
            && preg_match('/\A[1-9][0-9]{0,9}\z/', $scope) && (int) $scope <= 4294967295), 422);
        $gameId = $request->query('game_id');
        abort_unless($gameId === null || (is_string($gameId)
            && preg_match('/\A[1-9][0-9]{0,9}\z/', $gameId) && (int) $gameId <= 4294967295), 422);
        abort_if($gameId !== null && ($term !== '' || $scope !== null), 422);
        $cat = $scope === null ? null : BoardCat::findOrFail((int) $scope);
        $referenceGame = $gameId === null ? null : \App\Models\Game::visibleTo(\Auth::user())->findOrFail((int) $gameId);
        $category = 'forum';
        $fuzzy = false;
        $searchTerm = $referenceGame ? ':'.$referenceGame->id.':' : $term;
        $params = $referenceGame ? ['game_id' => $gameId] : array_filter(['term' => $term, 'category_id' => $scope], fn ($v) => $v !== null);
        $results = $searchTerm === '' ? null : \App\Support\ArchiveSearch::categoryQuery(
            $category, $searchTerm, \Auth::user(), $fuzzy, $cat ? (int) $cat->id : null, $referenceGame !== null
        )->paginate(25, ['*'], 'page', $page)->appends($params);
        return response()->view('board.search', compact('category', 'cat', 'term', 'results', 'fuzzy', 'referenceGame'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function subscriptions(Request $request)
    {
        $topics = \App\Support\BoardSubscriptions::topics($request->user());
        $firstUnreadPosts = \App\Support\BoardUnread::firstPosts(
            $topics->getCollection()->filter(fn ($topic) => $topic->available), (int) $request->user()->id
        );
        return response()->view('board.subscriptions', compact('topics', 'firstUnreadPosts'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function subscribe(Request $request, $threadid)
    {
        abort_if((int) $threadid > 4294967295, 404);
        $data = $request->validate(['enabled' => 'required|boolean']);
        \App\Support\BoardSubscriptions::replace($request->user(), (int) $threadid, (bool) $data['enabled']);
        return redirect()->route('board.subscriptions')
            ->header('Cache-Control', 'private, no-store');
    }

    public function show_cat($catid)
    {
        $thr = BoardThread::with('user:id,name', 'last_user:id,name')->withCount('posts')->withExists('votes')
            ->whereCatId($catid)
            ->orderBy('board_threads.pinned', 'desc')
            ->orderBy('board_threads.last_created_at', 'desc')
            ->orderBy('board_threads.id', 'desc')
            ->paginate(25);

        $cat = BoardCat::findOrFail($catid);
        $firstUnreadPosts = \App\Support\BoardUnread::firstPosts($thr->getCollection(), \Auth::id());
        $unreadThreadIds = array_keys($firstUnreadPosts);

        return view('board.threads.index', [
            'unreadThreadIds' => $unreadThreadIds,
            'firstUnreadPosts' => $firstUnreadPosts,
            'threads' => $thr,
            'cat'     => $cat,
        ]);
    }

    public function create_cat()
    {
        $this->authorize('manage', BoardCat::class);
        $cats = \DB::table('board_cats')
                ->select([
                    'id as catid',
                    'title as cattitle',
                    'order as catorder',
                    'created_at as catdate',
                ])
                ->selectRaw('(SELECT COUNT(id) FROM board_threads WHERE cat_id = board_cats.id) as catthreads')
                ->selectRaw('(SELECT COUNT(id) FROM board_posts WHERE cat_id = board_cats.id) as catposts')
                ->orderBy('board_cats.order')
                ->get();

        return view('board.cats.create', ['cats' => $cats]);
    }

    public function order_cat($catid, $direction)
    {
        $this->authorize('manage', BoardCat::class);
        $cat = BoardCat::findOrFail($catid);
        abort_unless(in_array($direction, ['up', 'down'], true), 404);
        $direction === 'up' ? $cat->increment('order') : $cat->decrement('order');

        return redirect()->action('BoardController@create_cat');
    }


    public function store_cat(Request $request)
    {
        $this->authorize('manage', BoardCat::class);
        $data = $request->validate(['name' => 'required|string|max:255', 'desc' => 'required|string|max:1024']);
        BoardCat::create([
            'order' => 0, 'title' => $data['name'], 'desc' => $data['desc'],
            'last_user_id' => \Auth::id(), 'last_created_at' => now(),
        ]);
        return redirect()->action('BoardController@create_cat');
    }


    public function delete_cat(Request $request, $catid)
    {
        $this->authorize('manage', BoardCat::class);
        $request->validate(['confirm' => 'required|accepted']);

        DB::transaction(function () use ($catid) {
            // Every operation that introduces a category reference locks this same row first.
            $cat = BoardCat::lockForUpdate()->findOrFail($catid);
            if (DB::table('board_threads')->where('cat_id', $cat->id)->exists()
                || DB::table('board_posts')->where('cat_id', $cat->id)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'confirm' => __('forum_admin.category_not_empty'),
                ]);
            }
            $cat->delete();
        });

        return redirect()->route('board.cat.create');
    }

    public function show_thread(Request $request, $threadid)
    {
        $thread = BoardThread::findOrFail($threadid);
        // Resolve an explicit post before pagination and before any read-marker update.
        // A shared permalink remains valid when earlier posts are removed.
        $query = $request->query();
        if (array_key_exists('post', $query)) {
            $id = $query['post'];
            abort_unless(is_string($id) && preg_match('/\\A[1-9][0-9]{0,9}\\z/', $id)
                && (int) $id <= 4294967295, 404);
            $post = BoardPost::whereThreadId($thread->id)->findOrFail((int) $id);
            $position = BoardPost::whereThreadId($thread->id)->where('id', '<=', $post->id)->count();
            $page = max(1, (int) ceil($position / BoardPost::THREAD_PAGE_SIZE));

            $destination = [$thread->id, 'page' => $page];
            // Only legacy-fragment recovery needs a one-hop marker to prevent
            // automatic navigation loops if a post moves between requests.
            if (($query['legacy_fragment'] ?? null) === '1') {
                $destination['resolved_post'] = $post->id;
            }

            return redirect()->to(route('board.thread.show', $destination).'#c'.$post->id)
                ->header('Cache-Control', 'private, no-store');
        }
        $posts = BoardPost::with('user.roles', 'thread', 'cat')->whereThreadId($threadid)->orderBy('id')->paginate(BoardPost::THREAD_PAGE_SIZE);
        $poll = BoardPoll::whereThreadId($threadid)->first();
        $moveCategories = collect();

        $pollanswers = null;
        $canvote = 1;
        $votecount = 0;
        $votes = null;

        if ($poll) {
            $pollanswers = BoardPollAnswer::withCount('votes')->wherePollId($poll->id)->get();
            $votecount = BoardPollVote::wherePollId($poll->id)->count();
            $votes = \Auth::check()
                ? BoardPollVote::wherePollId($poll->id)->where('user_id', \Auth::id())->get()
                : collect();

            if ($votes->count() != 0) {
                $canvote = 0;
            }
        }

        if ($posts->isNotEmpty() && \Illuminate\Support\Facades\Gate::allows('moderate', $thread)) {
            $moveCategories = BoardCat::where('id', '<>', $thread->cat_id)
                ->orderBy('order')->orderBy('id')->get(['id', 'title']);
        }

        $postUserStats = $this->getPostUserStats($posts->pluck('user_id')->unique());

        abort_if($posts->isEmpty(), 404);
        if (! $request->get('page')) {
            // The legacy bare-thread redirect is an intermediate hop. Preserve
            // only moderation feedback so the displayed page can announce it.
            if ($request->hasSession()) {
                $session = $request->session();
                if ($session->has('forum_moderation_status')) {
                    $session->keep('forum_moderation_status');
                }
                if ($session->get('errors')?->getBag('moveThread')->any()) {
                    $session->keep(['errors', '_old_input']);
                }
            }
            return redirect('board/thread/'.$threadid.'?page='.$posts->lastPage());
        } else {
            if ($request->isMethod('GET') && \Auth::check()) {
                \App\Support\BoardUnread::markPage((int) \Auth::id(), (int) $threadid, $posts->pluck('id')->all());
            }
            $firstUnread = \App\Support\BoardUnread::firstPosts(collect([$thread]), \Auth::id())[$thread->id] ?? null;
            return view('board.threads.show', [
                'firstUnread' => $firstUnread,
                'posts'     => $posts,
                'poll'      => $poll,
                'answers'   => $pollanswers,
                'votecount' => $votecount,
                'canvote'   => $canvote,
                'votes'     => $votes,
                'moveCategories' => $moveCategories,
                'postUserStats' => $postUserStats,
                'postReactions' => \App\Support\BoardReactions::forPosts($posts->getCollection(), \Auth::id()),
                'subscribed' => \App\Support\BoardSubscriptions::contains(\Auth::user(), (int) $threadid),
            ]);
        }
    }

    private function getPostUserStats($userIds)
    {
        if ($userIds->isEmpty()) {
            return collect();
        }

        $userIds = $userIds->values();
        $countByUser = function ($table, $callback = null) use ($userIds) {
            $query = DB::table($table)
                ->select('user_id')
                ->selectRaw('COUNT(*) as count')
                ->whereIn('user_id', $userIds)
                ->groupBy('user_id');

            if ($callback) {
                $callback($query);
            }

            return $query->pluck('count', 'user_id');
        };

        $boardPosts = $countByUser('board_posts');
        // Public contribution counters follow the public archive, independent of opt-in.
        $games = $countByUser('games', fn ($query) => \App\Support\GameVisibility::apply($query));
        $gamefiles = $countByUser('games_files', function ($query) {
            $query->whereNull('deleted_at')->where('forbidden', 0)
                ->whereIn('game_id', \App\Models\Game::catalogVisible()->select('games.id'));
        });
        $developers = $countByUser('developer', function ($query) {
            $query->whereNull('deleted_at');
        });
        $shoutboxPosts = $countByUser('shoutbox');

        return $userIds->mapWithKeys(function ($userId) use ($boardPosts, $games, $gamefiles, $developers, $shoutboxPosts) {
            return [
                $userId => [
                    'board_posts' => (int) ($boardPosts[$userId] ?? 0),
                    'games' => (int) ($games[$userId] ?? 0),
                    'gamefiles' => (int) ($gamefiles[$userId] ?? 0),
                    'developers' => (int) ($developers[$userId] ?? 0),
                    'shoutbox_posts' => (int) ($shoutboxPosts[$userId] ?? 0),
                ],
            ];
        });
    }

    public function create_thread($catid)
    {
        $this->authorize('create', BoardThread::class);
        BoardCat::findOrFail($catid);
        return redirect()->route('board.cat.show', [$catid]);
    }

    public function store_thread(Request $request)
    {
        $this->authorize('create', BoardThread::class);
        $data = $request->validate([
            'category' => 'required|integer|exists:board_cats,id',
            'topic' => 'required|string|max:255', 'msg' => 'required|string|max:8000',
        ]);
        $html = (string) \Markdown::convert($data['msg']);
        abort_if(mb_strlen($html) > 9000, 422);
        $date = now();
        [$threadid, $postId] = DB::transaction(function () use ($data, $html, $date) {
            BoardCat::lockForUpdate()->findOrFail($data['category']);
            $threadid = DB::table('board_threads')->insertGetId([
                'cat_id' => $data['category'], 'user_id' => \Auth::id(),
                'title' => $data['topic'], 'closed' => 0, 'pinned' => 0,
                'last_user_id' => \Auth::id(), 'created_at' => $date, 'last_created_at' => $date,
            ]);
            $postId = DB::table('board_posts')->insertGetId([
                'cat_id' => $data['category'], 'thread_id' => $threadid, 'user_id' => \Auth::id(),
                'content_md' => $data['msg'], 'content_html' => $html, 'created_at' => $date,
            ]);
            DB::table('board_cats')->where('id', $data['category'])->update([
                'last_created_at' => $date, 'last_user_id' => \Auth::id(),
            ]);
            return [$threadid, $postId];
        });
        event(new Obyx('thread-add', \Auth::id()));
        \App\Support\BoardUnread::markPage((int) \Auth::id(), (int) $threadid, [$postId]);
        return redirect()->action('BoardController@show_thread', [$threadid]);
    }


    public function react(Request $request, $threadid, $postid)
    {
        abort_if((int) $threadid > 4294967295 || (int) $postid > 4294967295, 404);
        $data = $request->validate(['enabled' => 'required|boolean']);
        \App\Support\BoardReactions::replace($request->user(), (int) $threadid, (int) $postid, (bool) $data['enabled']);
        return redirect()->to(BoardPost::permalink((int) $threadid, (int) $postid))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store_post(Request $request, $threadid)
    {
        $this->authorize('reply', BoardThread::findOrFail($threadid));
        $data = $request->validate(['catid' => 'required|integer', 'msg' => 'required|string|max:8000']);
        $html = (string) \Markdown::convert($data['msg']);
        abort_if(mb_strlen($html) > 9000, 422);
        $pid = DB::transaction(function () use ($threadid, $data, $html) {
            $thread = BoardThread::lockForUpdate()->findOrFail($threadid);
            $this->authorize('reply', $thread);
            abort_unless((int) $data['catid'] === (int) $thread->cat_id, 404);
            $date = now();
            $pid = DB::table('board_posts')->insertGetId([
                'user_id' => \Auth::id(), 'cat_id' => $thread->cat_id, 'thread_id' => $thread->id,
                'content_md' => $data['msg'], 'content_html' => $html, 'created_at' => $date,
            ]);
            $activity = ['last_created_at' => $date, 'last_user_id' => \Auth::id()];
            DB::table('board_threads')->where('id', $thread->id)->update($activity);
            DB::table('board_cats')->where('id', $thread->cat_id)->update($activity);
            return $pid;
        });
        event(new Obyx('post-add', \Auth::id()));
        return redirect()->to(BoardPost::permalink((int) $threadid, $pid));
    }


    public function thread_close_switch($id, $state)
    {
        $thread = BoardThread::findOrFail($id);
        $this->authorize('moderate', $thread);
        abort_unless(in_array((string) $state, ['0', '1'], true), 404);
        $thread->closed = (int) $state;
        $thread->save();
        return redirect()->action('BoardController@show_thread', $id)
            ->with('forum_moderation_status', (int) $state === 1 ? 'closed_success' : 'opened_success');
    }


    public function thread_move(Request $request, $id)
    {
        $thread = BoardThread::findOrFail($id);
        $this->authorize('moderate', $thread);
        $validator = Validator::make($request->all(), [
            'new_cat_id' => 'required|integer|exists:board_cats,id',
        ]);

        $validator->after(function ($validator) use ($request, $thread) {
            if ((int) $request->get('new_cat_id') === (int) $thread->cat_id) {
                $validator->errors()->add('new_cat_id', trans('app.thread_move_same_forum'));
            }
        });

        if ($validator->fails()) {
            return redirect()
                ->route('board.thread.show', [$thread->id])
                ->withErrors($validator, 'moveThread')
                ->withInput();
        }

        $newCatId = (int) $request->get('new_cat_id');

        $oldCatId = DB::transaction(function () use ($id, $newCatId) {
            $thread = BoardThread::lockForUpdate()->findOrFail($id);
            $this->authorize('moderate', $thread);
            $oldCatId = (int) $thread->cat_id;
            abort_if($oldCatId === $newCatId, 409);
            BoardCat::lockForUpdate()->findOrFail($newCatId);
            DB::table('board_threads')
                ->where('id', '=', $thread->id)
                ->update([
                    'cat_id' => $newCatId,
                ]);

            \DB::table('board_posts')
                ->where('thread_id', '=', $thread->id)
                ->update([
                    'cat_id' => $newCatId,
                ]);
            return $oldCatId;
        });

        $this->syncBoardCategoryActivity($oldCatId);
        $this->syncBoardCategoryActivity($newCatId);

        return redirect()->action('BoardController@show_thread', $thread->id)
            ->with('forum_moderation_status', 'moved_success');
    }

    public function post_edit($threadid, $postid)
    {
        $post = BoardPost::whereThreadId($threadid)->findOrFail($postid);
        $this->authorize('update', $post);
        return view('board.post.edit', ['post' => $post]);
    }


    public function post_update(Request $request, $threadid, $postid)
    {
        $post = BoardPost::whereThreadId($threadid)->findOrFail($postid);
        $this->authorize('update', $post);
        $thread = BoardThread::findOrFail($threadid);
        $data = $request->validate([
            'thread_id' => 'required|integer', 'post_id' => 'required|integer',
            'msg' => 'required|string|max:8000', 'title' => 'required|string|max:255',
        ]);
        abort_unless((int) $data['thread_id'] === (int) $threadid && (int) $data['post_id'] === (int) $postid, 404);
        if ($data['title'] !== $thread->title) {
            $this->authorize('rename', $thread);
        }
        $html = (string) \Markdown::convert($data['msg']);
        abort_if(mb_strlen($html) > 9000, 422);
        DB::transaction(function () use ($post, $thread, $data, $html) {
            $post->content_md = $data['msg'];
            $post->content_html = $html;
            $post->save();
            if ($data['title'] !== $thread->title) {
                $thread->title = $data['title'];
                $thread->save();
            }
        });
        return redirect()->to(BoardPost::permalink((int) $threadid, (int) $postid));
    }


    public function create_vote($threadid)
    {
        $thread = BoardThread::findOrFail($threadid);
        $this->authorize('managePoll', $thread);
        abort_if(BoardPoll::whereThreadId($threadid)->exists(), 409);
        return view('board.threads.vote', [
            'edit' => 0, 'thread_id' => $threadid, 'thread' => $thread, 'cat' => $thread->cat,
        ]);
    }


    public function store_vote(Request $request, $threadid)
    {
        $this->authorize('managePoll', BoardThread::findOrFail($threadid));
        $rules = ['thread_id' => 'required|integer', 'question' => 'required|string|max:1024'];
        for ($i = 0; $i < 10; $i++) {
            $rules['answer'.$i] = ($i < 2 ? 'required' : 'nullable').'|string|max:255';
        }
        $data = $request->validate($rules);
        abort_if(trim($data['answer0']) === '' || trim($data['answer1']) === '' || trim($data['question']) === '', 422);
        abort_unless((int) $data['thread_id'] === (int) $threadid, 404);
        DB::transaction(function () use ($data, $threadid) {
            $thread = BoardThread::lockForUpdate()->findOrFail($threadid);
            $this->authorize('managePoll', $thread);
            abort_if(BoardPoll::whereThreadId($threadid)->exists(), 409);
            $poll = BoardPoll::create(['user_id' => \Auth::id(), 'title' => $data['question'], 'thread_id' => $thread->id]);
            for ($i = 0; $i < 10; $i++) {
                $title = trim($data['answer'.$i] ?? '');
                if ($title !== '') {
                    BoardPollAnswer::create(['title' => $title, 'user_id' => \Auth::id(), 'poll_id' => $poll->id]);
                }
            }
        });
        return redirect()->action('BoardController@show_thread', $threadid);
    }


    public function add_vote(Request $request)
    {
        $data = $request->validate([
            'thread_id' => 'required|integer', 'poll_id' => 'required|integer', 'answer_id' => 'required|integer',
        ]);
        DB::transaction(function () use ($data) {
            $thread = BoardThread::lockForUpdate()->findOrFail($data['thread_id']);
            $this->authorize('vote', $thread);
            $poll = BoardPoll::whereThreadId($thread->id)->findOrFail($data['poll_id']);
            $answer = BoardPollAnswer::wherePollId($poll->id)->findOrFail($data['answer_id']);
            abort_if(trim((string) $answer->title) === '', 422);
            BoardPollVote::updateOrCreate(['poll_id' => $poll->id, 'user_id' => \Auth::id()], ['answer_id' => $answer->id]);
        });
        return redirect()->action('BoardController@show_thread', $data['thread_id']);
    }


    public function update_vote(Request $request, $threadid)
    {
        $thread = BoardThread::findOrFail($threadid);
        $this->authorize('managePoll', $thread);
        // No existing update UI or contract; never rewrite options with cast votes.
        abort(405);
    }


    private function syncBoardCategoryActivity($catId)
    {
        $latestThread = BoardThread::whereCatId($catId)
            ->orderBy('last_created_at', 'desc')
            ->first(['last_created_at', 'last_user_id']);

        if (! $latestThread) {
            return;
        }

        \DB::table('board_cats')
            ->where('id', '=', $catId)
            ->update([
                'last_created_at' => $latestThread->last_created_at,
                'last_user_id' => $latestThread->last_user_id,
            ]);
    }
}
