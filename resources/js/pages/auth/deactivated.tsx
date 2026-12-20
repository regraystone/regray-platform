import { Form, Head, Link } from '@inertiajs/react';
import { primaryButtonClass, textLinkClass } from '@/components/auth/fields';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { reactivate } from '@/routes/account';

/** A user who deactivated their account takes it back before it is deleted. */
export default function Deactivated({ deleteAfter }: { deleteAfter: string }) {
    return (
        <>
            <Head title="Your account is deactivated" />
            <div className="flex flex-col gap-7">
                <p className="border-y border-line py-5 text-[1.0625rem] text-ink-soft">
                    It will be deleted on{' '}
                    <strong className="font-semibold text-ink">
                        {new Date(deleteAfter).toLocaleDateString('en-PH', {
                            dateStyle: 'long',
                            timeZone: 'Asia/Manila',
                        })}
                    </strong>
                    . Reactivate it before then to keep it.
                </p>
                <Form {...reactivate.form()}>
                    {({ processing }) => (
                        <button
                            type="submit"
                            className={primaryButtonClass}
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Reactivate my account
                        </button>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    Not now?{' '}
                    <Link href={logout()} as="button" className={textLinkClass}>
                        Log out
                    </Link>
                </p>
            </div>
        </>
    );
}

Deactivated.layout = {
    eyebrow: 'Account',
    title: 'Your account is deactivated',
    description: 'You deactivated this account. Nothing has been deleted yet.',
};
