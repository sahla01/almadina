@extends('layouts.admin')

@section('title', 'Roles & Permissions')
@section('subtitle', 'Manage roles, page access, actions, and role dashboards')

@push('head')
    @vite('resources/js/roles.js')
@endpush

@section('content')
    <div
        id="roles-app"
        class="mx-auto max-w-[1600px] space-y-4"
        data-data-url="{{ route('roles.data') }}"
        data-store-url="{{ route('roles.store') }}"
        data-base-url="{{ url('/roles') }}"
        data-modules='@json($modules)'
        data-dashboard-widgets='@json($dashboardWidgets)'
        data-can-create="{{ auth()->user()->hasPermission('roles.create') ? '1' : '0' }}"
        data-can-update="{{ auth()->user()->hasPermission('roles.update') ? '1' : '0' }}"
        data-can-delete="{{ auth()->user()->hasPermission('roles.delete') ? '1' : '0' }}"
        v-cloak
    >
        {{-- Stats --}}
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-ui.compact-stat icon="shield-check" label="Total roles" tone="brand">@{{ stats.total }}</x-ui.compact-stat>
            <x-ui.compact-stat icon="cog" label="System" tone="gold" delay="40">@{{ stats.system }}</x-ui.compact-stat>
            <x-ui.compact-stat icon="users" label="Custom" tone="emerald" delay="80">@{{ stats.custom }}</x-ui.compact-stat>
            <x-ui.compact-stat icon="shield-check" label="Active" tone="rose" delay="120">@{{ stats.active }}</x-ui.compact-stat>
        </div>

        {{-- Header --}}
        <div class="flex flex-col gap-3 rounded-2xl border border-zinc-200/80 bg-white px-4 py-3 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:px-5">
            <div>
                <h2 class="text-sm font-semibold text-zinc-900">Role workspaces</h2>
                <p class="text-xs text-zinc-500">Select a role to assign pages, actions, and dashboard widgets.</p>
            </div>
            <button
                type="button"
                v-if="canCreate"
                v-on:click="openCreateModal"
                class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-brand-darker"
            >
                <svg class="size-3.5 text-brand-gold-light" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                New role
            </button>
        </div>

        <div v-if="loading" class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
            <div v-for="n in 6" :key="n" class="h-36 animate-pulse rounded-2xl bg-zinc-100"></div>
        </div>

        <div v-else-if="loadError" class="rounded-2xl border border-rose-200 bg-rose-50 px-4 py-6 text-center text-sm text-rose-700">
            @{{ loadError }}
        </div>

        <div v-else class="grid grid-cols-1 gap-4 xl:grid-cols-12">
            {{-- Role cards --}}
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:col-span-4 xl:grid-cols-1">
                <button
                    type="button"
                    v-for="role in roles"
                    :key="role.id"
                    v-on:click="selectRole(role)"
                    class="rounded-2xl border bg-white p-4 text-left shadow-sm transition hover:border-brand-gold/40 hover:shadow-md"
                    :class="selectedRole && selectedRole.id === role.id ? 'border-brand-gold ring-2 ring-brand-gold/20' : 'border-zinc-200/80'"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="truncate text-sm font-semibold text-zinc-900">@{{ role.name }}</p>
                                <span
                                    class="rounded-md px-1.5 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide"
                                    :class="role.is_system ? 'bg-brand-soft text-brand-dark' : 'bg-emerald-50 text-emerald-700'"
                                >
                                    @{{ role.is_system ? 'System' : 'Custom' }}
                                </span>
                                <span
                                    v-if="!role.is_active"
                                    class="rounded-md bg-rose-50 px-1.5 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide text-rose-700"
                                >Inactive</span>
                            </div>
                            <p class="mt-1 line-clamp-2 text-xs text-zinc-500">@{{ role.description || 'No description' }}</p>
                        </div>
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-dark/5 text-brand-dark">
                            <x-icon name="shield-check" class="size-4" />
                        </span>
                    </div>
                    <div class="mt-3 flex items-center gap-3 text-[0.7rem] font-medium text-zinc-500">
                        <span>@{{ role.users_count }} users</span>
                        <span class="size-1 rounded-full bg-zinc-300"></span>
                        <span>@{{ role.permissions_count }} permissions</span>
                        <span class="size-1 rounded-full bg-zinc-300"></span>
                        <span>@{{ (role.dashboard_widgets || []).length }} widgets</span>
                    </div>
                </button>
            </div>

            {{-- Workspace --}}
            <div class="xl:col-span-8">
                <div v-if="!selectedRole" class="flex min-h-[28rem] flex-col items-center justify-center rounded-2xl border border-dashed border-zinc-200 bg-white px-6 py-16 text-center">
                    <span class="flex size-12 items-center justify-center rounded-2xl bg-zinc-100 text-zinc-400">
                        <x-icon name="shield-check" class="size-6" />
                    </span>
                    <p class="mt-3 text-sm font-semibold text-zinc-700">Select a role</p>
                    <p class="mt-1 max-w-sm text-xs text-zinc-500">Choose a role card to configure page access, actions, and the home dashboard layout.</p>
                </div>

                <div v-else class="space-y-4">
                    <div class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-sm">
                        <div class="flex flex-col gap-3 border-b border-zinc-100 bg-linear-to-r from-brand-sidebar to-brand-dark px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div class="min-w-0 text-white">
                                <p class="text-[0.7rem] font-semibold tracking-[0.14em] text-brand-gold-light uppercase">Role workspace</p>
                                <h3 class="mt-0.5 truncate text-lg font-semibold">@{{ selectedRole.name }}</h3>
                                <p class="mt-0.5 text-xs text-white/60">@{{ selectedRole.description || 'Configure access for this role' }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    v-if="canUpdate && !selectedRole.is_super_admin"
                                    v-on:click="toggleRole"
                                    class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-semibold text-white ring-1 ring-white/15 transition hover:bg-white/15"
                                >
                                    @{{ selectedRole.is_active ? 'Deactivate' : 'Activate' }}
                                </button>
                                <button
                                    type="button"
                                    v-if="canDelete && !selectedRole.is_system"
                                    v-on:click="deleteRole"
                                    class="rounded-lg bg-rose-500/20 px-3 py-1.5 text-xs font-semibold text-rose-100 ring-1 ring-rose-400/30 transition hover:bg-rose-500/30"
                                >
                                    Delete
                                </button>
                                <button
                                    type="button"
                                    v-if="canUpdate"
                                    v-on:click="saveRole"
                                    :disabled="saving"
                                    class="rounded-lg bg-brand-gold px-3 py-1.5 text-xs font-semibold text-brand-dark shadow-sm transition hover:bg-brand-gold-light disabled:opacity-60"
                                >
                                    @{{ saving ? 'Saving…' : 'Save changes' }}
                                </button>
                            </div>
                        </div>

                        <div class="space-y-5 p-4 sm:p-5">
                            {{-- Meta --}}
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-zinc-600">Role name</label>
                                    <input
                                        type="text"
                                        v-model="form.name"
                                        :disabled="!canUpdate || selectedRole.name_locked"
                                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:cursor-not-allowed disabled:opacity-70"
                                    >
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-semibold text-zinc-600">Description</label>
                                    <input
                                        type="text"
                                        v-model="form.description"
                                        :disabled="!canUpdate"
                                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-800 transition focus:border-brand-gold focus:bg-white focus:ring-2 focus:ring-brand-gold/20 focus:outline-none disabled:opacity-70"
                                    >
                                </div>
                            </div>

                            {{-- Dashboard widgets --}}
                            <div>
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <div>
                                        <h4 class="text-sm font-semibold text-zinc-900">Home dashboard widgets</h4>
                                        <p class="text-xs text-zinc-500">What this role sees after login</p>
                                    </div>
                                    <button
                                        type="button"
                                        v-if="canUpdate"
                                        v-on:click="selectAllWidgets"
                                        class="text-xs font-semibold text-brand-dark hover:text-brand-maroon"
                                    >Select all</button>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        v-for="(label, key) in dashboardWidgets"
                                        :key="key"
                                        v-on:click="toggleWidget(key)"
                                        :disabled="!canUpdate"
                                        class="rounded-full px-3 py-1.5 text-xs font-semibold transition ring-1"
                                        :class="form.dashboard_widgets.includes(key)
                                            ? 'bg-brand-dark text-white ring-brand-dark'
                                            : 'bg-zinc-50 text-zinc-600 ring-zinc-200 hover:bg-zinc-100'"
                                    >
                                        @{{ label }}
                                    </button>
                                </div>
                            </div>

                            {{-- Permission matrix --}}
                            <div>
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h4 class="text-sm font-semibold text-zinc-900">Pages & actions</h4>
                                        <p class="text-xs text-zinc-500">Grant view access and create / edit / delete where available</p>
                                    </div>
                                    <div class="flex gap-2" v-if="canUpdate">
                                        <button type="button" v-on:click="selectAllPermissions" class="text-xs font-semibold text-brand-dark hover:text-brand-maroon">Grant all</button>
                                        <button type="button" v-on:click="clearAllPermissions" class="text-xs font-semibold text-zinc-500 hover:text-zinc-700">Clear</button>
                                    </div>
                                </div>

                                <div class="overflow-x-auto rounded-xl border border-zinc-200">
                                    <table class="min-w-full text-left text-xs">
                                        <thead class="bg-zinc-50 text-[0.7rem] font-semibold tracking-wide text-zinc-500 uppercase">
                                            <tr>
                                                <th class="sticky left-0 z-10 bg-zinc-50 px-3 py-2.5">Module</th>
                                                <th class="px-2 py-2.5 text-center">View</th>
                                                <th class="px-2 py-2.5 text-center">Create</th>
                                                <th class="px-2 py-2.5 text-center">Edit</th>
                                                <th class="px-2 py-2.5 text-center">Delete</th>
                                                <th class="px-2 py-2.5 text-center">All</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-zinc-100">
                                            <tr v-for="row in matrixRows" :key="row.module" class="hover:bg-zinc-50/80">
                                                <td class="sticky left-0 z-10 bg-white px-3 py-2.5 font-medium text-zinc-800">
                                                    @{{ row.label }}
                                                </td>
                                                <td v-for="action in ['view','create','update','delete']" :key="action" class="px-2 py-2 text-center">
                                                    <template v-if="row.actions[action]">
                                                        <input
                                                            type="checkbox"
                                                            class="size-4 rounded border-zinc-300 text-brand-dark focus:ring-brand-gold/40"
                                                            :checked="form.permission_ids.includes(row.actions[action].id)"
                                                            :disabled="!canUpdate || selectedRole.is_super_admin"
                                                            v-on:change="togglePermission(row.actions[action].id)"
                                                        >
                                                    </template>
                                                    <span v-else class="text-zinc-300">—</span>
                                                </td>
                                                <td class="px-2 py-2 text-center">
                                                    <button
                                                        type="button"
                                                        v-if="canUpdate && !selectedRole.is_super_admin"
                                                        v-on:click="toggleModuleAll(row)"
                                                        class="rounded-md px-2 py-1 text-[0.65rem] font-semibold text-brand-dark hover:bg-brand-soft"
                                                    >Toggle</button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <p v-if="selectedRole.is_super_admin" class="mt-2 text-xs text-amber-700">
                                    Super Admin always has full access. Permission checkboxes are informational only.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Toast --}}
        <div
            v-if="toast"
            class="fixed right-4 bottom-4 z-50 max-w-sm rounded-xl px-4 py-3 text-sm font-medium text-white shadow-lg"
            :class="toast.type === 'error' ? 'bg-rose-600' : 'bg-emerald-600'"
        >
            @{{ toast.message }}
        </div>

        {{-- Create modal --}}
        <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-brand-sidebar/50 backdrop-blur-[2px]" v-on:click="closeCreateModal"></div>
            <div class="relative w-full max-w-md rounded-2xl bg-white p-5 shadow-xl">
                <h3 class="text-base font-semibold text-zinc-900">Create role</h3>
                <p class="mt-1 text-xs text-zinc-500">Start from scratch or clone an existing role’s permissions.</p>

                <div class="mt-4 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-zinc-600">Name</label>
                        <input v-model="createForm.name" type="text" class="w-full rounded-lg border border-zinc-200 px-3 py-2 text-sm focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none" placeholder="e.g. Regional Lead">
                        <p v-if="createErrors.name" class="mt-1 text-xs text-rose-600">@{{ createErrors.name[0] }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-zinc-600">Description</label>
                        <input v-model="createForm.description" type="text" class="w-full rounded-lg border border-zinc-200 px-3 py-2 text-sm focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none" placeholder="Optional">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-zinc-600">Clone permissions from</label>
                        <select v-model="createForm.clone_from_role_id" class="w-full rounded-lg border border-zinc-200 px-3 py-2 text-sm focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 focus:outline-none">
                            <option :value="null">None</option>
                            <option v-for="r in roles" :key="r.id" :value="r.id">@{{ r.name }}</option>
                        </select>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" v-on:click="closeCreateModal" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-zinc-600 hover:bg-zinc-100">Cancel</button>
                    <button type="button" v-on:click="createRole" :disabled="creating" class="rounded-lg bg-brand-dark px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-darker disabled:opacity-60">
                        @{{ creating ? 'Creating…' : 'Create role' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection
