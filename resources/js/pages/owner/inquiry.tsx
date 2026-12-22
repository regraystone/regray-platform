import { Link, setLayoutProps } from '@inertiajs/react';
import { MessageCircleMore } from 'lucide-react';
import { useEffect, useState } from 'react';
import { InquiryView } from '@/components/staff/inquiry-view';
import type { InquiryProps, InquiryTab } from '@/components/staff/inquiry-view';
import { staffButton } from '@/components/staff/ui';
import { inquiries } from '@/routes/owner';
import { show } from '@/routes/owner/inquiries';
import { inbox } from '@/routes/staff';

/** An inquiry as the Owner reads it. Only its team changes it. */
export default function InquiryPage(props: InquiryProps) {
    const { reference, group_chat_id: chat } = props.inquiry;
    const [tab, setTab] = useState<InquiryTab>('overview');

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Inquiries', href: inquiries() },
                { title: reference, href: show(reference) },
            ],
        });
    }, [reference]);

    return (
        <InquiryView
            {...props}
            list={inquiries()}
            tab={tab}
            onTab={setTab}
            action={
                chat !== null && (
                    <Link
                        href={inbox({ query: { chat } })}
                        className={staffButton({ variant: 'outline' })}
                    >
                        <MessageCircleMore
                            aria-hidden={true}
                            className="size-4"
                        />
                        Read chat
                    </Link>
                )
            }
        />
    );
}

InquiryPage.layout = {
    breadcrumbs: [{ title: 'Inquiries', href: inquiries() }],
};
