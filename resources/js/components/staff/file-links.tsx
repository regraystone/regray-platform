import { FileText, Image } from 'lucide-react';
import type { ReactNode } from 'react';
import type { PrivateFile } from '@/types/marketing';

/** Files that open in a new tab. `action` adds a button to each one. */
export function FileLinks({
    files,
    action,
}: {
    files: PrivateFile[];
    action?: (file: PrivateFile) => ReactNode;
}) {
    return (
        <ul className="grid gap-2 lg:grid-cols-2">
            {files.map((file) => {
                const Icon = file.is_image ? Image : FileText;

                return (
                    <li
                        key={file.id}
                        className="flex min-w-0 items-center rounded-md bg-neutral-100"
                    >
                        <a
                            href={file.url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="flex min-h-11 min-w-0 flex-1 items-center gap-2.5 rounded-md px-3 text-sm outline-none hover:bg-neutral-200 focus-visible:ring-2 focus-visible:ring-neutral-950"
                        >
                            <Icon
                                aria-hidden={true}
                                className="size-4 shrink-0"
                            />
                            <span className="min-w-0 flex-1 truncate font-medium">
                                {file.name}
                            </span>
                            <span className="shrink-0 text-xs text-quiet">
                                {file.size}
                            </span>
                        </a>
                        {action?.(file)}
                    </li>
                );
            })}
        </ul>
    );
}
