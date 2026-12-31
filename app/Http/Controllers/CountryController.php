<?php

namespace App\Http\Controllers;

use App\Http\Requests\Country\StoreCountryRequest;
use App\Http\Requests\Country\UpdateCountryRequest;
use App\Models\Country;
use App\Services\CountryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CountryController extends Controller
{
    public function __construct(
        private CountryService $countryService,
    ) {}

    public function index(): View
    {
        return view('countries.index');
    }

    public function data(Request $request): JsonResponse
    {
        $paginator = $this->countryService->list([
            'search' => $request->string('search')->toString(),
            'status' => $request->string('status', 'all')->toString(),
            'sort_by' => $request->string('sort_by', 'name')->toString(),
            'sort_dir' => $request->string('sort_dir', 'asc')->toString(),
            'per_page' => $request->integer('per_page', 10),
        ]);

        $payload = $paginator->toArray();
        $payload['stats'] = $this->countryService->stats();

        return response()->json($payload);
    }

    public function store(StoreCountryRequest $request): JsonResponse
    {
        $country = $this->countryService->create($request->validated());

        return response()->json(['data' => $country], 201);
    }

    public function update(UpdateCountryRequest $request, Country $country): JsonResponse
    {
        $country = $this->countryService->update($country, $request->validated());

        return response()->json(['data' => $country]);
    }

    public function toggle(Country $country): JsonResponse
    {
        $country = $this->countryService->toggleActive($country);

        return response()->json(['data' => $country]);
    }

    public function destroy(Country $country): JsonResponse
    {
        $this->countryService->delete($country);

        return response()->json(['message' => 'Country deleted successfully.']);
    }
}
