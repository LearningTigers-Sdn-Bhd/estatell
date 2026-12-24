<?php

use App\Models\OtaChannel;

function runHotelbedsChannelMigration(): void
{
    (include database_path('migrations/2026_12_24_073241_connect_hotelbeds_in_ota_channels.php'))->up();
}

test('it sets the connection on the Hotelbeds channel an admin already added', function (string $code, string $name) {
    OtaChannel::factory()->create(['code' => 'agoda', 'name' => 'Agoda', 'channex_code' => 'Agoda']);
    $channel = OtaChannel::factory()->create(['code' => $code, 'name' => $name]);

    runHotelbedsChannelMigration();

    expect($channel->refresh())
        ->channex_code->toBe('Hotelbeds')
        ->name->toBe($name)
        ->code->toBe($code)
        ->and(OtaChannel::query()->count())->toBe(2);
})->with([
    'same name' => ['hotelbeds', 'Hotelbeds'],
    'two words' => ['hotel_beds', 'Hotel Beds'],
    'renamed later' => ['hotelbeds', 'HBX Group'],
]);

test('it adds Hotelbeds at the end of the list when it is missing, and only once', function () {
    OtaChannel::factory()->create(['code' => 'beds', 'name' => 'Beds', 'sort_order' => 1]);
    OtaChannel::factory()->other()->create(['sort_order' => 2]);

    runHotelbedsChannelMigration();
    runHotelbedsChannelMigration();

    expect(OtaChannel::query()->where('channex_code', 'Hotelbeds')->sole())
        ->code->toBe('hotelbeds')
        ->name->toBe('Hotelbeds')
        ->sort_order->toBe(3)
        ->is_active->toBeTrue()
        ->is_other->toBeFalse()
        ->and(OtaChannel::query()->count())->toBe(3);
});

test('it keeps a connection an admin chose', function () {
    $channel = OtaChannel::factory()->create(['code' => 'hotelbeds', 'name' => 'Hotelbeds', 'channex_code' => 'Roibos']);

    runHotelbedsChannelMigration();

    expect($channel->refresh()->channex_code)->toBe('Roibos')
        ->and(OtaChannel::query()->count())->toBe(1);
});

test('it leaves the empty list of a new install to the seeder', function () {
    runHotelbedsChannelMigration();

    expect(OtaChannel::query()->count())->toBe(0);
});
