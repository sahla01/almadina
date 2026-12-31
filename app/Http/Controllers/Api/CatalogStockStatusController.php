<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Catalog;
use App\Models\Container;
use App\Models\DailyStockOutUpdate;
use App\Services\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogStockStatusController extends Controller
{
    public function __construct(
        private CatalogService $catalogService,
    ) {}

    /**
     * List catalogs with colour stock status.
     *
     * GET /api/catalog-stock-status
     * GET /api/catalog-stock-status?search=249
     * GET /api/catalog-stock-status?search=Catalog%20249
     */
    // public function index(Request $request)
    // {
    //     $validated = $request->validate([
    //         'search' => ['nullable', 'string', 'max:100'],
    //     ]);

    //     $search = trim($validated['search'] ?? '');

    //     $catalogQuery = Catalog::query()
    //         ->where('status', 'active');

    //     // If search is provided, return only matching catalog(s).
    //     if ($search !== '') {
    //         $catalogQuery->where(function ($query) use ($search) {
    //             $query->where('name', 'like', '%' . $search . '%');

    //             if (ctype_digit($search)) {
    //                 $query->orWhere('id', (int) $search);
    //             }
    //         });
    //     }

    //     $catalogs = $catalogQuery
    //         ->select(['id', 'name'])
    //         ->get();

    //     if ($catalogs->isEmpty()) {
    //         return response()->json([
    //             'success' => true,
    //             'message' => 'No catalogs found.',
    //             'data' => [],
    //         ]);
    //     }

    //     // Get the latest daily update for each matching catalog.
    //     $latestUpdates = DailyStockOutUpdate::query()
    //         ->whereIn('catalog_id', $catalogs->pluck('id'))
    //         ->orderByDesc('update_date')
    //         ->orderByDesc('updated_at')
    //         ->get()
    //         ->unique('catalog_id')
    //         ->keyBy('catalog_id');

    //     // Temporary colour-code list from your existing controller.
    //     $allColourCodes = range(1, 25);

    //     $result = $catalogs->map(function ($catalog) use (
    //         $latestUpdates,
    //         $allColourCodes
    //     ) {
    //         $update = $latestUpdates->get($catalog->id);

    //         $outOfStockCodes = collect(
    //             $update?->out_of_stock_codes ?? []
    //         )
    //             ->map(fn ($code) => (int) $code)
    //             ->filter(fn ($code) => in_array(
    //                 $code,
    //                 $allColourCodes,
    //                 true
    //             ))
    //             ->unique()
    //             ->sort()
    //             ->values()
    //             ->all();

    //         $availableCodes = array_values(
    //             array_diff($allColourCodes, $outOfStockCodes)
    //         );

    //         return [
    //             'catalog_id' => $catalog->id,
    //             'catalog_name' => $catalog->name,
    //             'available_colour_codes' => $availableCodes,
    //             'out_of_stock_colour_codes' => $outOfStockCodes,
    //             'out_of_stock_count' => count($outOfStockCodes),
    //             'updated_at' => $update?->updated_at,
    //         ];
    //     });

    //     // Catalogs with the most out-of-stock colours appear first.
    //     $result = $result
    //         ->sort(function ($a, $b) {
    //             $countComparison = $b['out_of_stock_count']
    //                 <=> $a['out_of_stock_count'];

    //             if ($countComparison !== 0) {
    //                 return $countComparison;
    //             }

    //             return strcasecmp(
    //                 $a['catalog_name'],
    //                 $b['catalog_name']
    //             );
    //         })
    //         ->values();

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Catalog stock status retrieved successfully.',
    //         'data' => $result,
    //     ]);
    // }

    // public function catalogStockStatus(Request $request)
    // {
    //     $validated = $request->validate([
    //         'search' => ['nullable', 'string', 'max:100'],
    //     ]);

    //     $search = trim($validated['search'] ?? '');

    //     $catalogQuery = Catalog::query()
    //         ->where('status', 'active');

    //     if ($search !== '') {
    //         $catalogQuery->where(function ($query) use ($search) {
    //             $query->where('name', 'like', "%{$search}%");

    //             if (ctype_digit($search)) {
    //                 $query->orWhere('id', (int) $search);
    //             }
    //         });
    //     }

    //     // $catalogs = $catalogQuery->orderBy('name')->get();
    //     $catalogs = $catalogQuery
    //         ->orderByDesc('priority')
    //         ->orderBy('name')
    //         ->get();

    //     $catalogIds = $catalogs->pluck('id');

    //     // Get the most recent stock-out update for each catalog.
    //     $latestUpdates = DailyStockOutUpdate::query()
    //         ->whereIn('catalog_id', $catalogIds)
    //         ->select('catalog_id', DB::raw('MAX(update_date) as latest_date'))
    //         ->groupBy('catalog_id');

    //     $updates = DailyStockOutUpdate::query()
    //         ->joinSub($latestUpdates, 'latest', function ($join) {
    //             $join->on(
    //                 'daily_stock_out_updates.catalog_id',
    //                 '=',
    //                 'latest.catalog_id'
    //             )->on(
    //                 'daily_stock_out_updates.update_date',
    //                 '=',
    //                 'latest.latest_date'
    //             );
    //         })
    //         ->select('daily_stock_out_updates.*')
    //         ->orderByDesc('daily_stock_out_updates.updated_at')
    //         ->get()
    //         ->unique('catalog_id')
    //         ->keyBy('catalog_id');

    //     // $allColourCodes = range(1, 25);

    //     // $result = $catalogs->map(function ($catalog) use (
    //     //     $updates,
    //     //     $allColourCodes
    //     // ) {
    //     //     $update = $updates->get($catalog->id);

    //     //     $outOfStockCodes = collect(
    //     //         $update?->out_of_stock_codes ?? []
    //     //     )->map(fn ($code) => (int) $code)
    //     //         ->unique()
    //     //         ->sort()
    //     //         ->values()
    //     //         ->all();

    //     //     $availableCodes = array_values(
    //     //         array_diff($allColourCodes, $outOfStockCodes)
    //     //     );

    //     //     // Find upcoming containers containing this catalog.
    //     //     $incomingItems = DB::table('container_items')
    //     //         ->join(
    //     //             'containers',
    //     //             'containers.id',
    //     //             '=',
    //     //             'container_items.container_id'
    //     //         )
    //     //         ->where('container_items.catalog_id', $catalog->id)
    //     //         ->whereIn('containers.status', [
    //     //             'ordered',
    //     //             'loading',
    //     //             'at_sea',
    //     //             'at_port',
    //     //         ])
    //     //         ->select(
    //     //             'containers.id as container_id',
    //     //             'containers.container_no',
    //     //             'containers.ETC_date',
    //     //             'containers.status',
    //     //             'container_items.colour_codes',
    //     //             'container_items.rolls'
    //     //         )
    //     //         ->orderBy('containers.ETC_date')
    //     //         ->get();

    //     //     $containerColours = [];

    //     //     foreach ($incomingItems as $item) {
    //     //         $codes = is_array($item->colour_codes)
    //     //             ? $item->colour_codes
    //     //             : json_decode($item->colour_codes ?? '[]', true);

    //     //         foreach ($codes ?: [] as $code) {
    //     //             $containerColours[] = [
    //     //                 'colour_code' => (int) $code,
    //     //                 'container_id' => $item->container_id,
    //     //                 'container_no' => $item->container_no,
    //     //                 'ETC_date' => $item->ETC_date,
    //     //                 'container_status' => $item->status,
    //     //             ];
    //     //         }
    //     //     }

    //     //     return [
    //     //         'catalog_id' => $catalog->id,
    //     //         'catalog_name' => $catalog->name,
    //     //         'total_colour_count' => count($allColourCodes),
    //     //         'out_of_stock_colour_codes' => $outOfStockCodes,
    //     //         'out_of_stock_count' => count($outOfStockCodes),
    //     //         'available_colour_codes' => $availableCodes,
    //     //         'available_count' => count($availableCodes),
    //     //         'updated_date' => $update?->update_date?->format('Y-m-d'),
    //     //         'updated_at' => $update?->updated_at,
    //     //         'incoming_container_colours' => $containerColours,
    //     //     ];
    //     // });
    //     $result = $catalogs->map(function ($catalog) use ($updates) {
    //         $update = $updates->get($catalog->id);

    //         // Get total colour count from the catalogs table.
    //         $totalColourCount = (int) ($catalog->total_colour_count ?? 0);

    //         // Generate colour codes dynamically for this catalog.
    //         $allColourCodes = $totalColourCount > 0
    //             ? range(1, $totalColourCount)
    //             : [];

    //         // Get out-of-stock colour codes.
    //         $outOfStockCodes = collect(
    //             $update?->out_of_stock_codes ?? []
    //         )
    //             ->map(fn ($code) => (int) $code)
    //             ->filter(fn ($code) => in_array($code, $allColourCodes, true))
    //             ->unique()
    //             ->sort()
    //             ->values()
    //             ->all();

    //         // Calculate available colour codes.
    //         $availableCodes = array_values(
    //             array_diff($allColourCodes, $outOfStockCodes)
    //         );

    //         // Find incoming containers containing this catalog.
    //         $incomingItems = DB::table('container_items')
    //             ->join(
    //                 'containers',
    //                 'containers.id',
    //                 '=',
    //                 'container_items.container_id'
    //             )
    //             ->where('container_items.catalog_id', $catalog->id)
    //             ->whereIn('containers.status', [
    //                 'ordered',
    //                 'loading',
    //                 'at_sea',
    //                 'at_port',
    //             ])
    //             ->select(
    //                 'containers.id as container_id',
    //                 'containers.container_no',
    //                 'containers.ETC_date',
    //                 'containers.status',
    //                 'container_items.colour_codes',
    //                 'container_items.rolls'
    //             )
    //             ->orderBy('containers.ETC_date')
    //             ->get();

    //         $containerColours = [];

    //         foreach ($incomingItems as $item) {
    //             $codes = is_array($item->colour_codes)
    //                 ? $item->colour_codes
    //                 : json_decode($item->colour_codes ?? '[]', true);

    //             foreach ($codes ?: [] as $code) {
    //                 $containerColours[] = [
    //                     'colour_code' => (int) $code,
    //                     'container_id' => $item->container_id,
    //                     'container_no' => $item->container_no,
    //                     'ETC_date' => $item->ETC_date,
    //                     'container_status' => $item->status,
    //                 ];
    //             }
    //         }

    //         return [
    //             'catalog_id' => $catalog->id,
    //             'catalog_name' => $catalog->name,
    //             'total_colour_count' => $totalColourCount,
    //             'out_of_stock_colour_codes' => $outOfStockCodes,
    //             'out_of_stock_count' => count($outOfStockCodes),
    //             'available_colour_codes' => $availableCodes,
    //             'available_count' => count($availableCodes),
    //             'updated_date' => $update?->update_date?->format('Y-m-d'),
    //             'updated_at' => $update?->updated_at,
    //             'incoming_container_colours' => $containerColours,
    //         ];
    //     });

    //     // Catalogs with the most out-of-stock colours appear first.
    //     // $result = $result
    //     //     ->sortByDesc('out_of_stock_count')
    //     //     ->values();
    //     $result = $result->values();

    //     return response()->json([
    //         'success' => true,
    //         'message' => 'Catalog stock status retrieved successfully.',
    //         'data' => $result,
    //     ]);
    // }

    public function catalogStockStatus(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        // Get the branch assigned to the authenticated salesman.
        $salesman = $request->user();

        if (! $salesman || ! $salesman->branch_id) {
            return response()->json([
                'success' => false,
                'message' => 'No branch is assigned to the logged-in salesman.',
                'data' => [],
            ], 403);
        }

        $branchId = (int) $salesman->branch_id;

        $search = trim($validated['search'] ?? '');

        // Get active catalogs.
        $catalogQuery = Catalog::query()
            ->with('colours:id,catalog_id,colour_code')
            ->where('status', 'active');

        if ($search !== '') {
            $catalogQuery->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%");

                if (ctype_digit($search)) {
                    $query->orWhere('id', (int) $search);
                }
            });
        }

        $catalogs = $catalogQuery
            ->orderByDesc('priority')
            ->orderBy('name')
            ->get();

        $catalogIds = $catalogs->pluck('id');

        // Get the latest stock-out update for each catalog
        // belonging to this salesman's branch.
        $latestUpdates = DailyStockOutUpdate::query()
            ->where('branch_id', $branchId)
            ->whereIn('catalog_id', $catalogIds)
            ->select(
                'catalog_id',
                DB::raw('MAX(update_date) as latest_date')
            )
            ->groupBy('catalog_id');

        $updates = DailyStockOutUpdate::query()
            ->where('daily_stock_out_updates.branch_id', $branchId)
            ->joinSub($latestUpdates, 'latest', function ($join) {
                $join->on(
                    'daily_stock_out_updates.catalog_id',
                    '=',
                    'latest.catalog_id'
                )->on(
                    'daily_stock_out_updates.update_date',
                    '=',
                    'latest.latest_date'
                );
            })
            ->select('daily_stock_out_updates.*')
            ->orderByDesc('daily_stock_out_updates.updated_at')
            ->get()
            ->unique('catalog_id')
            ->keyBy('catalog_id');

        $result = $catalogs->map(function ($catalog) use ($updates) {
            $update = $updates->get($catalog->id);
            $allColourCodes = $this->catalogService->getColourCodes($catalog);
            $isNumericCatalog = $catalog->colour_code_type !== 'alphanumeric';

            $outOfStockCodes = collect(
                $update?->out_of_stock_codes ?? []
            )
                ->map(fn ($code): int|string => $isNumericCatalog
                    ? (int) $code
                    : strtoupper(trim((string) $code)))
                ->filter(fn ($code) => in_array($code, $allColourCodes, true))
                ->unique()
                ->sort(fn (int|string $left, int|string $right): int => $isNumericCatalog
                    ? $left <=> $right
                    : strcasecmp($left, $right))
                ->values()
                ->all();

            $availableCodes = array_values(
                array_diff($allColourCodes, $outOfStockCodes)
            );

            // Get incoming containers containing this catalog.
            $incomingItems = DB::table('container_items')
                ->join(
                    'containers',
                    'containers.id',
                    '=',
                    'container_items.container_id'
                )
                ->where('container_items.catalog_id', $catalog->id)
                ->where('containers.is_active', true)
                ->whereIn('containers.status', [
                    'ordered',
                    'loading',
                    'at_sea',
                    'at_port',
                ])
                ->select(
                    'containers.id as container_id',
                    'containers.container_no',
                    'containers.ETC_date',
                    'containers.status',
                    'container_items.colour_codes',
                    'container_items.rolls'
                )
                ->orderBy('containers.ETC_date')
                ->get();

            $containerColours = [];

            foreach ($incomingItems as $item) {
                $codes = is_array($item->colour_codes)
                    ? $item->colour_codes
                    : json_decode($item->colour_codes ?? '[]', true);

                foreach ($codes ?: [] as $code) {
                    $containerColours[] = [
                        'colour_code' => $isNumericCatalog
                            ? (int) $code
                            : strtoupper(trim((string) $code)),
                        'container_id' => $item->container_id,
                        'container_no' => $item->container_no,
                        'ETC_date' => $item->ETC_date,
                        'container_status' => $item->status,
                    ];
                }
            }

            return [
                'catalog_id' => $catalog->id,
                'catalog_name' => $catalog->name,
                'colour_code_type' => $catalog->colour_code_type ?? 'numeric',
                'total_colour_count' => count($allColourCodes),
                'out_of_stock_colour_codes' => $outOfStockCodes,
                'out_of_stock_count' => count($outOfStockCodes),
                'available_colour_codes' => $availableCodes,
                'available_count' => count($availableCodes),
                'updated_date' => $update?->update_date?->format('Y-m-d'),
                'updated_at' => $update?->updated_at,
                'incoming_container_colours' => $containerColours,
            ];
        })
            ->filter(fn ($catalogStatus) => $catalogStatus['out_of_stock_count'] > 0)
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Catalog stock status retrieved successfully.',
            'branch_id' => $branchId,
            'data' => $result,
        ]);
    }

    public function stockIncoming(Request $request)
    {
        $validated = $request->validate([
            'tab' => ['nullable', 'in:incoming,out_of_stock'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $tab = $validated['tab'] ?? 'incoming';
        $search = trim($validated['search'] ?? '');

        if ($tab === 'out_of_stock') {
            return $this->outOfStockList($search);
        }

        $containers = Container::query()
            ->with(['items.catalog', 'attachments'])
            ->where('is_active', true)
            ->whereIn('status', [
                'ordered',
                'loading',
                'at_sea',
                'at_port',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('container_no', 'like', "%{$search}%")
                        ->orWhereHas('items.catalog', function ($catalogQuery) use ($search) {
                            $catalogQuery->where('name', 'like', "%{$search}%");

                            if (ctype_digit($search)) {
                                $catalogQuery->orWhere('id', (int) $search);
                            }
                        });
                });
            })
            ->orderBy('ETC_date')
            ->get();

        $data = $containers->map(function ($container) {
            $items = $container->items;

            return [
                'container_id' => $container->id,
                'container_no' => $container->container_no,
                'status' => $container->status,
                'ETC_date' => $container->ETC_date,
                'note' => $container->notes,
                'catalog_count' => $items
                    ->pluck('catalog_id')
                    ->unique()
                    ->count(),
                'total_rolls' => (int) $items->sum('rolls'),
                // 'items' => $items->map(function ($item) {
                //     $codes = $item->colour_codes;

                //     if (!is_array($codes)) {
                //         $codes = json_decode($codes ?? '[]', true) ?: [];
                //     }

                //     return [
                //         'catalog_id' => $item->catalog_id,
                //         'catalog_name' => $item->catalog?->name,
                //         'colour_codes' => array_map('intval', $codes),
                //         'rolls' => (int) $item->rolls,
                //     ];
                // })->values(),

                'attachments' => $container->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'original_name' => $attachment->original_name,
                        'file_type' => $attachment->file_type,
                        'file_path' => $attachment->file_path,
                        'url' => asset('storage/'.$attachment->file_path),
                    ];
                })->values(),
                // 'items' => $items->map(function ($item) {
                //     $codes = $item->colour_codes;

                //     // Decode JSON if the value is stored as a string.
                //     if (is_string($codes)) {
                //         $decoded = json_decode($codes, true);

                //         $codes = json_last_error() === JSON_ERROR_NONE
                //             ? $decoded
                //             : [];
                //     }

                //     if (! is_array($codes)) {
                //         $codes = [];
                //     }

                //     // Split hyphen-separated codes such as "4-5-10".
                //     $colourCodes = [];

                //     foreach ($codes as $code) {
                //         if (is_numeric($code)) {
                //             $colourCodes[] = (int) $code;

                //             continue;
                //         }

                //         if (is_string($code)) {
                //             $parts = preg_split('/[-,]+/', trim($code));

                //             foreach ($parts as $part) {
                //                 if ($part !== '' && ctype_digit($part)) {
                //                     $colourCodes[] = (int) $part;
                //                 }
                //             }
                //         }
                //     }

                //     return [
                //         'catalog_id' => $item->catalog_id,
                //         'catalog_name' => $item->catalog?->name,
                //         'colour_codes' => array_values(array_unique($colourCodes)),
                //         'rolls' => (int) $item->rolls,
                //     ];
                // })->values(),

                'items' => $items->map(function ($item) {

                    // Decode colour codes.
                    $codes = $item->colour_codes;

                    if (is_string($codes)) {
                        $codes = json_decode($codes, true) ?? [];
                    }

                    if (! is_array($codes)) {
                        $codes = [];
                    }

                    // Decode per-colour meter and roll details.
                    $colourDetails = $item->colour_details;

                    if (is_string($colourDetails)) {
                        $colourDetails = json_decode($colourDetails, true) ?? [];
                    }

                    if (! is_array($colourDetails)) {
                        $colourDetails = [];
                    }

                    // Preserve both numeric and alphanumeric colour codes.
                    $colourCodes = [];

                    foreach ($codes as $code) {
                        $code = trim((string) $code);

                        if ($code === '') {
                            continue;
                        }

                        // Support hyphen-separated and comma-separated codes.
                        $parts = preg_split('/[-,]+/', $code);

                        foreach ($parts as $part) {
                            $part = trim($part);

                            if ($part !== '') {
                                $colourCodes[] = ctype_digit($part)
                                    ? (int) $part
                                    : strtoupper($part);
                            }
                        }
                    }

                    // Return meter and rolls for each colour.
                    $colours = collect($colourDetails)->map(function ($detail) {
                        return [
                            'colour_code' => (string) ($detail['colour_code'] ?? ''),
                            'meter' => (float) ($detail['meter'] ?? 0),
                            'rolls' => (int) ($detail['rolls'] ?? 0),
                        ];
                    })->values();

                    return [
                        'container_item_id' => (int) $item->id,
                        'catalog_id' => (int) $item->catalog_id,
                        'catalog_name' => $item->catalog?->name,
                        'colour_codes' => array_values(array_unique($colourCodes)),
                        'meter' => (float) $colours->sum('meter'),
                        'rolls' => (int) $item->rolls,
                        'colour_details' => $colours,
                    ];
                })->values(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'message' => 'Incoming stock retrieved successfully.',
            'data' => $data,
        ]);
    }

    /**
     * Out-of-stock tab data.
     */
    private function outOfStockList(string $search)
    {
        $catalogs = Catalog::query()
            ->where('status', 'active')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('name', 'like', "%{$search}%");

                    if (ctype_digit($search)) {
                        $subQuery->orWhere('id', (int) $search);
                    }
                });
            })
            ->orderBy('name')
            ->get();

        $data = $catalogs->map(function ($catalog) {
            $update = DailyStockOutUpdate::where('catalog_id', $catalog->id)
                ->orderByDesc('update_date')
                ->orderByDesc('updated_at')
                ->first();

            $codes = collect($update?->out_of_stock_codes ?? [])
                ->map(fn ($code) => (int) $code)
                ->unique()
                ->sort()
                ->values();

            return [
                'catalog_id' => $catalog->id,
                'catalog_name' => $catalog->name,
                'out_of_stock_colour_codes' => $codes,
                'out_of_stock_count' => $codes->count(),
                'updated_date' => $update?->update_date?->format('Y-m-d'),
                'updated_at' => $update?->updated_at,
            ];
        })
            ->filter(fn ($item) => $item['out_of_stock_count'] > 0)
            ->sortByDesc('out_of_stock_count')
            ->values();

        return response()->json([
            'success' => true,
            'message' => 'Out-of-stock stock retrieved successfully.',
            'data' => $data,
        ]);
    }
}
