<script setup>
import BrowserAccess from '../../Components/BrowserAccess.vue';
import ComputerAccess from '../../Components/ComputerAccess.vue';
import DesktopAccess from '../../Components/DesktopAccess.vue';
import PanelLayout from '../../Components/PanelLayout.vue';

defineProps({
    folders: { type: Array, required: true },
    pcAccess: { type: String, required: true },
    commandAccess: { type: String, required: true },
    browser: { type: Object, required: true },
    desktop: { type: Object, required: true },
});
</script>

<template>
    <PanelLayout title="Folder dan PC" description="Apa saja yang boleh disentuh model di PC ini.">
        <ComputerAccess :folders="folders" :pc-access="pcAccess" :command-access="commandAccess" />
        <BrowserAccess :browser="browser" />
        <DesktopAccess :desktop="desktop" />
    </PanelLayout>
</template>
