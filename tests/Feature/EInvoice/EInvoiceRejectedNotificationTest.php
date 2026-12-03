<?php

use App\Enums\EInvoiceStatus;
use App\Enums\PermissionEnum;
use App\Models\EInvoiceSubmission;
use App\Models\Property;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

it('tells staff who manage e-invoices once when an e-invoice becomes Invalid', function () {
    $property = Property::factory()->create();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::EInvoiceManage])->create();
    $submission = EInvoiceSubmission::factory()->for($property)->create(['status' => EInvoiceStatus::Submitted, 'internal_id' => 'INV-00042']);

    $submission->update(['status' => EInvoiceStatus::Invalid, 'error_details' => ['message' => 'Bad TIN']]);
    $submission->update(['error_details' => ['message' => 'Still bad']]);

    $data = DatabaseNotification::query()->whereMorphedTo('notifiable', $staff)->sole()->data;
    expect($data['type'])->toBe('einvoice_rejected')
        ->and($data['title'])->toBe('e-Invoice INV-00042 rejected by LHDN')
        ->and($data['url'])->toBe(route('finance.e-invoices.show', ['property' => $property->code, 'submission' => $submission->id]));
});

it('says an e-invoice did not reach LHDN when it was never sent', function () {
    $property = Property::factory()->create();
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::EInvoiceManage])->create();
    $submission = EInvoiceSubmission::factory()->for($property)->create(['status' => EInvoiceStatus::Pending, 'internal_id' => 'INV-00043']);

    $submission->update(['status' => EInvoiceStatus::Invalid, 'error_details' => ['message' => 'Not sent to LHDN.', 'not_sent' => true]]);

    expect(DatabaseNotification::query()->whereMorphedTo('notifiable', $staff)->sole()->data['title'])->toBe('e-Invoice INV-00043 did not reach LHDN');
});
