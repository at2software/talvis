<?php

namespace App\Models;

class ContactListMember extends BaseModel {
    protected $fillable = ['contact_list_id', 'company_id', 'company_contact_id', 'is_excluded'];
    protected $appends  = ['class'];

    protected function casts(): array {
        return ['is_excluded' => 'boolean'];
    }
    public function contactList() {
        return $this->belongsTo(ContactList::class);
    }
    public function company() {
        return $this->belongsTo(Company::class);
    }
    public function companyContact() {
        return $this->belongsTo(CompanyContact::class);
    }
    public function key(): string {
        return ContactList::recipientKey($this->company_id, $this->company_contact_id);
    }
}
