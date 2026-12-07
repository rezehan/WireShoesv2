<script setup>
import { Head } from '@inertiajs/vue3'
import Navbar from '@/Components/Navbar.vue'
import HeroSectionLayout from '@/Components/layout/HeroSectionLayout.vue'
import AboutSectionLayout from '@/Components/layout/AboutSectionLayout.vue'
import HowSectionLayout from '@/Components/layout/HowSectionLayout.vue'
import FeaturesSectionLayout from '@/Components/layout/FeaturesSectionLayout.vue'
import CtaSectionLayout from '@/Components/layout/CtaSectionLayout.vue'
import FooterLayout from '@/Components/layout/FooterLayout.vue'
import ChatbotWidget from '@/Components/ChatbotWidget.vue'

// Props dari route '/' di web.php. Dideklarasikan agar Vue tidak memberi peringatan
// "extraneous attrs" (template ini punya banyak root). Boleh dihapus bersama props-nya di web.php.
defineProps({
    canLogin: { type: Boolean },
    canRegister: { type: Boolean },
})
</script>

<template>
    <div>
        <Head title="Beranda" />

        <Navbar />
        <HeroSectionLayout />
        <AboutSectionLayout />
        <HowSectionLayout />
        <FeaturesSectionLayout />
        <CtaSectionLayout />
        <FooterLayout />
        <ChatbotWidget />
    </div>
</template>