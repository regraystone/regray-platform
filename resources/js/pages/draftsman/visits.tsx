import { Head, Link } from '@inertiajs/react';
import { VisitDetails, VisitRow } from '@/components/staff/draftsman-visit';
import { EmptyRow, PageHead, Panel } from '@/components/staff/ui';
import { visits as visitsPage } from '@/routes/draftsman';
import type { DraftsmanVisit } from '@/types/draftsman';

type Props = {
    coming: DraftsmanVisit[];
    past: DraftsmanVisit[];
};

/** The site visits the draftsman goes to with Sales, coming first. */
export default function DraftsmanVisits({ coming, past }: Props) {
    return (
        <>
            <Head title="Visits" />
            <PageHead title="Visits">
                The site visits you go to with Sales, where you take the
                measurements. Sales books and changes them, and you are told
                each time.
            </PageHead>

            <div className="mt-4 flex flex-col gap-6 lg:mt-0">
                <Panel
                    title="Coming up"
                    aside={`${coming.length} ${coming.length === 1 ? 'visit' : 'visits'}`}
                    boxed
                >
                    {coming.length === 0 ? (
                        <EmptyRow>
                            No site visits booked. Sales books one when the
                            client needs it.
                        </EmptyRow>
                    ) : (
                        <ul className="grid gap-4 p-4 lg:grid-cols-2 lg:p-5">
                            {coming.map((visit) => (
                                <li
                                    key={visit.id}
                                    className="rounded-md border border-neutral-200 p-4"
                                >
                                    <VisitDetails visit={visit} />
                                    <Link
                                        href={visit.url}
                                        className="mt-1 block text-center text-sm font-semibold underline underline-offset-4"
                                    >
                                        Open {visit.reference}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>

                <Panel title="Earlier" boxed>
                    {past.length === 0 ? (
                        <EmptyRow>No earlier site visits.</EmptyRow>
                    ) : (
                        <ul className="divide-y divide-neutral-200">
                            {past.map((visit) => (
                                <li key={visit.id}>
                                    <Link
                                        href={visit.url}
                                        className="block px-4 py-3.5 hover:bg-neutral-50 lg:px-5"
                                    >
                                        <VisitRow visit={visit} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>
            </div>
        </>
    );
}

DraftsmanVisits.layout = {
    breadcrumbs: [{ title: 'Visits', href: visitsPage() }],
};
