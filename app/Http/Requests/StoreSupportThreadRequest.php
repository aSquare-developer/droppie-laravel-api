<?php

namespace App\Http\Requests;

use App\Models\SupportThread;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupportThreadRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Any signed-in user with a verified email (the route middleware) may ask.
        return true;
    }

    /**
     * Plain text only: no attachments, HTML or markdown in this version. Text is stored as typed
     * and escaped when shown.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:'.SupportThread::SUBJECT_MAX],
            'body' => ['required', 'string', 'max:'.SupportThread::BODY_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['body' => 'message'];
    }
}
