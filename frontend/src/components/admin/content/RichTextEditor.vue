<!-- Ô soạn nội dung có định dạng cơ bản (đậm, nghiêng, tiêu đề, danh sách, trích dẫn, liên kết). -->
<script setup>
import { onMounted, ref, watch } from 'vue'
import AppIcon from '../../ui/AppIcon.vue'
// The browser's own editing, no library. What it writes is only a draft: the server keeps just the allowed tags
// (ContentHtml), so the saved page is what visitors get. Pasted text arrives without its formatting.
const props = defineProps({
  modelValue: { type: String, default: '' },
  id: { type: String, required: true },
  label: { type: String, required: true },
})
const emit = defineEmits(['update:modelValue'])
const area = ref(null)
let last = null
const tools = [
  ['bold', 'Đậm', 'B'],
  ['italic', 'Nghiêng', 'I'],
  ['h2', 'Tiêu đề mục', 'H2'],
  ['h3', 'Tiêu đề nhỏ', 'H3'],
  ['p', 'Đoạn thường', '¶'],
  ['insertUnorderedList', 'Danh sách chấm', '•'],
  ['insertOrderedList', 'Danh sách số', '1.'],
  ['blockquote', 'Khung lưu ý', '❝'],
  ['link', 'Chèn liên kết', null],
  ['removeFormat', 'Bỏ định dạng', '⌫'],
]
function show(html) {
  if (!area.value || html === last) return
  last = html
  area.value.innerHTML = html
}
onMounted(() => show(props.modelValue))
watch(() => props.modelValue, show)
function changed() {
  last = area.value.innerHTML
  emit('update:modelValue', last)
}
function apply(command) {
  area.value.focus()
  if (['h2', 'h3', 'p', 'blockquote'].includes(command)) document.execCommand('formatBlock', false, command)
  else if (command === 'link') {
    const address = window.prompt('Địa chỉ liên kết: một trang của sàn (vd. /products) hoặc địa chỉ https://')
    if (!address) return
    if (!/^(\/(?!\/)|https:\/\/)/.test(address.trim())) {
      window.alert('Chỉ dùng trang của sàn (bắt đầu bằng /) hoặc địa chỉ https://')
      return
    }
    document.execCommand('createLink', false, address.trim())
  } else document.execCommand(command)
  changed()
}
function paste(event) {
  event.preventDefault()
  document.execCommand('insertText', false, event.clipboardData.getData('text/plain'))
}
</script>
<template>
  <div class="rich-editor">
    <div class="rich-tools" role="toolbar" :aria-label="`Định dạng: ${label}`" :aria-controls="id">
      <button
        v-for="[command, title, mark] in tools"
        :key="command"
        type="button"
        class="rich-tool"
        :title="title"
        :aria-label="title"
        :data-tool="command"
        @mousedown.prevent
        @click="apply(command)"
      >
        <AppIcon v-if="!mark" name="arrowRight" :size="16" /><template v-else>{{ mark }}</template>
      </button>
    </div>
    <div
      :id="id"
      ref="area"
      class="rich-area form-control"
      contenteditable="true"
      role="textbox"
      aria-multiline="true"
      :aria-label="label"
      @input="changed"
      @blur="changed"
      @paste="paste"
    ></div>
  </div>
</template>
<style scoped>
.rich-editor {
  display: grid;
  gap: var(--space-2);
}
.rich-tools {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1);
}
.rich-tool {
  min-width: var(--control-height);
  height: var(--control-height);
  padding: 0 var(--space-2);
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--surface);
  color: var(--text);
  font-weight: 700;
}
.rich-tool:hover {
  border-color: var(--primary);
}
.rich-tool:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 2px;
}
.rich-area {
  min-height: 18rem;
  max-height: 34rem;
  overflow-y: auto;
  line-height: 1.6;
}
.rich-area :deep(h2) {
  margin: var(--space-4) 0 var(--space-2);
  font-size: 1.15rem;
}
.rich-area :deep(h3) {
  margin: var(--space-3) 0 var(--space-2);
  font-size: 1rem;
}
.rich-area :deep(blockquote) {
  padding: var(--space-2) var(--space-3);
  border-left: 3px solid var(--primary);
  background: var(--primary-soft);
}
</style>
