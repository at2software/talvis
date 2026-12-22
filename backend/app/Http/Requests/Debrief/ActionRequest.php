<?php

namespace App\Http\Requests\Debrief;

use Illuminate\Foundation\Http\FormRequest;

class ActionRequest extends FormRequest {
    public function authorize(): bool {
        return true;
    }
    public function rules(): array {
        $req = $this->isMethod('POST') ? 'required' : 'sometimes';
        return [
            'title'              => "$req|string|max:255",
            'debrief_problem_id' => 'nullable|exists:debrief_problems,id',
            'assigned_user_id'   => 'nullable|exists:users,id',
            'due_at'             => 'nullable|date',
            'done'               => 'sometimes|boolean',
            'effect'             => 'nullable|in:helped,no_effect',
        ];
    }
}
