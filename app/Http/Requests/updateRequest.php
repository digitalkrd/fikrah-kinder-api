<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;
use App\Services\ApiResponseService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class updateRequest extends FormRequest
{

    
    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(
            ApiResponseService::validation($validator->errors(), __('trans.validation_failed'))
        );
    }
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
        // Get the subject ID from the route parameters
        // Assuming your route is something like /subjects/{subject}
        $subjectId = $this->route('subject');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('subjects', 'name')->ignore($subjectId),
            ],
            'credit' => 'nullable|numeric',
            'status_id' => 'required|exists:statuses,id',
        ];
    }
}
