<?php

namespace App\Services\Integration;

use App\Models\MdHeatNumberMirror;
use Illuminate\Support\Facades\Log;
use Throwable;

class KitirResolverService
{
    /**
     * Resolve traveler_number (QR / manual kitir code) from local mirror md_heat_numbers_mirror.
     * Uses traveler_number strictly as the sole primary identifier.
     */
    public function resolve(string $code): array
    {
        $cleanKtr = strtoupper(trim($code));

        if ($cleanKtr === '') {
            return [
                'success' => false,
                'error_code' => 'EMPTY_CODE',
                'message' => 'Kode Kitir (Traveler Number) tidak boleh kosong.',
            ];
        }

        try {
            $row = MdHeatNumberMirror::where('traveler_number', $cleanKtr)->first();

            if (! $row) {
                return [
                    'success' => false,
                    'error_code' => 'NOT_FOUND',
                    'message' => "Kitir ({$cleanKtr}) tidak ditemukan di Master Data.",
                ];
            }

            $status = strtolower(trim((string) $row->status));
            if ($status !== 'active') {
                return [
                    'success' => false,
                    'error_code' => 'INACTIVE',
                    'message' => "Kitir ({$cleanKtr}) berstatus tidak aktif ({$status}) dan tidak dapat digunakan untuk klaim baru.",
                    'data' => $this->formatKitirData($row),
                ];
            }

            $cleanHeat = trim((string) $row->heat_number);
            $cleanItemCode = $this->normalizeNullable($row->item_code);
            $cleanItemName = $this->normalizeNullable($row->item_name);

            if ($cleanHeat === '' || ($cleanItemName === null && $cleanItemCode === null)) {
                return [
                    'success' => false,
                    'error_code' => 'INCOMPLETE_DATA',
                    'message' => "Data Kitir ({$cleanKtr}) tidak lengkap di Master Data (Heat Number atau identitas barang kosong).",
                ];
            }

            return [
                'success' => true,
                'data' => $this->formatKitirData($row),
            ];
        } catch (Throwable $e) {
            Log::error('[KitirResolverService:ERROR] Failed to resolve kitir: '.$e->getMessage(), [
                'traveler_number' => $cleanKtr,
                'exception' => get_class($e),
            ]);

            return [
                'success' => false,
                'error_code' => 'INTERNAL_ERROR',
                'message' => 'Terjadi kesalahan internal saat memproses data Kitir.',
            ];
        }
    }

    protected function formatKitirData(MdHeatNumberMirror $row): array
    {
        return [
            'traveler_number' => $row->traveler_number,
            'ktr' => $row->traveler_number,
            'heat_number' => trim((string) $row->heat_number),
            'kode_produksi' => $this->normalizeNullable($row->kode_produksi),
            'heat_date' => $row->heat_date ? $row->heat_date->format('Y-m-d') : null,
            'item_code' => $this->normalizeNullable($row->item_code),
            'item_name' => $this->normalizeNullable($row->item_name),
            'size' => $this->normalizeNullable($row->size) ?? '-',
            'customer' => $this->normalizeNullable($row->customer) ?? '-',
            'line' => $this->formatLineNumber($row->line) ?? ($this->normalizeNullable($row->line) ?? '-'),
            'cor_qty' => (int) $row->cor_qty,
            'qty_cor' => (int) $row->cor_qty,
            'status' => strtolower(trim((string) $row->status)),
        ];
    }

    protected function normalizeNullable(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    protected function formatLineNumber(mixed $lineNumber): ?string
    {
        if ($lineNumber === null || trim((string) $lineNumber) === '') {
            return null;
        }

        $str = trim((string) $lineNumber);
        if (str_starts_with(strtoupper($str), 'LINE')) {
            return strtoupper($str);
        }

        return 'LINE '.$str;
    }
}
