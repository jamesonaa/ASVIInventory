<?php

namespace App\Services\Ledger;

use RuntimeException;

/**
 * Reads a text export of the ledger: each tab starts with a "## Sheet name: <Tab>" line,
 * followed by that tab's rows as CSV. Used for tests and offline imports.
 */
class ExportFileLedgerSource implements LedgerSource
{
    public function __construct(private readonly string $path)
    {
    }

    public function fetch(): array
    {
        if (! is_file($this->path) || ! is_readable($this->path)) {
            throw new RuntimeException("Ledger export file not found: {$this->path}");
        }

        $content = (string) file_get_contents($this->path);
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $content = str_replace(["\r\n", "\r"], "\n", $content);

        $parts = preg_split('/^## Sheet name: (.+)$/m', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        $tabs = [];

        for ($i = 1; $i < count($parts); $i += 2) {
            $tabs[trim($parts[$i])] = $this->parseCsv(ltrim($parts[$i + 1] ?? '', "\n"));
        }

        if ($tabs === []) {
            throw new RuntimeException('No "## Sheet name:" sections found in the ledger export file.');
        }

        return $tabs;
    }

    /**
     * @return list<list<string>>
     */
    private function parseCsv(string $block): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $block);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = ($row === [null]) ? [] : array_map(fn ($c) => (string) $c, $row);
        }
        fclose($stream);

        while ($rows !== [] && end($rows) === []) {
            array_pop($rows);
        }

        return $rows;
    }
}
