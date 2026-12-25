<?php

namespace App\Http\Controllers;

use App\Services\Maintenance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Only for Super Admins. */
class MaintenanceController extends Controller
{
    public function __construct(private readonly Maintenance $maintenance) {}

    public function start(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'message' => ['nullable', 'string', 'max:500'],
            'until_date' => ['nullable', 'required_with:until_time', 'date_format:Y-m-d', 'after_or_equal:today'],
            'until_time' => ['nullable', 'date_format:H:i'],
        ]);
        $until = isset($input['until_date']) ? trim("{$input['until_date']} ".($input['until_time'] ?? '')) : null;
        $this->maintenance->start($input['message'] ?? null, $until);

        return back()->with('success', __('Maintenance mode is on. Only Super Admins can work now.'));
    }

    public function stop(): RedirectResponse
    {
        $this->maintenance->stop();

        return back()->with('success', __('Maintenance mode is off. Everyone can work again.'));
    }
}
