<?php

namespace App\Actions\Channels;

use App\Models\ChannelConnection;
use App\Models\OtaChannel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class UpdateOtaChannel
{
    public function __construct(private SaveOtaChannelLogo $saveLogo) {}

    /**
     * Change a channel's name and the connection it uses at the channel manager, and replace or remove its logo. The
     * code stays the same, so existing logins keep their channel. Returns false for the locked Other row, and for a new
     * connection while a property is connected. Nothing changed is a no-op. Without a file and without `$removeLogo`,
     * the logo stays.
     *
     * @throws OtaChannelLogoFailedException When the name is saved but the logo is not.
     */
    public function __invoke(User $admin, OtaChannel $channel, string $name, ?string $adapterCode, ?UploadedFile $logo = null, bool $removeLogo = false): bool
    {
        $saved = DB::transaction(function () use ($admin, $channel, $name, $adapterCode): bool {
            $channel = OtaChannel::query()->lockForUpdate()->findOrFail($channel->id);

            if ($channel->is_other) {
                return false;
            }

            if ($channel->name === $name && $channel->channex_code === $adapterCode) {
                return true;
            }

            if ($channel->channex_code !== $adapterCode && ChannelConnection::query()->where('ota_channel_id', $channel->id)->exists()) {
                return false;
            }

            $previousName = $channel->name;
            $channel->update(['name' => $name, 'channex_code' => $adapterCode]);

            activity()
                ->performedOn($channel)
                ->causedBy($admin)
                ->event('ota_channel.renamed')
                ->withProperties(['from' => $previousName, 'to' => $name, 'adapter_code' => $adapterCode])
                ->log('OTA channel renamed');

            return true;
        });

        if ($saved && ($logo !== null || $removeLogo)) {
            ($this->saveLogo)($admin, $channel, $logo);
        }

        return $saved;
    }
}
