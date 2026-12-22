import { FileText, Image } from 'lucide-react';
import type { ReactNode } from 'react';
import { Panel, staffButton, thClass } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { InquiryDocument, InquiryProgress } from '@/types/sales';

/** Every file of an inquiry, to look at or to save. */
export function InquiryDocuments({
    groups,
}: {
    groups: InquiryProgress['documents'];
}) {
    if (groups.length === 0) {
        return (
            <EmptyInquiryTab title="No files yet">
                Quotations and the client’s files show here.
            </EmptyInquiryTab>
        );
    }

    return groups.map(({ title, files }) => (
        <Panel
            key={title}
            boxed
            title={title}
            aside={`${files.length} ${files.length === 1 ? 'file' : 'files'}`}
        >
            <table className="hidden w-full table-fixed border-collapse lg:table">
                <thead>
                    <tr className="border-b border-neutral-200">
                        <th scope="col" className={cn(thClass, 'w-[34%] pl-5')}>
                            File
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[15%]')}>
                            For
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[16%]')}>
                            Added by
                        </th>
                        <th scope="col" className={cn(thClass, 'w-[11%]')}>
                            Added
                        </th>
                        <th
                            scope="col"
                            className={cn(thClass, 'pr-5 text-right')}
                        >
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-neutral-200">
                    {files.map((file) => (
                        <tr key={file.id}>
                            <th
                                scope="row"
                                className="py-3 pr-3 pl-5 text-left font-normal"
                            >
                                <span className="flex items-center gap-3">
                                    <FileIcon isImage={file.is_image} />
                                    <span className="min-w-0">
                                        <span className="block font-semibold wrap-anywhere">
                                            {file.name}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {file.size}
                                        </span>
                                    </span>
                                </span>
                            </th>
                            <td className="p-3">{file.for}</td>
                            <td className="p-3">{file.by}</td>
                            <td className="p-3">{file.added}</td>
                            <td className="py-3 pr-5 pl-3">
                                <FileButtons
                                    file={file}
                                    className="justify-end gap-1.5"
                                />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <ul className="divide-y divide-dashed divide-neutral-300 px-5 py-2 lg:hidden">
                {files.map((file) => (
                    <li key={file.id} className="py-3">
                        <p className="font-semibold wrap-anywhere">
                            {file.name}
                        </p>
                        <p className="text-[13px] text-quiet">
                            {file.for}. {file.by}, {file.added}, {file.size}
                        </p>
                        <FileButtons
                            file={file}
                            className="mt-2 gap-2 [&>a]:flex-1"
                        />
                    </li>
                ))}
            </ul>
        </Panel>
    ));
}

function FileButtons({
    file,
    className,
}: {
    file: InquiryDocument;
    className?: string;
}) {
    const button = staffButton({ variant: 'outline', size: 'tap' });

    return (
        <div className={cn('flex', className)}>
            <a
                href={file.url}
                target="_blank"
                rel="noopener noreferrer"
                aria-label={`Preview ${file.name}`}
                className={button}
            >
                Preview
            </a>
            <a
                href={file.download_url}
                aria-label={`Download ${file.name}`}
                className={button}
            >
                Download
            </a>
        </div>
    );
}

export function FileIcon({ isImage }: { isImage: boolean }) {
    const Icon = isImage ? Image : FileText;

    return (
        <span
            aria-hidden={true}
            className="grid size-10 shrink-0 place-items-center rounded-md border border-neutral-200"
        >
            <Icon className="size-4" />
        </span>
    );
}

/** A page of an inquiry with nothing on it yet. */
export function EmptyInquiryTab({
    title,
    action,
    children,
}: {
    title: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col items-center gap-1 rounded-md border border-neutral-200 px-6 py-9 text-center">
            <p className="font-semibold">{title}</p>
            <p className="text-quiet">{children}</p>
            {action && <div className="mt-2.5">{action}</div>}
        </div>
    );
}
