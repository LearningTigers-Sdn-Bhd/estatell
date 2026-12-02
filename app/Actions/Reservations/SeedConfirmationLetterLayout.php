<?php

namespace App\Actions\Reservations;

use App\Enums\ConfirmationLetterBlock;
use App\Models\Property;

class SeedConfirmationLetterLayout
{
    /**
     * Give a property its confirmation letter settings row and every block, each missing block at the end of the
     * order with its default visibility. Rows that exist are left alone, so it can run again.
     */
    public function __invoke(Property $property): void
    {
        $property->confirmationLetterSetting()->firstOrCreate();
        $existing = $property->confirmationLetterBlocks()->pluck('position', 'block');
        $position = $existing->isEmpty() ? 0 : $existing->max() + 1;

        foreach (ConfirmationLetterBlock::cases() as $block) {
            if (! $existing->has($block->value)) {
                $property->confirmationLetterBlocks()->create([
                    'block' => $block,
                    'visible' => $block->defaultVisible(),
                    'position' => $position++,
                ]);
            }
        }
    }
}
