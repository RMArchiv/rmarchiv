<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\UserReport;
use App\Services\ReportTarget;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index()
    {
        abort_unless(\Auth::user()?->hasPermission('admin-games'), 403);
        $r = $this->reportList(UserReport::where('content_type', 'game'));

        return view('reports.index', [
            'reports' => $r,
        ]);
    }

    public function create_game_report($gameid)
    {
        $this->authorize('create', UserReport::class);
        $g = Game::visibleTo(\Auth::user())->findOrFail($gameid);

        return view('reports.create', [
            'game' => $g,
        ]);
    }

    public function store_game_report(Request $request, $gameid)
    {
        $this->authorize('create', UserReport::class);
        Game::visibleTo(\Auth::user())->findOrFail($gameid);
        $request->validate(['msg' => 'required|string|max:5000']);
        \DB::transaction(function () use ($request, $gameid) {
            $r = UserReport::create([
                'content_id' => $gameid, 'content_type' => 'game',
                'reason' => $request->input('msg'), 'user_id' => \Auth::id(), 'closed' => 0,
            ]);
            app(\App\Services\ContentAttachments::class)->bind($r, \Auth::user());
        });

        return redirect()->action('ReportController@index_user');
    }

    public function index_user()
    {
        if (\Auth::check()) {
            if (\Auth::user()->hasPermission('admin-games')) {
                $ur = UserReport::where(function ($query) {
                    $query->where('content_type', 'game')->orWhere('user_id', \Auth::id());
                });
                $ur = $this->reportList($ur);
            } else {
                $ur = $this->reportList(UserReport::whereUserId(\Auth::id()));
            }
        } else {
            $ur = collect();
        }

        return view('reports.index', [
            'reports' => $ur,
        ]);
    }

    private function reportList(\Illuminate\Database\Eloquent\Builder $query)
    {
        return $query->with(['user:id,name', 'user_closed:id,name', 'game:id,title',
            'comment.game', 'comment.news', 'comment.resource', 'comment.event', 'boardPost.thread'])
            ->orderBy('closed')->orderByDesc('created_at')->orderByDesc('id')->paginate(25);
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

    public function remark_ticket(Request $request, $id)
    {
        \DB::transaction(function () use ($request, $id) {
            $report = UserReport::where('content_type', 'game')->lockForUpdate()->findOrFail($id);
            $this->authorize('moderate', $report);
            $data = $request->validateWithBag('reportNote'.$report->id, [
                'closed_remarks' => ['present', 'nullable', 'string', 'max:5000'],
            ]);
            $note = $data['closed_remarks'] === '' ? null : $data['closed_remarks'];
            // An empty textarea explicitly clears the note. An omitted field
            // is invalid. No status transition or unrelated field mutation.
            if ($note !== $report->closed_remarks) {
                $report->closed_remarks = $note;
                $report->closed_at = Carbon::now();
                $report->closed_user_id = \Auth::id();
                $report->save();
            }
        });

        return redirect()->action('ReportController@index_user');
    }

    public function store_content_report(Request $request)
    {
        $this->authorize('create', UserReport::class);
        $data = $request->validate([
            'content_type' => ['required', Rule::in(['comment', 'board_post'])],
            'content_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        $content = ReportTarget::find($data['content_type'], (int) $data['content_id']);
        abort_unless($content, 404);

        \DB::transaction(function () use ($content, $data) {
            $report = UserReport::create([
                'content_id' => $content->id, 'content_type' => $data['content_type'],
                'reason' => $data['reason'], 'user_id' => \Auth::id(), 'closed' => 0,
            ]);
            app(\App\Services\ContentAttachments::class)->bind($report, \Auth::user());
        });

        return redirect()->back();
    }

    public function reported_comments()
    {
        abort_unless($this->canModerateReports(), 403);

        $reports = ReportTarget::moderationQuery(\Auth::user(), $this->visibleReportTypes())->with([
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

        $report = ReportTarget::moderationQuery(\Auth::user(), $this->visibleReportTypes())->findOrFail($id);
        $report->closed = (int) $data['closed'];
        $report->closed_at = Carbon::now();
        $report->closed_user_id = \Auth::id();
        $report->save();

        return redirect()->route('reports.comments.index');
    }

    public function update_report_note(Request $request, $id)
    {
        abort_unless($this->canModerateReports(), 403);

        $report = ReportTarget::moderationQuery(\Auth::user(), $this->visibleReportTypes())->findOrFail($id);
        $data = $request->validateWithBag('reportNote'.$report->id, [
            'closed_remarks' => ['nullable', 'string', 'max:5000'],
        ]);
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
