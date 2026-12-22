<!-- Thời gian hiển thị và công tắc bật tắt của banner hoặc thông báo. -->
<script setup>
defineProps({ prefix: { type: String, required: true }, endRequired: Boolean })
// The parent's form fields, two-way: v-model:starts, v-model:ends, v-model:active.
const starts = defineModel('starts', { type: String, default: '' })
const ends = defineModel('ends', { type: String, default: '' })
const active = defineModel('active', { type: Boolean, default: true })
</script>
<template>
  <div class="content-form-grid">
    <div>
      <label class="form-label" :for="`${prefix}-starts`">Bắt đầu hiển thị</label>
      <input :id="`${prefix}-starts`" v-model="starts" type="datetime-local" class="form-control" />
      <p class="content-hint mt-1">Để trống: hiện ngay.</p>
    </div>
    <div>
      <label class="form-label" :for="`${prefix}-ends`">Hết hạn</label>
      <input :id="`${prefix}-ends`" v-model="ends" type="datetime-local" class="form-control" :required="endRequired" />
      <p v-if="!endRequired" class="content-hint mt-1">Để trống: hiện tới khi tắt.</p>
    </div>
  </div>
  <div class="form-check">
    <input :id="`${prefix}-active`" v-model="active" class="form-check-input" type="checkbox" />
    <label class="form-check-label" :for="`${prefix}-active`">Bật</label>
  </div>
</template>
