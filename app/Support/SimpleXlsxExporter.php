<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

class SimpleXlsxExporter
{
    /**
     * Build an OOXML (.xlsx) file in a temporary path and return its path.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     * @param  array<int, int>  $currencyColumns  Zero-based column indexes formatted with #,##0
     */
    public function createFile(
        string $sheetName,
        string $title,
        string $subtitle,
        array $headers,
        array $rows,
        array $currencyColumns = [],
    ): string {
        $path = tempnam(sys_get_temp_dir(), 'wireshoes-xlsx-');

        if ($path === false) {
            throw new RuntimeException('Gagal membuat file sementara Excel.');
        }

        $zip = new ZipArchive;
        $opened = $zip->open($path, ZipArchive::OVERWRITE);

        if ($opened !== true) {
            @unlink($path);
            throw new RuntimeException('Gagal membuka arsip Excel.');
        }

        $safeSheetName = $this->sanitizeSheetName($sheetName);

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($safeSheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString(
            'xl/worksheets/sheet1.xml',
            $this->worksheetXml($title, $subtitle, $headers, $rows, $currencyColumns),
        );

        $zip->close();

        return $path;
    }

    private function sanitizeSheetName(string $name): string
    {
        $cleaned = preg_replace('/[\\\\\/\?\*\:\[\]]/', ' ', $name) ?? 'Laporan';
        $trimmed = trim($cleaned);

        if ($trimmed === '') {
            return 'Laporan';
        }

        return mb_substr($trimmed, 0, 31);
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            .' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="'.$this->escapeXml($sheetName).'" sheetId="1" r:id="rId1"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1">'
            .'<numFmt numFmtId="164" formatCode="#,##0"/>'
            .'</numFmts>'
            .'<fonts count="3">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="12"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1E293B"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFE2E8F0"/></left>'
            .'<right style="thin"><color rgb="FFE2E8F0"/></right>'
            .'<top style="thin"><color rgb="FFE2E8F0"/></top>'
            .'<bottom style="thin"><color rgb="FFE2E8F0"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     * @param  array<int, int>  $currencyColumns
     */
    private function worksheetXml(
        string $title,
        string $subtitle,
        array $headers,
        array $rows,
        array $currencyColumns,
    ): string {
        $columnCount = count($headers);
        $widths = [];

        for ($i = 0; $i < $columnCount; $i++) {
            $widths[$i] = mb_strlen($headers[$i]) + 4;
        }

        foreach ($rows as $row) {
            foreach ($row as $i => $value) {
                if (! isset($widths[$i])) {
                    continue;
                }

                $length = mb_strlen((string) ($value ?? '')) + 3;

                if ($length > $widths[$i]) {
                    $widths[$i] = $length;
                }
            }
        }

        $colsXml = '<cols>';

        foreach ($widths as $index => $width) {
            $clamped = max(12, min(42, $width));
            $colNum = $index + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$clamped.'" customWidth="1"/>';
        }

        $colsXml .= '</cols>';

        $sheetData = '<sheetData>';
        $sheetData .= $this->buildStringRow(1, [$title], 3);
        $sheetData .= $this->buildStringRow(2, [$subtitle], 0);
        $sheetData .= '<row r="3"/>';
        $sheetData .= $this->buildStringRow(4, $headers, 1);

        $currencyLookup = array_flip($currencyColumns);
        $rowNumber = 5;

        foreach ($rows as $row) {
            $sheetData .= '<row r="'.$rowNumber.'">';

            foreach ($row as $colIndex => $value) {
                $ref = $this->columnLetter($colIndex).$rowNumber;

                if (is_int($value) || is_float($value)) {
                    $styleAttr = isset($currencyLookup[$colIndex]) ? ' s="2"' : '';
                    $sheetData .= '<c r="'.$ref.'"'.$styleAttr.'><v>'.$value.'</v></c>';
                } else {
                    $text = $this->escapeXml((string) ($value ?? ''));
                    $sheetData .= '<c r="'.$ref.'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }

            $sheetData .= '</row>';
            $rowNumber++;
        }

        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetData
            .'</worksheet>';
    }

    /**
     * @param  array<int, string>  $values
     */
    private function buildStringRow(int $rowNumber, array $values, int $styleIndex): string
    {
        $styleAttr = $styleIndex > 0 ? ' s="'.$styleIndex.'"' : '';
        $xml = '<row r="'.$rowNumber.'">';

        foreach ($values as $colIndex => $value) {
            $ref = $this->columnLetter($colIndex).$rowNumber;
            $xml .= '<c r="'.$ref.'" t="inlineStr"'.$styleAttr.'><is><t xml:space="preserve">'
                .$this->escapeXml($value)
                .'</t></is></c>';
        }

        return $xml.'</row>';
    }

    private function columnLetter(int $zeroBasedIndex): string
    {
        $index = $zeroBasedIndex + 1;
        $letters = '';

        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $index = (int) (($index - 1) / 26);
        }

        return $letters;
    }

    private function escapeXml(string $value): string
    {
        // Strip characters disallowed in XML 1.0 (control chars except tab, LF, CR).
        $clean = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
