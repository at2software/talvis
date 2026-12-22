<?php

$variants = fn (string $deFormal, string $deInformal, string $en) => [
    ['language' => 'de', 'formality' => 'formal', 'text' => $deFormal],
    ['language' => 'de', 'formality' => 'informal', 'text' => $deInformal],
    ['language' => 'en', 'formality' => 'formal', 'text' => $en],
    ['language' => 'en', 'formality' => 'informal', 'text' => $en],
];

$gap       = '<p>&nbsp;</p>';
$greeting  = '<p>[salutationLine],</p>'.$gap;
$closingDe = $gap.'<p>Mit freundlichen Grüßen</p>';
$closingDu = $gap.'<p>Viele Grüße</p>';
$closingEn = $gap.'<p>Kind regards</p>';

return [
    'INVOICE_PREFIX' => $variants(
        $greeting.'<p>vielen Dank für Ihren Auftrag. Für unsere Leistungen berechnen wir Ihnen:</p>'.$gap,
        $greeting.'<p>vielen Dank für deinen Auftrag. Für unsere Leistungen berechnen wir dir:</p>'.$gap,
        $greeting.'<p>Thank you for your order. We charge the following for our services:</p>'.$gap,
    ),
    'INVOICE_SUFFIX' => $variants(
        $gap.'<p>Der Rechnungsbetrag ist ohne Abzug bis zum [day+due] fällig.</p>'.$closingDe,
        $gap.'<p>Der Rechnungsbetrag ist ohne Abzug bis zum [day+due] fällig.</p>'.$closingDu,
        $gap.'<p>The invoice amount is due in full by [day+due].</p>'.$closingEn,
    ),
    'INVOICE_CANCEL_PREFIX' => $variants(
        $greeting.'<p>hiermit stornieren wir unsere Rechnung [invoice_name] vom [invoice_date]:</p>'.$gap,
        $greeting.'<p>hiermit stornieren wir unsere Rechnung [invoice_name] vom [invoice_date]:</p>'.$gap,
        $greeting.'<p>We hereby cancel our invoice [invoice_name] dated [invoice_date]:</p>'.$gap,
    ),
    'INVOICE_CANCEL_SUFFIX' => $variants(
        $gap.'<p>Falls Sie die Rechnung bereits bezahlt haben, erstatten wir Ihnen den Betrag.</p>'.$closingDe,
        $gap.'<p>Falls du die Rechnung bereits bezahlt hast, erstatten wir dir den Betrag.</p>'.$closingDu,
        $gap.'<p>If you have already paid the invoice, we will refund the amount.</p>'.$closingEn,
    ),
    'INVOICE_M1_PREFIX' => $variants(
        $greeting.'<p>sicher haben Sie es nur übersehen: Zu der folgenden Rechnung konnten wir noch keinen Zahlungseingang feststellen.</p>'.$gap,
        $greeting.'<p>sicher hast du es nur übersehen: Zu der folgenden Rechnung konnten wir noch keinen Zahlungseingang feststellen.</p>'.$gap,
        $greeting.'<p>This may have slipped your attention: we have not yet received payment for the following invoice.</p>'.$gap,
    ),
    'INVOICE_M1_SUFFIX' => $variants(
        $gap.'<p>Bitte begleichen Sie den Betrag bis zum [day+due]. Zahlungseingänge sind bis zum [dayNow] berücksichtigt. Haben Sie inzwischen bezahlt, betrachten Sie dieses Schreiben bitte als gegenstandslos.</p>'.$closingDe,
        $gap.'<p>Bitte begleiche den Betrag bis zum [day+due]. Zahlungseingänge sind bis zum [dayNow] berücksichtigt. Hast du inzwischen bezahlt, betrachte dieses Schreiben bitte als gegenstandslos.</p>'.$closingDu,
        $gap.'<p>Please settle the amount by [day+due]. Payments received up to [dayNow] have been taken into account. If you have paid in the meantime, please disregard this letter.</p>'.$closingEn,
    ),
    'INVOICE_M2_PREFIX' => $variants(
        $greeting.'<p>trotz unserer Zahlungserinnerung ist die folgende Rechnung weiterhin offen.</p>'.$gap,
        $greeting.'<p>trotz unserer Zahlungserinnerung ist die folgende Rechnung weiterhin offen.</p>'.$gap,
        $greeting.'<p>Despite our previous reminder, the following invoice is still outstanding.</p>'.$gap,
    ),
    'INVOICE_M2_SUFFIX' => $variants(
        $gap.'<p>Bitte zahlen Sie den ausstehenden Betrag bis spätestens zum [day+due]. Zahlungseingänge sind bis zum [dayNow] berücksichtigt.</p>'.$closingDe,
        $gap.'<p>Bitte zahle den ausstehenden Betrag bis spätestens zum [day+due]. Zahlungseingänge sind bis zum [dayNow] berücksichtigt.</p>'.$closingDu,
        $gap.'<p>Please pay the outstanding amount by [day+due] at the latest. Payments received up to [dayNow] have been taken into account.</p>'.$closingEn,
    ),
    'PROJECT_PREFIX' => $variants(
        $greeting.'<p>vielen Dank für Ihre Anfrage. Gerne bieten wir Ihnen folgende Leistungen an:</p>'.$gap,
        $greeting.'<p>vielen Dank für deine Anfrage. Gerne bieten wir dir folgende Leistungen an:</p>'.$gap,
        $greeting.'<p>Thank you for your enquiry. We are pleased to offer you the following services:</p>'.$gap,
    ),
    'PROJECT_SUFFIX' => $variants(
        $gap.'<p>Dieses Angebot ist bis zum [quote-valid-until] gültig. Bei Fragen melden Sie sich gerne.</p>'.$closingDe,
        $gap.'<p>Dieses Angebot ist bis zum [quote-valid-until] gültig. Bei Fragen melde dich gerne.</p>'.$closingDu,
        $gap.'<p>This quote is valid until [quote-valid-until]. Please get in touch if you have any questions.</p>'.$closingEn,
    ),
];
