<?php

namespace App\Http\Controllers\Public;

use App\Enums\BansosJenis;
use App\Http\Controllers\Controller;
use App\Http\Resources\Public\PublicDisbursementResource;
use App\Models\BansosDisbursement;
use App\Services\AggregationService;
use App\Services\PublicPortal\PublicAggregateCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicController extends Controller
{
    public function dashboard(AggregationService $aggregation, PublicAggregateCache $cache): JsonResponse
    {
        $data = $cache->remember('dashboard', fn () => [
            'summary' => $aggregation->summary(),
            'penerima_per_kelurahan' => $aggregation->penerimaPerKelurahan(),
            'distribusi_desil' => $aggregation->distribusiDesil(),
            'difabel_per_jenis' => $aggregation->difabelPerJenis(),
            'total_dana' => $aggregation->totalDana(),
        ]);

        return $this->cachedJson($data, $cache);
    }

    public function privacyNotice(PublicAggregateCache $cache): JsonResponse
    {
        $data = $cache->remember('privacy_notice', fn () => config('dinsos.privacy_notice'));

        return $this->cachedJson($data, $cache);
    }

    public function desil(AggregationService $aggregation, PublicAggregateCache $cache): JsonResponse
    {
        $data = $cache->remember('desil', fn () => ['distribusi' => $aggregation->distribusiDesil()]);

        return $this->cachedJson($data, $cache);
    }

    public function difabel(AggregationService $aggregation, PublicAggregateCache $cache): JsonResponse
    {
        $data = $cache->remember('difabel', fn () => [
            'total' => $aggregation->jumlahDifabel(),
            'per_jenis' => $aggregation->difabelPerJenis(),
        ]);

        return $this->cachedJson($data, $cache);
    }

    public function penerima(Request $request): AnonymousResourceCollection
    {
        $disbursements = $this->penerimaQuery($request)->orderBy('id')->paginate(20);

        return PublicDisbursementResource::collection($disbursements);
    }

    private function penerimaQuery(Request $request): Builder
    {
        $jenis = BansosJenis::tryFrom($request->string('jenis')->toString());

        return BansosDisbursement::query()
            ->with(['individual.household.kelurahan', 'program'])
            ->when($request->filled('program_id'), fn (Builder $q) => $q->where('program_id', $request->integer('program_id')))
            ->when($request->filled('kelurahan_id'), fn (Builder $q) => $q->whereHas(
                'individual.household',
                fn (Builder $q) => $q->where('kelurahan_id', $request->integer('kelurahan_id')),
            ))
            ->when($request->filled('periode'), fn (Builder $q) => $q->where('periode', $request->string('periode')->toString()))
            ->when($jenis !== null, fn (Builder $q) => $q->whereHas('program', fn (Builder $q) => $q->where('jenis', $jenis->value)));
    }

    private function cachedJson(mixed $data, PublicAggregateCache $cache): JsonResponse
    {
        return response()->json(['data' => $data])
            ->header('Cache-Control', $cache->cacheControl());
    }
}
