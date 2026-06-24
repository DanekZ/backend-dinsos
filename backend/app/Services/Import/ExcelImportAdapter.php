<?php

namespace App\Services\Import;

use App\Enums\ImportJenis;
use League\Csv\Reader;

class ExcelImportAdapter implements DataSourceAdapter
{
    /**
     * @param array<string, string> $mapping field name => CSV header name
     */
    public function __construct(
        private string $path,
        private ImportJenis $jenis,
        private array $mapping,
    ) {}

    public function jenis(): ImportJenis
    {
        return $this->jenis;
    }

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function rows(): iterable
    {
        $reader = Reader::createFromPath($this->path, 'r');
        $reader->setHeaderOffset(0);

        foreach ($reader->getRecords() as $record) {
            $mapped = [];
            foreach ($this->mapping as $field => $header) {
                $mapped[$field] = $record[$header] ?? null;
            }

            yield $mapped;
        }
    }
}
