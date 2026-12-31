import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/login.js',
                'resources/js/admin.js',
                'resources/js/dashboard.js',
                'resources/js/countries.js',
                'resources/js/catalog-categories.js',
                'resources/js/branches.js',
                'resources/js/areas.js',
                'resources/js/users.js',
                'resources/js/roles.js',
                'resources/js/activity-logs.js',
                'resources/js/salesmen.js',
                'resources/js/customer-groups.js',
                'resources/js/routes.js',
                'resources/js/routes-show.js',
                'resources/js/customers.js',
                'resources/js/customer-show.js',
                'resources/js/salesmen-show.js',
                'resources/js/catalogs.js',
                'resources/js/catalogs-show.js',
                'resources/js/visits.js',
                'resources/js/catalog-stocks.js',
                'resources/js/catalog-allocations.js',
                'resources/js/catalog-allocation-allocate.js',
                'resources/js/catalog-allocation-assign.js',
                'resources/js/catalog-stock-transfers.js',
                'resources/js/stock-movements.js',
                'resources/js/reports/visit-dispatch.js',
                'resources/js/reports/customer-performance.js',
                'resources/js/reports/salesman-performance.js',
                'resources/js/reports/catalog-performance.js',
                'resources/js/reports/beat-planner.js',
                'resources/js/reports/stock-transfer.js',
                'resources/js/reports/catalog-stock.js',
                'resources/js/reports/customer-catalog-activity.js',

            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            vue: 'vue/dist/vue.esm-bundler.js',
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
