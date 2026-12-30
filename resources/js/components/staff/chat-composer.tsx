import { useForm } from '@inertiajs/react';
import { Paperclip, SendHorizontal, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { FILE_TYPES, fileProblem } from '@/components/staff/file-picker';
import { FieldError, inputClass, StaffButton } from '@/components/staff/ui';
import { MB, useUploadLimits } from '@/hooks/use-upload-limits';
import type { UploadLimits } from '@/hooks/use-upload-limits';
import { cn } from '@/lib/utils';
import { send } from '@/routes/staff/inbox';
import { update } from '@/routes/staff/messages';
import type { ChatMessage } from '@/types/chat';

/** The message being answered or corrected. */
export type ComposerTarget = { mode: 'reply' | 'edit'; message: ChatMessage };

function problemOf(files: File[], limits: UploadLimits): string | null {
    const total = files.reduce((sum, file) => sum + file.size, 0);

    return (
        fileProblem(files, limits) ??
        (total > limits.total_mb * MB
            ? `One message can hold up to ${limits.total_mb} MB of files. Send some of them in another message.`
            : null)
    );
}

/** Where a message is written. Remounted for each reply or edit, with `key`. */
export function ChatComposer({
    chatId,
    name,
    target,
    draft,
    onDraft,
    onTyping,
    onDone,
}: {
    chatId: number;
    name: string;
    target: ComposerTarget | null;
    /** What was being written before a reply was picked. */
    draft: string;
    onDraft: (body: string) => void;
    onTyping: () => void;
    onDone: () => void;
}) {
    const editing = target?.mode === 'edit' ? target.message : null;
    const form = useForm<{
        body: string;
        files: File[];
        reply_to_id: number | null;
    }>({
        body: editing ? (editing.body ?? '') : draft,
        files: [],
        reply_to_id: target?.mode === 'reply' ? target.message.id : null,
    });
    const limits = useUploadLimits();
    const box = useRef<HTMLTextAreaElement>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const { body, files } = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const error =
        problem ??
        errors.body ??
        errors.reply_to_id ??
        Object.entries(errors).find(([key]) => key.startsWith('files'))?.[1];
    const isEmpty = body.trim() === '' && files.length === 0;
    const hasTarget = target !== null;

    useEffect(() => {
        if (hasTarget) {
            box.current?.focus();
        }
    }, [hasTarget]);

    const submit = () => {
        if (form.processing || isEmpty) {
            return;
        }

        form.submit(editing ? update(editing.id) : send(chatId), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                if (!editing) {
                    onDraft('');
                }

                form.setData({ body: '', files: [], reply_to_id: null });
                onDone();
            },
        });
    };

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
            className="flex flex-col gap-2"
        >
            {target && (
                <div className="flex items-center gap-2 rounded-md bg-neutral-100 pl-3 text-[13px]">
                    <p className="min-w-0 flex-1 truncate">
                        <strong className="font-semibold">
                            {editing
                                ? 'Editing your message'
                                : `Replying to ${target.message.mine ? 'yourself' : target.message.sender}`}
                        </strong>
                        {!editing && (
                            <span className="text-quiet">
                                {' '}
                                {target.message.body ??
                                    target.message.files[0]?.name}
                            </span>
                        )}
                    </p>
                    <button
                        type="button"
                        aria-label={
                            editing ? 'Stop editing' : 'Do not reply to it'
                        }
                        onClick={onDone}
                        className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md hover:bg-neutral-200"
                    >
                        <X aria-hidden={true} className="size-4" />
                    </button>
                </div>
            )}
            {files.length > 0 && (
                <ul className="flex flex-wrap gap-2">
                    {files.map((file, index) => (
                        <li
                            key={`${file.name}-${index}`}
                            className="flex max-w-full items-center gap-1 rounded-md bg-neutral-100 pl-3 text-[13px]"
                        >
                            <span className="truncate">{file.name}</span>
                            <button
                                type="button"
                                aria-label={`Remove ${file.name}`}
                                onClick={() =>
                                    form.setData(
                                        'files',
                                        files.filter((_, at) => at !== index),
                                    )
                                }
                                className="grid size-8 shrink-0 cursor-pointer place-items-center max-lg:size-11"
                            >
                                <X aria-hidden={true} className="size-3.5" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex items-end gap-2">
                {!editing && (
                    <label className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md border border-neutral-300 focus-within:ring-2 focus-within:ring-neutral-950 hover:bg-neutral-100">
                        <Paperclip aria-hidden={true} className="size-4" />
                        <span className="sr-only">Add files</span>
                        <input
                            type="file"
                            multiple
                            accept={FILE_TYPES}
                            className="sr-only"
                            onChange={(event) => {
                                const next = [
                                    ...files,
                                    ...Array.from(event.target.files ?? []),
                                ];
                                const wrong = problemOf(next, limits);
                                setProblem(wrong);

                                if (!wrong) {
                                    form.setData('files', next);
                                }

                                event.target.value = '';
                            }}
                        />
                    </label>
                )}
                <textarea
                    ref={box}
                    rows={1}
                    maxLength={5000}
                    aria-label={`Message to ${name}`}
                    placeholder="Write a message"
                    value={body}
                    onChange={(event) => {
                        form.setData('body', event.target.value);

                        if (!editing) {
                            onDraft(event.target.value);
                            onTyping();
                        }
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'Escape' && target) {
                            onDone();
                        }

                        if (
                            event.key === 'Enter' &&
                            !event.shiftKey &&
                            !event.nativeEvent.isComposing
                        ) {
                            event.preventDefault();
                            submit();
                        }
                    }}
                    className={cn(
                        inputClass,
                        'field-sizing-content max-h-40 resize-none leading-6',
                    )}
                />
                <StaffButton
                    type="submit"
                    aria-label={editing ? 'Save' : 'Send'}
                    disabled={form.processing || isEmpty}
                    className="px-4"
                >
                    <SendHorizontal aria-hidden={true} className="size-4" />
                    <span className="max-lg:hidden">
                        {editing ? 'Save' : 'Send'}
                    </span>
                </StaffButton>
            </div>
            <FieldError message={error} />
        </form>
    );
}
