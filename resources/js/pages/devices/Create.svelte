<script module lang="ts">
    import { create as devicesCreate, index as devicesIndex } from '@/routes/devices';

    export const layout = {
        breadcrumbs: [
            { title: 'nav.devices', href: devicesIndex() },
            { title: 'devices.create.breadcrumb', href: devicesCreate() },
        ],
    };
</script>

<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import PageHeader from '@/components/PageHeader.svelte';
    import { t } from '@/lib/i18n.svelte';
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

<AppHead title={t('devices.create.breadcrumb')} />

<div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
    <PageHeader
        title={t('devices.create.title')}
        description={t('devices.create.desc')}
    />

    <DeviceForm {groups} {profiles} {types} {transports} {drivers} />
</div>
