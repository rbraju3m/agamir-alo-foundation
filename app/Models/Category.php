<?php

namespace App\Models;

use App\Enums\TransactionType;
use App\Models\Concerns\IsChoice;
use Illuminate\Database\Eloquent\Model;

/**
 * What income or expense is for.
 *
 * @property string $name_bn
 * @property string|null $name_en
 * @property bool $is_active
 * @property int $sort_order
 */
class Category extends Model
{
    use IsChoice;

    /** Fees are taken on their own page, which matches them to months. */
    public const MEMBERSHIP_FEE = 'membership_fee';

    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['system_key' => null, 'is_active' => true, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => TransactionType::class, 'is_active' => 'boolean'];
    }

    public function isUsed(): bool
    {
        return Transaction::query()->where('category_id', $this->id)->exists();
    }
}
