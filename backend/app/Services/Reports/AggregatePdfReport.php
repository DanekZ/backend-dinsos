<?php

namespace App\Services\Reports;

use App\Services\AggregationService;

class AggregatePdfReport
{
    public function __construct(private readonly AggregationService $aggregation) {}

    public function publicPdf(): string
    {
        return $this->pdf($this->lines('Laporan Publik Agregat Bansos'));
    }

    public function staffPdf(): string
    {
        return $this->pdf($this->lines('Laporan Staff Agregat Bansos'));
    }

    private function lines(string $title): array
    {
        return array_merge(
            [$title, 'Dibuat: '.now()->toDateString(), '', 'Ringkasan'],
            $this->map($this->aggregation->summary()),
            ['', 'Penerima per kelurahan'],
            $this->map($this->aggregation->penerimaPerKelurahan()),
            ['', 'Distribusi desil'],
            $this->map($this->aggregation->distribusiDesil(), 'Desil'),
            ['', 'Difabel per jenis'],
            $this->map($this->aggregation->difabelPerJenis()),
        );
    }

    private function map(array $items, string $prefix = ''): array
    {
        $lines = [];
        foreach ($items as $key => $value) {
            $lines[] = $this->label($key, $prefix).': '.$this->value($value);
        }

        return $lines;
    }

    private function label(string|int $key, string $prefix): string
    {
        return $prefix === '' ? ucfirst(str_replace('_', ' ', (string) $key)) : "{$prefix} {$key}";
    }

    private function value(mixed $value): string
    {
        return is_numeric($value) ? number_format((float) $value, 0, ',', '.') : (string) $value;
    }

    private function pdf(array $lines): string
    {
        $stream = $this->stream($lines);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
        ];

        return $this->assemble($objects);
    }

    private function stream(array $lines): string
    {
        $text = array_map(fn (string $line): string => '('.$this->escape($line).') Tj T*', $lines);

        return "BT\n/F1 11 Tf\n50 800 Td\n14 TL\n".implode("\n", $text)."\nET";
    }

    private function assemble(array $objects): string
    {
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[$index + 1] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
        }

        return $pdf.$this->xref($offsets, strlen($pdf));
    }

    private function xref(array $offsets, int $xrefAt): string
    {
        $rows = ['xref', '0 '.(count($offsets) + 1), '0000000000 65535 f '];
        foreach ($offsets as $offset) {
            $rows[] = sprintf('%010d 00000 n ', $offset);
        }

        return implode("\n", $rows)."\ntrailer\n<< /Size ".(count($offsets) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefAt}\n%%EOF\n";
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
