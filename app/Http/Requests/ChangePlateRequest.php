<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\LicensePlate;
use App\Support\PlateNormalizer;
use Illuminate\Foundation\Http\FormRequest;

final class ChangePlateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $plate = $this->input('plate');
        if (is_string($plate)) {
            $this->merge(['plate' => PlateNormalizer::normalize($plate)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plate' => ['required', 'string', 'max:32', new LicensePlate],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'plate.required' => __('Davlat raqamini kiriting.'),
            'plate.max' => PlateNormalizer::formatMessage(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['plate' => __('davlat raqami')];
    }
}
