<?php

namespace App\Models;

use App\Models\Concerns\IsChoice;
use Illuminate\Database\Eloquent\Model;

/**
 * How money was handed over. Where it is kept is a FinancialAccount.
 *
 * @property string $name_bn
 * @property string|null $name_en
 * @property bool $is_active
 * @property int $sort_order
 */
class PaymentMethod extends Model
{
    use IsChoice;

    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function isUsed(): bool
    {
        return Transaction::query()->where('payment_method_id', $this->id)->exists();
    }
}
