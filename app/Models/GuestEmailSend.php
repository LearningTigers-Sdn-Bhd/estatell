<?php

namespace App\Models;

use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendError;
use App\Enums\GuestEmailSendStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GuestEmailSendFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ParagonIE\CipherSweet\BlindIndex;
use ParagonIE\CipherSweet\EncryptedRow;
use ParagonIE\CipherSweet\Transformation\Lowercase;
use Spatie\LaravelCipherSweet\Concerns\UsesCipherSweet;
use Spatie\LaravelCipherSweet\Contracts\CipherSweetEncrypted;

/**
 * One email to a guest, with the copy as the guest got it. The addresses are stored encrypted; the first `to` address
 * is found by an exact-match blind index. See docs/38-guest-emails/04-sent-emails.md#storage.
 *
 * @property int $id
 * @property int $property_id
 * @property int|null $reservation_id
 * @property GuestEmail $email
 * @property string $recipients JSON of `to`, `cc` and `bcc`
 * @property string $recipient
 * @property int $recipient_count
 * @property string $from_address
 * @property string $subject
 * @property string $body_html
 * @property int|null $mail_event_id
 * @property GuestEmailSendStatus $status
 * @property GuestEmailSendError|null $error
 * @property string|null $content_score
 * @property bool|null $marketing
 * @property CarbonImmutable $sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Reservation|null $reservation
 * @property-read MailEvent|null $mailEvent
 */
#[Fillable(['property_id', 'reservation_id', 'email', 'recipients', 'recipient', 'recipient_count', 'from_address', 'subject', 'body_html', 'mail_event_id', 'status', 'error', 'sent_at'])]
class GuestEmailSend extends Model implements CipherSweetEncrypted
{
    /** @use HasFactory<GuestEmailSendFactory> */
    use HasFactory, UsesCipherSweet;

    public const string RECIPIENT_INDEX = 'recipient_index';

    /** Carries the row's id on the mail, so the mail log row can be linked to it. */
    public const string HEADER = 'X-Estatell-Guest-Email-Send';

    public static function configureCipherSweet(EncryptedRow $encryptedRow): void
    {
        $encryptedRow
            ->addTextField('recipients')
            ->addTextField('recipient')
            ->addBlindIndex('recipient', new BlindIndex(self::RECIPIENT_INDEX, [new Lowercase]));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => GuestEmail::class,
            'status' => GuestEmailSendStatus::class,
            'error' => GuestEmailSendError::class,
            'content_score' => 'decimal:1',
            'marketing' => 'boolean',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /**
     * @return BelongsTo<MailEvent, $this>
     */
    public function mailEvent(): BelongsTo
    {
        return $this->belongsTo(MailEvent::class);
    }

    /**
     * The addresses the email went to.
     *
     * @return array{to: list<string>, cc: list<string>, bcc: list<string>}
     */
    public function recipientList(): array
    {
        $list = json_decode($this->recipients, true);

        return [
            'to' => array_values($list['to'] ?? []),
            'cc' => array_values($list['cc'] ?? []),
            'bcc' => array_values($list['bcc'] ?? []),
        ];
    }
}
