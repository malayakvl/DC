<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->email)) {
            $this->merge([
                'email' => Str::lower(trim($this->email)),
            ]);
        }
    }

    public function rules(): array
    {
        $emailChanged = $this->email !== $this->user()->email;

        return [
            'first_name' => [
                'required',
                'string',
                'max:55',
            ],

            'last_name' => [
                'required',
                'string',
                'max:55',
            ],

            'email' => [
                'required',
                'string',
                'email',
                'max:100',
                Rule::unique(
                    config('database.default') . '.core.users',
                    'email'
                )->ignore($this->user()->id),
            ],

            'current_password' => [
                Rule::requiredIf($emailChanged),
                'nullable',
                'current_password',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'first_name' => 'ім’я',
            'last_name' => 'прізвище',
            'email' => 'електронна пошта',
            'current_password' => 'поточний пароль',
        ];
    }
}