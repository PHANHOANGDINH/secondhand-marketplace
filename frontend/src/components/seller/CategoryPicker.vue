<!-- Ô chọn danh mục gõ được để tìm (không phân biệt dấu). Không có danh mục hợp thì chọn "Khác" kèm tên vừa gõ. -->
<script setup>
import { computed, ref, watch } from 'vue'

const props = defineProps({
  idPrefix: { type: String, default: '' },
  modelValue: { type: [String, Number], default: '' },
  // From categoryOptions(): label carries one "— " per level; the "Khác" option has other: true.
  options: { type: Array, default: () => [] },
  errors: { type: Array, default: () => [] },
  required: Boolean,
  disabled: Boolean,
})
const emit = defineEmits(['update:modelValue', 'suggest'])

const inputId = computed(() => `${props.idPrefix}category_id`)
const listId = computed(() => `${inputId.value}-list`)
const plain = (text) =>
  String(text ?? '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
    .trim()

// Each option with its name, level and full path ("Điện tử › Laptop") for search and display.
const items = computed(() => {
  const trail = []
  return props.options
    .filter((option) => option.value !== '')
    .map((option) => {
      const match = /^((?:— )*)(.*)$/.exec(String(option.label))
      const depth = match[1].length / 2
      trail.length = depth
      trail[depth] = match[2]
      const path = trail.slice(0, depth + 1).join(' › ')
      return { ...option, name: match[2], depth, path, key: plain(path) }
    })
})
const selected = computed(() =>
  items.value.find((item) => String(item.value) === String(props.modelValue)),
)
const other = computed(() => items.value.find((item) => item.other))

const query = ref('')
const editing = ref(false)
const expanded = ref(false)
const active = ref(-1)
watch(
  selected,
  (item) => {
    if (!editing.value) query.value = item?.path ?? ''
  },
  { immediate: true },
)

const typed = computed(() => (editing.value ? plain(query.value) : ''))
const shown = computed(() => {
  const words = typed.value.split(/\s+/).filter(Boolean)
  return words.length
    ? items.value.filter((item) => words.every((word) => item.key.includes(word)))
    : items.value
})
// Typed text that no category matches exactly: offer "Khác" with that text as the suggested name.
const offerOther = computed(
  () =>
    Boolean(other.value) &&
    typed.value !== '' &&
    !items.value.some((item) => plain(item.name) === typed.value || item.key === typed.value),
)
const rows = computed(() => [
  ...shown.value.map((item) => ({ ...item, id: `${listId.value}-${item.value}` })),
  ...(offerOther.value ? [{ id: `${listId.value}-suggest`, suggest: true }] : []),
])

function open() {
  if (props.disabled) return
  expanded.value = true
}
function close() {
  expanded.value = false
  editing.value = false
  active.value = -1
  query.value = selected.value?.path ?? ''
}
function onFocus(event) {
  open()
  event.target.select?.()
}
function onInput(event) {
  editing.value = true
  query.value = event.target.value
  active.value = rows.value.length ? 0 : -1
  open()
}
function choose(row) {
  if (row.suggest) {
    const text = query.value.trim()
    emit('update:modelValue', other.value.value)
    emit('suggest', text)
  } else emit('update:modelValue', row.value)
  editing.value = false
  close()
}
function onKeydown(event) {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault()
    if (!expanded.value) return open()
    const step = event.key === 'ArrowDown' ? 1 : -1
    active.value = (active.value + step + rows.value.length) % Math.max(rows.value.length, 1)
  } else if (event.key === 'Enter' && expanded.value) {
    // Enter picks the highlighted row instead of submitting the form.
    event.preventDefault()
    if (rows.value[active.value]) choose(rows.value[active.value])
  } else if (event.key === 'Escape' && expanded.value) {
    event.preventDefault()
    close()
  }
}
</script>

<template>
  <div class="mb-3 category-picker">
    <label :for="inputId" class="form-label"
      >Danh mục<span v-if="required" class="ui-required" aria-hidden="true"> *</span></label
    >
    <div class="category-picker-field">
      <input
        :id="inputId"
        :value="query"
        type="text"
        role="combobox"
        autocomplete="off"
        aria-autocomplete="list"
        :aria-expanded="expanded ? 'true' : 'false'"
        :aria-controls="listId"
        :aria-activedescendant="expanded && rows[active] ? rows[active].id : undefined"
        :aria-required="required ? 'true' : undefined"
        :aria-invalid="errors.length ? 'true' : undefined"
        :aria-describedby="errors.length ? `${inputId}-errors` : `${inputId}-hint`"
        :disabled="disabled"
        placeholder="Gõ để tìm, ví dụ: điện thoại, áo khoác…"
        class="form-select"
        :class="{ 'is-invalid': errors.length }"
        data-category-search
        @focus="onFocus"
        @click="open"
        @input="onInput"
        @keydown="onKeydown"
        @blur="close"
      />
      <ul
        v-show="expanded"
        :id="listId"
        role="listbox"
        aria-label="Danh mục"
        class="category-picker-list"
      >
        <li
          v-for="(row, index) in rows"
          :id="row.id"
          :key="row.id"
          role="option"
          :aria-selected="
            !row.suggest && String(row.value) === String(modelValue) ? 'true' : 'false'
          "
          :class="{
            'is-active': index === active,
            'is-root': !row.suggest && row.depth === 0 && !typed,
            'is-suggest': row.suggest,
          }"
          :style="
            !row.suggest && !typed
              ? { paddingInlineStart: `${0.75 + row.depth * 1}rem` }
              : undefined
          "
          :data-category-option="row.suggest ? 'suggest' : row.value"
          @mousedown.prevent="choose(row)"
          @mousemove="active = index"
        >
          <template v-if="row.suggest"
            >Không có danh mục này? Chọn <strong>{{ other.name }}</strong> và ghi “{{
              query.trim()
            }}”</template
          >
          <template v-else>{{ typed ? row.path : row.name }}</template>
        </li>
        <li v-if="!rows.length" role="presentation" class="category-picker-empty">
          Không tìm thấy danh mục phù hợp.
        </li>
      </ul>
    </div>
    <p :id="`${inputId}-hint`" class="form-text mb-0">
      Gõ vài chữ để lọc. Không có danh mục phù hợp thì chọn “{{ other?.name || 'Khác' }}”.
    </p>
    <div v-if="errors.length" :id="`${inputId}-errors`" class="invalid-feedback d-block">
      <div v-for="message in errors" :key="message">{{ message }}</div>
    </div>
  </div>
</template>

<style scoped>
.category-picker-field {
  position: relative;
}
.category-picker-list {
  position: absolute;
  z-index: 20;
  inset-inline: 0;
  top: calc(100% + 4px);
  max-height: 18rem;
  overflow-y: auto;
  margin: 0;
  padding: 0.25rem 0;
  list-style: none;
  background: var(--surface, #fff);
  border: 1px solid var(--border, #dee2e6);
  border-radius: var(--radius-sm, 0.375rem);
  box-shadow: 0 8px 24px rgb(0 0 0 / 12%);
}
.category-picker-list li {
  padding: 0.4rem 0.75rem;
  cursor: pointer;
}
.category-picker-list li.is-root {
  font-weight: 600;
}
.category-picker-list li.is-active,
.category-picker-list li[aria-selected='true'] {
  background: var(--bs-primary-bg-subtle, #e7f1ff);
}
.category-picker-list li.is-suggest {
  border-top: 1px solid var(--border, #dee2e6);
  color: var(--primary-ink, inherit);
}
.category-picker-list .category-picker-empty {
  color: var(--text-muted, #6c757d);
  cursor: default;
}
@media (prefers-reduced-motion: no-preference) {
  .category-picker-list {
    animation: motion-drop var(--duration-enter) var(--ease-out) both;
  }
}
</style>
