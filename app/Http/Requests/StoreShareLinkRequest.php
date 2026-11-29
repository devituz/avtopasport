<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Actions\Sharing\CreateShareLink;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreShareLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'days' => ['required', 'integer', Rule::in(CreateShareLink::ALLOWED_DAYS)],
            'label' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['days' => __('muddat'), 'label' => __('yorliq')];
    }
}
