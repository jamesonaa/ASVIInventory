<?php

namespace App\Services\Bom;

use RuntimeException;
use ZipArchive;

/**
 * Writes a small .xlsx workbook (several sheets, text and numbers, a fixed set of cell styles:
 * title, header, section and the four status fills). No extra Composer package needed.
 */
class XlsxWriter
{
    /** Style name => index into cellXfs in styles.xml below. */
    public const STYLES = [
        'default' => 0,
        'title' => 1,
        'subtitle' => 2,
        'header' => 3,
        'section' => 4,
        'cell' => 5,
        'in_stock' => 6,
        'partial' => 7,
        'out' => 8,
        'grey' => 9,
        'note' => 10,
        'bold' => 11,
    ];

    /** @var array<int, array{name: string, rows: array<int, array<int, array{0: mixed, 1?: string}|null>>, widths: array<int, float>, freeze: ?int}> */
    private array $sheets = [];

    /**
     * @param  array<int, array<int, array{0: mixed, 1?: string}|null>>  $rows  Each cell: [value, style name].
     * @param  array<int, float>  $widths  Column widths (characters), by 0-based column.
     */
    public function addSheet(string $name, array $rows, array $widths = [], ?int $freezeAfterRow = null): self
    {
        $name = mb_substr((string) preg_replace('/[\\\\\/?*\[\]:]/', ' ', $name), 0, 31) ?: 'Sheet'.(count($this->sheets) + 1);
        $this->sheets[] = ['name' => $name, 'rows' => $rows, 'widths' => $widths, 'freeze' => $freezeAfterRow];

        return $this;
    }

    public function save(string $path): void
    {
        if ($this->sheets === []) {
            throw new RuntimeException('The workbook has no sheets.');
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The export file could not be created.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels());
        $zip->addFromString('xl/styles.xml', $this->styles());
        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->sheetXml($sheet));
        }

        $zip->close();
    }

    private function contentTypes(): string
    {
        $sheets = '';
        foreach (array_keys($this->sheets) as $i) {
            $sheets .= '<Override PartName="/xl/worksheets/sheet'.($i + 1).'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$sheets.'</Types>';
    }

    private function workbook(): string
    {
        $sheets = '';
        foreach ($this->sheets as $i => $sheet) {
            $sheets .= '<sheet name="'.$this->esc($sheet['name']).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets></workbook>';
    }

    private function workbookRels(): string
    {
        $rels = '';
        foreach (array_keys($this->sheets) as $i) {
            $rels .= '<Relationship Id="rId'.($i + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.($i + 1).'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.(count($this->sheets) + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
    }

    private function styles(): string
    {
        $fill = fn (string $rgb) => '<fill><patternFill patternType="solid"><fgColor rgb="FF'.$rgb.'"/><bgColor indexed="64"/></patternFill></fill>';
        $thin = '<border><left style="thin"><color rgb="FFBFBFBF"/></left><right style="thin"><color rgb="FFBFBFBF"/></right>'
            .'<top style="thin"><color rgb="FFBFBFBF"/></top><bottom style="thin"><color rgb="FFBFBFBF"/></bottom><diagonal/></border>';
        $wrap = '<alignment vertical="top" wrapText="1"/>';

        // fonts: 0 normal, 1 bold, 2 title, 3 header (bold white), 4 italic grey
        // fills: 0 none, 1 gray125 (required), 2 navy, 3 section blue, 4 green, 5 amber, 6 red, 7 grey
        // xfs follow self::STYLES.
        $xf = fn (int $font, int $fill, int $border, string $align = '') => '<xf numFmtId="0" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" xfId="0"'
            .($font ? ' applyFont="1"' : '').($fill ? ' applyFill="1"' : '').($border ? ' applyBorder="1"' : '')
            .($align !== '' ? ' applyAlignment="1">'.$align.'</xf>' : '/>');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="5">'
            .'<font><sz val="11"/><name val="Times New Roman"/><family val="1"/></font>'
            .'<font><b/><sz val="11"/><name val="Times New Roman"/><family val="1"/></font>'
            .'<font><b/><sz val="14"/><color rgb="FF0B2D50"/><name val="Times New Roman"/><family val="1"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Times New Roman"/><family val="1"/></font>'
            .'<font><i/><sz val="10"/><color rgb="FF595959"/><name val="Times New Roman"/><family val="1"/></font>'
            .'</fonts>'
            .'<fills count="8"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .$fill('0B2D50').$fill('D9E1F2').$fill('C6EFCE').$fill('FFEB9C').$fill('FFC7CE').$fill('E7E6E6').'</fills>'
            .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'.$thin.'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="12">'
            .$xf(0, 0, 0)
            .$xf(2, 0, 0)
            .$xf(1, 0, 0)
            .$xf(3, 2, 1, '<alignment vertical="center" wrapText="1"/>')
            .$xf(1, 3, 1)
            .$xf(0, 0, 1, $wrap)
            .$xf(0, 4, 1, $wrap)
            .$xf(0, 5, 1, $wrap)
            .$xf(0, 6, 1, $wrap)
            .$xf(0, 7, 1, $wrap)
            .$xf(4, 0, 0)
            .$xf(1, 0, 1, $wrap)
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /**
     * @param  array{name: string, rows: array<int, array<int, array{0: mixed, 1?: string}|null>>, widths: array<int, float>, freeze: ?int}  $sheet
     */
    private function sheetXml(array $sheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';

        if ($sheet['freeze'] !== null) {
            $top = $sheet['freeze'] + 1;
            $xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$sheet['freeze'].'" topLeftCell="A'.$top.'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        }

        if ($sheet['widths'] !== []) {
            $xml .= '<cols>';
            foreach ($sheet['widths'] as $column => $width) {
                $n = $column + 1;
                $xml .= '<col min="'.$n.'" max="'.$n.'" width="'.round($width, 2).'" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }

        $xml .= '<sheetData>';
        foreach (array_values($sheet['rows']) as $r => $cells) {
            $rowNumber = $r + 1;
            $xml .= '<row r="'.$rowNumber.'">';
            foreach ($cells as $c => $cell) {
                if ($cell === null) {
                    continue;
                }
                $value = $cell[0] ?? null;
                $style = self::STYLES[$cell[1] ?? 'default'] ?? 0;
                $ref = $this->columnLetter($c).$rowNumber;
                $s = $style ? ' s="'.$style.'"' : '';

                if ($value === null || $value === '') {
                    $xml .= $style ? '<c r="'.$ref.'"'.$s.'/>' : '';
                } elseif (is_int($value) || is_float($value)) {
                    $xml .= '<c r="'.$ref.'"'.$s.'><v>'.$this->number($value).'</v></c>';
                } else {
                    $text = (string) $value;
                    // Keep a leading "=" as text, never a formula.
                    $xml .= '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.$this->esc($text).'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData><pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
    }

    private function number(int|float $value): string
    {
        if (is_int($value) || floor($value) === $value) {
            return (string) (int) $value;
        }

        return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    }

    private function columnLetter(int $index): string
    {
        $letters = '';
        $index++;
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $index = intdiv($index - 1, 26);
        }

        return $letters;
    }

    private function esc(string $text): string
    {
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
