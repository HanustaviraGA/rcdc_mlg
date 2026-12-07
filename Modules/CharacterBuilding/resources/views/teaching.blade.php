{{-- Tab 3: the TLE of the CBDC lecturers in the upload of the semester; the realization is their average Average total TLE. --}}
@php($number = fn ($value) => $value === null ? '—' : \App\Services\CharacterBuilding\CharacterBuildingTargets::number((float) $value))
@if($data['batch'])
    <p class="text-muted mb-5">
        Sumber: upload TLE {{ $data['label'] }} ({{ $data['batch']->filename }}, sheet {{ $data['batch']->sheet }}).
        Realisasi adalah rata-rata Average total TLE dosen CBDC. Dosen CBDC adalah dosen dengan Gugus dosen Character Building pada file; baris tanpa Gugus dosen memakai Gugus Binaan pada data dosen.
        @if($data['others'] > 0)
            <span data-cb-upload-others>{{ $data['others'] }} dosen lain pada file tidak ditampilkan.</span>
        @endif
    </p>
@else
    <div class="alert alert-secondary mb-5">Belum ada upload Pengajaran untuk semester {{ $data['label'] }}. Unggah file TLE per dosen di atas, atau pilih semester lain.</div>
@endif
@include('characterbuilding::summary', ['summary' => $data['summary'], 'periodLabel' => $data['label'],
    'unit' => 'Average total TLE', 'realizationNote' => 'rata-rata '.$data['lecturers']->count().' dosen CBDC.'])
@if($data['batch'])
    <div class="d-flex flex-wrap gap-8 border rounded p-5 mb-6">
        <div><div class="text-muted fs-7">Dosen CBDC</div><div class="fs-3 fw-bold" data-cb-upload-stat="lecturers">{{ $data['lecturers']->count() }}</div></div>
        <div><div class="text-muted fs-7">Rata-rata Score TLE</div><div class="fs-3 fw-bold" data-cb-upload-stat="score">{{ $number($data['stats']['score']) }}</div></div>
    </div>
    @if($data['lecturers']->isEmpty())
        <p class="text-muted mb-0">Tidak ada dosen CBDC pada upload ini.</p>
    @else
        <div class="table-responsive">
            <table class="table table-row-bordered table-row-gray-200 align-middle fs-7 mb-0">
                <thead><tr class="fw-bold text-muted">
                    <th>Kode</th><th>Nama dosen</th><th>Tipe dosen</th><th>Tipe faculty</th><th class="text-end">Score TLE</th>
                    <th class="text-end">Average total TLE</th><th class="text-end">CM</th><th class="text-end">Mahasiswa</th><th class="text-end">Responden</th>
                </tr></thead>
                <tbody>
                    @foreach($data['lecturers'] as $row)
                        <tr>
                            <td>{{ $row->kode_dosen }}</td><td>{{ $row->nama_dosen }}</td>
                            <td>{{ $row->tipe_dosen_detail ?: ($row->tipe_dosen ?: '—') }}@if($row->tipe_dosen_detail && $row->tipe_dosen)<div class="text-muted fs-8">{{ $row->tipe_dosen }}</div>@endif</td>
                            <td>{{ $row->tipe_faculty ?: ($row->tipe_faculty_detail ?: '—') }}@if($row->tipe_faculty && $row->tipe_faculty_detail)<div class="text-muted fs-8">{{ $row->tipe_faculty_detail }}</div>@endif</td>
                            <td class="text-end fw-bold">{{ $number($row->score_tle) }}</td><td class="text-end">{{ $number($row->average_total_tle) }}</td>
                            <td class="text-end">{{ $number($row->cm) }}</td><td class="text-end">{{ $row->jumlah_mahasiswa ?? '—' }}</td><td class="text-end">{{ $row->jumlah_responden ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endif
