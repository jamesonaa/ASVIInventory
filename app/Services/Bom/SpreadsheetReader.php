<?php

namespace App\Services\Bom;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the first worksheet of an .xlsx file, or a .csv file, into plain rows.
 *
 * Kept deliberately small (no extra Composer package): it reads cell values only, not
 * formatting. Formulas give their last saved value, as Excel stores it in the file.
 * Old binary .xls files are not supported; Excel can save them as .xlsx.
 */
class SpreadsheetReader
{
    private const MAX_ROWS = 5000;

    private const MAX_COLUMNS = 40;

    /**
     * @return array{sheet: string, rows: array<int, array<int, string>>} Rows keyed by
     *                                                                    1-based row number, cells keyed by 0-based column.
     */
    public function read(string $path, string $extension): array
    {
        $sheets = $this->readSheets($path, $extension);
        $name = (string) array_key_first($sheets);

        return ['sheet' => $name, 'rows' => $sheets[$name]];
    }

    /**
     * Every worksheet (up to 20), in workbook order.
     *
     * @return array<string, array<int, array<int, string>>> Sheet name => rows.
     */
    public function readSheets(string $path, string $extension): array
    {
        return match (strtolower($extension)) {
            'xlsx', 'xlsm' => $this->readXlsx($path),
            'csv', 'txt' => ['CSV' => $this->readCsv($path)['rows']],
            'xls' => throw new RuntimeException('Old Excel files (.xls) cannot be read. In Excel, choose File › Save As › Excel Workbook (.xlsx), then upload that file.'),
            default => throw new RuntimeException('Please upload an Excel file (.xlsx) or a CSV file.'),
        };
    }

    /**
     * @return array<string, array<int, array<int, string>>>
     */
    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This file could not be opened as an Excel workbook (.xlsx).');
        }

        try {
            $workbook = $this->xml($zip, 'xl/workbook.xml');
            if ($workbook === null) {
                throw new RuntimeException('This file could not be opened as an Excel workbook (.xlsx).');
            }

            $workbook->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $sheets = $workbook->xpath('//m:sheets/m:sheet') ?: [];
            if ($sheets === []) {
                throw new RuntimeException('The workbook has no worksheets.');
            }

            $shared = $this->sharedStrings($zip);
            $result = [];
            foreach (array_slice($sheets, 0, 20) as $position => $entry) {
                $sheetName = (string) $entry['name'];
                $relId = (string) $entry->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $target = $this->sheetTarget($zip, $relId) ?? 'xl/worksheets/sheet'.($position + 1).'.xml';
                $sheet = $this->xml($zip, $target);
                if ($sheet !== null) {
                    $result[$sheetName !== '' ? $sheetName : 'Sheet'.($position + 1)] = $this->sheetRows($sheet, $shared);
                }
            }

            if ($result === []) {
                throw new RuntimeException('The worksheets could not be read.');
            }

            return $result;
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<int, string>  $shared
     * @return array<int, array<int, string>>
     */
    private function sheetRows(SimpleXMLElement $sheet, array $shared): array
    {
        $rows = [];
        $rowNumber = 0;
        foreach ($sheet->sheetData->row ?? [] as $row) {
            // Some programs leave out the row number; then rows simply follow each other.
            $rowNumber = isset($row['r']) ? (int) $row['r'] : $rowNumber + 1;
            if ($rowNumber < 1 || $rowNumber > self::MAX_ROWS) {
                continue;
            }
            $cells = [];
            $nextColumn = 0;
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                $column = $ref !== '' ? $this->columnIndex($ref) : $nextColumn;
                $nextColumn = $column + 1;
                if ($column >= self::MAX_COLUMNS) {
                    continue;
                }
                $value = $this->cellValue($cell, $shared);
                if ($value !== '') {
                    $cells[$column] = $value;
                }
            }
            if ($cells !== []) {
                ksort($cells);
                $rows[$rowNumber] = $cells;
            }
        }

        return $rows;
    }

    /**
     * @return array{sheet: string, rows: array<int, array<int, string>>}
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('The CSV file could not be opened.');
        }

        $first = (string) fgets($handle);
        rewind($handle);
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $rows = [];
        $number = 0;
        while (($data = fgetcsv($handle, 0, $delimiter, '"', '')) !== false && $number < self::MAX_ROWS) {
            $number++;
            $cells = [];
            foreach (array_slice($data, 0, self::MAX_COLUMNS) as $i => $value) {
                $value = trim($this->toUtf8((string) $value));
                if ($number === 1 && $i === 0) {
                    $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
                }
                if ($value !== '') {
                    $cells[$i] = $value;
                }
            }
            if ($cells !== []) {
                $rows[$number] = $cells;
            }
        }
        fclose($handle);

        return ['sheet' => 'CSV', 'rows' => $rows];
    }

    private function toUtf8(string $value): string
    {
        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }

    private function xml(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        if ($content === false || $content === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $xml === false ? null : $xml;
    }

    private function sheetTarget(ZipArchive $zip, string $relId): ?string
    {
        $rels = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
        if ($rels === null || $relId === '') {
            return null;
        }

        foreach ($rels->Relationship as $rel) {
            if ((string) $rel['Id'] === $relId) {
                $target = ltrim((string) $rel['Target'], '/');

                return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
            }
        }

        return null;
    }

    /**
     * @return array<int, string>
     */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $this->xml($zip, 'xl/sharedStrings.xml');
        if ($xml === null) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $si) {
            $strings[] = $this->richText($si);
        }

        return $strings;
    }

    private function richText(SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';
        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /**
     * @param  array<int, string>  $shared
     */
    private function cellValue(SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) $cell['t'];

        $value = match ($type) {
            's' => $shared[(int) $cell->v] ?? '',
            'inlineStr' => isset($cell->is) ? $this->richText($cell->is) : '',
            'b' => ((string) $cell->v) === '1' ? 'TRUE' : 'FALSE',
            default => (string) $cell->v,
        };

        if ($type === '' || $type === 'n') {
            $value = $this->tidyNumber($value);
        }

        return trim(str_replace(["\r\n", "\r"], "\n", $value));
    }

    /** Excel stores 2.4 as 2.3999999999999999; show what the person typed. */
    private function tidyNumber(string $value): string
    {
        if ($value === '' || ! is_numeric($value)) {
            return $value;
        }

        $number = (float) $value;
        if (floor($number) === $number && abs($number) < 1e15) {
            return (string) (int) $number;
        }

        return rtrim(rtrim(sprintf('%.10F', round($number, 10)), '0'), '.');
    }

    private function columnIndex(string $reference): int
    {
        $letters = strtoupper((string) preg_replace('/\d+/', '', $reference));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }
}
