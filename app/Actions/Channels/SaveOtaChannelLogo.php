<?php

namespace App\Actions\Channels;

use App\Models\OtaChannel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Store, replace or remove the one logo of an OTA channel, on the public media disk. Every file gets a new name, so no
 * browser shows a stale logo. See docs/21-channels/01-connections-and-feature-gate.md#channel-logo.
 */
class SaveOtaChannelLogo
{
    /**
     * Removing a logo that is not there changes nothing and is not logged.
     *
     * @throws OtaChannelLogoFailedException When the file cannot be stored, read as an image or removed. Nothing is logged then.
     */
    public function __invoke(User $admin, OtaChannel $channel, ?UploadedFile $file): void
    {
        if ($file === null && ! $channel->hasMedia(OtaChannel::LOGO)) {
            return;
        }

        $before = $channel->getMedia(OtaChannel::LOGO)->modelKeys();

        try {
            if ($file === null) {
                $channel->clearMediaCollection(OtaChannel::LOGO);
            } else {
                $channel->addMedia($file)->usingFileName(Str::lower((string) Str::ulid()).'.'.$file->extension())->toMediaCollection(OtaChannel::LOGO);
            }
        } catch (Throwable $exception) {
            $this->removeUnfinished($channel, $before);

            throw new OtaChannelLogoFailedException($channel, $exception);
        }

        activity()
            ->performedOn($channel)
            ->causedBy($admin)
            ->event($file === null ? 'ota_channel.logo_removed' : 'ota_channel.logo_uploaded')
            ->withProperties(['code' => $channel->code])
            ->log($file === null ? 'OTA channel logo removed' : 'OTA channel logo uploaded');
    }

    /**
     * A file whose thumb could not be made leaves its media row behind, beside the logo from before.
     *
     * @param  array<int, int|string>  $before
     */
    private function removeUnfinished(OtaChannel $channel, array $before): void
    {
        rescue(fn () => $channel->media()
            ->where('collection_name', OtaChannel::LOGO)
            ->whereKeyNot($before)
            ->get()
            ->each(fn (Media $media) => $media->delete()));
    }
}
