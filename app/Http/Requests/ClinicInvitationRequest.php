<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ClinicInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && $this->session()->has('clinic_id');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => mb_strtolower(
                    trim($this->input('email'))
                ),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
            ],

            'message' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'email' => 'електронна пошта',
            'message' => 'повідомлення',
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' =>
                'Вкажіть електронну пошту співробітника.',

            'email.email' =>
                'Вкажіть коректну електронну пошту.',

            'message.max' =>
                'Повідомлення не може перевищувати 2000 символів.',
        ];
    }
}