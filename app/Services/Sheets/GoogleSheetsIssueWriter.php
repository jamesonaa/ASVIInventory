<?php

namespace App\Services\Sheets;

/**
 * Writes rows into the "Issued" tab. It has the same layout as Deliveries:
 * A Date, B Item (pick from list), C Item Code (formula), D Unit (formula),
 * E Qty Issued, F Project, G MRS / Ref No., H Issued To, I Remarks.
 */
class GoogleSheetsIssueWriter extends GoogleSheetsDeliveryWriter implements IssueWriter
{
    public const TAB = 'Issued';

    public function append(array $rows): string
    {
        return parent::append(array_map(fn (array $r) => [
            'date' => $r['date'],
            'item_label' => $r['item_label'],
            'quantity' => $r['quantity'],
            'supplier' => $r['project'],
            'reference' => $r['reference'],
            'received_by' => $r['issued_to'],
            'remarks' => $r['remarks'] ?? '',
        ], $rows));
    }
}
