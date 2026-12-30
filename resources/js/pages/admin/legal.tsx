import { Head, router, useForm } from '@inertiajs/react';
import { List, Pencil } from 'lucide-react';
import { useState } from 'react';
import { CatalogDrawer } from '@/components/admin/catalog/drawer';
import { DataList, Tick } from '@/components/admin/data-list';
import { ViewWindow } from '@/components/admin/view-window';
import { LegalBlockView } from '@/components/public/legal-body';
import { RowMenu, ViewButton } from '@/components/staff/row-actions';
import {
    FormDialog,
    WhatHappens,
    windowClass,
} from '@/components/staff/supply-window';
import {
    Badge,
    dialogTitleClass,
    Field,
    FieldError,
    inputClass,
    PageHead,
    StaffButton,
    staffButton,
    thClass,
} from '@/components/staff/ui';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { unlessBlocked } from '@/hooks/use-flash-toast';
import { useWindows } from '@/hooks/use-windows';
import { parseLegal } from '@/lib/legal-markdown';
import { cn } from '@/lib/utils';
import { legal as legalPage } from '@/routes/admin';
import { draft, publish } from '@/routes/admin/legal';
import { privacy, refund, terms } from '@/routes/legal';

type LegalPage = {
    type: string;
    title: string;
    /** "Version 2, Dec 18, 2026", or null before the first one. */
    current: string | null;
    draft: string | null;
    /** The number new wording gets. */
    next: number;
    /** Clients who agreed to it, for the Terms only. */
    agreed: number | null;
    versions: { version: number; published: string }[];
};

type Wording = {
    body: string;
    changes: string;
    /** Sent back when saving, so nobody writes over a change they have not seen. */
    seen: string;
};

type Opened =
    | { window: 'view' | 'history'; page: LegalPage }
    | { window: 'edit'; page: LegalPage; wording: Wording }
    | { window: 'read'; page: LegalPage; wording: Wording; version: number };

const website: Record<string, () => { url: string }> = {
    terms,
    privacy,
    refund,
};

const shortTitle: Record<string, string> = {
    terms: 'the Terms',
    privacy: 'the Privacy Policy',
    refund: 'the Refund Policy',
};

const checks = [
    ['lawyer', 'A lawyer reviewed this wording'],
    ['dpo', 'The Data Protection Officer reviewed this wording'],
] as const;

/** The three legal pages. A published version never changes; new wording becomes a new version. */
export default function Legal({ pages }: { pages: LegalPage[] }) {
    const windows = useWindows<Opened>();
    const { opened } = windows;
    const close = () => windows.close(false);

    /** The wording is long, so it comes only when its window opens. */
    const load = (
        page: LegalPage,
        version: number | null,
        done: (wording: Wording) => void,
    ) =>
        router.reload({
            data: { type: page.type, version: version ?? undefined },
            only: ['wording'],
            preserveUrl: true,
            onSuccess: ({ props }) => done(props.wording as Wording),
        });
    const edit = (page: LegalPage) =>
        load(page, null, (wording) =>
            windows.open({ window: 'edit', page, wording }),
        );

    const rows = pages.map((page) => ({
        key: page.type,
        name: page.title,
        onView: () => windows.open({ window: 'view', page }),
        cells: [
            page.title,
            page.current ?? 'Not yet',
            page.draft ? (
                <Badge key="state" label="Draft waiting" tone="amber" />
            ) : page.current ? (
                <Badge key="state" label="Published" tone="green" />
            ) : (
                <Badge key="state" label="No wording" tone="slate" />
            ),
        ],
        menu: (
            <RowMenu name={page.title}>
                <DropdownMenuItem onSelect={() => edit(page)}>
                    <Pencil aria-hidden={true} /> Edit wording
                </DropdownMenuItem>
                {page.versions.length > 0 && (
                    <DropdownMenuItem
                        onSelect={() =>
                            windows.open({ window: 'history', page })
                        }
                    >
                        <List aria-hidden={true} /> See older versions
                    </DropdownMenuItem>
                )}
            </RowMenu>
        ),
    }));

    return (
        <>
            <Head title="Legal pages" />
            <PageHead title="Legal pages">
                A published version never changes. New wording is saved as a
                draft, then published as a new version.
            </PageHead>

            <DataList
                label="Legal pages"
                columns={[
                    ['Page', 'w-[34%]'],
                    ['Published', 'w-[26%]'],
                    ['State'],
                ]}
                rows={rows}
                empty="No legal pages."
            />

            {opened?.window === 'view' && (
                <ViewWindow
                    title={opened.page.title}
                    description="What clients read now"
                    rows={[
                        ['Published', opened.page.current ?? 'Not yet'],
                        [
                            'Agreed to by',
                            opened.page.agreed !== null &&
                                `${opened.page.agreed} ${opened.page.agreed === 1 ? 'client' : 'clients'}`,
                        ],
                        ['Draft', opened.page.draft ?? 'None'],
                    ]}
                    onClose={close}
                >
                    {opened.page.current && (
                        <a
                            href={website[opened.page.type]().url}
                            target="_blank"
                            rel="noreferrer"
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                                className: 'self-start',
                            })}
                        >
                            Read it on the website
                        </a>
                    )}
                </ViewWindow>
            )}
            {opened?.window === 'edit' && (
                <EditWording
                    page={opened.page}
                    wording={opened.wording}
                    onClose={close}
                />
            )}
            {opened?.window === 'history' && (
                <Versions
                    page={opened.page}
                    onRead={(version) =>
                        load(opened.page, version, (wording) =>
                            windows.open({
                                window: 'read',
                                page: opened.page,
                                wording,
                                version,
                            }),
                        )
                    }
                    onClose={close}
                />
            )}
            {opened?.window === 'read' && (
                <CatalogDrawer
                    key={opened.version}
                    open
                    wide
                    mode="view"
                    title={`${opened.page.title}, version ${opened.version}`}
                    description={`Published ${opened.page.versions.find((one) => one.version === opened.version)?.published}`}
                    processing={false}
                    onClose={close}
                    onSubmit={close}
                    viewAction={
                        <StaffButton
                            onClick={() =>
                                windows.open({
                                    window: 'history',
                                    page: opened.page,
                                })
                            }
                        >
                            All versions
                        </StaffButton>
                    }
                >
                    <Reading wording={opened.wording} />
                </CatalogDrawer>
            )}
        </>
    );
}

/** Every published version, each to read. */
function Versions({
    page,
    onRead,
    onClose,
}: {
    page: LegalPage;
    onRead: (version: number) => void;
    onClose: () => void;
}) {
    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                className={cn(windowClass, 'sm:max-w-[432px]')}
                aria-describedby={undefined}
            >
                <DialogTitle
                    className={cn(
                        dialogTitleClass,
                        'border-b border-neutral-200 px-5 py-4 sm:px-6',
                    )}
                >
                    {page.title}, history
                </DialogTitle>
                <div className="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6">
                    <div className="rounded-md border border-neutral-200 [&_tr>*:first-child]:pl-5 [&_tr>*:last-child]:pr-5">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b border-neutral-200">
                                    <th scope="col" className={thClass}>
                                        Version
                                    </th>
                                    <th scope="col" className={thClass}>
                                        Published
                                    </th>
                                    <th
                                        scope="col"
                                        className={cn(thClass, 'text-right')}
                                    >
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-200">
                                {page.versions.map(({ version, published }) => (
                                    <tr key={version}>
                                        <th
                                            scope="row"
                                            className="p-3 text-left"
                                        >
                                            Version {version}
                                        </th>
                                        <td className="p-3">{published}</td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <ViewButton
                                                    name={`version ${version}`}
                                                    onClick={() =>
                                                        onRead(version)
                                                    }
                                                />
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
                <div className="flex justify-end border-t border-neutral-200 bg-neutral-50 px-5 py-4 sm:px-6">
                    <StaffButton variant="outline" onClick={onClose}>
                        Close
                    </StaffButton>
                </div>
            </DialogContent>
        </Dialog>
    );
}

function Reading({ wording }: { wording: Wording }) {
    const { intro, sections } = parseLegal(wording.body);

    return (
        <div className="flex flex-col gap-4 text-sm leading-6">
            {wording.changes && (
                <div className="rounded-md bg-neutral-100 px-3.5 py-3">
                    <p className="font-semibold">What changed</p>
                    <p className="whitespace-pre-line">{wording.changes}</p>
                </div>
            )}
            {intro.map((block, index) => (
                <LegalBlockView key={index} block={block} />
            ))}
            {sections.map((section, index) => (
                <section key={index} className="flex flex-col gap-3">
                    <h3 className="text-base font-semibold">{section.title}</h3>
                    {section.blocks.map((block, at) => (
                        <LegalBlockView key={at} block={block} />
                    ))}
                </section>
            ))}
        </div>
    );
}

/** New wording, kept as a draft or published after the two reviews. */
function EditWording({
    page,
    wording,
    onClose,
}: {
    page: LegalPage;
    wording: Wording;
    onClose: () => void;
}) {
    const [publishes, setPublishes] = useState(false);
    const form = useForm({ ...wording, reviewed: [] as string[] });
    const errors = form.errors as Record<string, string | undefined>;
    const options = {
        preserveScroll: true,
        onSuccess: unlessBlocked(onClose),
    };

    if (publishes) {
        return (
            <FormDialog
                onOpenChange={(open) => !open && onClose()}
                title={`Publish version ${page.next} of ${shortTitle[page.type]}?`}
                confirm={`Publish version ${page.next}`}
                back="Cancel"
                onBack={() => setPublishes(false)}
                danger
                className="sm:max-w-[432px]"
                processing={form.processing}
                disabled={form.data.reviewed.length < checks.length}
                onSubmit={() =>
                    form.submit(publish(page.type), {
                        ...options,
                        // What is wrong with the wording shows in the window before.
                        onError: (wrong) =>
                            setPublishes(!wrong.body && !wrong.changes),
                    })
                }
            >
                <div className="flex flex-col gap-2">
                    {checks.map(([value, label]) => (
                        <Tick
                            key={value}
                            checked={form.data.reviewed.includes(value)}
                            onChange={(checked) =>
                                form.setData(
                                    'reviewed',
                                    checked
                                        ? [...form.data.reviewed, value]
                                        : form.data.reviewed.filter(
                                              (one) => one !== value,
                                          ),
                                )
                            }
                        >
                            {label}
                        </Tick>
                    ))}
                    <FieldError
                        message={
                            errors.reviewed ??
                            errors['reviewed.0'] ??
                            errors['reviewed.1']
                        }
                    />
                </div>
                <WhatHappens
                    items={[
                        page.type === 'terms'
                            ? 'Clients must agree to it at their next sign-in.'
                            : 'The website shows it right away.',
                        'A published version cannot be edited or taken back.',
                    ]}
                />
            </FormDialog>
        );
    }

    return (
        <FormDialog
            onOpenChange={(open) => !open && onClose()}
            title={`${page.title}, draft`}
            description={`Will be version ${page.next}`}
            confirm="Publish"
            back="Cancel"
            className="sm:max-w-[712px]"
            processing={form.processing}
            another={{
                label: 'Save draft',
                onClick: () => form.submit(draft(page.type), options),
            }}
            onSubmit={() => setPublishes(true)}
        >
            <Field
                id="legal-body"
                label="Wording"
                hint="Use ## for headings and - for points. Leave an empty line between paragraphs."
                error={errors.body}
            >
                <textarea
                    id="legal-body"
                    required
                    rows={10}
                    value={form.data.body}
                    onChange={(event) =>
                        form.setData('body', event.target.value)
                    }
                    aria-invalid={!!errors.body}
                    className={cn(inputClass, 'resize-y leading-[21px]')}
                />
            </Field>
            <Field
                id="legal-changes"
                label="What changed, shown to readers"
                error={errors.changes}
            >
                <textarea
                    id="legal-changes"
                    required
                    maxLength={2000}
                    rows={2}
                    value={form.data.changes}
                    onChange={(event) =>
                        form.setData('changes', event.target.value)
                    }
                    aria-invalid={!!errors.changes}
                    className={cn(inputClass, 'resize-y')}
                />
            </Field>
        </FormDialog>
    );
}

Legal.layout = {
    breadcrumbs: [{ title: 'Legal pages', href: legalPage() }],
};
