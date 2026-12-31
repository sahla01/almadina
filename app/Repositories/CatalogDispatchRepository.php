<?php

namespace App\Repositories;

use App\Contracts\Repositories\CatalogDispatchRepositoryInterface;
use App\Models\CatalogDispatch;
use App\Models\CatalogDispatchImage;
use App\Support\BranchAccess;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

class CatalogDispatchRepository implements CatalogDispatchRepositoryInterface
{
    private const SORTABLE_COLUMNS = [
        'dispatched_at',
        'quantity',
    ];

    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(
            1,
            min((int) ($filters['per_page'] ?? 10), 100)
        );

        $sortBy = in_array(
            $filters['sort_by'] ?? null,
            self::SORTABLE_COLUMNS,
            true
        )
            ? $filters['sort_by']
            : 'dispatched_at';

        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc'
            ? 'asc'
            : 'desc';

        $paginator = CatalogDispatch::query()
            ->with([
                'visit:id,code',
                'customer:id,name,code,shop_name',
                'salesman.user:id,name',
                'catalog:id,name,code',
                'batch:id,batch_number',
            ])

            ->tap(fn ($query) => BranchAccess::constrainRelation(
                $query,
                'salesman'
            ))

            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->whereRaw(
                        'LOWER(notes) LIKE ?',
                        ["%{$search}%"]
                    )
                        ->orWhereHas(
                            'visit',
                            fn ($v) => $v->whereRaw(
                                'LOWER(code) LIKE ?',
                                ["%{$search}%"]
                            )
                        )
                        ->orWhereHas(
                            'catalog',
                            fn ($c) => $c->whereRaw(
                                'LOWER(name) LIKE ? OR LOWER(code) LIKE ?',
                                ["%{$search}%", "%{$search}%"]
                            )
                        )
                        ->orWhereHas(
                            'customer',
                            fn ($c) => $c->whereRaw(
                                'LOWER(name) LIKE ?',
                                ["%{$search}%"]
                            )
                        )
                        ->orWhereHas(
                            'salesman.user',
                            fn ($u) => $u->whereRaw(
                                'LOWER(name) LIKE ?',
                                ["%{$search}%"]
                            )
                        );
                });
            })

            ->when(
                ! empty($filters['catalog_id']),
                fn ($query) => $query->where(
                    'catalog_id',
                    $filters['catalog_id']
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
                ! empty($filters['salesman_id']),
                fn ($query) => $query->where(
                    'salesman_id',
                    $filters['salesman_id']
                )
            )

            ->when(
                ! empty($filters['date_from']),
                fn ($query) => $query->whereDate(
                    'dispatched_at',
                    '>=',
                    $filters['date_from']
                )
            )

            ->when(
                ! empty($filters['date_to']),
                fn ($query) => $query->whereDate(
                    'dispatched_at',
                    '<=',
                    $filters['date_to']
                )
            )

            ->when(
                isset($filters['quantity_min']),
                fn ($query) => $query->where(
                    'quantity',
                    '>=',
                    $filters['quantity_min']
                )
            )

            ->when(
                isset($filters['quantity_max']),
                fn ($query) => $query->where(
                    'quantity',
                    '<=',
                    $filters['quantity_max']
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
         * Load all images for dispatches in the current page.
         * This supports multiple images per dispatch as well.
         */
        $dispatchIds = $paginator->getCollection()
            ->pluck('id')
            ->filter()
            ->values();

        $dispatchImages = CatalogDispatchImage::query()
            ->whereIn('catalog_dispatch_id', $dispatchIds)
            ->orderBy('id')
            ->get([
                'id',
                'catalog_dispatch_id',
                'file_path',
                'file_type',
            ])
            ->groupBy('catalog_dispatch_id');

        $paginator->getCollection()->transform(
            function (CatalogDispatch $dispatch) use ($dispatchImages) {

                $images = ($dispatchImages->get($dispatch->id) ?? collect())
                    ->map(function ($image) {
                        return [
                            'id' => $image->id,
                            'url' => Storage::disk('public')->url(
                                $image->file_path
                            ),
                            'file_type' => $image->file_type,
                        ];
                    })
                    ->values();

                return [
                    'id' => $dispatch->id,

                    'dispatch_code' => sprintf(
                        'D%05d',
                        $dispatch->id
                    ),

                    'visit_id' => $dispatch->visit_id,
                    'visit_code' => $dispatch->visit?->code,

                    'customer' => $dispatch->customer?->shop_name,

                    'customer_code' => $dispatch->customer?->code,

                    'salesman' => $dispatch->salesman?->user?->name,
                    'salesman_code' => $dispatch->salesman?->employee_code,

                    'catalog' => $dispatch->catalog?->name,
                    'catalog_code' => $dispatch->catalog?->code,

                    'batch_number' => $dispatch->batch?->batch_number,

                    'quantity' => $dispatch->quantity,

                    'dispatched_at' => $dispatch->dispatched_at
                        ? $dispatch->dispatched_at
                            ->timezone(config('app.timezone'))
                            ->format('d M Y, h:i A')
                        : null,
                    'dispatched_at_iso' => $dispatch->dispatched_at?->toJSON(),

                    'notes' => $dispatch->notes,

                    'has_location' => $dispatch->latitude !== null
                        && $dispatch->longitude !== null,

                    'images' => $images,
                ];
            }
        );

        return $paginator;
    }

    public function stats(): array
    {
        $base = CatalogDispatch::query();

        BranchAccess::constrainRelation($base, 'salesman');

        return [
            'total' => (clone $base)->count(),

            'quantity' => (int) (clone $base)->sum('quantity'),

            'salesmen' => (clone $base)
                ->distinct('salesman_id')
                ->count('salesman_id'),

            'catalogs' => (clone $base)
                ->distinct('catalog_id')
                ->count('catalog_id'),
        ];
    }
}
