import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { KeyboardEvent } from 'react';
import { inputClass } from '@/components/staff/ui';
import { cn } from '@/lib/utils';

/** A text box that suggests matches as you type, and hands over the one picked. */
export function SearchBox<T>({
    id,
    label,
    placeholder,
    search,
    minLength = 2,
    optionKey,
    optionLabel,
    optionNote,
    onPick,
    initial = '',
    clearOnPick = false,
    invalid = false,
    emptyText = 'Nothing found. Check the spelling.',
}: {
    id: string;
    /** Read out when no <label> points at the box. */
    label?: string;
    placeholder?: string;
    /** Must stay the same function between renders. */
    search: (text: string, signal: AbortSignal) => Promise<T[]>;
    minLength?: number;
    optionKey: (option: T) => string | number;
    optionLabel: (option: T) => string;
    optionNote?: (option: T) => string | null;
    onPick: (option: T) => void;
    initial?: string;
    clearOnPick?: boolean;
    invalid?: boolean;
    emptyText?: string;
}) {
    const [text, setText] = useState(initial);
    const [options, setOptions] = useState<T[] | null>(null);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const listId = `${id}-options`;
    const ready = text.trim().length >= minLength;

    useEffect(() => {
        if (!open || !ready) {
            return;
        }

        const controller = new AbortController();
        const timer = setTimeout(() => {
            search(text.trim(), controller.signal)
                .then((found) => {
                    setOptions(found);
                    setActive(0);
                })
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setOptions([]);
                    }
                });
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [text, open, ready, search]);

    const shown = open && ready ? options : null;

    const pick = (option: T) => {
        setText(clearOnPick ? '' : optionLabel(option));
        setOptions(null);
        setOpen(false);
        onPick(option);
    };

    const onKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter') {
            // Enter picks a match. It never sends the form around it.
            event.preventDefault();

            if (shown?.[active]) {
                pick(shown[active]);
            }
        } else if (
            (event.key === 'ArrowDown' || event.key === 'ArrowUp') &&
            shown?.length
        ) {
            event.preventDefault();
            setActive(
                (active + (event.key === 'ArrowDown' ? 1 : -1) + shown.length) %
                    shown.length,
            );
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    };

    return (
        <div className="relative">
            <Search
                aria-hidden={true}
                className="pointer-events-none absolute top-3.5 left-3 size-4"
            />
            <input
                id={id}
                role="combobox"
                aria-label={label}
                aria-expanded={shown !== null}
                aria-controls={listId}
                aria-autocomplete="list"
                aria-activedescendant={
                    shown?.length ? `${listId}-${active}` : undefined
                }
                aria-invalid={invalid}
                autoComplete="off"
                placeholder={placeholder}
                value={text}
                onChange={(event) => {
                    setText(event.target.value);
                    setOpen(true);
                }}
                onBlur={() => setOpen(false)}
                onKeyDown={onKeyDown}
                className={cn(inputClass, 'pl-10')}
            />
            {shown !== null && (
                <ul
                    id={listId}
                    role="listbox"
                    className="absolute inset-x-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-md border border-neutral-300 bg-white py-1 shadow-lg"
                >
                    {shown.length === 0 && (
                        <li className="px-3 py-2.5 text-sm text-quiet">
                            {emptyText}
                        </li>
                    )}
                    {shown.map((option, index) => (
                        <li
                            key={optionKey(option)}
                            id={`${listId}-${index}`}
                            role="option"
                            aria-selected={index === active}
                            // Keeps the box focused, so the click is not lost to its blur.
                            onMouseDown={(event) => event.preventDefault()}
                            onMouseEnter={() => setActive(index)}
                            onClick={() => pick(option)}
                            className={cn(
                                'cursor-pointer px-3 py-2.5 text-sm',
                                index === active && 'bg-neutral-100',
                            )}
                        >
                            {optionLabel(option)}
                            {optionNote?.(option) && (
                                <span className="text-quiet">
                                    , {optionNote(option)}
                                </span>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
