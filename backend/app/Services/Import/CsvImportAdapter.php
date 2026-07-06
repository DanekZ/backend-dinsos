<?php

namespace App\Services\Import;

use App\Enums\ImportJenis;
use League\Csv\Reader;

class CsvImportAdapter implements DataSourceAdapter
{
    /**
     * @param  resource|string  $source
     * @param  array<string, string>  $mapping  field name => CSV header name
     */
    public function __construct(
        private mixed $source,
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
        $reader = is_resource($this->source)
            ? Reader::createFromStream($this->source)
            : Reader::createFromPath((string) $this->source, 'r');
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
