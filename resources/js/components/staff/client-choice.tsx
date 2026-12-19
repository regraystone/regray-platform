import { Link } from '@inertiajs/react';
import { UserRoundPlus } from 'lucide-react';
import { useCallback } from 'react';
import { SearchBox } from '@/components/staff/search-box';
import { Panel, staffButton } from '@/components/staff/ui';
import { create } from '@/routes/marketing/clients';

type Choice = { id: number; name: string };

/** The first step of recording something for a client: which client it is. */
export function ClientChoice({
    clients,
    next,
    onPick,
}: {
    clients: Choice[];
    next: 'inquiry' | 'visit';
    onPick: (client: Choice) => void;
}) {
    const search = useCallback(
        (text: string) =>
            Promise.resolve(
                clients
                    .filter((client) =>
                        client.name.toLowerCase().includes(text.toLowerCase()),
                    )
                    .slice(0, 20),
            ),
        [clients],
    );

    return (
        <Panel
            title="Who is it for?"
            className="max-w-[735px]"
            bodyClassName="flex flex-col gap-6 p-4 lg:p-5"
        >
            <div className="flex flex-col gap-2">
                <p>Pick a client whose lead you own.</p>
                <SearchBox<Choice>
                    id="client"
                    label="Search your clients"
                    placeholder="Type the client’s name"
                    minLength={1}
                    search={search}
                    optionKey={(client) => client.id}
                    optionLabel={(client) => client.name}
                    onPick={onPick}
                    emptyText="None of your clients has that name."
                />
            </div>
            <div className="flex flex-col items-start gap-2 border-t border-neutral-200 pt-5">
                <p>
                    Not your client yet? Record them, and their lead is yours.
                </p>
                <Link
                    href={create({ query: { next } })}
                    className={staffButton({ variant: 'outline' })}
                >
                    <UserRoundPlus aria-hidden={true} className="size-4" />
                    Record a client
                </Link>
            </div>
        </Panel>
    );
}
