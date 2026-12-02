<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authentication is handled by the sensor.auth middleware.
        return true;
    }

    public function rules(): array
    {
        return [
            'sensor_id' => ['required', 'string', 'max:255'],
            'value' => ['required', 'numeric'],
            'timestamp' => ['required', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $tolerance = (int) config('coldchain.future_tolerance_minutes', 5);
            $ts = \Illuminate\Support\Carbon::parse($this->input('timestamp'));

            if ($ts->isAfter(now()->addMinutes($tolerance))) {
                $validator->errors()->add(
                    'timestamp',
                    "Timestamp is more than {$tolerance} minutes in the future."
                );
            }
        });
    }
}
