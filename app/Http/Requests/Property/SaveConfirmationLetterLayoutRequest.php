<?php

namespace App\Http\Requests\Property;

use App\Enums\ConfirmationLetterBlock;
use App\Enums\ConfirmationLetterTitle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveConfirmationLetterLayoutRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The title, one visibility per block and every block once in the order list.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $blocks = array_column(ConfirmationLetterBlock::cases(), 'value');
        $rules = [
            'title' => ['required', Rule::enum(ConfirmationLetterTitle::class)],
            'blocks' => ['required', 'array:'.implode(',', $blocks)],
            'order' => ['required', 'array', 'size:'.count($blocks)],
            'order.*' => ['required', 'distinct', Rule::enum(ConfirmationLetterBlock::class)],
        ];

        foreach ($blocks as $block) {
            $rules["blocks.{$block}"] = ['required', 'boolean'];
        }

        return $rules;
    }

    public function title(): ConfirmationLetterTitle
    {
        return ConfirmationLetterTitle::from($this->validated('title'));
    }

    /**
     * @return array<string, bool> keyed by `ConfirmationLetterBlock` value
     */
    public function visibilities(): array
    {
        return array_map(fn (mixed $visible): bool => (bool) $visible, $this->validated('blocks'));
    }

    /**
     * The blocks in letter order.
     *
     * @return list<ConfirmationLetterBlock>
     */
    public function order(): array
    {
        return array_map(
            fn (string $block): ConfirmationLetterBlock => ConfirmationLetterBlock::from($block),
            array_values($this->validated('order')),
        );
    }
}
