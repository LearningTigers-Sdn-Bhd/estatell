<?php

namespace App\Actions\Property;

use App\Enums\ConfirmationLetterBlock;
use App\Enums\ConfirmationLetterSection;
use App\Enums\ConfirmationLetterTitle;
use App\Models\ConfirmationLetterBlockSetting;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveConfirmationLetterLayout
{
    /**
     * Save the confirmation letter's title, and the visibility and order of every block.
     *
     * Returns false, without writing, when a locked block is hidden, or when the order moves a block out of its
     * section or a block away from right after its parent. A save that changes nothing is not logged.
     * See docs/12-reservations/17-confirmation-letter.md#settings-ui.
     *
     * @param  array<string, bool>  $visibilities  keyed by `ConfirmationLetterBlock` value, one entry per block
     * @param  list<ConfirmationLetterBlock>  $order  every block once, in letter order
     */
    public function __invoke(Property $property, User $actor, ConfirmationLetterTitle $title, array $visibilities, array $order): bool
    {
        foreach (ConfirmationLetterBlock::cases() as $block) {
            if ($block->isLocked() && ! $visibilities[$block->value]) {
                return false;
            }
        }

        if (! $this->isValidOrder($order)) {
            return false;
        }

        return DB::transaction(function () use ($property, $actor, $title, $visibilities, $order): bool {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);
            $settings = $property->confirmationLetterSetting()->firstOrFail();
            $rows = $property->confirmationLetterBlocks()->get()->keyBy(fn (ConfirmationLetterBlockSetting $row): string => $row->block->value);
            $positions = array_flip(array_map(fn (ConfirmationLetterBlock $block): string => $block->value, $order));
            $changed = [];

            $settings->title = $title;

            if ($settings->isDirty()) {
                $settings->save();
                $changed[] = 'title';
            }

            foreach ($rows as $value => $row) {
                $row->fill(['visible' => $visibilities[$value], 'position' => $positions[$value]]);

                if ($row->isDirty()) {
                    $row->save();
                    $changed[] = $value;
                }
            }

            if ($changed !== []) {
                activity()
                    ->performedOn($settings)
                    ->causedBy($actor)
                    ->event('confirmation_letter_layout.updated')
                    ->withProperties(['property_id' => $property->id, 'changed' => $changed])
                    ->log('Confirmation letter layout updated');
            }

            return true;
        });
    }

    /**
     * The sections keep their order, and a block with a parent comes right after its parent or a sibling.
     *
     * @param  list<ConfirmationLetterBlock>  $order
     */
    private function isValidOrder(array $order): bool
    {
        $sections = ConfirmationLetterSection::cases();
        $previousSection = 0;
        $previous = null;

        foreach ($order as $block) {
            $section = array_search($block->section(), $sections, true);

            if ($section < $previousSection) {
                return false;
            }

            $parent = $block->parent();

            if ($parent !== null && $previous !== $parent && $previous?->parent() !== $parent) {
                return false;
            }

            $previousSection = $section;
            $previous = $block;
        }

        return true;
    }
}
