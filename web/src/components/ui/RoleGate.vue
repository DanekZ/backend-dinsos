<script setup lang="ts">
import { computed } from 'vue'
import { useAuthStore } from '@/stores/auth'

const props = defineProps<{ roles: string[] }>()
const auth = useAuthStore()
const allowed = computed(() => auth.hasRole(...props.roles))
</script>

<template>
  <slot v-if="allowed" />
</template>
