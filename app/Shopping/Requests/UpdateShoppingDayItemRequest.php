<?php

namespace App\Shopping\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateShoppingDayItemRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->shoppingDayItem);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'unitPrice' => 'sometimes|nullable|numeric|min:0',
            // When the price was entered on the phone (see ShoppingDayItem
            // purchased_at); a few minutes of tolerance for its clock
            'pricedAt' => [
                'sometimes',
                'date',
                'before_or_equal:'.now()->addMinutes(5)->toIso8601String(),
            ],
            'quantity' => 'sometimes|numeric',
            // In the product's unit; the minimum is the column's precision
            'packageSize' => 'sometimes|nullable|numeric|min:0.0001',
        ];
    }
}
