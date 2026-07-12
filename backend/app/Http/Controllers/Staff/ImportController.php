<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Import\StageImport;
use App\Enums\ImportStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\StageImportRequest;
use App\Http\Requests\Staff\StoreImportRequest;
use App\Http\Resources\Staff\StaffImportBatchResource;
use App\Http\Resources\Staff\StaffImportRowResource;
use App\Jobs\CommitImportJob;
use App\Models\ImportBatch;
use App\Services\Import\CsvImportAdapter;
use App\Services\Import\ImportCommitter;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;

class ImportController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min((int) $request->integer('per_page', 15), 100);

        $batches = ImportBatch::query()
            ->orderByDesc('id')
            ->paginate($perPage);

        return StaffImportBatchResource::collection($batches);
    }

    public function show(Request $request, ImportBatch $batch): JsonResponse
    {
        $perPage = min((int) $request->integer('per_page', 25), 100);

        $rows = $batch->rows()
            ->orderBy('row_no')
            ->paginate($perPage);

        return response()->json([
            'data' => (new StaffImportBatchResource($batch))->resolve($request),
            'rows' => StaffImportRowResource::collection($rows)->response()->getData(true),
        ]);
    }

    public function store(StoreImportRequest $request): JsonResponse
    {
        $disk = $this->importDisk();
        $path = $request->file('file')->store('imports', $disk);
        $batch = $this->createBatch($request, $path);

        $this->storeMapping($request, $disk, $batch);
        $this->auditUpload($batch, $path);

        return (new StaffImportBatchResource($batch))
            ->response()
            ->setStatusCode(201);
    }

    public function stage(StageImportRequest $request, ImportBatch $batch, StageImport $stageImport): JsonResponse
    {
        if ($response = $this->rejectUnstageable($batch)) {
            return $response;
        }

        $batch->rows()->delete();
        $batch = $stageImport->handle($batch, $this->adapterFor($request, $batch));
        $this->auditStage($batch);

        return (new StaffImportBatchResource($batch))->response();
    }

    public function commit(Request $request, ImportBatch $batch): JsonResponse
    {
        if ($batch->status !== ImportStatus::Preview) {
            return response()->json([
                'message' => 'Batch impor harus dalam status preview sebelum dapat di-commit.',
            ], 422);
        }

        CommitImportJob::dispatch($batch);

        return response()->json([
            'message' => 'Commit impor sedang diproses.',
            'data' => (new StaffImportBatchResource($batch))->resolve($request),
        ], 202);
    }

    /**
     * Reviewer accepts the master_exists conflicts a prior commit surfaced,
     * overwriting the existing master records (F-004).
     */
    public function resolveConflicts(Request $request, ImportBatch $batch, ImportCommitter $committer): JsonResponse
    {
        if ($batch->status !== ImportStatus::Committed) {
            return response()->json([
                'message' => 'Hanya batch yang sudah di-commit yang memiliki konflik untuk ditinjau.',
            ], 422);
        }

        $resolved = $committer->resolveConflicts($batch);

        return response()->json([
            'message' => "Berhasil menimpa {$resolved} data master yang dikonfirmasi peninjau.",
            'data' => (new StaffImportBatchResource($batch->refresh()))->resolve($request),
        ]);
    }

    private function createBatch(StoreImportRequest $request, string $path): ImportBatch
    {
        return ImportBatch::create([
            'file' => $path,
            'jenis' => $request->jenis(),
            'uploader_id' => $request->user()?->id,
            'status' => ImportStatus::Uploaded,
            'total_rows' => 0,
            'ok_rows' => 0,
            'error_rows' => 0,
        ]);
    }

    private function storeMapping(StoreImportRequest $request, string $disk, ImportBatch $batch): void
    {
        if ($request->mapping() !== []) {
            Storage::disk($disk)->put(
                'imports/mappings/batch-'.$batch->id.'.json',
                json_encode($request->mapping(), JSON_UNESCAPED_UNICODE),
            );
        }
    }

    private function auditUpload(ImportBatch $batch, string $path): void
    {
        AuditLogger::record(
            'import.upload',
            'imports',
            $batch->id,
            [],
            [
                'file' => $path,
                'jenis' => $batch->jenis->value,
                'uploader_id' => $batch->uploader_id,
            ],
        );
    }

    private function rejectUnstageable(ImportBatch $batch): ?JsonResponse
    {
        if (! in_array($batch->status, [ImportStatus::Uploaded, ImportStatus::Preview], true)) {
            return response()->json([
                'message' => 'Batch impor tidak dapat di-stage pada status saat ini.',
            ], 422);
        }

        return null;
    }

    private function auditStage(ImportBatch $batch): void
    {
        AuditLogger::record(
            'import.stage',
            'imports',
            $batch->id,
            [],
            [
                'total_rows' => $batch->total_rows,
                'ok_rows' => $batch->ok_rows,
                'error_rows' => $batch->error_rows,
            ],
        );
    }

    private function adapterFor(StageImportRequest $request, ImportBatch $batch): CsvImportAdapter
    {
        $mapping = $request->mapping() !== []
            ? $request->mapping()
            : $this->storedMapping($batch);

        return new CsvImportAdapter($this->importStream($batch->file), $batch->jenis, $mapping);
    }

    /**
     * @return array<string, string>
     */
    private function storedMapping(ImportBatch $batch): array
    {
        $mappingPath = 'imports/mappings/batch-'.$batch->id.'.json';

        if (! Storage::disk($this->importDisk())->exists($mappingPath)) {
            return [];
        }

        /** @var array<string, string> $decoded */
        $decoded = json_decode((string) Storage::disk($this->importDisk())->get($mappingPath), true) ?? [];

        return $decoded;
    }

    private function importDisk(): string
    {
        return (string) config('dinsos.import_disk', 'local');
    }

    /**
     * @return resource
     */
    private function importStream(string $path): mixed
    {
        $stream = Storage::disk($this->importDisk())->readStream($path);
        abort_if($stream === false, 422, 'File impor tidak dapat dibaca.');

        return $stream;
    }
}
