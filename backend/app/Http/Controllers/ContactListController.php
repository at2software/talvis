<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContactListRequest;
use App\Models\ContactList;
use App\Models\File;
use App\Services\LabelSheetRenderer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContactListController extends Controller {
    private const CSV_COLUMNS = [
        'company_name'    => 'Firma',
        'customer_number' => 'Kundennummer',
        'salutation'      => 'Anrede',
        'first_name'      => 'Vorname',
        'last_name'       => 'Nachname',
        'email'           => 'E-Mail',
        'street'          => 'Straße',
        'extended'        => 'Adresszusatz',
        'zip'             => 'PLZ',
        'city'            => 'Ort',
        'country'         => 'Land',
        'language'        => 'Sprache',
    ];

    public function index() {
        return ContactList::orderBy('name')->get();
    }
    public function show(ContactList $contactList) {
        return $contactList;
    }
    public function store(ContactListRequest $request) {
        return ContactList::create([...$request->validated(), 'created_by_id' => $request->user()->id]);
    }
    public function update(ContactListRequest $request, ContactList $contactList) {
        $contactList->update($request->validated());
        return $contactList;
    }
    public function destroy(ContactList $contactList) {
        $contactList->delete();
        return $contactList;
    }
    public function indexRecipients(ContactList $contactList) {
        return $contactList->resolve(true)->map(fn ($_) => ContactList::recipientData($_))->values();
    }
    public function storeMember(Request $request, ContactList $contactList) {
        $data = $request->validate([
            'company_id'         => 'required|integer|exists:companies,id',
            'company_contact_id' => ['nullable', 'integer', Rule::exists('company_contacts', 'id')->where('company_id', $request->input('company_id'))],
            'is_excluded'        => 'required|boolean',
        ]);
        return $contactList->setMember($data['company_id'], $data['company_contact_id'] ?? null, $data['is_excluded']);
    }
    public function destroyMember(Request $request, ContactList $contactList) {
        $data = $request->validate([
            'company_id'         => 'required|integer',
            'company_contact_id' => 'nullable|integer',
        ]);
        $contactList->removeMember($data['company_id'], $data['company_contact_id'] ?? null);
        return $contactList;
    }
    public function indexLabelSheets() {
        return LabelSheetRenderer::sheets();
    }
    public function export(Request $request, ContactList $contactList) {
        $emailOnly = $request->boolean('email_only');
        $rows      = $contactList->resolve()->map(fn ($_) => ContactList::recipientData($_))
            ->reject(fn ($_) => $emailOnly ? $_['suppression'] !== null : $_['is_suppressed']);
        if ($emailOnly) {
            $rows = $rows->filter(fn ($_) => $_['email'] !== '')->unique(fn ($_) => mb_strtolower($_['email']));
        }
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_values(self::CSV_COLUMNS), ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($key) => self::csvSafe((string)$row[$key]), array_keys(self::CSV_COLUMNS)), ';', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        $filename = File::filename_safe($contactList->name).'.csv';
        return response($csv)->withHeaders(File::headers($filename, 'text/csv; charset=UTF-8'));
    }
    private static function csvSafe(string $value): string {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
    public function labels(Request $request, ContactList $contactList, LabelSheetRenderer $renderer) {
        $sheets = LabelSheetRenderer::sheets();
        $data   = $request->validate([
            'sheet'          => ['required', 'string', Rule::in([...array_keys($sheets), 'custom'])],
            'start'          => 'sometimes|integer|min:1|max:200',
            'outline'        => 'sometimes|boolean',
            'offset_x'       => 'sometimes|numeric|between:-20,20',
            'offset_y'       => 'sometimes|numeric|between:-20,20',
            'custom'         => 'required_if:sheet,custom|array',
            'custom.cols'    => 'required_if:sheet,custom|integer|min:1|max:10',
            'custom.rows'    => 'required_if:sheet,custom|integer|min:1|max:30',
            'custom.width'   => 'required_if:sheet,custom|numeric|min:10|max:210',
            'custom.height'  => 'required_if:sheet,custom|numeric|min:10|max:297',
            'custom.top'     => 'required_if:sheet,custom|numeric|min:0|max:200',
            'custom.left'    => 'required_if:sheet,custom|numeric|min:0|max:200',
            'custom.h_pitch' => 'required_if:sheet,custom|numeric|min:10|max:210',
            'custom.v_pitch' => 'required_if:sheet,custom|numeric|min:10|max:297',
        ]);
        $sheet  = $data['sheet'] === 'custom' ? $data['custom'] : $sheets[$data['sheet']];
        $labels = $contactList->resolve()
            ->map(fn ($_) => ContactList::recipientData($_))
            ->reject(fn ($_) => $_['is_suppressed'])
            ->map(fn ($_) => $_['address'])
            ->filter()
            ->values()
            ->all();
        $pdf = $renderer->render($sheet, $labels, (int)($data['start'] ?? 1), (bool)($data['outline'] ?? false), (float)($data['offset_x'] ?? 0), (float)($data['offset_y'] ?? 0));
        return File::streamPdf($pdf, File::filename_safe($contactList->name.' - Etiketten').'.pdf');
    }
}
