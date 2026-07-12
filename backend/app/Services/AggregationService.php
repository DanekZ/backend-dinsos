<?php

namespace App\Services;

use App\Enums\DisabilityType;
use App\Enums\DisbursementStatus;
use App\Models\BansosDisbursement;
use App\Models\Disability;
use App\Models\Household;
use App\Models\Individual;
use App\Models\Scopes\KelurahanScope;
use Illuminate\Support\Facades\DB;

class AggregationService
{
    public function summary(): array
    {
        $totalPenerima = (int) BansosDisbursement::withoutGlobalScope(KelurahanScope::class)
            ->where('status', DisbursementStatus::Disalurkan->value)
            ->distinct('individual_id')
            ->count('individual_id');

        return [
            'total_penerima' => $totalPenerima,
            'total_dana' => $this->totalDana(),
            'jumlah_difabel' => $this->jumlahDifabel(),
        ];
    }

    public function penerimaPerKelurahan(): array
    {
        $rows = DB::table('bansos_disbursements')
            ->join('individuals', 'individuals.id', '=', 'bansos_disbursements.individual_id')
            ->join('households', 'households.id', '=', 'individuals.household_id')
            ->join('kelurahan', 'kelurahan.id', '=', 'households.kelurahan_id')
            ->where('bansos_disbursements.status', DisbursementStatus::Disalurkan->value)
            ->groupBy('kelurahan.nama')
            ->selectRaw('kelurahan.nama as nama, COUNT(DISTINCT individuals.id) as jumlah')
            ->orderBy('kelurahan.nama')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row->nama] = (int) $row->jumlah;
        }

        return $result;
    }

    public function distribusiDesil(): array
    {
        $counts = Household::withoutGlobalScope(KelurahanScope::class)
            ->whereBetween('desil', [1, 10])
            ->groupBy('desil')
            ->selectRaw('desil, COUNT(*) as jumlah')
            ->pluck('jumlah', 'desil');

        $result = [];
        for ($desil = 1; $desil <= 10; $desil++) {
            $result[(int) $desil] = (int) ($counts[$desil] ?? 0);
        }

        return $result;
    }

    public function difabelPerJenis(): array
    {
        $rows = Disability::query()
            ->groupBy('jenis')
            ->selectRaw('jenis, COUNT(*) as jumlah')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $jenis = $row->jenis instanceof DisabilityType
                ? $row->jenis->value
                : (string) $row->jenis;
            $result[$jenis] = (int) $row->jumlah;
        }

        return $result;
    }

    public function jumlahDifabel(): int
    {
        return (int) Individual::withoutGlobalScope(KelurahanScope::class)
            ->where('is_difabel', true)
            ->count();
    }

    public function totalDana(): int
    {
        return (int) BansosDisbursement::withoutGlobalScope(KelurahanScope::class)
            ->where('status', DisbursementStatus::Disalurkan->value)
            ->sum('nominal');
    }
}
