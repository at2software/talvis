<?php

namespace App\Http\Requests;

use App\Models\ContactList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactListRequest extends FormRequest {
    public function authorize(): bool {
        $hasRevenueRule = collect($this->input('rules', []))->contains(fn ($_) => ($_['type'] ?? null) === ContactList::RULE_REVENUE);
        return ! $hasRevenueRule || $this->user()->hasAnyRole(['admin', 'financial']);
    }
    public function rules(): array {
        $req = $this->isMethod('POST') ? 'required' : 'sometimes';
        return [
            'name'                        => "$req|string|max:255",
            'description'                 => 'sometimes|nullable|string|max:2000',
            'per_company'                 => 'sometimes|boolean',
            'rules'                       => 'sometimes|nullable|array|max:20',
            'rules.*.type'                => ['required', Rule::in(ContactList::RULE_TYPES)],
            'rules.*.negate'              => 'sometimes|boolean',
            'rules.*.months'              => 'sometimes|nullable|integer|min:1|max:240',
            'rules.*.items'               => 'sometimes|array|max:50',
            'rules.*.items.*.kind'        => 'required|in:product,group',
            'rules.*.items.*.id'          => 'required|integer',
            'rules.*.items.*.name'        => 'sometimes|nullable|string|max:255',
            'rules.*.min'                 => 'sometimes|nullable|numeric',
            'rules.*.max'                 => 'sometimes|nullable|numeric',
            'rules.*.zip'                 => 'sometimes|nullable|string|max:500',
            'rules.*.countries'           => 'sometimes|array',
            'rules.*.countries.*'         => 'string|size:2',
            'rules.*.status'              => ['sometimes', Rule::in(ContactList::STATUSES)],
        ];
    }
}
