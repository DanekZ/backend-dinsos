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
use App\Services\Import\ExcelImportAdapter;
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
        $path = $request->file('file')->store('imports', 'local');

        $batch = ImportBatch::create([
            'file' => $path,
            'jenis' => $request->jenis(),
            'uploader_id' => $request->user()?->id,
            'status' => ImportStatus::Uploaded,
            'total_rows' => 0,
            'ok_rows' => 0,
            'error_rows' => 0,
        ]);

        if ($request->mapping() !== []) {
            Storage::disk('local')->put(
                'imports/mappings/batch-' . $batch->id . '.json',
                json_encode($request->mapping(), JSON_UNESCAPED_UNICODE),
            );
        }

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

        return (new StaffImportBatchResource($batch))
            ->response()
            ->setStatusCode(201);
    }

    public function stage(StageImportRequest $request, ImportBatch $batch, StageImport $stageImport): JsonResponse
    {
        if (! in_array($batch->status, [ImportStatus::Uploaded, ImportStatus::Preview], true)) {
            return response()->json([
                'message' => 'Batch impor tidak dapat di-stage pada status saat ini.',
            ], 422);
        }

        $batch->rows()->delete();

        $mapping = $request->mapping() !== []
            ? $request->mapping()
            : $this->storedMapping($batch);

        $absolutePath = Storage::disk('local')->path($batch->file);
        $adapter = new ExcelImportAdapter($absolutePath, $batch->jenis, $mapping);

        $batch = $stageImport->handle($batch, $adapter);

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
     * @return array<string, string>
     */
    private function storedMapping(ImportBatch $batch): array
    {
        $mappingPath = 'imports/mappings/batch-' . $batch->id . '.json';

        if (! Storage::disk('local')->exists($mappingPath)) {
            return [];
        }

        /** @var array<string, string> $decoded */
        $decoded = json_decode((string) Storage::disk('local')->get($mappingPath), true) ?? [];

        return $decoded;
    }
}
