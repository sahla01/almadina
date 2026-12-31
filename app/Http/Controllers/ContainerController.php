<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\Container;
use App\Models\Country;
use App\Services\ContainerService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContainerController extends Controller
{
    protected ContainerService $containerService;

    public function __construct(ContainerService $containerService)
    {
        $this->containerService = $containerService;
    }

    /**
     * Display the containers list and Add/Edit form.
     */
    public function index(Request $request)
    {
        $containers = $this->containerService->getList(
            $request->only('search', 'branch', 'status', 'is_active', 'per_page')
        );

        $isCreate = session('show_create', false)
            || $request->boolean('create');

        $selectedContainer = null;

        // Load the selected container for editing.
        if (! $isCreate && $request->filled('edit')) {
            // $selectedContainer = Container::with('items.catalog')
            //     ->find($request->integer('edit'));
            $selectedContainer = Container::with([
                'items.catalog',
                'attachments',
            ])->find($request->integer('edit'));
        }

        // Select the first container when no container is selected.
        if (! $isCreate && ! $selectedContainer) {
            $selectedContainer = $containers->first();

            if ($selectedContainer) {
                $selectedContainer->load('items.catalog', 'attachments');
            }
        }

        // Default item structure for the Add form.
        $items = collect([
            [
                'catalog_id' => '',
                'colours' => [
                    [
                        'colour_code' => '',
                        'meter' => '',
                        'rolls' => 1,
                    ],
                ],
            ],
        ]);

        // Prepare saved items for the Edit form.
        if ($selectedContainer) {
            $items = $selectedContainer->items->map(function ($item) {
                $colourDetails = $item->colour_details ?? [];

                // Support JSON stored as a string if the model does not cast it.
                if (is_string($colourDetails)) {
                    $decoded = json_decode($colourDetails, true);
                    $colourDetails = is_array($decoded) ? $decoded : [];
                }

                // If new colour details exist, use them.
                if (
                    is_array($colourDetails)
                    && ! empty($colourDetails)
                ) {
                    $colours = $colourDetails;
                } else {
                    // Fall back to legacy colour_codes and rolls.
                    $legacyCodes = $item->colour_codes ?? [];

                    if (is_string($legacyCodes)) {
                        $decoded = json_decode($legacyCodes, true);

                        $legacyCodes = is_array($decoded)
                            ? $decoded
                            : explode('-', $legacyCodes);
                    }

                    if (! is_array($legacyCodes)) {
                        $legacyCodes = [];
                    }

                    $colours = collect($legacyCodes)
                        ->map(function ($code) use ($item) {
                            return [
                                'colour_code' => $code,
                                'meter' => '',
                                'rolls' => $item->rolls ?? 1,
                            ];
                        })
                        ->values()
                        ->all();
                }

                // Ensure the edit form always has at least one colour row.
                if (empty($colours)) {
                    $colours = [
                        [
                            'colour_code' => '',
                            'meter' => '',
                            'rolls' => 1,
                        ],
                    ];
                }

                return [
                    'catalog_id' => $item->catalog_id,
                    'colours' => $colours,
                ];
            });

            if ($items->isEmpty()) {
                $items = collect([
                    [
                        'catalog_id' => '',
                        'colours' => [
                            [
                                'colour_code' => '',
                                'meter' => '',
                                'rolls' => 1,
                            ],
                        ],
                    ],
                ]);
            }
        }

        // Keep old submitted values when validation fails.
        if ($request->old('items')) {
            $items = collect($request->old('items'));
        }

        $catalogs = Catalog::where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name']);

        // $branchOptions = $this->branchOptions;
        // $branchOptions = Country::query()
        //     ->orderBy('name')
        //     ->get(['id', 'name']);

        $branchOptions = Branch::query()
            ->orderBy('name')
            ->get(['id', 'name']);
        $stats = [
            'total' => Container::count(),
            'in_transit' => Container::whereIn('status', ['at_sea', 'at_port'])->count(),
            'ordered' => Container::whereIn('status', ['ordered', 'loading'])->count(),
            'arrived' => Container::where('status', 'arrived')->count(),
        ];

        return view('containers.index', compact(
            'containers',
            'selectedContainer',
            'items',
            'isCreate',
            'catalogs',
            'branchOptions',
            'stats'
        ));
    }

    /**
     * Open the Add container form.
     */
    public function create()
    {
        return redirect()->route('admin.containers.index', [
            'create' => 1,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateContainer($request);

        // Remove attachment fields before passing data to the service.
        unset($data['attachments'], $data['delete_attachments']);

        $data['is_active'] = $data['is_active'] ?? true;

        // Create the container and save its catalog items.
        $container = $this->containerService->create($data);

        // Save uploaded files against the newly created container.
        $this->saveAttachments($request, $container);

        if ($request->expectsJson()) {
            session()->flash('success', 'Container created successfully.');

            return response()->json([
                'success' => true,
                'message' => 'Container created successfully.',
                'redirect' => route('admin.containers.index'),
            ]);
        }

        return redirect()
            ->route('admin.containers.index')
            ->with('success', 'Container created successfully.');
    }

    /**
     * Open the selected container in the Edit panel.
     */
    public function edit(Container $container)
    {

        $data = $this->validateContainer($request, $container);

        unset($data['attachments'], $data['delete_attachments']);

        $container = $this->containerService->update($container, $data);

        $this->saveAttachments($request, $container);

        return redirect()->route('admin.containers.index', [
            'edit' => $container->id,
        ]);
    }

    public function update(Request $request, Container $container)
    {
        $data = $this->validateContainer($request, $container);

        // Do not pass attachment fields to ContainerService.
        unset($data['attachments'], $data['delete_attachments']);

        // Update the container and its catalog items.
        $container = $this->containerService->update($container, $data);

        // Save new uploads and process attachment deletions.
        $this->saveAttachments($request, $container);

        if ($request->expectsJson()) {
            session()->flash('success', 'Container updated successfully.');

            return response()->json([
                'success' => true,
                'message' => 'Container updated successfully.',
                'redirect' => route('admin.containers.index'),
            ]);
        }

        return redirect()
            ->route('admin.containers.index')
            ->with('success', 'Container updated successfully.');
    }

    /**
     * Delete a container.
     */
    public function destroy(Container $container)
    {
        $this->containerService->delete($container);

        return redirect()
            ->route('admin.containers.index')
            ->with('success', 'Container deleted successfully.');
    }

    /**
     * Validate container fields and nested colour rows.
     */
    private function validateContainer(
        Request $request,
        ?Container $container = null
    ): array {
        if ($request->has('is_active')) {
            $val = $request->input('is_active');
            $request->merge([
                'is_active' => in_array($val, [1, '1', true, 'true', 'active'], true),
            ]);
        }

        $rules = [
            'container_no' => [
                'required',
                'string',
                'max:100',
                Rule::unique('containers', 'container_no')
                    ->ignore($container?->id),
            ],

            'is_active' => [
                'nullable',
                'boolean',
            ],

            'loading_date' => [
                'nullable',
                'date',
            ],

            'ETC_date' => [
                'required',
                'date',
                'after_or_equal:loading_date',
            ],

            'branch' => [
                'required',
                'integer',
                Rule::exists('branches', 'id'),
            ],

            'status' => [
                'required',
                Rule::in([
                    'ordered',
                    'loading',
                    'at_sea',
                    'at_port',
                    'arrived',
                ]),
            ],

            'note' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'items' => [
                'required',
                'array',
                'min:1',
            ],

            'items.*.catalog_id' => [
                'required',
                'integer',
                'min:1',
                'distinct',
                Rule::exists('catalogs', 'id')
                    ->where('status', 'active'),
            ],

            'items.*.colours' => [
                'required',
                'array',
                'min:1',
            ],

            'items.*.colours.*.colour_code' => [
                'required',
                'string',
                'max:100',
            ],

            'items.*.colours.*.meter' => [
                'required',
                'numeric',
                // 'min:>0',
                'gt:0',
            ],

            'items.*.colours.*.rolls' => [
                'required',
                'integer',
                'min:1',
            ],

            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => [
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:1024',
            ],
            'delete_attachments' => ['nullable', 'array'],
            'delete_attachments.*' => ['integer', 'distinct'],

        ];

        $validated = $request->validate($rules, [], [
            'ETC_date' => 'arrival date',
        ]);

        // foreach ($validated['items'] as $item) {
        //     $catalogId = $item['catalog_id'];

        //     $catalog = Catalog::find($catalogId);

        //     $seenColourCodes = [];
        //     $duplicates = [];

        //     foreach ($item['colours'] as $colour) {
        //         $colourCode = trim((string) $colour['colour_code']);

        //         // Compare colour codes without case sensitivity.
        //         $normalizedCode = mb_strtolower($colourCode);

        //         if (isset($seenColourCodes[$normalizedCode])) {
        //             $duplicates[$normalizedCode] = $colourCode;

        //             continue;
        //         }

        //         $seenColourCodes[$normalizedCode] = true;
        //     }

        //     if (! empty($duplicates)) {
        //         $codes = array_values($duplicates);

        //         $label = count($codes) > 1
        //             ? 'duplicate colour codes'
        //             : 'duplicate colour code';

        //         $duplicateColourErrors[] =
        //             "Catalog '{$catalog?->name}' contains {$label}: "
        //             .implode(', ', $codes).'.';
        //     }
        // }

        $duplicateColourErrors = [];
        $invalidColourErrors = [];

        $catalogCache = [];

        foreach ($validated['items'] as $itemIndex => $item) {
            $catalogId = $item['catalog_id'];

            // Load each catalog only once.
            if (! isset($catalogCache[$catalogId])) {
                $catalogCache[$catalogId] = Catalog::find($catalogId);
            }

            $catalog = $catalogCache[$catalogId];

            if (! $catalog) {
                continue;
            }

            // Get the valid colour codes configured for this catalog.
            $isNumericCatalog = ($catalog->colour_code_type ?? 'numeric') !== 'alphanumeric';

            $allowedCodes = collect($catalog->colourCodes())
                ->map(function ($code) use ($isNumericCatalog) {
                    return $isNumericCatalog
                        ? (string) (int) $code
                        : strtoupper(trim((string) $code));
                })
                ->all();

            $seenColourCodes = [];
            $duplicates = [];

            foreach ($item['colours'] as $colourIndex => $colour) {
                $colourCode = trim((string) $colour['colour_code']);

                // Normalize according to the catalog's colour code type.
                $normalizedCode = $isNumericCatalog
                    ? (string) (int) $colourCode
                    : strtoupper($colourCode);

                // Check whether the colour code exists in this catalog.
                if (! in_array($normalizedCode, $allowedCodes, true)) {
                    $invalidColourErrors[
                        "items.{$itemIndex}.colours.{$colourIndex}.colour_code"
                    ] = "Colour code '{$colourCode}' does not exist in catalog '{$catalog->name}'. Please select a valid colour code.";

                    continue;
                }

                // Check duplicate colour codes.
                if (isset($seenColourCodes[$normalizedCode])) {
                    $duplicates[$normalizedCode] = $colourCode;

                    continue;
                }

                $seenColourCodes[$normalizedCode] = true;
            }

            if (! empty($duplicates)) {
                $codes = array_values($duplicates);

                $label = count($codes) > 1
                    ? 'duplicate colour codes'
                    : 'duplicate colour code';

                $duplicateColourErrors[] =
                    "Catalog '{$catalog->name}' contains {$label}: "
                    .implode(', ', $codes).'.';
            }
        }

        // Return invalid colour code errors.
        if (! empty($invalidColourErrors)) {
            throw ValidationException::withMessages($invalidColourErrors);
        }

        if (! empty($duplicateColourErrors)) {
            throw ValidationException::withMessages([
                'duplicate_colour_codes' => $duplicateColourErrors,
            ]);
        }

        return $validated;
    }

    /**
     * Mark a container as arrived and trigger the existing restock process.
     */
    public function markArrived(Container $container)
    {
        $this->containerService->markArrived($container);

        return redirect()
            ->route('admin.containers.index')
            ->with(
                'success',
                'Container marked as arrived successfully.'
            );
    }

    private function saveAttachments(Request $request, Container $container): void
    {
        // Delete selected existing attachments.
        foreach ($request->input('delete_attachments', []) as $attachmentId) {
            $attachment = $container->attachments()
                ->whereKey($attachmentId)
                ->first();

            if ($attachment) {
                Storage::disk('public')->delete($attachment->file_path);
                $attachment->delete();
            }
        }

        // Save newly uploaded attachments.
        foreach ($request->file('attachments', []) as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }

            $path = $file->store('containers/attachments', 'public');

            $container->attachments()->create([
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'file_type' => strtolower($file->getClientOriginalExtension()) === 'pdf'
                    ? 'pdf'
                    : 'image',
            ]);
        }
    }

    public function exportPdf(Request $request)
    {
        $containers = $this->containerService->getContainersForPdf($request);

        $pdf = Pdf::loadView('containers.pdf', [
            'containers' => $containers,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('incoming-containers.pdf');
    }

    /**
     * Parse an uploaded Excel or CSV file containing catalog and colour code details.
     */
    public function parseExcel(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:15360'],
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        $rows = [];

        if (in_array($extension, ['csv', 'txt'])) {
            if (($handle = fopen($path, 'r')) !== false) {
                // Auto-detect delimiter from first line
                $firstLine = fgets($handle);
                rewind($handle);
                $delimiter = ',';
                if ($firstLine !== false) {
                    $commaCount = substr_count($firstLine, ',');
                    $semicolonCount = substr_count($firstLine, ';');
                    $tabCount = substr_count($firstLine, "\t");
                    if ($semicolonCount > $commaCount && $semicolonCount > $tabCount) {
                        $delimiter = ';';
                    } elseif ($tabCount > $commaCount && $tabCount > $semicolonCount) {
                        $delimiter = "\t";
                    }
                }

                while (($data = fgetcsv($handle, 2000, $delimiter)) !== false) {
                    $rows[] = $data;
                }
                fclose($handle);
            }
        } elseif (in_array($extension, ['xlsx', 'xls'])) {
            $zip = new \ZipArchive;
            if ($zip->open($path) === true) {
                $sharedStrings = [];
                $sharedStringsXml = $zip->getFromName('xl/sharedStrings.xml');
                if ($sharedStringsXml !== false) {
                    $xml = @simplexml_load_string($sharedStringsXml);
                    if ($xml !== false && isset($xml->si)) {
                        foreach ($xml->si as $si) {
                            if (isset($si->t)) {
                                $sharedStrings[] = (string) $si->t;
                            } elseif (isset($si->r)) {
                                $text = '';
                                foreach ($si->r as $r) {
                                    $text .= (string) $r->t;
                                }
                                $sharedStrings[] = $text;
                            } else {
                                $sharedStrings[] = '';
                            }
                        }
                    }
                }

                $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
                if ($sheetXml !== false) {
                    $xml = @simplexml_load_string($sheetXml);
                    if ($xml !== false && isset($xml->sheetData)) {
                        foreach ($xml->sheetData->row as $row) {
                            $rowData = [];
                            foreach ($row->c as $cell) {
                                $ref = (string) $cell['r'];
                                preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
                                $colLetters = $m[1] ?? 'A';
                                $colIndex = 0;
                                for ($k = 0; $k < strlen($colLetters); $k++) {
                                    $colIndex = $colIndex * 26 + (ord($colLetters[$k]) - ord('A') + 1);
                                }
                                $colIndex -= 1;

                                $type = (string) $cell['t'];
                                $val = (string) $cell->v;

                                if ($type === 's') {
                                    $cellValue = $sharedStrings[(int) $val] ?? '';
                                } elseif ($type === 'inlineStr' && isset($cell->is->t)) {
                                    $cellValue = (string) $cell->is->t;
                                } else {
                                    $cellValue = $val;
                                }

                                $rowData[$colIndex] = trim((string) $cellValue);
                            }

                            if (! empty($rowData)) {
                                $maxCol = max(array_keys($rowData));
                                $filledRow = [];
                                for ($col = 0; $col <= $maxCol; $col++) {
                                    $filledRow[] = $rowData[$col] ?? '';
                                }
                                $rows[] = $filledRow;
                            }
                        }
                    }
                }
                $zip->close();
            }
        }

        if (empty($rows)) {
            return response()->json([
                'success' => false,
                'message' => 'No readable data rows found in the uploaded spreadsheet.',
            ], 422);
        }

        // Active catalogs for matching
        $catalogs = Catalog::where('status', 'active')->get(['id', 'name']);
        $catalogLookup = [];
        foreach ($catalogs as $cat) {
            $catalogLookup['id_'.$cat->id] = $cat;
            $catalogLookup['name_'.strtolower(trim($cat->name))] = $cat;
            $clean = preg_replace('/[^a-z0-9]/', '', strtolower($cat->name));
            if ($clean !== '') {
                $catalogLookup['norm_'.$clean] = $cat;
            }
        }

        // Detect column positions
        $headerIndex = -1;
        $catCol = -1;
        $colorCol = -1;
        $meterCol = -1;
        $rollsCol = -1;

        foreach ($rows as $rIdx => $r) {
            foreach ($r as $cIdx => $cell) {
                $txt = strtolower(trim((string) $cell));
                if ($catCol === -1 && preg_match('/^(catalog|catalogue|item|design)/i', $txt)) {
                    $catCol = $cIdx;
                }
                if ($colorCol === -1 && preg_match('/^(colou?r.*code|colou?r|shade|code)/i', $txt)) {
                    $colorCol = $cIdx;
                }
                if ($meterCol === -1 && preg_match('/^(meter|meters|mtr|length)/i', $txt)) {
                    $meterCol = $cIdx;
                }
                if ($rollsCol === -1 && preg_match('/^(roll|rolls|qty|quantity|pcs|pieces|count)/i', $txt)) {
                    $rollsCol = $cIdx;
                }
            }
            if ($catCol !== -1 && $colorCol !== -1) {
                $headerIndex = $rIdx;
                break;
            }
        }

        if ($catCol === -1) {
            $catCol = 0;
        }
        if ($colorCol === -1) {
            $colorCol = 1;
        }
        if ($meterCol === -1) {
            $meterCol = 2;
        }
        if ($rollsCol === -1) {
            $rollsCol = 3;
        }

        $startIndex = ($headerIndex !== -1) ? $headerIndex + 1 : 0;
        $grouped = [];
        $totalColours = 0;
        $totalRolls = 0;

        for ($i = $startIndex; $i < count($rows); $i++) {
            $row = $rows[$i];
            $rawCat = trim((string) ($row[$catCol] ?? ''));
            $rawColor = trim((string) ($row[$colorCol] ?? ''));
            $rawMeter = trim((string) ($row[$meterCol] ?? '0'));
            $rawRolls = trim((string) ($row[$rollsCol] ?? '1'));

            if ($rawCat === '' && $rawColor === '') {
                continue;
            }
            if ($rawColor === '') {
                continue;
            }

            $meter = is_numeric($rawMeter) ? (float) $rawMeter : 0;
            $rolls = is_numeric($rawRolls) ? (int) $rawRolls : 1;
            if ($rolls < 1) {
                $rolls = 1;
            }

            // Match catalog
            $matched = null;
            $cleanCat = preg_replace('/[^a-z0-9]/', '', strtolower($rawCat));

            if (isset($catalogLookup['name_'.strtolower($rawCat)])) {
                $matched = $catalogLookup['name_'.strtolower($rawCat)];
            } elseif ($cleanCat !== '' && isset($catalogLookup['norm_'.$cleanCat])) {
                $matched = $catalogLookup['norm_'.$cleanCat];
            } elseif (is_numeric($rawCat) && isset($catalogLookup['id_'.(int) $rawCat])) {
                $matched = $catalogLookup['id_'.(int) $rawCat];
            } else {
                foreach ($catalogs as $cat) {
                    $cNorm = preg_replace('/[^a-z0-9]/', '', strtolower($cat->name));
                    if ($cleanCat !== '' && (str_contains($cNorm, $cleanCat) || str_contains($cleanCat, $cNorm))) {
                        $matched = $cat;
                        break;
                    }
                }
            }

            $groupKey = $matched ? ('id_'.$matched->id) : ('raw_'.$cleanCat);

            if (! isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'catalog_id' => $matched ? $matched->id : '',
                    'catalog_name' => $matched ? $matched->name : $rawCat,
                    'raw_name' => $rawCat,
                    'matched' => (bool) $matched,
                    'colours' => [],
                ];
            }

            $grouped[$groupKey]['colours'][] = [
                'colour_code' => $rawColor,
                'meter' => $meter,
                'rolls' => $rolls,
            ];

            $totalColours++;
            $totalRolls += $rolls;
        }

        if (empty($grouped)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid colour code rows found in file. Please verify column layout.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'items' => array_values($grouped),
            'summary' => [
                'catalogs_count' => count($grouped),
                'colours_count' => $totalColours,
                'rolls_count' => $totalRolls,
            ],
        ]);
    }
}
