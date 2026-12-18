import { Maximize2 } from 'lucide-react';
import { useState } from 'react';
import { Lightbox } from '@/components/public/lightbox';
import { cn } from '@/lib/utils';

/**
 * A product's photos: a large one that opens full screen, and a row of
 * thumbnails to switch between them.
 */
export function ProductGallery({
    name,
    alt,
    images,
    aspect = 'aspect-4/5',
}: {
    name: string;
    alt: string;
    images: string[];
    aspect?: string;
}) {
    const [photo, setPhoto] = useState(0);
    const [zoom, setZoom] = useState<number | null>(null);
    const photos = images.map((src, index) => ({
        src,
        alt: index === 0 ? alt : `${alt}, photo ${index + 1}`,
    }));

    return (
        <div className="flex flex-col gap-3 md:sticky md:top-24">
            <button
                type="button"
                onClick={() => images.length && setZoom(photo)}
                aria-label={`See ${name} larger`}
                className={cn(
                    'group relative mx-auto block w-full max-w-md cursor-zoom-in overflow-hidden bg-muted md:max-w-none lg:max-w-[32rem]',
                    aspect,
                )}
            >
                {photos[photo] && (
                    <img
                        key={photos[photo].src}
                        alt={photos[photo].alt}
                        src={photos[photo].src}
                        fetchPriority="high"
                        className="size-full object-cover transition-transform duration-500 group-hover:scale-[1.02] motion-reduce:transition-none"
                    />
                )}
                <span className="absolute right-3 bottom-3 flex size-9 items-center justify-center bg-background/90 text-foreground opacity-80 transition-opacity group-hover:opacity-100">
                    <Maximize2 className="size-4" aria-hidden />
                </span>
            </button>
            {images.length > 1 && (
                <div className="grid grid-cols-5 gap-2">
                    {images.map((src, index) => (
                        <button
                            key={src}
                            type="button"
                            onClick={() => setPhoto(index)}
                            aria-label={`Show photo ${index + 1}`}
                            aria-pressed={index === photo}
                            className={cn(
                                'aspect-square cursor-pointer overflow-hidden border',
                                index === photo
                                    ? 'border-foreground'
                                    : 'border-border',
                            )}
                        >
                            <img
                                alt=""
                                loading="lazy"
                                className="size-full object-cover"
                                src={src}
                            />
                        </button>
                    ))}
                </div>
            )}
            <Lightbox
                photos={photos}
                index={zoom}
                onIndexChange={(index) => {
                    setZoom(index);

                    if (index !== null) {
                        setPhoto(index);
                    }
                }}
            />
        </div>
    );
}
