<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Notifications\ReportUpdated;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Inbox for reports addressed strictly to the authenticated Pengelola. */
class ReportController extends Controller
{
    public const STATUS_FILTERS = ['terbuka' => 'Terbuka (Baru & Diproses)', 'Baru' => 'Baru', 'Diproses' => 'Diproses', 'Selesai' => 'Selesai'];

    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUS_FILTERS) ? $request->query('status') : null;
        $search = $request->string('q')->trim()->toString();

        return view('manager.reports.index', [
            'status' => $status,
            'search' => $search,
            'statusFilters' => self::STATUS_FILTERS,
            'reports' => Report::query()
                ->where('recipient_id', $request->user()->id)
                ->when($status === 'terbuka', fn (Builder $query) => $query->unresolved())
                ->when($status && $status !== 'terbuka', fn (Builder $query) => $query->where('status', $status))
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $term = '%'.addcslashes($search, '%_\\').'%';
                    $query->where(fn (Builder $query) => $query->whereLike('subject', $term)
                        ->orWhereHas('submitter', fn (Builder $submitter) => $submitter->whereLike('name', $term)));
                })
                ->with(['submitter:id,name', 'room:id,name'])
                ->latest()
                ->latest('id')
                ->paginate(15)
                ->withQueryString(),
        ]);
    }

    public function show(Request $request, Report $report): View
    {
        $this->ensureRecipient($request, $report);

        return view('manager.reports.show', [
            'report' => $report->load(['submitter', 'room', 'reservation', 'messages' => fn ($query) => $query->with('author:id,name,role')->oldest()->oldest('id')]),
        ]);
    }

    public function reply(Request $request, Report $report, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureRecipient($request, $report);
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'status' => ['required', Rule::in(Report::STATUSES)],
        ], [
            'body.required' => 'Isi balasan wajib diisi.',
        ]);

        $statusChanged = $validated['status'] !== $report->status;
        DB::transaction(function () use ($request, $report, $validated, $statusChanged): void {
            $report->messages()->create([
                'user_id' => $request->user()->id,
                'body' => $validated['body'],
                'status_after' => $statusChanged ? $validated['status'] : null,
            ]);
            $report->update(['status' => $validated['status']]);
        });

        rescue(fn () => $report->submitter->notify(new ReportUpdated($report, $validated['body'], $request->user()->name)));
        $logger->record($request->user(), 'report.replied', $report->number().' · '.$report->subject, $report, description: $statusChanged ? 'Status menjadi '.$validated['status'].'.' : null);

        return back()->with('sukses', 'Balasan terkirim ke pelapor.');
    }

    public function updateStatus(Request $request, Report $report, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureRecipient($request, $report);
        $validated = $request->validate(['status' => ['required', Rule::in(Report::STATUSES)]]);

        if ($validated['status'] === $report->status) {
            return back()->with('sukses', 'Status tidak berubah.');
        }

        DB::transaction(function () use ($request, $report, $validated): void {
            $report->messages()->create(['user_id' => $request->user()->id, 'status_after' => $validated['status']]);
            $report->update(['status' => $validated['status']]);
        });

        rescue(fn () => $report->submitter->notify(new ReportUpdated($report, null, $request->user()->name)));
        $logger->record($request->user(), 'report.status_changed', $report->number().' · '.$report->subject, $report, description: 'Status menjadi '.$validated['status'].'.');

        return back()->with('sukses', 'Status laporan menjadi '.$validated['status'].'.');
    }

    private function ensureRecipient(Request $request, Report $report): void
    {
        abort_unless((int) $report->recipient_id === (int) $request->user()->id, 404);
    }
}
