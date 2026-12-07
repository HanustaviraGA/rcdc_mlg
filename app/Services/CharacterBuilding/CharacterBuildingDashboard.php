<?php

namespace App\Services\CharacterBuilding;

/**
 * The public CBDC dashboard (/dashboard-cbdc): the realization, target and score of the four
 * areas (Publikasi, Pengajaran, Community Development, Pengembangan Diri) for a quarter, and
 * every quarter of its year side by side. The data and scoring are those of the Character
 * Building module.
 */
class CharacterBuildingDashboard
{
    public function __construct(private CharacterBuildingProgress $progress) {}

    /**
     * Without a year, the latest quarter with a Publikasi FM upload; a year alone shows its Q4.
     */
    public function data(?int $year = null, ?int $quarter = null): array
    {
        [$defaultYear, $defaultQuarter] = $this->progress->defaultQuarter('publikasi');
        $year ??= $defaultYear;
        $quarter ??= $year === $defaultYear ? $defaultQuarter : 4;
        // Pengajaran, like Community Development, uses the semester holding most of each quarter.
        $quarters = [
            'publikasi' => collect(range(1, 4))->mapWithKeys(fn ($term) => [$term => $this->progress->publication($year, $term)]),
            'pengajaran' => collect(range(1, 4))->mapWithKeys(fn ($term) => [$term => $this->progress->teachingQuarter($year, $term)]),
            'comdev' => collect(range(1, 4))->mapWithKeys(fn ($term) => [$term => $this->progress->comdev($year, $term)]),
            'pengembangan_diri' => collect(range(1, 4))->mapWithKeys(fn ($term) => [$term => $this->progress->selfDevelopment($year, $term)]),
        ];
        $years = array_values(array_unique([...$this->progress->years(), $year]));
        rsort($years);

        return [
            'year' => $year, 'quarter' => $quarter, 'label' => "{$year} Q{$quarter}", 'years' => $years,
            'publication' => $quarters['publikasi'][$quarter], 'teaching' => $quarters['pengajaran'][$quarter],
            'comdev' => $quarters['comdev'][$quarter], 'selfDevelopment' => $quarters['pengembangan_diri'][$quarter],
            'quarters' => $quarters,
            'details' => $this->details($quarters['publikasi'][$quarter], $quarters['comdev'][$quarter],
                $quarters['pengajaran'][$quarter], $quarters['pengembangan_diri'][$quarter]),
        ];
    }

    /**
     * The lecturer details of the quarter for the page script, in the shape of the Dashboard
     * Riset (lecturers and their publications) and the Dashboard ComDev (lecturer list), and
     * the lecturer lists of the Pengajaran and Pengembangan Diri uploads.
     */
    private function details(array $publication, array $comdev, array $teaching, array $selfDevelopment): array
    {
        $number = fn ($value) => $value === null ? null : (float) $value;
        $count = fn ($value) => $value === null ? null : (int) $value;

        $batch = $publication['batch'];

        return [
            'label' => $publication['label'],
            'publication' => [
                'period' => $batch ? "{$batch->year}-{$batch->month}" : null,
                'faculty' => $publication['lecturers']->map(fn ($row) => [
                    'code' => $row['code'], 'name' => $row['name'], 'rank' => $row['rank'], 'faculty' => $row['faculty'],
                    'nonScopus' => $row['non_scopus'], 'scopus' => $row['scopus'], 'firstAuthor' => $row['first_author'], 'score' => $row['score'],
                ])->values()->all(),
                'publications' => $publication['publications']->map(fn ($row) => [
                    'code' => $row['code'], 'request' => $row['request'], 'author' => $row['author'], 'name' => $row['fm_author'] ?: $row['name'],
                    'title' => $row['title'], 'firstAuthor' => $row['first_author'], 'weight' => $row['weight'], 'category' => $row['submitted'],
                    'status' => $row['status'], 'type' => $row['kind'], 'index' => $row['type'], 'source' => $row['source'],
                    'paperSource' => $row['paper_source'], 'quartile' => $row['quartile'],
                ])->values()->all(),
            ],
            'comdev' => [
                'semester' => $comdev['semester'],
                'lecturers' => $comdev['lecturers']->map(fn ($row) => collect($row)->only(['code', 'name', 'activities', 'score', 'status'])->all())->values()->all(),
            ],
            'teaching' => [
                'semester' => $teaching['label'],
                'lecturers' => $teaching['lecturers']->map(fn ($row) => [
                    'code' => $row->kode_dosen, 'name' => $row->nama_dosen, 'type' => $row->tipe_dosen_detail ?: $row->tipe_dosen,
                    'faculty' => $row->tipe_faculty ?: $row->tipe_faculty_detail, 'score' => $number($row->score_tle),
                    'average' => $number($row->average_total_tle), 'cm' => $number($row->cm),
                    'students' => $count($row->jumlah_mahasiswa), 'respondents' => $count($row->jumlah_responden),
                ])->values()->all(),
            ],
            'selfDevelopment' => [
                'label' => $selfDevelopment['label'],
                'lecturers' => $selfDevelopment['lecturers']->map(fn ($row) => [
                    'code' => $row->kode_dosen, 'name' => $row->nama_dosen, 'type' => $row->tipe_dosen, 'status' => $row->status,
                    // Mandatory training attended of the total; NA when the lecturer has none.
                    'mandatory' => $row->kehadiran_pelatihan_wajib === null && $row->total_pelatihan_wajib === null ? 'NA'
                        : ($row->kehadiran_pelatihan_wajib ?? '—').' / '.($row->total_pelatihan_wajib ?? '—'),
                    'passRate' => $number($row->persen_lulus_pelatihan_wajib), 'internal' => $count($row->total_internal_binus),
                    'external' => $count($row->total_eksternal_pribadi), 'total' => $count($row->total_training),
                    'score' => $number($row->score), 'develop' => $row->develop,
                ])->values()->all(),
            ],
        ];
    }
}
