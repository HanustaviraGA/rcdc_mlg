<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uploads of the Pengajaran tab (TLE report per lecturer, per semester) and the Pengembangan
 * Diri tab (training report per lecturer, per quarter). The lecturer columns follow the headers
 * of those reports; every row of the file is kept and the tabs show the CBDC lecturers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('character_building_teaching_imports', function (Blueprint $table) {
            $table->id();
            // First year of the academic year, and Ganjil or Genap.
            $table->unsignedSmallInteger('year_start');
            $table->string('semester', 10);
            $table->string('filename');
            $table->string('sheet');
            $table->unsignedInteger('header_row');
            $table->json('column_mapping');
            $table->unsignedInteger('lecturer_count');
            $table->timestamps();
            $table->unique(['year_start', 'semester']);
        });
        Schema::create('character_building_teaching_lecturers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('character_building_teaching_imports')->cascadeOnDelete();
            $table->unsignedInteger('source_row');
            // Periode, STRM and Gugus dosen.
            $table->string('periode', 50)->nullable();
            $table->string('strm', 50)->nullable();
            $table->string('gugus_dosen')->nullable();
            $table->string('kode_dosen', 50);
            $table->string('nama_dosen');
            $table->decimal('score_tle', 8, 2);
            $table->decimal('average_total_tle', 8, 2)->nullable();
            $table->decimal('cm', 8, 2)->nullable();
            $table->unsignedInteger('jumlah_mahasiswa')->nullable();
            $table->unsignedInteger('jumlah_responden')->nullable();
            // Tipe Dosen_Detail, Tipe Dosen, Tipe Faculty and Tipe Faculty_Detail.
            $table->string('tipe_dosen_detail')->nullable();
            $table->string('tipe_dosen')->nullable();
            $table->string('tipe_faculty')->nullable();
            $table->string('tipe_faculty_detail')->nullable();
            $table->unique(['import_id', 'source_row'], 'cb_teaching_lecturers_row_unique');
            $table->index('kode_dosen');
        });
        Schema::create('character_building_selfdev_imports', function (Blueprint $table) {
            $table->id();
            // Calendar year and quarter 1–4.
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('quarter');
            $table->string('filename');
            $table->string('sheet');
            $table->unsignedInteger('header_row');
            $table->json('column_mapping');
            $table->unsignedInteger('lecturer_count');
            $table->timestamps();
            $table->unique(['year', 'quarter']);
        });
        Schema::create('character_building_selfdev_lecturers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('character_building_selfdev_imports')->cascadeOnDelete();
            $table->unsignedInteger('source_row');
            // The No column of the report.
            $table->string('nomor', 50)->nullable();
            $table->string('kode_dosen', 50);
            $table->string('nama_dosen');
            $table->string('faculty_school')->nullable();
            $table->string('jurusan_program')->nullable();
            $table->string('tipe_dosen')->nullable();
            $table->string('homebase')->nullable();
            $table->string('status')->nullable();
            // Pelatihan Wajib: attended, total, and the pass rate in percent (0–100). NA is stored as null.
            $table->unsignedInteger('kehadiran_pelatihan_wajib')->nullable();
            $table->unsignedInteger('total_pelatihan_wajib')->nullable();
            $table->decimal('persen_lulus_pelatihan_wajib', 6, 2)->nullable();
            // Jumlah Training: Internal BINUS, EXT & Pribadi (Non BINUS), and their total.
            $table->unsignedInteger('total_internal_binus')->nullable();
            $table->unsignedInteger('total_eksternal_pribadi')->nullable();
            $table->unsignedInteger('total_training')->nullable();
            $table->decimal('score', 8, 2);
            // Develop?
            $table->string('develop')->nullable();
            $table->unique(['import_id', 'source_row'], 'cb_selfdev_lecturers_row_unique');
            $table->index('kode_dosen');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('character_building_selfdev_lecturers');
        Schema::dropIfExists('character_building_selfdev_imports');
        Schema::dropIfExists('character_building_teaching_lecturers');
        Schema::dropIfExists('character_building_teaching_imports');
    }
};
