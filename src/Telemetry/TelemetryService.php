<?php

declare(strict_types=1);

namespace App\Telemetry;

use App\Support\Env;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Servicio opcional de carga, parseo y almacenamiento de telemetría (.csv / .xlsx).
 */
final class TelemetryService
{
    /** Mapeo flexible de columnas frecuentes hacia variables operativas normalizadas */
    private const VARIABLE_ALIASES = [
        'horometro' => ['horometro', 'horómetro', 'hourmeter', 'hours_meter', 'hm'],
        'horas_operacion' => ['horas_operacion', 'horas', 'horas_uso', 'operating_hours', 'runtime'],
        'combustible' => ['combustible', 'fuel', 'galones', 'litros', 'diesel'],
        'temperatura' => ['temperatura', 'temp', 'coolant_temp'],
        'rpm' => ['rpm', 'engine_rpm'],
        'ubicacion' => ['ubicacion', 'ubicación', 'location', 'gps', 'coordenadas'],
        'viajes' => ['viajes', 'trips', 'vueltas'],
        'toneladas' => ['toneladas', 'toneladas_abastecidas', 'tons', 'tm', 'volumen'],
        'humedad' => ['humedad', 'porcentaje_humedad', 'moisture'],
    ];

    private const TIMESTAMP_ALIASES = ['fecha_hora', 'timestamp', 'fecha', 'datetime', 'hora'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly ?string $uploadDir = null
    ) {
    }

    /**
     * Analiza un archivo subido (o ruta temporal en pruebas) sin guardarlo aún en BD.
     *
     * @param array<string, mixed> $fileEntry
     * @return array{ok: bool, message: string, summary?: array<string, mixed>, records?: list<array<string, mixed>>, extension?: string, original_name?: string}
     */
    public function parseUploadedFile(array $fileEntry): array
    {
        try {
            [$tmpPath, $originalName, $ext, $size] = $this->validateUploadArray($fileEntry);
            $parsed = SimpleXlsxReader::readFile($tmpPath, $ext);
            $extraction = $this->extractTelemetry($parsed['headers'], $parsed['rows']);

            return [
                'ok' => true,
                'message' => sprintf(
                    'Archivo %s analizado (%d fila(s), %d lectura(s) detectada(s)).',
                    $originalName,
                    count($parsed['rows']),
                    count($extraction['records'])
                ),
                'original_name' => $originalName,
                'extension' => $ext,
                'size' => $size,
                'summary' => $extraction['summary'],
                'records' => $extraction['records'],
                'warnings' => $extraction['warnings'],
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Almacena archivo en storage/uploads/ y persiste cargas_telemetria + telemetria_registros.
     *
     * @param array<string, mixed> $fileEntry
     * @return array{ok: bool, carga_id?: int, summary?: array<string, mixed>, message: string}
     */
    public function storeAndPersist(array $fileEntry, int $proyectoId, int $equipoId, int $userId): array
    {
        try {
            [$tmpPath, $originalName, $ext, $size] = $this->validateUploadArray($fileEntry);
            $parsed = SimpleXlsxReader::readFile($tmpPath, $ext);
            $extraction = $this->extractTelemetry($parsed['headers'], $parsed['rows']);

            $dir = $this->uploadDir ?? (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads');
            if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException('No se pudo preparar la carpeta segura de cargas.');
            }

            $storedName = sprintf('tel_%s_%s.%s', date('Ymd_His'), bin2hex(random_bytes(6)), $ext);
            $destPath = $dir . DIRECTORY_SEPARATOR . $storedName;

            if (is_uploaded_file($tmpPath)) {
                if (!move_uploaded_file($tmpPath, $destPath)) {
                    throw new RuntimeException('No se pudo mover el archivo de telemetría subido.');
                }
            } elseif (!copy($tmpPath, $destPath)) {
                throw new RuntimeException('No se pudo guardar el archivo de telemetría.');
            }

            $estado = count($extraction['warnings']) > 0 ? 'con_advertencias' : 'procesado';
            $summaryText = sprintf(
                'Filas: %d | Lecturas: %d%s',
                count($parsed['rows']),
                count($extraction['records']),
                $extraction['warnings'] !== [] ? ' | ' . implode('; ', $extraction['warnings']) : ''
            );

            $stmt = $this->pdo->prepare(
                'INSERT INTO cargas_telemetria
                    (proyecto_id, equipo_id, nombre_archivo, extension_archivo, ruta_archivo, tamano_bytes, subido_por, estado_procesamiento, resumen_procesamiento)
                 VALUES
                    (:pid, :eid, :nombre, :ext, :ruta, :tamano, :uid, :estado, :resumen)'
            );
            $stmt->execute([
                ':pid' => $proyectoId,
                ':eid' => $equipoId,
                ':nombre' => $originalName,
                ':ext' => $ext,
                ':ruta' => $storedName,
                ':tamano' => $size,
                ':uid' => $userId,
                ':estado' => $estado,
                ':resumen' => $summaryText,
            ]);

            $cargaId = (int) $this->pdo->lastInsertId();

            if ($extraction['records'] !== []) {
                $recStmt = $this->pdo->prepare(
                    'INSERT INTO telemetria_registros (carga_id, fecha_hora, variable_nombre, valor_numerico, valor_texto)
                     VALUES (:cid, :fh, :var, :num, :txt)'
                );
                foreach ($extraction['records'] as $rec) {
                    $recStmt->execute([
                        ':cid' => $cargaId,
                        ':fh' => $rec['fecha_hora'],
                        ':var' => $rec['variable_nombre'],
                        ':num' => $rec['valor_numerico'],
                        ':txt' => $rec['valor_texto'],
                    ]);
                }
            }

            return [
                'ok' => true,
                'carga_id' => $cargaId,
                'summary' => $extraction['summary'],
                'message' => 'Telemetría procesada correctamente.',
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param array<string, mixed> $fileEntry
     * @return array{0: string, 1: string, 2: string, 3: int}
     */
    private function validateUploadArray(array $fileEntry): array
    {
        $errCode = (int) ($fileEntry['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Error al recibir el archivo adjunto (código ' . $errCode . ').');
        }

        $tmpPath = (string) ($fileEntry['tmp_name'] ?? '');
        $originalName = basename((string) ($fileEntry['name'] ?? 'archivo'));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($ext, ['csv', 'xlsx'], true)) {
            throw new RuntimeException('Solo se permiten archivos .csv o .xlsx para telemetría.');
        }

        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Archivo temporal no encontrado.');
        }

        $size = (int) ($fileEntry['size'] ?? filesize($tmpPath));
        $maxMb = max(1, (int) (Env::get('UPLOAD_MAX_MB', '10') ?? '10'));
        if ($size <= 0 || $size > ($maxMb * 1024 * 1024)) {
            throw new RuntimeException("El archivo debe pesar entre 1 byte y {$maxMb} MB.");
        }

        if ($ext === 'xlsx') {
            $sig = file_get_contents($tmpPath, false, null, 0, 2);
            if ($sig !== 'PK') {
                throw new RuntimeException('El archivo .xlsx no tiene una firma válida.');
            }
        }

        return [$tmpPath, $originalName, $ext, $size];
    }

    /**
     * @param list<string> $headers
     * @param list<array<string, string>> $rows
     * @return array{summary: array<string, mixed>, records: list<array<string, mixed>>, warnings: list<string>}
     */
    private function extractTelemetry(array $headers, array $rows): array
    {
        $warnings = [];
        if ($headers === [] || $rows === []) {
            $warnings[] = 'El archivo no contiene filas de datos.';
            return [
                'summary' => [
                    'filas' => 0,
                    'horometro_inicial' => null,
                    'horometro_final' => null,
                    'horas_operacion' => null,
                    'viajes' => null,
                    'toneladas_abastecidas' => null,
                    'porcentaje_humedad' => null,
                ],
                'records' => [],
                'warnings' => $warnings,
            ];
        }

        $colToVar = [];
        $timestampCol = null;
        foreach ($headers as $header) {
            $norm = $this->normalizeKey($header);
            if ($timestampCol === null && in_array($norm, self::TIMESTAMP_ALIASES, true)) {
                $timestampCol = $header;
                continue;
            }
            $mapped = $this->mapHeaderToVariable($norm);
            if ($mapped !== null) {
                $colToVar[$header] = $mapped;
            }
        }

        if ($colToVar === []) {
            $warnings[] = 'No se detectaron columnas estándar (horometro, horas_operacion, combustible, temperatura, rpm, ubicacion, viajes, toneladas, humedad).';
        }

        $records = [];
        $horometros = [];
        $horasSum = 0.0;
        $hasHoras = false;
        $viajesSum = 0;
        $hasViajes = false;
        $toneladasSum = 0.0;
        $hasToneladas = false;
        $humedadList = [];

        foreach ($rows as $row) {
            $fechaHora = $timestampCol !== null ? $this->normalizeDateTime($row[$timestampCol] ?? '') : null;

            foreach ($colToVar as $colName => $varName) {
                $rawVal = trim((string) ($row[$colName] ?? ''));
                if ($rawVal === '') {
                    continue;
                }

                $numVal = $this->parseNumeric($rawVal);
                $records[] = [
                    'fecha_hora' => $fechaHora,
                    'variable_nombre' => $varName,
                    'valor_numerico' => $numVal,
                    'valor_texto' => $numVal === null ? mb_substr($rawVal, 0, 255) : null,
                ];

                if ($numVal !== null) {
                    if ($varName === 'horometro') {
                        $horometros[] = $numVal;
                    } elseif ($varName === 'horas_operacion') {
                        $horasSum += $numVal;
                        $hasHoras = true;
                    } elseif ($varName === 'viajes') {
                        $viajesSum += (int) round($numVal);
                        $hasViajes = true;
                    } elseif ($varName === 'toneladas') {
                        $toneladasSum += $numVal;
                        $hasToneladas = true;
                    } elseif ($varName === 'humedad') {
                        $humedadList[] = $numVal;
                    }
                }
            }
        }

        $hmInit = $horometros !== [] ? min($horometros) : null;
        $hmEnd = $horometros !== [] ? max($horometros) : null;
        $horasCalc = null;
        if ($hasHoras) {
            $horasCalc = round($horasSum, 2);
        } elseif ($hmInit !== null && $hmEnd !== null && $hmEnd >= $hmInit) {
            $horasCalc = round($hmEnd - $hmInit, 2);
        }

        $humedadAvg = $humedadList !== [] ? round(array_sum($humedadList) / count($humedadList), 2) : null;

        return [
            'summary' => [
                'filas' => count($rows),
                'lecturas' => count($records),
                'horometro_inicial' => $hmInit,
                'horometro_final' => $hmEnd,
                'horas_operacion' => $horasCalc,
                'viajes' => $hasViajes ? $viajesSum : null,
                'toneladas_abastecidas' => $hasToneladas ? round($toneladasSum, 3) : null,
                'porcentaje_humedad' => $humedadAvg,
            ],
            'records' => $records,
            'warnings' => $warnings,
        ];
    }

    private function normalizeKey(string $raw): string
    {
        $lower = mb_strtolower(trim($raw));
        $ascii = strtr($lower, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', ' ' => '_', '-' => '_']);
        return preg_replace('/[^a-z0-9_]/', '', $ascii) ?? '';
    }

    private function mapHeaderToVariable(string $normalizedHeader): ?string
    {
        foreach (self::VARIABLE_ALIASES as $target => $aliases) {
            foreach ($aliases as $alias) {
                $normAlias = $this->normalizeKey($alias);
                if ($normalizedHeader === $normAlias) {
                    return $target;
                }
            }
        }
        return null;
    }

    private function parseNumeric(string $raw): ?float
    {
        $clean = str_replace([' ', ','], ['', '.'], trim($raw));
        // Si contiene más de un punto (ej. 1.250.50), evitar falso parseo
        if (substr_count($clean, '.') > 1 || !is_numeric($clean)) {
            return null;
        }
        return (float) $clean;
    }

    private function normalizeDateTime(string $raw): ?string
    {
        $trim = trim($raw);
        if ($trim === '') {
            return null;
        }
        $ts = strtotime($trim);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    }
}
