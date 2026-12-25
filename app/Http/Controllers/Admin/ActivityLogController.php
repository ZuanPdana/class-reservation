<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Read-only history of Admin actions. */
class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $date = fn (string $key): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) === 1 ? $request->query($key) : null;
        $filters = [
            'dari' => $date('dari'),
            'sampai' => $date('sampai'),
            'pelaku' => $request->integer('pelaku') ?: null,
            'aksi' => array_key_exists((string) $request->query('aksi'), ActivityLog::ACTIONS) ? $request->query('aksi') : null,
            'target' => $request->string('target')->trim()->toString(),
            'hasil' => in_array($request->query('hasil'), ['Berhasil', 'Gagal'], true) ? $request->query('hasil') : null,
        ];

        return view('admin.activity', [
            'filters' => $filters,
            'actions' => ActivityLog::ACTIONS,
            'actors' => User::query()->whereIn('id', ActivityLog::query()->select('actor_id'))->orderBy('name')->get(['id', 'name']),
            'entries' => ActivityLog::query()
                ->with('actor:id,name')
                ->when($filters['dari'], fn (Builder $query, string $from) => $query->where('created_at', '>=', LocalTime::dayBounds(LocalTime::parseDate($from))[0]))
                ->when($filters['sampai'], fn (Builder $query, string $until) => $query->where('created_at', '<', LocalTime::dayBounds(LocalTime::parseDate($until))[1]))
                ->when($filters['pelaku'], fn (Builder $query, int $actor) => $query->where('actor_id', $actor))
                ->when($filters['aksi'], fn (Builder $query, string $action) => $query->where('action', $action))
                ->when($filters['target'] !== '', fn (Builder $query) => $query->whereLike('target_label', '%'.addcslashes($filters['target'], '%_\\').'%'))
                ->when($filters['hasil'], fn (Builder $query, string $outcome) => $query->where('outcome', $outcome))
                ->latest()
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }
}
