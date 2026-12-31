@extends('layouts.admin')

@section('title', $catalog->name)
@section('subtitle', 'Catalog stock overview & salesman holdings')

@push('head')
    @vite('resources/js/catalogs-show.js')
@endpush

@section('content')
    @php
        $isActive = $catalog->status === 'active';
        $statusLabel = ucfirst($catalog->status);
        $initials = strtoupper(substr($catalog->name, 0, 2));
        $totalStock = (int) ($stats['total_stock'] ?? 0);
        $currentStock = (int) ($stats['current_stock'] ?? 0);
        $allocated = (int) ($stats['allocated'] ?? 0);
        $unallocated = (int) ($stats['unallocated'] ?? 0);
        $dispatched = (int) ($stats['dispatched'] ?? 0);
        $salesmenRemainingTotal = (int) ($stats['salesmen_remaining_total'] ?? 0);
        $allocationPct = (float) ($stats['allocation_pct'] ?? 0);
        $unallocatedPct = $totalStock > 0 ? round(($unallocated / $totalStock) * 100, 1) : 0;
        $returned = (int) ($stats['returned'] ?? 0);
        $customerReturned = (int) ($stats['customer_returned'] ?? 0);
        $salesmanReturned = (int) ($stats['salesman_returned'] ?? 0);
        $damaged = (int) ($stats['damaged'] ?? 0);
        $damagedOnly = (int) ($stats['damaged_only'] ?? 0);
        $lostOnly = (int) ($stats['lost_only'] ?? 0);

        if ($customerReturned > 0 && $salesmanReturned > 0) {
            $returnedMeta =
                number_format($customerReturned) . ' cust · ' . number_format($salesmanReturned) . ' godown';
        } elseif ($customerReturned > 0) {
            $returnedMeta =
                number_format($customerReturned) . ' customer ' . ($customerReturned === 1 ? 'return' : 'returns');
        } elseif ($salesmanReturned > 0) {
            $returnedMeta =
                number_format($salesmanReturned) . ' godown ' . ($salesmanReturned === 1 ? 'return' : 'returns');
        } else {
            $returnedMeta = 'Customer & godown';
        }

        if ($damagedOnly > 0 && $lostOnly > 0) {
            $damagedMeta = number_format($damagedOnly) . ' damaged · ' . number_format($lostOnly) . ' lost';
        } elseif ($damagedOnly > 0) {
            $damagedMeta = number_format($damagedOnly) . ' damaged';
        } elseif ($lostOnly > 0) {
            $damagedMeta = number_format($lostOnly) . ' lost';
        } else {
            $damagedMeta = 'Customer & salesman';
        }
    @endphp

    <div id="catalog-show-app" class="mx-auto max-w-[1600px] space-y-4" data-salesmen='@json($salesmen)'
        data-batches='@json($batches)' data-allocations='@json($allocations)'
        data-customer-catalog-summary='@json($customerCatalogSummary)'
        data-customers-without-catalog='@json($customersWithoutCatalog)'
        data-dispatch-history='@json($dispatchHistory)'
        data-damage-return-history='@json($damageReturnHistory)'
        data-selected-branch-id="{{ $selectedBranchId ?? '' }}"
        data-catalog-code="{{ $catalog->code ?? '' }}"
        data-catalog-id="{{ $catalog->id }}"
        v-cloak>
        {{-- Hero --}}
        <div
            class="animate-fade-up relative overflow-hidden rounded-2xl bg-brand-dark text-white shadow-lg shadow-zinc-900/10">
            <div class="pointer-events-none absolute inset-0"
                style="background:
                    radial-gradient(ellipse 60% 80% at 0% 100%, rgba(201,162,39,0.22) 0%, transparent 55%),
                    radial-gradient(ellipse 50% 60% at 100% 0%, rgba(201,162,39,0.12) 0%, transparent 50%),
                    linear-gradient(135deg, rgba(255,255,255,0.04) 0%, transparent 40%);">
            </div>

            <div
                class="relative z-10 flex flex-wrap items-center justify-between gap-2 border-b border-white/10 px-4 py-2.5 sm:px-5">
                <a href="{{ route('catalogs.index') }}"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-white/60 transition hover:text-brand-gold-light">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                    Catalogs
                </a>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-1.5">
                        <label for="catalogBranchFilter" class="text-xs font-semibold text-white/70">Branch:</label>
                        <select id="catalogBranchFilter"
                            v-model="selectedBranchId"
                            v-on:change="onBranchChange"
                            class="h-8 rounded-lg border border-white/20 bg-white/10 px-2.5 text-xs font-semibold text-white backdrop-blur-sm transition focus:border-brand-gold focus:bg-white focus:text-zinc-800 focus:outline-none">
                            <option value="" class="text-zinc-800">All branches</option>
                            @foreach ($branches ?? [] as $b)
                                <option value="{{ $b->id }}" {{ (string) ($selectedBranchId ?? '') === (string) $b->id ? 'selected' : '' }} class="text-zinc-800">
                                    {{ $b->name }} ({{ $b->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @if ($catalog->image_url)
                        <a href="{{ $catalog->image_url }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-white/15 bg-white/10 px-2.5 py-1.5 text-xs font-semibold text-white/90 backdrop-blur-sm transition hover:border-brand-gold/50 hover:bg-brand-gold/20 hover:text-brand-gold-light">
                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                            </svg>
                            {{ $catalog->is_pdf ? 'Open PDF' : 'View image' }}
                        </a>
                    @endif
                    @if ($unallocated > 0)
                        <a href="{{ route('catalog-allocations.index') }}?catalog_id={{ $catalog->id }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-brand-gold/40 bg-brand-gold/20 px-2.5 py-1.5 text-xs font-semibold text-brand-gold-light backdrop-blur-sm transition hover:bg-brand-gold/30">
                            <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            Allocate stock
                        </a>
                    @endif
                </div>
            </div>

            <div class="relative z-10 p-4 sm:p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:gap-6">
                    <div class="flex min-w-0 flex-1 items-start gap-3.5 sm:items-center sm:gap-4">
                        <div class="relative shrink-0">
                            @if ($catalog->image_url && !$catalog->is_pdf)
                                <img src="{{ $catalog->image_url }}" alt=""
                                    class="size-14 rounded-2xl object-cover ring-1 ring-white/15 shadow-lg shadow-black/20 sm:size-16">
                            @elseif ($catalog->image_url && $catalog->is_pdf)
                                <div
                                    class="flex size-14 items-center justify-center rounded-2xl border border-red-400/30 bg-red-500/20 text-red-200 shadow-lg shadow-black/20 sm:size-16">
                                    <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.6"
                                        stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                </div>
                            @else
                                <div
                                    class="flex size-14 items-center justify-center rounded-2xl border border-white/15 bg-gradient-to-br from-brand-gold/30 to-brand-gold/10 text-xl font-bold tracking-tight text-brand-gold-light shadow-lg shadow-black/20 sm:size-16 sm:text-2xl">
                                    {{ $initials }}
                                </div>
                            @endif
                            <span
                                class="absolute -right-0.5 -bottom-0.5 size-3.5 rounded-full ring-2 ring-brand-dark {{ $isActive ? 'bg-emerald-400' : ($catalog->status === 'discontinued' ? 'bg-red-400' : 'bg-zinc-400') }}"
                                title="{{ $statusLabel }}"></span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="mb-1.5 flex flex-wrap items-center gap-1.5">
                                <span
                                    class="rounded-md bg-brand-gold/20 px-2 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light ring-1 ring-brand-gold/25">
                                    {{ $catalog->code }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold
                                    {{ $isActive ? 'bg-emerald-500/20 text-emerald-300 ring-1 ring-emerald-400/30' : ($catalog->status === 'discontinued' ? 'bg-red-500/20 text-red-300 ring-1 ring-red-400/30' : 'bg-white/10 text-white/55 ring-1 ring-white/10') }}">
                                    <span
                                        class="size-1.5 rounded-full {{ $isActive ? 'bg-emerald-400' : ($catalog->status === 'discontinued' ? 'bg-red-400' : 'bg-white/40') }}"></span>
                                    {{ $statusLabel }}
                                </span>
                                @if ($catalog->category)
                                    <span
                                        class="rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium text-white/75 ring-1 ring-white/10">
                                        {{ $catalog->category->name }}
                                    </span>
                                @endif
                                @if ($catalog->version)
                                    <span
                                        class="rounded-full bg-white/10 px-2 py-0.5 text-xs font-medium text-white/75 ring-1 ring-white/10">
                                        v{{ $catalog->version }}
                                    </span>
                                @endif
                            </div>

                            <h1 class="truncate text-xl font-bold tracking-tight sm:text-2xl">{{ $catalog->name }}</h1>

                            <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-white/55">
                                <span class="inline-flex items-center gap-1">
                                    {{ number_format($stats['batches_count'] ?? 0) }}
                                    batch{{ ($stats['batches_count'] ?? 0) === 1 ? '' : 'es' }}
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <span class="text-white/30">·</span>
                                    {{ number_format($stats['salesmen_count'] ?? 0) }} salesman holdings
                                </span>
                                <span class="inline-flex items-center gap-1">
                                    <span class="text-white/30">·</span>
                                    Added {{ $catalog->created_at?->format('M j, Y') ?? '—' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- <div class="grid w-full grid-cols-2 gap-2 sm:grid-cols-4 lg:w-auto lg:min-w-[30rem] lg:shrink-0">
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Total stock</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight">{{ number_format($totalStock) }}</p>
                            <p class="text-xs text-white/40">{{ number_format($stats['batches_count'] ?? 0) }} batches</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Unallocated</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-brand-gold-light">{{ number_format($unallocated) }}</p>
                            <p class="text-xs text-white/40">{{ $unallocatedPct }}% free</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">With salesmen</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-sky-300">{{ number_format($salesmenRemainingTotal) }}</p>
                            <p class="text-xs text-white/40">remaining on field</p>
                        </div>
                        <div class="rounded-xl border border-white/10 bg-white/[0.07] px-3 py-2.5 backdrop-blur-sm">
                            <p class="text-xs font-semibold tracking-wider text-white/45 uppercase">Dispatched</p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums leading-tight text-emerald-300">{{ number_format($dispatched) }}</p>
                            <p class="text-xs text-white/40">to customers</p>
                        </div>
                    </div> --}}
                </div>

                @if ($catalog->description)
                    <p
                        class="relative z-10 mt-4 max-w-3xl border-t border-white/10 pt-3 text-sm leading-relaxed text-white/65">
                        {{ $catalog->description }}
                    </p>
                @endif
            </div>
        </div>

        {{-- Stock pipeline --}}
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            {{-- <x-ui.compact-stat icon="cube" label="Total stock" tone="brand" :value="number_format($totalStock)" :meta="$allocationPct.'% allocated'"/> --}}
            <x-ui.compact-stat icon="archive-box" label="Current Stock" tone="gold" :value="number_format($currentStock)"
                meta="Available to assign" :delay="40" />
            <x-ui.compact-stat icon="archive-box" label="Godown Stock" tone="brand" :value="number_format($stats['godown_stock'] ?? 0)"
                meta="After allocation" :delay="60" />
            <div class="cursor-pointer"
                onclick="document.getElementById('salesman-stock-holdings')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <x-ui.compact-stat icon="users" label="Salesman remaining" tone="sky" :value="number_format($salesmenRemainingTotal)"
                    :meta="number_format($stats['salesmen_with_remaining'] ?? 0) . ' with stock'" :delay="80" />
            </div>
            <div class="cursor-pointer"
                onclick="document.getElementById('dispatch-history')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <x-ui.compact-stat icon="truck" label="Dispatched" tone="emerald" :value="number_format($dispatched)"
                    meta="Customer deliveries" :delay="100" />
            </div>
            <div class="cursor-pointer"
                onclick="document.getElementById('damage-loss-return-history')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <x-ui.compact-stat icon="arrow-path" label="Returned" tone="violet" :value="number_format($returned)" :meta="$returnedMeta"
                    :delay="120" />
            </div>
            <div class="cursor-pointer"
                onclick="document.getElementById('damage-loss-return-history')?.scrollIntoView({ behavior: 'smooth', block: 'start' })">
                <x-ui.compact-stat icon="exclamation-circle" label="Damage / Loss" tone="rose" :value="number_format($damaged)"
                    :meta="$damagedMeta" :delay="140" />
            </div>
        </div>

        {{-- Allocation progress --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">

            {{-- Customer Catalog Summary --}}
            <div
                class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm shadow-zinc-900/[0.03] sm:p-5">

                <div class="mb-3 flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">
                            Customer Catalog Summary
                        </h2>

                        <p class="text-xs text-zinc-400">
                            Dispatch and opening stock quantity by customer
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" v-on:click="exportCustomerSummaryExcel"
                            class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:border-zinc-300 hover:bg-zinc-50"
                            title="Export Customer Catalog Summary to Excel">
                            <x-icon name="document-arrow-down" class="size-3.5 text-emerald-600" />
                            <span>Excel</span>
                        </button>
                        <span class="rounded-md bg-emerald-50 px-2 py-1 text-xs font-bold tabular-nums text-emerald-700">
                            @{{ formatNumber(customerSummaryTotalCount) }}
                        </span>
                    </div>
                </div>

                {{-- Search --}}
                <div class="mb-3">
                    <div class="relative w-full">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="customerSummarySearch" v-on:input="customerSummaryPage = 1"
                            placeholder="Search customer by shop name, code or salesman…"
                            class="w-full rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                </div>

                <div class="space-y-2">

                    <div class="flex items-center justify-between px-3 py-1">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-400">
                            Customer
                        </span>

                        <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-400">
                            Total Quantity
                        </span>
                    </div>

                    <div v-if="filteredCustomerSummary.length === 0" class="py-6 text-center text-xs text-zinc-400">
                        No customer catalog data found.
                    </div>

                    <div v-else v-for="customer in paginatedCustomerSummary" :key="customer.customer_id"
                        class="flex items-center justify-between rounded-lg border border-zinc-100 bg-zinc-50 px-3 py-2 transition hover:bg-zinc-100/70">

                        <div class="min-w-0 pr-3">
                            <a v-if="customer.customer_id" :href="`/customers/${customer.customer_id}`"
                                class="truncate text-xs font-medium text-zinc-700 hover:text-brand-dark hover:underline">
                                @{{ customer.shop_name || '—' }}
                            </a>
                            <span v-else class="truncate text-xs font-medium text-zinc-700">
                                @{{ customer.shop_name || '—' }}
                            </span>
                            <div class="flex items-center gap-2 font-mono text-[10px] text-zinc-400">
                                <span v-if="customer.customer_code && customer.customer_code !== '—'">
                                    @{{ customer.customer_code }}
                                </span>
                                <span v-if="customer.salesman_name && customer.salesman_name !== '—'"
                                    class="max-w-[150px] truncate font-sans text-zinc-500"
                                    :title="`Salesman: ${customer.salesman_name}`">
                                    · @{{ customer.salesman_name }}
                                </span>
                            </div>
                        </div>

                        <span
                            class="ml-3 min-w-10 rounded-md bg-brand-dark/10 px-2 py-1 text-center text-xs font-bold tabular-nums text-brand-dark">
                            @{{ formatNumber(customer.count) }}
                        </span>

                    </div>

                </div>

                {{-- Pagination --}}
                <div v-if="customerSummaryTotalPages > 1"
                    class="mt-3 flex items-center justify-between border-t border-zinc-100 pt-3">
                    <button type="button" v-on:click="goToCustomerSummaryPage(customerSummaryPage - 1)"
                        :disabled="customerSummaryPage <= 1"
                        class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                        Previous
                    </button>

                    <span class="text-xs text-zinc-400">
                        Page @{{ customerSummaryPage }} of @{{ customerSummaryTotalPages }}
                    </span>

                    <button type="button" v-on:click="goToCustomerSummaryPage(customerSummaryPage + 1)"
                        :disabled="customerSummaryPage >= customerSummaryTotalPages"
                        class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                        Next
                    </button>
                </div>

            </div>

            {{-- Customers Without This Catalog --}}
            <div
                class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm shadow-zinc-900/[0.03] sm:p-5">

                <div class="mb-3 flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">
                            Customers Without This Catalog
                        </h2>

                        <p class="text-xs text-zinc-400">
                            Active customers who do not currently hold this catalog
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" v-on:click="exportCustomersWithoutCatalogExcel"
                            class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs font-semibold text-zinc-700 shadow-2xs transition hover:border-zinc-300 hover:bg-zinc-50"
                            title="Export Customers Without This Catalog to Excel">
                            <x-icon name="document-arrow-down" class="size-3.5 text-emerald-600" />
                            <span>Excel</span>
                        </button>
                        <span class="rounded-md bg-zinc-100 px-2 py-1 text-xs font-bold tabular-nums text-zinc-700">
                            @{{ formatNumber(filteredCustomersWithoutCatalog.length) }}
                        </span>
                    </div>
                </div>

                {{-- Search --}}
                <div class="mb-3">
                    <div class="relative w-full">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="customersWithoutCatalogSearch" v-on:input="customersWithoutCatalogPage = 1"
                            placeholder="Search customer by shop name, code or salesman…"
                            class="w-full rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                </div>

                <div class="space-y-2">

                    <div class="flex items-center justify-between px-3 py-1">
                        <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-400">
                            Customer
                        </span>

                        <span class="text-[11px] font-semibold uppercase tracking-wide text-zinc-400">
                            Assigned Salesman
                        </span>
                    </div>

                    <div v-if="filteredCustomersWithoutCatalog.length === 0" class="py-6 text-center text-xs text-zinc-400">
                        No customers found without this catalog.
                    </div>

                    <div v-else v-for="customer in paginatedCustomersWithoutCatalog" :key="customer.customer_id"
                        class="flex items-center justify-between rounded-lg border border-zinc-100 bg-zinc-50 px-3 py-2 transition hover:bg-zinc-100/70">

                        <div class="min-w-0 pr-3">
                            <a v-if="customer.customer_id" :href="`/customers/${customer.customer_id}`"
                                class="block truncate text-xs font-medium text-zinc-700 hover:text-brand-dark hover:underline">
                                @{{ customer.shop_name || '—' }}
                            </a>
                            <span v-else class="block truncate text-xs font-medium text-zinc-700">
                                @{{ customer.shop_name || '—' }}
                            </span>
                            <div class="flex items-center gap-2 font-mono text-[10px] text-zinc-400">
                                <span v-if="customer.customer_code && customer.customer_code !== '—'">
                                    @{{ customer.customer_code }}
                                </span>
                                <span v-if="customer.customer_name && customer.customer_name !== '—' && customer.customer_name !== customer.shop_name"
                                    class="max-w-[140px] truncate font-sans">
                                    · @{{ customer.customer_name }}
                                </span>
                            </div>
                        </div>

                        <div class="shrink-0 text-right">
                            <span
                                class="inline-flex items-center gap-1 rounded-md bg-zinc-200/60 px-2 py-1 text-[11px] font-medium text-zinc-700"
                                :title="customer.salesman_name">
                                <svg class="size-3 shrink-0 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                </svg>
                                <span class="max-w-[120px] truncate">@{{ customer.salesman_name || '—' }}</span>
                            </span>
                        </div>

                    </div>

                </div>

                {{-- Pagination --}}
                <div v-if="customersWithoutCatalogTotalPages > 1"
                    class="mt-3 flex items-center justify-between border-t border-zinc-100 pt-3">
                    <button type="button" v-on:click="goToCustomersWithoutCatalogPage(customersWithoutCatalogPage - 1)"
                        :disabled="customersWithoutCatalogPage <= 1"
                        class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                        Previous
                    </button>

                    <span class="text-xs text-zinc-400">
                        Page @{{ customersWithoutCatalogPage }} of @{{ customersWithoutCatalogTotalPages }}
                    </span>

                    <button type="button" v-on:click="goToCustomersWithoutCatalogPage(customersWithoutCatalogPage + 1)"
                        :disabled="customersWithoutCatalogPage >= customersWithoutCatalogTotalPages"
                        class="rounded-lg border border-zinc-200 px-2.5 py-1 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                        Next
                    </button>
                </div>

            </div>
        </div>

        {{-- Visit & Dispatch History and Stock Allocation Pipeline --}}
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-6">
            {{-- Dispatch History --}}
            <div id="dispatch-history"
                class="scroll-mt-6 rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm xl:col-span-3">
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-zinc-900">
                            Visit & Dispatch History
                        </h3>
                        <p class="mt-1 text-sm text-zinc-500">
                            Catalog dispatches made to customers
                        </p>
                    </div>

                    <span class="rounded-lg bg-emerald-50 px-3 py-1.5 text-sm font-semibold text-emerald-700">
                        <span v-text="dispatchHistory.length"></span> dispatches
                    </span>
                </div>

                <div v-if="dispatchHistory.length > 0">
                    <div class="overflow-x-auto rounded-xl border border-zinc-200">
                        <table class="min-w-full divide-y divide-zinc-200">
                            <thead class="bg-zinc-50">
                                <tr>
                                    <th
                                        class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500">
                                        Dispatch
                                    </th>

                                    <th
                                        class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500">
                                        Customer
                                    </th>

                                    <th
                                        class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500">
                                        Date & Time
                                    </th>

                                    <th
                                        class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500">
                                        Batch
                                    </th>

                                    <th
                                        class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-zinc-500">
                                        Salesman
                                    </th>

                                    <th
                                        class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-zinc-500">
                                        Quantity
                                    </th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-zinc-100 bg-white">
                                <tr v-for="dispatch in paginatedDispatches" :key="dispatch.id" class="hover:bg-zinc-50">
                                    {{-- Dispatch Code --}}
                                    <td class="px-4 py-3">
                                        <span
                                            class="rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                            D@{{ String(dispatch.id).padStart(5, '0') }}
                                        </span>
                                    </td>

                                    {{-- Customer --}}
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-zinc-600">
                                        @{{ dispatch.customer_name || '—' }}
                                    </td>

                                    {{-- Date & Time --}}
                                    <td class="whitespace-nowrap px-4 py-3 text-xs sm:text-sm">
                                        <div class="font-medium text-zinc-700">
                                            @{{ dispatch.dispatched_at || '—' }}
                                        </div>
                                    </td>

                                    {{-- Batch --}}
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-zinc-600">
                                        @{{ dispatch.batch_number || '—' }}
                                    </td>

                                    {{-- Salesman Name --}}
                                    <td class="whitespace-nowrap px-4 py-3 text-sm text-zinc-600">
                                        @{{ dispatch.salesman_name || '—' }}
                                    </td>

                                    {{-- Quantity --}}
                                    <td class="whitespace-nowrap px-4 py-3 text-right text-sm font-semibold text-zinc-900">
                                        @{{ formatNumber(dispatch.quantity) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {{-- Pagination Controls --}}
                    <div v-if="dispatchTotalPages > 1"
                        class="mt-4 flex flex-col items-center justify-between gap-3 sm:flex-row">
                        <p class="text-xs text-zinc-500">
                            Showing
                            <span class="font-semibold text-zinc-700">@{{ ((dispatchPage - 1) * dispatchPerPage) + 1 }}</span>
                            to
                            <span class="font-semibold text-zinc-700">@{{ Math.min(dispatchPage * dispatchPerPage, dispatchHistory.length) }}</span>
                            of
                            <span class="font-semibold text-zinc-700">@{{ dispatchHistory.length }}</span>
                            dispatches
                        </p>

                        <div class="flex items-center gap-1">
                            <button type="button" @click="goToDispatchPage(dispatchPage - 1)"
                                :disabled="dispatchPage <= 1"
                                class="inline-flex h-8 items-center rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-600 hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                                Prev
                            </button>

                            <template v-for="(p, idx) in dispatchPaginationPages" :key="idx">
                                <span v-if="p === '...'" class="px-2 text-xs text-zinc-400">...</span>
                                <button v-else type="button" @click="goToDispatchPage(p)"
                                    :class="[
                                        'inline-flex h-8 min-w-8 items-center justify-center rounded-lg text-xs font-medium transition',
                                        p === dispatchPage
                                            ? 'bg-brand-dark text-white font-semibold shadow-sm'
                                            : 'border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50'
                                    ]">
                                    @{{ p }}
                                </button>
                            </template>

                            <button type="button" @click="goToDispatchPage(dispatchPage + 1)"
                                :disabled="dispatchPage >= dispatchTotalPages"
                                class="inline-flex h-8 items-center rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-600 hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                                Next
                            </button>
                        </div>
                    </div>
                </div>

                <div v-else class="rounded-xl border border-dashed border-zinc-300 px-6 py-8 text-center">
                    <p class="text-sm text-zinc-500">
                        No dispatch history available
                    </p>
                </div>
            </div>

            {{-- Stock allocation pipeline --}}
            <div class="space-y-4 xl:col-span-3">
                <div
                    class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-sm shadow-zinc-900/[0.03] sm:p-5">
                    <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-900">Stock allocation pipeline</h2>
                            <p class="text-xs text-zinc-400">How batch stock is split between unallocated warehouse stock and
                                field holdings</p>
                        </div>
                        <p class="text-xs font-semibold tabular-nums text-zinc-500">
                            <span class="text-brand-dark">{{ number_format($allocated) }}</span> allocated of
                            <span class="text-zinc-800">{{ number_format($totalStock) }}</span>
                        </p>
                    </div>
                    @php
                        $chartTotal = max(1, $totalStock, $allocated + $unallocated + $dispatched);
                        $allocBar = ($allocated / $chartTotal) * 100;
                        $unallocBar = ($unallocated / $chartTotal) * 100;
                        $dispatchedBar = ($dispatched / $chartTotal) * 100;
                    @endphp
                    <div class="flex h-3 overflow-hidden rounded-full bg-zinc-100 ring-1 ring-zinc-200/60">
                        <div class="bg-gradient-to-r from-sky-500 to-sky-400 transition-all duration-500"
                            style="width: {{ min(100, $allocBar) }}%" title="Allocated"></div>
                        <div class="bg-gradient-to-r from-brand-gold to-amber-400 transition-all duration-500"
                            style="width: {{ min(100, $unallocBar) }}%" title="Unallocated"></div>
                        <div class="bg-gradient-to-r from-emerald-500 to-emerald-400 transition-all duration-500"
                            style="width: {{ min(100, $dispatchedBar) }}%" title="Dispatched"></div>
                    </div>
                    <div class="mt-2.5 flex flex-wrap gap-4 text-xs">
                        <span class="inline-flex items-center gap-1.5 font-medium text-zinc-600">
                            <span class="size-2 rounded-full bg-sky-500"></span>
                            Allocated {{ number_format($allocated) }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 font-medium text-zinc-600">
                            <span class="size-2 rounded-full bg-brand-gold"></span>
                            Unallocated {{ number_format($unallocated) }}
                        </span>
                        <span class="inline-flex items-center gap-1.5 font-medium text-zinc-600">
                            <span class="size-2 rounded-full bg-emerald-500"></span>
                            Dispatched {{ number_format($dispatched) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Damage, Loss & Return History --}}
        <div id="damage-loss-return-history"
            class="scroll-mt-6 rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-semibold text-zinc-900">
                        Damage, Loss & Return History
                    </h3>
                    <p class="mt-1 text-sm text-zinc-500">
                        Customer returns, salesman godown returns, and damaged or lost catalogs
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-lg bg-zinc-100 px-3 py-1.5 text-xs font-semibold text-zinc-700">
                        <span v-text="damageReturnHistory.length"></span>
                        record<span v-if="damageReturnHistory.length !== 1">s</span>
                    </span>
                    <a href="{{ route('report-customer-catalog-damage') }}?search={{ urlencode($catalog->code) }}"
                        class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50">
                        Damage / Loss report →
                    </a>
                    <a href="{{ route('report-customer-catalog-returns') }}?search={{ urlencode($catalog->code) }}"
                        class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 px-2.5 py-1.5 text-xs font-semibold text-zinc-600 transition hover:bg-zinc-50">
                        Returns report →
                    </a>
                </div>
            </div>

            <div v-if="damageReturnHistory.length > 0">
                <div class="overflow-x-auto rounded-xl border border-zinc-200">
                    <table class="min-w-full divide-y divide-zinc-200 text-left text-sm">
                        <thead class="bg-zinc-50">
                            <tr class="text-xs font-semibold tracking-wider text-zinc-500 uppercase">
                                <th class="px-4 py-3">Reference</th>
                                <th class="px-4 py-3">Type</th>
                                <th class="px-4 py-3">Customer / Party</th>
                                <th class="px-4 py-3">Salesman</th>
                                <th class="px-4 py-3">Batch</th>
                                <th class="px-4 py-3">Date & Time</th>
                                <th class="px-4 py-3 text-right">Quantity</th>
                                <th class="px-4 py-3 text-center">Photo</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Notes</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-zinc-100 bg-white">
                            <tr v-for="record in paginatedDamageReturns" :key="record.code || record.id" class="hover:bg-zinc-50">
                                <td class="whitespace-nowrap px-4 py-3">
                                    <span
                                        class="rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ record.code || '—' }}
                                    </span>
                                </td>

                                <td class="whitespace-nowrap px-4 py-3">
                                    <span v-if="record.type === 'return'"
                                        class="inline-flex items-center gap-1 rounded-full bg-violet-50 px-2 py-0.5 text-xs font-semibold text-violet-700 ring-1 ring-violet-200">
                                        Customer Return
                                    </span>
                                    <span v-else-if="record.type === 'godown-return'"
                                        class="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-200">
                                        Godown Return
                                    </span>
                                    <span v-else-if="record.type === 'lost'"
                                        class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs font-semibold text-rose-700 ring-1 ring-rose-200">
                                        Lost
                                    </span>
                                    <span v-else
                                        class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-amber-200">
                                        Damaged
                                    </span>
                                </td>

                                <td class="whitespace-nowrap px-4 py-3 text-sm font-medium text-zinc-700">
                                    @{{ record.party || '—' }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-3 text-sm text-zinc-600">
                                    @{{ record.salesman || '—' }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-3 text-sm text-zinc-600">
                                    @{{ record.batch_number || '—' }}
                                </td>

                                {{-- Date & Time --}}
                                <td class="whitespace-nowrap px-4 py-3 text-xs sm:text-sm">
                                    <div class="font-medium text-zinc-700">
                                        @{{ record.date || '—' }}
                                    </div>
                                </td>

                                <td class="whitespace-nowrap px-4 py-3 text-right text-sm font-bold tabular-nums text-zinc-900">
                                    @{{ formatNumber(record.quantity) }}
                                </td>

                                <td class="whitespace-nowrap px-4 py-3 text-center">
                                    <a v-if="record.image_url" :href="record.image_url" target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-block size-9 overflow-hidden rounded-lg border border-zinc-200 hover:ring-2 hover:ring-brand-gold">
                                        <img :src="record.image_url" alt="Damage evidence"
                                            class="size-full object-cover">
                                    </a>
                                    <span v-else class="text-xs text-zinc-400">—</span>
                                </td>

                                <td class="whitespace-nowrap px-4 py-3">
                                    <span
                                        :class="[
                                            'rounded-full px-2 py-0.5 text-xs font-semibold',
                                            record.status === 'Handed over' ? 'bg-emerald-50 text-emerald-700' : 'bg-zinc-100 text-zinc-600'
                                        ]">
                                        @{{ record.status || '—' }}
                                    </span>
                                </td>

                                <td class="max-w-xs truncate px-4 py-3 text-xs text-zinc-500"
                                    :title="record.notes || ''">
                                    @{{ record.notes || '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- Pagination Controls --}}
                <div v-if="damageReturnTotalPages > 1"
                    class="mt-4 flex flex-col items-center justify-between gap-3 sm:flex-row">
                    <p class="text-xs text-zinc-500">
                        Showing
                        <span class="font-semibold text-zinc-700">@{{ ((damageReturnPage - 1) * damageReturnPerPage) + 1 }}</span>
                        to
                        <span class="font-semibold text-zinc-700">@{{ Math.min(damageReturnPage * damageReturnPerPage, damageReturnHistory.length) }}</span>
                        of
                        <span class="font-semibold text-zinc-700">@{{ damageReturnHistory.length }}</span>
                        records
                    </p>

                    <div class="flex items-center gap-1">
                        <button type="button" @click="goToDamageReturnPage(damageReturnPage - 1)"
                            :disabled="damageReturnPage <= 1"
                            class="inline-flex h-8 items-center rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-600 hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                            Prev
                        </button>

                        <template v-for="(p, idx) in damageReturnPaginationPages" :key="idx">
                            <span v-if="p === '...'" class="px-2 text-xs text-zinc-400">...</span>
                            <button v-else type="button" @click="goToDamageReturnPage(p)"
                                :class="[
                                    'inline-flex h-8 min-w-8 items-center justify-center rounded-lg text-xs font-medium transition',
                                    p === damageReturnPage
                                        ? 'bg-brand-dark text-white font-semibold shadow-sm'
                                        : 'border border-zinc-200 bg-white text-zinc-700 hover:bg-zinc-50'
                                ]">
                                @{{ p }}
                            </button>
                        </template>

                        <button type="button" @click="goToDamageReturnPage(damageReturnPage + 1)"
                            :disabled="damageReturnPage >= damageReturnTotalPages"
                            class="inline-flex h-8 items-center rounded-lg border border-zinc-200 bg-white px-2.5 text-xs font-medium text-zinc-600 hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40">
                            Next
                        </button>
                    </div>
                </div>
            </div>

            <div v-else class="rounded-xl border border-dashed border-zinc-300 px-6 py-8 text-center">
                <p class="text-sm text-zinc-500">
                    No damage, loss, or return history recorded for this catalog.
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-5">
            {{-- Salesman holdings --}}
            <div id="salesman-stock-holdings"
                class="scroll-mt-6 overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03] xl:col-span-3">
                <div
                    class="flex flex-col gap-3 border-b border-zinc-100 bg-gradient-to-r from-sky-50/80 via-white to-violet-50/40 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <div class="flex min-w-0 items-start gap-2.5">
                        <span
                            class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-sky-500 text-white shadow-sm shadow-sky-500/25">
                            <x-icon name="users" class="size-4" />
                        </span>
                        <div>
                            <h2 class="text-sm font-semibold text-zinc-900">Salesman stock holdings</h2>
                            <p class="text-xs text-zinc-400">
                                Remaining = allocated - consumed
                            </p>
                        </div>
                    </div>
                    <div class="relative w-full sm:max-w-[14rem]">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="salesmanSearch" placeholder="Search salesman…"
                            class="w-full rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 border-b border-zinc-100 px-4 py-2.5 sm:px-5">
                    <button type="button" v-on:click="stockFilter = 'all'"
                        class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                        :class="stockFilter === 'all' ? 'bg-brand-dark text-white' :
                            'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                        All (@{{ salesmen.length }})
                    </button>
                    <button type="button" v-on:click="stockFilter = 'remaining'"
                        class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                        :class="stockFilter === 'remaining' ? 'bg-brand-dark text-white' :
                            'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                        Has remaining (@{{ remainingCount }})
                    </button>
                    <button type="button" v-on:click="stockFilter = 'empty'"
                        class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                        :class="stockFilter === 'empty' ? 'bg-brand-dark text-white' :
                            'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                        Depleted (@{{ depletedCount }})
                    </button>
                </div>

                <div v-if="filteredSalesmen.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                        <x-icon name="users" class="size-5" />
                    </span>
                    <p class="text-sm font-semibold text-zinc-700">No salesman holdings found</p>
                    <p class="max-w-xs text-xs text-zinc-500">Allocate stock from a catalog batch to see remaining field
                        inventory here.</p>
                </div>

                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                                <th class="px-4 py-2.5 sm:px-5">Salesman</th>
                                <th class="hidden px-3 py-2.5 sm:table-cell">Branch</th>
                                <th class="px-3 py-2.5 text-right">
                                    <button type="button" v-on:click="toggleSort('allocated')"
                                        class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                        Allocated
                                        <svg v-if="sortBy === 'allocated'" class="size-3 transition"
                                            :class="sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                        </svg>
                                    </button>
                                </th>
                                <th class="hidden px-3 py-2.5 text-right md:table-cell">Consumed</th>
                                <th class="px-3 py-2.5 text-right">
                                    <button type="button" v-on:click="toggleSort('remaining')"
                                        class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                        Remaining
                                        <svg v-if="sortBy === 'remaining'" class="size-3 transition"
                                            :class="sortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                            viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                        </svg>
                                    </button>
                                </th>
                                <th class="hidden px-4 py-2.5 sm:table-cell sm:px-5">Usage</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                            <tr v-for="row in filteredSalesmen" :key="row.salesman_id"
                                class="transition hover:bg-brand-gold/[0.04]">
                                <td class="px-4 py-3 sm:px-5">
                                    <div class="flex items-center gap-2.5">
                                        <span
                                            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-brand-dark to-brand-maroon text-xs font-bold text-brand-gold-light">
                                            @{{ initials(row.name) }}
                                        </span>
                                        <div class="min-w-0">
                                            <a :href="`/salesmen/${row.salesman_id}`"
                                                class="block truncate text-xs font-semibold text-zinc-800 transition hover:text-brand-dark sm:text-sm">
                                                @{{ row.name }}
                                            </a>
                                            <p class="font-mono text-xs text-zinc-400">@{{ row.employee_code }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="hidden px-3 py-3 text-xs text-zinc-600 sm:table-cell">@{{ row.branch || '—' }}
                                </td>
                                <td
                                    class="px-3 py-3 text-right text-xs font-semibold tabular-nums text-zinc-700 sm:text-sm">
                                    @{{ formatNumber(row.allocated) }}</td>
                                <td
                                    class="hidden px-3 py-3 text-right text-xs tabular-nums text-zinc-500 md:table-cell sm:text-sm">
                                    @{{ formatNumber(row.consumed) }}</td>
                                <td class="px-3 py-3 text-right">
                                    <span
                                        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-bold tabular-nums"
                                        :class="row.remaining > 0 ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-100' :
                                            'bg-zinc-100 text-zinc-500'">
                                        @{{ formatNumber(row.remaining) }}
                                    </span>
                                </td>
                                <td class="hidden px-4 py-3 sm:table-cell sm:px-5">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-16 overflow-hidden rounded-full bg-zinc-100">
                                            <div class="h-full rounded-full bg-emerald-500 transition-all"
                                                :style="{ width: Math.min(100, row.usage_pct) + '%' }"></div>
                                        </div>
                                        <span
                                            class="text-xs font-medium tabular-nums text-zinc-500">@{{ row.usage_pct }}%</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Batch unallocated breakdown --}}
            <div
                class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03] xl:col-span-2">
                <div
                    class="flex items-start gap-2.5 border-b border-zinc-100 bg-gradient-to-r from-amber-50/80 via-white to-brand-gold/10 px-4 py-3.5 sm:px-5">
                    <span
                        class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-gold text-white shadow-sm shadow-amber-500/25">
                        <x-icon name="archive-box" class="size-4" />
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">Unallocated by batch</h2>
                        <p class="text-xs text-zinc-400">Warehouse stock not yet assigned to salesmen</p>
                    </div>
                </div>

                <div v-if="batches.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                        <x-icon name="archive-box" class="size-5" />
                    </span>
                    <p class="text-sm font-semibold text-zinc-700">No stock batches</p>
                    <p class="max-w-xs text-xs text-zinc-500">Add catalog stock batches to track inventory for this
                        product.</p>
                    <a href="{{ route('catalog-stocks.index') }}"
                        class="text-xs font-semibold tracking-wide text-brand-gold uppercase hover:text-brand-dark">
                        Go to catalog stock
                    </a>
                </div>

                <ul v-else class="divide-y divide-zinc-100">
                    <li v-for="batch in batches" :key="batch.id" class="px-4 py-3.5 sm:px-5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span
                                        class="rounded-md bg-brand-dark px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-brand-gold-light">
                                        @{{ batch.batch_number }}
                                    </span>
                                    <span v-if="batch.unallocated > 0"
                                        class="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-amber-100">
                                        Has free stock
                                    </span>
                                    <span v-else
                                        class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-100">
                                        Fully allocated
                                    </span>
                                </div>
                                <p class="mt-1 truncate text-xs text-zinc-500">
                                    @{{ batch.branch || 'No branch' }}
                                    <span v-if="batch.distribution_date" class="text-zinc-300"> · </span>
                                    <span v-if="batch.distribution_date">@{{ batch.distribution_date }}</span>
                                </p>
                            </div>
                            <div class="shrink-0 text-right">
                                <p class="text-sm font-bold tabular-nums text-zinc-800">@{{ formatNumber(batch.unallocated) }}</p>
                                <p class="text-xs text-zinc-400">unallocated</p>
                            </div>
                        </div>
                        <div class="mt-2.5">
                            <div class="mb-1 flex justify-between text-xs text-zinc-400">
                                <span>Allocated @{{ formatNumber(batch.allocated_stock) }}</span>
                                <span>Total @{{ formatNumber(batch.available_stock) }}</span>
                            </div>
                            <div class="h-1.5 overflow-hidden rounded-full bg-zinc-100">
                                <div class="h-full rounded-full bg-sky-500 transition-all"
                                    :style="{ width: batchBarWidth(batch) + '%' }"></div>
                            </div>
                        </div>
                        <div class="mt-2.5" v-if="batch.unallocated > 0">
                            <a :href="`/catalog-allocations/batches/${batch.id}/allocate`"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-brand-dark transition hover:text-brand-gold">
                                Allocate remaining
                                <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke-width="2"
                                    stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                </svg>
                            </a>
                        </div>
                    </li>
                </ul>
            </div>
        </div>

        {{-- Catalog allocation list --}}
        <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm shadow-zinc-900/[0.03]">
            <div
                class="flex flex-col gap-3 border-b border-zinc-100 bg-gradient-to-r from-violet-50/80 via-white to-sky-50/40 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                <div class="flex min-w-0 items-start gap-2.5">
                    <span
                        class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl bg-violet-500 text-white shadow-sm shadow-violet-500/25">
                        <x-icon name="arrows-right-left" class="size-4" />
                    </span>
                    <div>
                        <h2 class="text-sm font-semibold text-zinc-900">Catalog allocations</h2>
                        <p class="text-xs text-zinc-400">
                            <span class="font-semibold tabular-nums text-zinc-600">@{{ allocations.length }}</span>
                            allocation<span v-if="allocations.length !== 1">s</span>
                            · total qty
                            <span class="font-semibold tabular-nums text-zinc-600">@{{ formatNumber(allocationsQtyTotal) }}</span>
                        </p>
                    </div>
                </div>
                <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
                    <div class="relative w-full sm:max-w-[14rem]">
                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-2.5">
                            <x-icon name="magnifying-glass" class="size-3.5 text-zinc-400" />
                        </div>
                        <input type="text" v-model="allocationSearch" placeholder="Search allocation…"
                            class="w-full rounded-lg border border-zinc-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-zinc-700 placeholder:text-zinc-400 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                    </div>
                    <select v-model="allocationStatusFilter"
                        class="rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-700 transition focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                        <option value="all">All statuses</option>
                        <option value="active">Active</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 border-b border-zinc-100 px-4 py-2.5 sm:px-5">
                <button type="button" v-on:click="allocationStockFilter = 'all'"
                    class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                    :class="allocationStockFilter === 'all' ? 'bg-brand-dark text-white' :
                        'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                    All (@{{ allocations.length }})
                </button>
                <button type="button" v-on:click="allocationStockFilter = 'remaining'"
                    class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                    :class="allocationStockFilter === 'remaining' ? 'bg-brand-dark text-white' :
                        'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                    Has remaining (@{{ allocationRemainingCount }})
                </button>
                <button type="button" v-on:click="allocationStockFilter = 'empty'"
                    class="rounded-full px-2.5 py-1 text-xs font-semibold transition"
                    :class="allocationStockFilter === 'empty' ? 'bg-brand-dark text-white' :
                        'bg-zinc-100 text-zinc-600 hover:bg-zinc-200'">
                    Depleted (@{{ allocationDepletedCount }})
                </button>
            </div>

            <div v-if="filteredAllocations.length === 0" class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                    <x-icon name="arrows-right-left" class="size-5" />
                </span>
                <p class="text-sm font-semibold text-zinc-700">No allocations found</p>
                <p class="max-w-xs text-xs text-zinc-500">Allocate stock from a catalog batch to list individual assignment
                    quantities here.</p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr
                            class="border-b border-zinc-100 bg-zinc-50/40 text-xs font-semibold tracking-wider text-zinc-400 uppercase">
                            <th class="px-4 py-2.5 sm:px-5">Allocation</th>
                            <th class="hidden px-3 py-2.5 md:table-cell">Batch</th>
                            <th class="hidden px-3 py-2.5 lg:table-cell">Branch</th>
                            <th class="px-3 py-2.5 text-right">
                                <button type="button" v-on:click="toggleAllocationSort('quantity')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Qty
                                    <svg v-if="allocationSortBy === 'quantity'" class="size-3 transition"
                                        :class="allocationSortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="hidden px-3 py-2.5 text-right sm:table-cell">Consumed</th>
                            <th class="hidden px-3 py-2.5 text-right sm:table-cell">Returned</th>
                            <th class="px-3 py-2.5 text-right">
                                <button type="button" v-on:click="toggleAllocationSort('remaining')"
                                    class="inline-flex items-center gap-1 transition hover:text-zinc-600">
                                    Remaining
                                    <svg v-if="allocationSortBy === 'remaining'" class="size-3 transition"
                                        :class="allocationSortDir === 'asc' ? 'rotate-180' : ''" fill="none"
                                        viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="m4.5 15.75 7.5-7.5 7.5 7.5" />
                                    </svg>
                                </button>
                            </th>
                            <th class="hidden px-3 py-2.5 sm:table-cell">Status</th>
                            <th class="hidden px-4 py-2.5 lg:table-cell lg:px-5">Allocated</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        <tr v-for="row in filteredAllocations" :key="row.id"
                            class="transition hover:bg-brand-gold/[0.04]">
                            <td class="px-4 py-3 sm:px-5">
                                <div class="flex items-center gap-2.5">
                                    <span
                                        class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-violet-600 to-brand-dark text-xs font-bold text-brand-gold-light">
                                        @{{ initials(row.salesman) }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span
                                                class="rounded-md bg-zinc-100 px-1.5 py-0.5 font-mono text-xs font-bold tracking-wide text-zinc-500">
                                                @{{ row.code || '—' }}
                                            </span>
                                            <a :href="`/salesmen/${row.salesman_id}`"
                                                class="truncate text-xs font-semibold text-zinc-800 transition hover:text-brand-dark sm:text-sm">
                                                @{{ row.salesman }}
                                            </a>
                                        </div>
                                        <p class="font-mono text-xs text-zinc-400">@{{ row.employee_code }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="hidden px-3 py-3 md:table-cell">
                                <span
                                    class="rounded-md bg-brand-dark/5 px-1.5 py-0.5 font-mono text-xs font-semibold text-zinc-700">
                                    @{{ row.batch_number }}
                                </span>
                            </td>
                            <td class="hidden px-3 py-3 text-xs text-zinc-600 lg:table-cell">@{{ row.branch || row.batch_branch || '—' }}</td>
                            <td class="px-3 py-3 text-right text-xs font-bold tabular-nums text-zinc-800 sm:text-sm">
                                @{{ formatNumber(row.quantity) }}
                            </td>
                            <td
                                class="hidden px-3 py-3 text-right text-xs tabular-nums text-zinc-500 sm:table-cell sm:text-sm">
                                @{{ formatNumber(row.consumed_quantity) }}
                            </td>
                            <td
                                class="hidden px-3 py-3 text-right text-xs tabular-nums text-zinc-500 sm:table-cell sm:text-sm">
                                @{{ formatNumber(row.returned_quantity) }}
                            </td>
                            <td class="px-3 py-3 text-right">
                                <span
                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-bold tabular-nums"
                                    :class="row.remaining > 0 ? 'bg-sky-50 text-sky-700 ring-1 ring-sky-100' :
                                        'bg-zinc-100 text-zinc-500'">
                                    @{{ formatNumber(row.remaining) }}
                                </span>
                            </td>
                            <td class="hidden px-3 py-3 sm:table-cell">
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold tracking-wide uppercase ring-1"
                                    :class="row.status === 'active' ?
                                        'bg-emerald-50 text-emerald-700 ring-emerald-100' :
                                        'bg-zinc-100 text-zinc-500 ring-zinc-200'">
                                    @{{ row.status }}
                                </span>
                            </td>
                            <td class="hidden px-4 py-3 text-xs text-zinc-500 lg:table-cell lg:px-5">
                                <p class="tabular-nums">@{{ row.allocated_at || '—' }}</p>
                                <p v-if="row.allocated_by" class="truncate text-zinc-400">by @{{ row.allocated_by }}</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
