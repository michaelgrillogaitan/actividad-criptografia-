<?php
/**
 * Lector mínimo de archivos XLSX (Office Open XML).
 * Usa ZipArchive + SimpleXML, sin dependencias externas.
 * Devuelve la primera hoja como array de arrays de strings.
 */
class XlsxReader {

    public static function disponible(): bool {
        return class_exists('ZipArchive');
    }

    public static function leer(string $path): array {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException(
                'La extensión ZIP de PHP no está habilitada. ' .
                'Para activarla en XAMPP: abre php.ini, busca ";extension=zip" y elimina el punto y coma. ' .
                'Luego reinicia Apache. Mientras tanto usa archivos .csv.'
            );
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('No se pudo abrir el archivo XLSX.');
        }

        $strings = self::leerStringsCompartidos($zip);

        // Intentar sheet1 por nombre directo o a través del workbook
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml === false) {
            $sheetXml = self::buscarPrimeraHoja($zip);
        }
        $zip->close();

        if (!$sheetXml) {
            throw new RuntimeException('No se encontró ninguna hoja en el archivo XLSX.');
        }

        return self::parsearHoja($sheetXml, $strings);
    }

    private static function leerStringsCompartidos(ZipArchive $zip): array {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if (!$xml) return [];

        $dom = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if (!$dom) return [];

        $strings = [];
        foreach ($dom->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string)$si->t;
            } else {
                $parts = '';
                foreach ($si->r ?? [] as $r) {
                    $parts .= (string)($r->t ?? '');
                }
                $strings[] = $parts;
            }
        }
        return $strings;
    }

    private static function buscarPrimeraHoja(ZipArchive $zip): string|false {
        // Leer workbook para obtener la ruta de la primera hoja
        $wb = $zip->getFromName('xl/workbook.xml');
        if (!$wb) return false;
        $dom = @simplexml_load_string($wb);
        if (!$dom) return false;
        $dom->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        // Leer workbook.xml.rels
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (!$rels) return false;
        $relsDom = @simplexml_load_string($rels);
        if (!$relsDom) return false;

        foreach ($relsDom->Relationship as $rel) {
            $type = (string)$rel['Type'];
            if (str_ends_with($type, '/worksheet')) {
                $target = (string)$rel['Target'];
                $path   = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
                $xml    = $zip->getFromName($path);
                if ($xml !== false) return $xml;
            }
        }
        return false;
    }

    private static function parsearHoja(string $xml, array $strings): array {
        $dom = @simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA);
        if (!$dom) return [];

        $filas = [];
        foreach ($dom->sheetData->row ?? [] as $row) {
            $datos    = [];
            $colAnterior = 0;

            foreach ($row->c as $cell) {
                $ref  = (string)$cell['r'];
                $col  = self::indiceCelda($ref);
                // Rellenar celdas vacías intermedias
                while ($colAnterior < $col) { $datos[] = ''; $colAnterior++; }

                $tipo  = (string)($cell['t'] ?? '');
                $valor = (string)($cell->v ?? '');

                if ($tipo === 's') {
                    $valor = $strings[(int)$valor] ?? '';
                } elseif ($tipo === 'inlineStr') {
                    $valor = (string)($cell->is->t ?? '');
                } elseif ($tipo === 'b') {
                    $valor = $valor === '1' ? 'TRUE' : 'FALSE';
                }

                $datos[]     = $valor;
                $colAnterior = $col + 1;
            }

            // Ignorar filas completamente vacías
            if (array_filter($datos, fn($v) => $v !== '')) {
                $filas[] = $datos;
            }
        }
        return $filas;
    }

    private static function indiceCelda(string $ref): int {
        preg_match('/^([A-Z]+)/', strtoupper($ref), $m);
        $n = 0;
        foreach (str_split($m[1]) as $c) {
            $n = $n * 26 + (ord($c) - 64);
        }
        return $n - 1;
    }
}
