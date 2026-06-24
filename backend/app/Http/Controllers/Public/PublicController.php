<?php

namespace App\Http\Controllers\Public;

use App\Enums\BansosJenis;
use App\Http\Controllers\Controller;
use App\Http\Resources\Public\PublicDisbursementResource;
use App\Models\BansosDisbursement;
use App\Services\AggregationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PublicController extends Controller
{
    public function dashboard(AggregationService $aggregation): JsonResponse
    {
        return response()->json([
            'data' => [
                'summary' => $aggregation->summary(),
                'penerima_per_kelurahan' => $aggregation->penerimaPerKelurahan(),
                'distribusi_desil' => $aggregation->distribusiDesil(),
                'difabel_per_jenis' => $aggregation->difabelPerJenis(),
                'total_dana' => $aggregation->totalDana(),
            ],
        ]);
    }

    public function penerima(Request $request): AnonymousResourceCollection
    {
        $query = BansosDisbursement::query()
            ->with([
                'individual.household.kelurahan',
                'program',
            ]);

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->integer('program_id'));
        }

        if ($request->filled('kelurahan_id')) {
            $kelurahanId = $request->integer('kelurahan_id');
            $query->whereHas('individual.household', function ($q) use ($kelurahanId) {
                $q->where('kelurahan_id', $kelurahanId);
            });
        }

        if ($request->filled('periode')) {
            $query->where('periode', $request->string('periode')->toString());
        }

        if ($request->filled('jenis')) {
            $jenis = BansosJenis::tryFrom($request->string('jenis')->toString());
            if ($jenis !== null) {
                $query->whereHas('program', function ($q) use ($jenis) {
                    $q->where('jenis', $jenis->value);
                });
            }
        }

        $disbursements = $query->orderBy('id')->paginate(20);

        return PublicDisbursementResource::collection($disbursements);
    }
}
