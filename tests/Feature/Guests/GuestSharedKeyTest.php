<?php

use App\Models\Guest;
use App\Models\Property;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

test('a property has one guest per shared key, and any number of guests without one', function () {
    [$sepilok, $kinabatangan] = Property::factory()->count(2)->create();
    $key = (string) Str::uuid();

    Guest::factory()->for($sepilok)->count(2)->create();
    Guest::factory()->for($sepilok)->create()->forceFill(['shared_key' => $key])->save();
    Guest::factory()->for($kinabatangan)->create()->forceFill(['shared_key' => $key])->save();

    expect(Guest::query()->where('shared_key', $key)->count())->toBe(2)
        ->and(Guest::query()->whereNull('shared_key')->count())->toBe(2);

    $second = Guest::factory()->for($sepilok)->create();

    expect(fn () => $second->forceFill(['shared_key' => $key])->save())->toThrow(UniqueConstraintViolationException::class);
});
