<script lang="ts">
    import Check from '@lucide/svelte/icons/check';
    import Copy from '@lucide/svelte/icons/copy';
    import Info from '@lucide/svelte/icons/info';
    import Lightbulb from '@lucide/svelte/icons/lightbulb';
    import Link2 from '@lucide/svelte/icons/link-2';
    import ShieldExclamationPoint from '@lucide/svelte/icons/shield-exclamation-point';
    import TriangleExclamationPoint from '@lucide/svelte/icons/triangle-exclamation-point';
    import { parseMarkdown, type CalloutKind, type InlineToken } from '@/lib/markdown';

    let {
        content = '',
        reasoning = '',
        streaming = false,
    }: {
        content?: string;
        reasoning?: string;
        streaming?: boolean;
    } = $props();

    let copiedKey = $state<string | null>(null);

    const parsed = $derived(parseMarkdown(content));
    const allThinking = $derived(
        [reasoning.trim(), ...parsed.thinking].filter((item) => item !== ''),
    );
    const isThinkingOpen = $derived(streaming && parsed.blocks.length === 0);

    function copyValue(text: string, key: string) {
        navigator.clipboard?.writeText(text);
        copiedKey = key;
        setTimeout(() => {
            if (copiedKey === key) {
                copiedKey = null;
            }
        }, 1500);
    }

    function calloutClass(kind: CalloutKind): string {
        switch (kind) {
            case 'CAUTION':
                return 'border-red-500/40 bg-red-500/10 text-red-900 dark:text-red-200';
            case 'WARNING':
                return 'border-amber-500/40 bg-amber-500/10 text-amber-900 dark:text-amber-200';
            case 'TIP':
                return 'border-emerald-500/40 bg-emerald-500/10 text-emerald-900 dark:text-emerald-200';
            case 'IMPORTANT':
                return 'border-violet-500/40 bg-violet-500/10 text-violet-900 dark:text-violet-200';
            default:
                return 'border-sky-500/40 bg-sky-500/10 text-sky-900 dark:text-sky-200';
        }
    }
</script>

{#snippet inlineTokens(tokens: InlineToken[])}
    {#each tokens as tok, ti (ti)}
        {#if tok.type === 'text'}
            {tok.text}
        {:else if tok.type === 'bold'}
            <strong class="font-semibold text-foreground">{tok.text}</strong>
        {:else if tok.type === 'italic'}
            <em class="italic">{tok.text}</em>
        {:else if tok.type === 'strike'}
            <del class="line-through opacity-70">{tok.text}</del>
        {:else if tok.type === 'code'}
            <code class="rounded bg-muted px-1.5 py-0.5 font-mono text-[12.5px] text-foreground">
                {tok.text}
            </code>
        {:else if tok.type === 'image'}
            <span class="inline-flex items-center rounded border border-border bg-muted/40 px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground">
                [Image: {tok.alt || 'image'} ({tok.url})]
            </span>
        {:else if tok.type === 'link'}
            <span
                class="inline-flex items-center gap-1 rounded-md border border-border bg-muted/50 px-1.5 py-0.5 align-baseline text-xs"
                title={tok.url}
            >
                <Link2 class="size-3 text-muted-foreground" />
                <span class="font-medium text-foreground">{tok.label}</span>
                <span class="text-muted-foreground">({tok.domain})</span>
                <button
                    type="button"
                    class="ml-0.5 inline-flex items-center rounded px-1 py-0.5 text-[10px] text-muted-foreground hover:bg-background hover:text-foreground"
                    onclick={() => copyValue(tok.url, `link-${tok.url}-${ti}`)}
                    title="Copy URL"
                >
                    {#if copiedKey === `link-${tok.url}-${ti}`}
                        <Check class="size-2.5 text-emerald-500" />
                    {:else}
                        <Copy class="size-2.5" />
                    {/if}
                </button>
            </span>
        {/if}
    {/each}
{/snippet}

<div class="space-y-3 text-[14px] leading-[1.65] text-foreground">
    {#if allThinking.length > 0}
        <details
            open={isThinkingOpen}
            class="rounded-lg border border-border bg-muted/30 px-3 py-2 text-xs text-muted-foreground"
        >
            <summary class="cursor-pointer select-none font-medium text-foreground/80">
                {parsed.hasUnclosedThinking || isThinkingOpen ? 'Thinking…' : 'Reasoning'}
            </summary>
            <div class="mt-2 whitespace-pre-wrap font-mono text-[11.5px] leading-relaxed">
                {allThinking.join('\n\n')}
            </div>
        </details>
    {/if}

    {#each parsed.blocks as block, bi (bi)}
        {#if block.type === 'heading'}
            {#if block.level === 1}
                <h1 class="mt-4 text-lg font-semibold tracking-tight">
                    {@render inlineTokens(block.tokens)}
                </h1>
            {:else if block.level === 2}
                <h2 class="mt-3 text-base font-semibold tracking-tight">
                    {@render inlineTokens(block.tokens)}
                </h2>
            {:else if block.level === 3}
                <h3 class="mt-2 text-sm font-semibold">
                    {@render inlineTokens(block.tokens)}
                </h3>
            {:else}
                <h4 class="mt-2 text-sm font-medium text-muted-foreground">
                    {@render inlineTokens(block.tokens)}
                </h4>
            {/if}
        {:else if block.type === 'paragraph'}
            <p class="whitespace-pre-wrap break-words">
                {@render inlineTokens(block.tokens)}
            </p>
        {:else if block.type === 'hr'}
            <hr class="my-3 border-border" />
        {:else if block.type === 'blockquote'}
            <blockquote class="border-l-2 border-border pl-3 text-muted-foreground italic">
                {@render inlineTokens(block.tokens)}
            </blockquote>
        {:else if block.type === 'callout'}
            <div class={`rounded-lg border-l-4 p-3 text-[13px] ${calloutClass(block.kind)}`}>
                <div class="mb-1 flex items-center gap-1.5 font-semibold">
                    {#if block.kind === 'CAUTION'}
                        <ShieldExclamationPoint class="size-4" />
                    {:else if block.kind === 'WARNING'}
                        <TriangleExclamationPoint class="size-4" />
                    {:else if block.kind === 'TIP'}
                        <Lightbulb class="size-4" />
                    {:else}
                        <Info class="size-4" />
                    {/if}
                    <span>{block.kind}</span>
                </div>
                <div class="space-y-1">
                    {#each block.lines as lineTokens, li (li)}
                        <p>{@render inlineTokens(lineTokens)}</p>
                    {/each}
                </div>
            </div>
        {:else if block.type === 'list'}
            {#if block.ordered}
                <ol class="list-decimal space-y-1 pl-5">
                    {#each block.items as itemTokens, ii (ii)}
                        <li>{@render inlineTokens(itemTokens)}</li>
                    {/each}
                </ol>
            {:else}
                <ul class="list-disc space-y-1 pl-5">
                    {#each block.items as itemTokens, ii (ii)}
                        <li>{@render inlineTokens(itemTokens)}</li>
                    {/each}
                </ul>
            {/if}
        {:else if block.type === 'table'}
            <div class="overflow-x-auto rounded-lg border border-border" dir="ltr">
                <table class="w-full border-collapse text-left text-xs">
                    <thead class="bg-muted/70">
                        <tr>
                            {#each block.headers as headerTokens, hi (hi)}
                                <th class="border-b border-border px-3 py-2 font-semibold whitespace-nowrap">
                                    {@render inlineTokens(headerTokens)}
                                </th>
                            {/each}
                        </tr>
                    </thead>
                    <tbody>
                        {#each block.rows as row, ri (ri)}
                            <tr class={ri % 2 === 1 ? 'bg-muted/30' : 'bg-card'}>
                                {#each row as cellTokens, ci (ci)}
                                    <td class="border-t border-border/60 px-3 py-2 align-top">
                                        {@render inlineTokens(cellTokens)}
                                    </td>
                                {/each}
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {:else if block.type === 'code'}
            <div class="overflow-hidden rounded-lg border border-border bg-muted/40" dir="ltr">
                <div class="flex items-center justify-between gap-2 border-b border-border bg-muted/70 px-3 py-1.5 text-[11px]">
                    <div class="flex items-center gap-2">
                        <span class="font-mono font-medium uppercase text-muted-foreground">
                            {block.lang || 'text'}
                        </span>
                        {#if block.isShell}
                            <span class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-medium text-amber-700 dark:text-amber-300">
                                Review before running
                            </span>
                        {/if}
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-muted-foreground transition hover:bg-background hover:text-foreground"
                        onclick={() => copyValue(block.code, `code-${bi}`)}
                    >
                        {#if copiedKey === `code-${bi}`}
                            <Check class="size-3 text-emerald-500" />
                            <span>Copied</span>
                        {:else}
                            <Copy class="size-3" />
                            <span>Copy</span>
                        {/if}
                    </button>
                </div>
                <pre class="overflow-x-auto p-3 font-mono text-[12.5px] leading-relaxed text-foreground"><code>{block.code}</code></pre>
            </div>
        {/if}
    {/each}
</div>
