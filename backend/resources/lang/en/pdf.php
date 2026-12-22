<?php

return [
    // Info block
    'project'         => 'Project',
    'quote_number'    => 'Quote no.',
    'valid_until'     => 'Valid until',
    'contact_person'  => 'Contact',
    'phone'           => 'Phone',
    'email'           => 'Email',
    'customer_number' => 'Customer No.',
    'service_date'    => 'Date of supply',
    'service_period'  => 'Period of supply',

    // Invoice/Quote table headers
    'description' => 'Description',
    'price'       => 'Price',
    'qty'         => 'Qty',
    'total'       => 'Total',

    // Footer values
    'quote_optional_items_note' => '() optional items are not included in the total price unless explicitly selected.',
    'net_value'                 => 'Net Total',
    'gross_value'               => 'Gross Total',
    'total_amount'              => 'Total amount',

    // VAT handling
    'vat_on_net'         => ':rate% VAT on net price items',
    'vat_in_gross'       => ':rate% VAT in gross price items',
    'vat_reverse_charge' => 'Reverse charge: VAT is payable by the recipient (Art. 196 VAT Directive 2006/112/EC)',
    'our_vat_id'         => 'Our VAT ID:',
    'your_vat_id'        => 'Your VAT ID:',
    'vat_not_taxable'    => 'Not taxable in Germany: place of supply is with the recipient (§3a(2) UStG, German VAT Act)',
    'vat_small_business' => 'VAT exempt under the small business scheme, § 19 (1) UStG (German VAT Act)',

    // Discount
    'including_discount' => 'Including :percent% discount',

    // Recurring items
    'daily_recurring'     => 'Daily recurring',
    'weekly_recurring'    => 'Weekly recurring',
    'monthly_recurring'   => 'Monthly recurring',
    'quarterly_recurring' => 'Quarterly recurring',
    'yearly_recurring'    => 'Yearly recurring',

    // Letterhead
    'web'             => 'Web',
    'fax'             => 'Fax',
    'register_number' => 'Commercial register',
    'company_owners'  => 'Managing directors',
    'company_owner'   => 'Owner',
    'vat_id'          => 'VAT ID',
    'tax_id'          => 'Tax number',

    // Page counter
    'page'    => 'Page',
    'page_of' => 'of',

    // Acceptance block
    'acceptance_title' => 'Acceptance of quote',
    'acceptance_hint'  => 'By signing you place the order on the terms stated above.',
    'place_date'       => 'Place, date',
    'signature'        => 'Signature / stamp',

    // Document titles
    'quote'                => 'Quote',
    'draft_invoice'        => 'Draft Invoice',
    'cancellation_invoice' => 'Cancellation invoice',
    'invoice'              => 'Invoice',
    'quote_preview'        => 'Quote Preview',

    'greeting' => [
        'formal' => [
            'M'       => 'Dear Mr. :name',
            'F'       => 'Dear Mrs. :name',
            'unknown' => 'Dear :name',
            'none'    => 'Dear Sir or Madam',
        ],
        'informal' => [
            'M'       => 'Hi :name',
            'F'       => 'Hi :name',
            'unknown' => 'Hi :name',
            'none'    => 'Hello',
        ],
    ],
];
