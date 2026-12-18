import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Lightbox } from '@/components/public/lightbox';
import { cn } from '@/lib/utils';

/**
 * Photos side by side that snap one at a time: swipe them, use the arrows
 * or the dots, and open one full screen.
 */
export function PhotoCarousel({
    name,
    images,
}: {
    name: string;
    images: string[];
}) {
    const track = useRef<HTMLDivElement>(null);
    const [slide, setSlide] = useState(0);
    const [zoom, setZoom] = useState<number | null>(null);
    const count = images.length;

    useEffect(() => {
        const element = track.current;

        if (!element) {
            return;
        }

        const onScroll = () =>
            setSlide(Math.round(element.scrollLeft / element.clientWidth));

        element.addEventListener('scroll', onScroll, { passive: true });

        return () => element.removeEventListener('scroll', onScroll);
    }, []);

    const go = (index: number) => {
        const element = track.current;

        if (element) {
            const target = (index + count) % count;
            element.scrollTo({
                left: target * element.clientWidth,
                behavior: 'smooth',
            });
        }
    };

    if (count === 0) {
        return null;
    }

    return (
        <div className="relative overflow-hidden rounded-md bg-background">
            <div
                ref={track}
                role="region"
                aria-label={`${name} gallery`}
                tabIndex={0}
                onKeyDown={(event) => {
                    if (event.key === 'ArrowRight') {
                        event.preventDefault();
                        go(slide + 1);
                    }

                    if (event.key === 'ArrowLeft') {
                        event.preventDefault();
                        go(slide - 1);
                    }
                }}
                className="flex touch-pan-y snap-x snap-mandatory [scrollbar-width:none] overflow-x-auto overscroll-x-contain rounded-md focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none [&::-webkit-scrollbar]:hidden"
            >
                {images.map((src, index) => (
                    <div
                        key={src}
                        className="aspect-3/4 w-full shrink-0 snap-center lg:aspect-[16/9]"
                    >
                        <button
                            type="button"
                            onClick={() => setZoom(index)}
                            aria-label={`${name}, photo ${index + 1}. Show it large`}
                            className="block size-full cursor-zoom-in overflow-hidden rounded-md p-0 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none focus-visible:ring-inset"
                        >
                            <img
                                alt={`${name} - Image ${index + 1}`}
                                draggable={false}
                                loading={index === 0 ? undefined : 'lazy'}
                                className="size-full object-cover"
                                src={src}
                            />
                        </button>
                    </div>
                ))}
            </div>
            {count > 1 && (
                <>
                    <button
                        type="button"
                        onClick={() => go(slide - 1)}
                        aria-label="Previous photo"
                        className="absolute inset-y-0 left-2 z-10 my-auto flex size-10 cursor-pointer items-center justify-center rounded-md text-white/80 transition hover:text-white sm:left-4"
                    >
                        <ChevronLeft
                            className="size-8 drop-shadow-md"
                            aria-hidden
                        />
                    </button>
                    <button
                        type="button"
                        onClick={() => go(slide + 1)}
                        aria-label="Next photo"
                        className="absolute inset-y-0 right-2 z-10 my-auto flex size-10 cursor-pointer items-center justify-center rounded-md text-white/80 transition hover:text-white sm:right-4"
                    >
                        <ChevronRight
                            className="size-8 drop-shadow-md"
                            aria-hidden
                        />
                    </button>
                    <div
                        role="tablist"
                        aria-label={`${name} gallery pagination`}
                        className="absolute bottom-3 left-1/2 flex -translate-x-1/2 items-center justify-center gap-2"
                    >
                        {images.map((src, index) => (
                            <button
                                key={src}
                                type="button"
                                role="tab"
                                aria-selected={index === slide}
                                aria-label={`${name} gallery, slide ${index + 1} of ${count}`}
                                onClick={() => go(index)}
                                className={cn(
                                    'size-2.5 cursor-pointer rounded-full transition-opacity hover:opacity-70',
                                    index === slide
                                        ? 'bg-primary'
                                        : 'bg-on-image/50',
                                )}
                            />
                        ))}
                    </div>
                </>
            )}
            <Lightbox
                photos={images.map((src, index) => ({
                    src,
                    alt: `${name} - Image ${index + 1}`,
                }))}
                index={zoom}
                onIndexChange={(index) => {
                    setZoom(index);

                    if (index !== null) {
                        go(index);
                    }
                }}
            />
        </div>
    );
}
