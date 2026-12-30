import { Paperclip, X } from 'lucide-react';
import { useId, useState } from 'react';
import { FieldError, staffButton } from '@/components/staff/ui';
import { MB, useUploadLimits } from '@/hooks/use-upload-limits';
import type { UploadLimits } from '@/hooks/use-upload-limits';

export const FILE_TYPES = '.pdf,.png,.jpg,.jpeg';

/** What is wrong with the files picked, checked before they are sent. */
export function fileProblem(
    files: File[],
    limits: UploadLimits,
): string | null {
    if (files.length > limits.files) {
        return `Add up to ${limits.files} files.`;
    }

    const wrong = files.find((file) => !/\.(pdf|png|jpe?g)$/i.test(file.name));

    if (wrong) {
        return `${wrong.name} is not a PDF, PNG or JPG.`;
    }

    const large = files.find((file) => file.size > limits.file_mb * MB);

    return large ? `${large.name} is over ${limits.file_mb} MB.` : null;
}

export function FilePicker({
    files,
    onChange,
    error,
    others = 0,
}: {
    files: File[];
    /** How many are picked on the rest of the form, which is saved at once. */
    others?: number;
    onChange: (files: File[]) => void;
    error?: string;
}) {
    const id = useId();
    const limits = useUploadLimits();
    const [problem, setProblem] = useState<string | null>(null);

    return (
        <div className="flex flex-col gap-2">
            {files.length > 0 && (
                <ul className="flex flex-col gap-1.5">
                    {files.map((file, index) => (
                        <li
                            key={`${file.name}-${index}`}
                            className="flex items-center gap-2 rounded-md bg-neutral-100 py-1 pr-1 pl-3 text-sm"
                        >
                            <Paperclip
                                aria-hidden={true}
                                className="size-4 shrink-0"
                            />
                            <span className="min-w-0 flex-1 truncate">
                                {file.name}
                            </span>
                            <button
                                type="button"
                                aria-label={`Remove ${file.name}`}
                                onClick={() =>
                                    onChange(
                                        files.filter((_, at) => at !== index),
                                    )
                                }
                                className="grid size-9 cursor-pointer place-items-center rounded-md hover:bg-neutral-200"
                            >
                                <X aria-hidden={true} className="size-4" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex flex-wrap items-center gap-3">
                <label
                    htmlFor={id}
                    className={staffButton({
                        variant: 'outline',
                        size: 'tap',
                        className:
                            'focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2',
                    })}
                >
                    <Paperclip aria-hidden={true} className="size-4" />
                    Add files
                    <input
                        id={id}
                        type="file"
                        multiple
                        accept={FILE_TYPES}
                        className="sr-only"
                        onChange={(event) => {
                            const next = [
                                ...files,
                                ...Array.from(event.target.files ?? []),
                            ];
                            const wrong =
                                next.length + others > limits.at_once
                                    ? `Only ${limits.at_once} new files can be saved at once. Save these first, then add the rest.`
                                    : fileProblem(next, limits);
                            setProblem(wrong);

                            if (!wrong) {
                                onChange(next);
                            }

                            // So the same file can be picked again.
                            event.target.value = '';
                        }}
                    />
                </label>
                <p className="text-[13px] text-quiet">
                    Drawings or photos. PDF, PNG or JPG, up to {limits.file_mb}{' '}
                    MB each.
                </p>
            </div>
            <FieldError message={problem ?? error} />
        </div>
    );
}
