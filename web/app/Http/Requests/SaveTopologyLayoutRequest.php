<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveTopologyLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'map_key' => ['nullable', 'string', 'max:60'],
            'positions' => ['required', 'array', 'min:1'],
            'positions.*.device_id' => ['required', 'integer', 'exists:devices,id'],
            'positions.*.pos_x' => ['required', 'numeric', 'between:-50000,50000'],
            'positions.*.pos_y' => ['required', 'numeric', 'between:-50000,50000'],
            'positions.*.is_locked' => ['sometimes', 'boolean'],
        ];
    }
}
