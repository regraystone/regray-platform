import { Details } from '@/components/staff/details';
import { FileIcon } from '@/components/staff/inquiry-documents';
import { Swatch } from '@/components/staff/inquiry-overview';
import { Panel, staffButton } from '@/components/staff/ui';
import type { InquiryDetail } from '@/types/inquiry';
import type { InquiryDocument } from '@/types/sales';

const captionClass =
    'text-[11px] leading-4 font-bold tracking-[0.14em] text-quiet uppercase';

/** Everything the client asked for, one box for each project. */
export function InquiryProjects({
    projects,
    files,
}: {
    projects: InquiryDetail['projects'];
    files: InquiryDocument[];
}) {
    return projects.map((project, index) => {
        const sent = files.filter((file) => file.project_id === project.id);
        const isFurniture =
            project.items.length > 0 &&
            project.items.every((item) => item.is_furniture);

        return (
            <Panel
                key={project.id}
                boxed
                title={
                    <>
                        <span className={`block ${captionClass}`}>
                            Project {index + 1} of {projects.length}
                        </span>
                        {project.name}
                    </>
                }
                bodyClassName="flex flex-wrap gap-x-10 gap-y-6 px-5 pt-[18px] pb-5"
            >
                <div className="min-w-0 flex-[1_1_300px] lg:flex-[1_1_380px]">
                    <h3 className={captionClass}>
                        {isFurniture ? 'Furniture' : 'Stone'}
                    </h3>
                    <ul className="mt-1 mb-4">
                        {project.items.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center gap-3.5 py-3"
                            >
                                <Swatch src={item.photo} className="size-16" />
                                <span className="min-w-0 flex-1">
                                    <span className="block font-semibold">
                                        {item.name}
                                    </span>
                                    {item.answers.map((line) => (
                                        <span
                                            key={line}
                                            className="block text-[13px] text-quiet"
                                        >
                                            {line}
                                        </span>
                                    ))}
                                </span>
                                {item.quantity !== null && (
                                    <span className="font-semibold whitespace-nowrap">
                                        {item.quantity}{' '}
                                        {item.quantity === 1
                                            ? 'piece'
                                            : 'pieces'}
                                    </span>
                                )}
                            </li>
                        ))}
                        {project.wants_stone_advice && (
                            <li className="flex items-center gap-3.5 py-3">
                                <Swatch src={null} className="size-16" />
                                <span className="min-w-0 flex-1">
                                    <span className="block font-semibold">
                                        Regray recommends the stone
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        The client asked for advice
                                    </span>
                                </span>
                            </li>
                        )}
                        {project.items.length === 0 &&
                            !project.wants_stone_advice && (
                                <li className="py-2 text-quiet">None yet.</li>
                            )}
                    </ul>
                    <h3 className={captionClass}>Files from the client</h3>
                    {sent.length === 0 ? (
                        <p className="mt-2 text-quiet">
                            No files for this project.
                        </p>
                    ) : (
                        <ul className="mt-1">
                            {sent.map((file) => (
                                <li
                                    key={file.id}
                                    className="flex items-center gap-3 py-2.5"
                                >
                                    <FileIcon isImage={file.is_image} />
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-semibold wrap-anywhere">
                                            {file.name}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {file.size}, {file.added}
                                        </span>
                                    </span>
                                    <a
                                        href={file.url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label={`Preview ${file.name}`}
                                        className={staffButton({
                                            variant: 'outline',
                                            size: 'tap',
                                        })}
                                    >
                                        Preview
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                <div className="min-w-0 flex-[1_1_280px] lg:flex-[1_1_320px]">
                    <h3 className={`mb-2.5 ${captionClass}`}>What they need</h3>
                    <Details
                        rows={[
                            ['Service type', project.service_type],
                            ['Service', project.service_name],
                            ['Used for', project.used_for],
                            ...project.answers.map((row): [string, string] => [
                                row.question,
                                row.answer,
                            ]),
                            [
                                'Preferred brands',
                                project.brands.join(', ') || 'No preference',
                            ],
                        ]}
                    />
                    <h3 className={`mt-5 ${captionClass}`}>
                        Notes from the client
                    </h3>
                    {project.notes ? (
                        <p className="mt-2 break-words whitespace-pre-line">
                            {project.notes}
                        </p>
                    ) : (
                        <p className="mt-2 text-quiet">None.</p>
                    )}
                </div>
            </Panel>
        );
    });
}
