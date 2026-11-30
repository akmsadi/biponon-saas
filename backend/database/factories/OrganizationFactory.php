<?php

namespace Database\Factories;

use App\Models\Organization;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Organization>
 */
class OrganizationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'status' => 'active',
        ];
    }

    /**
     * Signed up through registration: pays one month at a time. Paid until `$paidUntil`, or not paid yet.
     */
    public function requiresPayment(?DateTimeInterface $paidUntil = null): static
    {
        return $this->state(fn (): array => [
            'requires_payment' => true,
            'paid_until' => $paidUntil,
        ]);
    }
}
