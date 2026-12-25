<?php

namespace App\Http\Controllers;

use App\Services\AdminDashboard;
use App\Services\ManagerDashboard;
use App\Services\TenantDashboard;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        AdminDashboard $adminDashboard,
        ManagerDashboard $managerDashboard,
        TenantDashboard $tenantDashboard,
    ): View {
        $user = $request->user();

        if ($user->role === 'Admin') {
            return view('dashboards.admin', $adminDashboard->viewData($request));
        }

        if ($user->role === 'Pengelola') {
            return view('dashboards.manager', $managerDashboard->viewData($request, $user));
        }

        return view('dashboards.tenant', $tenantDashboard->viewData($request, $user));
    }
}
