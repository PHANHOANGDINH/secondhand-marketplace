<!-- Quản lý nội dung: câu chữ của Passi theo từng loại lời mời, và công tắc bật tắt từng loại. -->
<script setup>
import '../../../styles/content-admin.css'
import { computed, onMounted, ref } from 'vue'
import { listContent, saveContent, switchNudge } from '../../../api/content.api'
import { useFeedback } from '../../../composables/useFeedback'
import { groupLabel, nudgeLabels, templateGroup, variantLabel } from '../../../composables/nudgeLabels'
import DomainFeedback from '../../DomainFeedback.vue'
import FormErrors from './FormErrors.vue'
// Words only: what each quick reply does stays as it is. A placeholder such as {tên} is filled in when Passi speaks;
// the server refuses one this sentence cannot fill.
const data = ref(null),
  editing = ref(null),
  form = ref(null)
const { busy, error, errors, success, run, clear } = useFeedback()
const load = () => run(async () => (data.value = await listContent('assistant')))
onMounted(load)
const switches = computed(() => Object.fromEntries((data.value?.switches || []).map((row) => [row.type, row.is_enabled])))
const groups = computed(() => {
  const out = new Map()
  for (const row of data.value?.templates || []) {
    const group = templateGroup(row.code)
    if (!out.has(group)) out.set(group, [])
    out.get(group).push(row)
  }
  return [...out].map(([group, rows]) => ({ group, label: groupLabel(group), rows, switchable: group in switches.value }))
})
function edit(row) {
  clear()
  editing.value = row
  form.value = { message: row.message, replies: row.replies.map((reply) => ({ ...reply })) }
}
async function save() {
  const done = await run(async () => {
    await saveContent('assistant/templates', editing.value, form.value)
    data.value = await listContent('assistant')
  }, 'Đã lưu câu chữ. Passi dùng câu mới từ lời mời kế tiếp.')
  if (done) editing.value = null
}
const toggle = (type, enabled) =>
  run(async () => {
    await switchNudge(type, enabled)
    data.value = await listContent('assistant')
  }, enabled ? `Đã bật “${nudgeLabels[type]}”.` : `Đã tắt “${nudgeLabels[type]}”.`)
const insert = (field, index, placeholder) => {
  if (field === 'message') form.value.message += placeholder
  else form.value.replies[index].ask += placeholder
}
</script>
<template>
  <div>
    <p class="content-hint mb-3">
      Biến trong ngoặc nhọn, như {tên} hay {giá}, được thay bằng dữ liệu thật khi Passi nói. Mỗi câu chỉ dùng được các
      biến ghi bên dưới nó. Lời nhắc người dùng tự bấm "Nhắc tôi" luôn được gửi nên không có công tắc.
    </p>
    <DomainFeedback :busy="busy && !data" :error="editing ? '' : error" :success="success" />
    <section v-for="group in groups" :key="group.group" class="passi-group" :data-group="group.group">
      <header class="passi-group-head">
        <h3 class="h6 m-0">{{ group.label }}</h3>
        <div v-if="group.switchable" class="form-check form-switch m-0">
          <input
            :id="`switch-${group.group}`"
            class="form-check-input"
            type="checkbox"
            role="switch"
            :checked="switches[group.group]"
            :disabled="busy"
            :data-switch="group.group"
            @change="toggle(group.group, $event.target.checked)"
          />
          <label class="form-check-label" :for="`switch-${group.group}`">{{ switches[group.group] ? 'Đang bật' : 'Đang tắt' }}</label>
        </div>
      </header>
      <ul class="content-list">
        <li v-for="row in group.rows" :key="row.id" class="content-row" :data-template="row.code">
          <form v-if="editing?.id === row.id" class="content-form m-0" style="grid-column: 1 / -1" @submit.prevent="save">
            <strong>{{ variantLabel(row.code) }}</strong>
            <div>
              <label class="form-label" :for="`message-${row.id}`">Lời Passi nói</label>
              <textarea :id="`message-${row.id}`" v-model="form.message" class="form-control" rows="2" maxlength="300" required></textarea>
              <div v-if="row.placeholders.length" class="passi-vars" aria-label="Chèn biến vào lời nói">
                <button v-for="name in row.placeholders" :key="name" type="button" class="btn btn-sm btn-outline-secondary" @click="insert('message', 0, name)">{{ name }}</button>
              </div>
            </div>
            <div v-for="(reply, index) in form.replies" :key="index" class="content-form-grid">
              <div>
                <label class="form-label" :for="`label-${row.id}-${index}`">Nút trả lời {{ index + 1 }}</label>
                <input :id="`label-${row.id}-${index}`" v-model="reply.label" class="form-control" maxlength="60" required />
              </div>
              <div v-if="'ask' in reply">
                <label class="form-label" :for="`ask-${row.id}-${index}`">Câu hỏi gửi Passi khi bấm</label>
                <input :id="`ask-${row.id}-${index}`" v-model="reply.ask" class="form-control" maxlength="300" required />
              </div>
            </div>
            <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
            <FormErrors :errors="errors" />
            <div class="content-form-actions">
              <button class="btn btn-primary" :disabled="busy">Lưu câu chữ</button>
              <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="editing = null">Hủy</button>
            </div>
          </form>
          <template v-else>
            <div class="content-row-main">
              <span class="content-row-meta">{{ variantLabel(row.code) }}</span>
              <span>{{ row.message }}</span>
              <span v-if="row.replies.length" class="content-row-meta">Nút: {{ row.replies.map((reply) => reply.label).join(' · ') }}</span>
            </div>
            <div class="content-row-actions">
              <button type="button" class="btn btn-sm btn-outline-primary" @click="edit(row)">Sửa</button>
            </div>
          </template>
        </li>
      </ul>
    </section>
  </div>
</template>
<style scoped>
.passi-group-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin-bottom: var(--space-2);
}
.passi-vars {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1);
  margin-top: var(--space-2);
}
</style>
