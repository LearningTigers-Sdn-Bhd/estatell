<?php

namespace App\Data\Property;

use App\Enums\ConfirmationLetterBlock;
use App\Enums\ConfirmationLetterSection;
use App\Models\ConfirmationLetterBlockSetting;
use Spatie\LaravelData\Data;

/** One row of the Confirmation letter Layout table. */
class ConfirmationLetterBlockData extends Data
{
    public function __construct(
        public ConfirmationLetterBlock $block,
        public string $label,
        public string $description,
        public ConfirmationLetterSection $section,
        public string $sectionLabel,
        /** The block whose line this one adds to. It follows its parent and has no order of its own. */
        public ?ConfirmationLetterBlock $parent,
        public bool $visible,
        public bool $locked,
        /** Never printed for a company booking. */
        public bool $price,
    ) {}

    public static function fromModel(ConfirmationLetterBlockSetting $row): self
    {
        $block = $row->block;

        return new self(
            block: $block,
            label: $block->label(),
            description: $block->description(),
            section: $block->section(),
            sectionLabel: $block->section()->label(),
            parent: $block->parent(),
            visible: $row->visible,
            locked: $block->isLocked(),
            price: $block->isPrice(),
        );
    }
}
