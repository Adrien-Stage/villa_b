<?php

namespace App\Services;

use App\Models\PointOfSale;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Génère les numéros de facture préfixés par point de vente : <PREFIXE><ANNEE>-<NNNN>.
 *
 * Exemples :
 *  - Hébergement / POS Réception : H-2026-0001
 *  - Mini-bar complémentaire     : MB-2026-0001
 *  - Banquets                    : B-2026-0001
 *  - Restaurant / Buffets        : RES-2026-0001 (ou série du POS, ex. KOT-2026-0001)
 *  - Boutique                    : BTQ-2026-0001
 */
class PosInvoiceNumberService
{
    public function forHebergement(?CarbonInterface $date = null): string
    {
        $pos = $this->findPos(PointOfSale::KIND_HEBERGEMENT);
        $prefix = $this->normalizePrefix($pos?->series_prefix, 'H-');
        $year = ($date ?? now())->year;

        return $this->nextInSeries($prefix.$year.'-', [
            ['invoices', 'invoice_number'],
            ['reception_sales', 'sale_number'],
        ]);
    }

    public function forMinibar(?CarbonInterface $date = null): string
    {
        $pos = $this->findPos(PointOfSale::KIND_MINI_BAR);
        $prefix = $this->normalizePrefix($pos?->series_prefix, 'MB-');
        $year = ($date ?? now())->year;

        return $this->nextInSeries($prefix.$year.'-', [
            ['invoices', 'invoice_number'],
        ]);
    }

    public function forRestaurant(?PointOfSale $pos = null, ?CarbonInterface $date = null): string
    {
        $pos ??= $this->findPos(PointOfSale::KIND_RESTAURATION);
        $prefix = $this->normalizePrefix($pos?->series_prefix, 'RES-');
        $year = ($date ?? now())->year;

        return $this->nextInSeries($prefix.$year.'-', [
            ['restaurant_customer_orders', 'invoice_number'],
            ['restaurant_buffet_entries', 'invoice_number'],
        ]);
    }

    public function forBanquet(?PointOfSale $pos = null, ?CarbonInterface $date = null): string
    {
        $banquetPos = $this->findPos(PointOfSale::KIND_BANQUET);
        $prefix = $this->normalizePrefix($banquetPos?->series_prefix, 'B-');
        $year = ($date ?? now())->year;

        return $this->nextInSeries($prefix.$year.'-', [
            ['restaurant_banquets', 'reference'],
        ]);
    }

    public function forShop(?PointOfSale $pos = null, ?CarbonInterface $date = null): string
    {
        $pos ??= $this->findPos(PointOfSale::KIND_BOUTIQUE);
        $prefix = $this->normalizePrefix($pos?->series_prefix, 'BTQ-');
        $year = ($date ?? now())->year;

        return $this->nextInSeries($prefix.$year.'-', [
            ['shop_orders', 'order_number'],
        ]);
    }

    public function hebergementPrefix(?PointOfSale $pos = null): string
    {
        $pos ??= $this->findPos(PointOfSale::KIND_HEBERGEMENT);

        return $this->normalizePrefix($pos?->series_prefix, 'H-');
    }

    private function findPos(string $kind): ?PointOfSale
    {
        if (! Schema::hasTable('points_of_sale')) {
            return null;
        }

        return PointOfSale::query()->ofKind($kind)->orderBy('sort_order')->orderBy('id')->first();
    }

    private function normalizePrefix(?string $prefix, string $fallback): string
    {
        $clean = strtoupper(trim((string) $prefix));
        if ($clean === '') {
            return $fallback;
        }

        return rtrim($clean, '-').'-';
    }

    /**
     * @param  list<array{0: string, 1: string}>  $tablesAndColumns
     */
    private function nextInSeries(string $prefixWithYear, array $tablesAndColumns): string
    {
        $maxSeq = 0;
        $len = strlen($prefixWithYear);

        foreach ($tablesAndColumns as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $existing = DB::table($table)
                ->where($column, 'like', $prefixWithYear.'%')
                ->pluck($column);

            foreach ($existing as $value) {
                $suffix = substr((string) $value, $len);
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }
        }

        $seq = $maxSeq + 1;

        while (true) {
            $candidate = $prefixWithYear.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $taken = false;
            foreach ($tablesAndColumns as [$table, $column]) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                    && DB::table($table)->where($column, $candidate)->exists()) {
                    $taken = true;
                    break;
                }
            }
            if (! $taken) {
                return $candidate;
            }
            $seq++;
        }
    }
}
