<script setup lang="ts">
import { computed, useId } from 'vue'

const props = withDefaults(
  defineProps<{
    label: string
    modelValue?: any
    error?: string | string[]
    errors?: string[]
    name?: string
    type?: string
    required?: boolean
    id?: string
  }>(),
  { type: 'text', required: false },
)

const emit = defineEmits<{ 'update:modelValue': [value: any] }>()

const generatedId = useId()
const fieldId = computed(() => props.id ?? `field-${generatedId}`)

const errorText = computed(() => {
  if (props.errors && props.errors.length) return props.errors[0]
  if (!props.error) return ''
  return Array.isArray(props.error) ? props.error[0] : props.error
})

function onInput(event: Event) {
  emit('update:modelValue', (event.target as HTMLInputElement).value)
}
</script>

<template>
  <div class="flex flex-col gap-1">
    <label :for="fieldId" class="text-sm font-medium text-slate-700">
      {{ props.label }}
      <span v-if="props.required" class="text-red-600" aria-hidden="true">*</span>
    </label>

    <slot :id="fieldId">
      <input
        :id="fieldId"
        :type="props.type"
        :value="props.modelValue"
        :required="props.required"
        :aria-invalid="!!errorText"
        class="rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 shadow-sm transition-colors focus:outline-none focus-visible:ring-2"
        :class="
          errorText
            ? 'border-red-400 focus-visible:ring-red-500'
            : 'border-slate-300 focus-visible:ring-teal-600'
        "
        @input="onInput"
      />
    </slot>

    <p v-if="errorText" class="text-sm text-red-600">{{ errorText }}</p>
  </div>
</template>
