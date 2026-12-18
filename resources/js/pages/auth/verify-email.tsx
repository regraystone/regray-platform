import { Form, Head, Link, usePage, usePoll } from '@inertiajs/react';
import {
    StatusMessage,
    primaryButtonClass,
    textLinkClass,
} from '@/components/auth/fields';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const { auth } = usePage().props;

    // Once the link is opened, here or on a phone, the next reload moves on.
    usePoll(5000);

    return (
        <>
            <Head title="Verify your email" />
            <div className="flex flex-col gap-7">
                <StatusMessage>
                    {status === 'verification-link-sent' &&
                        'We sent a new link to your email.'}
                </StatusMessage>
                {auth.user && (
                    <div className="flex flex-col gap-1.5 border-y border-line py-5">
                        <span className="text-[0.9375rem] font-semibold text-ink-soft">
                            Sent to
                        </span>
                        <span className="text-lg break-all">
                            {auth.user.email}
                        </span>
                    </div>
                )}
                <p className="text-[0.9375rem] leading-relaxed text-ink-soft">
                    Can’t find it? Check your spam folder, or send a new link.
                </p>
                <Form {...send.form()}>
                    {({ processing }) => (
                        <button
                            type="submit"
                            className={primaryButtonClass}
                            disabled={processing}
                        >
                            {processing && <Spinner />}
                            Resend verification email
                        </button>
                    )}
                </Form>
                <p className="text-[1.0625rem] text-ink-soft">
                    Wrong account?{' '}
                    <Link href={logout()} as="button" className={textLinkClass}>
                        Log out
                    </Link>
                </p>
            </div>
        </>
    );
}

VerifyEmail.layout = {
    eyebrow: 'One more step',
    title: 'Verify your email',
    description:
        'We sent a link to your inbox. Open it here or on your phone to confirm your address and finish setting up your account. This page moves on by itself once you have.',
};
