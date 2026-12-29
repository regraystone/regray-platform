import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { iconButton } from '@/components/staff/row-actions';
import {
    ActionBar,
    Field,
    FieldError,
    inputClass,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { legal, settings as settingsPage } from '@/routes/admin';
import { update } from '@/routes/admin/settings';

type Props = {
    terms: string[];
    files: { per_project: number; largest_mb: number; message_mb: number };
};

/** The quotation letter's other terms and the file limits. Every change is kept in the audit log. */
export default function Settings({ terms, files }: Props) {
    const form = useForm({ terms, files });
    const errors = form.errors as Record<string, string | undefined>;

    const setTerm = (index: number, value: string) =>
        form.setData(
            'terms',
            form.data.terms.map((term, at) => (at === index ? value : term)),
        );

    const moveTerm = (index: number, by: number) => {
        const next = [...form.data.terms];
        [next[index], next[index + by]] = [next[index + by], next[index]];
        form.setData('terms', next);
    };

    const save = (size: 'base' | 'bar') => (
        <StaffButton
            size={size}
            type="submit"
            form="settings-form"
            disabled={form.processing || !form.isDirty}
        >
            Save changes
        </StaffButton>
    );

    const limit = (key: keyof Props['files'], label: string, max: number) => (
        <Field id={`files-${key}`} label={label} error={errors[`files.${key}`]}>
            <input
                id={`files-${key}`}
                type="number"
                required
                min={1}
                max={max}
                value={form.data.files[key]}
                onChange={(event) =>
                    form.setData('files', {
                        ...form.data.files,
                        [key]: Number(event.target.value),
                    })
                }
                aria-invalid={!!errors[`files.${key}`]}
                className={inputClass}
            />
        </Field>
    );

    return (
        <>
            <Head title="Settings" />
            <PageHead
                title="Settings"
                action={
                    <div className="flex gap-2">
                        <Link
                            href={legal()}
                            className={staffButton({ variant: 'outline' })}
                        >
                            Legal pages
                        </Link>
                        {save('base')}
                    </div>
                }
            >
                Every change is kept in the audit log. Quotations already sent
                keep their terms.
            </PageHead>

            <form
                id="settings-form"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.submit(update(), {
                        preserveScroll: true,
                        onSuccess: () => form.setDefaults(),
                    });
                }}
                className="flex flex-col gap-6 pb-28 lg:pb-0"
            >
                <Panel
                    boxed
                    title="Quotation terms"
                    aside="Under Other terms in the quotation letter"
                >
                    <div className="flex flex-col gap-4 p-5">
                        <p className="text-sm text-quiet">
                            New quotations start from these. A line that starts
                            with “- ” is a point under the one above it. The
                            bank details are in the last term.
                        </p>
                        <ol className="flex flex-col gap-3">
                            {form.data.terms.map((term, index) => (
                                <li key={index} className="flex gap-2">
                                    <span className="w-6 shrink-0 pt-2.5 text-sm font-bold">
                                        {index + 1}.
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <label
                                            htmlFor={`term-${index}`}
                                            className="sr-only"
                                        >
                                            Term {index + 1}
                                        </label>
                                        <textarea
                                            id={`term-${index}`}
                                            rows={Math.min(
                                                8,
                                                term.split('\n').length + 1,
                                            )}
                                            maxLength={2000}
                                            value={term}
                                            onChange={(event) =>
                                                setTerm(
                                                    index,
                                                    event.target.value,
                                                )
                                            }
                                            aria-invalid={
                                                !!errors[`terms.${index}`]
                                            }
                                            className={inputClass}
                                        />
                                        <FieldError
                                            message={errors[`terms.${index}`]}
                                        />
                                    </div>
                                    <div className="flex shrink-0 flex-col">
                                        <button
                                            type="button"
                                            aria-label={`Move term ${index + 1} up`}
                                            className={iconButton}
                                            disabled={index === 0}
                                            onClick={() => moveTerm(index, -1)}
                                        >
                                            <ArrowUp
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            aria-label={`Move term ${index + 1} down`}
                                            className={iconButton}
                                            disabled={
                                                index ===
                                                form.data.terms.length - 1
                                            }
                                            onClick={() => moveTerm(index, 1)}
                                        >
                                            <ArrowDown
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </button>
                                        <button
                                            type="button"
                                            aria-label={`Remove term ${index + 1}`}
                                            className={iconButton}
                                            disabled={
                                                form.data.terms.length === 1
                                            }
                                            onClick={() =>
                                                form.setData(
                                                    'terms',
                                                    form.data.terms.filter(
                                                        (_, at) => at !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2
                                                aria-hidden={true}
                                                className="size-4"
                                            />
                                        </button>
                                    </div>
                                </li>
                            ))}
                        </ol>
                        <FieldError message={errors.terms} />
                        <div>
                            <StaffButton
                                variant="outline"
                                disabled={form.data.terms.length >= 20}
                                onClick={() =>
                                    form.setData('terms', [
                                        ...form.data.terms,
                                        '',
                                    ])
                                }
                            >
                                <Plus aria-hidden={true} className="size-4" />
                                Add a term
                            </StaffButton>
                        </div>
                    </div>
                </Panel>

                <Panel boxed title="File limits">
                    <div className="grid gap-4 p-5 sm:grid-cols-3">
                        {limit('per_project', 'Files for each project', 50)}
                        {limit('largest_mb', 'Largest file (MB)', 50)}
                        {limit(
                            'message_mb',
                            'Most in one chat message (MB)',
                            200,
                        )}
                    </div>
                </Panel>
            </form>

            <ActionBar>{save('bar')}</ActionBar>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [{ title: 'Settings', href: settingsPage() }],
};
