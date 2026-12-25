<script module lang="ts">
    import { index as devicesIndex } from '@/routes/devices';

    export const layout = {
        breadcrumbs: [
            { title: 'nav.devices', href: devicesIndex() },
            { title: 'devices.edit.breadcrumb', href: devicesIndex() },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { t } from '@/lib/i18n.svelte';
    import DeviceForm from './Form.svelte';
    import type { DeviceFormModel } from './Form.svelte';

    let {
        device,
        groups,
        profiles,
        types,
        transports,
        drivers,
    }: {
        device: DeviceFormModel;
        groups: Array<{ id: number; name: string }>;
        profiles: Array<{ id: number; name: string; vendor: string | null }>;
        types: Array<{ value: string; label: string }>;
        transports: Array<{ value: string; label: string }>;
        drivers: Array<{ value: string; label: string }>;
    } = $props();
</script>

<AppHead title={t('devices.edit.title', { name: device.name })} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('devices.edit.title', { name: device.name })}
        description={t('devices.edit.desc')}
    />

    <DeviceForm {device} {groups} {profiles} {types} {transports} {drivers} />
</div>
