<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** The settings in the database, each kept under one key. */
class Settings
{
    public const ORGANIZATION = 'organization';

    public const TEAMS = 'teams';

    public const BOOKS = 'books';

    public const FEES = 'fees';

    public const MAINTENANCE = 'maintenance';

    public const PARTS = 'parts';

    private const CACHE = 'settings';

    private const DEFAULTS = [
        self::ORGANIZATION => [
            'name_bn' => 'আগামীর আলো ফাউন্ডেশন',
            'name_en' => 'Agamir Alo Foundation',
            'address_bn' => null,
            'address_en' => null,
            'mobile' => null,
            'email' => null,
            'registration_no' => null,
            'logo_path' => null,
        ],
        self::TEAMS => ['default_size' => 5, 'allow_several' => true],
        self::BOOKS => ['locked_until' => null],
        // Months are kept as their first day. Without a first month, nobody is charged.
        self::FEES => ['start_month' => null, 'max_advance' => 12],
        // The foundation did not need these (25 December 2026). See App\Services\Parts.
        self::PARTS => ['activities' => false, 'meetings' => false],
        self::MAINTENANCE => ['is_on' => false, 'message' => null, 'until' => null],
    ];

    /** @return array<string, mixed> */
    public function get(string $key): array
    {
        /** @var array<string, array<string, mixed>> $saved */
        $saved = Cache::rememberForever(self::CACHE, fn (): array => Setting::query()->pluck('value', 'key')->all());

        return [...self::DEFAULTS[$key] ?? [], ...$saved[$key] ?? []];
    }

    /**
     * Straight from the database, for a check that must not use an old value.
     *
     * @return array<string, mixed>
     */
    public function fresh(string $key): array
    {
        return [...self::DEFAULTS[$key] ?? [], ...Setting::query()->where('key', $key)->first()->value ?? []];
    }

    /**
     * Save some values of a setting, and log what changed.
     *
     * @param  array<string, mixed>  $values
     */
    public function put(string $key, array $values): void
    {
        $setting = Setting::query()->lockForUpdate()->firstOrNew(['key' => $key]);
        $old = [...self::DEFAULTS[$key] ?? [], ...$setting->value ?? []];
        $new = [...$old, ...$values];
        $changed = array_keys(array_filter($new, fn (mixed $value, string $name): bool => $value !== ($old[$name] ?? null), ARRAY_FILTER_USE_BOTH));

        if ($changed === []) {
            return;
        }

        $setting->fill(['value' => $new])->save();
        $only = array_flip($changed);
        Audit::write('updated', 'settings', $setting, $key, array_intersect_key($old, $only), array_intersect_key($new, $only));

        // After the commit, or another request could cache the old values again.
        $setting->getConnection()->afterCommit(fn () => Cache::forget(self::CACHE));
    }
}
