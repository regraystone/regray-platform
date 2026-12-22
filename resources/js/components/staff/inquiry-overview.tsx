import { ChevronDown } from 'lucide-react';
import { Details } from '@/components/staff/details';
import { FileLinks } from '@/components/staff/file-links';
import { ProjectPhoto } from '@/components/staff/project-photo';
import {
    Avatar,
    EmptyRow,
    Panel,
    TabCount,
    tabClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { InquiryDetail } from '@/types/inquiry';
import type { PrivateFile } from '@/types/marketing';
import type { Money } from '@/types/payments';
import type { QuotationSummary } from '@/types/sales';

/* What the inquiry pages of the staff share. */

/** The tabs of an inquiry. The panel under them has the id "tab-panel". */
export function InquiryTabs<Tab extends string>({
    tabs,
    tab,
    onPick,
}: {
    /** Each with its label, and a count when it has one. */
    tabs: [Tab, string, number | null][];
    tab: Tab;
    onPick: (tab: Tab) => void;
}) {
    return (
        <div
            role="tablist"
            aria-label="Parts of the inquiry"
            className="-mx-4 flex gap-2 overflow-x-auto px-4 lg:mx-0 lg:mb-6 lg:gap-1 lg:border-b lg:border-neutral-200 lg:px-0"
        >
            {tabs.map(([name, label, count]) => (
                <button
                    key={name}
                    type="button"
                    role="tab"
                    id={`tab-${name}`}
                    aria-selected={tab === name}
                    aria-controls="tab-panel"
                    onClick={() => onPick(name)}
                    className={cn('cursor-pointer', tabClass(tab === name))}
                >
                    {label}
                    {count !== null && <TabCount count={count} />}
                </button>
            ))}
        </div>
    );
}

export function EmptyBox({ children }: { children: string }) {
    return (
        <div className="rounded-md border border-neutral-200">
            <EmptyRow>{children}</EmptyRow>
        </div>
    );
}

type FileGroup = { key: string; title: string; files: PrivateFile[] };

/** Every file of an inquiry, by where it came from. */
export function fileGroups(
    inquiry: InquiryDetail,
    quotations: QuotationSummary[],
    money: Money | null,
): FileGroup[] {
    return [
        ...inquiry.projects.map((project) => ({
            key: `project-${project.id}`,
            title: `${project.name}, from the client`,
            files: project.files,
        })),
        ...quotations.map((quotation) => ({
            key: `quotation-${quotation.id}`,
            title: `Quotation ${quotation.name}`,
            files: [
                ...(quotation.letter ? [quotation.letter] : []),
                ...quotation.drawings,
            ],
        })),
        {
            key: 'payments',
            title: 'Payments',
            files: money
                ? [
                      money.due?.statement,
                      ...money.payments.flatMap((payment) => [
                          payment.receipt,
                          payment.invoice,
                      ]),
                      ...money.refunds.flatMap((refund) =>
                          refund.parts.map((part) => part.proof),
                      ),
                  ].filter((file) => !!file)
                : [],
        },
    ].filter((group) => group.files.length > 0);
}

export function FilePanels({ groups }: { groups: FileGroup[] }) {
    return (
        <>
            {groups.length === 0 && <EmptyBox>No files yet.</EmptyBox>}
            {groups.map((group) => (
                <Panel
                    key={group.key}
                    title={group.title}
                    bodyClassName="p-4 lg:p-5"
                >
                    <FileLinks files={group.files} />
                </Panel>
            ))}
        </>
    );
}

/** The lead owner, the sales person and the draftsman. */
export function PeoplePanel({ inquiry }: { inquiry: InquiryDetail }) {
    const people = [
        ...(inquiry.lead.owner
            ? [{ name: inquiry.lead.owner, role: 'Marketing, lead owner' }]
            : []),
        ...inquiry.team,
    ];

    return (
        <Panel title="People" bodyClassName="flex flex-col gap-3 p-4 lg:p-5">
            {people.length === 0 && (
                <p className="text-quiet">Nobody claimed this lead yet.</p>
            )}
            {people.map((person) => (
                <div key={person.name} className="flex items-center gap-3">
                    <Avatar name={person.name} />
                    <div>
                        <p className="font-semibold">{person.name}</p>
                        <p className="text-[13px] text-quiet">{person.role}</p>
                    </div>
                </div>
            ))}
        </Panel>
    );
}

/** The projects, each opening to what the client asked for. */
export function ProjectList({
    projects,
}: {
    projects: InquiryDetail['projects'];
}) {
    return (
        <Panel title="Projects">
            <ul className="divide-y divide-neutral-200">
                {projects.map((project) => (
                    <li key={project.id}>
                        <details className="group">
                            <summary className="flex cursor-pointer list-none items-center gap-3 px-4 py-3 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950 focus-visible:ring-inset lg:px-5 [&::-webkit-details-marker]:hidden">
                                <ProjectPhoto
                                    src={project.photo}
                                    className="size-12"
                                />
                                <span className="min-w-0 flex-1 lg:grid lg:grid-cols-2 lg:gap-4">
                                    <span className="block min-w-0">
                                        <span className="block font-semibold">
                                            {project.name}
                                        </span>
                                        <span className="block text-[13px] text-quiet">
                                            {project.service}
                                        </span>
                                    </span>
                                    <span className="block min-w-0 max-lg:text-[13px]">
                                        {project.items.length === 0 &&
                                            project.wants_stone_advice &&
                                            'Wants Regray to recommend a stone'}
                                        {project.items
                                            .slice(0, 2)
                                            .map((item) => (
                                                <span
                                                    key={item.id}
                                                    className="block"
                                                >
                                                    {item.name}
                                                    <span className="block text-[13px] text-quiet">
                                                        {item.details}
                                                    </span>
                                                </span>
                                            ))}
                                        {project.items.length > 2 && (
                                            <span className="block text-[13px] text-quiet">
                                                and {project.items.length - 2}{' '}
                                                more
                                            </span>
                                        )}
                                    </span>
                                </span>
                                <ChevronDown
                                    aria-hidden={true}
                                    className="size-5 shrink-0 transition-transform group-open:rotate-180"
                                />
                            </summary>
                            <div className="flex flex-col gap-4 border-t border-dashed border-neutral-300 px-4 py-4 lg:px-5">
                                <Details
                                    rows={[
                                        ...project.items.map(
                                            (item): [string, string] => [
                                                item.name,
                                                [
                                                    `${item.quantity} ${item.quantity === 1 ? 'piece' : 'pieces'}`,
                                                    item.details,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', '),
                                            ],
                                        ),
                                        ...project.answers.map(
                                            (row): [string, string] => [
                                                row.question,
                                                row.answer,
                                            ],
                                        ),
                                        [
                                            'Preferred brands',
                                            project.brands.join(', '),
                                        ],
                                        [
                                            'Stone advice',
                                            project.wants_stone_advice
                                                ? 'Wants Regray to recommend one'
                                                : null,
                                        ],
                                    ]}
                                />
                                {project.notes && (
                                    <p className="whitespace-pre-line">
                                        {project.notes}
                                    </p>
                                )}
                                {project.files.length > 0 && (
                                    <FileLinks files={project.files} />
                                )}
                            </div>
                        </details>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}
