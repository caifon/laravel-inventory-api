<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'sku' => ['sometimes', 'string', 'max:60',
                Rule::unique('products', 'sku')->ignore($this->route('product'))],
            'name' => ['sometimes', 'string', 'max:160'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'minimum_stock' => ['sometimes', 'integer', 'min:0'],
            'active' => ['sometimes', 'boolean'],
            // current_stock NÃO é editável aqui de propósito: saldo só
            // muda via movimentação, para o histórico fechar.
        ];
    }
}
