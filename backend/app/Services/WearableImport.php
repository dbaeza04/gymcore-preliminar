<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use XMLReader;
use ZipArchive;

class WearableImport
{
    private const MAX_XML_BYTES = 180 * 1024 * 1024;
    private const MAX_CSV_BYTES = 50 * 1024 * 1024;

    private string $firstDay;
    private string $lastDay;

    public function read(string $provider, UploadedFile $file): array
    {
        $this->firstDay = today()->subDays(364)->toDateString();
        $this->lastDay = today()->toDateString();
        $path = $file->getPathname();
        $filename = $file->getClientOriginalName();
        $days = [];
        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'zip') {
            abort_unless(class_exists(ZipArchive::class), 503, 'La importación de ZIP requiere la extensión ZIP del servidor.');
            $zip = new ZipArchive;
            if ($zip->open($path) !== true) {
                $this->invalid('El archivo ZIP no se puede abrir.');
            }

            try {
                $this->readArchive($zip, $provider, $days);
            } finally {
                $zip->close();
            }
        } elseif ($provider === 'apple_watch') {
            $this->readApple($path, $days);
        } else {
            $stream = fopen($path, 'rb');
            try {
                $this->readCsv($stream, $filename, $provider, $days);
            } finally {
                fclose($stream);
            }
        }

        if ($days === []) {
            $this->invalid('El archivo no contiene métricas compatibles fechadas en los últimos 365 días.');
        }
        ksort($days);

        return array_map(static function ($day) {
            return [
                'steps' => $day['steps'] ?? null,
                'calories' => isset($day['calories']) ? (int) round($day['calories']) : null,
                'heart_rate' => isset($day['heart_count']) ? (int) round($day['heart_sum'] / $day['heart_count']) : null,
            ];
        }, $days);
    }

    private function readArchive(ZipArchive $zip, string $provider, array &$days): void
    {
        if ($zip->numFiles > 10000 || $provider === 'garmin_import') {
            $this->invalid('Selecciona un archivo admitido para esta fuente.');
        }

        $used = 0;
        $dated = [];
        $summary = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            if ($entry === false) {
                continue;
            }
            $name = strtolower(Str::ascii(str_replace('\\', '/', $entry['name'])));
            if ($provider === 'apple_watch' && basename($name) === 'export.xml') {
                if ($entry['size'] > self::MAX_XML_BYTES) {
                    $this->invalid('El XML descomprimido excede 180 MB.');
                }
                $stream = $zip->getStream($entry['name']);
                $temp = tmpfile();
                if (!is_resource($stream) || !is_resource($temp)) {
                    $this->invalid('El ZIP no contiene un export.xml legible.');
                }
                try {
                    $bytes = stream_copy_to_stream($stream, $temp, self::MAX_XML_BYTES + 1);
                    if ($bytes === false || $bytes > self::MAX_XML_BYTES) {
                        $this->invalid('El XML descomprimido excede 180 MB.');
                    }
                    $this->readApple(stream_get_meta_data($temp)['uri'], $days);
                } finally {
                    fclose($stream);
                    fclose($temp);
                }

                return;
            }

            if ($provider === 'google_fit_import' && str_ends_with($name, '.csv')
                && (str_contains($name, 'daily activity metrics') || str_contains($name, 'metricas de actividad diaria'))) {
                $date = $this->day(basename($name));
                if ($date !== null) {
                    $dated[$date] = $entry;
                } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}\.csv$/', basename($name))) {
                    $summary[] = $entry;
                }
            }
        }

        foreach ($dated ?: $summary as $entry) {
            $used += $entry['size'];
            if ($used > self::MAX_CSV_BYTES) {
                $this->invalid('Los CSV descomprimidos exceden 50 MB.');
            }
            $stream = $zip->getStream($entry['name']);
            if (!is_resource($stream)) {
                $this->invalid('El ZIP contiene un CSV ilegible.');
            }

            try {
                $this->readCsv($stream, $entry['name'], $provider, $days);
            } finally {
                fclose($stream);
            }
        }
    }

    private function readCsv($stream, string $filename, string $provider, array &$days): void
    {
        $delimiter = ',';
        $first = fgets($stream, 16384);
        if ($first === false) {
            return;
        }
        if (substr_count($first, ';') > substr_count($first, ',')) {
            $delimiter = ';';
        }
        $headers = array_map(
            fn ($header) => strtolower(trim(str_replace("\xef\xbb\xbf", '', Str::ascii($header ?? '')))),
            str_getcsv(str_replace("\xef\xbb\xbf", '', $first), $delimiter, '"', ''),
        );
        $dateIndex = $this->column($headers, ['date', 'fecha', 'start date', 'fecha de inicio', 'start time']);
        $columns = [
            'steps' => $this->column($headers, ['step count', 'steps', 'pasos', 'numero de pasos', 'recuento de pasos']),
            'calories' => $this->column($headers, ['calories', 'calories (kcal)', 'calorias', 'calorias (kcal)', 'energy burned (kcal)']),
            'heart_rate' => $this->column($headers, ['average heart rate (bpm)', 'average heart rate', 'avg hr', 'avg hr (bpm)', 'frecuencia cardiaca media', 'frecuencia cardiaca media (ppm)', 'fc media', 'fc media (ppm)']),
        ];
        $fileDay = $provider === 'google_fit_import' ? $this->day(basename(str_replace('\\', '/', $filename))) : null;

        while (($row = fgetcsv($stream, 65536, $delimiter, '"', '')) !== false) {
            $date = $dateIndex === null ? $fileDay : ($this->day($row[$dateIndex] ?? '') ?? $fileDay);
            if ($date === null) {
                continue;
            }
            foreach ($columns as $metric => $index) {
                if ($index !== null) {
                    $this->add($days, $date, $metric, $row[$index] ?? '');
                }
            }
        }
    }

    private function readApple(string $path, array &$days): void
    {
        $internal = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $xml = new XMLReader;
        $opened = false;

        try {
            $flags = LIBXML_NONET | (defined('LIBXML_NO_XXE') ? constant('LIBXML_NO_XXE') : 0);
            $opened = $xml->open($path, null, $flags);
            if (!$opened) {
                $this->invalid('Selecciona el archivo export.xml de la app Salud.');
            }
            $xml->setParserProperty(XMLReader::LOADDTD, false);
            $xml->setParserProperty(XMLReader::SUBST_ENTITIES, false);
            $types = [
                'HKQuantityTypeIdentifierStepCount' => ['steps', 'count'],
                'HKQuantityTypeIdentifierActiveEnergyBurned' => ['calories', 'kcal'],
                'HKQuantityTypeIdentifierHeartRate' => ['heart_rate', 'count/min'],
            ];
            $healthExport = false;
            while ($xml->read()) {
                if ($xml->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }
                if ($xml->depth === 0) {
                    $healthExport = $xml->localName === 'HealthData';
                }
                $metric = $types[$xml->getAttribute('type')] ?? null;
                if (!$healthExport || $xml->localName !== 'Record' || !$metric || $metric[1] !== $xml->getAttribute('unit')) {
                    continue;
                }
                $device = ($xml->getAttribute('device') ?? '').' '.($xml->getAttribute('sourceName') ?? '');
                if (!preg_match('/apple watch|model:\s*watch\b/i', $device)) {
                    continue;
                }
                $date = $this->day($xml->getAttribute('startDate') ?? '');
                if ($date !== null) {
                    $this->add($days, $date, $metric[0], $xml->getAttribute('value') ?? '');
                }
            }
            $error = libxml_get_last_error();
            if (!$healthExport || ($error && $error->level >= LIBXML_ERR_ERROR)) {
                $this->invalid('El archivo XML de Salud es inválido o está incompleto.');
            }
        } finally {
            if ($opened) {
                $xml->close();
            }
            libxml_clear_errors();
            libxml_use_internal_errors($internal);
        }
    }

    private function column(array $headers, array $names): ?int
    {
        foreach ($names as $name) {
            $index = array_search($name, $headers, true);
            if ($index !== false) {
                return $index;
            }
        }

        return null;
    }

    private function day(string $value): ?string
    {
        $value = trim($value);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:$|[T .])/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }
        $date = substr($value, 0, 10);

        return $date >= $this->firstDay && $date <= $this->lastDay ? $date : null;
    }

    private function add(array &$days, string $date, string $metric, string $value): void
    {
        $value = trim($value);
        if (preg_match('/^\d+,\d+$/', $value)) {
            $value = str_replace(',', '.', $value);
        }
        if (!is_numeric($value) || !is_finite((float) $value) || $value < 0 || $value > 1000000) {
            return;
        }
        if ($metric === 'heart_rate') {
            if ($value > 0 && $value <= 300) {
                $days[$date]['heart_sum'] = ($days[$date]['heart_sum'] ?? 0) + (float) $value;
                $days[$date]['heart_count'] = ($days[$date]['heart_count'] ?? 0) + 1;
            }

            return;
        }

        $count = $metric === 'steps' ? (int) round((float) $value) : (float) $value;
        $days[$date][$metric] = min(1000000, ($days[$date][$metric] ?? 0) + $count);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
