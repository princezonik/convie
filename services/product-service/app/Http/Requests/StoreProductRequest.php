<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and edit (PATCH) a product. Prices are integer minor units. */
class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'category' => [$required, Rule::in(array_keys(config('catalog.categories')))],
            'price_minor' => [$required, 'integer', 'min:100', 'max:100000000000'],
            'stock' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'images' => ['sometimes', 'array', 'max:8'],
            'images.*' => ['url', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return ['price_minor.min' => 'The price must be at least 1.00 in your currency.'];
    }
}
