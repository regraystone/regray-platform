import {
    Check,
    Clock,
    Flag,
    Hammer,
    HardHat,
    MapPin,
    Pause,
    Store,
    Target,
    TriangleAlert,
    Truck,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type {
    CalendarKind,
    CalendarState,
    CalendarVisit,
} from '@/types/calendar';

/** The colour of each kind: full, as an outline, and pale. */
export const kinds: Record<
    CalendarKind,
    {
        label: string;
        icon: LucideIcon;
        full: string;
        line: string;
        pale: string;
    }
> = {
    showroom: {
        label: 'Showroom visit',
        icon: Store,
        full: 'border-violet-700 bg-violet-700',
        line: 'border-violet-700 text-violet-900',
        pale: 'bg-violet-100 text-violet-900',
    },
    site: {
        label: 'Site visit',
        icon: MapPin,
        full: 'border-teal-700 bg-teal-700',
        line: 'border-teal-700 text-teal-900',
        pale: 'bg-teal-100 text-teal-900',
    },
    delivery: {
        label: 'Delivery or pickup',
        icon: Truck,
        full: 'border-blue-700 bg-blue-700',
        line: 'border-blue-700 text-blue-900',
        pale: 'bg-blue-100 text-blue-900',
    },
    project: {
        label: 'Project days',
        icon: Hammer,
        full: 'border-orange-700 bg-orange-700',
        line: 'border-orange-700 text-orange-900',
        pale: 'bg-orange-100 text-orange-900',
    },
    installer: {
        label: 'Installation days',
        icon: HardHat,
        full: 'border-pink-700 bg-pink-700',
        line: 'border-pink-700 text-pink-900',
        pale: 'bg-pink-100 text-pink-900',
    },
    completion: {
        label: 'Target completion',
        icon: Flag,
        full: 'border-green-700 bg-green-700',
        line: 'border-green-700 text-green-900',
        pale: 'bg-green-100 text-green-900',
    },
    target: {
        label: 'Client’s target date',
        icon: Target,
        full: 'border-slate-600 bg-slate-600',
        line: 'border-slate-600 text-slate-800',
        pale: 'bg-slate-200 text-slate-800',
    },
};

export const states: Record<
    CalendarState,
    { label: string; icon: LucideIcon | null }
> = {
    confirmed: { label: 'Confirmed or approved', icon: null },
    waiting: { label: 'Waiting for an answer', icon: Clock },
    attention: { label: 'Needs attention', icon: TriangleAlert },
    done: { label: 'Done', icon: Check },
    delayed: { label: 'Delayed', icon: null },
    hold: { label: 'On hold', icon: Pause },
};

/** The colour says what a schedule is, its style how it stands. */
export function look(kind: CalendarKind, state: CalendarState): string {
    const { full, line, pale } = kinds[kind];

    switch (state) {
        case 'waiting':
            return `border-2 border-dashed bg-white ${line}`;
        case 'done':
            return `border border-transparent ${pale}`;
        case 'hold':
            return `border ${pale} ${line} bg-[repeating-linear-gradient(135deg,transparent_0_7px,#fff_7px_12px)]`;
        case 'delayed':
            return `border text-white ${full} border-l-6 border-l-red-600 shadow-[inset_2px_0_0_#fff]`;
        default:
            return `border text-white ${full}`;
    }
}

/** How it stands, in words. */
export function standing({
    kind,
    state,
    word,
}: Pick<CalendarVisit, 'kind' | 'state' | 'word'>): string {
    if (word) {
        return word;
    }

    if (state !== 'confirmed') {
        return states[state].label;
    }

    return kind === 'target'
        ? 'Asked for'
        : kind === 'showroom' || kind === 'site'
          ? 'Confirmed'
          : 'Approved';
}
