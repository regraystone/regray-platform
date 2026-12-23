import { EmptyInquiryTab } from '@/components/staff/inquiry-documents';
import { Avatar, Badge, Panel } from '@/components/staff/ui';
import type { InstallationSummary } from '@/types/installation';

/** The installer of an inquiry, and the materials they need for each project. Only to read. */
export function InquiryMaterials({
    installation,
}: {
    installation: InstallationSummary | null;
}) {
    if (!installation) {
        return (
            <EmptyInquiryTab title="No materials yet">
                They appear here once the job order sends the inquiry to the
                Installation Coordinator.
            </EmptyInquiryTab>
        );
    }

    const { installer, listed, projects, state } = installation;

    return (
        <>
            <section
                aria-label="Installer"
                className="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-md border border-neutral-200 px-5 py-3.5"
            >
                {installer && (
                    <Avatar name={installer.name} className="size-11" />
                )}
                <div className="min-w-[180px] flex-1">
                    <p className="text-[13px] text-quiet">Installer</p>
                    <p className="font-semibold break-words">
                        {installer
                            ? [installer.name, installer.phone]
                                  .filter(Boolean)
                                  .join(', ')
                            : 'Nobody assigned yet'}
                    </p>
                </div>
                {listed && (
                    <p className="text-[13px] text-quiet">Submitted {listed}</p>
                )}
                <Badge {...state} />
            </section>
            <div className="grid gap-5 lg:grid-cols-2 lg:items-start lg:gap-6">
                {projects.map((project) => (
                    <Panel
                        key={project.id}
                        boxed
                        title={project.name}
                        aside={
                            <Badge
                                label={
                                    project.checked
                                        ? 'Checked by installer'
                                        : 'Not checked yet'
                                }
                                tone={project.checked ? 'green' : 'amber'}
                            />
                        }
                        bodyClassName="px-5"
                    >
                        {project.supplies.length === 0 ? (
                            <p className="py-5 text-quiet">
                                {project.checked
                                    ? 'No materials needed.'
                                    : 'No materials added yet.'}
                            </p>
                        ) : (
                            <table className="mt-3 mb-2 w-full text-left">
                                <thead className="text-[13px] text-quiet">
                                    <tr>
                                        <th scope="col" className="font-normal">
                                            Material
                                        </th>
                                        <th
                                            scope="col"
                                            className="text-right font-normal"
                                        >
                                            Quantity
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-dashed divide-neutral-300">
                                    {project.supplies.map((supply) => (
                                        <tr key={supply.id}>
                                            <td className="py-[11px] pr-4 break-words">
                                                {supply.name}
                                            </td>
                                            <td className="py-[11px] text-right font-semibold">
                                                {supply.quantity}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </Panel>
                ))}
            </div>
        </>
    );
}
