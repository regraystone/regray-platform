import type { StatusBadge } from '@/types/marketing';
import type { Option } from '@/types/catalog';

/** The breadcrumbs of a Loyalty page. */
export const loyaltyCrumbs = (title: string, href: string) => ({
    breadcrumbs: [
        { title: 'Loyalty', href: '/admin/loyalty/points' },
        { title, href },
    ],
});

export type PointsRules = { value: number; minimum: number };

export type PointsEntry = {
    id: number;
    type: { value: string } & StatusBadge;
    points: number;
    worth: string;
    point_value: string;
    inquiry: string | null;
    date: string;
    at: string;
};

export type { Option };

const whole = new Intl.NumberFormat('en-PH');
const exact = new Intl.NumberFormat('en-PH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export const count = (value: number) => whole.format(value);

/** "₱1,500.00" */
export const pesos = (value: number) => `₱${exact.format(value)}`;

/** "₱1,000,000", with centavos only when there are some. */
export const amount = (value: number) =>
    Number.isInteger(value) ? `₱${whole.format(value)}` : pesos(value);

/** "+16,800" or "−3,120". */
export const signed = (points: number) =>
    `${points < 0 ? '−' : '+'}${whole.format(Math.abs(points))}`;

/** The whole points an amount earns, as LoyaltyTier::pointsFor() works them out. */
export const pointsFor = (order: number, rate: number, value: number) =>
    value > 0
        ? Math.floor(
              (order * Math.round(rate * 100)) /
                  (Math.round(value * 100) * 100),
          )
        : 0;
