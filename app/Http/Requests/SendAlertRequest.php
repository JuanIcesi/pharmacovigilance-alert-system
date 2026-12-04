<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SendAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'order_id' => [
                'required',
                'integer',
                'min:1',
                'exists:orders,id',
            ],

            'lot' => [
                'required',
                'string',
                'max:50',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.required' =>
                'The order ID is required.',

            'order_id.exists' =>
                'The selected order does not exist.',

            'lot.required' =>
                'The medication lot number is required.',
        ];
    }
}