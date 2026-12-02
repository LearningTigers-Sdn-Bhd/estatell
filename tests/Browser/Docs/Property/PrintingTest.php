<?php

beforeEach(function () {
    $this->signInAsDemoOwner('pearlside', 'Pearlside View Resort');
});

test('general tab', function () {
    $page = $this->open(route('settings.printing.general', $this->property))
        ->assertSee('Font style');

    $page->script('document.fonts.ready.then(() => true)');

    $this->shoot($page, 'printing-general');
});

test('header tab', function () {
    $page = $this->open(route('settings.printing.header', $this->property))
        ->assertSee('Header lines');

    $page->script('document.fonts.ready.then(() => true)');

    $this->shoot($page, 'printing-header');
});

test('booking summary general tab', function () {
    $page = $this->open(route('settings.booking-summary.general', $this->property), height: 1100)
        ->assertSee('Payment details');

    $page->script('document.fonts.ready.then(() => true)');

    $this->shoot($page, 'booking-summary-general');
});

test('booking summary details tab', function () {
    $page = $this->open(route('settings.booking-summary.details', $this->property), height: 1100)
        ->assertSee('Nightly breakdown');

    $page->script('document.fonts.ready.then(() => true)');

    $this->shoot($page, 'booking-summary-details');
});

test('invoices page', function () {
    $page = $this->open(route('settings.invoices.edit', $this->property), height: 1100)
        ->assertSee('Signature lines');

    $page->script('document.fonts.ready.then(() => true)');

    $this->shoot($page, 'invoices');
});
