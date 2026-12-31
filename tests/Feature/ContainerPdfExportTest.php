<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\Container;
use App\Models\ContainerItem;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('container pdf groups container details across colour rows and paginates safely', function () {
    $branch = Branch::factory()->create([
        'name' => 'North Branch',
    ]);
    $catalog = Catalog::factory()->create([
        'name' => 'Pagination Catalog',
    ]);
    $container = Container::create([
        'container_no' => 'CONT-PDF-001',
        'status' => 'at_port',
        'loading_date' => '2026-11-01',
        'ETC_date' => '2026-11-06',
        'branch' => $branch->id,
    ]);
    $colourCodes = range(101, 160);
    ContainerItem::create([
        'container_id' => $container->id,
        'catalog_id' => $catalog->id,
        'colour_codes' => array_map('strval', $colourCodes),
        'rolls' => count($colourCodes),
        'colour_details' => array_map(
            fn (int $code): array => ['colour_code' => (string) $code, 'meter' => 20, 'rolls' => 1],
            $colourCodes,
        ),
    ]);

    $html = view('containers.pdf', [
        'containers' => Container::with('branchDetails', 'items.catalog')->get(),
    ])->render();
    $pdf = Pdf::loadView('containers.pdf', [
        'containers' => Container::with('branchDetails', 'items.catalog')->get(),
    ])->setPaper('a4', 'landscape')->output();

    preg_match_all('/\/Type\s*\/Page\b/', $pdf, $pages);

    expect(substr_count($html, 'Pagination Catalog'))->toBe(count($colourCodes))
        ->and($html)->toContain('North Branch')
        ->toContain('rowspan="'.count($colourCodes).'">01-11-2026</td>')
        ->toContain('rowspan="'.count($colourCodes).'">06-11-2026</td>')
        ->toContain('101')
        ->toContain('160')
        ->toContain('display: table-header-group')
        ->not->toContain('01-11-2026 00:00:00')
        ->not->toContain('06-11-2026 00:00:00')
        ->and($pdf)->toStartWith('%PDF-')
        ->and(count($pages[0]))->toBeGreaterThan(1);
});
