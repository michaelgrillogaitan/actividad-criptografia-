<?php
/**
 * XlsxWriter — genera archivos .xlsx reales usando ZipArchive nativo de PHP.
 * Soporta múltiples hojas. No requiere dependencias externas.
 *
 * Uso:
 *   $xlsx = new XlsxWriter();
 *   $xlsx->addSheet('Hoja 1');
 *   $xlsx->setColumnTypes(['string','string','number','currency','currency']);
 *   $xlsx->addRow(['Encabezado A', 'B', 10, 150000.0, 155000.0], bold: true);
 *   $xlsx->addRow(['Dato 1', 'admin', 5, 50000.0, 51000.0]);
 *   $xlsx->addSheet('Hoja 2');
 *   $xlsx->addRow([...]);
 *   $xlsx->download('reporte.xlsx');
 */
class XlsxWriter {
    private array $sheets        = [];
    private int   $currentSheet  = -1;
    private array $strings       = [];
    private array $stringIndex   = [];

    public function addSheet(string $name): void {
        $this->sheets[]      = ['name' => $name, 'colTypes' => [], 'rows' => []];
        $this->currentSheet  = count($this->sheets) - 1;
    }

    public function setColumnTypes(array $types): void {
        if ($this->currentSheet < 0) $this->addSheet('Hoja1');
        $this->sheets[$this->currentSheet]['colTypes'] = $types;
    }

    public function addRow(array $values, bool $bold = false): void {
        if ($this->currentSheet < 0) $this->addSheet('Hoja1');
        $this->sheets[$this->currentSheet]['rows'][] = ['values' => $values, 'bold' => $bold];
        foreach ($values as $v) {
            if (is_string($v) && !isset($this->stringIndex[$v])) {
                $this->stringIndex[$v] = count($this->strings);
                $this->strings[]       = $v;
            }
        }
    }

    public function download(string $filename): void {
        $content = $this->build();
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        header('Pragma: no-cache');
        echo $content;
        exit;
    }

    private function build(): string {
        if (empty($this->sheets)) $this->addSheet('Hoja1');

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx_');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);

        $zip->addFromString('[Content_Types].xml',        $this->xmlContentTypes());
        $zip->addFromString('_rels/.rels',                $this->xmlRels());
        $zip->addFromString('xl/workbook.xml',            $this->xmlWorkbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->xmlWorkbookRels());
        $zip->addFromString('xl/sharedStrings.xml',       $this->xmlSharedStrings());
        $zip->addFromString('xl/styles.xml',              $this->xmlStyles());

        foreach ($this->sheets as $i => $sheet) {
            $zip->addFromString(
                'xl/worksheets/sheet' . ($i + 1) . '.xml',
                $this->xmlSheet($sheet)
            );
        }

        $zip->close();
        $content = file_get_contents($tmp);
        unlink($tmp);
        return $content;
    }

    private function colLetter(int $zeroIdx): string {
        $n      = $zeroIdx + 1;
        $letter = '';
        while ($n > 0) {
            $n--;
            $letter = chr(65 + ($n % 26)) . $letter;
            $n      = intdiv($n, 26);
        }
        return $letter;
    }

    private function xmlSheet(array $sheet): string {
        $sheetRows = '';
        foreach ($sheet['rows'] as $ri => $row) {
            $rowNum = $ri + 1;
            $bold   = $row['bold'];
            $rowXml = '';

            foreach ($row['values'] as $ci => $v) {
                $ref  = $this->colLetter($ci) . $rowNum;
                $type = $sheet['colTypes'][$ci] ?? 'string';

                if (is_string($v)) {
                    $sIdx    = $this->stringIndex[$v] ?? 0;
                    $style   = $bold ? ' s="1"' : '';
                    $rowXml .= "<c r=\"{$ref}\"{$style} t=\"s\"><v>{$sIdx}</v></c>";
                } elseif ($type === 'currency') {
                    $style   = $bold ? ' s="3"' : ' s="2"';
                    $rowXml .= "<c r=\"{$ref}\"{$style}><v>" . (float)$v . '</v></c>';
                } else {
                    $style   = $bold ? ' s="1"' : '';
                    $rowXml .= "<c r=\"{$ref}\"{$style}><v>" . (is_int($v) ? $v : (float)$v) . '</v></c>';
                }
            }

            $sheetRows .= "<row r=\"{$rowNum}\">{$rowXml}</row>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . '<sheetData>' . $sheetRows . '</sheetData>'
             . '</worksheet>';
    }

    private function xmlSharedStrings(): string {
        $count   = count($this->strings);
        $entries = '';
        foreach ($this->strings as $s) {
            $entries .= '<si><t>' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . "<sst xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\""
             . " count=\"{$count}\" uniqueCount=\"{$count}\">{$entries}</sst>";
    }

    private function xmlStyles(): string {
        // Estilos (s=):
        // 0 → normal  1 → negrita  2 → moneda  3 → negrita+moneda
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
             . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;$&quot; #,##0.00"/></numFmts>'
             . '<fonts count="2">'
             . '<font><sz val="11"/><name val="Calibri"/></font>'
             . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
             . '</fonts>'
             . '<fills count="2">'
             . '<fill><patternFill patternType="none"/></fill>'
             . '<fill><patternFill patternType="gray125"/></fill>'
             . '</fills>'
             . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
             . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
             . '<cellXfs count="4">'
             . '<xf numFmtId="0"   fontId="0" fillId="0" borderId="0" xfId="0"/>'
             . '<xf numFmtId="0"   fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
             . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
             . '<xf numFmtId="164" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/>'
             . '</cellXfs>'
             . '</styleSheet>';
    }

    private function xmlContentTypes(): string {
        $sheetParts = '';
        foreach ($this->sheets as $i => $_) {
            $n           = $i + 1;
            $sheetParts .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml"'
                         . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
             . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
             . '<Default Extension="xml"  ContentType="application/xml"/>'
             . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
             . $sheetParts
             . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
             . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
             . '</Types>';
    }

    private function xmlRels(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
             . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
             . '</Relationships>';
    }

    private function xmlWorkbook(): string {
        $sheetsXml = '';
        foreach ($this->sheets as $i => $sheet) {
            $n          = $i + 1;
            $name       = htmlspecialchars($sheet['name'], ENT_XML1, 'UTF-8');
            $sheetsXml .= "<sheet name=\"{$name}\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
             . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
             . '<sheets>' . $sheetsXml . '</sheets>'
             . '</workbook>';
    }

    private function xmlWorkbookRels(): string {
        $rels = '';
        foreach ($this->sheets as $i => $_) {
            $n     = $i + 1;
            $rels .= '<Relationship Id="rId' . $n . '"'
                   . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
                   . ' Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $ssId = count($this->sheets) + 1;
        $stId = count($this->sheets) + 2;
        $rels .= '<Relationship Id="rId' . $ssId . '"'
               . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings"'
               . ' Target="sharedStrings.xml"/>';
        $rels .= '<Relationship Id="rId' . $stId . '"'
               . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"'
               . ' Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
             . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
             . $rels
             . '</Relationships>';
    }
}
