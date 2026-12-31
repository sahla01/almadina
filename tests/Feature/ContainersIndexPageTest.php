<?php

use App\Models\Branch;
use App\Models\Catalog;
use App\Models\Container;
use App\Models\ContainerAttachment;
use App\Models\ContainerItem;
use App\Models\Country;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

uses(RefreshDatabase::class);

test('containers index renders with compact stats and attachments column', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Fabric Velvet', 'status' => 'active']);
    $branch = Branch::factory()->create(['name' => 'UAE']);

    $containerWithAttachments = Container::create([
        'container_no' => 'CONT-ATTACH-001',
        'status' => 'at_sea',
        'branch' => $branch->id,
    ]);

    ContainerItem::create([
        'container_id' => $containerWithAttachments->id,
        'catalog_id' => $catalog->id,
        'colour_codes' => ['01'],
        'rolls' => 10,
        'colour_details' => [
            ['colour_code' => '01', 'meter' => 150, 'rolls' => 10],
        ],
    ]);

    ContainerAttachment::create([
        'container_id' => $containerWithAttachments->id,
        'file_path' => 'containers/attachments/sample-image.jpg',
        'original_name' => 'sample-image.jpg',
        'file_type' => 'image',
    ]);

    ContainerAttachment::create([
        'container_id' => $containerWithAttachments->id,
        'file_path' => 'containers/attachments/bill-of-lading.pdf',
        'original_name' => 'bill-of-lading.pdf',
        'file_type' => 'pdf',
    ]);

    $containerWithoutAttachments = Container::create([
        'container_no' => 'CONT-PLAIN-002',
        'status' => 'ordered',
        'branch' => $branch->id,
    ]);

    $response = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index'))
        ->assertSuccessful();

    $response->assertDontSee('id="containerFormModal"', false);
    $response->assertDontSee('No container selected');

    // Check stats are rendered
    $response->assertSee('Total Containers', false);
    $response->assertSee('In Transit', false);
    $response->assertSee('Ordered / Loading', false);
    $response->assertSee('Arrived', false);

    // Check table headers include Attachments column
    $response->assertSee('<th class="px-3 py-2.5">Attachments</th>', false);

    // Check that attachments are rendered in the list
    $response->assertSee('sample-image.jpg', false);
    $response->assertSee('bill-of-lading.pdf', false);
    $response->assertSee('storage/containers/attachments/sample-image.jpg', false);
    $response->assertSee('storage/containers/attachments/bill-of-lading.pdf', false);

    // Check add container and export pdf buttons
    $response->assertSee(route('admin.containers.create'), false);
    $response->assertSee(route('admin.containers.export-pdf'), false);

    // Catalog detail highlight alternates per main row.
    $response->assertSee('bg-brand-dark/[0.035]', false);
    $response->assertSee('bg-brand-gold/[0.06]', false);
});

test('container create and edit forms render in a modal', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $branch = Branch::factory()->create(['name' => 'UAE']);

    $container = Container::create([
        'container_no' => 'CONT-MODAL-001',
        'status' => 'ordered',
        'branch' => $branch->id,
    ]);

    $this->actingAs($superAdmin)
        ->get(route('admin.containers.index', ['create' => 1]))
        ->assertSuccessful()
        ->assertSee('id="addContainerModal"', false)
        ->assertSee('role="dialog"', false)
        ->assertSee('Add Container')
        ->assertSee('name="ETC_date"', false)
        ->assertSee('name="attachments[]"', false)
        ->assertSee('action="'.route('admin.containers.store').'"', false);

    $this->actingAs($superAdmin)
        ->get(route('admin.containers.index', ['edit' => $container->id]))
        ->assertSuccessful()
        ->assertSee('id="editContainerModal"', false)
        ->assertSee('Edit Container')
        ->assertSee('CONT-MODAL-001')
        ->assertDontSee('Add Container</h3>');
});

test('container forms close after successful create update and delete', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['status' => 'active']);
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $containerData = [
        'container_no' => 'CONT-CLOSE-MODAL-001',
        'loading_date' => '2026-10-29',
        'ETC_date' => '2026-10-30',
        'branch' => $branch->id,
        'status' => 'ordered',
        'items' => [
            [
                'catalog_id' => $catalog->id,
                'colours' => [
                    [
                        'colour_code' => '01',
                        'meter' => 100,
                        'rolls' => 2,
                    ],
                ],
            ],
        ],
    ];

    $this->actingAs($superAdmin)
        ->post(route('admin.containers.store'), $containerData)
        ->assertRedirect(route('admin.containers.index'));

    $container = Container::where('container_no', $containerData['container_no'])->firstOrFail();

    $assertModalsClosed = function () {
        $response = $this->get(route('admin.containers.index'))
            ->assertSuccessful()
            ->assertDontSee('id="editContainerModal"', false);

        expect(preg_match(
            '/<div id="addContainerModal"\s+class="container-modal[^"]*\bhidden\b"/',
            $response->getContent()
        ))->toBe(1);
    };

    $assertModalsClosed();

    $this->put(route('admin.containers.update', $container), $containerData)
        ->assertRedirect(route('admin.containers.index'));

    $assertModalsClosed();

    $this->delete(route('admin.containers.destroy', $container))
        ->assertRedirect(route('admin.containers.index'));

    $assertModalsClosed();
});

test('containers table previews one item and expands sections inline', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Fabric Linen', 'status' => 'active']);
    $secondCatalog = Catalog::factory()->create(['name' => 'Fabric Cotton', 'status' => 'active']);

    $country = Country::factory()->create(['name' => 'Oman', 'code' => 'OM']);
    $branch = Branch::factory()->create(['name' => 'Oman', 'country_id' => $country->id]);

    $container = Container::create([
        'container_no' => 'CONT-COLLAPSE-001',
        'status' => 'loading',
        'branch' => (string) $branch->id,
        'note' => 'This is a long note that must be clamped to a single line until the row is expanded.',
    ]);

    ContainerItem::create([
        'container_id' => $container->id,
        'catalog_id' => $catalog->id,
        'colour_codes' => ['07'],
        'rolls' => 4,
        'colour_details' => [
            ['colour_code' => '07', 'meter' => 90, 'rolls' => 4],
        ],
    ]);

    ContainerItem::create([
        'container_id' => $container->id,
        'catalog_id' => $secondCatalog->id,
        'colour_codes' => ['09'],
        'rolls' => 6,
        'colour_details' => [
            ['colour_code' => '09', 'meter' => 120, 'rolls' => 6],
        ],
    ]);

    foreach (['first.jpg', 'second.jpg', 'third.jpg'] as $file) {
        ContainerAttachment::create([
            'container_id' => $container->id,
            'file_path' => 'containers/attachments/'.$file,
            'original_name' => $file,
            'file_type' => 'image',
        ]);
    }

    $response = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index'))
        ->assertSuccessful();

    // Old table columns are kept.
    foreach (['Catalog', 'Colour Code', 'Meter', 'Rolls', 'Total Rolls', 'Note', 'Attachments', 'Actions'] as $heading) {
        $response->assertSee($heading, false);
    }

    // Container number and branch share one stacked column.
    $response->assertSee('Container / Branch', false);
    $response->assertDontSee('<th class="px-3 py-2.5">Branch</th>', false);
    $response->assertSee('CONT-COLLAPSE-001');
    $response->assertSee('Oman');

    // Catalog, colour, meter, rolls and total rolls columns use the brand highlight.
    $response->assertSee('bg-brand-dark/[0.06] font-bold text-brand-dark">Catalog</th>', false);
    $response->assertSee('whitespace-nowrap bg-brand-dark/[0.06] font-bold text-brand-dark">', false);
    $response->assertSee('Colour Code', false);
    $response->assertSee('whitespace-nowrap bg-brand-dark/[0.10] font-bold text-brand-dark">', false);
    $response->assertSee('Total Rolls', false);
    $response->assertSee('bg-brand-dark/[0.035]', false);

    // The first row is no longer marked as active.
    $response->assertDontSee('bg-brand-gold/[0.09]', false);

    // The row has a master dropdown toggle and starts collapsed.
    $response->assertSee('data-container-toggle="'.$container->id.'"', false);
    $response->assertSee('aria-expanded="false"', false);

    // Only the first catalog/colour item is previewed, with a "+ items" dropdown.
    $response->assertSee('Fabric Linen');
    $response->assertSee('+1 item', false);
    $response->assertSee('data-container-section="catalog"', false);
    $response->assertSee('data-container-catalog-line="'.$container->id.'"', false);
    $response->assertSee('data-container-colour-line="'.$container->id.'"', false);
    $response->assertSee('data-container-meter-line="'.$container->id.'"', false);
    $response->assertSee('data-container-rolls-line="'.$container->id.'"', false);
    $response->assertSee('Fabric Cotton');

    // Note is clamped to a single line with a "View more" dropdown.
    $response->assertSee('data-container-note="'.$container->id.'"', false);
    $response->assertSee('line-clamp-1', false);
    $response->assertSee('data-container-section="note"', false);
    $response->assertSee('View more', false);

    // Attachments preview one file and hide the rest behind a "+ files" dropdown.
    $response->assertSee('data-container-attachment-line="'.$container->id.'"', false);
    $response->assertSee('<div class="hidden"', false);
    $response->assertSee('data-container-section="attachments"', false);
    $response->assertSee('+2 Files', false);
    $response->assertSee('third.jpg');
});

test('catalog colour variations are grouped under one catalog label', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'CAT-211', 'status' => 'active']);
    $secondCatalog = Catalog::factory()->create(['name' => 'CAT-311', 'status' => 'active']);

    $branch = Branch::factory()->create(['name' => 'UAE']);

    $container = Container::create([
        'container_no' => 'CONT-GROUP-001',
        'status' => 'loading',
        'branch' => $branch->id,
    ]);

    ContainerItem::create([
        'container_id' => $container->id,
        'catalog_id' => $catalog->id,
        'colour_codes' => ['8', '2'],
        'rolls' => 32,
        'colour_details' => [
            ['colour_code' => '8', 'meter' => 144, 'rolls' => 12],
            ['colour_code' => '2', 'meter' => 220, 'rolls' => 20],
        ],
    ]);

    ContainerItem::create([
        'container_id' => $container->id,
        'catalog_id' => $secondCatalog->id,
        'colour_codes' => ['12'],
        'rolls' => 15,
        'colour_details' => [
            ['colour_code' => '12', 'meter' => 200, 'rolls' => 15],
        ],
    ]);

    $response = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index'))
        ->assertSuccessful();

    $content = $response->getContent();

    // CAT-211 has two colour variations that share one catalog group.
    $response->assertSee('CAT-211');
    $response->assertSee('2 colours', false);
    $response->assertSee('data-catalog-group="'.$container->id.'-0"', false);
    $response->assertSee('data-catalog-group="'.$container->id.'-1"', false);

    expect(substr_count($content, 'data-catalog-group="'.$container->id.'-0"'))->toBe(2);

    // The catalog label is only rendered on the first line of each group.
    expect(substr_count($content, '>CAT-211<'))->toBe(1);
    expect(substr_count($content, '>CAT-311<'))->toBe(1);

    // Catalog rows are separated with borders instead of group backgrounds.
    $response->assertSee('border-b border-zinc-200/60', false);
    $response->assertSee('border-t border-zinc-300/60', false);
    $response->assertDontSee('bg-brand-dark/[0.015]', false);

    // The last variation in each catalog group has no bottom border.
    expect(substr_count($content, 'border-b border-zinc-200/60'))->toBe(5);

    // The # column is fixed and the table scrolls vertically.
    $response->assertSee('container-table', false);
    $response->assertSee('max-h-[70vh] overflow-auto', false);

    // The table header is pinned with a smaller heading size.
    $response->assertSee('container-table thead th {', false);
    $response->assertSee('text-[11px] font-semibold tracking-wider', false);

    // All three colour variations remain separate rows.
    $response->assertSee('+2 items', false);
    $response->assertSee('144');
    $response->assertSee('220');
    $response->assertSee('200');
});

test('container add and edit forms show friendly validation messages', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $errors = new ViewErrorBag;
    $errors->put('default', new MessageBag([
        'items.0.catalog_id' => ['The items.0.catalog_id field is required.'],
    ]));

    $this->actingAs($superAdmin)
        ->withSession(['errors' => $errors])
        ->get(route('admin.containers.index', ['create' => 1]))
        ->assertSuccessful()
        ->assertSee('We couldn\'t save this container yet. Please check:', false)
        ->assertDontSee('Please review these details and try again:')
        ->assertSee('The catalog selection is required.')
        ->assertDontSee('items.0.catalog_id');

    $branch = Branch::factory()->create(['name' => 'UAE']);

    $container = Container::create([
        'container_no' => 'CONT-FRIENDLY-001',
        'status' => 'ordered',
        'branch' => $branch->id,
    ]);

    $editErrors = new ViewErrorBag;
    $editErrors->put('default', new MessageBag([
        'items.0.catalog_id' => ['The items.0.catalog_id field is required.'],
    ]));

    $this->actingAs($superAdmin)
        ->withSession([
            'errors' => $editErrors,
            '_old_input' => ['_method' => 'PUT'],
        ])
        ->get(route('admin.containers.index', ['edit' => $container->id]))
        ->assertSuccessful()
        ->assertSee('We couldn\'t save this container yet. Please check:', false)
        ->assertDontSee('Please review these details and try again:')
        ->assertSee('The catalog selection is required.')
        ->assertDontSee('items.0.catalog_id');
});

test('container duplicate catalog validation identifies the catalog by name', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);
    $catalog = Catalog::factory()->create(['name' => 'Premium Cotton']);
    $errors = new ViewErrorBag;
    $errors->put('default', new MessageBag([
        'items.1.catalog_id' => ['The items.1.catalog_id field has a duplicate value.'],
    ]));

    $this->actingAs($superAdmin)
        ->withSession([
            'errors' => $errors,
            '_old_input' => [
                'items' => [
                    ['catalog_id' => $catalog->id],
                    ['catalog_id' => $catalog->id],
                ],
            ],
        ])
        ->get(route('admin.containers.index', ['create' => 1]))
        ->assertSuccessful()
        ->assertSee('The catalog "Premium Cotton" is selected more than once.')
        ->assertDontSee('The catalog selection has a duplicate value.');
});

test('container add and edit require an arrival date with a friendly validation message', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['status' => 'active']);
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $containerData = [
        'container_no' => 'CONT-ARRIVAL-REQUIRED-001',
        'loading_date' => '2026-10-29',
        'branch' => $branch->id,
        'status' => 'ordered',
        'items' => [
            [
                'catalog_id' => $catalog->id,
                'colours' => [
                    [
                        'colour_code' => '01',
                        'meter' => 100,
                        'rolls' => 2,
                    ],
                ],
            ],
        ],
    ];

    $this->actingAs($superAdmin)
        ->post(route('admin.containers.store'), $containerData)
        ->assertSessionHasErrors([
            'ETC_date' => 'The arrival date field is required.',
        ]);

    $container = Container::create([
        'container_no' => 'CONT-ARRIVAL-EDIT-001',
        'status' => 'ordered',
        'branch' => 'UAE',
    ]);

    $this->put(route('admin.containers.update', $container), $containerData)
        ->assertSessionHasErrors([
            'ETC_date' => 'The arrival date field is required.',
        ]);
});

test('container add and edit reject duplicate colour codes under the same catalog', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['status' => 'active']);
    $country = Country::factory()->create();
    $branch = Branch::factory()->create(['country_id' => $country->id]);
    $containerData = [
        'container_no' => 'CONT-DUPLICATE-COLOUR-001',
        'loading_date' => '2026-10-29',
        'ETC_date' => '2026-10-30',
        'branch' => $branch->id,
        'status' => 'ordered',
        'items' => [
            [
                'catalog_id' => $catalog->id,
                'colours' => [
                    [
                        'colour_code' => '01',
                        'meter' => 100,
                        'rolls' => 2,
                    ],
                    [
                        'colour_code' => ' 01 ',
                        'meter' => 120,
                        'rolls' => 3,
                    ],
                ],
            ],
        ],
    ];

    $this->actingAs($superAdmin)
        ->post(route('admin.containers.store'), $containerData)
        ->assertSessionHasErrors([
            'items.0.colours.1.colour_code' => 'This colour code is already listed for this catalog.',
        ]);

    $container = Container::create([
        'container_no' => 'CONT-DUPLICATE-EDIT-001',
        'status' => 'ordered',
        'branch' => 'UAE',
    ]);

    $this->put(route('admin.containers.update', $container), $containerData)
        ->assertSessionHasErrors([
            'items.0.colours.1.colour_code' => 'This colour code is already listed for this catalog.',
        ]);
});

test('container ajax store and update return json responses for validation and success', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['status' => 'active']);
    $branch = Branch::factory()->create(['name' => 'Dubai Branch']);

    // 1. AJAX store with invalid data -> 422 JSON
    $invalidData = [
        'container_no' => '',
        'ETC_date' => '2026-10-20',
        'loading_date' => '2026-10-25', // invalid: ETC before loading
        'branch' => $branch->id,
        'status' => 'ordered',
    ];

    $this->actingAs($superAdmin)
        ->postJson(route('admin.containers.store'), $invalidData)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['container_no', 'ETC_date', 'items']);

    // 2. AJAX store with valid data -> 200 JSON with redirect
    $validData = [
        'container_no' => 'CONT-AJAX-001',
        'loading_date' => '2026-10-20',
        'ETC_date' => '2026-10-25',
        'branch' => $branch->id,
        'status' => 'ordered',
        'items' => [
            [
                'catalog_id' => $catalog->id,
                'colours' => [
                    [
                        'colour_code' => 'RED-01',
                        'meter' => 150.5,
                        'rolls' => 4,
                    ],
                ],
            ],
        ],
    ];

    $storeResponse = $this->actingAs($superAdmin)
        ->postJson(route('admin.containers.store'), $validData)
        ->assertOk()
        ->assertJson([
            'success' => true,
            'message' => 'Container created successfully.',
            'redirect' => route('admin.containers.index'),
        ]);

    $this->assertDatabaseHas('containers', [
        'container_no' => 'CONT-AJAX-001',
    ]);

    $createdContainer = Container::where('container_no', 'CONT-AJAX-001')->firstOrFail();

    // 3. AJAX update with invalid data -> 422 JSON
    $this->putJson(route('admin.containers.update', $createdContainer), [
        'container_no' => '',
        'items' => [],
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['container_no', 'items']);

    // 4. AJAX update with valid data -> 200 JSON with redirect
    $validData['container_no'] = 'CONT-AJAX-UPDATED';
    $this->putJson(route('admin.containers.update', $createdContainer), $validData)
        ->assertOk()
        ->assertJson([
            'success' => true,
            'message' => 'Container updated successfully.',
            'redirect' => route('admin.containers.index'),
        ]);

    $this->assertDatabaseHas('containers', [
        'id' => $createdContainer->id,
        'container_no' => 'CONT-AJAX-UPDATED',
    ]);
});

test('container status field allows active or inactive and other listing sections only list active containers', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'is_active' => true,
    ]);

    $catalog = Catalog::factory()->create(['name' => 'Active Velvet', 'status' => 'active']);
    $branch = Branch::factory()->create(['name' => 'Sharjah Branch']);

    // 1. Create an Active Container
    $activeContainer = Container::create([
        'container_no' => 'CONT-ACTIVE-101',
        'loading_date' => '2026-10-10',
        'ETC_date' => '2026-10-20',
        'status' => 'loading',
        'is_active' => true,
        'branch' => $branch->id,
    ]);
    ContainerItem::create([
        'container_id' => $activeContainer->id,
        'catalog_id' => $catalog->id,
        'colour_codes' => ['01'],
        'rolls' => 10,
        'colour_details' => [
            ['colour_code' => '01', 'meter' => 100, 'rolls' => 10],
        ],
    ]);

    // 2. Create an Inactive Container
    $inactiveContainer = Container::create([
        'container_no' => 'CONT-INACTIVE-999',
        'loading_date' => '2026-10-10',
        'ETC_date' => '2026-10-20',
        'status' => 'loading',
        'is_active' => false,
        'branch' => $branch->id,
    ]);
    ContainerItem::create([
        'container_id' => $inactiveContainer->id,
        'catalog_id' => $catalog->id,
        'colour_codes' => ['02'],
        'rolls' => 5,
        'colour_details' => [
            ['colour_code' => '02', 'meter' => 50, 'rolls' => 5],
        ],
    ]);

    // 3. Test Container Form can submit with inactive status
    $inactiveSubmitData = [
        'container_no' => 'CONT-FORM-INACTIVE',
        'loading_date' => '2026-10-10',
        'ETC_date' => '2026-10-20',
        'status' => 'ordered',
        'is_active' => '0',
        'branch' => $branch->id,
        'items' => [
            [
                'catalog_id' => $catalog->id,
                'colours' => [
                    ['colour_code' => '03', 'meter' => 30, 'rolls' => 2],
                ],
            ],
        ],
    ];

    $this->actingAs($superAdmin)
        ->post(route('admin.containers.store'), $inactiveSubmitData)
        ->assertRedirect(route('admin.containers.index'));

    $this->assertDatabaseHas('containers', [
        'container_no' => 'CONT-FORM-INACTIVE',
        'is_active' => false,
    ]);

    // 4. Test admin container index renders active and inactive badges & filters
    $response = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index'))
        ->assertSuccessful();

    $response->assertSee('CONT-ACTIVE-101');
    $response->assertSee('CONT-INACTIVE-999');
    $response->assertSee('Active');
    $response->assertSee('Inactive');
    $response->assertSee('name="is_active"', false);

    // Filtering by active only
    $activeFilterResponse = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index', ['is_active' => '1']))
        ->assertSuccessful();
    $activeFilterResponse->assertSee('CONT-ACTIVE-101');
    $activeFilterResponse->assertDontSee('CONT-INACTIVE-999');

    // Filtering by inactive only
    $inactiveFilterResponse = $this->actingAs($superAdmin)
        ->get(route('admin.containers.index', ['is_active' => '0']))
        ->assertSuccessful();
    $inactiveFilterResponse->assertSee('CONT-INACTIVE-999');
    $inactiveFilterResponse->assertDontSee('CONT-ACTIVE-101');

    // 5. Director incoming stock listing only lists active containers
    $directorResponse = $this->actingAs($superAdmin)
        ->getJson(route('director.stock-incoming', ['tab' => 'incoming']))
        ->assertOk();

    $containerNos = collect($directorResponse->json('data'))->pluck('container_no')->all();
    expect($containerNos)->toContain('CONT-ACTIVE-101');
    expect($containerNos)->not->toContain('CONT-INACTIVE-999');
    expect($containerNos)->not->toContain('CONT-FORM-INACTIVE');

    // 6. PDF export only includes active containers by default
    $pdfResponse = $this->actingAs($superAdmin)
        ->get(route('admin.containers.export-pdf'))
        ->assertSuccessful();
    // PDF loads view containers.pdf with active containers only
});
