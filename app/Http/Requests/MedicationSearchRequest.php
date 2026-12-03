<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MedicationSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (
            $this->input('start_date') === null &&
            $this->input('end_date') === null
        ) {
            $this->merge([
                'start_date' => today()->subDays(29)->toDateString(),
                'end_date' => today()->toDateString(),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'lot' => ['required', 'string', 'max:50'],

            'start_date' => [
                'required',
                'date_format:Y-m-d',
            ],

            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],

            'page' => ['sometimes', 'integer', 'min:1'],

            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'lot.required' =>
                'The lot number is required.',

            'end_date.after_or_equal' =>
                'The end date must be on or after the start date.',

            'per_page.max' =>
                'The maximum number of results per page is 100.',
        ];
    }
}