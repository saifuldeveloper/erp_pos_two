<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:255',
                Rule::unique('products')->where(function ($query) {
                    return $query->where('is_active', 1);
                }),
            ],
            'name'              => ['nullable', 'string', 'max:255'],
            'type'              => ['required', 'string'],
            'barcode_symbology' => ['required'],
            'category_id'       => ['required'],
            'brand_id'          => ['nullable'],
            'unit_id'           => ['nullable'],
            'cost'              => ['nullable'],
            'price'             => ['nullable'],
            'image'             => ['nullable'],
            'file'              => ['nullable'],
            'color_images'      => ['nullable'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (!$this->boolean('is_variant')) {
                    return;
                }

                $containsBangla = function ($value) use (&$containsBangla): bool {
                    if (is_array($value)) {
                        foreach ($value as $item) {
                            if ($containsBangla($item)) {
                                return true;
                            }
                        }
                        return false;
                    }

                    return is_string($value) && preg_match('/[\x{0980}-\x{09FF}]/u', $value) === 1;
                };

                if ($containsBangla($this->input('variant_option', []))) {
                    $validator->errors()->add('variant_option', 'Bangla text is not allowed in variant option.');
                }

                if ($containsBangla($this->input('variant_value', [])) || $containsBangla($this->input('variant_name', []))) {
                    $validator->errors()->add('variant_value', 'Bangla text is not allowed in Size or Color.');
                }
            },
        ];
    }
}
