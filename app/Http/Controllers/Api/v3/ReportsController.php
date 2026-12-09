<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers\Api\v3;

use App\Http\Controllers\Controller;
use App\Models\UserReport;
use App\Services\ReportTarget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReportsController extends Controller
{
    public function __construct()
    {
        $this->middleware('api.token');
    }

    public function index(Request $request)
    {
        \Debugbar::disable();

        $perPage = (int) $request->query('per_page', 50);
        if ($perPage < 1) {
            $perPage = 1;
        }
        if ($perPage > 200) {
            $perPage = 200;
        }

        $reports = UserReport::where('user_id', '=', Auth::id())
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'status_code' => 200,
            'message' => 'Reports',
            'data' => $reports->getCollection()->map(function (UserReport $report) {
                $data = $report->toArray();
                // Preserve the legacy field shape, but game moderation notes
                // must not be disclosed to a reporter without moderation rights.
                if ($report->content_type === 'game' && !\Gate::allows('moderate', $report)) {
                    $data['closed_remarks'] = null;
                }
                return $data;
            })->all(),
            'meta' => [
                'page' => $reports->currentPage(),
                'per_page' => $reports->perPage(),
                'total' => $reports->total(),
                'last_page' => $reports->lastPage(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        \Debugbar::disable();

        $validator = \Validator::make($request->all(), [
            'type' => ['required', 'string', \Illuminate\Validation\Rule::in(ReportTarget::TYPES)],
            'id' => 'required|integer|min:1',
            'reason' => 'required|string|max:5000',
        ]);
        if ($validator->fails()) {
            return response()->json(['status_code' => 422, 'message' => 'Invalid report.', 'errors' => $validator->errors()], 422);
        }
        $type = $request->input('type');
        $contentId = (int) $request->input('id');
        $reason = trim($request->input('reason'));
        if ($reason === '') {
            return response()->json(['status_code' => 422, 'message' => 'Reason is required.'], 422);
        }
        if (!ReportTarget::find($type, $contentId)) {
            return response()->json(['status_code' => 404, 'message' => 'Reported content not found.'], 404);
        }

        $report = \DB::transaction(function () use ($contentId, $type, $reason) {
            $report = UserReport::create([
                'user_id' => Auth::id(),
                'content_id' => $contentId,
                'content_type' => $type,
                'reason' => $reason,
                'closed' => 0,
            ]);
            app(\App\Services\ContentAttachments::class)->bind($report, Auth::user());
            return $report;
        });

        return response()->json([
            'status_code' => 201,
            'message' => 'Report created',
            'data' => $report,
        ], 201);
    }
}
