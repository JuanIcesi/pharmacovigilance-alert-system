<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SendBulkAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order_ids' => [
                'required',
                'array',
                'list',
                'min:1',
                'max:50',
            ],

            'order_ids.*' => [
                'required',
                'integer',
                'min:1',
                'distinct',
                'exists:orders,id',
            ],

            'lot' => [
                'required',
                'string',
                'max:50',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'order_ids.required' => 'At least one order ID is required.',

            'order_ids.array' => 'The order IDs must be provided as an array.',

            'order_ids.list' => 'The order IDs must be provided as a list.',

            'order_ids.min' => 'At least one order ID is required.',

            'order_ids.max' => 'A maximum of 50 orders may be processed at once.',

            'order_ids.*.required' => 'Each order ID is required.',

            'order_ids.*.integer' => 'Each order ID must be an integer.',

            'order_ids.*.min' => 'Each order ID must be at least 1.',

            'order_ids.*.distinct' => 'Duplicate order IDs are not allowed.',

            'order_ids.*.exists' => 'One or more selected orders do not exist.',

            'lot.required' => 'The medication lot number is required.',

            'lot.string' => 'The medication lot number must be a string.',

            'lot.max' => 'The medication lot number may not exceed 50 characters.',
        ];
    }
}
