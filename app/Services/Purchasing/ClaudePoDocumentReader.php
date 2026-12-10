<?php

namespace App\Services\Purchasing;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Facades\Log;

/**
 * Reads a PO photo or PDF with Claude and returns the form fields as JSON (structured output),
 * with each item line matched to an ASVI code from the Item List when Claude is confident.
 */
class ClaudePoDocumentReader implements PoDocumentReader
{
    public function __construct(
        #[\SensitiveParameter] private readonly ?string $apiKey,
        private readonly string $model = 'claude-opus-5-5',
        private readonly int $timeoutSeconds = 120,
    ) {}

    public function isConfigured(): bool
    {
        return is_string($this->apiKey) && trim($this->apiKey) !== '';
    }

    public function read(string $bytes, string $mimeType, string $catalog): array
    {
        if (! $this->isConfigured()) {
            throw new PoScanException('Scanning is not set up yet. Ask the admin to add the Anthropic API key (ANTHROPIC_API_KEY) to the app settings.');
        }

        $file = $mimeType === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'mediaType' => 'application/pdf', 'data' => base64_encode($bytes)]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => $mimeType, 'data' => base64_encode($bytes)]];

        $client = new Client(apiKey: trim((string) $this->apiKey), requestOptions: ['timeout' => (float) $this->timeoutSeconds, 'maxRetries' => 1]);

        try {
            $message = $client->messages->create(
                model: $this->model,
                maxTokens: 16000,
                system: [
                    ['type' => 'text', 'text' => self::instructions()],
                    // The catalog rarely changes, so it is cached between scans.
                    ['type' => 'text', 'text' => "ASVI Item List (CODE | name | unit):\n".$catalog, 'cacheControl' => ['type' => 'ephemeral']],
                ],
                messages: [[
                    'role' => 'user',
                    'content' => [
                        $file,
                        ['type' => 'text', 'text' => 'Read this purchase order and fill in the fields.'],
                    ],
                ]],
                outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::schema()]],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new PoScanException('The Anthropic API key in the app settings was not accepted. Ask the admin to check ANTHROPIC_API_KEY.');
        } catch (RateLimitException) {
            throw new PoScanException('Too many scans at once. Wait a minute and try again.');
        } catch (BadRequestException $e) {
            Log::warning('PO scan rejected', ['error' => $e->getMessage()]);
            throw new PoScanException('This file could not be read. Try a clearer photo, or a PDF under 30 pages.');
        } catch (APIStatusException $e) {
            Log::warning('PO scan failed', ['error' => $e->getMessage()]);
            throw new PoScanException('The reading service had a problem. Try again in a minute.');
        } catch (APIConnectionException) {
            throw new PoScanException('Could not reach the reading service. Check the internet connection and try again.');
        }

        if ($message->stopReason === 'refusal') {
            throw new PoScanException('This document could not be read automatically. Please type the details in.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new PoScanException('The PO is too long to read in one go. Please type the details in, or scan fewer pages.');
        }

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }

        throw new PoScanException('The document was read but no details came back. Try a clearer photo.');
    }

    public static function instructions(): string
    {
        return <<<'TXT'
You read purchase orders (POs) for Apollo Solar Ventures Inc. (ASVI), a solar installer in the Philippines, and fill in their PO entry form.
The document is usually ASVI's own form "ASVI-PO-01" (tracking details, items table, receiving record, signatures), but it may be a supplier quotation, another company's PO, a photo of a printout or a handwritten copy.

Fill each field only with what the document actually shows. Use null when a field is blank, missing or unreadable; never guess or invent values.
- Dates: YYYY-MM-DD. Dates in the Philippines are usually written month/day/year.
- po_number, job_order_no, pr_no, quotation_no, cheque_no: copy exactly as printed.
- supplier_contact_mobile: digits, spaces, + and - only.
- payment_terms: as written (e.g. "30 days", "COD", "50% down, 50% on delivery").
- approved_by_name: the printed name under "Approved by", if any. prepared_by_name likewise.
- Amounts: numbers only, no currency symbol or thousands separators.
- lines: one entry per item row that has content, top to bottom; skip empty numbered rows and the total row.
  description: the item text as written. quantity: qty ordered. unit_price: price per unit in PHP.
  item_code: the ASVI code from the Item List below that is clearly the same product (same type and the same key specs such as wattage, size, model). If none is clearly the same, use null; a near miss is worse than null.
- total_amount: the TOTAL PO AMOUNT as printed, or null.
- notes_for_checker: short plain-English notes for the staff member checking the form: anything hard to read, values that disagree (for example line amounts that don't add up to the total), or pages that seem missing. Empty string if none.
Ignore the receiving record and delivery columns; they are filled in later.
TXT;
    }

    /** JSON schema of the reply (structured output). */
    public static function schema(): array
    {
        $str = ['type' => ['string', 'null']];
        $num = ['type' => ['number', 'null']];
        $fields = [
            'po_number' => $str, 'job_order_no' => $str, 'pr_no' => $str, 'order_date' => $str,
            'supplier_name' => $str, 'supplier_contact_person' => $str, 'supplier_contact_mobile' => $str, 'supplier_address' => $str,
            'quotation_no' => $str, 'quotation_date' => $str, 'deliver_to' => $str, 'expected_date' => $str,
            'payment_terms' => $str, 'cheque_no' => $str, 'cheque_date' => $str, 'site_contact' => $str,
            'prepared_by_name' => $str, 'approved_by_name' => $str, 'total_amount' => $num,
            'lines' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['description' => ['type' => 'string'], 'item_code' => $str, 'quantity' => $num, 'unit_price' => $num],
                    'required' => ['description', 'item_code', 'quantity', 'unit_price'],
                    'additionalProperties' => false,
                ],
            ],
            'notes_for_checker' => ['type' => 'string'],
        ];

        return ['type' => 'object', 'properties' => $fields, 'required' => array_keys($fields), 'additionalProperties' => false];
    }
}
