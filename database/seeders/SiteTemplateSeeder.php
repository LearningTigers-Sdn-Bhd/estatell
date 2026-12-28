<?php

namespace Database\Seeders;

use App\Actions\BookingEngine\SyncSiteTemplateSlots;
use App\Enums\SiteTemplateStatus;
use App\Enums\SiteTemplateType;
use App\Models\SiteTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The standard templates of the microsite repo and the image slots their code shows. A missing template is added as
 * Available, and a Draft one becomes Available. A Retired one stays retired. Running it again also makes the slots match this
 * list; names, colours and preview links stay as the admin left them. Run it after the microsite deploy, because hotels can
 * pick the templates at once and a slot that leaves the list stops showing. See
 * docs/29-booking-engine/08-microsite.md#template-registry.
 */
class SiteTemplateSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, slots: list<string>}>
     */
    private const array TEMPLATES = [
        'island-resort' => ['name' => 'Island resort', 'slots' => ['hero', 'footer', 'icon']],
        'city-hotel' => ['name' => 'City hotel', 'slots' => ['hero', 'logo', 'icon']],
        'default' => ['name' => 'Default', 'slots' => ['logo', 'icon']],
        'boutique-hotel' => ['name' => 'Boutique hotel', 'slots' => ['hero', 'footer', 'logo', 'icon']],
        'hostel' => ['name' => 'Hostel', 'slots' => ['hero', 'footer', 'logo', 'icon']],
        'greenery-forest' => ['name' => 'Greenery forest', 'slots' => ['hero', 'logo', 'icon']],
    ];

    private const array LABELS = ['hero' => 'Hero image', 'footer' => 'Footer image', 'logo' => 'Logo', 'icon' => 'Icon'];

    public function run(SyncSiteTemplateSlots $syncSlots): void
    {
        DB::transaction(function () use ($syncSlots): void {
            foreach (self::TEMPLATES as $key => ['name' => $name, 'slots' => $slots]) {
                $template = SiteTemplate::query()->firstOrCreate(['key' => $key], [
                    'name' => $name,
                    'type' => SiteTemplateType::Standard,
                    'status' => SiteTemplateStatus::Available,
                    'allows_main_color' => true,
                ]);

                if ($template->status === SiteTemplateStatus::Draft) {
                    $template->update(['status' => SiteTemplateStatus::Available]);
                }

                $syncSlots($template, array_map(
                    fn (string $slot): array => ['key' => $slot, 'label' => self::LABELS[$slot], 'required' => $slot === 'hero'],
                    $slots,
                ));
            }
        });
    }
}
