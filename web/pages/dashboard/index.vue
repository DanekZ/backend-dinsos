<script setup lang="ts">
// Redirect /dashboard ke /dashboard/home
definePageMeta({ layout: false })
await navigateTo('/dashboard/home', { replace: true })
</script>

<template><div></div></template>
