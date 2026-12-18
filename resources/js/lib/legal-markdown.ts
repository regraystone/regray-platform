/**
 * The legal pages are written in a small part of markdown: paragraphs,
 * "## " section headings and "- " lists. This reads that much.
 */
export type LegalBlock =
    | { kind: 'paragraph'; text: string }
    | { kind: 'list'; items: string[] };

export type LegalSection = { title: string; blocks: LegalBlock[] };

export function parseLegal(markdown: string): {
    intro: LegalBlock[];
    sections: LegalSection[];
} {
    const intro: LegalBlock[] = [];
    const sections: LegalSection[] = [];

    for (const chunk of markdown.replace(/\r\n/g, '\n').split(/\n{2,}/)) {
        const text = chunk.trim();

        if (text === '') {
            continue;
        }

        if (text.startsWith('## ')) {
            const [title, ...rest] = text.split('\n');
            sections.push({ title: title.slice(3).trim(), blocks: [] });

            if (rest.length > 0) {
                sections[sections.length - 1].blocks.push(
                    block(rest.join('\n')),
                );
            }

            continue;
        }

        (sections.length ? sections[sections.length - 1].blocks : intro).push(
            block(text),
        );
    }

    return { intro, sections };
}

function block(text: string): LegalBlock {
    const lines = text.split('\n');

    if (lines.every((line) => line.startsWith('- '))) {
        return {
            kind: 'list',
            items: lines.map((line) => line.slice(2).trim()),
        };
    }

    return { kind: 'paragraph', text: lines.join(' ') };
}
