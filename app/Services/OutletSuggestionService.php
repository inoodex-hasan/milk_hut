<?php

namespace App\Services;

use App\Models\StockLevel;
use App\Models\Warehouse;

class OutletSuggestionService
{
    /**
     * Rank outlets that accept remote sales for a customer location.
     *
     * Ranking: outlets that can fully fulfil stock first, then within delivery
     * radius, then by haversine distance (unknown distance last).
     *
     * @param  array<int, array{product_id:int, quantity:float, product_variant_id?:?int}>  $items
     * @return array<int, array<string, mixed>>
     */
    public function suggest(int $teamId, ?float $latitude, ?float $longitude, array $items = []): array
    {
        $outlets = Warehouse::where('team_id', $teamId)
            ->where('is_active', true)
            ->where('accepts_remote_sales', true)
            ->get();

        $hasCoords = $latitude !== null && $longitude !== null && $latitude != 0 && $longitude != 0;

        $results = $outlets->map(function (Warehouse $outlet) use ($hasCoords, $latitude, $longitude, $items, $teamId) {
            $distance = null;
            $withinRadius = null;

            if ($hasCoords && $outlet->latitude !== null && $outlet->longitude !== null) {
                $distance = round($this->haversineKm($latitude, $longitude, (float) $outlet->latitude, (float) $outlet->longitude), 2);
                $withinRadius = $outlet->delivery_radius_km === null
                    ? true
                    : $distance <= (float) $outlet->delivery_radius_km;
            }

            [$stockOk, $shortItems] = $this->checkStock($teamId, (int) $outlet->id, $items);

            return [
                'warehouse_id' => $outlet->id,
                'name' => $outlet->name,
                'code' => $outlet->code,
                'distance_km' => $distance,
                'within_radius' => $withinRadius,
                'has_coordinates' => $outlet->latitude !== null && $outlet->longitude !== null,
                'stock_ok' => $stockOk,
                'short_items' => $shortItems,
            ];
        })->all();

        usort($results, function ($a, $b) {
            // Fully-stocked outlets first
            if ($a['stock_ok'] !== $b['stock_ok']) {
                return $b['stock_ok'] <=> $a['stock_ok'];
            }
            // Within radius first (null = unknown, treat as middle)
            $ar = $a['within_radius'] === null ? 1 : ($a['within_radius'] ? 0 : 2);
            $br = $b['within_radius'] === null ? 1 : ($b['within_radius'] ? 0 : 2);
            if ($ar !== $br) {
                return $ar <=> $br;
            }
            // Nearest first, unknown distance last
            if ($a['distance_km'] === null && $b['distance_km'] === null) {
                return 0;
            }
            if ($a['distance_km'] === null) {
                return 1;
            }
            if ($b['distance_km'] === null) {
                return -1;
            }
            return $a['distance_km'] <=> $b['distance_km'];
        });

        return $results;
    }

    /**
     * @param  array<int, array{product_id:int, quantity:float, product_variant_id?:?int}>  $items
     * @return array{0: bool, 1: array<int, array<string, mixed>>}
     */
    protected function checkStock(int $teamId, int $outletId, array $items): array
    {
        if (empty($items)) {
            return [true, []];
        }

        $short = [];
        foreach ($items as $item) {
            $query = StockLevel::where('team_id', $teamId)
                ->where('warehouse_id', $outletId)
                ->where('product_id', $item['product_id']);

            if (!empty($item['product_variant_id'])) {
                $query->where('product_variant_id', $item['product_variant_id']);
            }

            $level = $query->first();
            $available = $level ? max(0.0, (float) $level->quantity - (float) $level->reserved_quantity) : 0.0;
            $needed = (float) $item['quantity'];

            if ($available < $needed) {
                $short[] = [
                    'product_id' => (int) $item['product_id'],
                    'needed' => $needed,
                    'available' => $available,
                ];
            }
        }

        return [$short === [], $short];
    }

    protected function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) * sin($dLng / 2);

        return $earthRadiusKm * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
