{{-- A period filter and the progress it shows; changing the filter reloads the panel. Pengajaran filters by semester. --}}
<form class="row g-3 align-items-end mb-6" data-cb-filter="{{ $tab }}">
    @if(($period ?? 'quarter') === 'semester')
        <div class="col-sm-4 col-lg-2">
            <label class="form-label fw-bold" for="cb-{{ $tab }}-filter-academic-year">Tahun akademik</label>
            <select class="form-select" name="academic_year" id="cb-{{ $tab }}-filter-academic-year">
                @foreach($academicYears as $year)<option value="{{ $year }}/{{ $year + 1 }}" @selected($year === $data['year'])>{{ $year }}/{{ $year + 1 }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-4 col-lg-3">
            <label class="form-label fw-bold" for="cb-{{ $tab }}-filter-semester">Semester</label>
            <select class="form-select" name="semester" id="cb-{{ $tab }}-filter-semester">
                @foreach(\App\Services\CharacterBuilding\CharacterBuildingTargets::SEMESTERS as $term => $semester)
                    <option value="{{ $semester }}" @selected($term === $data['term'])>{{ $semester }}</option>
                @endforeach
            </select>
        </div>
    @else
        <div class="col-sm-4 col-lg-2">
            <label class="form-label fw-bold" for="cb-{{ $tab }}-filter-year">Tahun</label>
            <select class="form-select" name="year" id="cb-{{ $tab }}-filter-year">
                @foreach($years as $year)<option value="{{ $year }}" @selected($year === $data['year'])>{{ $year }}</option>@endforeach
            </select>
        </div>
        <div class="col-sm-4 col-lg-3">
            <label class="form-label fw-bold" for="cb-{{ $tab }}-filter-quarter">Kuartal</label>
            <select class="form-select" name="quarter" id="cb-{{ $tab }}-filter-quarter">
                @foreach([1 => 'Jan–Mar', 2 => 'Apr–Jun', 3 => 'Jul–Sep', 4 => 'Okt–Des'] as $quarter => $months)
                    <option value="{{ $quarter }}" @selected($quarter === ($data['quarter'] ?? $data['term']))>Q{{ $quarter }} ({{ $months }})</option>
                @endforeach
            </select>
        </div>
    @endif
</form>
<div class="alert alert-danger" data-cb-panel-error="{{ $tab }}" role="alert" hidden></div>
<div data-cb-panel="{{ $tab }}" aria-live="polite">@include('characterbuilding::'.$view, ['data' => $data])</div>
