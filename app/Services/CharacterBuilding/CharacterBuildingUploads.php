<?php

namespace App\Services\CharacterBuilding;

use App\Services\ColumnMapping\ColumnMapperService;
use App\Services\CommunityDevelopment\PartnerWorkbookReader;
use App\Services\Imports\ImportPolicy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Uploads of the Pengajaran tab (the TLE report per lecturer, one per semester) and the
 * Pengembangan Diri tab (the training report per lecturer, one per quarter). As in the other
 * workbook imports, the preview finds the header row and suggests a column mapping, the user
 * confirms it, and the upload replaces the data of its period only. Every row of the file is
 * stored; the tabs show the CBDC lecturers.
 */
class CharacterBuildingUploads
{
    /**
     * Field types: short (text up to 50 characters), text (up to 255), integer, decimal and
     * percent (0–100). Required fields come from the mapping configuration.
     */
    public const KINDS = [
        'pengajaran' => [
            'label' => 'Pengajaran', 'source' => 'TLE per dosen', 'mapping' => 'cb_teaching', 'period' => 'semester',
            'imports' => 'character_building_teaching_imports', 'rows' => 'character_building_teaching_lecturers',
            // Columns naming the lecturer's group, which mark the CBDC lecturers.
            'groups' => ['gugus_dosen'],
            'fields' => [
                'periode' => 'short', 'strm' => 'short', 'gugus_dosen' => 'text', 'kode_dosen' => 'short', 'nama_dosen' => 'text',
                'score_tle' => 'decimal', 'average_total_tle' => 'decimal', 'cm' => 'decimal',
                'jumlah_mahasiswa' => 'integer', 'jumlah_responden' => 'integer',
                'tipe_dosen_detail' => 'text', 'tipe_dosen' => 'text', 'tipe_faculty' => 'text', 'tipe_faculty_detail' => 'text',
            ],
        ],
        'pengembangan_diri' => [
            'label' => 'Pengembangan Diri', 'source' => 'pengembangan diri per dosen', 'mapping' => 'cb_selfdev', 'period' => 'quarter',
            'imports' => 'character_building_selfdev_imports', 'rows' => 'character_building_selfdev_lecturers',
            'groups' => ['faculty_school', 'jurusan_program'],
            'fields' => [
                'nomor' => 'short', 'kode_dosen' => 'short', 'nama_dosen' => 'text', 'faculty_school' => 'text', 'jurusan_program' => 'text',
                'tipe_dosen' => 'text', 'homebase' => 'text', 'status' => 'text',
                'kehadiran_pelatihan_wajib' => 'integer', 'total_pelatihan_wajib' => 'integer', 'persen_lulus_pelatihan_wajib' => 'percent',
                'total_internal_binus' => 'integer', 'total_eksternal_pribadi' => 'integer', 'total_training' => 'integer',
                'score' => 'decimal', 'develop' => 'text',
            ],
        ],
    ];

    private const EMPTY = ['', '-', 'NA', 'N/A', '#N/A', 'NULL'];

    public function __construct(private PartnerWorkbookReader $reader, private ColumnMapperService $mapper) {}

    public static function definition(string $kind): array
    {
        return self::KINDS[$kind] ?? throw ValidationException::withMessages(['kind' => 'Jenis upload tidak dikenal.']);
    }

    public function available(string $kind): bool
    {
        $definition = self::definition($kind);

        return Schema::hasTable($definition['imports']) && Schema::hasTable($definition['rows']);
    }

    /**
     * Headers, sample rows and the suggested mapping of a sheet. Without a header row, the row
     * (within the first 50) matching the most required columns, so title rows above it are skipped.
     */
    public function preview(string $kind, string $path, ?string $sheet = null, ?int $headerRow = null): array
    {
        $definition = self::definition($kind);
        $book = $this->read($path, $sheet, $headerRow === null ? 55 : $headerRow + 5);
        $rows = $book['rows'];
        $config = $this->mapper->getMappingConfig($definition['mapping']);
        $base = ['success' => true, 'kind' => $kind, 'sheet' => $book['sheet'], 'sheets' => $book['sheets'], 'mapping_config' => $config];
        if ($rows === [] && $headerRow === null) {
            return $base + ['header_row' => 1, 'headers' => [], 'suggested_mapping' => [], 'preview_data' => []];
        }
        if ($headerRow === null) {
            $best = -1;
            foreach (array_slice($rows, 0, 50, true) as $number => $cells) {
                $score = count(array_intersect_key($this->mapper->suggestMapping($cells, $definition['mapping']), $config['required']));
                if ($score > $best) {
                    $best = $score;
                    $headerRow = $number;
                }
            }
        }
        if (! isset($rows[$headerRow])) {
            $this->invalid('Baris header tidak tersedia pada sheet ini.', 'header_row');
        }
        $headers = $rows[$headerRow];

        return $base + ['header_row' => $headerRow, 'headers' => $headers,
            'suggested_mapping' => $this->mapper->suggestMapping($headers, $definition['mapping']),
            'preview_data' => array_values(array_slice(array_filter($rows, fn ($number) => $number > $headerRow, ARRAY_FILTER_USE_KEY), 0, 5))];
    }

    /**
     * Imports the confirmed sheet into a period, replacing an earlier upload of that period.
     * The period is academic_year and semester for Pengajaran, year and quarter for Pengembangan Diri.
     */
    public function import(string $kind, string $path, array $period, string $sheet, int $headerRow, array $mapping, string $filename): array
    {
        $definition = self::definition($kind);
        [$year, $term] = self::period($kind, $period);
        $book = $this->read($path, $sheet);
        if ($headerRow < 1 || $headerRow > 1000 || ! isset($book['rows'][$headerRow])) {
            $this->invalid('Baris header tidak valid.', 'header_row');
        }
        $headers = $book['rows'][$headerRow];
        try {
            $mapping = $this->mapper->resolveMapping($headers, $definition['mapping'], $mapping);
        } catch (ValidationException $exception) {
            $this->invalid(implode(' ', array_merge(...array_values($exception->errors()))), 'column_mapping');
        }
        $config = $this->mapper->getMappingConfig($definition['mapping']);
        $labels = $config['required'] + $config['optional'];
        $policy = new ImportPolicy('character_building', 'workbook');
        $records = [];
        $codes = [];
        $periods = [];
        foreach ($book['rows'] as $number => $cells) {
            if ($number <= $headerRow) {
                continue;
            }
            $raw = [];
            foreach ($mapping as $field => $index) {
                $raw[$field] = $index === null ? '' : trim((string) ($cells[$index] ?? ''));
            }
            // Rows with only unmapped cells, such as notes below the table, are ignored.
            if (! array_filter($raw, fn ($value) => $value !== '')) {
                continue;
            }
            $record = $this->record($raw, $definition['fields'], $config['required'], $labels, $number, $policy);
            if ($record === null) {
                continue;
            }
            $code = mb_strtoupper($record['kode_dosen']);
            if (isset($codes[$code])) {
                $policy->skip("Baris {$number}: Kode Dosen {$record['kode_dosen']} sudah ada pada baris {$codes[$code]}.");

                continue;
            }
            $codes[$code] = $number;
            if (isset($record['periode']) && preg_match('/^20\d{2}$/', $record['periode'])) {
                $periods[$record['periode']] = true;
            }
            $records[] = $record + ['source_row' => $number];
        }
        if ($records === []) {
            $this->invalid('Tidak ada data dosen yang dapat diimpor. Data sebelumnya tetap tersimpan.');
        }
        if (! $this->available($kind)) {
            $this->invalid('Migrasi upload Character Building belum dijalankan.');
        }
        $label = CharacterBuildingTargets::periodLabel($kind, $year, $term);
        $warnings = [];
        // Periode is the first year of the academic year (2025 for 2025/2026); a different year is only reported.
        $others = array_diff(array_keys($periods), [(string) $year]);
        if ($kind === 'pengajaran' && $others !== []) {
            $warnings[] = 'Kolom Periode berisi '.implode(', ', $others).", berbeda dari tahun akademik {$label}. Pastikan periode upload sudah benar.";
        }
        $cbdc = $this->cbdc($kind, collect($records))->count();

        return DB::transaction(function () use ($definition, $kind, $year, $term, $sheet, $headerRow, $mapping, $filename, $records, $policy, $label, $warnings, $cbdc) {
            $key = $this->periodKey($kind, $year, $term);
            $batch = DB::table($definition['imports'])->where($key)->lockForUpdate()->first();
            $values = ['filename' => mb_substr($filename, 0, 255), 'sheet' => $sheet, 'header_row' => $headerRow,
                'column_mapping' => json_encode($mapping, JSON_THROW_ON_ERROR), 'lecturer_count' => count($records), 'updated_at' => now()];
            if ($batch) {
                $id = $batch->id;
                DB::table($definition['imports'])->where('id', $id)->update($values);
                DB::table($definition['rows'])->where('import_id', $id)->delete();
            } else {
                $id = DB::table($definition['imports'])->insertGetId($values + $key + ['created_at' => now()]);
            }
            foreach (array_chunk($records, 100) as $chunk) {
                DB::table($definition['rows'])->insert(array_map(fn ($record) => $record + ['import_id' => $id], $chunk));
            }

            return $policy->summary(['import_id' => $id, 'kind' => $kind, 'period_label' => $label, 'period' => $this->periodInput($kind, $year, $term),
                'selected' => count($records), 'cbdc' => $cbdc, 'replaced' => $batch !== null, 'warnings' => $warnings]);
        });
    }

    /** Deletes an upload and its rows; returns the deleted upload with its period label. */
    public function delete(string $kind, int $id): object
    {
        $definition = self::definition($kind);
        $batch = $this->available($kind) ? DB::table($definition['imports'])->find($id) : null;
        if (! $batch) {
            throw ValidationException::withMessages(['id' => 'Data upload tidak ditemukan.']);
        }
        DB::transaction(function () use ($definition, $id) {
            DB::table($definition['rows'])->where('import_id', $id)->delete();
            DB::table($definition['imports'])->where('id', $id)->delete();
        });

        return $this->present($kind, $batch);
    }

    /** Uploads of a kind, newest period first. */
    public function history(string $kind): Collection
    {
        if (! $this->available($kind)) {
            return collect();
        }
        $definition = self::definition($kind);
        $query = DB::table($definition['imports']);
        $query = $definition['period'] === 'semester'
            ? $query->orderByDesc('year_start')->orderByDesc('semester')
            : $query->orderByDesc('year')->orderByDesc('quarter');

        return $query->get()->map(fn ($batch) => $this->present($kind, $batch));
    }

    /**
     * The upload of a period and its CBDC lecturers. Pengajaran takes the first year of the
     * academic year and the semester (1 Ganjil, 2 Genap); Pengembangan Diri the year and quarter.
     */
    public function data(string $kind, int $year, int $term): array
    {
        $definition = self::definition($kind);
        $batch = $this->available($kind) ? DB::table($definition['imports'])->where($this->periodKey($kind, $year, $term))->first() : null;
        $rows = $batch ? DB::table($definition['rows'])->where('import_id', $batch->id)->orderBy('nama_dosen')->get() : collect();
        $lecturers = $this->cbdc($kind, $rows)->values();
        $average = fn (string $field) => $lecturers->whereNotNull($field)->isEmpty() ? null : round($lecturers->whereNotNull($field)->avg($field), 2);
        $stats = $kind === 'pengajaran'
            ? ['score' => $average('score_tle'), 'average' => $average('average_total_tle')]
            : ['score' => $average('score'), 'training' => $lecturers->whereNotNull('total_training')->isEmpty() ? null : (int) $lecturers->sum('total_training')];

        return [
            'kind' => $kind, 'year' => $year, 'term' => $term, 'label' => CharacterBuildingTargets::periodLabel($kind, $year, $term),
            'batch' => $batch ? $this->present($kind, $batch) : null, 'lecturers' => $lecturers,
            'others' => $rows->count() - $lecturers->count(), 'stats' => $stats,
        ];
    }

    /**
     * The latest uploaded period; without uploads, the current semester or quarter.
     *
     * @return array{0: int, 1: int}
     */
    public function defaultPeriod(string $kind): array
    {
        $latest = $this->history($kind)->first();
        if ($latest) {
            return [$latest->period_year, $latest->period_term];
        }
        if (self::definition($kind)['period'] === 'semester') {
            // Ganjil runs September–February and Genap March–August.
            $month = (int) now()->month;

            return [(int) now()->year - ($month < 9 ? 1 : 0), $month >= 3 && $month < 9 ? 2 : 1];
        }

        return [(int) now()->year, (int) ceil(now()->month / 3)];
    }

    /** Years with uploads, for the period filters: calendar years, or first years of academic years. */
    public function years(string $kind): array
    {
        return $this->history($kind)->pluck('period_year')->unique()->values()->all();
    }

    /**
     * Validates the period of an upload or filter.
     *
     * @return array{0: int, 1: int} year (first year of the academic year for semesters) and term
     */
    public static function period(string $kind, array $input): array
    {
        if (self::definition($kind)['period'] === 'semester') {
            $values = Validator::make($input, [
                'academic_year' => ['required', 'string', 'regex:/^20\d{2}\/(20\d{2}|2100)$/'],
                'semester' => ['required', 'in:Ganjil,Genap'],
            ], ['academic_year.regex' => 'Tahun akademik harus berurutan, misalnya 2025/2026.'],
                ['academic_year' => 'tahun akademik'])->validate();
            [$start, $end] = array_map('intval', explode('/', $values['academic_year']));
            if ($end !== $start + 1) {
                throw ValidationException::withMessages(['academic_year' => 'Tahun akademik harus berurutan, misalnya 2025/2026.']);
            }

            return [$start, (int) array_search($values['semester'], CharacterBuildingTargets::SEMESTERS, true)];
        }
        $values = Validator::make($input, [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'quarter' => ['required', 'integer', 'between:1,4'],
        ], [], ['year' => 'tahun', 'quarter' => 'kuartal'])->validate();

        return [(int) $values['year'], (int) $values['quarter']];
    }

    /** The form fields of a period, e.g. ['academic_year' => '2025/2026', 'semester' => 'Ganjil']. */
    public function periodInput(string $kind, int $year, int $term): array
    {
        return self::definition($kind)['period'] === 'semester'
            ? ['academic_year' => $year.'/'.($year + 1), 'semester' => CharacterBuildingTargets::SEMESTERS[$term]]
            : ['year' => (string) $year, 'quarter' => (string) $term];
    }

    /**
     * A lecturer is CBDC when a group column of the row names Character Building or CBDC. A row
     * without group values falls back to the Gugus Binaan of the Data Center.
     */
    private function cbdc(string $kind, Collection $rows): Collection
    {
        $groups = self::definition($kind)['groups'];
        $pattern = '/character\s*building|\bcbdc\b/i';
        $dataCenter = null;

        return $rows->filter(function ($row) use ($groups, $pattern, &$dataCenter) {
            $values = array_filter(array_map(fn ($field) => trim((string) (((array) $row)[$field] ?? '')), $groups), fn ($value) => $value !== '');
            if ($values !== []) {
                return (bool) array_filter($values, fn ($value) => preg_match($pattern, $value));
            }
            $dataCenter ??= Schema::hasTable('database_dosen_new') && Schema::hasColumn('database_dosen_new', 'nama_gugus_binaan')
                ? DB::table('database_dosen_new')->pluck('nama_gugus_binaan', 'kode_dosen')->all() : [];

            return (bool) preg_match($pattern, (string) ($dataCenter[((array) $row)['kode_dosen']] ?? ''));
        });
    }

    /**
     * Converts the mapped cells of a row. A row missing a required value is skipped, and an
     * invalid optional number is left empty; both are refused unless force import is on.
     */
    private function record(array $raw, array $types, array $required, array $labels, int $number, ImportPolicy $policy): ?array
    {
        $record = [];
        foreach ($types as $field => $type) {
            $value = $raw[$field] ?? '';
            $label = $labels[$field];
            $empty = in_array(mb_strtoupper($value), self::EMPTY, true);
            if (isset($required[$field]) && $empty) {
                $policy->skip("Baris {$number}: {$label} kosong.");

                return null;
            }
            if (in_array($type, ['short', 'text'], true)) {
                $max = $type === 'short' ? 50 : 255;
                if (mb_strlen($value) > $max || $value === '#ERROR!') {
                    $policy->skip("Baris {$number}: {$label} tidak valid (maksimal {$max} karakter).");

                    return null;
                }
                $record[$field] = $value === '' ? null : $value;

                continue;
            }
            $parsed = $empty ? null : $this->number($value, $type);
            if ($parsed === false) {
                $range = match ($type) {
                    'integer' => 'bulat 0 atau lebih', 'percent' => 'persen 0–100', default => 'antara 0 dan 999999,99',
                };
                if (isset($required[$field])) {
                    $policy->skip("Baris {$number}: {$label} harus berupa angka {$range}.");

                    return null;
                }
                $policy->accept("Baris {$number}: {$label} harus berupa angka {$range}; nilai dikosongkan.");
                $parsed = null;
            }
            $record[$field] = $parsed;
        }

        return $record;
    }

    /**
     * A number from a cell, or false when it is not a valid number of the type. Percentages
     * accept "75%" and fractions written without a percent sign (0.75 and 1 for 100%).
     */
    private function number(string $value, string $type): int|float|false
    {
        $percent = str_ends_with($value, '%');
        $value = preg_replace('/\s+/u', '', rtrim($value, '%'));
        if (str_contains($value, ',') && ! str_contains($value, '.')) {
            $value = str_replace(',', '.', $value);
        }
        if (! is_numeric($value) || ! is_finite((float) $value) || (float) $value < 0) {
            return false;
        }
        $number = (float) $value;
        if ($type === 'integer') {
            return floor($number) === $number && $number <= 4294967295 ? (int) $number : false;
        }
        if ($type === 'percent') {
            $number = ! $percent && $number <= 1 ? $number * 100 : $number;

            return $number <= 100 ? round($number, 2) : false;
        }

        return $number <= 999999.99 ? round($number, 2) : false;
    }

    private function read(string $path, ?string $sheet, ?int $limit = null): array
    {
        try {
            return $this->reader->read($path, $sheet, $limit);
        } catch (ValidationException $exception) {
            $this->invalid(implode(' ', array_merge(...array_values($exception->errors()))));
        }
    }

    private function periodKey(string $kind, int $year, int $term): array
    {
        return self::definition($kind)['period'] === 'semester'
            ? ['year_start' => $year, 'semester' => CharacterBuildingTargets::SEMESTERS[$term]]
            : ['year' => $year, 'quarter' => $term];
    }

    private function present(string $kind, object $batch): object
    {
        $semester = self::definition($kind)['period'] === 'semester';
        $batch->id = (int) $batch->id;
        $batch->period_year = (int) ($semester ? $batch->year_start : $batch->year);
        $batch->period_term = $semester ? (int) array_search($batch->semester, CharacterBuildingTargets::SEMESTERS, true) : (int) $batch->quarter;
        $batch->label = CharacterBuildingTargets::periodLabel($kind, $batch->period_year, $batch->period_term);
        $batch->lecturer_count = (int) $batch->lecturer_count;

        return $batch;
    }

    private function invalid(string $message, string $field = 'workbook'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
