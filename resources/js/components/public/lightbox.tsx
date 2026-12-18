import * as DialogPrimitive from '@radix-ui/react-dialog';
import { ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useEffect, useRef } from 'react';

export type LightboxPhoto = {
    src: string;
    alt: string;
    caption?: string;
};

/**
 * One photo at a time over a dark screen, with previous and next buttons
 * and the arrow keys. `index` null closes it.
 */
export function Lightbox({
    photos,
    index,
    onIndexChange,
    label = 'Photo',
}: {
    photos: LightboxPhoto[];
    index: number | null;
    onIndexChange: (index: number | null) => void;
    label?: string;
}) {
    const open = index !== null;
    // The photo that opened it gets the focus back when it closes.
    const opener = useRef<HTMLElement | null>(null);

    const photo = open ? photos[index] : null;
    const count = photos.length;

    const step = (by: number) => {
        if (index !== null) {
            onIndexChange((index + by + count) % count);
        }
    };

    useEffect(() => {
        if (!open || count < 2) {
            return;
        }

        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'ArrowRight') {
                onIndexChange(((index ?? 0) + 1) % count);
            }

            if (event.key === 'ArrowLeft') {
                onIndexChange(((index ?? 0) - 1 + count) % count);
            }
        };

        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [open, index, count, onIndexChange]);

    return (
        <DialogPrimitive.Root
            open={open}
            onOpenChange={(next) => !next && onIndexChange(null)}
        >
            <DialogPrimitive.Portal>
                <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-black/80 data-[state=open]:animate-rg-in" />
                <DialogPrimitive.Content
                    aria-describedby={undefined}
                    onOpenAutoFocus={() => {
                        opener.current =
                            document.activeElement as HTMLElement | null;
                    }}
                    onCloseAutoFocus={(event) => {
                        event.preventDefault();
                        opener.current?.focus();
                        opener.current = null;
                    }}
                    className="fixed inset-0 z-50 flex flex-col text-white outline-none"
                >
                    <div className="flex items-center justify-between gap-4 px-4 py-3 sm:px-6">
                        <DialogPrimitive.Title className="text-sm tracking-[0.04em] text-white/80">
                            {label} {index !== null ? index + 1 : 0} of {count}
                        </DialogPrimitive.Title>
                        <DialogPrimitive.Close
                            className="grid size-11 place-items-center rounded-full transition-colors hover:bg-white/10"
                            aria-label="Close"
                        >
                            <X className="size-6" aria-hidden />
                        </DialogPrimitive.Close>
                    </div>
                    {photo && (
                        <figure className="flex min-h-0 flex-1 flex-col items-center justify-center gap-4 px-4 pb-6 sm:px-20">
                            <img
                                key={photo.src}
                                src={photo.src}
                                alt={photo.alt}
                                className="max-h-full min-h-0 max-w-full animate-rg-in rounded-md object-contain"
                            />
                            {photo.caption && (
                                <figcaption className="max-w-2xl text-center text-[0.9375rem] leading-relaxed text-white/85">
                                    {photo.caption}
                                </figcaption>
                            )}
                        </figure>
                    )}
                    {count > 1 && (
                        <>
                            <button
                                type="button"
                                onClick={() => step(-1)}
                                aria-label="Previous photo"
                                className="absolute top-1/2 left-2 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-black/40 transition-colors hover:bg-white/15 sm:left-5"
                            >
                                <ChevronLeft className="size-6" aria-hidden />
                            </button>
                            <button
                                type="button"
                                onClick={() => step(1)}
                                aria-label="Next photo"
                                className="absolute top-1/2 right-2 grid size-12 -translate-y-1/2 place-items-center rounded-full bg-black/40 transition-colors hover:bg-white/15 sm:right-5"
                            >
                                <ChevronRight className="size-6" aria-hidden />
                            </button>
                        </>
                    )}
                </DialogPrimitive.Content>
            </DialogPrimitive.Portal>
        </DialogPrimitive.Root>
    );
}
