<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\DailyStockOutUpdate;
use App\Services\CatalogService;
use App\Support\BranchAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DailyStockOutController extends Controller
{
    public function __construct(
        private CatalogService $catalogService,
    ) {}

    /**
     * Return the colour codes configured for the selected catalog.
     */
    private function colourCodes(?Catalog $catalog): array
    {
        return $catalog ? $this->catalogService->getColourCodes($catalog) : [];
    }

    /**
     * @return list<int|string>
     */
    private function normalizeStockOutCodes(?Catalog $catalog, mixed $codes): array
    {
        if (! $catalog) {
            return [];
        }

        if (is_string($codes)) {
            $decoded = json_decode($codes, true);
            $codes = is_array($decoded) ? $decoded : [];
        }

        if (! is_array($codes)) {
            return [];
        }

        $validCodes = $this->catalogService->getColourCodes($catalog);
        $isNumericCatalog = $catalog->colour_code_type !== 'alphanumeric';

        return collect($codes)
            ->map(fn ($code): int|string => $isNumericCatalog
                ? (int) $code
                : strtoupper(trim((string) $code)))
            ->filter(fn (int|string $code): bool => in_array($code, $validCodes, true))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Return the IDs of branches accessible to the logged-in user.
     */
    private function accessibleBranchIds($branches): array
    {
        return collect($branches)
            ->map(function ($branch) {
                if (is_array($branch)) {
                    return (int) $branch['id'];
                }

                return (int) $branch->id;
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Display the daily stock-out page.
     */
    public function index(Request $request)
    {
        // Validate query parameters.
        $validated = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'catalog_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /*
         * Load only branches the logged-in user is allowed to access.
         * BranchAccess is responsible for applying the user's branch permissions.
         */
        $branches = BranchAccess::options(['id', 'name']);

        $allowedBranchIds = $this->accessibleBranchIds($branches);

        // Do not allow users without accessible branches to view branch data.
        if (empty($allowedBranchIds)) {
            abort(403, 'No branches are assigned to your account.');
        }

        // Use the requested branch only if the user has permission to access it.
        if (! empty($validated['branch_id'])) {
            $requestedBranchId = (int) $validated['branch_id'];

            abort_unless(
                in_array($requestedBranchId, $allowedBranchIds, true),
                403,
                'You are not authorized to access this branch.'
            );

            $selectedBranchId = $requestedBranchId;
        } else {
            // Select the first permitted branch by default.
            $selectedBranchId = $allowedBranchIds[0];
        }

        // Load active catalogs.
        $catalogs = Catalog::query()
            ->with('colours:id,catalog_id,colour_code')
            ->where('status', 'active')
            ->orderBy('name')
            ->get();

        // Select the requested catalog, or the first available catalog.
        $catalogId = $validated['catalog_id']
            ?? $catalogs->first()?->id;

        $catalog = $catalogId
            ? $catalogs->firstWhere('id', (int) $catalogId)
            : null;

        // Generate colour codes for the selected catalog.
        $allCodes = $this->colourCodes($catalog);

        $today = now()->toDateString();

        $todayUpdate = null;
        $yesterdayUpdate = null;
        $history = collect();

        if ($catalog) {
            // Today's stock-out update for the selected branch and catalog.
            $todayUpdate = DailyStockOutUpdate::query()
                ->where('branch_id', $selectedBranchId)
                ->where('catalog_id', $catalog->id)
                ->whereDate('update_date', $today)
                ->first();

            // Most recent stock-out update before today for this branch/catalog.
            $yesterdayUpdate = DailyStockOutUpdate::query()
                ->where('branch_id', $selectedBranchId)
                ->where('catalog_id', $catalog->id)
                ->whereDate('update_date', '<', $today)
                ->orderByDesc('update_date')
                ->orderByDesc('updated_at')
                ->first();

            // History must also be limited to the selected branch.
            $history = DailyStockOutUpdate::query()
                ->with(['catalog', 'creator'])
                ->where('branch_id', $selectedBranchId)
                ->where('catalog_id', $catalog->id)
                ->orderByDesc('update_date')
                ->orderByDesc('updated_at')
                ->limit(30)
                ->get();
        }

        $outCodes = $todayUpdate
            ? $this->normalizeStockOutCodes($catalog, $todayUpdate->out_of_stock_codes)
            : [];

        $previousCodes = $yesterdayUpdate
            ? $this->normalizeStockOutCodes($catalog, $yesterdayUpdate->out_of_stock_codes)
            : [];

        $newlyOut = array_values(
            array_diff($outCodes, $previousCodes)
        );

        $backInStock = array_values(
            array_diff($previousCodes, $outCodes)
        );

        $selectedDate = $validated['date']
            ?? $today;

        /*
         * Load date-wise stock-out records only for the selected branch.
         * The selected branch has already been checked against BranchAccess.
         */
        $dateWiseStockOuts = DailyStockOutUpdate::query()
            ->with(['catalog', 'branch'])
            ->where('branch_id', $selectedBranchId)
            ->whereDate('update_date', $selectedDate)
            ->orderBy('catalog_id')
            ->get();

        $branchWiseStockOuts = $dateWiseStockOuts
            ->groupBy('branch_id');

        /*
|--------------------------------------------------------------------------
| All Catalog Stock-outs
|--------------------------------------------------------------------------
| For each active catalog, get the latest update up to today
| for the selected branch.
| This includes today's update or the latest previous update.
*/

        $allStockOuts = collect();

        $latestUpdates = DailyStockOutUpdate::query()
            ->where('branch_id', $selectedBranchId)
            ->whereDate('update_date', '<=', $today)
            ->orderByDesc('update_date')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('catalog_id')
            ->map(fn ($updates) => $updates->first());

        $selectedBranch = collect($branches)->first(function ($branch) use ($selectedBranchId) {
            $id = is_array($branch) ? $branch['id'] : $branch->id;

            return (int) $id === (int) $selectedBranchId;
        });

        $branchName = $selectedBranch
            ? (is_array($selectedBranch)
                ? ($selectedBranch['name'] ?? 'Branch')
                : ($selectedBranch->name ?? 'Branch'))
            : 'Branch';

        foreach ($catalogs as $catalogItem) {

            $update = $latestUpdates->get($catalogItem->id);

            if (! $update) {
                continue;
            }

            $codes = $update->out_of_stock_codes ?? [];

            if (is_string($codes)) {
                $decoded = json_decode($codes, true);
                $codes = is_array($decoded) ? $decoded : [];
            }

            if (! is_array($codes)) {
                $codes = [];
            }

            $codes = $this->normalizeStockOutCodes($catalogItem, $codes);

            // Show only catalogs that currently have stock-out colour codes.
            if (empty($codes)) {
                continue;
            }

            $updateDate = Carbon::parse(
                $update->update_date
            )->toDateString();

            $allStockOuts->push([
                'branch_id' => $selectedBranchId,
                'branch_name' => $branchName,
                'catalog_id' => $catalogItem->id,
                'catalog_name' => $catalogItem->name,
                'out_of_stock_codes' => $codes,
                'out_of_stock_count' => count($codes),
                'update_date' => $updateDate,
                'updated_today' => $updateDate === $today,

            ]);
        }

        return view('stock-out.daily-stock-out', [
            'catalogs' => $catalogs,
            'branches' => $branches,
            'allowedBranchIds' => $allowedBranchIds,
            'selectedBranchId' => $selectedBranchId,

            'catalog' => $catalog,
            'selectedCatalog' => $catalog,

            'todayUpdate' => $todayUpdate,
            'yesterdayUpdate' => $yesterdayUpdate,
            'history' => $history,

            'allCodes' => $allCodes,
            'outCodes' => $outCodes,
            'previousCodes' => $previousCodes,
            'newlyOut' => $newlyOut,
            'backInStock' => $backInStock,

            'today' => $today,
            'selectedDate' => $selectedDate,
            'dateWiseStockOuts' => $dateWiseStockOuts,
            'branchWiseStockOuts' => $branchWiseStockOuts,
            'allStockOuts' => $allStockOuts,
        ]);
    }

    /**
     * Save and publish the daily stock-out update.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'branch_id' => [
                'required',
                'integer',
                'exists:branches,id',
            ],
            'catalog_id' => [
                'required',
                'integer',
                'exists:catalogs,id',
            ],
            'out_of_stock_codes' => [
                'nullable',
                'string',
                'max:2000',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:5000',
            ],
        ]);

        /*
         * Verify branch authorization again when saving.
         * Never rely only on the branch_id submitted by the Blade form.
         */
        $branches = BranchAccess::options(['id', 'name']);

        $allowedBranchIds = $this->accessibleBranchIds($branches);

        $branchId = (int) $validated['branch_id'];

        abort_unless(
            in_array($branchId, $allowedBranchIds, true),
            403,
            'You are not authorized to update stock-out details for this branch.'
        );

        $catalog = Catalog::findOrFail(
            $validated['catalog_id']
        );

        if ($catalog->status !== 'active') {
            throw ValidationException::withMessages([
                'catalog_id' => 'This catalog is inactive.',
            ]);
        }

        // Accept codes such as 2-4-5 or 2,4,5.
        $input = trim(
            $validated['out_of_stock_codes'] ?? ''
        );

        $codes = $input === ''
            ? []
            : preg_split('/[-,]+/', $input);

        $codes = array_map(
            fn ($code) => trim($code),
            $codes
        );

        $validCodes = $this->catalogService->getColourCodes($catalog);

        if ($validCodes === [] && $input !== '') {
            throw ValidationException::withMessages([
                'out_of_stock_codes' => 'This catalog has no colour codes configured.',
            ]);
        }

        $isNumericCatalog = $catalog->colour_code_type !== 'alphanumeric';
        foreach ($codes as $index => $code) {
            $normalizedCode = $isNumericCatalog
                ? (ctype_digit($code) ? (int) $code : 0)
                : strtoupper($code);

            if ($code === '' || ! in_array($normalizedCode, $validCodes, true)) {
                $message = $isNumericCatalog
                    ? 'Enter valid colour codes from 1 to '.count($validCodes).', separated by hyphens or commas.'
                    : 'Enter colour codes configured for this catalog, separated by hyphens or commas.';

                throw ValidationException::withMessages([
                    'out_of_stock_codes' => $message,
                ]);
            }

            $codes[$index] = $normalizedCode;
        }

        $codes = array_values(array_unique($codes));
        sort($codes, $isNumericCatalog ? SORT_NUMERIC : SORT_STRING);

        $today = now()->toDateString();

        DB::transaction(function () use (
            $catalog,
            $today,
            $codes,
            $validated,
            $branchId
        ) {
            DailyStockOutUpdate::updateOrCreate(
                [
                    'branch_id' => $branchId,
                    'catalog_id' => $catalog->id,
                    'update_date' => $today,
                ],
                [
                    'out_of_stock_codes' => $codes,
                    'notes' => $validated['notes'] ?? null,
                    'created_by' => Auth::id(),
                    'published_at' => now(),
                ]
            );
        });

        return redirect()
            ->route('daily-stock-out.index', [
                'branch_id' => $branchId,
                'catalog_id' => $catalog->id,
            ])
            ->with(
                'success',
                'Daily stock-out update saved and published successfully.'
            );
    }
}
