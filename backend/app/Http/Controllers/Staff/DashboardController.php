<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\AggregationService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(private readonly AggregationService $aggregation)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'summary' => $this->aggregation->summary(),
            'penerima_per_kelurahan' => $this->aggregation->penerimaPerKelurahan(),
            'distribusi_desil' => $this->aggregation->distribusiDesil(),
            'difabel_per_jenis' => $this->aggregation->difabelPerJenis(),
            'total_dana' => $this->aggregation->totalDana(),
        ]);
    }
}
