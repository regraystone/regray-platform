import { Head, router } from '@inertiajs/react';
import { ArrowLeftRight, LifeBuoy, LogOut, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import {
    BackLink,
    comingSoon,
    HubRow,
    HubSection,
} from '@/components/settings/ui';
import { PageHead, StaffButton } from '@/components/staff/ui';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { logout } from '@/routes';
import { edit, settings, show } from '@/routes/profile';

/**
 * The Settings hub, as in Regray: the account, where to get help, and this
 * session. Help & Support and Switch account are not built yet, so their rows
 * only say so. Log out asks first.
 */
export default function Settings() {
    const [loggingOut, setLoggingOut] = useState(false);
    const [processing, setProcessing] = useState(false);

    return (
        <>
            <Head title="Settings" />
            <div className="mx-auto w-full max-w-2xl">
                <BackLink href={show().url}>Back to profile</BackLink>
                <PageHead title="Settings">
                    Your account, help and this session
                </PageHead>

                <div className="mt-6 flex flex-col gap-6 sm:gap-8">
                    <HubSection title="Account">
                        <HubRow
                            icon={ShieldCheck}
                            title="Account & Security"
                            description="Your name, email, password and two-factor authentication"
                            href={edit().url}
                        />
                    </HubSection>

                    <HubSection title="Support">
                        <HubRow
                            icon={LifeBuoy}
                            title="Help & Support"
                            description="Get support, guides, and answers to common questions"
                            onClick={comingSoon}
                            tag="Soon"
                        />
                    </HubSection>

                    {/* Leaving the session is kept apart from the rest. */}
                    <HubSection title="Session">
                        <HubRow
                            icon={ArrowLeftRight}
                            title="Switch account"
                            description="Sign in with a different account"
                            onClick={comingSoon}
                            tag="Soon"
                        />
                        <HubRow
                            icon={LogOut}
                            title="Log out"
                            description="End this session on this device"
                            onClick={() => setLoggingOut(true)}
                        />
                    </HubSection>
                </div>
            </div>

            <Dialog open={loggingOut} onOpenChange={setLoggingOut}>
                <DialogContent className="bg-white text-neutral-950 scheme-light sm:max-w-md">
                    <DialogTitle className="font-display text-xl font-normal">
                        Log out?
                    </DialogTitle>
                    <DialogDescription className="text-sm text-quiet">
                        You’ll need to log in again to use your account.
                    </DialogDescription>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <StaffButton variant="outline">
                                Stay logged in
                            </StaffButton>
                        </DialogClose>
                        <StaffButton
                            variant="solid"
                            disabled={processing}
                            onClick={() => {
                                setProcessing(true);
                                router.flushAll();
                                router.post(
                                    logout(),
                                    {},
                                    { onFinish: () => setProcessing(false) },
                                );
                            }}
                        >
                            Log out
                        </StaffButton>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [
        { title: 'Profile', href: show() },
        { title: 'Settings', href: settings() },
    ],
};
