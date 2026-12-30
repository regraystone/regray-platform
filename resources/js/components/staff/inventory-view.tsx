import { Box, Gem, Sofa } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    ViewButton,
    ViewDialog,
    ViewSection,
} from '@/components/staff/row-actions';
import { Facts } from '@/components/staff/supply-window';
import { Badge, StaffButton } from '@/components/staff/ui';
import { cn } from '@/lib/utils';
import type { StatusBadge } from '@/types/marketing';
import type {
    InventoryRow,
    StockHistory,
    StockPhoto,
    StockPiece,
} from '@/types/supply';

/** What is the same for every piece of a stone: its type, brand and origin. */
const shared = ['Stone type', 'Brand', 'Origin'];

const factOf = (row: InventoryRow, name: string) =>
    row.facts.find(([label]) => label === name)?.[1];

const icons = { stone: Gem, furniture: Sofa, material: Box };

/** The small photo of a row, or an icon for its kind. */
export function ItemPhoto({
    src,
    kind,
}: {
    src: string | null | undefined;
    kind: InventoryRow['kind'];
}) {
    const Icon = icons[kind];

    return src ? (
        <img
            src={src}
            alt=""
            loading="lazy"
            className="size-11 shrink-0 rounded-md object-cover"
        />
    ) : (
        <span className="grid size-11 shrink-0 place-items-center rounded-md bg-neutral-100 text-quiet">
            <Icon aria-hidden={true} className="size-4" />
        </span>
    );
}

export function Badges({ badges }: { badges: StatusBadge[] }) {
    return badges.map((badge) => <Badge key={badge.label} {...badge} />);
}

const offWebsite: StatusBadge = { label: 'Not on the website', tone: 'amber' };

/** The states of a row, or of one piece of it, and whether clients see it. */
export const badgesOf = (row: InventoryRow, states = row.states) =>
    row.on_website || row.kind === 'material'
        ? states
        : [...states, offWebsite];

/** The main photo, and the others to look at one by one. */
export function Gallery({
    photos,
    name,
    whole = false,
}: {
    photos: StockPhoto[];
    name: string;
    /** Furniture is shown whole. Stone fills the frame. */
    whole?: boolean;
}) {
    const [at, setAt] = useState(0);
    const shown = photos[at];

    return (
        shown && (
            <>
                <img
                    src={shown.url}
                    alt={photos.length > 1 ? `${name}, photo ${at + 1}` : name}
                    className={cn(
                        'h-50 w-full rounded-md sm:h-65',
                        whole ? 'object-contain' : 'object-cover',
                    )}
                />
                {photos.length > 1 && (
                    <div className="grid grid-cols-4 gap-2 sm:grid-cols-6">
                        {photos.map((photo, index) => (
                            <button
                                key={photo.id}
                                type="button"
                                aria-label={`Show photo ${index + 1}`}
                                aria-pressed={index === at}
                                onClick={() => setAt(index)}
                                className={cn(
                                    'h-14 cursor-pointer overflow-hidden rounded-md border outline-none focus-visible:ring-2 focus-visible:ring-blue-600 focus-visible:ring-offset-2',
                                    index === at
                                        ? 'border-2 border-neutral-900'
                                        : 'border-neutral-200',
                                )}
                            >
                                <img
                                    src={photo.url}
                                    alt=""
                                    className="size-full object-cover"
                                />
                            </button>
                        ))}
                    </div>
                )}
            </>
        )
    );
}

const LATEST = 5;

/** What happened, the latest first. */
export function History({ history }: { history: StockHistory[] }) {
    const [showsAll, setShowsAll] = useState(false);
    const shown = showsAll ? history : history.slice(0, LATEST);
    const older = history.length - shown.length;

    return (
        <ViewSection title="History">
            {history.length === 0 ? (
                <p className="text-quiet">Nothing happened to it yet.</p>
            ) : (
                <ol>
                    {shown.map((entry, index) => (
                        <li
                            key={entry.id}
                            className="group relative pb-4 pl-[22px] last:pb-0"
                        >
                            <span
                                aria-hidden={true}
                                className="absolute top-3 -bottom-2 left-1 w-px bg-neutral-300 group-last:hidden"
                            />
                            <span
                                aria-hidden={true}
                                className={cn(
                                    'absolute top-1.5 left-0 size-[9px] rounded-full',
                                    index === 0
                                        ? 'bg-neutral-900'
                                        : 'bg-neutral-400',
                                )}
                            />
                            <p className="font-semibold">{entry.title}</p>
                            {entry.text && (
                                <p className="break-words">{entry.text}</p>
                            )}
                            <p className="text-[13px] text-quiet">
                                {[entry.by, entry.when]
                                    .filter(Boolean)
                                    .join(', ')}
                            </p>
                        </li>
                    ))}
                </ol>
            )}
            {older > 0 && (
                <button
                    type="button"
                    onClick={() => setShowsAll(true)}
                    className="min-h-11 cursor-pointer self-start rounded-xs font-semibold underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-neutral-950"
                >
                    Show {older} older
                </button>
            )}
        </ViewSection>
    );
}

/** The buttons of a view, or Close when nothing can be done. */
function Actions({
    actions,
    onClose,
}: {
    actions: (false | [string, () => void])[];
    onClose: () => void;
}) {
    const allowed = actions.filter((action) => action !== false);

    return (allowed.length > 0 ? allowed : [['Close', onClose] as const]).map(
        ([label, onClick]) => (
            <StaffButton key={label} variant="outline" onClick={onClick}>
                {label}
            </StaffButton>
        ),
    );
}

type ViewProps = {
    row: InventoryRow;
    /** Its buttons. A false one is not allowed now. */
    actions: (false | [string, () => void])[];
    onOpenChange: (open: boolean) => void;
};

/** Each piece of a row, with its number and state. */
export function PieceList({
    row,
    actions,
}: {
    row: InventoryRow;
    /** The eye and the dots of a piece. */
    actions?: (piece: StockPiece) => ReactNode;
}) {
    return (
        <ul className="divide-y divide-neutral-200 rounded-md border border-neutral-200">
            {row.pieces.map((piece) => (
                <li
                    key={piece.id}
                    className="flex items-center gap-2 py-1.5 pr-1 pl-2"
                >
                    <ItemPhoto kind={row.kind} src={piece.photos[0]?.url} />
                    <span className="flex min-w-0 flex-1 flex-col items-start gap-x-2 gap-y-0.5 sm:flex-row sm:items-center sm:justify-between">
                        <span className="max-w-full min-w-0">
                            <span className="block font-semibold break-words">
                                {piece.label}
                            </span>
                            <span className="block text-[13px] break-words text-quiet">
                                {[
                                    piece.code,
                                    piece.reserved > 0 &&
                                        piece.held_for &&
                                        `for ${piece.held_for}`,
                                ]
                                    .filter(Boolean)
                                    .join(', ')}
                            </span>
                        </span>
                        <Badge {...piece.state} />
                    </span>
                    {actions && <span className="flex">{actions(piece)}</span>}
                </li>
            ))}
        </ul>
    );
}

/** A row: stones that are counted together, a piece of furniture or a material. */
export function RowView({
    row,
    actions,
    menu,
    onView,
    onOpenChange,
}: ViewProps & {
    /** The three dots of a stone's piece. */
    menu?: (piece: StockPiece) => ReactNode;
    onView?: (piece: StockPiece) => void;
}) {
    const isStone = row.kind === 'stone';
    const isFurniture = row.kind === 'furniture';
    const origin = factOf(row, 'Origin');
    const about = [
        factOf(row, 'Stone type'),
        factOf(row, 'Brand'),
        origin && `from ${origin}`,
    ]
        .filter(Boolean)
        .join(', ');
    const photo = row.photo ?? row.pieces[0]?.photos[0]?.url;

    return (
        <ViewDialog
            open
            onOpenChange={onOpenChange}
            title={(isFurniture && row.code) || row.name}
            badge={<Badges badges={badgesOf(row)} />}
            description={
                isFurniture ? row.name : (isStone && about) || row.kind_label
            }
            footer={
                <Actions
                    actions={actions}
                    onClose={() => onOpenChange(false)}
                />
            }
        >
            {isStone && photo && (
                <Gallery photos={[{ id: 0, url: photo }]} name={row.name} />
            )}
            {isFurniture && (
                <Gallery
                    whole
                    photos={row.pieces[0]?.photos ?? []}
                    name={row.name}
                />
            )}
            <ViewSection title="Details">
                <Facts
                    items={row.facts.filter(
                        ([label]) => !isStone || !shared.includes(label),
                    )}
                />
            </ViewSection>
            {isFurniture && row.description && (
                <ViewSection title="Description">
                    <p className="break-words whitespace-pre-line">
                        {row.description}
                    </p>
                </ViewSection>
            )}
            {isStone && (
                <ViewSection title="Each piece">
                    <PieceList
                        row={row}
                        actions={(piece) => (
                            <>
                                <ViewButton
                                    name={piece.code ?? piece.label}
                                    onClick={() => onView?.(piece)}
                                />
                                {menu?.(piece) || (
                                    <span
                                        aria-hidden={true}
                                        className="size-11 max-sm:hidden"
                                    />
                                )}
                            </>
                        )}
                    />
                </ViewSection>
            )}
            <History history={row.history} />
        </ViewDialog>
    );
}

/** One stone, with its own label, photos and history. */
export function PieceView({
    row,
    piece,
    actions,
    onOpenChange,
}: ViewProps & { piece: StockPiece }) {
    const amount = (value: number) =>
        value > 0 && piece.unit !== null ? `${value} ${piece.unit}` : null;
    const facts: [string, string | null][] = [
        ['Size', piece.size],
        [
            'Finish',
            piece.finished || piece.unit !== null
                ? piece.finish
                : 'Not finished yet, so it can fill an order for any finish',
        ],
        ...row.facts.filter(([label]) => ['Brand', 'Origin'].includes(label)),
        ['Held for', piece.reserved > 0 ? piece.held_for : null],
        ['Available', amount(piece.available)],
        ['With projects', amount(piece.released)],
        ['Damaged', amount(piece.damaged)],
    ];

    return (
        <ViewDialog
            open
            onOpenChange={onOpenChange}
            title={piece.label}
            badge={<Badges badges={badgesOf(row, [piece.state])} />}
            description={[piece.code, factOf(row, 'Stone type')?.toLowerCase()]
                .filter(Boolean)
                .join(', ')}
            footer={
                <Actions
                    actions={actions}
                    onClose={() => onOpenChange(false)}
                />
            }
        >
            <Gallery photos={piece.photos} name={piece.label} />
            <ViewSection title="Details">
                <Facts
                    items={facts.filter(
                        (fact): fact is [string, string] => fact[1] !== null,
                    )}
                />
            </ViewSection>
            <History history={piece.history} />
        </ViewDialog>
    );
}
