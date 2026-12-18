import { useState } from 'react';
import type { WorkPhoto } from '@/components/public/regray-stone-work';
import { workRows } from '@/components/public/regray-stone-work';
import { Lightbox } from '@/components/public/lightbox';

const durations = ['115s', '110s'];

/**
 * Two rows of Regray Stone's work that drift sideways, the second one the
 * other way. Hovering or focusing a row stops it; a photo opens large.
 */
export function WorkGallery() {
    const photos = workRows.flat();
    const [open, setOpen] = useState<number | null>(null);

    let offset = 0;

    return (
        <>
            <div
                role="group"
                aria-label="Regray Stone's work"
                className="flex flex-col gap-3 sm:gap-4"
            >
                {workRows.map((row, rowIndex) => {
                    const start = offset;
                    offset += row.length;

                    return (
                        <div
                            key={rowIndex}
                            className="overflow-hidden motion-reduce:overflow-x-auto motion-reduce:px-4 motion-reduce:sm:px-8"
                        >
                            <ul
                                className={`flex w-max marquee focus-within:[animation-play-state:paused] hover:[animation-play-state:paused] ${rowIndex % 2 ? '[animation-direction:reverse]' : ''}`}
                                style={
                                    {
                                        '--marquee-duration':
                                            durations[rowIndex % 2],
                                    } as React.CSSProperties
                                }
                            >
                                {row.map((photo, index) => (
                                    <Tile
                                        key={photo.src}
                                        photo={photo}
                                        onOpen={() => setOpen(start + index)}
                                    />
                                ))}
                                {/* The copy that makes the loop seamless. */}
                                {row.map((photo, index) => (
                                    <Tile
                                        key={`${photo.src}-copy`}
                                        photo={photo}
                                        copy
                                        onOpen={() => setOpen(start + index)}
                                    />
                                ))}
                            </ul>
                        </div>
                    );
                })}
            </div>
            <Lightbox
                photos={photos.map((photo) => ({
                    src: photo.src,
                    alt: photo.description,
                    caption: `${photo.label}: ${photo.description}`,
                }))}
                index={open}
                onIndexChange={setOpen}
            />
        </>
    );
}

function Tile({
    photo,
    copy = false,
    onOpen,
}: {
    photo: WorkPhoto;
    copy?: boolean;
    onOpen: () => void;
}) {
    return (
        <li
            aria-hidden={copy || undefined}
            className={`shrink-0 pr-3 sm:pr-4 ${copy ? 'motion-reduce:hidden' : ''}`}
        >
            <button
                type="button"
                tabIndex={copy ? -1 : undefined}
                onClick={onOpen}
                aria-label={
                    copy
                        ? undefined
                        : `${photo.label}: ${photo.description}. Show it large`
                }
                className="group relative block h-[clamp(20rem,38vw,32rem)] cursor-zoom-in overflow-hidden rounded-md bg-white/5 focus-visible:ring-[3px] focus-visible:ring-white/70 focus-visible:outline-none"
                style={{ aspectRatio: `${photo.width} / ${photo.height}` }}
            >
                <img
                    alt=""
                    loading="lazy"
                    width={photo.width}
                    height={photo.height}
                    className="size-full object-cover transition-transform duration-1600 ease-[cubic-bezier(.2,.7,.2,1)] group-hover:scale-[1.03] motion-reduce:transition-none"
                    src={photo.src}
                />
                <span className="absolute bottom-2.5 left-2.5 rounded-sm bg-black/55 px-2 py-1 text-xs font-medium tracking-[0.04em] text-white backdrop-blur-sm">
                    {photo.label}
                </span>
            </button>
        </li>
    );
}
