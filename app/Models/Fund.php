<?php

namespace App\Models;

use App\Models\Concerns\IsChoice;
use Illuminate\Database\Eloquent\Model;

/**
 * Whose purpose the money serves, such as Zakat. Money of a restricted fund is kept apart from the rest.
 *
 * @property string $name_bn
 * @property string|null $name_en
 * @property bool $is_active
 * @property int $sort_order
 */
class Fund extends Model
{
    use IsChoice;

    public const GENERAL = 'general';

    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['is_restricted' => false, 'system_key' => null, 'is_active' => true, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_restricted' => 'boolean', 'is_active' => 'boolean'];
    }

    public function isUsed(): bool
    {
        return Transaction::query()->where('fund_id', $this->id)->exists() || AccountOpening::query()->where('fund_id', $this->id)->exists();
    }
}
