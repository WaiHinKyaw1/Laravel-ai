<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VideoJobRequest extends FormRequest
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
            'url' => 'required|url',
            'type' => 'required|string|in:dubbing,smart_tools,ai_studio,text_to_video',
            'input_params' => 'nullable|array',
        ];
    }
}
