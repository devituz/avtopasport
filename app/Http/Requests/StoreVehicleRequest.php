<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\LicensePlate;
use App\Support\PlateNormalizer;
use App\Support\VinValidator;
use Illuminate\Foundation\Http\FormRequest;

final class StoreVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        $vin = $this->input('vin');
        if (is_string($vin)) {
            $merge['vin'] = VinValidator::normalize($vin);
        }

        $plate = $this->input('plate');
        if (is_string($plate)) {
            $merge['plate'] = PlateNormalizer::normalize($plate);
        }

        foreach (['brand', 'model', 'color', 'engine'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $merge[$field] = trim($value);
            }
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxYear = (int) now()->year + 1;

        return [
            'vin' => ['required', 'string', 'size:17', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/'],
            'brand' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:60'],
            'year' => ['required', 'integer', 'between:1980,'.$maxYear],
            'color' => ['required', 'string', 'max:40'],
            'plate' => ['nullable', 'string', 'max:32', new LicensePlate],
            'engine' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vin.size' => __("VIN aynan 17 ta belgidan iborat bo'lishi kerak."),
            'vin.regex' => __('VIN 17 ta belgidan iborat: faqat lotin harflari va raqamlar.'),
            'plate.max' => PlateNormalizer::formatMessage(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'vin' => 'VIN',
            'brand' => __('marka'),
            'model' => __('model'),
            'year' => __('yil'),
            'color' => __('rang'),
            'plate' => __('davlat raqami'),
            'engine' => __('dvigatel'),
        ];
    }
}
