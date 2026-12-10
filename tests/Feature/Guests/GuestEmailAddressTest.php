<?php

use App\Enums\MailBounceType;
use App\Enums\MailStatus;
use App\Models\MailEvent;
use App\Services\Guests\GuestEmailAddress;
use App\Services\Guests\MailDomainLookup;

/**
 * A domain lookup that answers from a list instead of DNS, and counts the lookups it makes.
 */
function fakeMailDomains(array $dead = []): MailDomainLookup
{
    $lookup = new class extends MailDomainLookup
    {
        /** @var list<string> */
        public array $dead = [];

        /** @var list<string> Domains whose DNS does not answer. */
        public array $silent = [];

        public int $lookups = 0;

        protected function lookup(string $domain): ?bool
        {
            $this->lookups++;

            if (in_array($domain, $this->silent, true)) {
                return null;
            }

            return ! in_array($domain, $this->dead, true);
        }
    };
    $lookup->dead = $dead;

    app()->instance(MailDomainLookup::class, $lookup);

    return $lookup;
}

it('accepts a well formed address on a domain that takes mail', function () {
    fakeMailDomains();

    expect(app(GuestEmailAddress::class)->canReceiveMail(' ali@gmail.com '))->toBeTrue();
});

it('rejects a domain that takes no mail and a malformed address', function () {
    fakeMailDomains(dead: ['gmail.con']);
    $check = app(GuestEmailAddress::class);

    expect($check->canReceiveMail('ali@gmail.con'))->toBeFalse()
        ->and($check->canReceiveMail('ali@'))->toBeFalse()
        ->and($check->canReceiveMail('ali'))->toBeFalse();
});

it('looks a domain up once and reads it from the cache after that', function () {
    $lookup = fakeMailDomains();
    $check = app(GuestEmailAddress::class);

    $check->canReceiveMail('ali@sandbay.my');
    $check->canReceiveMail('siti@SANDBAY.MY');

    expect($lookup->lookups)->toBe(1);
});

it('keeps a domain that takes no mail for an hour only', function () {
    $lookup = fakeMailDomains(dead: ['sandbay.my']);
    $check = app(GuestEmailAddress::class);

    expect($check->canReceiveMail('ali@sandbay.my'))->toBeFalse();

    $lookup->dead = [];
    $this->travel(59)->minutes();
    expect($check->canReceiveMail('ali@sandbay.my'))->toBeFalse();

    $this->travel(2)->minutes();
    expect($check->canReceiveMail('ali@sandbay.my'))->toBeTrue()
        ->and($lookup->lookups)->toBe(2);
});

it('accepts a domain whose DNS does not answer and asks again next time', function () {
    $lookup = fakeMailDomains();
    $lookup->silent = ['sandbay.my'];
    $check = app(GuestEmailAddress::class);

    expect($check->canReceiveMail('ali@sandbay.my'))->toBeTrue()
        ->and($check->canReceiveMail('ali@sandbay.my'))->toBeTrue()
        ->and($lookup->lookups)->toBe(2);
});

it('knows an address that bounced or drew a complaint before, in any case', function (MailStatus $status) {
    MailEvent::factory()->create(['recipient' => 'ali@example.com', 'status' => $status]);

    $check = app(GuestEmailAddress::class);

    expect($check->bouncedBefore('Ali@Example.com'))->toBeTrue()
        ->and($check->bouncedBefore('siti@example.com'))->toBeFalse();
})->with([MailStatus::Bounced, MailStatus::Complained]);

it('does not count delivered or suppressed mail as a bounce', function () {
    MailEvent::factory()->create(['recipient' => 'ali@example.com', 'status' => MailStatus::Delivered]);
    MailEvent::factory()->suppressed()->create(['recipient' => 'ali@example.com']);

    expect(app(GuestEmailAddress::class)->bouncedBefore('ali@example.com'))->toBeFalse();
});

it('does not count a transient bounce, but counts a bounce of unknown type', function () {
    MailEvent::factory()->create(['recipient' => 'full@example.com', 'status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Transient]);
    MailEvent::factory()->create(['recipient' => 'gone@example.com', 'status' => MailStatus::Bounced, 'bounce_type' => MailBounceType::Undetermined]);
    $check = app(GuestEmailAddress::class);

    expect($check->bouncedBefore('full@example.com'))->toBeFalse()
        ->and($check->bouncedBefore('gone@example.com'))->toBeTrue();
});

it('sends only to an address that takes mail and never bounced', function () {
    fakeMailDomains(dead: ['dead.example']);
    MailEvent::factory()->create(['recipient' => 'bounced@example.com', 'status' => MailStatus::Bounced]);
    $check = app(GuestEmailAddress::class);

    expect($check->isSendable('ali@example.com'))->toBeTrue()
        ->and($check->isSendable('ali@dead.example'))->toBeFalse()
        ->and($check->isSendable('bounced@example.com'))->toBeFalse();
});
