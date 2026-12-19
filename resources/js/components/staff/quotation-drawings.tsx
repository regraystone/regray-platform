import { router } from '@inertiajs/react';
import { Paperclip, X } from 'lucide-react';
import { useState } from 'react';
import { FileLinks } from '@/components/staff/file-links';
import { FILE_TYPES, fileProblem } from '@/components/staff/file-picker';
import { FieldError, Panel, staffButton } from '@/components/staff/ui';
import { destroy, store } from '@/routes/sales/quotations/drawings';
import type { PrivateFile } from '@/types/marketing';

/** The drawings that go with a quotation. Each is saved as soon as it is added. */
export function QuotationDrawings({
    reference,
    revision,
    drawings,
    editable,
}: {
    reference: string;
    revision: number;
    drawings: PrivateFile[];
    editable: boolean;
}) {
    const [isSending, setIsSending] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const at = { inquiry: reference, quotation: revision };

    const add = (files: File[]) => {
        const wrong = fileProblem(files);
        setProblem(wrong);

        if (wrong || files.length === 0) {
            return;
        }

        router.post(
            store(at),
            { files },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setIsSending(true),
                onFinish: () => setIsSending(false),
                onError: (errors) =>
                    setProblem(
                        Object.values(errors)[0] ?? 'The file was not saved.',
                    ),
            },
        );
    };

    return (
        <Panel
            title="Final drawings"
            aside={
                editable && (
                    <label
                        className={staffButton({
                            variant: 'outline',
                            size: 'small',
                            className:
                                'focus-within:ring-2 focus-within:ring-neutral-950 focus-within:ring-offset-2 max-lg:min-h-11',
                        })}
                    >
                        <Paperclip aria-hidden={true} className="size-4" />
                        {isSending ? 'Adding…' : 'Attach'}
                        <input
                            type="file"
                            multiple
                            accept={FILE_TYPES}
                            disabled={isSending}
                            className="sr-only"
                            onChange={(event) => {
                                add(Array.from(event.target.files ?? []));
                                event.target.value = '';
                            }}
                        />
                    </label>
                )
            }
            bodyClassName="flex flex-col gap-3 p-4 lg:p-5"
        >
            {drawings.length === 0 && (
                <p className="text-[13px] text-quiet">
                    {editable
                        ? 'None yet. Attach the drawings the draftsman sent you in the chat: PDF, PNG or JPG, up to 10 MB each.'
                        : 'None.'}
                </p>
            )}
            {drawings.length > 0 && (
                <FileLinks
                    files={drawings}
                    action={
                        editable
                            ? (file) => (
                                  <button
                                      type="button"
                                      aria-label={`Remove ${file.name}`}
                                      onClick={() =>
                                          router.delete(
                                              destroy({ ...at, file: file.id }),
                                              {
                                                  preserveScroll: true,
                                                  preserveState: true,
                                              },
                                          )
                                      }
                                      className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-md hover:bg-neutral-200"
                                  >
                                      <X
                                          aria-hidden={true}
                                          className="size-4"
                                      />
                                  </button>
                              )
                            : undefined
                    }
                />
            )}
            <FieldError message={problem ?? undefined} />
        </Panel>
    );
}
