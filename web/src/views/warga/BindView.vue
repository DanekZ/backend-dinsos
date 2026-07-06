<script setup lang="ts">
import { reactive, ref } from 'vue'
import { api } from '@/lib/api'

const form = reactive({ nik: '', nama: '', tgl_lahir: '' })
const loading = ref(false)
const message = ref<string | null>(null)
const error = ref<string | null>(null)

function messageFrom(err: unknown): string {
  return (err as { response?: { data?: { message?: string } } }).response?.data?.message
    ?? 'Gagal menautkan data.'
}

async function submit(): Promise<void> {
  loading.value = true
  error.value = null
  message.value = null
  try {
    const res = await api.post<{ message: string }>('/auth/recipient/bind', form)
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
    <h1 class="text-xl font-semibold text-slate-900">Tautkan Data</h1>
    <p class="mt-2 text-sm text-slate-600">Masukkan data sesuai dokumen kependudukan.</p>

    <form class="mt-5 space-y-4" @submit.prevent="submit">
      <label class="block text-sm font-medium text-slate-700" for="nik">NIK</label>
      <input
        id="nik"
        v-model="form.nik"
        inputmode="numeric"
        maxlength="16"
        pattern="[0-9]{16}"
        required
        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
      />

      <label class="block text-sm font-medium text-slate-700" for="nama">Nama</label>
      <input
        id="nama"
        v-model="form.nama"
        required
        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
      />

      <label class="block text-sm font-medium text-slate-700" for="tgl_lahir">Tanggal lahir</label>
      <input
        id="tgl_lahir"
        v-model="form.tgl_lahir"
        required
        type="date"
        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
      />

      <p v-if="message" class="rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-800">{{ message }}</p>
      <p v-if="error" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

      <button
        type="submit"
        class="rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800 disabled:opacity-60"
        :disabled="loading"
      >
        {{ loading ? 'Menyimpan...' : 'Tautkan data' }}
      </button>
    </form>
  </section>
</template>
