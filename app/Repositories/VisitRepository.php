<?php

namespace App\Repositories;

use App\Contracts\Repositories\VisitRepositoryInterface;
use App\Models\Visit;
use App\Models\VisitImage;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

class VisitRepository implements VisitRepositoryInterface
{
    private const SORTABLE_COLUMNS = ['visit_date', 'created_at'];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min((int) ($filters['per_page'] ?? 10), 100));

        $sortBy = in_array(
            $filters['sort_by'] ?? null,
            self::SORTABLE_COLUMNS,
            true
        )
            ? $filters['sort_by']
            : 'visit_date';

        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc'
            ? 'asc'
            : 'desc';

        $paginator = Visit::query()
            ->with([
                'customer:id,name,code,shop_name',
                'salesman.user:id,name',
                'dispatches.catalog:id,name,code',
                'dispatches.batch:id,batch_number',
            ])
            ->withCount('dispatches')
            ->withSum('dispatches as dispatched_quantity', 'quantity')
            ->tap(fn ($query) => BranchAccess::constrainRelation($query, 'salesman'))
            ->when($search !== '', function ($query) use ($search) {
                $searchTerms = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY);

                $query->where(function ($q) use ($searchTerms) {
                    foreach ($searchTerms as $term) {
                        $like = '%'.mb_strtolower($term).'%';

                        $q->where(function ($termQuery) use ($like) {
                            $termQuery
                                ->whereRaw('LOWER(code) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(notes) LIKE ?', [$like])
                                ->orWhereHas('customer', function ($customerQuery) use ($like) {
                                    $customerQuery
                                        ->whereRaw('LOWER(name) LIKE ?', [$like])
                                        ->orWhereRaw('LOWER(shop_name) LIKE ?', [$like]);
                                })
                                ->orWhereHas('salesman.user', function ($userQuery) use ($like) {
                                    $userQuery->whereRaw('LOWER(name) LIKE ?', [$like]);
                                });
                        });
                    }
                });
            })

            ->when(
                ! empty($filters['visit_type'])
                    && $filters['visit_type'] !== 'all',
                fn ($query) => $query->where(
                    'visit_type',
                    $filters['visit_type']
                )
            )

            ->when(
                ! empty($filters['salesman_id']),
                fn ($query) => $query->where(
                    'salesman_id',
                    $filters['salesman_id']
                )
            )

            ->when(
                ! empty($filters['customer_id']),
                fn ($query) => $query->where(
                    'customer_id',
                    $filters['customer_id']
                )
            )

            ->when(
                ! empty($filters['date_from']),
                fn ($query) => $query->whereDate(
                    'visit_date',
                    '>=',
                    $filters['date_from']
                )
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($query) => $query->whereDate(
                    'visit_date',
                    '<=',
                    $filters['date_to']
                )
            )

            ->orderBy($sortBy, $sortDir)
            ->paginate(
                $perPage,
                ['*'],
                'page',
                $page
            );

        /*
         * Load all images for the visits in the current page.
         * This supports multiple images per visit.
         */
        $visitIds = $paginator->getCollection()
            ->pluck('id')
            ->filter()
            ->values();

        $visitImages = VisitImage::query()
            ->whereIn('visit_id', $visitIds)
            ->orderBy('id')
            ->get([
                'id',
                'visit_id',
                'file_path',
                'file_type',
                'image_type',
                'description',
            ])
            ->groupBy('visit_id');

        $paginator->getCollection()->transform(
            function (Visit $visit) use ($visitImages) {

                $images = ($visitImages->get($visit->id) ?? collect())
                    ->map(function ($image) {
                        return [
                            'id' => $image->id,
                            'url' => Storage::disk('public')->url(
                                $image->file_path
                            ),
                            'file_type' => $image->file_type,
                            'image_type' => $image->image_type,
                            'description' => $image->description,
                        ];
                    })
                    ->values();

                return [
                    'id' => $visit->id,
                    'code' => $visit->code,

                    'customer' => $visit->customer?->name,
                    'customer_code' => $visit->customer?->code,
                    'shop_name' => $visit->customer?->shop_name,

                    'salesman' => $visit->salesman?->user?->name,
                    'salesman_code' => $visit->salesman?->employee_code,

                    'visit_date' => $visit->visit_date
                        ? $visit->visit_date
                            ->timezone(config('app.timezone'))
                            ->format('d M Y, h:i A')
                        : null,
                    'visit_date_iso' => $visit->visit_date?->toJSON(),

                    'visit_type' => $visit->visit_type,
                    'notes' => $visit->notes,

                    'has_location' => $visit->latitude !== null
                        && $visit->longitude !== null,

                    'latitude' => $visit->latitude,
                    'longitude' => $visit->longitude,

                    'dispatches_count' => (int) $visit->dispatches_count,

                    'dispatched_quantity' => (int) ($visit->dispatched_quantity ?? 0),

                    'images' => $images,

                    'dispatches' => $visit->dispatches
                        ->map(fn ($dispatch) => [
                            'id' => $dispatch->id,
                            'catalog' => $dispatch->catalog?->name,
                            'catalog_code' => $dispatch->catalog?->code,
                            'batch_number' => $dispatch->batch?->batch_number,
                            'quantity' => $dispatch->quantity,
                            'notes' => $dispatch->notes,
                        ])
                        ->values(),
                ];
            }
        );

        return $paginator;
    }

    public function stats(): array
    {
        $base = Visit::query();

        BranchAccess::constrainRelation($base, 'salesman');

        return [
            'total' => (clone $base)->count(),

            'distribution' => (clone $base)
                ->where('visit_type', 'distribution')
                ->count(),

            'new_customer' => (clone $base)
                ->where('visit_type', 'new_customer')
                ->count(),

            'follow_up' => (clone $base)
                ->where('visit_type', 'follow_up')
                ->count(),

            'customers' => (clone $base)
                ->distinct('customer_id')
                ->count('customer_id'),
        ];
    }
}
