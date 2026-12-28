import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { store } from '@/routes/client/schedules';

type Dates = {
    /** "Wed, Jan 6, 10:00 AM" */
    delivery: string;
    /** "2 hours" */
    takes: string;
    projects: { name: string; days: string }[];
    done: string | null;
};

type Props = {
    inquiry: { reference: string; title: string };
    schedule: Dates & {
        id: number;
        sent: string;
        answer: {
            approved: boolean;
            day: string;
            reason: string | null;
        } | null;
    };
    /** The approved dates that these would replace. */
    before: Dates | null;
    /** Why they can no longer be answered. */
    closed: string | null;
};

/** Where a client approves the dates of their inquiry, or asks for another date. */
export default function Schedule({ inquiry, schedule, before, closed }: Props) {
    const [isAsking, setIsAsking] = useState(false);
    const form = useForm({ decision: '', reason: '' });
    const { answer } = schedule;
    const canAnswer = !answer && !closed;

    const send = (decision: 'approved' | 'another_date') => {
        form.transform((data) => ({ ...data, decision }));
        form.post(
            store.url({ inquiry: inquiry.reference, schedule: schedule.id }),
            {
                preserveScroll: 'errors',
                onSuccess: () => setIsAsking(false),
            },
        );
    };

    return (
        <>
            <Head title="Your schedule" />
            <div className="mx-auto w-full max-w-2xl px-4 py-8 sm:px-6 lg:py-12">
                <div>
                    <h1 className="font-display text-3xl font-light tracking-[-0.01em] sm:text-4xl">
                        {title(schedule.answer, closed, before)}
                    </h1>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {inquiry.title} · {inquiry.reference} · sent{' '}
                        {schedule.sent}
                    </p>
                </div>

                {(closed || answer) && (
                    <p
                        role="status"
                        className="mt-6 rounded-md bg-muted px-4 py-3 text-sm"
                    >
                        {!answer
                            ? closed
                            : answer.approved
                              ? `You approved these dates on ${answer.day}.`
                              : `You asked for another date on ${answer.day}: “${answer.reason}” We will send you new dates.`}
                    </p>
                )}

                <DateList dates={schedule} />

                {before && !answer?.approved && (
                    <section className="mt-8">
                        <h2 className="text-sm font-semibold">
                            The dates you approved before
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            They stay in place until you approve the new ones.
                        </p>
                        <DateList dates={before} isQuiet />
                    </section>
                )}

                {canAnswer && (
                    <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                        <Button
                            className="h-12 px-6 text-base"
                            disabled={form.processing}
                            onClick={() => send('approved')}
                        >
                            Approve these dates
                        </Button>
                        <Button
                            variant="outline"
                            className="h-12 px-6 text-base"
                            disabled={form.processing}
                            onClick={() => setIsAsking(true)}
                        >
                            Ask for another date
                        </Button>
                    </div>
                )}
            </div>

            <Dialog open={isAsking} onOpenChange={setIsAsking}>
                <DialogContent>
                    <DialogTitle>Ask for another date</DialogTitle>
                    <DialogDescription>
                        We will plan again and send you new dates to approve.
                    </DialogDescription>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            send('another_date');
                        }}
                        className="flex flex-col gap-4"
                    >
                        <div className="flex flex-col gap-2">
                            <label
                                htmlFor="reason"
                                className="text-sm font-medium"
                            >
                                Which dates suit you better?
                            </label>
                            <textarea
                                id="reason"
                                required
                                rows={4}
                                maxLength={500}
                                value={form.data.reason}
                                onChange={(event) =>
                                    form.setData('reason', event.target.value)
                                }
                                aria-invalid={!!form.errors.reason}
                                aria-describedby="reason-error"
                                className="w-full rounded-md border border-input px-3 py-2 text-base focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                            />
                            <InputError
                                id="reason-error"
                                message={form.errors.reason}
                            />
                        </div>
                        <Button
                            type="submit"
                            className="h-11"
                            disabled={
                                form.processing || !form.data.reason.trim()
                            }
                        >
                            Send
                        </Button>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

function title(
    answer: Props['schedule']['answer'],
    closed: string | null,
    before: Dates | null,
): string {
    return answer || closed
        ? 'Your schedule'
        : before
          ? 'Approve your new schedule'
          : 'Approve your schedule';
}

function DateList({
    dates,
    isQuiet = false,
}: {
    dates: Dates;
    isQuiet?: boolean;
}) {
    const rows: [string, string][] = [
        ['Delivery', `${dates.delivery}, takes ${dates.takes}`],
        ...dates.projects.map(({ name, days }): [string, string] => [
            name,
            days,
        ]),
        ...(dates.done ? [['Done by', dates.done] as [string, string]] : []),
    ];

    return (
        <dl
            className={`mt-6 divide-y divide-border border-y border-border text-sm sm:text-base ${isQuiet ? 'text-muted-foreground' : ''}`}
        >
            {rows.map(([label, value], index) => (
                <div
                    // Two projects can have the same name.
                    key={index}
                    className="flex flex-col gap-1 py-4 sm:flex-row sm:justify-between sm:gap-6"
                >
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className={isQuiet ? '' : 'font-semibold'}>{value}</dd>
                </div>
            ))}
        </dl>
    );
}
