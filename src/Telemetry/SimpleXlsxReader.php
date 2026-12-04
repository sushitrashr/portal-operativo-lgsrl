<?php

declare(strict_types=1);

namespace App\Telemetry;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Lector ligero de archivos tabulares .csv y .xlsx sin dependencias externas.
 * Incluye lector ZIP nativo con zlib para entornos donde ext-zip no esté habilitada.
 */
final class SimpleXlsxReader
{
    /**
     * @return array{headers: list<string>, rows: list<array<string, string>>}
     */
    public static function readFile(string $filePath, string $extension, int $maxRows = 2000): array
    {
        $ext = strtolower($extension);
        if ($ext === 'csv') {
            return self::readCsv($filePath, $maxRows);
        }
        if ($ext === 'xlsx') {
            return self::readXlsx($filePath, $maxRows);
        }

        throw new RuntimeException('Formato de archivo no soportado: ' . $ext);
    }

    /**
     * @return array{headers: list<string>, rows: list<array<string, string>>}
     */
    public static function readCsv(string $filePath, int $maxRows = 2000): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('No se pudo leer el archivo CSV.');
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Error al abrir el archivo CSV.');
        }

        try {
            $firstLine = fgets($handle);
            if ($firstLine === false) {
                return ['headers' => [], 'rows' => []];
            }

            $delimiter = self::detectCsvDelimiter($firstLine);
            rewind($handle);

            $rawHeader = fgetcsv($handle, 0, $delimiter);
            if (!is_array($rawHeader) || $rawHeader === []) {
                return ['headers' => [], 'rows' => []];
            }

            $headers = self::normalizeHeaders($rawHeader);
            $rows = [];
            $count = 0;

            while ($count < $maxRows && ($data = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($data === [null] || self::isRowEmpty($data)) {
                    continue;
                }
                $rows[] = self::mapRow($headers, $data);
                $count++;
            }

            return ['headers' => $headers, 'rows' => $rows];
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array{headers: list<string>, rows: list<array<string, string>>}
     */
    public static function readXlsx(string $filePath, int $maxRows = 2000): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('No se pudo leer el archivo XLSX.');
        }

        $entries = self::extractZipEntries($filePath, [
            'xl/sharedStrings.xml',
            'xl/worksheets/sheet1.xml',
        ]);

        // Si sheet1.xml tiene otra ruta en el paquete, buscar la primera hoja disponible
        $sheetXmlRaw = $entries['xl/worksheets/sheet1.xml'] ?? null;
        if ($sheetXmlRaw === null) {
            $allSheets = self::extractFirstWorksheetEntry($filePath);
            if ($allSheets === null) {
                throw new RuntimeException('El archivo XLSX no contiene una hoja de cálculo válida.');
            }
            $sheetXmlRaw = $allSheets;
        }

        $sharedStrings = [];
        if (!empty($entries['xl/sharedStrings.xml'])) {
            $sharedStrings = self::parseSharedStrings($entries['xl/sharedStrings.xml']);
        }

        $matrix = self::parseWorksheetXml($sheetXmlRaw, $sharedStrings, $maxRows + 1);
        if ($matrix === []) {
            return ['headers' => [], 'rows' => []];
        }

        $rawHeader = array_shift($matrix);
        $headers = self::normalizeHeaders($rawHeader);
        $rows = [];

        foreach ($matrix as $rowValues) {
            if (self::isRowEmpty($rowValues)) {
                continue;
            }
            $rows[] = self::mapRow($headers, $rowValues);
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    private static function detectCsvDelimiter(string $line): string
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line;
        $candidates = [',' => substr_count($clean, ','), ';' => substr_count($clean, ';'), "\t" => substr_count($clean, "\t")];
        arsort($candidates);
        $top = array_key_first($candidates);
        return ($top !== null && $candidates[$top] > 0) ? $top : ',';
    }

    /**
     * @param array<int, string|null> $rawHeader
     * @return list<string>
     */
    private static function normalizeHeaders(array $rawHeader): array
    {
        $headers = [];
        foreach ($rawHeader as $idx => $cell) {
            $clean = trim((string) $cell);
            if ($idx === 0) {
                $clean = preg_replace('/^\xEF\xBB\xBF/', '', $clean) ?? $clean;
            }
            $headers[] = $clean !== '' ? $clean : ('col_' . ($idx + 1));
        }

        return $headers;
    }

    /** @param array<int, string|null> $values */
    private static function isRowEmpty(array $values): bool
    {
        foreach ($values as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }
        return true;
    }

    /**
     * @param list<string> $headers
     * @param array<int, string|null> $values
     * @return array<string, string>
     */
    private static function mapRow(array $headers, array $values): array
    {
        $mapped = [];
        foreach ($headers as $idx => $header) {
            $mapped[$header] = trim((string) ($values[$idx] ?? ''));
        }
        return $mapped;
    }

    /**
     * @param list<string> $wantedNames
     * @return array<string, string>
     */
    private static function extractZipEntries(string $filePath, array $wantedNames): array
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) === true) {
                $out = [];
                foreach ($wantedNames as $name) {
                    $content = $zip->getFromName($name);
                    if (is_string($content)) {
                        $out[$name] = $content;
                    }
                }
                $zip->close();
                return $out;
            }
        }

        return self::readZipPurePhp($filePath, $wantedNames);
    }

    private static function extractFirstWorksheetEntry(string $filePath): ?string
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name) === 1) {
                        $content = $zip->getFromIndex($i);
                        $zip->close();
                        return is_string($content) ? $content : null;
                    }
                }
                $zip->close();
            }
            return null;
        }

        $entries = self::readZipPurePhp($filePath, null, '#^xl/worksheets/sheet\d+\.xml$#');
        return $entries !== [] ? reset($entries) : null;
    }

    /**
     * Lector PKZIP usando Central Directory para soportar entradas con tamaño en descriptor.
     *
     * @param list<string>|null $wantedNames
     * @return array<string, string>
     */
    private static function readZipPurePhp(string $filePath, ?array $wantedNames = null, ?string $pattern = null): array
    {
        $binary = file_get_contents($filePath);
        if ($binary === false || strlen($binary) < 22) {
            throw new RuntimeException('Archivo XLSX inválido o vacío.');
        }

        $eocdPos = strrpos($binary, "\x50\x4b\x05\x06");
        if ($eocdPos === false) {
            throw new RuntimeException('El archivo no tiene una estructura ZIP/XLSX válida.');
        }

        $eocd = unpack('ventries/Vcd_size/Vcd_offset', substr($binary, $eocdPos + 10, 10));
        if (!is_array($eocd)) {
            throw new RuntimeException('Cabecera ZIP dañada.');
        }

        $offset = (int) $eocd['cd_offset'];
        $totalEntries = (int) $eocd['entries'];
        $results = [];

        for ($i = 0; $i < $totalEntries; $i++) {
            if (substr($binary, $offset, 4) !== "\x50\x4b\x01\x02") {
                break;
            }

            $header = unpack(
                'vmethod/vmtime/vmdate/Vcrc/Vcomp_size/Vuncomp_size/vname_len/vextra_len/vcomment_len/vdisk/vint_attr/Vext_attr/Vlocal_offset',
                substr($binary, $offset + 10, 36)
            );
            if (!is_array($header)) {
                break;
            }

            $nameLen = (int) $header['name_len'];
            $extraLen = (int) $header['extra_len'];
            $commentLen = (int) $header['comment_len'];
            $entryName = substr($binary, $offset + 46, $nameLen);
            $offset += 46 + $nameLen + $extraLen + $commentLen;

            $matchesWanted = $wantedNames !== null && in_array($entryName, $wantedNames, true);
            $matchesPattern = $pattern !== null && preg_match($pattern, $entryName) === 1;
            if (!$matchesWanted && !$matchesPattern) {
                continue;
            }

            $localOffset = (int) $header['local_offset'];
            if (substr($binary, $localOffset, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }

            $localMeta = unpack('vname_len/vextra_len', substr($binary, $localOffset + 26, 4));
            if (!is_array($localMeta)) {
                continue;
            }

            $dataStart = $localOffset + 30 + (int) $localMeta['name_len'] + (int) $localMeta['extra_len'];
            $compData = substr($binary, $dataStart, (int) $header['comp_size']);
            $method = (int) $header['method'];

            if ($method === 0) {
                $results[$entryName] = $compData;
            } elseif ($method === 8) {
                if (!function_exists('gzinflate')) {
                    throw new RuntimeException('La extensión zlib es requerida para leer archivos XLSX.');
                }
                $decoded = @gzinflate($compData);
                if ($decoded !== false) {
                    $results[$entryName] = $decoded;
                }
            }
        }

        return $results;
    }

    /** @return list<string> */
    private static function parseSharedStrings(string $xmlString): array
    {
        $xml = self::loadXmlSafe($xmlString);
        $strings = [];

        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } elseif (isset($si->r)) {
                $buf = '';
                foreach ($si->r as $run) {
                    $buf .= (string) ($run->t ?? '');
                }
                $strings[] = $buf;
            } else {
                $strings[] = '';
            }
        }

        return $strings;
    }

    /**
     * @param list<string> $sharedStrings
     * @return list<list<string>>
     */
    private static function parseWorksheetXml(string $xmlString, array $sharedStrings, int $maxRows): array
    {
        $xml = self::loadXmlSafe($xmlString);
        $rows = [];

        if (!isset($xml->sheetData->row)) {
            return [];
        }

        foreach ($xml->sheetData->row as $rowNode) {
            if (count($rows) >= $maxRows) {
                break;
            }

            $rowCells = [];
            $maxColIndex = -1;

            foreach ($rowNode->c as $cellNode) {
                $ref = (string) ($cellNode['r'] ?? '');
                $colIndex = $ref !== '' ? self::columnLettersToIndex($ref) : ($maxColIndex + 1);
                if ($colIndex > $maxColIndex) {
                    $maxColIndex = $colIndex;
                }

                $type = (string) ($cellNode['t'] ?? '');
                $value = '';

                if ($type === 's') {
                    $idx = (int) ($cellNode->v ?? -1);
                    $value = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) ($cellNode->is->t ?? '');
                } else {
                    $value = (string) ($cellNode->v ?? '');
                }

                $rowCells[$colIndex] = $value;
            }

            if ($maxColIndex < 0) {
                continue;
            }

            $denseRow = [];
            for ($c = 0; $c <= $maxColIndex; $c++) {
                $denseRow[] = $rowCells[$c] ?? '';
            }
            $rows[] = $denseRow;
        }

        return $rows;
    }

    private static function columnLettersToIndex(string $cellRef): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($cellRef)) ?? '';
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }
        return max(0, $index - 1);
    }

    private static function loadXmlSafe(string $xmlString): SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlString, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($xml === false) {
                throw new RuntimeException('El contenido XML del archivo XLSX es inválido.');
            }
            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }
}
