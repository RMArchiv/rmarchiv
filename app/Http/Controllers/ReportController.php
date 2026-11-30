<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\BoardPost;
use App\Models\Comment;
use App\Models\Game;
use App\Models\UserReport;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index()
    {
        abort_unless(\Auth::user()?->hasPermission('admin-games'), 403);
        $r = UserReport::where('content_type', 'game')->get();

        return view('reports.index', [
            'reports' => $r,
        ]);
    }

    public function create_game_report($gameid)
    {
        $this->authorize('create', UserReport::class);
        $g = Game::findOrFail($gameid);

        return view('reports.create', [
            'game' => $g,
        ]);
    }

    public function store_game_report(Request $request, $gameid)
    {
        $this->authorize('create', UserReport::class);
        Game::findOrFail($gameid);
        $request->validate(['msg' => 'required|string|max:5000']);
        $r = new UserReport();
        $r->content_id = $gameid;
        $r->content_type = 'game';
        $r->reason = $request->get('msg');
        $r->user_id = \Auth::id();
        $r->closed = 0;
        $r->save();

        return redirect()->action('ReportController@index_user');
    }

    public function index_user()
    {
        if (\Auth::check()) {
            if (\Auth::user()->hasPermission('admin-games')) {
                $ur = UserReport::where(function ($query) {
                    $query->where('content_type', 'game')->orWhere('user_id', \Auth::id());
                })->get();
            } else {
                $ur = UserReport::whereUserId(\Auth::id())->get();
            }
        } else {
            $ur = collect();
        }

        return view('reports.index', [
            'reports' => $ur,
        ]);
    }

    public function close_ticket($id)
    {
        $t = UserReport::where('content_type', 'game')->findOrFail($id);
        $this->authorize('moderate', $t);
        $t->closed = 1;
        $t->closed_at = Carbon::now();
        $t->closed_user_id = \Auth::id();
        $t->save();

        return redirect()->action('ReportController@index_user');
    }

    public function open_ticket($id)
    {
        $t = UserReport::where('content_type', 'game')->findOrFail($id);
        $this->authorize('moderate', $t);
        $t->closed = 0;
        $t->closed_at = Carbon::now();
        $t->closed_user_id = \Auth::id();
        $t->save();

        return redirect()->action('ReportController@index_user');
    }

    public function remark_ticket($id)
    {
        $report = UserReport::where('content_type', 'game')->findOrFail($id);
        $this->authorize('moderate', $report);
        return redirect()->action('ReportController@index_user');
    }

    public function store_content_report(Request $request)
    {
        $this->authorize('create', UserReport::class);
        $data = $request->validate([
            'content_type' => ['required', Rule::in(['comment', 'board_post'])],
            'content_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        if ($data['content_type'] === 'comment') {
            $content = Comment::findOrFail($data['content_id']);
        } else {
            $content = BoardPost::findOrFail($data['content_id']);
        }

        $report = new UserReport();
        $report->content_id = $content->id;
        $report->content_type = $data['content_type'];
        $report->reason = $data['reason'];
        $report->user_id = \Auth::id();
        $report->closed = 0;
        $report->save();

        return redirect()->back();
    }

    public function reported_comments()
    {
        abort_unless($this->canModerateReports(), 403);

        $reports = UserReport::with([
            'user',
            'user_closed',
            'comment.user',
            'comment.game',
            'comment.news',
            'comment.resource',
            'comment.event',
            'boardPost.user',
            'boardPost.thread',
        ])
            ->whereIn('content_type', $this->visibleReportTypes())
            ->orderBy('closed')
            ->orderBy('created_at', 'desc')
            ->paginate(25);

        return view('reports.reported-comments', [
            'reports' => $reports,
        ]);
    }

    public function update_report_status(Request $request, $id)
    {
        abort_unless($this->canModerateReports(), 403);

        $data = $request->validate([
            'closed' => ['required', Rule::in(['0', '1'])],
        ]);

        $report = UserReport::whereIn('content_type', $this->visibleReportTypes())->findOrFail($id);
        $report->closed = (int) $data['closed'];
        $report->closed_at = Carbon::now();
        $report->closed_user_id = \Auth::id();
        $report->save();

        return redirect()->route('reports.comments.index');
    }

    public function update_report_note(Request $request, $id)
    {
        abort_unless($this->canModerateReports(), 403);

        $data = $request->validate([
            'closed_remarks' => ['nullable', 'string', 'max:5000'],
        ]);

        $report = UserReport::whereIn('content_type', $this->visibleReportTypes())->findOrFail($id);
        $report->closed_remarks = $data['closed_remarks'] ?? null;
        $report->closed_at = Carbon::now();
        $report->closed_user_id = \Auth::id();
        $report->save();

        return redirect()->route('reports.comments.index');
    }

    protected function canModerateReports()
    {
        return count($this->visibleReportTypes()) > 0;
    }

    protected function visibleReportTypes()
    {
        $user = \Auth::user();
        return $user ? array_values(array_intersect(['comment', 'board_post'], app(\App\Policies\UserReportPolicy::class)->moderationTypes($user))) : [];
    }
}
