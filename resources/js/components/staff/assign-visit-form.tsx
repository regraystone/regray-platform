import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Select } from '@/components/staff/select';
import {
    dialogClass,
    dialogTitleClass,
    Field,
    StaffButton,
} from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { assign } from '@/routes/marketing/visits';
import type { VisitPerson, VisitRow } from '@/types/marketing';

/** A visit on the Leads page, with the short modal to pick its sales person. Showroom visits shows each person's day. */
export function AssignVisitForm({
    visit,
}: {
    visit: VisitRow & { people: VisitPerson[] };
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        sales_id: String(visit.people.find((person) => person.free)?.id ?? ''),
    });
    const id = `visit-sales-${visit.id}`;

    return (
        <div className="flex items-center justify-between gap-3 p-4 lg:px-5">
            <div className="min-w-0">
                <p className="font-semibold">{visit.client}</p>
                <p className="text-[13px] text-quiet">
                    {visit.day}, {visit.time}
                </p>
            </div>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogTrigger asChild>
                    <StaffButton
                        variant="outline"
                        size="small"
                        className="shrink-0 whitespace-nowrap"
                    >
                        Assign Sales
                        <span className="sr-only">, {visit.client}</span>
                    </StaffButton>
                </DialogTrigger>
                <DialogContent className={dialogClass}>
                    <div className="flex flex-col gap-1.5">
                        <DialogTitle className={dialogTitleClass}>
                            Assign Sales to {visit.client}’s visit
                        </DialogTitle>
                        <DialogDescription className="text-sm text-quiet">
                            {visit.day}, {visit.time}. The sales person approves
                            the visit.
                        </DialogDescription>
                    </div>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.submit(assign(visit.id), {
                                preserveScroll: true,
                                onSuccess: () => setOpen(false),
                            });
                        }}
                        className="flex flex-col gap-4"
                    >
                        <Field
                            id={id}
                            label="Sales person"
                            error={form.errors.sales_id}
                        >
                            <Select
                                id={id}
                                required
                                value={form.data.sales_id}
                                onChange={(event) =>
                                    form.setData('sales_id', event.target.value)
                                }
                            >
                                <option value="" disabled>
                                    Pick one
                                </option>
                                {visit.people.map((person) => (
                                    <option
                                        key={person.id}
                                        value={person.id}
                                        disabled={person.declined}
                                    >
                                        {person.name},{' '}
                                        {person.declined
                                            ? 'declined'
                                            : person.free
                                              ? 'free at that time'
                                              : 'has a visit about then'}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                            <StaffButton
                                variant="outline"
                                onClick={() => setOpen(false)}
                            >
                                Back
                            </StaffButton>
                            <StaffButton
                                type="submit"
                                disabled={form.processing}
                            >
                                Assign visit
                            </StaffButton>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
