import type { Map as MapboxMap, Marker } from 'mapbox-gl';
import { useEffect, useRef, useState } from 'react';
import { SearchBox } from '@/components/staff/search-box';
import { mapboxToken, PH_BOUNDS, searchMap } from '@/lib/mapbox-places';
import type { MapPlace } from '@/lib/mapbox-places';

type Pin = { lat: number; lng: number };

/** Makati, where the map opens before there is a pin. */
const START: [number, number] = [121.0244, 14.5547];

/**
 * A map to put a pin on: search for a place, click the map, or drag the pin.
 * Shows nothing when the map cannot load, since the fields are enough.
 */
export function PinMap({
    pin,
    onMove,
}: {
    pin: Pin | null;
    /** `place` is the search result the pin went to, if it came from one. */
    onMove: (pin: Pin, place: MapPlace | null) => void;
}) {
    const box = useRef<HTMLDivElement>(null);
    const map = useRef<MapboxMap | null>(null);
    const marker = useRef<Marker | null>(null);
    const move = useRef(onMove);
    const [failed, setFailed] = useState(mapboxToken === '');

    useEffect(() => {
        move.current = onMove;
    }, [onMove]);

    useEffect(() => {
        const element = box.current;

        if (!element || mapboxToken === '') {
            return;
        }

        let cancelled = false;

        const load = async () => {
            try {
                const [{ default: mapboxgl }] = await Promise.all([
                    import('mapbox-gl'),
                    import('mapbox-gl/dist/mapbox-gl.css'),
                ]);

                if (cancelled) {
                    return;
                }

                mapboxgl.accessToken = mapboxToken;

                const created = new mapboxgl.Map({
                    container: element,
                    style: 'mapbox://styles/mapbox/streets-v12',
                    center: START,
                    zoom: 10,
                    maxBounds: [
                        [PH_BOUNDS[0] - 1, PH_BOUNDS[1] - 1],
                        [PH_BOUNDS[2] + 1, PH_BOUNDS[3] + 1],
                    ],
                    cooperativeGestures: true,
                });
                const point = new mapboxgl.Marker({
                    draggable: true,
                    color: '#171717',
                });

                created
                    .getCanvas()
                    .setAttribute(
                        'aria-label',
                        'Map. Click it, or drag the pin, to where the site is.',
                    );
                created.addControl(
                    new mapboxgl.NavigationControl({ showCompass: false }),
                    'top-right',
                );
                created.on('click', ({ lngLat }) => {
                    point.setLngLat(lngLat).addTo(created);
                    move.current({ lat: lngLat.lat, lng: lngLat.lng }, null);
                });
                created.on('error', (event) => {
                    // A wrong or limited token.
                    if (/401|403|token/i.test(String(event.error?.message))) {
                        setFailed(true);
                    }
                });
                point.on('dragend', () => {
                    const { lat, lng } = point.getLngLat();
                    move.current({ lat, lng }, null);
                });

                map.current = created;
                marker.current = point;
            } catch {
                setFailed(true);
            }
        };

        void load();

        return () => {
            cancelled = true;
            map.current?.remove();
            map.current = null;
            marker.current = null;
        };
    }, []);

    if (failed) {
        return (
            <p className="text-[13px] text-quiet">
                The map is not available. Fill in the address below instead.
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-2">
            <SearchBox<MapPlace>
                id="map-search"
                label="Search the map"
                placeholder="Search a place, street or landmark"
                search={searchMap}
                minLength={3}
                optionKey={(place) => place.id}
                optionLabel={(place) => place.label}
                onPick={(place) => {
                    const spot = { lat: place.lat, lng: place.lng };

                    if (map.current) {
                        marker.current?.setLngLat(spot).addTo(map.current);
                        map.current.flyTo({ center: spot, zoom: 16 });
                    }

                    onMove(spot, place);
                }}
            />
            <div
                ref={box}
                className="h-64 w-full overflow-hidden rounded-md border border-neutral-200 lg:h-72"
            />
            <p className="text-[13px] text-quiet">
                {pin
                    ? 'Drag the pin to the exact spot.'
                    : 'Search, or click the map to put a pin on the site.'}
            </p>
        </div>
    );
}
