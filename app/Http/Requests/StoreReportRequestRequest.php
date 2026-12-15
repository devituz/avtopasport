<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesPhone;
use App\Models\ReportRequest;
use App\Support\VinValidator;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Bank / lizing / sug'urta «Hisobot so'rash» formasi.
 */
final class StoreReportRequestRequest extends FormRequest
{
    use NormalizesPhone;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizePhoneField();

        $vin = $this->input('vin');
        if (is_string($vin)) {
            $this->merge(['vin' => VinValidator::normalize($vin)]);
        }

        foreach (['organization', 'contact_name'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $this->merge([$field => trim((string) preg_replace('/\s+/u', ' ', $value))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vin' => ['required', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! VinValidator::isValid($value)) {
                    $fail(__("VIN noto'g'ri: 17 ta belgi, I, O, Q harflarisiz."));
                }
            }],
            'organization' => ['required', 'string', 'min:2', 'max:255'],
            'contact_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', $this->phoneRule()],
            'purpose' => ['required', Rule::in(ReportRequest::PURPOSES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['organization' => __('tashkilot'), 'contact_name' => __('ism'), 'phone' => __('telefon'), 'purpose' => __('maqsad')];
    }
}
