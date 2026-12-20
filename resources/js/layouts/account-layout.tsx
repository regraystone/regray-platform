import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PublicLayout from '@/layouts/public-layout';
import StaffLayout from '@/layouts/staff-layout';
import type { BreadcrumbItem } from '@/types';

/** The account pages: inside the staff dashboard for staff, and inside the website for clients. */
export default function AccountLayout({
    breadcrumbs = [],
    children,
}: {
    breadcrumbs?: BreadcrumbItem[];
    children: ReactNode;
}) {
    const { staff } = usePage().props;

    return staff ? (
        <StaffLayout breadcrumbs={breadcrumbs}>{children}</StaffLayout>
    ) : (
        <PublicLayout>
            <div className="mx-auto w-full max-w-7xl px-4 py-8 sm:px-6 lg:px-8 lg:py-12">
                {children}
            </div>
        </PublicLayout>
    );
}
