<?php

namespace App\Http\Requests\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VehicleMakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug($this->input('slug') ?: $this->input('name')),
            'is_active' => $this->boolean('is_active'),
            'catalog_category_ids' => array_values(array_filter((array) $this->input('catalog_category_ids'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash:ascii',
                Rule::unique('vehicle_makes', 'slug')->ignore($this->route('vehicle_make')),
            ],
            'description' => ['nullable', 'string'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string'],
            'catalog_category_ids' => ['array'],
            'catalog_category_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('catalog_categories', 'id')->where(
                    fn (Builder $query) => $query->whereNull('parent_id')->where('kind', 'section')
                ),
            ],
            'is_active' => ['boolean'],
        ];
    }
}
