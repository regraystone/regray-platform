import { Head, Link, setLayoutProps } from '@inertiajs/react';
import {
    Box,
    CalendarClock,
    FileText,
    PackageCheck,
    TriangleAlert,
    Undo2,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import {
    decisionBox,
    decisionGrid,
    decisionSide,
    nextOf,
    NextWaiting,
    Rows,
    WaitingCount,
    WaitingQueue,
} from '@/components/staff/decision-parts';
import { ProjectPhoto } from '@/components/staff/project-photo';
import { dangerItem, RowMenu } from '@/components/staff/row-actions';
import {
    ArrivalDialog,
    DamageDialog,
    DateDialog,
    MoveOnDialog,
    releasable,
    ReleaseDialog,
    ReturnsDialog,
    TakeBackDialog,
} from '@/components/staff/supply-dialogs';
import {
    ActionBar,
    Badge,
    EmptyRow,
    PageHead,
    Panel,
    StaffButton,
    staffButton,
} from '@/components/staff/ui';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';
import { inventory, releases } from '@/routes/supply';
import type { WaitingItem } from '@/types/marketing';
import type {
    PreorderBrief,
    ReleasedStock,
    ReleaseLine,
    ReleaseOrder,
    ReleaseSupply,
    ReturnOrder,
    SlabChoices,
} from '@/types/supply';

type Props = {
    waiting: WaitingItem[];
    url: string | null;
    order: ReleaseOrder | null;
    /** What a cancelled order has to give back. */
    returns: ReturnOrder | null;
    slabs: SlabChoices;
    inquiry_url: string | null;
};

/** The orders whose stone and supplies Supply Operations releases, one at a time. */
export default function Release({
    waiting,
    url,
    order,
    returns,
    slabs,
    inquiry_url,
}: Props) {
    const openUrl = url ?? undefined;
    const title = order && `${order.reference}${returns ? ' returns' : ''}`;

    useEffect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Material release', href: releases() },
                ...(title && url ? [{ title, href: url }] : []),
            ],
        });
    }, [title, url]);

    return (
        <>
            <Head
                title={
                    title ? `Material release, ${title}` : 'Material release'
                }
            />
            <PageHead
                title="Material release"
                badge={<WaitingCount count={waiting.length} />}
                action={
                    <NextWaiting
                        items={waiting}
                        url={openUrl}
                        label="Next order"
                    />
                }
            >
                Release stone and supplies to each project once its materials
                list or job order is in. You can release part of an order.
            </PageHead>

            {order && inquiry_url ? (
                <div className={decisionGrid}>
                    <WaitingQueue items={waiting} url={openUrl} />
                    <Order
                        key={order.reference}
                        order={order}
                        returns={returns}
                        slabs={slabs}
                        inquiry_url={inquiry_url}
                        next={nextOf(waiting, openUrl)}
                    />
                </div>
            ) : (
                <div className="rounded-md border border-neutral-200">
                    <EmptyRow>
                        Nothing to release. An order shows here once its
                        materials list or job order is in.
                    </EmptyRow>
                </div>
            )}
        </>
    );
}

Release.layout = {
    breadcrumbs: [{ title: 'Material release', href: releases() }],
};

/** The window that is open. */
type Opened =
    | { window: 'release' | 'returns' | 'move-on' }
    | {
          window: 'arrival';
          project: string;
          line: ReleaseLine;
          preorder: PreorderBrief;
      }
    | { window: 'date'; name: string; preorder: PreorderBrief }
    | { window: 'damage'; line: ReleaseLine; stock: ReleasedStock }
    | { window: 'take-back'; supply: ReleaseSupply }
    | { window: 'stone-back'; line: ReleaseLine; stock: ReleasedStock };

type Open = (opened: Opened) => void;

/** One order: its materials, what is left, and the button that releases them. */
function Order({
    order,
    returns,
    slabs,
    inquiry_url,
    next,
}: {
    order: ReleaseOrder;
    returns: ReturnOrder | null;
    slabs: SlabChoices;
    inquiry_url: string;
    next?: WaitingItem;
}) {
    const { reference, box, job_order } = order;
    const [opened, setOpened] = useState<Opened | null>(null);
    const close = (open: boolean) => !open && setOpened(null);
    const ready = releasable(order);
    const arriving = order.projects.flatMap((project) =>
        project.lines.flatMap((line) =>
            line.preorders.map((preorder) => ({
                project: project.name,
                line,
                preorder,
            })),
        ),
    )[0];
    // One that stopped takes no changes, except its returns.
    const canArrive = order.can_arrive && !returns;
    const canCorrect = order.can_correct && !returns;
    // Tools and leftovers come back after the work is done too.
    const mayTakeBack = order.can_take_back && !returns;
    const canTakeBack =
        mayTakeBack &&
        order.projects.some(
            (project) =>
                project.supplies.some((supply) => supply.out > 0) ||
                project.lines.some((line) => line.extra > 0),
        );

    const buttons: { label: string; opens: Opened; disabled?: boolean }[] = [];

    if (returns) {
        buttons.push({ label: 'Check returns', opens: { window: 'returns' } });
    } else {
        if (
            order.can_release ||
            (canCorrect && (ready.stone || ready.supplies))
        ) {
            buttons.push({
                label: ready.stone ? 'Release materials' : 'Release supplies',
                opens: { window: 'release' },
                disabled: !order.can_release,
            });
        }

        if (arriving && canArrive) {
            buttons.push({
                label: 'Record arrival',
                opens: { window: 'arrival', ...arriving },
            });
        }

        if (order.can_confirm) {
            buttons.push({
                label: 'Nothing left: move to Not started',
                opens: { window: 'move-on' },
            });
        }
    }

    const actions = buttons.map(({ label, opens, disabled }, index) => (
        <StaffButton
            key={label}
            size="bar"
            variant={index === 0 ? 'solid' : 'outline'}
            disabled={disabled}
            aria-describedby={disabled ? 'release-blocker' : undefined}
            onClick={() => setOpened(opens)}
        >
            {label}
        </StaffButton>
    ));

    return (
        <>
            <div className="flex min-w-0 flex-col gap-5 max-lg:contents">
                <section
                    aria-labelledby="order-title"
                    className="flex items-start justify-between gap-4 max-lg:order-1 max-lg:flex-col max-lg:items-stretch lg:border-b lg:border-neutral-200 lg:pb-5"
                >
                    <div className="min-w-0 flex-1">
                        <div className="flex items-center justify-between gap-3">
                            <span className="flex flex-wrap gap-2">
                                <Badge {...order.kind} />
                                <Badge {...order.status} />
                            </span>
                            {order.days && (
                                <p className="shrink-0 text-[13px] text-quiet lg:hidden">
                                    {order.days}
                                </p>
                            )}
                        </div>
                        <h2
                            id="order-title"
                            className="mt-2.5 text-xl leading-tight font-bold tracking-[-0.03em] lg:text-[22px]"
                        >
                            {order.heading}
                        </h2>
                        <p className="mt-0.5 text-sm text-quiet">
                            For {order.client}
                            {job_order && ` · ${job_order.number}`}
                            {returns
                                ? ' · order cancelled, refund paid'
                                : order.target_date &&
                                  ` · target date ${order.target_date}`}
                        </p>
                    </div>
                    <div className="grid shrink-0 auto-cols-fr grid-flow-col gap-2">
                        <Link
                            href={inquiry_url}
                            className={staffButton({
                                variant: 'outline',
                                size: 'tap',
                            })}
                        >
                            <FileText
                                aria-hidden={true}
                                className="size-4 max-lg:hidden"
                            />
                            Open inquiry
                        </Link>
                        {next && (
                            <Link
                                href={next.url}
                                className={staffButton({
                                    variant: 'outline',
                                    size: 'tap',
                                    className: 'lg:hidden',
                                })}
                            >
                                Next order
                            </Link>
                        )}
                    </div>
                </section>

                <div
                    className={cn(
                        'flex min-w-0 flex-col gap-5 max-lg:order-3',
                        buttons.length > 1
                            ? 'max-lg:pb-44'
                            : buttons.length === 1
                              ? 'max-lg:pb-32'
                              : 'max-lg:pb-6',
                    )}
                >
                    {order.blocker && !returns && (
                        <p
                            id="release-blocker"
                            className="flex items-start gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3.5 text-sm text-amber-900 lg:px-5"
                        >
                            <TriangleAlert
                                aria-hidden={true}
                                className="mt-0.5 size-5 shrink-0"
                            />
                            <span>{order.blocker}</span>
                        </p>
                    )}

                    {order.projects.length === 0 && (
                        <div className="rounded-md border border-neutral-200">
                            <EmptyRow>
                                Nothing on this order comes from the inventory.
                            </EmptyRow>
                        </div>
                    )}
                    {order.projects.map((project) => (
                        <Panel
                            key={project.id}
                            boxed
                            title={project.name}
                            aside={project.service}
                            bodyClassName="divide-y divide-neutral-200"
                        >
                            {project.lines.map((line) => (
                                <Line
                                    key={line.item_id}
                                    line={line}
                                    project={project.name}
                                    canArrive={canArrive}
                                    canCorrect={canCorrect}
                                    canTakeBack={mayTakeBack}
                                    open={setOpened}
                                />
                            ))}
                            {project.supplies.map((supply) => (
                                <Supply
                                    key={supply.id}
                                    supply={supply}
                                    canCorrect={canCorrect}
                                    canTakeBack={mayTakeBack}
                                    open={setOpened}
                                />
                            ))}
                        </Panel>
                    ))}

                    {job_order?.file && (
                        <Panel
                            boxed
                            title={`Job order ${job_order.number}`}
                            bodyClassName="p-4 lg:p-5"
                        >
                            <a
                                href={job_order.file.url}
                                target="_blank"
                                rel="noreferrer"
                                className="flex items-center gap-3 rounded-md border border-neutral-200 p-3"
                            >
                                <FileText
                                    aria-hidden={true}
                                    className="size-5 shrink-0"
                                />
                                <span className="min-w-0">
                                    <span className="block truncate text-sm font-semibold">
                                        {job_order.file.name}
                                    </span>
                                    <span className="text-[13px] text-quiet">
                                        {job_order.file.size}
                                    </span>
                                </span>
                            </a>
                        </Panel>
                    )}
                </div>
            </div>

            <section
                aria-labelledby="release-box"
                className={cn(decisionBox, decisionSide, 'max-lg:order-2')}
            >
                <div>
                    <h2
                        id="release-box"
                        className="text-xs leading-4 font-bold tracking-[0.05em] uppercase"
                    >
                        {box.title}
                    </h2>
                    <p className="mt-2 font-display text-[28px] leading-[1.1] font-semibold tracking-[-0.04em] lg:mt-2.5 lg:text-[32px]">
                        {box.figure}
                    </p>
                    <p className="mt-0.5 text-[13px] text-quiet">{box.note}</p>
                </div>
                <Rows
                    rows={box.rows}
                    className="border-t border-neutral-200 pt-1.5 lg:pt-2"
                />
                {box.facts.length > 0 && (
                    <Rows
                        rows={box.facts}
                        className="rounded-md bg-neutral-100 px-3 py-1.5 lg:px-3.5 lg:py-2"
                    />
                )}
                <div className="flex flex-col gap-2">
                    <div className="flex flex-col gap-2 empty:hidden max-lg:hidden">
                        {actions}
                    </div>
                    {job_order?.file && (
                        <a
                            href={job_order.file.url}
                            target="_blank"
                            rel="noreferrer"
                            className={staffButton({
                                variant: 'outline',
                                size: 'bar',
                            })}
                        >
                            Open job order
                        </a>
                    )}
                </div>
                {(buttons.length > 0 || canTakeBack) && (
                    <p className="-mt-1 text-[13px] text-quiet">
                        {returns
                            ? 'You choose where each one goes in a window, then confirm.'
                            : buttons.length > 0
                              ? 'It asks you to confirm in a window first.'
                              : 'To take something back, open the menu beside it.'}
                    </p>
                )}
            </section>

            {buttons.length > 0 && (
                <ActionBar>
                    <p className="flex justify-between gap-3 text-sm">
                        <span>{box.title}</span>
                        <span className="font-semibold">{box.figure}</span>
                    </p>
                    {actions}
                </ActionBar>
            )}

            {opened?.window === 'release' && (
                <ReleaseDialog order={order} onOpenChange={close} />
            )}
            {opened?.window === 'returns' && returns && (
                <ReturnsDialog order={returns} onOpenChange={close} />
            )}
            {opened?.window === 'move-on' && (
                <MoveOnDialog reference={reference} onOpenChange={close} />
            )}
            {opened?.window === 'arrival' && (
                <ArrivalDialog
                    reference={reference}
                    project={opened.project}
                    line={opened.line}
                    preorder={opened.preorder}
                    slabs={slabs}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'date' && (
                <DateDialog
                    preorder={opened.preorder}
                    name={opened.name}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'damage' && (
                <DamageDialog
                    reference={reference}
                    line={opened.line}
                    stock={opened.stock}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'take-back' && (
                <TakeBackDialog
                    reference={reference}
                    supply={opened.supply}
                    onOpenChange={close}
                />
            )}
            {opened?.window === 'stone-back' && (
                <TakeBackDialog
                    reference={reference}
                    line={opened.line}
                    stock={opened.stock}
                    onOpenChange={close}
                />
            )}
        </>
    );
}

/** The photo, name, need and state of a stone, a piece of furniture or a supply. */
function Material({
    photo,
    name,
    text,
    badges,
    menu,
    children,
}: {
    photo: ReactNode;
    name: string;
    text: string;
    badges: ReactNode;
    menu?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-2.5 px-4 py-3.5 lg:px-5">
            <div className="flex items-center gap-3 lg:gap-3.5">
                {photo}
                <div className="flex min-w-0 flex-1 flex-col gap-1.5 lg:flex-row lg:items-center lg:gap-3.5">
                    <div className="min-w-0 flex-1">
                        <p className="font-semibold break-words">{name}</p>
                        <p className="text-[13px] text-quiet">{text}</p>
                    </div>
                    <span className="flex shrink-0 flex-wrap gap-1.5">
                        {badges}
                    </span>
                </div>
                {menu}
            </div>
            {children}
        </div>
    );
}

/** A grey box under a material: a slab, a release or a preorder. */
function Detail({
    title,
    text,
    children,
}: {
    title: string;
    text: string | null;
    children?: ReactNode;
}) {
    return (
        <div className="flex items-center justify-between gap-3 rounded-md bg-neutral-100 px-3.5 py-2.5 text-sm">
            <div className="min-w-0">
                <p className="font-semibold break-words">{title}</p>
                {text && <p className="text-[13px] text-quiet">{text}</p>}
            </div>
            {children}
        </div>
    );
}

/** What a stone needs once a revision took it out of the order. */
const notInOrder = 'Not in the order now';

/** One stone or piece of furniture: what it needs, what went out and what waits. */
function Line({
    line,
    project,
    canArrive,
    canCorrect,
    canTakeBack,
    open,
}: {
    line: ReleaseLine;
    project: string;
    canArrive: boolean;
    canCorrect: boolean;
    canTakeBack: boolean;
    open: Open;
}) {
    const held = line.left > 0 ? line.options.filter((one) => one.held) : [];
    const isRemoved = line.need === notInOrder;
    const isMissing =
        canCorrect &&
        line.kind !== 'furniture' &&
        line.left > 0 &&
        line.preorders.length === 0 &&
        line.options.length === 0;
    const isOne = line.preorders.length === 1;
    const preorderMenu = (preorder: PreorderBrief) =>
        canArrive && (
            <RowMenu name={line.name}>
                <DropdownMenuItem
                    onSelect={() =>
                        open({ window: 'arrival', project, line, preorder })
                    }
                >
                    <PackageCheck aria-hidden={true} /> Record arrival
                </DropdownMenuItem>
                <DropdownMenuItem
                    onSelect={() =>
                        open({ window: 'date', name: line.name, preorder })
                    }
                >
                    <CalendarClock aria-hidden={true} /> Change expected date
                </DropdownMenuItem>
            </RowMenu>
        );

    return (
        <Material
            photo={
                <ProjectPhoto src={line.photo} className="size-12 lg:size-14" />
            }
            name={line.name}
            text={`${isRemoved ? '' : 'Needs '}${line.need}${line.details ? `. ${line.details}` : ''}`}
            badges={
                <>
                    {line.extra > 0 ? (
                        <Badge
                            label={`${line.extra} to take back`}
                            tone="amber"
                        />
                    ) : (
                        <Badge {...line.state} />
                    )}
                    {line.preorders.some((preorder) => preorder.late) && (
                        <Badge label="Late" tone="rose" />
                    )}
                </>
            }
            menu={isOne && preorderMenu(line.preorders[0])}
        >
            {line.released.map((one) => (
                <Detail
                    key={one.stock_item_id}
                    title={[one.label, one.amount].filter(Boolean).join(', ')}
                    text={one.by && `Released by ${one.by}, ${one.when}`}
                >
                    {((canTakeBack && line.extra > 0) ||
                        (canCorrect && !isRemoved)) && (
                        <RowMenu name={one.label}>
                            {canTakeBack && line.extra > 0 && (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        open({
                                            window: 'stone-back',
                                            line,
                                            stock: one,
                                        })
                                    }
                                >
                                    <Undo2 aria-hidden={true} /> Take back
                                </DropdownMenuItem>
                            )}
                            {canCorrect && !isRemoved && (
                                <DropdownMenuItem
                                    onSelect={() =>
                                        open({
                                            window: 'damage',
                                            line,
                                            stock: one,
                                        })
                                    }
                                    className={dangerItem}
                                >
                                    <TriangleAlert aria-hidden={true} /> Report
                                    damage
                                </DropdownMenuItem>
                            )}
                        </RowMenu>
                    )}
                </Detail>
            ))}
            {held.map((one) => (
                <Detail
                    key={one.id}
                    title={one.label}
                    text="Held for this order"
                />
            ))}
            {line.preorders.map((preorder) => (
                <Detail
                    key={preorder.id}
                    title={[
                        !isOne && preorder.quantity,
                        preorder.expected
                            ? `Expected ${preorder.expected}`
                            : 'No expected date yet',
                    ]
                        .filter(Boolean)
                        .join(', ')}
                    text="Ordered outside the system. When it arrives, record it here. It is then held for this order."
                >
                    {!isOne && preorderMenu(preorder)}
                </Detail>
            ))}
            {isMissing && (
                <Detail
                    title="Not in stock"
                    text={
                        line.returned
                            ? 'There was only one. Sales can change the order.'
                            : 'Add it to the inventory first, then release it.'
                    }
                >
                    {!line.returned && <OpenInventory />}
                </Detail>
            )}
        </Material>
    );
}

/** A supply the installers listed. */
function Supply({
    supply,
    canCorrect,
    canTakeBack,
    open,
}: {
    supply: ReleaseSupply;
    canCorrect: boolean;
    canTakeBack: boolean;
    open: Open;
}) {
    const { short } = supply;

    return (
        <Material
            photo={
                <span className="grid size-12 shrink-0 place-items-center rounded-md bg-neutral-100 text-quiet lg:size-14">
                    <Box aria-hidden={true} className="size-4" />
                </span>
            }
            name={supply.name}
            text={`Needs ${supply.need}${supply.left > 0 ? `, ${supply.in_stock} in stock` : ''}. Listed by ${supply.added_by}, ${supply.added}`}
            badges={<Badge {...supply.state} />}
        >
            {supply.out > 0 && (
                <Detail
                    title={`${supply.released} released`}
                    text={supply.released_by}
                >
                    {canTakeBack && (
                        <RowMenu name={supply.name}>
                            <DropdownMenuItem
                                onSelect={() =>
                                    open({ window: 'take-back', supply })
                                }
                            >
                                <Undo2 aria-hidden={true} /> Take back
                            </DropdownMenuItem>
                        </RowMenu>
                    )}
                </Detail>
            )}
            {canCorrect && short > 0 && (
                <Detail
                    title={`${short} more needed`}
                    text={
                        supply.left <= supply.in_stock
                            ? 'What is in stock covers another project. Add more to the inventory to release both.'
                            : 'Add it to the inventory first, then release it.'
                    }
                >
                    <OpenInventory />
                </Detail>
            )}
        </Material>
    );
}

function OpenInventory() {
    return (
        <Link
            href={inventory()}
            className={staffButton({
                variant: 'outline',
                size: 'tap',
                className: 'shrink-0',
            })}
        >
            Open inventory
        </Link>
    );
}
