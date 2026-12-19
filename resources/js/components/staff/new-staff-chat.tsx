import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Avatar } from '@/components/staff/ui';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { staff } from '@/routes/marketing/inbox';

export type Colleague = { id: number; name: string; role: string };

/** Starts a chat with someone else on the staff. */
export function NewStaffChat({ colleagues }: { colleagues: Colleague[] }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger className="inline-flex min-h-9 cursor-pointer items-center gap-1 rounded-md px-2 text-xs font-bold tracking-[0.08em] text-neutral-950 uppercase hover:bg-neutral-100">
                <Plus aria-hidden={true} className="size-3.5" />
                New chat
            </DialogTrigger>
            <DialogContent className="bg-white text-neutral-950 scheme-light">
                <DialogTitle className="font-display text-xl">
                    Message someone
                </DialogTitle>
                <DialogDescription className="text-sm text-quiet">
                    Only the two of you can read it.
                </DialogDescription>
                <ul className="-mx-2 max-h-80 overflow-y-auto">
                    {colleagues.map((person) => (
                        <li key={person.id}>
                            <button
                                type="button"
                                onClick={() =>
                                    router.post(
                                        staff(),
                                        { user_id: person.id },
                                        { onSuccess: () => setOpen(false) },
                                    )
                                }
                                className="flex min-h-14 w-full cursor-pointer items-center gap-3 rounded-md px-2 text-left outline-none hover:bg-neutral-100 focus-visible:bg-neutral-100"
                            >
                                <Avatar name={person.name} />
                                <span className="text-sm">
                                    <span className="block font-semibold">
                                        {person.name}
                                    </span>
                                    <span className="block text-[13px] text-quiet">
                                        {person.role}
                                    </span>
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            </DialogContent>
        </Dialog>
    );
}
