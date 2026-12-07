{{-- Tab 5: the training and self-development score of the CBDC lecturers in the upload of the quarter; the realization is their average Score. --}}
@php($number = fn ($value) => $value === null ? '—' : \App\Services\CharacterBuilding\CharacterBuildingTargets::number((float) $value))
@if($data['batch'])
    <p class="text-muted mb-5">
        Sumber: upload Pengembangan Diri {{ $data['label'] }} ({{ $data['batch']->filename }}, sheet {{ $data['batch']->sheet }}).
        Realisasi adalah rata-rata Score dosen CBDC. Dosen CBDC adalah dosen dengan Faculty/School atau Jurusan Program CBDC/Character Building pada file; baris tanpa keduanya memakai
        Gugus Binaan pada data dosen.
        @if($data['others'] > 0)
            <span data-cb-upload-others>{{ $data['others'] }} dosen lain pada file tidak ditampilkan.</span>
        @endif
    </p>
@else
    <div class="alert alert-secondary mb-5">Belum ada upload Pengembangan Diri untuk {{ $data['label'] }}. Unggah file pengembangan diri per dosen di atas, atau pilih kuartal lain.</div>
@endif
@include('characterbuilding::summary', ['summary' => $data['summary'], 'periodLabel' => $data['label'],
    'unit' => 'Score pengembangan diri', 'realizationNote' => 'rata-rata '.$data['lecturers']->count().' dosen CBDC.'])
@if($data['batch'])
    <div class="d-flex flex-wrap gap-8 border rounded p-5 mb-6">
        <div><div class="text-muted fs-7">Dosen CBDC</div><div class="fs-3 fw-bold" data-cb-upload-stat="lecturers">{{ $data['lecturers']->count() }}</div></div>
        <div><div class="text-muted fs-7">Jumlah training</div><div class="fs-3 fw-bold" data-cb-upload-stat="training">{{ $number($data['stats']['training']) }}</div></div>
    </div>
    @if($data['lecturers']->isEmpty())
        <p class="text-muted mb-0">Tidak ada dosen CBDC pada upload ini.</p>
    @else
        <div class="table-responsive">
            <table class="table table-row-bordered table-row-gray-200 align-middle fs-7 mb-0">
                <thead>
                    <tr class="fw-bold text-muted">
                        <th rowspan="2">Kode</th><th rowspan="2">Nama dosen</th><th rowspan="2">Tipe dosen</th><th rowspan="2">Status</th>
                        <th colspan="2" class="text-center">Pelatihan wajib</th><th colspan="3" class="text-center">Jumlah training</th>
                        <th rowspan="2" class="text-end">Score</th><th rowspan="2">Develop?</th>
                    </tr>
                    <tr class="fw-bold text-muted">
                        <th class="text-end">Kehadiran</th><th class="text-end">% Lulus</th>
                        <th class="text-end">Internal BINUS</th><th class="text-end">EXT &amp; Pribadi</th><th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($data['lecturers'] as $row)
                        <tr>
                            <td>{{ $row->kode_dosen }}</td><td>{{ $row->nama_dosen }}</td><td>{{ $row->tipe_dosen ?: '—' }}</td><td>{{ $row->status ?: '—' }}</td>
                            <td class="text-end">{{ $row->kehadiran_pelatihan_wajib === null && $row->total_pelatihan_wajib === null ? 'NA'
                                : ($row->kehadiran_pelatihan_wajib ?? '—').' / '.($row->total_pelatihan_wajib ?? '—') }}</td>
                            <td class="text-end">{{ $row->persen_lulus_pelatihan_wajib === null ? 'NA' : $number($row->persen_lulus_pelatihan_wajib).'%' }}</td>
                            <td class="text-end">{{ $row->total_internal_binus ?? '—' }}</td><td class="text-end">{{ $row->total_eksternal_pribadi ?? '—' }}</td>
                            <td class="text-end">{{ $row->total_training ?? '—' }}</td>
                            <td class="text-end fw-bold">{{ $number($row->score) }}</td><td>{{ $row->develop ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endif
