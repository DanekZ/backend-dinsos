<?php

namespace Database\Seeders;

use App\Models\Kecamatan;
use App\Models\Kelurahan;
use Illuminate\Database\Seeder;

class BontangGeographySeeder extends Seeder
{
    public function run(): void
    {
        $geography = [
            'Bontang Utara' => [
                'Bontang Kuala',
                'Guntung',
                'Loktuan',
                'Gunung Elai',
                'Api-Api',
                'Bontang Baru',
            ],
            'Bontang Selatan' => [
                'Berbas Tengah',
                'Berbas Pantai',
                'Tanjung Laut',
                'Tanjung Laut Indah',
                'Bontang Lestari',
                'Satimpo',
            ],
            'Bontang Barat' => [
                'Belimbing',
                'Kanaan',
                'Gunung Telihan',
            ],
        ];

        foreach ($geography as $namaKecamatan => $kelurahanList) {
            $kecamatan = Kecamatan::create(['nama' => $namaKecamatan]);

            foreach ($kelurahanList as $namaKelurahan) {
                $kecamatan->kelurahans()->create(['nama' => $namaKelurahan]);
            }
        }
    }
}
