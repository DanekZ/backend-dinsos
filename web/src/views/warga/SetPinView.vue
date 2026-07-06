<script setup lang="ts">
import { ref } from 'vue'
import { api } from '@/lib/api'

const pin = ref('')
const confirm = ref('')
const loading = ref(false)
const message = ref<string | null>(null)
const error = ref<string | null>(null)

function validPin(): boolean {
  return /^\d{6}$/.test(pin.value) && pin.value === confirm.value
}

function messageFrom(err: unknown): string {
  return (err as { response?: { data?: { message?: string } } }).response?.data?.message
    ?? 'Gagal menyimpan PIN.'
}

async function submit(): Promise<void> {
  error.value = validPin() ? null : 'PIN harus 6 digit dan sama.'
  if (error.value) return
  loading.value = true
  try {
    const res = await api.post<{ message: string }>('/auth/pin/set', { pin: pin.value })
    message.value = res.data.message
  } catch (err) {
    error.value = messageFrom(err)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <section class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-xl font-semibold text-slate-900">Atur PIN</h1>
    <p class="mt-2 text-sm text-slate-600">PIN dipakai untuk masuk tanpa SSO.</p>

    <form class="mt-5 space-y-4" @submit.prevent="submit">
      <label class="block text-sm font-medium text-slate-700" for="pin">PIN baru</label>
      <input
        id="pin"
        v-model="pin"
        autocomplete="new-password"
        inputmode="numeric"
        maxlength="6"
        pattern="[0-9]{6}"
        required
        type="password"
        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
      />

      <label class="block text-sm font-medium text-slate-700" for="pin_confirmation">Ulangi PIN</label>
      <input
        id="pin_confirmation"
        v-model="confirm"
        autocomplete="new-password"
        inputmode="numeric"
        maxlength="6"
        pattern="[0-9]{6}"
        required
        type="password"
        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
      />

      <p v-if="message" class="rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-800">{{ message }}</p>
      <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

      <button
        type="submit"
        class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60"
        :disabled="loading"
      >
        {{ loading ? 'Menyimpan...' : 'Simpan PIN' }}
      </button>
    </form>
  </section>
</template>
