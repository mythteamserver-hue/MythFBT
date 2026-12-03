<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ForumReportController
{
    public function index(ForumAccess $access): View
    {
        $actor = $access->requireModerator();
        $reports = DB::table('forum_reports as reports')->leftJoin('forum_posts as posts', function ($join): void {
            $join->on('reports.reportable_id', '=', 'posts.id')->where('reports.reportable_type', 'post');
        })->select('reports.*', 'posts.thread_id')->orderByRaw("CASE WHEN reports.status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('reports.id');
        app(ForumPermissions::class)->scopeReports($reports, $actor, 'reports');
        $reports = $reports->simplePaginate(20);

        return view('forum-core::reports', compact('reports'));
    }

    public function update(Request $request, ForumAccess $access, string $reportId): RedirectResponse
    {
        $admin = $access->requireModerator();
        $data = $request->validate(['status' => ['required', 'in:resolved,dismissed'], 'reason' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($request, $reportId, $admin, $data): void {
            $reports = DB::table('forum_reports')->where('id', $reportId)->where('status', 'open');
            app(ForumPermissions::class)->scopeReports($reports, $admin);
            $updated = $reports->update([
                'status' => $data['status'], 'resolved_by_admin_id' => $admin->id, 'resolved_at' => now(), 'updated_at' => now(),
            ]);
            abort_unless($updated, 404);
            DB::table('forum_moderation_logs')->insert([
                'admin_id' => $admin->id, 'action' => $data['status'], 'target_type' => 'report',
                'target_id' => $reportId, 'reason' => $data['reason'], 'ip' => $request->ip(), 'created_at' => now(),
            ]);
        });

        return redirect()->route('forum.admin.reports');
    }
}
