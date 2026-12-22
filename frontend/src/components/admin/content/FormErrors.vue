<!-- Lỗi kiểm tra của một biểu mẫu nội dung. -->
<script setup>
defineProps({ errors: { type: Object, default: () => ({}) } })
</script>
<template>
  <ul v-if="Object.keys(errors).length" class="content-errors" role="alert">
    <li v-for="(messages, field) in errors" :key="field">{{ messages.join(' ') }}</li>
  </ul>
</template>
