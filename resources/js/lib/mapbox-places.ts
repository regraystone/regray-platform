/*
 * Mapbox's geocoding, kept to the Philippines: the places typed in the map's
 * search box, and the place under a pin.
 */

const ENDPOINT = 'https://api.mapbox.com/search/geocode/v6';

/** West, south, east, north. */
export const PH_BOUNDS: [number, number, number, number] = [
    116, 4.2, 127, 21.3,
];

export const mapboxToken = (
    import.meta.env.VITE_MAPBOX_PUBLIC_TOKEN ?? ''
).trim();

export type MapPlace = {
    id: string;
    label: string;
    lat: number;
    lng: number;
    /** Every place it sits in, the smallest first: barangay, city, province. */
    names: string[];
    postalCode: string | null;
    street: string | null;
    houseNumber: string | null;
};

type Feature = {
    id: string;
    geometry: { coordinates: [number, number] };
    properties: {
        feature_type?: string;
        full_address?: string;
        name?: string;
        place_formatted?: string;
        context?: Record<
            string,
            | { name?: string; street_name?: string; address_number?: string }
            | undefined
        >;
    };
};

const levels = ['neighborhood', 'locality', 'place', 'district', 'region'];

function toPlace(feature: Feature): MapPlace {
    const { properties, geometry } = feature;
    const context = properties.context ?? {};
    const isStreet = ['address', 'street'].includes(
        properties.feature_type ?? '',
    );

    return {
        id: feature.id,
        label:
            properties.full_address ??
            [properties.name, properties.place_formatted]
                .filter(Boolean)
                .join(', '),
        lng: geometry.coordinates[0],
        lat: geometry.coordinates[1],
        names: [
            isStreet ? undefined : properties.name,
            ...levels.map((level) => context[level]?.name),
        ].filter((name): name is string => Boolean(name)),
        postalCode: context.postcode?.name ?? null,
        street: context.address?.street_name ?? context.street?.name ?? null,
        houseNumber: context.address?.address_number ?? null,
    };
}

async function geocode(
    path: 'forward' | 'reverse',
    params: Record<string, string>,
    signal?: AbortSignal,
): Promise<MapPlace[]> {
    const query = new URLSearchParams({
        ...params,
        country: 'PH',
        language: 'en',
        access_token: mapboxToken,
    });
    const response = await fetch(`${ENDPOINT}/${path}?${query}`, { signal });

    if (!response.ok) {
        throw new Error('The map could not be searched.');
    }

    const body = (await response.json()) as { features?: Feature[] };

    return (body.features ?? []).map(toPlace);
}

export function searchMap(
    text: string,
    signal?: AbortSignal,
): Promise<MapPlace[]> {
    return geocode(
        'forward',
        {
            q: text,
            autocomplete: 'true',
            limit: '5',
            bbox: PH_BOUNDS.join(','),
        },
        signal,
    );
}

export async function placeAt(
    lat: number,
    lng: number,
): Promise<MapPlace | null> {
    const found = await geocode('reverse', {
        latitude: String(lat),
        longitude: String(lng),
        limit: '1',
    });

    return found[0] ?? null;
}
