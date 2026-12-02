<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import Activity from '@lucide/svelte/icons/activity';
    import Bot from '@lucide/svelte/icons/bot';
    import ShieldCheck from '@lucide/svelte/icons/shield-check';
    import Zap from '@lucide/svelte/icons/zap';
    import type { Snippet } from 'svelte';
    import AppLogoIcon from '@/components/AppLogoIcon.svelte';
    import { home } from '@/routes';

    let {
        title = '',
        description = '',
        children,
    }: {
        title?: string;
        description?: string;
        children?: Snippet;
    } = $props();
</script>

<div
    class="relative grid min-h-dvh bg-background lg:grid-cols-2"
>
    <!-- Energetic Fiber / NOC Hero Panel -->
    <div
        class="relative hidden flex-col justify-between overflow-hidden bg-zinc-950 p-10 text-zinc-100 lg:flex"
    >
        <!-- Ambient Radial Energy Glows -->
        <div
            class="pointer-events-none absolute -top-28 -left-24 size-[28rem] rounded-full bg-emerald-500/20 blur-3xl"
        ></div>
        <div
            class="pointer-events-none absolute -right-24 -bottom-28 size-[30rem] rounded-full bg-cyan-500/15 blur-3xl"
        ></div>
        <!-- Subtle Grid Texture -->
        <div
            class="pointer-events-none absolute inset-0 opacity-20"
            style="background-image: radial-gradient(circle at 1px 1px, rgb(161 161 170 / 0.45) 1px, transparent 0); background-size: 24px 24px;"
        ></div>

        <div class="relative z-10 flex items-center justify-between">
            <Link
                href={home()}
                class="flex items-center gap-3 text-lg font-semibold tracking-tight text-white"
            >
                <span
                    class="flex size-10 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-400 to-cyan-500 text-zinc-950 shadow-lg shadow-emerald-500/25"
                >
                    <AppLogoIcon class="size-5 fill-current" />
                </span>
                <span>Ningrat OLT</span>
            </Link>

            <span
                class="inline-flex items-center gap-2 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-xs font-medium text-emerald-300"
            >
                <span class="relative flex size-2">
                    <span
                        class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"
                    ></span>
                    <span
                        class="relative inline-flex size-2 rounded-full bg-emerald-400"
                    ></span>
                </span>
                OPTICAL NETWORK CONTROL
            </span>
        </div>

        <div class="relative z-10 my-auto max-w-lg space-y-6">
            <div class="space-y-3">
                <h2
                    class="text-4xl leading-tight font-bold tracking-tight text-white"
                >
                    Command your fiber fleet at
                    <span
                        class="bg-gradient-to-r from-emerald-400 via-teal-300 to-cyan-400 bg-clip-text text-transparent"
                    >
                        wire speed
                    </span>.
                </h2>
                <p class="text-sm leading-relaxed text-zinc-400">
                    Real-time OLT diagnostics, optical power telemetry, automated
                    ONU inventory sync, and instant Telegram field operations in
                    one unified console.
                </p>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div
                    class="flex items-start gap-3 rounded-xl border border-zinc-800/80 bg-zinc-900/60 p-3.5 backdrop-blur-sm"
                >
                    <Zap class="mt-0.5 size-4 shrink-0 text-emerald-400" />
                    <div>
                        <p class="text-xs font-semibold text-zinc-100">
                            Resilient Engine
                        </p>
                        <p class="mt-0.5 text-[11px] text-zinc-400">
                            Session pooling, learned prompts &amp; circuit breakers
                        </p>
                    </div>
                </div>
                <div
                    class="flex items-start gap-3 rounded-xl border border-zinc-800/80 bg-zinc-900/60 p-3.5 backdrop-blur-sm"
                >
                    <Bot class="mt-0.5 size-4 shrink-0 text-cyan-400" />
                    <div>
                        <p class="text-xs font-semibold text-zinc-100">
                            Field Telegram Ops
                        </p>
                        <p class="mt-0.5 text-[11px] text-zinc-400">
                            Role-gated /cek, /onustatus &amp; ONU restarts
                        </p>
                    </div>
                </div>
                <div
                    class="flex items-start gap-3 rounded-xl border border-zinc-800/80 bg-zinc-900/60 p-3.5 backdrop-blur-sm"
                >
                    <Activity class="mt-0.5 size-4 shrink-0 text-teal-400" />
                    <div>
                        <p class="text-xs font-semibold text-zinc-100">
                            Live Health Telemetry
                        </p>
                        <p class="mt-0.5 text-[11px] text-zinc-400">
                            p50/p95 latency, Rx thresholds &amp; sync freshness
                        </p>
                    </div>
                </div>
                <div
                    class="flex items-start gap-3 rounded-xl border border-zinc-800/80 bg-zinc-900/60 p-3.5 backdrop-blur-sm"
                >
                    <ShieldCheck class="mt-0.5 size-4 shrink-0 text-emerald-400" />
                    <div>
                        <p class="text-xs font-semibold text-zinc-100">
                            Policy-Driven Access
                        </p>
                        <p class="mt-0.5 text-[11px] text-zinc-400">
                            Granular panel &amp; Telegram command permissions
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="relative z-10 flex items-center justify-between text-xs text-zinc-500">
            <span>NingratNet Infrastructure</span>
            <span class="font-mono">GPON / EPON</span>
        </div>
    </div>

    <!-- Form Panel -->
    <div
        class="relative flex flex-col items-center justify-center p-6 md:p-10"
    >
        <div class="w-full max-w-md space-y-6">
            <div class="flex items-center justify-center gap-2.5 lg:hidden">
                <span
                    class="flex size-9 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-500 to-cyan-600 text-white shadow-md shadow-emerald-500/20"
                >
                    <AppLogoIcon class="size-5 fill-current" />
                </span>
                <span class="text-lg font-semibold tracking-tight">
                    Ningrat OLT
                </span>
            </div>

            <div
                class="rounded-2xl border border-border/80 bg-card p-6 shadow-xl shadow-black/5 sm:p-8 dark:shadow-black/30"
            >
                <div class="mb-6 space-y-1.5 text-center sm:text-left">
                    <h1 class="text-2xl font-bold tracking-tight">{title}</h1>
                    <p class="text-sm text-muted-foreground">{description}</p>
                </div>

                {@render children?.()}
            </div>
        </div>
    </div>
</div>
