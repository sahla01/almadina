<?php

namespace App\Repositories;

use App\Contracts\Repositories\BeatPlannerRepositoryInterface;
use App\Models\Salesman;
use App\Models\Visit;
use App\Support\BranchAccess;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BeatPlannerRepository implements BeatPlannerRepositoryInterface
{
    private const VISIT_TYPE_LABELS = [
        'distribution' => 'Distribution',
        'new_customer' => 'New Customer',
        'follow_up' => 'Visit',
    ];

    public function salesmen(): Collection
    {
        $query = Salesman::query()
            ->with(['user:id,name', 'branch:id,name'])
            ->where('is_active', true);
        BranchAccess::constrain($query);

        return $query
            ->orderBy('employee_code')
            ->get(['id', 'user_id', 'branch_id', 'employee_code'])
            ->map(fn (Salesman $salesman) => [
                'id' => $salesman->id,
                'name' => $salesman->user?->name,
                'employee_code' => $salesman->employee_code,
                'branch' => $salesman->branch?->name,
            ])
            ->values();
    }

    public function planFor(int $salesmanId, string $date): array
    {
        $salesmanQuery = Salesman::query()
            ->with(['user:id,name', 'branch:id,name']);
        BranchAccess::constrain($salesmanQuery);

        $salesman = $salesmanQuery->find($salesmanId, ['id', 'user_id', 'branch_id', 'employee_code']);

        if (! $salesman) {
            return [
                'salesman' => null,
                'date' => $date,
                'stats' => $this->emptyStats(),
                'stops' => [],
            ];
        }

        $day = Carbon::parse($date);

        $visits = Visit::query()
            ->where('salesman_id', $salesmanId)
            ->whereBetween('visit_date', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->with('customer:id,name,shop_name,address,city,latitude,longitude')
            ->orderBy('visit_date')
            ->get();

        $stops = $visits->values()->map(function (Visit $visit, int $index) {
            $customer = $visit->customer;

            $lat = $customer?->latitude;
            $lng = $customer?->longitude;

            return [
                'id' => $visit->id,
                'sequence' => $index + 1,
                'code' => $visit->code,
                'time' => $visit->visit_date
                    ->timezone('Asia/Kolkata')
                    ->format('h:i A'),
                'customer_id' => $customer?->id,
                'customer_name' => $customer?->shop_name ?? $customer?->name ?? 'Unknown shop',
                'shop_name' => $customer?->shop_name ?? $customer?->name,
                'address' => $customer?->address,
                'city' => $customer?->city,
                'lat' => $lat !== null ? (float) $lat : null,
                'lng' => $lng !== null ? (float) $lng : null,
                'has_location' => $lat !== null && $lng !== null,
                'visit_type' => $visit->visit_type,
                'visit_type_label' => 'Visit',
                // 'visit_type_label' => self::VISIT_TYPE_LABELS[$visit->visit_type] ?? ucfirst(str_replace('_', ' ', $visit->visit_type)),
                'notes' => $visit->notes,
            ];
        });

        $mapped = $stops->filter(fn (array $stop) => $stop['has_location'])->values();

        return [
            'salesman' => [
                'id' => $salesman->id,
                'name' => $salesman->user?->name,
                'employee_code' => $salesman->employee_code,
                'branch' => $salesman->branch?->name,
            ],
            'date' => $day->toDateString(),
            'stats' => [
                'total_stops' => $stops->count(),
                'mapped_stops' => $mapped->count(),
                'unmapped_stops' => $stops->count() - $mapped->count(),
                'first_stop_time' => $stops->first()['time'] ?? null,
                'last_stop_time' => $stops->last()['time'] ?? null,
                'route_distance_km' => $this->routeDistanceKm($mapped),
            ],
            'stops' => $stops->all(),
        ];
    }

    private function emptyStats(): array
    {
        return [
            'total_stops' => 0,
            'mapped_stops' => 0,
            'unmapped_stops' => 0,
            'first_stop_time' => null,
            'last_stop_time' => null,
            'route_distance_km' => 0.0,
        ];
    }

    private function routeDistanceKm(Collection $mappedStops): float
    {
        if ($mappedStops->count() < 2) {
            return 0.0;
        }

        $total = 0.0;
        $previous = null;

        foreach ($mappedStops as $stop) {
            if ($previous !== null) {
                $total += $this->haversineKm($previous['lat'], $previous['lng'], $stop['lat'], $stop['lng']);
            }

            $previous = $stop;
        }

        return round($total, 1);
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }
}
