<?php

namespace Database\Factories;

use App\Enums\MemberStatus;
use App\Models\Member;
use App\Models\MemberType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Member> */
class MemberFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'member_no' => fake()->unique()->numberBetween(1000, 99999),
            'name_bn' => fake()->name(),
            'father_name' => fake()->name(),
            'mobile' => '018'.fake()->unique()->numerify('########'),
            'joined_on' => '2024-01-01',
            'member_type_id' => fn () => MemberType::query()->orderBy('id')->firstOrFail()->id,
            'status' => MemberStatus::Active,
        ];
    }

    public function status(MemberStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
