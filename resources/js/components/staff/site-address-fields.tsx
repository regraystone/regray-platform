import { useEffect, useState } from 'react';
import { PinMap } from '@/components/staff/pin-map';
import { SearchBox } from '@/components/staff/search-box';
import { Select } from '@/components/staff/select';
import { Field, inputClass } from '@/components/staff/ui';
import { placeAt } from '@/lib/mapbox-places';
import type { MapPlace } from '@/lib/mapbox-places';
import { barangays, cities, match } from '@/routes/staff/places';

export type SiteAddress = {
    barangay_code: string;
    postal_code: string;
    house_number: string;
    street: string;
    landmark: string;
    latitude: string;
    longitude: string;
    contact_name: string;
    contact_phone: string;
};

export type City = { code: string; name: string; province: string };

type CityPlaces = {
    barangays: { code: string; name: string }[];
    postal_codes: string[];
};

type Matched = CityPlaces & { city: City; barangay_code: string | null };

async function getJson<T>(url: string, signal?: AbortSignal): Promise<T> {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!response.ok) {
        throw new Error('Could not load the places.');
    }

    return (await response.json()) as T;
}

const searchCities = (q: string, signal: AbortSignal) =>
    getJson<City[]>(cities({ query: { q } }).url, signal);

/**
 * The address of the site. The pin fills in the city, barangay and postal
 * code where it can; each one can also be picked by hand.
 */
export function SiteAddressFields({
    value,
    onChange,
    errors,
    initialCity = null,
}: {
    value: SiteAddress;
    /** The city of an address already saved. */
    initialCity?: City | null;
    onChange: (changes: Partial<SiteAddress>) => void;
    errors: Record<string, string | undefined>;
}) {
    const [city, setCity] = useState<City | null>(initialCity);
    const [places, setPlaces] = useState<CityPlaces | null>(null);
    const [notice, setNotice] = useState<string | null>(null);

    const initialCode = initialCity?.code;

    useEffect(() => {
        if (!initialCode) {
            return;
        }

        const request = new AbortController();

        getJson<CityPlaces>(
            barangays({ query: { city: initialCode } }).url,
            request.signal,
        ).then(
            // A city picked meanwhile has its own places.
            (found) => setPlaces((current) => current ?? found),
            () => undefined,
        );

        return () => request.abort();
    }, [initialCode]);

    const pickCity = async (picked: City) => {
        setCity(picked);
        setPlaces(null);
        setNotice(null);
        onChange({ barangay_code: '', postal_code: '' });

        try {
            const found = await getJson<CityPlaces>(
                barangays({ query: { city: picked.code } }).url,
            );
            setPlaces(found);

            if (found.postal_codes.length === 1) {
                onChange({ postal_code: found.postal_codes[0] });
            }
        } catch {
            setNotice(
                'The barangays could not be loaded. Pick the city again.',
            );
        }
    };

    const movePin = async (
        pin: { lat: number; lng: number },
        place: MapPlace | null,
    ) => {
        onChange({
            latitude: pin.lat.toFixed(7),
            longitude: pin.lng.toFixed(7),
        });
        setNotice(null);

        try {
            const found = place ?? (await placeAt(pin.lat, pin.lng));
            const matched = found
                ? await getJson<Matched | null>(
                      match({ query: { names: found.names } }).url,
                  )
                : null;

            if (!found || !matched) {
                setNotice('Pick the city and barangay below.');

                return;
            }

            setCity(matched.city);
            setPlaces(matched);
            onChange({
                barangay_code: matched.barangay_code ?? '',
                postal_code:
                    found.postalCode &&
                    matched.postal_codes.includes(found.postalCode)
                        ? found.postalCode
                        : matched.postal_codes.length === 1
                          ? matched.postal_codes[0]
                          : '',
                ...(found.street ? { street: found.street } : {}),
                ...(found.houseNumber
                    ? { house_number: found.houseNumber }
                    : {}),
            });
            setNotice(
                matched.barangay_code
                    ? 'Filled in from the pin. Check that it is right.'
                    : 'The city is filled in from the pin. Pick the barangay.',
            );
        } catch {
            setNotice('Pick the city and barangay below.');
        }
    };

    const text = (
        name: keyof SiteAddress,
        label: string,
        optional: boolean,
        type = 'text',
    ) => (
        <Field
            id={`address-${name}`}
            label={label}
            optional={optional}
            error={errors[`address.${name}`]}
        >
            <input
                id={`address-${name}`}
                type={type}
                autoComplete="off"
                required={!optional}
                value={value[name]}
                onChange={(event) => onChange({ [name]: event.target.value })}
                aria-invalid={!!errors[`address.${name}`]}
                className={inputClass}
            />
        </Field>
    );

    return (
        <div className="flex flex-col gap-4">
            <PinMap
                pin={
                    value.latitude === ''
                        ? null
                        : {
                              lat: Number(value.latitude),
                              lng: Number(value.longitude),
                          }
                }
                onMove={(pin, place) => void movePin(pin, place)}
            />
            <p role="status" className="text-[13px] font-medium empty:hidden">
                {notice}
            </p>
            <div className="grid gap-4 lg:grid-cols-[2fr_2fr_1fr]">
                <Field id="address-city" label="City or municipality">
                    <SearchBox<City>
                        key={city?.code}
                        id="address-city"
                        placeholder="Type the city"
                        initial={city ? `${city.name}, ${city.province}` : ''}
                        search={searchCities}
                        optionKey={(option) => option.code}
                        optionLabel={(option) =>
                            `${option.name}, ${option.province}`
                        }
                        onPick={(option) => void pickCity(option)}
                        invalid={!!errors['address.barangay_code'] && !city}
                    />
                </Field>
                <Field
                    id="address-barangay"
                    label="Barangay"
                    error={errors['address.barangay_code']}
                >
                    <Select
                        id="address-barangay"
                        required
                        disabled={!places}
                        value={value.barangay_code}
                        onChange={(event) =>
                            onChange({ barangay_code: event.target.value })
                        }
                        aria-invalid={!!errors['address.barangay_code']}
                    >
                        <option value="" disabled>
                            {city
                                ? places
                                    ? 'Pick the barangay'
                                    : 'Loading…'
                                : 'Pick the city first'}
                        </option>
                        {places?.barangays.map((barangay) => (
                            <option key={barangay.code} value={barangay.code}>
                                {barangay.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    id="address-postal"
                    label="Postal code"
                    optional
                    error={errors['address.postal_code']}
                >
                    <input
                        id="address-postal"
                        inputMode="numeric"
                        maxLength={4}
                        list="postal-codes"
                        autoComplete="off"
                        value={value.postal_code}
                        onChange={(event) =>
                            onChange({ postal_code: event.target.value })
                        }
                        className={inputClass}
                    />
                    <datalist id="postal-codes">
                        {places?.postal_codes.map((code) => (
                            <option key={code} value={code} />
                        ))}
                    </datalist>
                </Field>
            </div>
            <div className="grid gap-4 lg:grid-cols-[1fr_2fr_2fr]">
                {text('house_number', 'House or unit', true)}
                {text('street', 'Street', false)}
                {text('landmark', 'Landmark', true)}
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                {text('contact_name', 'Contact person at the site', true)}
                {text('contact_phone', 'Their phone number', true, 'tel')}
            </div>
        </div>
    );
}
