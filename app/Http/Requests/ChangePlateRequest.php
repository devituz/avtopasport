<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\PlateMasker;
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
            $this->merge(['plate' => PlateMasker::normalize($plate)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plate' => ['required', 'string', 'regex:/^[A-Z0-9]{5,12}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['plate.regex' => "Davlat raqami noto'g'ri. Masalan: 01 A 123 BC"];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['plate' => 'davlat raqami'];
    }
}
