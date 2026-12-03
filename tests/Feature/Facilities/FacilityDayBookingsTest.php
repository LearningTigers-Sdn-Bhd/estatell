<?php

use App\Enums\FacilityBookingStatus;
use App\Enums\PermissionEnum;
use App\Models\FacilitySession;
use App\Models\User;

require_once __DIR__.'/../Support/FacilityReportSetup.php';

test('the day Sheet of an activity has one table per session, with room and non-room rows', function () {
    $setup = facilityReportSetup();
    FacilitySession::factory()->for($setup['walk'])->create(['starts_at' => '06:00', 'ends_at' => '08:00']);
    FacilitySession::factory()->for($setup['walk'])->create(['starts_at' => '20:00', 'ends_at' => '22:00']);
    $guest = facilityReportBooking($setup, $setup['walk'], false, ['quantity' => 2, 'children' => 1]);
    $group = facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 3, 'status' => FacilityBookingStatus::Tentative]);
    facilityReportBooking($setup, $setup['walk'], true, ['quantity' => 5, 'status' => FacilityBookingStatus::Cancelled]);
    facilityReportBooking($setup, $setup['walk'], false, ['booking_date' => '2026-10-16']);

    $sessions = $this->actingAs($setup['owner'])
        ->getJson(route('front-desk.facilities.day', [$setup['property']->code, $setup['walk']->id, '2026-10-15']))
        ->assertOk()
        ->assertJsonCount(2)
        ->json();

    expect($sessions[0])->toMatchArray(['startsAt' => '06:00', 'endsAt' => '08:00', 'booked' => 0, 'capacity' => 20, 'rows' => []])
        ->and($sessions[1])->toMatchArray(['startsAt' => '20:00', 'endsAt' => '22:00', 'fromRooms' => 2, 'nonRoom' => 3])
        ->and(collect($sessions[1]['rows'])->pluck('id')->all())->toBe([$guest->id, $group->id])
        ->and($sessions[1]['rows'][0])->toMatchArray(['rooms' => '12', 'adults' => 1, 'children' => 1])
        ->and($sessions[1]['rows'][1])->toMatchArray(['rooms' => null, 'eventId' => $setup['event']->id]);
});

test('the day Sheet of a facility has one table of the day by start time', function () {
    $setup = facilityReportSetup();
    $late = facilityReportBooking($setup, $setup['hall'], true, ['starts_at' => '19:00', 'ends_at' => '22:00']);
    $early = facilityReportBooking($setup, $setup['hall'], false, ['starts_at' => '12:00', 'ends_at' => '14:00']);

    $sessions = $this->actingAs($setup['owner'])
        ->getJson(route('front-desk.facilities.day', [$setup['property']->code, $setup['hall']->id, '2026-10-15']))
        ->assertOk()
        ->assertJsonCount(1)
        ->json();

    expect($sessions[0])->toMatchArray(['startsAt' => null, 'booked' => null, 'fromRooms' => 1, 'nonRoom' => 1])
        ->and(collect($sessions[0]['rows'])->pluck('id')->all())->toBe([$early->id, $late->id]);
});

test('the day Sheet needs reservations.view or events.view on top of front-desk.view', function () {
    $setup = facilityReportSetup();
    facilityReportBooking($setup, $setup['hall'], true);
    $url = route('front-desk.facilities.day', [$setup['property']->code, $setup['hall']->id, '2026-10-15']);
    $staff = fn (array $permissions): User => User::factory()->for($setup['property'])->withPermissions($permissions)->create();

    $this->actingAs($staff([PermissionEnum::FrontDeskView]))->getJson($url)->assertForbidden();
    $this->actingAs($staff([PermissionEnum::FrontDeskView, PermissionEnum::EventsView]))->getJson($url)->assertOk()->assertJsonCount(1);
    $this->actingAs($staff([PermissionEnum::FrontDeskView, PermissionEnum::ReservationsView]))->getJson($url)->assertOk();

    $this->actingAs($staff([PermissionEnum::FrontDeskView]))
        ->get(route('front-desk.timeline', $setup['property']->code))
        ->assertInertia(fn ($page) => $page->where('canViewSessionGuests', false));
    $this->actingAs($setup['owner'])
        ->get(route('front-desk.timeline', $setup['property']->code))
        ->assertInertia(fn ($page) => $page->where('canViewSessionGuests', true));
});
