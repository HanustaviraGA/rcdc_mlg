{{-- The uploads of a tab, one per period, newest first. --}}
@if($imports->isEmpty())
    <p class="text-muted fs-7 mb-0">Belum ada upload.</p>
@else
    <div class="table-responsive">
        <table class="table table-row-bordered table-row-gray-200 align-middle fs-7 mb-0">
            <thead><tr class="fw-bold text-muted"><th>Periode</th><th class="text-end">Dosen</th><th>File / sheet</th><th>Diperbarui</th><th class="text-end">Aksi</th></tr></thead>
            <tbody>
                @foreach($imports as $import)
                    <tr data-cb-upload-period="{{ $import->label }}">
                        <td class="fw-bold">{{ $import->label }}</td>
                        <td class="text-end">{{ $import->lecturer_count }}</td>
                        <td>{{ $import->filename }}<small class="d-block text-muted">{{ $import->sheet }} · header baris {{ $import->header_row }}</small></td>
                        <td class="text-muted text-nowrap">{{ \Carbon\Carbon::parse($import->updated_at)->format('d/m/Y H:i') }}</td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-light-danger" data-cb-upload-delete
                                data-url="{{ route('characterbuilding.uploads.destroy', [$kind, $import->id]) }}" data-label="{{ $import->label }}">Hapus</button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
