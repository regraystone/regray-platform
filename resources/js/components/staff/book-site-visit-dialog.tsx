import { Link, useForm } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { useState } from 'react';
import { Details } from '@/components/staff/details';
import { Select } from '@/components/staff/select';
import { SiteVisitTimeFields } from '@/components/staff/site-visit-time-fields';
import {
    dialogClass,
    dialogTitleClass,
    Field,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { store } from '@/routes/sales/site-visits';
import { edit } from '@/routes/staff/inquiries';
import type { Option } from '@/types/marketing';
import type { SiteVisitChoice } from '@/types/sales';

/** Where Sales books a visit to the site of one of their inquiries. */
export function BookSiteVisitDialog({
    inquiries,
    picked,
    times,
    durations,
    onClose,
}: {
    inquiries: SiteVisitChoice[];
    picked: string;
    times: Option[];
    durations: Option[];
    onClose: () => void;
}) {
    const [reference, setReference] = useState(
        inquiries.some((row) => row.reference === picked) ? picked : '',
    );
    const inquiry = inquiries.find((row) => row.reference === reference);
    const form = useForm({ date: '', time: '', minutes: '120' });

    return (
        <Dialog open onOpenChange={onClose}>
            <DialogContent
                className={cn(dialogClass, 'text-sm sm:max-w-[560px]')}
            >
                <div className="flex flex-col gap-1.5">
                    <DialogTitle className={dialogTitleClass}>
                        Book a site visit
                    </DialogTitle>
                    <DialogDescription className="text-neutral-950">
                        You and the draftsman go to the site to measure it. The
                        visit goes ahead once the client confirms it.
                    </DialogDescription>
                </div>
                {inquiries.length === 0 ? (
                    <p className="text-quiet">
                        None of your inquiries needs a site visit now.
                    </p>
                ) : (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();

                            if (inquiry) {
                                form.submit(store(inquiry.reference), {
                                    preserveScroll: true,
                                });
                            }
                        }}
                        className="flex flex-col gap-4"
                    >
                        <Field id="inquiry" label="Inquiry">
                            <Select
                                id="inquiry"
                                required
                                value={reference}
                                onChange={(event) =>
                                    setReference(event.target.value)
                                }
                            >
                                <option value="" disabled>
                                    Pick the inquiry
                                </option>
                                {inquiries.map((row) => (
                                    <option
                                        key={row.reference}
                                        value={row.reference}
                                    >
                                        {row.reference}, {row.client},{' '}
                                        {row.title}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <SiteVisitTimeFields
                            values={form.data}
                            times={times}
                            durations={durations}
                            errors={form.errors}
                            onChange={(changes) => {
                                form.clearErrors();
                                form.setData((current) => ({
                                    ...current,
                                    ...changes,
                                }));
                            }}
                        />
                        {inquiry && <Where inquiry={inquiry} />}
                        <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row">
                            <StaffButton
                                variant="outline"
                                className="flex-1"
                                onClick={onClose}
                            >
                                Back
                            </StaffButton>
                            <StaffButton
                                type="submit"
                                className="flex-1"
                                disabled={
                                    !inquiry ||
                                    inquiry.blocked !== null ||
                                    form.processing
                                }
                            >
                                Book the visit
                            </StaffButton>
                        </div>
                    </form>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** The site of the picked inquiry, or why it cannot be visited. */
function Where({ inquiry }: { inquiry: SiteVisitChoice }) {
    return (
        <>
            {inquiry.blocked && (
                <p
                    role="alert"
                    className="rounded-md border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-amber-800"
                >
                    {inquiry.blocked}
                </p>
            )}
            {inquiry.address === null ? (
                <Link
                    href={edit(inquiry.reference)}
                    className={staffButton({ variant: 'outline', size: 'tap' })}
                >
                    Add the address
                </Link>
            ) : (
                <div className="flex flex-col gap-3 rounded-md border border-neutral-200 px-4 py-3.5">
                    <Details
                        rows={[
                            ['Address', inquiry.address],
                            ['Landmark', inquiry.landmark],
                        ]}
                    />
                    {inquiry.pin && (
                        <a
                            href={`https://www.google.com/maps/search/?api=1&query=${inquiry.pin.lat},${inquiry.pin.lng}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                            })}
                        >
                            <ExternalLink
                                aria-hidden={true}
                                className="size-4"
                            />
                            Open the map
                        </a>
                    )}
                </div>
            )}
            <p className="text-[13px]/[1.45] text-quiet">
                {inquiry.has_account
                    ? 'The client gets a notification and confirms it in their account.'
                    : 'This client has no account. Tell them by phone, and the Records Coordinator records their answer.'}
            </p>
        </>
    );
}
