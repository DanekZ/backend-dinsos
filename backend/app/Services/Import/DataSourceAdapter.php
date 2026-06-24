<?php

namespace App\Services\Import;

use App\Enums\ImportJenis;

interface DataSourceAdapter
{
    public function jenis(): ImportJenis;

    /**
     * @return iterable<int, array<string, mixed>> Each element is an assoc array of mapped field => value.
     */
    public function rows(): iterable;
}
