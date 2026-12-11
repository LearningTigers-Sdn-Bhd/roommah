<?php

declare(strict_types=1);

use App\Models\Catalogues\RoomRevenuePolicy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\PropertyTestHelper;

function policyCheckFails(string $table, array $row): void
{
    expect(fn () => DB::transaction(fn () => DB::table($table)->insert($row)))
        ->toThrow(QueryException::class);
}

test('room revenue policy constraints refuse bad rows and allow paid cancellation with null own charge', function () {
    $property = PropertyTestHelper::createProperty();
    $property->roomRevenuePolicies()->delete();

    $base = [
        'property_id' => $property->id,
        'code' => 'no_show_revenue',
        'charge_mode' => 'free',
        'amount' => null,
        'percent' => null,
        'percent_basis' => null,
        'applies_to' => 'first_night',
        'own_taxes' => false,
        'text_en' => 'No charge.',
        'text_ms' => 'Tiada caj.',
    ];

    policyCheckFails('room_revenue_policies', [...$base, 'code' => 'room_revenue']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'flat']);
    policyCheckFails('room_revenue_policies', [...$base, 'applies_to' => 'per_guest']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'free', 'amount' => '10.00']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'free', 'percent' => '10.00']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'free', 'percent_basis' => 'booked_rate']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'fixed_amount', 'amount' => null]);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'fixed_amount', 'amount' => '-1.00']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'fixed_amount', 'amount' => '10.00', 'percent_basis' => 'booked_rate']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'percentage', 'percent' => null, 'percent_basis' => 'booked_rate']);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'percentage', 'percent' => '50.00', 'percent_basis' => null]);
    policyCheckFails('room_revenue_policies', [...$base, 'charge_mode' => 'percentage', 'percent' => '101.00', 'percent_basis' => 'booked_rate']);
    policyCheckFails('room_revenue_policies', [...$base, 'code' => 'cancellation_revenue', 'charge_mode' => 'fixed_amount', 'amount' => '50.00']);
    policyCheckFails('room_revenue_policies', [...$base, 'code' => 'cancellation_revenue', 'charge_mode' => 'percentage', 'percent' => '50.00', 'percent_basis' => 'booked_rate']);
    policyCheckFails('room_revenue_policies', [...$base, 'text_en' => ' No charge. ']);
    policyCheckFails('room_revenue_policies', [...$base, 'text_ms' => '']);

    DB::table('room_revenue_policies')->insert([
        ...$base,
        'code' => 'cancellation_revenue',
        'charge_mode' => 'percentage',
        'percent' => null,
        'percent_basis' => 'booked_rate',
    ]);
    DB::table('room_revenue_policies')->where('property_id', $property->id)->delete();

    DB::table('room_revenue_policies')->insert([
        ...$base,
        'code' => 'cancellation_revenue',
        'charge_mode' => 'fixed_amount',
        'amount' => null,
    ]);

    expect(RoomRevenuePolicy::query()->where('property_id', $property->id)->count())->toBe(1);
});

test('room revenue policy step constraints refuse negative days, out-of-range days and invalid charges', function () {
    $property = PropertyTestHelper::createProperty();
    $policy = $property->roomRevenuePolicies()->where('code', 'cancellation_revenue')->firstOrFail();

    $base = [
        'property_id' => $property->id,
        'room_revenue_policy_id' => $policy->id,
        'days_before' => 7,
        'amount' => null,
        'percent' => '50.00',
    ];

    policyCheckFails('room_revenue_policy_steps', [...$base, 'days_before' => -1]);
    policyCheckFails('room_revenue_policy_steps', [...$base, 'days_before' => 366]);
    policyCheckFails('room_revenue_policy_steps', [...$base, 'percent' => '-1.00']);
    policyCheckFails('room_revenue_policy_steps', [...$base, 'percent' => '100.01']);
    policyCheckFails('room_revenue_policy_steps', [...$base, 'amount' => '-0.01', 'percent' => null]);
    policyCheckFails('room_revenue_policy_steps', [...$base, 'amount' => null, 'percent' => null]);
    policyCheckFails('room_revenue_policy_steps', [...$base, 'amount' => '10.00', 'percent' => '10.00']);

    DB::table('room_revenue_policy_steps')->insert($base);
    policyCheckFails('room_revenue_policy_steps', $base);

    expect(DB::table('room_revenue_policy_steps')->where('room_revenue_policy_id', $policy->id)->count())->toBe(1);
});
