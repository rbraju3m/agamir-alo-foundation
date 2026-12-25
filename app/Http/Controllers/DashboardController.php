<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Dashboard;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Dashboard $dashboard, #[CurrentUser] User $user): Response
    {
        return Inertia::render('Dashboard', $dashboard->for($user));
    }
}
