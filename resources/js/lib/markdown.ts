export type CalloutKind = 'NOTE' | 'TIP' | 'IMPORTANT' | 'WARNING' | 'CAUTION';

export type InlineToken =
    | { type: 'text'; text: string }
    | { type: 'bold'; text: string }
    | { type: 'italic'; text: string }
    | { type: 'strike'; text: string }
    | { type: 'code'; text: string }
    | { type: 'link'; label: string; url: string; domain: string }
    | { type: 'image'; alt: string; url: string };

export type MarkdownBlock =
    | { type: 'heading'; level: number; tokens: InlineToken[] }
    | { type: 'paragraph'; tokens: InlineToken[] }
    | { type: 'list'; ordered: boolean; items: InlineToken[][] }
    | { type: 'blockquote'; tokens: InlineToken[] }
    | { type: 'callout'; kind: CalloutKind; lines: InlineToken[][] }
    | { type: 'table'; headers: InlineToken[][]; rows: InlineToken[][][] }
    | { type: 'code'; lang: string; code: string; isShell: boolean; unclosed: boolean }
    | { type: 'hr' };

export type ParsedMessageContent = {
    thinking: string[];
    hasUnclosedThinking: boolean;
    blocks: MarkdownBlock[];
};

const SHELL_LANGUAGES = new Set([
    'bash',
    'sh',
    'shell',
    'zsh',
    'fish',
    'console',
    'powershell',
    'ps1',
]);

const CALLOUT_KINDS = new Set<CalloutKind>([
    'NOTE',
    'TIP',
    'IMPORTANT',
    'WARNING',
    'CAUTION',
]);

export function isShellLanguage(lang: string): boolean {
    return SHELL_LANGUAGES.has(lang.trim().toLowerCase());
}

/**
 * Extracts <think>...</think> blocks using a code-aware scanner so that
 * `<think>` tags inside fenced code blocks or inline backticks are never
 * mistakenly stripped as reasoning.
 */
export function extractThinking(input: string): {
    thinking: string[];
    hasUnclosedThinking: boolean;
    body: string;
} {
    const thinking: string[] = [];
    let hasUnclosedThinking = false;
    const out: string[] = [];
    const lines = input.split('\n');

    let inFence = false;
    let fenceChar = '';
    let fenceLen = 0;
    let inThink = false;
    let thinkLines: string[] = [];

    for (const rawLine of lines) {
        const fenceMatch = rawLine.match(/^\s*(`{3,}|~{3,})/);

        if (!inThink && fenceMatch) {
            const marker = fenceMatch[1];

            if (!inFence) {
                inFence = true;
                fenceChar = marker[0];
                fenceLen = marker.length;
            } else if (marker[0] === fenceChar && marker.length >= fenceLen) {
                inFence = false;
                fenceChar = '';
                fenceLen = 0;
            }

            out.push(rawLine);
            continue;
        }

        if (inFence) {
            out.push(rawLine);
            continue;
        }

        let cursor = rawLine;
        let safety = 0;

        while (safety < 20) {
            safety++;

            if (inThink) {
                const closeIdx = cursor.toLowerCase().indexOf('</think>');

                if (closeIdx === -1) {
                    thinkLines.push(cursor);
                    cursor = '';
                    break;
                }

                thinkLines.push(cursor.slice(0, closeIdx));
                const block = thinkLines.join('\n').trim();

                if (block !== '') {
                    thinking.push(block);
                }

                thinkLines = [];
                inThink = false;
                cursor = cursor.slice(closeIdx + 8);
            } else {
                const openIdx = findUnquotedThinkOpen(cursor);

                if (openIdx === -1) {
                    out.push(cursor);
                    cursor = '';
                    break;
                }

                const before = cursor.slice(0, openIdx);

                if (before.trim() !== '') {
                    out.push(before);
                }

                inThink = true;
                thinkLines = [];
                cursor = cursor.slice(openIdx + 7);
            }
        }
    }

    if (inThink) {
        hasUnclosedThinking = true;
        const partial = thinkLines.join('\n').trim();

        if (partial !== '') {
            thinking.push(partial);
        }
    }

    return {
        thinking,
        hasUnclosedThinking,
        body: out.join('\n').trim(),
    };
}

function findUnquotedThinkOpen(line: string): number {
    let inInlineCode = false;
    const lower = line.toLowerCase();

    for (let i = 0; i < line.length; i++) {
        if (line[i] === '`') {
            inInlineCode = !inInlineCode;
            continue;
        }

        if (!inInlineCode && lower.startsWith('<think>', i)) {
            return i;
        }
    }

    return -1;
}

export function safeHttpDomain(url: string): string | null {
    const trimmed = url.trim();

    try {
        const parsed = new URL(trimmed);

        if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
            return null;
        }

        return parsed.hostname;
    } catch {
        return null;
    }
}

function findMatchingCloseParen(text: string, openIdx: number): number {
    let depth = 0;

    for (let i = openIdx; i < text.length; i++) {
        if (text[i] === '(') {
            depth++;
        } else if (text[i] === ')') {
            depth--;

            if (depth === 0) {
                return i;
            }
        }
    }

    return -1;
}

export function parseInline(text: string): InlineToken[] {
    const tokens: InlineToken[] = [];
    let i = 0;
    let plain = '';

    const flushPlain = () => {
        if (plain !== '') {
            tokens.push({ type: 'text', text: plain });
            plain = '';
        }
    };

    while (i < text.length) {
        // Inline code: `...`
        if (text[i] === '`') {
            const end = text.indexOf('`', i + 1);

            if (end !== -1) {
                flushPlain();
                tokens.push({ type: 'code', text: text.slice(i + 1, end) });
                i = end + 1;
                continue;
            }
        }

        // Image: ![alt](url) — always rendered as inert text (never <img>)
        if (text[i] === '!' && text[i + 1] === '[') {
            const closeBracket = text.indexOf(']', i + 2);

            if (closeBracket !== -1 && text[closeBracket + 1] === '(') {
                const closeParen = findMatchingCloseParen(text, closeBracket + 1);

                if (closeParen !== -1) {
                    const alt = text.slice(i + 2, closeBracket);
                    const url = text.slice(closeBracket + 2, closeParen).trim();
                    flushPlain();
                    tokens.push({ type: 'image', alt, url });
                    i = closeParen + 1;
                    continue;
                }
            }
        }

        // Link: [label](url) — allow only http:/https:
        if (text[i] === '[') {
            const closeBracket = text.indexOf(']', i + 1);

            if (closeBracket !== -1 && text[closeBracket + 1] === '(') {
                const closeParen = findMatchingCloseParen(text, closeBracket + 1);

                if (closeParen !== -1) {
                    const label = text.slice(i + 1, closeBracket);
                    const url = text.slice(closeBracket + 2, closeParen).trim();
                    const domain = safeHttpDomain(url);
                    flushPlain();

                    if (domain !== null) {
                        tokens.push({ type: 'link', label, url, domain });
                    } else {
                        // Unsafe scheme (e.g. javascript:, data:) — inert text only
                        tokens.push({ type: 'text', text: `${label} (${url})` });
                    }

                    i = closeParen + 1;
                    continue;
                }
            }
        }

        // Bold: **...**
        if (text[i] === '*' && text[i + 1] === '*') {
            const end = text.indexOf('**', i + 2);

            if (end !== -1 && end > i + 2) {
                flushPlain();
                tokens.push({ type: 'bold', text: text.slice(i + 2, end) });
                i = end + 2;
                continue;
            }
        }

        // Strikethrough: ~~...~~
        if (text[i] === '~' && text[i + 1] === '~') {
            const end = text.indexOf('~~', i + 2);

            if (end !== -1 && end > i + 2) {
                flushPlain();
                tokens.push({ type: 'strike', text: text.slice(i + 2, end) });
                i = end + 2;
                continue;
            }
        }

        // Italic: *...*
        if (text[i] === '*' && text[i + 1] !== '*') {
            const end = text.indexOf('*', i + 1);

            if (end !== -1 && end > i + 1) {
                flushPlain();
                tokens.push({ type: 'italic', text: text.slice(i + 1, end) });
                i = end + 1;
                continue;
            }
        }

        plain += text[i];
        i++;
    }

    flushPlain();

    return tokens;
}

function splitTableRow(line: string): string[] {
    let trimmed = line.trim();

    if (trimmed.startsWith('|')) {
        trimmed = trimmed.slice(1);
    }

    if (trimmed.endsWith('|')) {
        trimmed = trimmed.slice(0, -1);
    }

    return trimmed.split('|').map((cell) => cell.trim());
}

function isTableSeparator(line: string): boolean {
    const trimmed = line.trim();

    return /^\|?(?:\s*:?-+:?\s*\|)+\s*:?-+:?\s*\|?$/.test(trimmed);
}

export function parseMarkdown(source: string): ParsedMessageContent {
    const extracted = extractThinking(source);
    const lines = extracted.body === '' ? [] : extracted.body.split('\n');
    const blocks: MarkdownBlock[] = [];
    let i = 0;

    while (i < lines.length) {
        const line = lines[i];
        const trimmed = line.trim();

        if (trimmed === '') {
            i++;
            continue;
        }

        // Fenced code block (handles unclosed fences safely during streaming)
        const fenceMatch = line.match(/^\s*(`{3,}|~{3,})(.*)$/);

        if (fenceMatch) {
            const fenceChar = fenceMatch[1][0];
            const fenceLen = fenceMatch[1].length;
            const lang = fenceMatch[2].trim().split(/\s+/)[0] ?? '';
            const codeLines: string[] = [];
            let closed = false;
            i++;

            while (i < lines.length) {
                const closeMatch = lines[i].match(/^\s*(`{3,}|~{3,})\s*$/);

                if (
                    closeMatch &&
                    closeMatch[1][0] === fenceChar &&
                    closeMatch[1].length >= fenceLen
                ) {
                    closed = true;
                    i++;
                    break;
                }

                codeLines.push(lines[i]);
                i++;
            }

            blocks.push({
                type: 'code',
                lang,
                code: codeLines.join('\n'),
                isShell: isShellLanguage(lang),
                unclosed: !closed,
            });
            continue;
        }

        // Horizontal rule
        if (/^(?:---+|\*\*\*+|___+)$/.test(trimmed)) {
            blocks.push({ type: 'hr' });
            i++;
            continue;
        }

        // Heading
        const headingMatch = line.match(/^(#{1,4})\s+(.*)$/);

        if (headingMatch) {
            blocks.push({
                type: 'heading',
                level: headingMatch[1].length,
                tokens: parseInline(headingMatch[2].trim()),
            });
            i++;
            continue;
        }

        // Blockquote / GitHub Callout (> [!WARNING] ...)
        if (line.trimStart().startsWith('>')) {
            const quoteLines: string[] = [];

            while (i < lines.length && lines[i].trimStart().startsWith('>')) {
                quoteLines.push(lines[i].replace(/^\s*>\s?/, ''));
                i++;
            }

            const firstMatch = (quoteLines[0] ?? '').match(/^\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*(.*)$/i);

            if (firstMatch) {
                const kind = firstMatch[1].toUpperCase() as CalloutKind;

                if (CALLOUT_KINDS.has(kind)) {
                    const bodyLines: string[] = [];

                    if (firstMatch[2].trim() !== '') {
                        bodyLines.push(firstMatch[2].trim());
                    }

                    for (let q = 1; q < quoteLines.length; q++) {
                        if (quoteLines[q].trim() !== '') {
                            bodyLines.push(quoteLines[q].trim());
                        }
                    }

                    blocks.push({
                        type: 'callout',
                        kind,
                        lines: bodyLines.map((l) => parseInline(l)),
                    });
                    continue;
                }
            }

            blocks.push({
                type: 'blockquote',
                tokens: parseInline(quoteLines.join(' ').trim()),
            });
            continue;
        }

        // GFM Table
        if (
            line.includes('|') &&
            i + 1 < lines.length &&
            isTableSeparator(lines[i + 1])
        ) {
            const headers = splitTableRow(line).map((cell) => parseInline(cell));
            i += 2;
            const rows: InlineToken[][][] = [];

            while (i < lines.length && lines[i].trim() !== '' && lines[i].includes('|')) {
                rows.push(splitTableRow(lines[i]).map((cell) => parseInline(cell)));
                i++;
            }

            blocks.push({ type: 'table', headers, rows });
            continue;
        }

        // Unordered list
        if (/^\s*[-*+]\s+/.test(line)) {
            const items: InlineToken[][] = [];

            while (i < lines.length && /^\s*[-*+]\s+/.test(lines[i])) {
                items.push(parseInline(lines[i].replace(/^\s*[-*+]\s+/, '').trim()));
                i++;
            }

            blocks.push({ type: 'list', ordered: false, items });
            continue;
        }

        // Ordered list
        if (/^\s*\d+\.\s+/.test(line)) {
            const items: InlineToken[][] = [];

            while (i < lines.length && /^\s*\d+\.\s+/.test(lines[i])) {
                items.push(parseInline(lines[i].replace(/^\s*\d+\.\s+/, '').trim()));
                i++;
            }

            blocks.push({ type: 'list', ordered: true, items });
            continue;
        }

        // Paragraph
        const paraLines: string[] = [trimmed];
        i++;

        while (i < lines.length) {
            const next = lines[i];
            const nextTrimmed = next.trim();

            if (
                nextTrimmed === '' ||
                /^\s*(`{3,}|~{3,})/.test(next) ||
                /^#{1,4}\s+/.test(next) ||
                next.trimStart().startsWith('>') ||
                /^\s*[-*+]\s+/.test(next) ||
                /^\s*\d+\.\s+/.test(next) ||
                /^(?:---+|\*\*\*+|___+)$/.test(nextTrimmed) ||
                (next.includes('|') && i + 1 < lines.length && isTableSeparator(lines[i + 1]))
            ) {
                break;
            }

            paraLines.push(nextTrimmed);
            i++;
        }

        blocks.push({
            type: 'paragraph',
            tokens: parseInline(paraLines.join(' ')),
        });
    }

    return {
        thinking: extracted.thinking,
        hasUnclosedThinking: extracted.hasUnclosedThinking,
        blocks,
    };
}
