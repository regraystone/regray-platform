<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\Ph\PhBarangay;
use App\Models\Ph\PhCity;
use App\Support\PhPlaceName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cities and barangays to pick a site address from. */
class PlaceController extends Controller
{
    public function cities(Request $request): JsonResponse
    {
        $query = trim($request->string('q')->toString());

        if (mb_strlen($query) < 2) {
            return response()->json([]);
        }

        return response()->json(PhCity::query()
            ->with(['province', 'region'])
            ->where('search_name', 'like', PhPlaceName::searchPattern($query))
            // "Pasig" before "Pasig-like" names, and cities before towns.
            ->orderByRaw('search_name = ? desc', [PhPlaceName::fold($query)])
            ->orderByDesc('is_city')
            ->orderBy('search_name')
            ->limit(12)
            ->get()
            ->map(fn (PhCity $city): array => $this->city($city)));
    }

    public function barangays(Request $request): JsonResponse
    {
        return response()->json($this->placesIn($request->string('city')->toString()));
    }

    /**
     * The city and barangay a map's place names stand for, smallest first:
     * "Bel-Air, Makati, Metro Manila". Null when the city is not certain.
     */
    public function match(Request $request): JsonResponse
    {
        $request->validate(['names' => ['required', 'array', 'max:8'], 'names.*' => ['string', 'max:150']]);

        $names = collect($request->array('names'))
            ->map(fn (mixed $name): string => PhPlaceName::fold((string) $name))
            ->filter()
            ->unique()
            ->values();

        $cities = PhCity::query()->with(['province', 'region'])->whereIn('search_name', $names)->get();

        // Many towns share a name: the province then says which one it is.
        if ($cities->count() > 1) {
            $cities = $cities->filter(fn (PhCity $city): bool => $city->province !== null
                && $names->contains(PhPlaceName::fold($city->province->name))
                && PhPlaceName::fold($city->province->name) !== $city->search_name);
        }

        $city = $cities->count() === 1 ? $cities->first() : null;

        if ($city === null) {
            return response()->json(null);
        }

        $barangays = PhBarangay::query()->where('city_code', $city->code)->whereIn('search_name', $names)->pluck('code');

        return response()->json([
            'city' => $this->city($city),
            'barangay_code' => $barangays->count() === 1 ? $barangays->first() : null,
            ...$this->placesIn($city->code),
        ]);
    }

    /** @return array{code: string, name: string, province: string} */
    private function city(PhCity $city): array
    {
        return [
            'code' => $city->code,
            'name' => $city->name,
            // Metro Manila has no provinces.
            'province' => $city->province->name ?? ($city->region->name === 'National Capital Region' ? 'Metro Manila' : $city->region->designation),
        ];
    }

    /** @return array<string, mixed> */
    private function placesIn(string $city): array
    {
        return [
            'barangays' => PhBarangay::query()->where('city_code', $city)->orderBy('search_name')->get(['code', 'name']),
            'postal_codes' => DB::table('ph_postal_codes')->where('city_code', $city)->orderBy('postal_code')->pluck('postal_code'),
        ];
    }
}
