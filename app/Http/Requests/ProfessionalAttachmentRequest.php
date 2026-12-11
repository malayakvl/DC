<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProfessionalAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png,webp',
                'extensions:pdf,jpg,jpeg,png,webp',
                'max:10240',
            ],

            'title' => [
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    public function attributes(): array
    {
        return [
            'file' => 'документ',
            'title' => 'назва документа',
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Оберіть файл для завантаження.',

            'file.file' => 'Не вдалося завантажити файл.',

            'file.mimes' => 'Дозволені формати: PDF, JPG, JPEG, PNG, WEBP.',

            'file.extensions' => 'Недопустиме розширення файлу.',

            'file.max' => 'Розмір файлу не повинен перевищувати 10 МБ.',

            'title.max' => 'Назва документа не повинна перевищувати 255 символів.',
        ];
    }
}