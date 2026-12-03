<?php

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * A saved in-app notification for the user, as the database channel stores it.
 *
 * @param  array<string, mixed>  $data
 * @param  array<string, mixed>  $attributes
 */
function inboxRow(User $user, array $data, array $attributes = []): DatabaseNotification
{
    return DatabaseNotification::query()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\Test',
        'notifiable_type' => $user->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => ['title' => 'Test', ...$data],
        ...$attributes,
    ]);
}
