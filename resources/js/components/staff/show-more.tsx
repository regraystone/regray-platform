import { router } from '@inertiajs/react';
import { StaffButton } from '@/components/staff/ui';

const STEP = 10;

/** "Showing 10 of 14", and a button for the next ones. */
export function ShowMore({ shown, total }: { shown: number; total: number }) {
    if (total <= shown) {
        return null;
    }

    const more = Math.min(STEP, total - shown);

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-[13px] text-quiet lg:px-5">
            <p>
                Showing {shown} of {total}
            </p>
            <StaffButton
                variant="outline"
                size="small"
                onClick={() => router.reload({ data: { show: shown + STEP } })}
            >
                Show {more} more
            </StaffButton>
        </div>
    );
}
