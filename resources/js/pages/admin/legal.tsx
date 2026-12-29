import { Head, Link, useForm } from '@inertiajs/react';
import { AdminGrid, SideCard } from '@/components/admin/ui';
import {
    Badge,
    Field,
    FieldError,
    inputClass,
    PageHead,
    StaffButton,
    thClass,
} from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import { legal as legalPage, settings } from '@/routes/admin';
import { draft, publish } from '@/routes/admin/legal';
import { privacy, refund, terms } from '@/routes/legal';

type Props = {
    type: string;
    pages: {
        type: string;
        title: string;
        version: number | null;
        published: string | null;
        draft: boolean;
    }[];
    editing: { is_draft: boolean; body: string; changes: string };
    history: {
        version: number;
        published: string;
        changes: string | null;
        current: boolean;
    }[];
};

const publicPage: Record<string, () => { url: string }> = {
    terms,
    privacy,
    refund,
};

const checks = [
    ['lawyer', 'A lawyer reviewed this wording'],
    ['dpo', 'The Data Protection Officer reviewed this wording'],
] as const;

/** The three legal pages. A published version never changes; new wording becomes a new version. */
export default function Legal({ type, pages, editing, history }: Props) {
    const form = useForm({
        body: editing.body,
        changes: editing.changes,
        reviewed: [] as string[],
    });
    const errors = form.errors as Record<string, string | undefined>;
    const page = pages.find((one) => one.type === type);

    return (
        <>
            <Head title="Legal pages" />
            <PageHead title="Legal pages">
                A published version is never changed. New wording is saved as a
                draft, then published as a new version with its own date.
            </PageHead>

            <AdminGrid
                side={
                    <>
                        <SideCard title="Publish">
                            <p className="text-sm">
                                {type === 'terms'
                                    ? 'Clients agree to the new Terms the next time they sign in.'
                                    : 'The website shows the new version at once.'}
                            </p>
                            <fieldset className="flex flex-col gap-2">
                                <legend className="sr-only">Reviews</legend>
                                {checks.map(([value, label]) => (
                                    <label
                                        key={value}
                                        className="flex items-start gap-3 text-sm"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={form.data.reviewed.includes(
                                                value,
                                            )}
                                            onChange={(event) =>
                                                form.setData(
                                                    'reviewed',
                                                    event.target.checked
                                                        ? [
                                                              ...form.data
                                                                  .reviewed,
                                                              value,
                                                          ]
                                                        : form.data.reviewed.filter(
                                                              (one) =>
                                                                  one !== value,
                                                          ),
                                                )
                                            }
                                            className="mt-0.5 size-4 accent-neutral-900"
                                        />
                                        {label}
                                    </label>
                                ))}
                                <FieldError message={errors.reviewed} />
                            </fieldset>
                            <StaffButton
                                disabled={
                                    form.processing ||
                                    form.data.reviewed.length < 2
                                }
                                onClick={() =>
                                    form.submit(publish(type), {
                                        preserveScroll: true,
                                        onSuccess: () => form.reset('reviewed'),
                                    })
                                }
                            >
                                Publish new version
                            </StaffButton>
                            {publicPage[type] && (
                                <a
                                    href={publicPage[type]().url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="text-sm font-semibold underline underline-offset-4"
                                >
                                    See the published page
                                </a>
                            )}
                        </SideCard>
                        <SideCard title="History">
                            {history.length === 0 ? (
                                <p className="text-sm text-quiet">
                                    Nothing published yet.
                                </p>
                            ) : (
                                <ul className="flex flex-col divide-y divide-neutral-100 text-sm">
                                    {history.map((version) => (
                                        <li
                                            key={version.version}
                                            className="py-2"
                                        >
                                            <p className="flex justify-between gap-3 font-semibold">
                                                Version {version.version}
                                                <span className="font-normal text-quiet">
                                                    {version.published}
                                                </span>
                                            </p>
                                            {version.changes && (
                                                <p className="mt-1 text-[13px] whitespace-pre-line text-quiet">
                                                    {version.changes}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </SideCard>
                    </>
                }
            >
                <section
                    aria-label="Pages"
                    className="overflow-x-auto rounded-md border border-neutral-200"
                >
                    <table className="w-full min-w-[520px] border-collapse">
                        <thead>
                            <tr className="border-b border-neutral-200">
                                {['Page', 'Version', 'Published', ''].map(
                                    (name) => (
                                        <th
                                            key={name || 'state'}
                                            scope="col"
                                            className={cn(
                                                thClass,
                                                'first:pl-5 last:pr-5',
                                            )}
                                        >
                                            {name || (
                                                <span className="sr-only">
                                                    State
                                                </span>
                                            )}
                                        </th>
                                    ),
                                )}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-200">
                            {pages.map((one) => (
                                <tr
                                    key={one.type}
                                    className={
                                        one.type === type
                                            ? 'bg-neutral-100'
                                            : undefined
                                    }
                                >
                                    <th
                                        scope="row"
                                        className="py-3 pr-3 pl-5 text-left"
                                    >
                                        <Link
                                            href={legalPage({
                                                query: { type: one.type },
                                            })}
                                            className="font-semibold hover:underline"
                                        >
                                            {one.title}
                                        </Link>
                                    </th>
                                    <td className="p-3 text-sm">
                                        {one.version ?? '—'}
                                    </td>
                                    <td className="p-3 text-sm">
                                        {one.published ?? '—'}
                                    </td>
                                    <td className="py-3 pr-5 pl-3 text-right">
                                        <Badge
                                            {...(one.draft
                                                ? {
                                                      label: 'Draft',
                                                      tone: 'amber',
                                                  }
                                                : {
                                                      label: 'Published',
                                                      tone: 'green',
                                                  })}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>

                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.submit(draft(type), { preserveScroll: true });
                    }}
                    className="flex flex-col gap-4 rounded-md border border-neutral-200 p-5"
                >
                    <h2 className="font-semibold">
                        {page?.title}
                        {editing.is_draft ? ', draft' : ', new version'}
                    </h2>
                    <Field
                        id="legal-body"
                        label="Wording"
                        hint="Markdown: # for headings, - for points."
                        error={errors.body}
                    >
                        <textarea
                            id="legal-body"
                            rows={18}
                            value={form.data.body}
                            onChange={(event) =>
                                form.setData('body', event.target.value)
                            }
                            aria-invalid={!!errors.body}
                            className={cn(
                                inputClass,
                                'font-mono text-[13px] lg:text-[13px]',
                            )}
                        />
                    </Field>
                    <Field
                        id="legal-changes"
                        label="What changed, shown to readers"
                        error={errors.changes}
                    >
                        <textarea
                            id="legal-changes"
                            rows={3}
                            maxLength={2000}
                            value={form.data.changes}
                            onChange={(event) =>
                                form.setData('changes', event.target.value)
                            }
                            aria-invalid={!!errors.changes}
                            className={inputClass}
                        />
                    </Field>
                    <div>
                        <StaffButton
                            type="submit"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Save draft
                        </StaffButton>
                    </div>
                </form>
            </AdminGrid>
        </>
    );
}

Legal.layout = {
    breadcrumbs: [
        { title: 'Settings', href: settings() },
        { title: 'Legal pages', href: legalPage() },
    ],
};
