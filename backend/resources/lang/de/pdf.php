<?php

return [
    // Info block
    'project'         => 'Projekt',
    'quote_number'    => 'Angebots-Nr.',
    'valid_until'     => 'Gültig bis',
    'contact_person'  => 'Ansprechpartner',
    'phone'           => 'Tel',
    'email'           => 'E-Mail',
    'customer_number' => 'Kundennummer',
    'service_date'    => 'Leistungsdatum',
    'service_period'  => 'Leistungszeitraum',

    // Invoice/Quote table headers
    'description' => 'Beschreibung',
    'price'       => 'Preis',
    'qty'         => 'Menge',
    'total'       => 'Gesamt',

    // Footer values
    'quote_optional_items_note' => '() optionale Positionen sind nicht im Gesamtpreis enthalten, sofern sie nicht ausdrücklich ausgewählt wurden.',
    'net_value'                 => 'Nettowert',
    'gross_value'               => 'Bruttowert',
    'total_amount'              => 'Gesamtbetrag',

    // VAT handling
    'vat_on_net'         => ':rate% MwSt. auf Nettopreisartikel',
    'vat_in_gross'       => ':rate% MwSt. in Bruttopreisartikel',
    'vat_reverse_charge' => 'Steuerschuldnerschaft des Leistungsempfängers (Reverse Charge, Art. 196 MwStSystRL)',
    'our_vat_id'         => 'Unsere USt-IdNr.:',
    'your_vat_id'        => 'Ihre USt-IdNr.:',
    'vat_not_taxable'    => 'Nicht im Inland steuerbare Leistung (Leistungsort beim Empfänger gemäß §3a Abs. 2 UStG)',
    'vat_small_business' => 'Steuerfreier Umsatz nach § 19 Abs. 1 UStG (Steuerbefreiung für Kleinunternehmer)',

    // Discount
    'including_discount' => 'Inklusive :percent % Rabatt',

    // Recurring items
    'daily_recurring'     => 'Tägliche Wiederholung',
    'weekly_recurring'    => 'Wöchentliche Wiederholung',
    'monthly_recurring'   => 'Monatliche Wiederholung',
    'quarterly_recurring' => 'Quartalsmäßige Wiederholung',
    'yearly_recurring'    => 'Jährliche Wiederholung',

    // Letterhead
    'web'             => 'Web',
    'fax'             => 'Fax',
    'register_number' => 'Handelsregister',
    'company_owners'  => 'Geschäftsführer',
    'company_owner'   => 'Inhaber',
    'vat_id'          => 'USt-IdNr.',
    'tax_id'          => 'Steuernummer',

    // Page counter
    'page'    => 'Seite',
    'page_of' => 'von',

    // Acceptance block
    'acceptance_title' => 'Angebotsannahme',
    'acceptance_hint'  => 'Mit Ihrer Unterschrift erteilen Sie uns den Auftrag zu den vorstehenden Konditionen.',
    'place_date'       => 'Ort, Datum',
    'signature'        => 'Unterschrift / Stempel',

    // Document titles
    'quote'                => 'Angebot',
    'draft_invoice'        => 'Rechnungsentwurf',
    'cancellation_invoice' => 'Stornorechnung',
    'invoice'              => 'Rechnung',
    'quote_preview'        => 'Angebotsvorschau',

    'greeting' => [
        'formal' => [
            'M'       => 'Sehr geehrter Herr :name',
            'F'       => 'Sehr geehrte Frau :name',
            'unknown' => 'Guten Tag :name',
            'none'    => 'Sehr geehrte Damen und Herren',
        ],
        'informal' => [
            'M'       => 'Lieber :name',
            'F'       => 'Liebe :name',
            'unknown' => 'Hallo :name',
            'none'    => 'Hallo',
        ],
    ],
];
