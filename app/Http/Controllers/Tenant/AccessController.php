<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AccessGrant;
use App\Models\Room;
use App\Services\AccessService;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccessController extends Controller
{
    public function index(Request $request, AccessService $accessService): View
    {
        $user = $request->user();
        $now = CarbonImmutable::now('UTC');
        $categoryIds = $user->activeCategoryIds();

        $grants = AccessGrant::query()
            ->where('user_id', $user->id)
            ->where(function ($q) use ($now): void {
                $q->where(function ($inner) use ($now): void {
                    $inner->where('status', 'active')->where('ends_at', '>', $now);
                })->orWhere(function ($recent) use ($now): void {
                    $recent->where('type', 'reservation')->where('updated_at', '>=', $now->subHours(6));
                });
            })
            ->with(['room.category:id,name', 'room.activePairing.device', 'reservation'])
            ->orderByRaw('case when type = ? then 0 else 1 end', ['temporary'])
            ->orderBy('starts_at')
            ->get()
            ->map(fn (AccessGrant $grant): array => [
                'grant' => $grant,
                'evaluation' => $accessService->evaluateGrantForOwner($grant, $user, $now),
            ]);

        // Eligible rooms that are currently active and free right now (for temporary code request).
        $freeRooms = $categoryIds === [] ? collect() : Room::query()
            ->where('status', 'active')
            ->whereIn('category_id', $categoryIds)
            ->whereDoesntHave('reservations', fn ($q) => $q->ongoing($now))
            ->with(['category:id,name', 'operatingHours', 'scheduleExceptions', 'activePairing.device'])
            ->orderBy('name')
            ->get()
            ->filter(fn (Room $room): bool => $accessService->currentOpeningEndUtc($room, $now) !== null)
            ->values();

        return view('tenant.access.index', [
            'grants' => $grants,
            'freeRooms' => $freeRooms,
            'hasCategories' => $categoryIds !== [],
        ]);
    }

    /**
     * Owner-authorized, strictly non-cacheable JSON endpoint that returns the live TOTP code
     * and server-synchronized countdown. Never exposes another user's grant (returns 404).
     */
    public function code(Request $request, AccessGrant $grant, AccessService $accessService): JsonResponse
    {
        $user = $request->user();
        abort_unless((int) $grant->user_id === (int) $user->id, 404);

        $evaluation = $accessService->evaluateGrantForOwner($grant, $user);

        return response()
            ->json($evaluation)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache');
    }

    public function requestTemporary(
        Request $request,
        Room $room,
        AccessService $accessService,
        ActivityLogger $logger,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user->hasActiveCategoryAccess($room->category_id), 403, 'Anda tidak memiliki hak akses kategori untuk ruangan ini.');

        $grant = $accessService->requestTemporaryGrant($user, $room);
        $logger->record($user, 'access.temp_grant', $room->name.' ('.$room->code.')', $grant);

        return redirect()->route('tenant.access.index')->with('sukses', 'Kode sementara diterbitkan untuk '.$room->name.'.');
    }
}
