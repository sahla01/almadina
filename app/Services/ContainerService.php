<?php

namespace App\Services;

use App\Models\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;


class ContainerService
{
    /**
     * Get the container list with search, status and pagination filters.
     */
    // public function getList(array $filters = [])
    // {
    //     $query = Container::with('items.catalog')
    //         ->when(!empty($filters['search']), function ($query) use ($filters) {
    //             $query->where(
    //                 'container_no',
    //                 'like',
    //                 '%' . $filters['search'] . '%'
    //             );
    //         })
    //         ->when(!empty($filters['status']), function ($query) use ($filters) {
    //             $query->where('status', $filters['status']);
    //         });

    //     $perPage = (int) ($filters['per_page'] ?? 10);

    //     $perPage = in_array($perPage, [10, 25, 50, 100])
    //         ? $perPage
    //         : 10;

    //     return $query->orderByDesc('id')
    //         ->paginate($perPage)
    //         ->withQueryString();
    // }
    public function getList(array $filters = [])
    {
        $query = Container::with(['items.catalog', 'branchDetails', 'attachments'])
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                $query->where('container_no', 'like', '%'.$filters['search'].'%');
            })

            ->when(! empty($filters['branch']), function ($query) use ($filters) {
                $query->where('branch', $filters['branch']);
            })
            ->when(! empty($filters['status']), function ($query) use ($filters) {
                $query->where('status', $filters['status']);
            })
            ->when(isset($filters['is_active']) && $filters['is_active'] !== '', function ($query) use ($filters) {
                $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
            });

        $perPage = (int) ($filters['per_page'] ?? 10);

        $perPage = in_array($perPage, [10, 25, 50, 100])
            ? $perPage
            : 10;

        return $query->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Create a container and save its catalog/colour details.
     */
    public function create(array $data): Container
    {
        return DB::transaction(function () use ($data) {
            $items = $data['items'];

            unset($data['items']);

            $data['updated_by'] = Auth::id();

            $data['arrived_at'] = $data['status'] === 'arrived'
                ? now()
                : null;

            $container = Container::create($data);

            $this->syncItems($container, $items);

            return $container->load('items.catalog');
        });
    }

    /**
     * Update a container and replace its catalog/colour details.
     */
    public function update(
        Container $container,
        array $data
    ): Container {
        return DB::transaction(function () use ($container, $data) {
            $items = $data['items'];

            unset($data['items']);

            $data['updated_by'] = Auth::id();

            if ($data['status'] === 'arrived') {
                $data['arrived_at'] = $container->arrived_at ?? now();
            } else {
                $data['arrived_at'] = null;
            }

            $container->update($data);

            // Replace the existing catalog rows.
            $container->items()->delete();

            $this->syncItems($container, $items);

            return $container->load('items.catalog');
        });
    }

    /**
     * Save catalog items with multiple colour rows.
     *
     * Expected input:
     *
     * items[n][catalog_id]
     * items[n][colours][n][colour_code]
     * items[n][colours][n][meter]
     * items[n][colours][n][rolls]
     */
    private function syncItems(
        Container $container,
        array $items
    ): void {
        foreach ($items as $item) {
            $colourRows = $item['colours'] ?? [];

            $colourDetails = [];
            $colourCodes = [];
            $totalRolls = 0;

            foreach ($colourRows as $colour) {
                $colourCode = trim(
                    (string) ($colour['colour_code'] ?? '')
                );

                // Ignore completely empty colour rows.
                if ($colourCode === '') {
                    continue;
                }

                $meter = (float) ($colour['meter'] ?? 0);
                $rolls = (int) ($colour['rolls'] ?? 0);

                $colourDetails[] = [
                    'colour_code' => $colourCode,
                    'meter' => $meter,
                    'rolls' => $rolls,
                ];

                $colourCodes[] = $colourCode;

                $totalRolls += $rolls;
            }

            // Preserve unique legacy colour codes for existing code.
            $colourCodes = array_values(
                array_unique($colourCodes)
            );

            $container->items()->create([
                'catalog_id' => $item['catalog_id'],

                // Existing field retained for compatibility.
                'colour_codes' => $colourCodes,

                // New JSON field containing all colour rows.
                'colour_details' => $colourDetails,

                // Existing field now contains total rolls for the catalog.
                'rolls' => $totalRolls,
            ]);
        }
    }

    /**
     * Delete a container and its associated catalog items.
     */
    public function delete(Container $container): void
    {
        DB::transaction(function () use ($container) {
            $container->items()->delete();

            $container->delete();
        });
    }

    /**
     * Mark the container as arrived.
     */
    public function markArrived(Container $container): Container
    {
        return DB::transaction(function () use ($container) {
            $container->update([
                'status' => 'arrived',
                'arrived_at' => $container->arrived_at ?? now(),
                'updated_by' => Auth::id(),
            ]);

            return $container->fresh();
        });
    }

    public function getContainersForPdf(Request $request)
    {
        $query = Container::with('branchDetails', 'items.catalog')
            ->where('is_active', true)
            ->orderByDesc('id');

        // Search by container number
        if ($request->filled('search')) {
            $query->where(
                'container_no',
                'like',
                '%'.$request->search.'%'
            );
        }

        // Filter by branch
        if ($request->filled('branch')) {
            $query->where('branch', $request->branch);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return $query->get();
    }
}
