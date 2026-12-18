import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

/** The showroom, at the corner of Chino Roces Avenue and Yakal Street, Makati. */
export const showroomLocation: [number, number] = [121.01126, 14.5617];

export const showroomDirections =
    'https://www.google.com/maps/dir/?api=1&destination=14.5617,121.01126';

const mapLabel =
    'Map: Calcan Building, 1195 Chino Roces Avenue, corner Yakal Street, Makati City';

const token = import.meta.env.VITE_MAPBOX_PUBLIC_TOKEN ?? '';

/**
 * A Mapbox map of the showroom with a pin on it. The map library loads only
 * when the map comes near the screen, so pages stay light. Scrolling the page
 * over the map scrolls the page; two fingers or Ctrl moves the map. Without a
 * token, or if the map cannot load, the box links to directions instead.
 */
export function ShowroomMap({ className }: { className?: string }) {
    const box = useRef<HTMLDivElement>(null);
    const [failed, setFailed] = useState(token === '');

    useEffect(() => {
        const element = box.current;

        if (!element || token === '') {
            return;
        }

        let map: { remove: () => void } | null = null;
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

                mapboxgl.accessToken = token;

                const created = new mapboxgl.Map({
                    container: element,
                    style: 'mapbox://styles/mapbox/light-v11',
                    center: showroomLocation,
                    zoom: 15.5,
                    cooperativeGestures: true,
                    attributionControl: true,
                });

                // Mapbox makes the map a region labelled "Map"; name the place.
                created.getCanvas().setAttribute('aria-label', mapLabel);
                created.addControl(
                    new mapboxgl.NavigationControl({ showCompass: false }),
                    'top-right',
                );
                new mapboxgl.Marker({ color: '#1c1a17' })
                    .setLngLat(showroomLocation)
                    .addTo(created);
                created.on('error', (event) => {
                    // A wrong or limited token: show the link instead.
                    if (/401|403|token/i.test(String(event.error?.message))) {
                        setFailed(true);
                    }
                });

                map = created;
            } catch {
                setFailed(true);
            }
        };

        const watcher = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    watcher.disconnect();
                    void load();
                }
            },
            { rootMargin: '400px' },
        );

        watcher.observe(element);

        return () => {
            cancelled = true;
            watcher.disconnect();
            map?.remove();
        };
    }, []);

    if (failed) {
        return (
            <a
                href={showroomDirections}
                target="_blank"
                rel="noopener noreferrer"
                className={cn(
                    'flex flex-col items-center justify-center gap-2 rounded-md border border-border bg-muted p-6 text-center transition-colors hover:border-foreground',
                    className,
                )}
            >
                <span className="font-display text-xl font-light">
                    Calcan Building, 1195 Chino Roces Avenue
                </span>
                <span className="text-muted-foreground">
                    Corner Yakal Street, Makati City
                </span>
                <span className="mt-2 border-b border-current pb-1 font-medium">
                    Open the map ↗
                    <span className="sr-only"> (opens in a new tab)</span>
                </span>
            </a>
        );
    }

    return (
        <div
            ref={box}
            data-showroom-map
            className={cn('overflow-hidden rounded-md bg-muted', className)}
        />
    );
}
