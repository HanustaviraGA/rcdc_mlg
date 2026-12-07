<?php

namespace Modules\CharacterBuilding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\CharacterBuilding\CharacterBuildingProgress;
use App\Services\CharacterBuilding\CharacterBuildingTargets;
use App\Services\CharacterBuilding\CharacterBuildingUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CharacterBuildingController extends Controller
{
    public function __construct(private CharacterBuildingTargets $targets, private CharacterBuildingProgress $progress,
        private CharacterBuildingUploads $uploads) {}

    /**
     * Five tabs: target scores, then Publikasi, Pengajaran, Community Development and Pengembangan Diri.
     * Pengajaran and Pengembangan Diri show their upload form above the data of a period.
     */
    public function index()
    {
        [$publicationYear, $publicationQuarter] = $this->progress->defaultQuarter('publikasi');
        [$comdevYear, $comdevQuarter] = $this->progress->defaultQuarter('comdev');
        [$teachingYear, $teachingSemester] = $this->uploads->defaultPeriod('pengajaran');
        [$selfDevelopmentYear, $selfDevelopmentQuarter] = $this->uploads->defaultPeriod('pengembangan_diri');
        $start = (int) now()->year - (now()->month < 9 ? 1 : 0);
        $academicYears = array_values(array_unique([...range($start + 1, $start - 4), ...$this->uploads->years('pengajaran')]));
        rsort($academicYears);

        return loadPage('characterbuilding::index', [
            'categories' => CharacterBuildingTargets::CATEGORIES,
            'targets' => $this->targets->grouped(),
            'years' => $this->progress->years(),
            'academicYears' => $academicYears,
            'defaultAcademicYear' => $start,
            'currentQuarter' => (int) ceil(now()->month / 3),
            'publication' => $this->progress->publication($publicationYear, $publicationQuarter),
            'comdev' => $this->progress->comdev($comdevYear, $comdevQuarter),
            'teaching' => $this->progress->teaching($teachingYear, $teachingSemester),
            'selfDevelopment' => $this->progress->selfDevelopment($selfDevelopmentYear, $selfDevelopmentQuarter),
            'uploads' => ['pengajaran' => $this->uploads->history('pengajaran'), 'pengembangan_diri' => $this->uploads->history('pengembangan_diri')],
        ]);
    }

    /** Sets the target and score of a period, replacing a saved one. */
    public function create(Request $request): JsonResponse
    {
        abort_unless(Auth::check(), 403);
        $target = $this->targets->save($request->only(['category', 'year', 'quarter', 'academic_year', 'semester', 'target', 'score']));

        return $this->targetResponse($target, "Target {$this->name($target)} disimpan.");
    }

    /**
     * The panel of a tab for a period: a quarter for publikasi, comdev and pengembangan_diri,
     * an academic year and semester for pengajaran.
     */
    public function read(Request $request): JsonResponse
    {
        $tab = $request->validate(['tab' => ['required', 'in:publikasi,comdev,pengajaran,pengembangan_diri']])['tab'];
        if (isset(CharacterBuildingUploads::KINDS[$tab])) {
            [$year, $term] = CharacterBuildingUploads::period($tab, $request->only(['academic_year', 'semester', 'year', 'quarter']));

            return response()->json(['html' => $this->uploadPanel($tab, $year, $term)]);
        }
        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'quarter' => ['required', 'integer', 'between:1,4'],
        ]);
        $data = $this->progress->{$tab === 'publikasi' ? 'publication' : 'comdev'}((int) $validated['year'], (int) $validated['quarter']);

        return response()->json(['html' => view('characterbuilding::'.($tab === 'publikasi' ? 'publication' : 'comdev'), ['data' => $data])->render()]);
    }

    /** Reads an uploaded workbook: its sheets, header row, sample rows and suggested column mapping. */
    public function previewUpload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kind' => ['required', 'in:'.implode(',', array_keys(CharacterBuildingUploads::KINDS))],
            'workbook' => ['required', 'file', 'extensions:xlsx,xlsb', 'max:20480'],
            'sheet' => ['nullable', 'string', 'max:255'],
            'header_row' => ['nullable', 'integer', 'between:1,1000'],
        ]);

        return response()->json($this->uploads->preview($validated['kind'], $request->file('workbook')->getRealPath(),
            $validated['sheet'] ?? null, isset($validated['header_row']) ? (int) $validated['header_row'] : null));
    }

    /** Imports a workbook with its confirmed sheet, header row and column mapping into a period. */
    public function storeUpload(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kind' => ['required', 'in:'.implode(',', array_keys(CharacterBuildingUploads::KINDS))],
            'workbook' => ['required', 'file', 'extensions:xlsx,xlsb', 'max:20480'],
            'sheet' => ['required', 'string', 'max:255'],
            'header_row' => ['required', 'integer', 'between:1,1000'],
            'column_mapping' => ['required', 'json'],
        ]);
        $mapping = json_decode($validated['column_mapping'], true);
        if (! is_array($mapping)) {
            throw ValidationException::withMessages(['column_mapping' => 'Pemetaan kolom harus berupa objek JSON.']);
        }
        $kind = $validated['kind'];
        $file = $request->file('workbook');
        $summary = $this->uploads->import($kind, $file->getRealPath(), $request->only(['academic_year', 'semester', 'year', 'quarter']),
            $validated['sheet'], (int) $validated['header_row'], $mapping, $file->getClientOriginalName());

        return response()->json(['success' => true, 'summary' => $summary, 'warnings' => $summary['warnings'], 'period' => $summary['period'],
            'message' => 'Import '.CharacterBuildingUploads::KINDS[$kind]['label'].' '.$summary['period_label'].' selesai: '
                .$summary['selected'].' dosen, '.$summary['cbdc'].' di antaranya dosen CBDC.'.($summary['replaced'] ? ' Data periode ini sebelumnya diganti.' : ''),
            'history_html' => $this->uploadHistory($kind)]);
    }

    public function destroyUpload(string $kind, int $id): JsonResponse
    {
        abort_unless(Auth::check(), 403);
        $batch = $this->uploads->delete($kind, $id);

        return response()->json(['success' => true, 'period' => $this->uploads->periodInput($kind, $batch->period_year, $batch->period_term),
            'message' => 'Upload '.CharacterBuildingUploads::KINDS[$kind]['label'].' '.$batch->label.' dihapus.',
            'history_html' => $this->uploadHistory($kind)]);
    }

    private function uploadPanel(string $kind, int $year, int $term): string
    {
        return view('characterbuilding::'.($kind === 'pengajaran' ? 'teaching' : 'self_development'),
            ['data' => $kind === 'pengajaran' ? $this->progress->teaching($year, $term) : $this->progress->selfDevelopment($year, $term)])->render();
    }

    private function uploadHistory(string $kind): string
    {
        return view('characterbuilding::upload_history', ['kind' => $kind, 'imports' => $this->uploads->history($kind)])->render();
    }

    /** Changes the period, target or score of a saved target. */
    public function update(Request $request): JsonResponse
    {
        abort_unless(Auth::check(), 403);
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $target = $this->targets->save($request->only(['year', 'quarter', 'academic_year', 'semester', 'target', 'score']), (int) $validated['id']);

        return $this->targetResponse($target, "Target {$this->name($target)} diperbarui.");
    }

    public function delete(Request $request): JsonResponse
    {
        abort_unless(Auth::check(), 403);
        $validated = $request->validate(['id' => ['required', 'integer']]);
        $target = $this->targets->delete((int) $validated['id']);

        return $this->targetResponse($target, "Target {$this->name($target)} dihapus.");
    }

    private function targetResponse(object $target, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message, 'category' => $target->category,
            'list_html' => view('characterbuilding::target_list', [
                'category' => $target->category, 'rows' => $this->targets->grouped()[$target->category],
            ])->render(),
        ]);
    }

    private function name(object $target): string
    {
        $definition = CharacterBuildingTargets::CATEGORIES[$target->category];

        return $definition['label'].' '.$target->label.' ('.CharacterBuildingTargets::number($target->target)
            .($definition['unit'] ? ' '.$definition['unit'] : '').' → skor '.CharacterBuildingTargets::number($target->score).')';
    }
}
