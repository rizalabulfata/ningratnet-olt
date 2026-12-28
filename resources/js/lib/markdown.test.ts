import { describe, expect, it } from 'vitest';
import { extractThinking, parseInline, parseMarkdown } from './markdown';

describe('CSP-safe markdown parser', () => {
    it('renders raw HTML as inert plain text', () => {
        const parsed = parseMarkdown('<script>alert(1)</script> and <img src=x onerror=alert(1)>');
        expect(parsed.blocks).toHaveLength(1);
        expect(parsed.blocks[0].type).toBe('paragraph');
        if (parsed.blocks[0].type === 'paragraph') {
            expect(parsed.blocks[0].tokens[0]).toEqual({
                type: 'text',
                text: '<script>alert(1)</script> and <img src=x onerror=alert(1)>',
            });
        }
    });

    it('rejects javascript: and data: links while allowing https: link chips', () => {
        const unsafe = parseInline('[click](javascript:alert(1))');
        expect(unsafe.every((t) => t.type !== 'link')).toBe(true);
        expect(unsafe[0]).toEqual({
            type: 'text',
            text: 'click (javascript:alert(1))',
        });

        const safe = parseInline('[docs](https://example.com/path)');
        expect(safe[0]).toEqual({
            type: 'link',
            label: 'docs',
            url: 'https://example.com/path',
            domain: 'example.com',
        });
    });

    it('converts markdown images to inert image tokens', () => {
        const tokens = parseInline('![topology](https://example.com/map.png)');
        expect(tokens[0]).toEqual({
            type: 'image',
            alt: 'topology',
            url: 'https://example.com/map.png',
        });
    });

    it('does not extract <think> inside fenced code blocks', () => {
        const source = [
            '```xml',
            '<think>literal example</think>',
            '```',
            'Actual reply.',
        ].join('\n');

        const extracted = extractThinking(source);
        expect(extracted.thinking).toEqual([]);
        expect(extracted.body).toContain('<think>literal example</think>');
    });

    it('handles unclosed <think> and unclosed fenced code blocks during streaming', () => {
        const unclosedThink = parseMarkdown('<think>reasoning step 1');
        expect(unclosedThink.hasUnclosedThinking).toBe(true);
        expect(unclosedThink.thinking).toEqual(['reasoning step 1']);

        const unclosedCode = parseMarkdown('```bash\ndisplay onu opm');
        expect(unclosedCode.blocks[0]).toMatchObject({
            type: 'code',
            lang: 'bash',
            isShell: true,
            unclosed: true,
            code: 'display onu opm',
        });
    });

    it('parses GFM tables and GitHub callouts', () => {
        const source = [
            '> [!WARNING] High optical attenuation detected.',
            '',
            '| ONU | RX |',
            '| --- | --- |',
            '| 0/1:1 | -29.1 |',
        ].join('\n');

        const parsed = parseMarkdown(source);
        expect(parsed.blocks[0]).toMatchObject({
            type: 'callout',
            kind: 'WARNING',
        });
        expect(parsed.blocks[1]).toMatchObject({
            type: 'table',
        });
    });
});
