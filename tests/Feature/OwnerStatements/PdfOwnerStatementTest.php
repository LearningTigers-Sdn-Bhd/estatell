<?php

use App\Enums\PermissionEnum;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Frame;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

test('staff PDF renders only the latest owner snapshot and the recorded issue date', function () {
    $property = statementProperty();
    $owner = makeUnitOwner($property, ['name' => 'Previous Owner']);
    $other = makeUnitOwner($property, ['name' => 'Unrelated Owner']);
    issueStatementFor($owner, '2026-09', ['status' => 'superseded', 'superseded_at' => now()]);
    $owner->update(['name' => 'Issued Owner']);
    issueStatementFor($owner, '2026-09', ['revision' => 2, 'operator_amount' => '9999.77', 'issued_at' => '2026-10-03 12:00:00']);
    issueStatementFor($other, '2026-09');
    $owner->update(['name' => 'Renamed Owner']);
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();
    $url = route('finance.owner-statements.pdf', ['property' => $property, 'unitOwner' => $owner, 'month' => '2026-09']);

    $renderedText = [];
    $renderer = app('dompdf.wrapper');
    $renderer->getDomPDF()->setCallbacks([
        ['event' => 'end_frame', 'f' => function (Frame $frame) use (&$renderedText): void {
            $node = $frame->get_node();

            if ($node instanceof DOMText) {
                $renderedText[] = $node->wholeText;
            }
        }],
    ]);
    Pdf::swap($renderer);

    $pdf = $this->actingAs($staff)->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="owner-statement-2026-09.pdf"')
        ->streamedContent();

    expect($pdf)->toStartWith('%PDF-')
        ->and(implode(' ', $renderedText))->toContain('Issued Owner', '3 October 2026', '2639.00')
        ->not->toContain('Previous Owner', 'Unrelated Owner', 'Renamed Owner', '9999.77');
});

test('staff need view permission and an issued revision to download a PDF', function () {
    $this->withoutVite();
    $property = statementProperty();
    $owner = makeUnitOwner($property);
    issueStatementFor($owner, '2026-09', ['status' => 'superseded', 'superseded_at' => now()]);
    $viewer = User::factory()->for($property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();
    $manager = User::factory()->for($property)->withPermissions([PermissionEnum::OwnerStatementsManage])->create();
    $url = route('finance.owner-statements.pdf', ['property' => $property, 'unitOwner' => $owner, 'month' => '2026-09']);

    $this->actingAs($manager)->get($url)->assertForbidden();
    $this->actingAs($viewer)->get($url)->assertNotFound();
});
