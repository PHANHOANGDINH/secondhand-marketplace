<!-- Tiêu đề trang. -->
<script setup>
import { inject } from 'vue'
import LteContentHeader from '../lte/LteContentHeader.vue'
import { workspaceKey } from '../lte/workspace'
// A short page header: the title and its actions share one row, so the work starts above the fold.
// Inside the admin or seller workspace it is the AdminLTE header, with the area as breadcrumb.
const props = defineProps({
  title: { type: String, required: true },
  description: String,
  eyebrow: { type: String, default: '' },
})
const area = inject(workspaceKey, '')
</script>
<template>
  <LteContentHeader v-if="area" class="mb-4" :title="props.title" :crumbs="[area, props.title]">
    <template v-if="description" #meta>{{ description }}</template>
    <slot v-if="$slots.default" />
  </LteContentHeader>
  <header v-else class="buyer-page-header">
    <div class="buyer-page-heading">
      <p v-if="eyebrow" class="buyer-eyebrow">{{ eyebrow }}</p>
      <h1>{{ title }}</h1>
      <p v-if="description" class="buyer-page-description">{{ description }}</p>
    </div>
    <div v-if="$slots.default" class="buyer-page-actions"><slot /></div>
  </header>
</template>
