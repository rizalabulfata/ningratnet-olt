<script module lang="ts">
    import { create as devicesCreate, index as devicesIndex } from '@/routes/devices';

    export const layout = {
        breadcrumbs: [
            { title: 'Devices', href: devicesIndex() },
            { title: 'Create Device', href: devicesCreate() },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import DeviceForm from './Form.svelte';

    let {
        groups,
        profiles,
        types,
        transports,
        drivers,
    }: {
        groups: Array<{ id: number; name: string }>;
        profiles: Array<{ id: number; name: string; vendor: string | null }>;
        types: Array<{ value: string; label: string }>;
        transports: Array<{ value: string; label: string }>;
        drivers: Array<{ value: string; label: string }>;
    } = $props();
</script>

<AppHead title="Create Device" />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title="Add Device"
        description="Register a new OLT or switch for Telegram bot access."
    />

    <DeviceForm {groups} {profiles} {types} {transports} {drivers} />
</div>
