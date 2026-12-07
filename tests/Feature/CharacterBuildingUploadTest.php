<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\CharacterBuilding\CharacterBuildingUploads;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CreatesWorkbook;
use Tests\TestCase;

class CharacterBuildingUploadTest extends TestCase
{
    use CreatesWorkbook;

    private const MIGRATION = 'Modules/CharacterBuilding/database/migrations/2026_12_07_000000_create_character_building_uploads_tables.php';

    private const TLE_HEADERS = ['Periode', 'STRM', 'Gugus dosen', 'Kode Dosen', 'Nama Dosen', 'Score TLE', 'Average total TLE', 'CM',
        'Jumlah mahasiswa', 'Jumlah responden', 'Tipe Dosen_Detail', 'Tipe Dosen', 'Tipe Faculty', 'Tipe Faculty_Detail'];

    private const PD_HEADERS = ['No ', 'Kode Dosen', 'Nama Dosen', 'Faculty/School', 'Jurusan Program', 'Tipe Dosen', 'Homebase', 'Status',
        'Kehadiran Pelatihan Wajib', 'Total Pelatihan Wajib', '% Lulus Pelatihan Wajib', 'Total Internal BINUS',
        "Total EXT & Pribadi \n(Non BINUS) ", 'Total Training', 'Score', 'Develop? '];

    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Run PHP with -d extension=pdo_sqlite.');
        }
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(now()->setDate(2026, 12, 7));
        Schema::create('database_dosen_new', function (Blueprint $table) {
            $table->string('kode_dosen')->primary();
            $table->text('nama_dosen')->nullable();
            $table->text('nama_gugus_binaan')->nullable();
        });
        DB::table('database_dosen_new')->insert([
            ['kode_dosen' => 'D003', 'nama_dosen' => 'Dosen Tanpa Gugus', 'nama_gugus_binaan' => 'Character Building'],
        ]);
        (require base_path('Modules/CharacterBuilding/database/migrations/2026_11_04_000000_create_character_building_targets_table.php'))->up();
        (require base_path(self::MIGRATION))->up();
    }

    protected function tearDown(): void
    {
        $this->removeWorkbooks();
        $this->travelBack();
        parent::tearDown();
    }

    public function test_tle_preview_skips_the_title_row_and_suggests_every_column(): void
    {
        $this->postJson(route('characterbuilding.uploads.preview'), ['kind' => 'pengajaran', 'workbook' => $this->tle()])->assertUnauthorized();
        $this->actingAs((new User)->forceFill(['id' => 1]));

        $preview = $this->postJson(route('characterbuilding.uploads.preview'), ['kind' => 'pengajaran', 'workbook' => $this->tle()])->assertOk();
        $preview->assertJsonPath('sheet', 'TLE - Per Dosen')->assertJsonPath('header_row', 3)
            ->assertJsonPath('headers', self::TLE_HEADERS)
            ->assertJsonPath('mapping_config.required', ['kode_dosen' => 'Kode Dosen', 'nama_dosen' => 'Nama Dosen', 'score_tle' => 'Score TLE']);
        $this->assertSame([
            'kode_dosen' => 3, 'nama_dosen' => 4, 'score_tle' => 5, 'periode' => 0, 'strm' => 1, 'gugus_dosen' => 2, 'average_total_tle' => 6,
            'cm' => 7, 'jumlah_mahasiswa' => 8, 'jumlah_responden' => 9, 'tipe_dosen_detail' => 10, 'tipe_dosen' => 11, 'tipe_faculty' => 12,
            'tipe_faculty_detail' => 13,
        ], $preview->json('suggested_mapping'));
        $this->assertSame(['D7051', 'D6701', 'D9001'], array_column($preview->json('preview_data'), 3));

        // Another header row can be chosen; an empty row is not a header.
        $this->postJson(route('characterbuilding.uploads.preview'), ['kind' => 'pengajaran', 'workbook' => $this->tle(), 'header_row' => 1])
            ->assertOk()->assertJsonPath('header_row', 1)->assertJsonPath('headers.0', 'Indeks TLE  S1 Reguler 2025 Ganjil per Dosen');
        $this->postJson(route('characterbuilding.uploads.preview'), ['kind' => 'pengajaran', 'workbook' => $this->tle(), 'header_row' => 2])
            ->assertUnprocessable()->assertJsonValidationErrors(['header_row' => 'Baris header tidak tersedia pada sheet ini.']);
        $this->postJson(route('characterbuilding.uploads.preview'), ['kind' => 'pengajaran', 'workbook' => $this->tle(), 'sheet' => 'Lainnya'])
            ->assertUnprocessable()->assertJsonValidationErrors('workbook');
        $this->postJson(route('characterbuilding.uploads.preview'), ['kind' => 'lainnya', 'workbook' => $this->tle()])->assertJsonValidationErrors('kind');
    }

    public function test_tle_upload_stores_every_column_and_replaces_its_semester(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1]));
        $response = $this->upload('pengajaran', $this->tle(), ['academic_year' => '2025/2026', 'semester' => 'Ganjil'], 3)->assertOk()
            ->assertJsonPath('message', 'Import Pengajaran 2025/2026 Ganjil selesai: 3 dosen, 2 di antaranya dosen CBDC.')
            ->assertJsonPath('period', ['academic_year' => '2025/2026', 'semester' => 'Ganjil'])
            ->assertJsonPath('warnings', []);
        $this->assertStringContainsString('data-cb-upload-period="2025/2026 Ganjil"', $response->json('history_html'));
        $this->assertStringContainsString('report-tle.xlsx', $response->json('history_html'));

        $batch = DB::table('character_building_teaching_imports')->first();
        $this->assertEquals(['year_start' => 2025, 'semester' => 'Ganjil', 'sheet' => 'TLE - Per Dosen', 'header_row' => 3, 'lecturer_count' => 3],
            collect((array) $batch)->only(['year_start', 'semester', 'sheet', 'header_row', 'lecturer_count'])->all());
        $row = (array) DB::table('character_building_teaching_lecturers')->where('kode_dosen', 'D7051')
            ->first(array_keys(CharacterBuildingUploads::KINDS['pengajaran']['fields']));
        $this->assertEquals([
            'periode' => '2025', 'strm' => '1', 'gugus_dosen' => 'Character Building (Binus Malang)', 'kode_dosen' => 'D7051',
            'nama_dosen' => 'Romanus Piter, S.Fil., M.Fil.', 'score_tle' => 5, 'average_total_tle' => 5.38, 'cm' => 5.38,
            'jumlah_mahasiswa' => 270, 'jumlah_responden' => 150, 'tipe_dosen_detail' => 'Faculty Member', 'tipe_dosen' => 'FM',
            'tipe_faculty' => 'Professional Faculty', 'tipe_faculty_detail' => 'Professional Faculty(A)',
        ], $row);
        $this->assertSame(3, DB::table('character_building_teaching_lecturers')->count());

        // The panel shows the CBDC lecturers of the semester; other groups are counted but hidden.
        $html = $this->postJson(route('characterbuilding.read'), ['tab' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Ganjil'])
            ->assertOk()->json('html');
        $this->assertStringContainsString('Romanus Piter', $html);
        $this->assertStringContainsString('Gedong Maulana Kabir', $html);
        $this->assertStringNotContainsString('Dosen Informatika', $html);
        $this->assertStringContainsString('1 dosen lain pada file tidak ditampilkan.', $html);
        $this->assertMatchesRegularExpression('/data-cb-upload-stat="lecturers">2</', $html);
        $this->assertMatchesRegularExpression('/data-cb-upload-stat="score">4,5</', $html);
        // The realization is the average Average total TLE of the CBDC lecturers.
        $this->assertMatchesRegularExpression('/data-cb-stat="realization">5,17</', $html);
        $this->assertStringContainsString('Average total TLE rata-rata 2 dosen CBDC.', $html);
        $this->assertStringContainsString('Belum ditetapkan; isi pada tab Target Skor.', $html);
        $this->assertStringContainsString('Belum ada upload Pengajaran untuk semester 2025/2026 Genap.',
            $this->postJson(route('characterbuilding.read'), ['tab' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Genap'])->json('html'));
        $this->postJson(route('characterbuilding.read'), ['tab' => 'pengajaran', 'year' => 2025, 'quarter' => 1])->assertUnprocessable();
        $this->postJson(route('characterbuilding.read'), ['tab' => 'pengajaran', 'academic_year' => '2025/2027', 'semester' => 'Ganjil'])
            ->assertJsonValidationErrors(['academic_year' => 'Tahun akademik harus berurutan, misalnya 2025/2026.']);

        // Uploading the semester again replaces its rows; a Periode of another year is reported.
        $this->upload('pengajaran', $this->tle([['2024', '1', 'Character Building (Binus Malang)', 'D7051', 'Romanus Piter', '4', '', '', '', '', '', '', '', '']]),
            ['academic_year' => '2025/2026', 'semester' => 'Ganjil'], 3)->assertOk()
            ->assertJsonPath('message', 'Import Pengajaran 2025/2026 Ganjil selesai: 1 dosen, 1 di antaranya dosen CBDC. Data periode ini sebelumnya diganti.')
            ->assertJsonPath('warnings', ['Kolom Periode berisi 2024, berbeda dari tahun akademik 2025/2026 Ganjil. Pastikan periode upload sudah benar.']);
        $this->assertSame(1, DB::table('character_building_teaching_imports')->count());
        $this->assertSame([['D7051', '4.00']], DB::table('character_building_teaching_lecturers')->get()
            ->map(fn ($row) => [$row->kode_dosen, number_format((float) $row->score_tle, 2)])->all());
        $this->assertNull(DB::table('character_building_teaching_lecturers')->value('average_total_tle'));

        // Other semesters stay; the page shows the latest uploaded semester.
        $this->upload('pengajaran', $this->tle(), ['academic_year' => '2025/2026', 'semester' => 'Genap'], 3)->assertOk();
        $this->assertSame(2, DB::table('character_building_teaching_imports')->count());
        $page = base64_decode($this->getJson(route('characterbuilding.index'))->json('page'));
        $this->assertStringContainsString('Sumber: upload TLE 2025/2026 Genap', $page);
        $this->assertMatchesRegularExpression('/id="cb-pengajaran-filter-semester">\s*<option value="Ganjil" >Ganjil<\/option>\s*<option value="Genap" selected>/', $page);
    }

    public function test_self_development_upload_reads_the_report_below_its_title_rows(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1]));
        $preview = $this->postJson(route('characterbuilding.uploads.preview'), ['kind' => 'pengembangan_diri', 'workbook' => $this->pd()])->assertOk()
            ->assertJsonPath('header_row', 5)->assertJsonPath('sheet', 'Sheet1');
        $this->assertSame([
            'kode_dosen' => 1, 'nama_dosen' => 2, 'score' => 14, 'nomor' => 0, 'faculty_school' => 3, 'jurusan_program' => 4, 'tipe_dosen' => 5,
            'homebase' => 6, 'status' => 7, 'kehadiran_pelatihan_wajib' => 8, 'total_pelatihan_wajib' => 9, 'persen_lulus_pelatihan_wajib' => 10,
            'total_internal_binus' => 11, 'total_eksternal_pribadi' => 12, 'total_training' => 13, 'develop' => 15,
        ], $preview->json('suggested_mapping'));

        $this->upload('pengembangan_diri', $this->pd(), ['year' => 2026, 'quarter' => 3], 5)->assertOk()
            ->assertJsonPath('message', 'Import Pengembangan Diri 2026 Q3 selesai: 4 dosen, 3 di antaranya dosen CBDC.')
            ->assertJsonPath('period', ['year' => '2026', 'quarter' => '3']);
        $rows = DB::table('character_building_selfdev_lecturers')->orderBy('source_row')->get()->keyBy('kode_dosen');
        // NA is empty, and a pass rate is stored in percent.
        $this->assertEquals([
            'nomor' => '1139', 'kode_dosen' => 'D6071', 'nama_dosen' => 'Priskardus Hermanto Candra, S.S., M.Hum.', 'faculty_school' => 'CBDC',
            'jurusan_program' => 'Character Building (Malang)', 'tipe_dosen' => 'FMSTR', 'homebase' => 'Binus Malang', 'status' => 'AKTIF',
            'kehadiran_pelatihan_wajib' => null, 'total_pelatihan_wajib' => null, 'persen_lulus_pelatihan_wajib' => null,
            'total_internal_binus' => 1, 'total_eksternal_pribadi' => 0, 'total_training' => 1, 'score' => 4, 'develop' => 'Had been',
        ], collect((array) $rows['D6071'])->only(array_keys(CharacterBuildingUploads::KINDS['pengembangan_diri']['fields']))->all());
        $this->assertEquals([1, 1, 100.0], [$rows['D6337']->kehadiran_pelatihan_wajib, $rows['D6337']->total_pelatihan_wajib, $rows['D6337']->persen_lulus_pelatihan_wajib]);
        $this->assertEquals(50.0, $rows['D003']->persen_lulus_pelatihan_wajib);
        $this->assertSame(5, (int) DB::table('character_building_selfdev_imports')->value('header_row'));

        $html = $this->postJson(route('characterbuilding.read'), ['tab' => 'pengembangan_diri', 'year' => 2026, 'quarter' => 3])->assertOk()->json('html');
        // D003 has no group on the file, and Character Building as Gugus Binaan in the Data Center.
        $this->assertStringContainsString('Dosen Tanpa Gugus', $html);
        $this->assertStringNotContainsString('Dosen Informatika', $html);
        $this->assertMatchesRegularExpression('/data-cb-upload-stat="lecturers">3</', $html);
        $this->assertMatchesRegularExpression('/data-cb-stat="realization">5</', $html);
        $this->assertMatchesRegularExpression('/data-cb-upload-stat="training">6</', $html);
        $this->assertStringContainsString('<td class="text-end">1 / 1</td>', $html);
        $this->assertStringContainsString('<td class="text-end">100%</td>', $html);
        $this->assertStringContainsString('Belum ada upload Pengembangan Diri untuk 2026 Q2.',
            $this->postJson(route('characterbuilding.read'), ['tab' => 'pengembangan_diri', 'year' => 2026, 'quarter' => 2])->json('html'));
    }

    public function test_bad_rows_and_mappings_keep_the_previous_upload(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1]));
        $period = ['academic_year' => '2025/2026', 'semester' => 'Ganjil'];
        $this->upload('pengajaran', $this->tle(), $period, 3)->assertOk();
        $mapping = $this->mapping(self::TLE_HEADERS, 'cb_teaching');

        $this->upload('pengajaran', $this->tle(), $period, 3, ['score_tle' => null] + $mapping)->assertUnprocessable()
            ->assertJsonValidationErrors(['column_mapping' => "Kolom 'Score TLE' wajib dipetakan"]);
        $this->upload('pengajaran', $this->tle(), $period, 3, ['score_tle' => 40] + $mapping)->assertJsonValidationErrors('column_mapping');
        $this->upload('pengajaran', $this->tle(), $period, 2)->assertJsonValidationErrors(['header_row' => 'Baris header tidak valid.']);
        $this->upload('pengajaran', $this->tle(), ['academic_year' => '2025/2026', 'semester' => 'Pendek'], 3)->assertJsonValidationErrors('semester');
        $this->upload('pengembangan_diri', $this->pd(), ['year' => 2026, 'quarter' => 5], 5)->assertJsonValidationErrors('quarter');

        $row = fn (string $code, string $score, string $students = '10') => ['2025', '1', 'Character Building', $code, 'Dosen '.$code, $score, '', '', $students, '', '', '', '', ''];
        $this->upload('pengajaran', $this->tle([$row('D1', 'NA')]), $period, 3)
            ->assertJsonValidationErrors(['workbook' => 'Baris 4: Score TLE kosong. Baris dilewati. Data sebelumnya tetap tersimpan.']);
        $this->upload('pengajaran', $this->tle([$row('D1', 'lima')]), $period, 3)
            ->assertJsonValidationErrors(['workbook' => 'Baris 4: Score TLE harus berupa angka antara 0 dan 999999,99. Baris dilewati. Data sebelumnya tetap tersimpan.']);
        $this->upload('pengajaran', $this->tle([$row('D1', '5', '2,5')]), $period, 3)
            ->assertJsonValidationErrors(['workbook' => 'Baris 4: Jumlah mahasiswa harus berupa angka bulat 0 atau lebih; nilai dikosongkan. Data sebelumnya tetap tersimpan.']);
        $this->upload('pengajaran', $this->tle([$row('D1', '5'), $row('d1', '4')]), $period, 3)
            ->assertJsonValidationErrors(['workbook' => 'Baris 5: Kode Dosen d1 sudah ada pada baris 4. Baris dilewati. Data sebelumnya tetap tersimpan.']);
        $this->upload('pengajaran', $this->tle([], false), $period, 3)
            ->assertJsonValidationErrors(['workbook' => 'Tidak ada data dosen yang dapat diimpor. Data sebelumnya tetap tersimpan.']);
        $this->assertSame(3, DB::table('character_building_teaching_lecturers')->count());

        // With force import on, those rows are skipped or their values left empty, with warnings.
        config(['imports.force.character_building' => true]);
        $this->upload('pengajaran', $this->tle([$row('D1', '5', '2,5'), $row('D2', 'NA'), $row('d1', '4')]), $period, 3)->assertOk()
            ->assertJsonPath('summary.skipped_rows', 2)->assertJsonPath('summary.force_import', true)
            ->assertJsonPath('warnings', [
                'Baris 4: Jumlah mahasiswa harus berupa angka bulat 0 atau lebih; nilai dikosongkan.',
                'Baris 5: Score TLE kosong. Baris dilewati.',
                'Baris 6: Kode Dosen d1 sudah ada pada baris 4. Baris dilewati.',
            ]);
        $this->assertSame([['D1', null]], DB::table('character_building_teaching_lecturers')->get(['kode_dosen', 'jumlah_mahasiswa'])
            ->map(fn ($row) => [$row->kode_dosen, $row->jumlah_mahasiswa])->all());
    }

    public function test_an_upload_can_be_deleted(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1]));
        $this->upload('pengembangan_diri', $this->pd(), ['year' => 2026, 'quarter' => 3], 5)->assertOk();
        $this->upload('pengembangan_diri', $this->pd(), ['year' => 2026, 'quarter' => 2], 5)->assertOk();
        $id = DB::table('character_building_selfdev_imports')->where('quarter', 3)->value('id');

        $response = $this->deleteJson(route('characterbuilding.uploads.destroy', ['pengembangan_diri', $id]))->assertOk()
            ->assertJsonPath('message', 'Upload Pengembangan Diri 2026 Q3 dihapus.')->assertJsonPath('period', ['year' => '2026', 'quarter' => '3']);
        $this->assertStringNotContainsString('2026 Q3', $response->json('history_html'));
        $this->assertStringContainsString('data-cb-upload-period="2026 Q2"', $response->json('history_html'));
        $this->assertSame(4, DB::table('character_building_selfdev_lecturers')->count());
        $this->deleteJson(route('characterbuilding.uploads.destroy', ['pengembangan_diri', $id]))->assertJsonValidationErrors('id');
        // An id of the other tab is not found there.
        $this->deleteJson(route('characterbuilding.uploads.destroy', ['pengajaran', DB::table('character_building_selfdev_imports')->value('id')]))
            ->assertJsonValidationErrors('id');
        $this->deleteJson('/backoffice/characterbuilding/uploads/lainnya/1')->assertNotFound();
        auth()->logout();
        $this->deleteJson(route('characterbuilding.uploads.destroy', ['pengembangan_diri', 1]))->assertUnauthorized();
    }

    public function test_teaching_and_self_development_earn_the_score_of_the_targets_they_reach(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1]));
        $target = fn (array $data) => $this->postJson(route('characterbuilding.create'), $data)->assertOk();
        // Pengajaran targets are set per semester of the academic year.
        $target(['category' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Ganjil', 'target' => 5, 'score' => 60]);
        $target(['category' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Genap', 'target' => 5.3, 'score' => 80]);
        $target(['category' => 'pengembangan_diri', 'year' => 2026, 'quarter' => 3, 'target' => 5, 'score' => 70]);
        $this->upload('pengajaran', $this->tle(), ['academic_year' => '2025/2026', 'semester' => 'Ganjil'], 3)->assertOk();
        $this->upload('pengembangan_diri', $this->pd(), ['year' => 2026, 'quarter' => 3], 5)->assertOk();

        // The average Average total TLE of the CBDC lecturers, (5,38 + 4,96) / 2, reaches the Ganjil target 5.
        $html = $this->postJson(route('characterbuilding.read'), ['tab' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Ganjil'])->json('html');
        $this->assertSame(['5,17', '5', '60'], $this->stats($html, 'data-cb-stat'));
        $this->assertStringContainsString('Target 2025/2026 Ganjil', $html);
        $this->assertStringContainsString('Tercapai', $html);
        $this->assertStringContainsString('Kurang 0,13 untuk skor 80 (target 5,3).', $html);
        // The average Score of the CBDC lecturers, (4 + 5 + 6) / 3.
        $html = $this->postJson(route('characterbuilding.read'), ['tab' => 'pengembangan_diri', 'year' => 2026, 'quarter' => 3])->json('html');
        $this->assertSame(['5', '5', '70'], $this->stats($html, 'data-cb-stat'));
        $this->assertStringContainsString('Skor maksimal.', $html);
        // Without an upload the target is still shown.
        $this->assertSame(['—', '5,3', '—'], $this->stats($this->postJson(route('characterbuilding.read'),
            ['tab' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Genap'])->json('html'), 'data-cb-stat'));
        // The Target Skor tab says what the targets measure.
        $this->assertStringContainsString('Target berupa rata-rata Average total TLE dosen CBDC',
            base64_decode($this->getJson(route('characterbuilding.index'))->json('page')));
    }

    public function test_public_cbdc_dashboard_shows_the_four_areas(): void
    {
        $this->actingAs((new User)->forceFill(['id' => 1]));
        foreach ([
            ['category' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Ganjil', 'target' => 5, 'score' => 60],
            ['category' => 'pengajaran', 'academic_year' => '2025/2026', 'semester' => 'Genap', 'target' => 5.1, 'score' => 80],
            ['category' => 'pengembangan_diri', 'year' => 2026, 'quarter' => 1, 'target' => 4, 'score' => 50],
            ['category' => 'pengembangan_diri', 'year' => 2026, 'quarter' => 3, 'target' => 6, 'score' => 90],
        ] as $data) {
            $this->postJson(route('characterbuilding.create'), $data)->assertOk();
        }
        // Genap 2025/2026 holds most of Q2 and Q3 2026.
        $this->upload('pengajaran', $this->tle(), ['academic_year' => '2025/2026', 'semester' => 'Genap'], 3)->assertOk();
        $this->upload('pengembangan_diri', $this->pd(), ['year' => 2026, 'quarter' => 3], 5)->assertOk();
        auth()->logout();

        $response = $this->get(route('cbdc-dashboard', ['year' => 2026, 'quarter' => 3]))->assertOk();
        $page = $response->getContent();
        $this->assertStringNotContainsString('Coming Soon', $page);
        $this->assertSame(['5,17', '5,1', '80'], $this->area($page, 'pengajaran'));
        $this->assertSame(['5', '6', '50'], $this->area($page, 'pengembangan_diri'));
        $this->assertStringContainsString('Upload TLE semester 2025/2026 Genap.', $page);
        $this->assertStringContainsString('Kurang 1 untuk skor 90 (target 6).', $page);
        $this->assertMatchesRegularExpression('/data-cbdc-stamp="pengajaran">80<\/b><span>Skor Pengajaran/', $page);
        $this->assertMatchesRegularExpression('/data-cbdc-stamp="pengembangan_diri">50<\/b><span>Skor Pengembangan Diri/', $page);
        $this->assertSame(['publikasi', 'pengajaran', 'comdev', 'pengembangan_diri'],
            preg_match_all('/data-cbdc-trend="([a-z_]+)"/', $page, $trends) ? $trends[1] : []);

        // Each quarter of the year: Pengajaran by its semester, Pengembangan Diri by its own upload.
        preg_match('/data-cbdc-trend="pengajaran">.*?<\/article>/s', $page, $trend);
        preg_match_all('/<td class="cbdc-muted">([^<]*)<\/td>\s*<td>\s*<strong>([^<]*)<\/strong>/', $trend[0], $rows);
        $this->assertSame(['—', '2025/2026 Genap', '2025/2026 Genap', '—'], $rows[1]);
        $this->assertSame(['—', '5,17', '5,17', '—'], $rows[2]);
        preg_match('/data-cbdc-trend="pengembangan_diri">.*?<\/article>/s', $page, $trend);
        preg_match_all('/<td class="cbdc-muted">([^<]*)<\/td>/', $trend[0], $rows);
        $this->assertSame(['—', '—', 'pd-q3.xlsx', '—'], $rows[1]);

        // The lecturer details open a list of the CBDC lecturers of each upload.
        $this->assertSame(['2', '5,17', '4,5'], $this->detail($page, 'pengajaran'));
        $this->assertSame(['3', '5', '6'], $this->detail($page, 'pengembangan_diri'));
        $this->assertMatchesRegularExpression('/data-cbdc-open="pengajaran"[^>]*aria-controls="cbdcTeachingDetail"\s*>List dosen/', $page);
        $this->assertMatchesRegularExpression('/data-cbdc-open="pengembangan_diri"[^>]*aria-controls="cbdcSelfDevelopmentDetail"\s*>List dosen/', $page);
        $this->assertStringContainsString('<dialog class="pd-dialog cd-dialog" id="cbdcTeachingDetail"', $page);
        $this->assertStringContainsString('<dialog class="pd-dialog cd-dialog" id="cbdcSelfDevelopmentDetail"', $page);
        $details = $response->viewData('cbdc')['details'];
        $this->assertSame('2025/2026 Genap', $details['teaching']['semester']);
        $this->assertSame([
            'code' => 'D6701', 'name' => 'Gedong Maulana Kabir, S.Ag., M.A.', 'type' => 'Subject Content Specialist', 'faculty' => 'Functional Faculty',
            'score' => 4.0, 'average' => 4.96, 'cm' => 4.95, 'students' => 287, 'respondents' => 117,
        ], $details['teaching']['lecturers'][0]);
        $this->assertSame(['D6701', 'D7051'], array_column($details['teaching']['lecturers'], 'code'));
        $this->assertSame('2026 Q3', $details['selfDevelopment']['label']);
        $this->assertSame([['D003', '1 / 2', 50.0], ['D6337', '1 / 1', 100.0], ['D6071', 'NA', null]],
            array_map(fn ($row) => [$row['code'], $row['mandatory'], $row['passRate']], $details['selfDevelopment']['lecturers']));
        $this->assertSame(['internal' => 1, 'external' => 0, 'total' => 1, 'score' => 4.0, 'develop' => 'Had been'],
            collect($details['selfDevelopment']['lecturers'][2])->only(['score', 'internal', 'external', 'total', 'develop'])->all());

        // Q4 uses Ganjil 2026/2027, which has neither an upload nor targets.
        $page = $this->get(route('cbdc-dashboard', ['year' => 2026, 'quarter' => 4]))->assertOk()->getContent();
        $this->assertSame(['—', '—', '—'], $this->area($page, 'pengajaran'));
        $this->assertStringContainsString('Belum ada upload Pengajaran untuk semester 2026/2027 Ganjil.', $page);
        $this->assertMatchesRegularExpression('/data-cbdc-open="pengajaran"[^>]*disabled[^>]*>List dosen/', $page);
    }

    public function test_migration_rolls_back(): void
    {
        (require base_path(self::MIGRATION))->down();
        foreach (['character_building_teaching_imports', 'character_building_teaching_lecturers', 'character_building_selfdev_imports',
            'character_building_selfdev_lecturers'] as $table) {
            $this->assertFalse(Schema::hasTable($table));
        }
        $this->getJson(route('characterbuilding.index'))->assertOk();
        $this->actingAs((new User)->forceFill(['id' => 1]));
        $this->upload('pengajaran', $this->tle(), ['academic_year' => '2025/2026', 'semester' => 'Ganjil'], 3)
            ->assertJsonValidationErrors(['workbook' => 'Migrasi upload Character Building belum dijalankan.']);
    }

    /** @return list<string> the realization, target and score of a summary */
    private function stats(string $html, string $attribute): array
    {
        preg_match_all('/'.$attribute.'="(?:realization|target|score)">([^<]*)</', $html, $stats);

        return $stats[1];
    }

    /** @return list<string> realization, target and score of an area card of the public dashboard */
    private function area(string $page, string $area): array
    {
        preg_match('/data-cbdc-area="'.$area.'">(.*?)<\/article>/s', $page, $card);

        return $this->stats($card[1], 'data-cbdc-stat');
    }

    /** @return list<string> the three numbers of a lecturer detail card of the public dashboard */
    private function detail(string $page, string $area): array
    {
        preg_match('/data-cbdc-detail="'.$area.'">(.*?)<\/article>/s', $page, $card);
        preg_match_all('/<dd>([^<]*)<\/dd>/', $card[1], $stats);

        return $stats[1];
    }

    private function upload(string $kind, UploadedFile $file, array $period, int $headerRow, ?array $mapping = null)
    {
        $type = CharacterBuildingUploads::KINDS[$kind]['mapping'];
        $mapping ??= $this->mapping($kind === 'pengajaran' ? self::TLE_HEADERS : self::PD_HEADERS, $type);

        return $this->postJson(route('characterbuilding.uploads.store'), $period + ['kind' => $kind, 'workbook' => $file,
            'sheet' => $kind === 'pengajaran' ? 'TLE - Per Dosen' : 'Sheet1', 'header_row' => $headerRow, 'column_mapping' => json_encode($mapping)]);
    }

    private function mapping(array $headers, string $type): array
    {
        return app(\App\Services\ColumnMapping\ColumnMapperService::class)->suggestMapping(array_map('trim', $headers), $type);
    }

    /** A TLE report as exported: a title row, an empty row, the header on row 3. */
    private function tle(?array $rows = null, bool $withRows = true): UploadedFile
    {
        $rows ??= [
            ['2025', '1', 'Character Building (Binus Malang)', 'D7051', 'Romanus Piter, S.Fil., M.Fil.', '5', '5.38', '5.38', '270', '150',
                'Faculty Member', 'FM', 'Professional Faculty', 'Professional Faculty(A)'],
            ['2025', '1', 'Character Building (Binus Malang)', 'D6701', 'Gedong Maulana Kabir, S.Ag., M.A.', '4', '4.96', '4.95', '287', '117',
                'Subject Content Specialist', 'FM', 'Functional Faculty', 'Functional Faculty(A)'],
            ['2025', '1', 'Computer Science (Binus Malang)', 'D9001', 'Dosen Informatika', '6', '5.9', '5.9', '100', '50',
                'Faculty Member', 'FM', 'Functional Faculty', 'Functional Faculty(A)'],
        ];
        $path = $this->makeWorkbook(['TLE - Per Dosen' => [['Indeks TLE  S1 Reguler 2025 Ganjil per Dosen'], [], self::TLE_HEADERS, ...($withRows ? $rows : [])]]);

        return new UploadedFile($path, 'report-tle.xlsx', null, null, true);
    }

    /** A self-development report: period notes and grouped headers above the header on row 5. */
    private function pd(): UploadedFile
    {
        $path = $this->makeWorkbook(['Sheet1' => [
            [],
            ['Periode KPI FM', '', '1 Januari - 31 Desember 2026'],
            ['*berdasarkan data FM dr LRC per Agustus 2026'],
            ['', '', '', '', '', '', '', '', 'Pelatihan Wajib', '', '', 'Jumlah Training (1 Januari - 30 Desember 2026)'],
            self::PD_HEADERS,
            ['1139', 'D6071', 'Priskardus Hermanto Candra, S.S., M.Hum.', 'CBDC', 'Character Building (Malang)', 'FMSTR', 'Binus Malang', 'AKTIF',
                'NA', 'NA', 'NA', '1', '0', '1', '4', 'Had been'],
            ['1301', 'D6337', 'Mufidah Nur Amalia, S.Pd., M.Pd.', 'CBDC', 'Character Building (Malang)', 'FM', 'Binus Malang', 'AKTIF',
                '1', '1', '100%', '2', '1', '3', '5', 'Had been'],
            ['1400', 'D003', 'Dosen Tanpa Gugus', '', '', 'FM', 'Binus Malang', 'AKTIF', '1', '2', '0.5', '2', '0', '2', '6', 'Had been'],
            ['1500', 'D9001', 'Dosen Informatika', 'SoCS', 'Computer Science', 'FM', 'Binus Malang', 'AKTIF', 'NA', 'NA', 'NA', '9', '9', '18', '6', 'Had been'],
        ]]);

        return new UploadedFile($path, 'pd-q3.xlsx', null, null, true);
    }
}
