import { Paperclip, X } from 'lucide-react';
import { useId, useState } from 'react';
import { FILE_TYPES, fileProblem } from '@/components/staff/file-picker';
import { FieldError, staffButton } from '@/components/staff/ui';
import { useUploadLimits } from '@/hooks/use-upload-limits';
import { cn } from '@/lib/utils';

/** Picks one file, such as a receipt. */
export function FileField({
    label,
    file,
    onChange,
    error,
    disabled = false,
    className,
}: {
    label: string;
    file: File | null;
    onChange: (file: File | null) => void;
    error?: string;
    disabled?: boolean;
    className?: string;
}) {
    const id = useId();
    const limits = useUploadLimits();
    const [problem, setProblem] = useState<string | null>(null);

    return (
        <div className={cn('flex min-w-0 flex-col gap-1.5', className)}>
            {file ? (
                <p className="flex items-center gap-2 rounded-md bg-neutral-100 py-0.5 pr-0.5 pl-3 text-sm">
                    <Paperclip aria-hidden={true} className="size-4 shrink-0" />
                    <span className="min-w-0 flex-1 truncate">{file.name}</span>
                    <button
                        type="button"
                        aria-label={`Remove ${file.name}`}
                        onClick={() => onChange(null)}
                        className="grid size-10 shrink-0 cursor-pointer place-items-center rounded-md hover:bg-neutral-200"
                    >
                        <X aria-hidden={true} className="size-4" />
                    </button>
                </p>
            ) : (
                <label
                    htmlFor={id}
                    aria-disabled={disabled}
                    className={staffButton({
                        variant: 'outline',
                        size: 'tap',
                        className:
                            'focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2',
                    })}
                >
                    <Paperclip aria-hidden={true} className="size-4" />
                    {label}
                    <input
                        id={id}
                        type="file"
                        accept={FILE_TYPES}
                        disabled={disabled}
                        className="sr-only"
                        onChange={(event) => {
                            const picked = event.target.files?.[0];
                            // So the same file can be picked again.
                            event.target.value = '';

                            if (!picked) {
                                return;
                            }

                            const wrong = fileProblem([picked], limits);
                            setProblem(wrong);

                            if (!wrong) {
                                onChange(picked);
                            }
                        }}
                    />
                </label>
            )}
            <FieldError message={problem ?? error} />
        </div>
    );
}
