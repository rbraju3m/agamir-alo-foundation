<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * While maintenance mode is on, only Super Admins can work. Everyone else is signed out and reads a message on the sign-in page.
 * If nobody can get in, `php artisan maintenance:off` ends it.
 */
class Maintenance
{
    public function __construct(private readonly Settings $settings) {}

    /** @return array{message: string|null, until: string|null}|null Null when it is off */
    public function current(): ?array
    {
        $saved = $this->settings->get(Settings::MAINTENANCE);

        return $saved['is_on'] ? ['message' => $saved['message'], 'until' => $saved['until']] : null;
    }

    public function start(?string $message, ?string $until): void
    {
        DB::transaction(fn () => $this->settings->put(Settings::MAINTENANCE, ['is_on' => true, 'message' => $message, 'until' => $until]));
    }

    public function stop(): void
    {
        DB::transaction(fn () => $this->settings->put(Settings::MAINTENANCE, ['is_on' => false, 'message' => null, 'until' => null]));
    }
}
