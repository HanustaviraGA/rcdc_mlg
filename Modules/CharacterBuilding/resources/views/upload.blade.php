{{-- The upload of a tab's workbook: period and file, then sheet, header row and column mapping to confirm. --}}
@php($definition = \App\Services\CharacterBuilding\CharacterBuildingUploads::KINDS[$kind])
@php($semester = $definition['period'] === 'semester')
@php($required = implode(', ', app(\App\Services\ColumnMapping\ColumnMapperService::class)->getMappingConfig($definition['mapping'])['required']))
<section class="border rounded p-6 mb-8" data-cb-upload="{{ $kind }}" aria-labelledby="cb-{{ $kind }}-upload-title">
    <h4 class="mb-1" id="cb-{{ $kind }}-upload-title">Upload data {{ $definition['source'] }}</h4>
    <p class="text-muted fs-7 mb-5">
        @if($semester)
            Unggah laporan Indeks TLE per dosen untuk satu semester (misalnya <em>Report TLE_Survey - S1_Reguler 2025 Ganjil - Per Dosen</em>).
        @else
            Unggah rekap pengembangan diri (pelatihan) per dosen untuk satu kuartal (misalnya <em>PD Q3</em>).
        @endif
        Kolom wajib: {{ $required }}. Baris judul di atas header dilewati otomatis. Semua dosen pada file disimpan; tab ini menampilkan dosen CBDC.
    </p>
    <form class="mb-0" data-cb-upload-form enctype="multipart/form-data" novalidate>
        <div class="row g-3 mb-3">
            @if($semester)
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label required" for="cb-{{ $kind }}-upload-academic-year">Tahun akademik</label>
                    <select class="form-select" name="academic_year" id="cb-{{ $kind }}-upload-academic-year">
                        @foreach($academicYears as $year)<option value="{{ $year }}/{{ $year + 1 }}" @selected($year === $defaultAcademicYear)>{{ $year }}/{{ $year + 1 }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label required" for="cb-{{ $kind }}-upload-semester">Semester</label>
                    <select class="form-select" name="semester" id="cb-{{ $kind }}-upload-semester">
                        @foreach(\App\Services\CharacterBuilding\CharacterBuildingTargets::SEMESTERS as $term)
                            <option value="{{ $term }}" @selected($term === (now()->month >= 3 && now()->month < 9 ? 'Genap' : 'Ganjil'))>{{ $term }}</option>
                        @endforeach
                    </select>
                </div>
            @else
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label required" for="cb-{{ $kind }}-upload-year">Tahun</label>
                    <select class="form-select" name="year" id="cb-{{ $kind }}-upload-year">
                        @foreach($years as $year)<option value="{{ $year }}" @selected($year === (int) now()->year)>{{ $year }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label class="form-label required" for="cb-{{ $kind }}-upload-quarter">Kuartal</label>
                    <select class="form-select" name="quarter" id="cb-{{ $kind }}-upload-quarter">
                        @foreach(range(1, 4) as $quarter)<option value="{{ $quarter }}" @selected($quarter === $currentQuarter)>Q{{ $quarter }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="col-lg-6">
                <label class="form-label required" for="cb-{{ $kind }}-upload-file">File Excel (.xlsx / .xlsb)</label>
                <input class="form-control" type="file" name="workbook" id="cb-{{ $kind }}-upload-file" accept=".xlsx,.xlsb" required>
            </div>
        </div>
        <p class="text-muted fs-8">Maksimal 20 MB. Unggah ulang mengganti data {{ $semester ? 'semester' : 'kuartal' }} yang dipilih; periode lain tetap tersimpan.</p>
        <div class="fs-7 mb-3" data-cb-part="status" role="status" aria-live="polite"></div>
        <button type="button" class="btn btn-sm btn-light-primary mb-4" data-cb-part="retry" hidden>Coba baca file kembali</button>
        <div class="row g-3 mb-4" data-cb-part="sheet-controls" hidden>
            <div class="col-md-8">
                <label class="form-label fw-bold" for="cb-{{ $kind }}-upload-sheet">Sheet data</label>
                <select class="form-select" name="sheet" id="cb-{{ $kind }}-upload-sheet"></select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold" for="cb-{{ $kind }}-upload-header-row">Baris header</label>
                <input class="form-control" type="number" name="header_row" id="cb-{{ $kind }}-upload-header-row" min="1" max="1000">
            </div>
        </div>
        <section class="border rounded p-5 mb-4" data-cb-part="mapping" aria-labelledby="cb-{{ $kind }}-mapping-title" hidden>
            <h5 id="cb-{{ $kind }}-mapping-title">Pemetaan kolom</h5>
            <p class="text-muted fs-7">Periksa usulan pemetaan dan contoh nilainya. Satu kolom Excel boleh dipetakan ke beberapa kolom sistem.</p>
            <div class="table-responsive">
                <table class="table table-row-bordered align-middle fs-7">
                    <thead><tr class="fw-bold text-muted"><th>Kolom sistem</th><th>Kolom Excel</th><th>Contoh nilai</th></tr></thead>
                    <tbody data-cb-part="mapping-rows"></tbody>
                </table>
            </div>
            <details class="mt-4">
                <summary class="text-primary">Lihat pratinjau data</summary>
                <div class="table-responsive mt-3">
                    <table class="table table-row-bordered fs-7"><thead data-cb-part="preview-head"></thead><tbody data-cb-part="preview-rows"></tbody></table>
                </div>
            </details>
            <p class="fs-7 mt-4" data-cb-part="mapping-status" role="status" aria-live="polite"></p>
            <button type="button" class="btn btn-sm btn-light-primary" data-cb-part="confirm" disabled>Konfirmasi pemetaan</button>
        </section>
        <button type="submit" class="btn btn-sm btn-primary" data-cb-part="submit" disabled>Import data {{ $definition['label'] }}</button>
        <div class="alert alert-danger mt-4" data-cb-part="errors" role="alert" style="white-space: pre-line" hidden></div>
        <div class="alert alert-success mt-4" data-cb-part="summary" role="status" style="white-space: pre-line" hidden></div>
    </form>
    <h5 class="mt-8 mb-3">Riwayat upload {{ $definition['label'] }}</h5>
    <div data-cb-part="history">@include('characterbuilding::upload_history', ['kind' => $kind, 'imports' => $imports])</div>
</section>
<h4 class="mb-4">Data {{ $definition['label'] }} dosen CBDC</h4>
