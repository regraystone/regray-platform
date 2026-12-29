import { ImagePlus, Star, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { FieldError, labelClass } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { StockPhoto } from '@/types/supply';

// PHP drops files past its max_file_uploads, which is 20 unless changed.
const MAX_NEW = 20;
const MAX_BYTES = 10 * 1024 * 1024;
// The same as StockPhotos::MOST_BYTES. Photos that are saved already are not sent again.
const MAX_TOTAL_BYTES = 60 * 1024 * 1024;

type Photo = {
    /** "k12" for photo 12, which is saved already. */
    key: string;
    url: string;
    id?: number;
    file?: File;
};

/** The photos of a form, and the key of the main one. */
export type PickedPhotos = { items: Photo[]; main: string };

export const noPhotos: PickedPhotos = { items: [], main: '' };

/** What a form starts with: the photos that are saved, the main one first. */
export const savedPhotos = (photos: StockPhoto[]): PickedPhotos => ({
    items: photos.map(({ id, url }) => ({ key: `k${id}`, id, url })),
    main: photos.length > 0 ? `k${photos[0].id}` : '',
});

/** What the server gets: the new files, the ids that stay, and which one is main. */
export function photoFields({ items, main }: PickedPhotos) {
    const added = items.filter((photo) => photo.file !== undefined);
    const index = added.findIndex((photo) => photo.key === main);

    return {
        photos: added.map((photo) => photo.file as File),
        keep: items.flatMap((photo) => photo.id ?? []),
        main: index >= 0 ? `n${index}` : main,
    };
}

/** The first error about the photos, as a whole or one of them. */
export const photoError = (errors: Record<string, string | undefined>) =>
    errors[
        Object.keys(errors).find((key) => /^(photos|keep|main)\b/.test(key)) ??
            ''
    ];

/** Why a file cannot be used, or null. */
function problemOf(file: File): string | null {
    if (/\.hei[cf]$/i.test(file.name)) {
        return `${file.name} is an iPhone photo (HEIC). Save it as a JPG first.`;
    }

    if (!/\.(png|jpe?g|webp)$/i.test(file.name)) {
        return `${file.name} is not a PNG, JPG or WebP.`;
    }

    return file.size > MAX_BYTES ? `${file.name} is over 10 MB.` : null;
}

/** One photo or more. The one with the star shows first everywhere. */
export function PhotosField({
    value,
    onChange,
    error,
    max = 12,
    main: mainWord = 'main',
    stacked = false,
}: {
    value: PickedPhotos;
    onChange: (value: PickedPhotos) => void;
    error?: string;
    /** The most it holds. The server checks the same number. */
    max?: number;
    /** What the page calls the photo with the star. */
    main?: 'main' | 'cover';
    /** The large photo stays above the others, for half a window. */
    stacked?: boolean;
}) {
    const name = useId();
    const [problems, setProblems] = useState<string[]>([]);
    const previews = useRef(new Set<string>());
    const { items, main } = value;
    const shown = items.find((photo) => photo.key === main);

    // The previews of photos that were removed or sent are let go.
    useEffect(() => {
        previews.current.forEach((url) => {
            if (!items.some((photo) => photo.url === url)) {
                URL.revokeObjectURL(url);
                previews.current.delete(url);
            }
        });
    }, [items]);
    useEffect(() => {
        const made = previews.current;

        return () => made.forEach((url) => URL.revokeObjectURL(url));
    }, []);

    const add = (files: File[]) => {
        const good = files.filter((file) => problemOf(file) === null);
        const room = max - items.length;
        let total = items.reduce(
            (sum, photo) => sum + (photo.file?.size ?? 0),
            0,
        );
        const count = items.filter((photo) => photo.file).length;
        const isOver = good.length > room;
        const isMany = count + Math.min(good.length, room) > MAX_NEW;
        const tried = good.slice(0, Math.min(room, MAX_NEW - count));
        const fitting = tried.filter((file) => {
            const fits = total + file.size <= MAX_TOTAL_BYTES;
            total += fits ? file.size : 0;

            return fits;
        });
        const added = fitting.map((file): Photo => {
            const url = URL.createObjectURL(file);
            previews.current.add(url);

            return { key: url, url, file };
        });

        setProblems([
            ...files.flatMap((file) => problemOf(file) ?? []),
            ...(isOver
                ? [`Only ${max} photos fit. The rest were left out.`]
                : []),
            ...(isMany
                ? [
                      `Only ${MAX_NEW} new photos can be saved at once. Save these first, then add the rest.`,
                  ]
                : []),
            ...(fitting.length < tried.length
                ? [
                      'New photos can be up to 60 MB together. Those that did not fit were left out. Save these first, or add smaller ones.',
                  ]
                : []),
        ]);

        if (added.length > 0) {
            onChange({
                items: [...items, ...added],
                main: main || added[0].key,
            });
        }
    };
    const remove = (key: string) => {
        const rest = items.filter((photo) => photo.key !== key);
        setProblems([]);
        onChange({
            items: rest,
            main: main === key ? (rest[0]?.key ?? '') : main,
        });
    };
    const input = (
        <input
            type="file"
            multiple
            accept="image/png,image/jpeg,image/webp"
            aria-label="Add photos"
            onChange={(event) => {
                add([...(event.target.files ?? [])]);
                // The same file can be picked again after it was removed.
                event.target.value = '';
            }}
            className="sr-only"
        />
    );
    const addClass =
        'relative flex cursor-pointer flex-col items-center justify-center gap-1 rounded-md border border-dashed border-neutral-300 bg-white text-[13px] leading-4 font-semibold hover:border-neutral-900 has-focus-visible:ring-2 has-focus-visible:ring-neutral-950 has-focus-visible:ring-offset-2';

    return (
        <fieldset className="min-w-0">
            <legend className={labelClass}>Photos</legend>
            <p className="mt-1 mb-2 text-[13px] text-quiet">
                {items.length === 0 ? (
                    `Add at least 1, up to ${max}. With more than one, you choose the ${mainWord} photo.`
                ) : (
                    <>
                        <span className="sm:hidden">Tap</span>
                        <span className="max-sm:hidden">Click</span> a photo to
                        make it the {mainWord} photo. It shows first everywhere.
                    </>
                )}
            </p>
            {items.length === 0 ? (
                <label className={cn(addClass, 'h-26 text-sm')}>
                    {input}
                    <ImagePlus
                        aria-hidden={true}
                        className="size-5 text-quiet"
                    />
                    Add photos
                </label>
            ) : (
                <div
                    className={cn(
                        'grid gap-2.5',
                        !stacked &&
                            'sm:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] sm:gap-3.5',
                    )}
                >
                    <div className="relative h-50 overflow-hidden rounded-md bg-neutral-100 sm:h-54">
                        <img
                            src={shown?.url}
                            alt={mainWord === 'main' ? 'Main' : 'Cover'}
                            className="size-full object-cover"
                        />
                        <span className="absolute bottom-2.5 left-2.5 inline-flex items-center gap-1.5 rounded-md bg-neutral-900 px-2.5 py-1 text-xs font-semibold text-neutral-50">
                            <Star
                                aria-hidden={true}
                                className="size-3.5 fill-current"
                            />
                            {mainWord === 'main' ? 'Main' : 'Cover'} photo
                        </span>
                    </div>
                    <div className="min-w-0">
                        <div className="grid grid-cols-3 gap-2.5">
                            {items.map((photo, index) => {
                                const isMain = photo.key === main;

                                return (
                                    <div
                                        key={photo.key}
                                        className="relative min-w-0"
                                    >
                                        <label
                                            title={
                                                isMain
                                                    ? `The ${mainWord} photo`
                                                    : `Make this the ${mainWord} photo`
                                            }
                                            className={cn(
                                                'relative block h-21 cursor-pointer overflow-hidden rounded-md bg-neutral-100 has-focus-visible:outline-2 has-focus-visible:outline-offset-3 has-focus-visible:outline-blue-600',
                                                isMain
                                                    ? 'ring-2 ring-neutral-900'
                                                    : 'ring-1 ring-neutral-200',
                                            )}
                                        >
                                            <input
                                                type="radio"
                                                name={name}
                                                checked={isMain}
                                                onChange={() =>
                                                    onChange({
                                                        items,
                                                        main: photo.key,
                                                    })
                                                }
                                                aria-label={`Photo ${index + 1} as the ${mainWord} photo`}
                                                className="sr-only"
                                            />
                                            <img
                                                src={photo.url}
                                                alt=""
                                                className="size-full object-cover"
                                            />
                                            <span
                                                className={cn(
                                                    'absolute bottom-1.5 left-1.5 grid size-6 place-items-center rounded-full shadow-sm',
                                                    isMain
                                                        ? 'bg-neutral-900 text-neutral-50'
                                                        : 'bg-white',
                                                )}
                                            >
                                                <Star
                                                    aria-hidden={true}
                                                    className={cn(
                                                        'size-3.5',
                                                        isMain &&
                                                            'fill-current',
                                                    )}
                                                />
                                            </span>
                                        </label>
                                        <button
                                            type="button"
                                            aria-label={`Remove photo ${index + 1}`}
                                            onClick={() => remove(photo.key)}
                                            className="group absolute top-0 right-0 grid size-11 cursor-pointer items-start justify-items-end p-1.5 outline-none"
                                        >
                                            <span className="grid size-[22px] place-items-center rounded-full bg-white shadow-sm group-hover:bg-neutral-200 group-focus-visible:ring-2 group-focus-visible:ring-blue-600">
                                                <X
                                                    aria-hidden={true}
                                                    className="size-3"
                                                />
                                            </span>
                                        </button>
                                    </div>
                                );
                            })}
                            {items.length < max && (
                                <label className={cn(addClass, 'h-21')}>
                                    {input}
                                    <ImagePlus
                                        aria-hidden={true}
                                        className="size-[18px] text-quiet"
                                    />
                                    Add
                                </label>
                            )}
                        </div>
                        <p className="mt-2 text-[13px] text-quiet">
                            {items.length} of {max} photos
                        </p>
                    </div>
                </div>
            )}
            <div className="mt-2 flex flex-col gap-1 empty:hidden">
                {problems.map((problem) => (
                    <FieldError key={problem} message={problem} />
                ))}
                <FieldError message={error} />
            </div>
        </fieldset>
    );
}
