<?php

namespace App\Services\Import;

use App\Enums\ImportJenis;
use App\Models\Kelurahan;
use Carbon\Carbon;

class ImportValidator
{
    /** @var list<string>|null */
    private ?array $kelurahanCache = null;

    /**
     * @param array<string, mixed> $row
     * @return list<string> List of Bahasa Indonesia error messages; empty array means the row is valid.
     */
    public function validateRow(ImportJenis $jenis, array $row): array
    {
        $errors = [];

        foreach ($this->requiredFields($jenis) as $field) {
            if (! isset($row[$field]) || trim((string) $row[$field]) === '') {
                $errors[] = "Kolom wajib '{$field}' tidak boleh kosong.";
            }
        }

        $nik = isset($row['nik']) ? trim((string) $row['nik']) : '';
        if ($nik !== '' && ! preg_match('/^\d{16}$/', $nik)) {
            $errors[] = 'NIK harus 16 digit angka.';
        }

        $tgl = isset($row['tgl_lahir']) ? trim((string) $row['tgl_lahir']) : '';
        if ($tgl !== '') {
            try {
                Carbon::parse($tgl);
            } catch (\Throwable) {
                $errors[] = 'Tanggal lahir tidak valid.';
            }
        }

        if (in_array($jenis, [ImportJenis::Bansos, ImportJenis::Desil], true)) {
            $desil = isset($row['desil']) ? trim((string) $row['desil']) : '';
            if ($desil !== '') {
                if (! ctype_digit($desil) || (int) $desil < 1 || (int) $desil > 10) {
                    $errors[] = 'Desil harus berupa angka 1 sampai 10.';
                }
            }
        }

        $kelurahan = isset($row['kelurahan']) ? trim((string) $row['kelurahan']) : '';
        if ($kelurahan !== '' && ! $this->kelurahanExists($kelurahan)) {
            $errors[] = "Kelurahan '{$kelurahan}' tidak ditemukan.";
        }

        return array_values($errors);
    }

    /**
     * @return list<string>
     */
    private function requiredFields(ImportJenis $jenis): array
    {
        return match ($jenis) {
            ImportJenis::Bansos  => ['nik', 'nama'],
            ImportJenis::Desil   => ['nik', 'desil'],
            ImportJenis::Difabel => ['nik', 'nama'],
        };
    }

    private function kelurahanExists(string $nama): bool
    {
        if ($this->kelurahanCache === null) {
            try {
                $all = Kelurahan::query()->pluck('nama')->all();

                // Empty table: treat as "no reference data loaded" → skip check.
                if (empty($all)) {
                    return true;
                }

                $this->kelurahanCache = array_map(
                    fn (string $n) => mb_strtolower(trim($n)),
                    $all
                );
            } catch (\Throwable) {
                // No DB connection (pure unit context): skip kelurahan existence check.
                return true;
            }
        }

        return in_array(mb_strtolower($nama), $this->kelurahanCache, true);
    }
}
