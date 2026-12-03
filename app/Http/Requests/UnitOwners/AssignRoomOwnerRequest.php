<?php

namespace App\Http\Requests\UnitOwners;

use App\Models\Property;
use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;

class AssignRoomOwnerRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'room_id' => ['required', 'integer', 'min:1'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'share' => ['required', 'string', 'decimal:0,2', 'min:0', 'max:100'],
        ];
    }

    public function room(Property $property): Room
    {
        return $property->rooms()->findOrFail($this->integer('room_id'));
    }
}
