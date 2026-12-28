<?php

namespace App\Services\Reports;

use App\Enums\Ability;
use App\Models\Member;
use App\Models\User;
use Illuminate\Http\Request;

/** What someone asked a report for. Each filter that a report reads is remembered, so the page can show exactly those. */
class Asked
{
    /** @var list<array<string, mixed>> */
    private array $filters = [];

    public function __construct(private readonly Request $request, private readonly User $user) {}

    public function can(Ability $ability): bool
    {
        return $this->user->can($ability->value);
    }

    /** Whether a file is wanted with what each amount is made of. The page always has that beside the amounts. */
    public function wantsDetails(): bool
    {
        return $this->request->filled('format') && $this->request->boolean('details');
    }

    public function date(string $name, string $label, string $default): string
    {
        $typed = $this->request->string($name)->toString();
        $isDate = preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $typed, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
        $value = $isDate ? $typed : $default;
        $this->filters[] = ['name' => $name, 'kind' => 'date', 'label' => $label, 'value' => $value];

        return $value;
    }

    /**
     * From the start of this year until today, unless the report begins with other days or something else was asked.
     *
     * @return array{string, string}
     */
    public function period(?string $from = null, ?string $to = null): array
    {
        $from = $this->date('from', __('From'), $from ?? today()->startOfYear()->toDateString());
        $to = $this->date('to', __('To'), $to ?? today()->toDateString());

        return [$from, max($from, $to)];
    }

    /** @param  array<int|string, string>  $options  A label by each value. The first one counts when nothing fits. */
    public function choice(string $name, string $label, array $options): string
    {
        $typed = $this->request->string($name)->toString();
        $value = array_key_exists($typed, $options) ? $typed : (string) array_key_first($options);
        $this->filters[] = [
            'name' => $name, 'kind' => 'choice', 'label' => $label, 'value' => $value,
            'options' => array_map(fn (int|string $key, string $text): array => ['value' => (string) $key, 'label' => $text], array_keys($options), $options),
        ];

        return $value;
    }

    public function member(): ?Member
    {
        $member = $this->request->integer('member') > 0 ? Member::query()->find($this->request->integer('member')) : null;
        $this->filters[] = ['name' => 'member', 'kind' => 'member', 'label' => __('Member'), 'value' => (string) $member?->id, 'member' => $member?->summary()];

        return $member;
    }

    /** @return list<array<string, mixed>> */
    public function filters(): array
    {
        return $this->filters;
    }

    /** @return array<string, string> */
    public function values(): array
    {
        return array_filter(array_column($this->filters, 'value', 'name'), fn (string $value): bool => $value !== '');
    }
}
