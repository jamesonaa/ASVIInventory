<?php

namespace App\Services\Purchasing;

/**
 * Reads a photo or PDF of a Purchase Order and returns the details found on it.
 */
interface PoDocumentReader
{
    public function isConfigured(): bool;

    /**
     * @param  string  $bytes  raw file contents
     * @param  string  $mimeType  image/jpeg, image/png, image/webp, image/gif or application/pdf
     * @param  string  $catalog  one item per line: "CODE | name | unit"
     * @return array<string, mixed> the fields of the PO_FIELDS schema (see ClaudePoDocumentReader::schema())
     *
     * @throws PoScanException when the document can't be read
     */
    public function read(string $bytes, string $mimeType, string $catalog): array;
}
