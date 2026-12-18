import { Fragment } from 'react';
import type { ReactNode } from 'react';
import type { LegalBlock } from '@/lib/legal-markdown';

/** A paragraph or a bulleted list of a legal page. */
export function LegalBlockView({
    block,
    className = 'text-[1.0625rem] leading-relaxed text-pretty',
}: {
    block: LegalBlock;
    className?: string;
}) {
    if (block.kind === 'list') {
        return (
            <ul className="list-disc space-y-2 pl-6 text-[1.0625rem] leading-relaxed text-pretty">
                {block.items.map((item) => (
                    <li key={item}>{linkify(item)}</li>
                ))}
            </ul>
        );
    }

    return <p className={className}>{linkify(block.text)}</p>;
}

/** Makes **bold** text strong, and email addresses into links. */
function linkify(text: string): ReactNode {
    return text.split(/(\*\*[^*]+\*\*)/).map((chunk, chunkIndex) =>
        chunk.startsWith('**') && chunk.endsWith('**') ? (
            <strong key={chunkIndex} className="font-semibold text-ink">
                {chunk.slice(2, -2)}
            </strong>
        ) : (
            <Fragment key={chunkIndex}>{emailLinks(chunk)}</Fragment>
        ),
    );
}

function emailLinks(text: string): ReactNode {
    return text.split(/([\w.+-]+@[\w-]+\.[\w.]+\w)/).map((part, index) =>
        index % 2 === 1 ? (
            <a
                key={index}
                href={`mailto:${part}`}
                className="underline underline-offset-4"
            >
                {part}
            </a>
        ) : (
            <Fragment key={index}>{part}</Fragment>
        ),
    );
}
