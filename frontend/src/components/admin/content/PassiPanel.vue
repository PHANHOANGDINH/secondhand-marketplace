<!-- Quản lý nội dung: câu chữ của Passi theo từng tình huống, công tắc từng loại lời mời, câu thêm và tình huống mới. -->
<script setup>
import '../../../styles/content-admin.css'
import { computed, onMounted, ref } from 'vue'
import { listContent, removeContent, saveContent, switchNudge } from '../../../api/content.api'
import { refreshSiteContent } from '../../../composables/useSiteContent'
import { useFeedback } from '../../../composables/useFeedback'
import { fromLocalInput, scheduleState, toLocalInput } from '../../../composables/useContentSection'
import { groupLabel, nudgeLabels, setLabel, templateGroup, variantLabel } from '../../../composables/nudgeLabels'
import ConfirmDelete from '../../ui/ConfirmDelete.vue'
import StatusBadge from '../../ui/StatusBadge.vue'
import DomainFeedback from '../../DomainFeedback.vue'
import FormErrors from './FormErrors.vue'
import PassiRepliesEditor, { toReplyData, toReplyForm } from './PassiRepliesEditor.vue'
import ScheduleFields from './ScheduleFields.vue'
// A situation may have several lines; when more than one is on, each invitation says one of them. A placeholder such
// as {tên} is filled in when Passi speaks; the server refuses one this situation cannot fill. Pieces said inside other
// sentences (the greeting by time of day, the price comparison, the auction line) keep one line and their buttons.
const PAGES = {
  ANY: 'Mọi trang',
  HOME: 'Trang chủ',
  PRODUCTS: 'Danh sách sản phẩm',
  PRODUCT: 'Trang một sản phẩm',
  AUCTIONS: 'Trang đấu giá',
  CART: 'Giỏ hàng',
}
const AUDIENCES = { ALL: 'Mọi người', USERS: 'Người đã đăng nhập', GUESTS: 'Khách chưa đăng nhập' }
const CUSTOM_PLACEHOLDERS = ['{khách}', '{lời chào}']
const NEW = 'NEW'
const data = ref(null),
  editing = ref(null),
  form = ref(null)
const { busy, error, errors, success, run, clear } = useFeedback()
const reload = async () => (data.value = await listContent('assistant'))
onMounted(() => run(reload))
const switches = computed(() => Object.fromEntries((data.value?.switches || []).map((row) => [row.type, row.is_enabled])))
const situations = computed(() => Object.fromEntries((data.value?.situations || []).map((row) => [row.id, row])))
const groupOf = (row) => (row.situation_id ? `custom_${row.situation_id}` : templateGroup(row.set || row.code))
const groups = computed(() => {
  const out = new Map()
  for (const row of data.value?.templates || []) {
    const group = groupOf(row)
    if (!out.has(group)) out.set(group, [])
    out.get(group).push(row)
  }
  return [...out].map(([group, rows]) => {
    const situation = rows[0].situation_id ? situations.value[rows[0].situation_id] : null
    return { group, rows, situation, label: situation ? situation.name : groupLabel(group), switchable: group in switches.value, addable: rows.find((row) => !row.part)?.set }
  })
})
// First lines that more lines may be added to: every situation but the pieces of other sentences.
const sets = computed(() => (data.value?.templates || []).filter((row) => !row.part && !row.added))
const setName = (row) => (row.situation_id ? `Tình huống: ${situations.value[row.situation_id]?.name}` : setLabel(row.set))
const firstOf = (set) => sets.value.find((row) => row.set === set)
const lineLabel = (row) => (row.situation_id ? variantLabel(row.code.replace(/^custom_\d+/, 'custom')) : variantLabel(row.code))
const settingsOf = (situation) =>
  `${PAGES[situation.page]} · sau ${situation.delay_seconds} giây · ${AUDIENCES[situation.audience]}`
// What the form for a line may use: those of its situation (a new situation: {khách} and {lời chào}).
const rules = computed(() => {
  const chosen = form.value?.set
  if (editing.value?.kind !== 'line' && chosen === NEW) return { placeholders: CUSTOM_PLACEHOLDERS, tokens: [], canRemind: false, part: false }
  const set = editing.value?.kind === 'line' ? editing.value.row : firstOf(chosen)
  return set
    ? { placeholders: set.placeholders, tokens: set.path_tokens || [], canRemind: !!set.can_remind, part: !!set.part }
    : { placeholders: [], tokens: [], canRemind: false, part: false }
})

const blankSituation = () => ({ name: '', page: 'HOME', delay_seconds: 5, audience: 'ALL', starts_at: '', ends_at: '', is_active: true })
function edit(row) {
  clear()
  editing.value = { kind: 'line', row }
  form.value = { message: row.message, replies: row.part ? row.replies.map((reply) => ({ ...reply })) : row.replies.map(toReplyForm) }
}
function add(set = '') {
  clear()
  editing.value = { kind: 'add' }
  form.value = { set, message: '', replies: [], ...blankSituation() }
}
function editSituation(situation) {
  clear()
  editing.value = { kind: 'situation', row: situation }
  form.value = { ...situation, starts_at: toLocalInput(situation.starts_at), ends_at: toLocalInput(situation.ends_at) }
}
const close = () => (editing.value = null)
const settings = () => ({
  name: form.value.name.trim(),
  page: form.value.page,
  delay_seconds: Number(form.value.delay_seconds),
  audience: form.value.audience,
  starts_at: fromLocalInput(form.value.starts_at),
  ends_at: fromLocalInput(form.value.ends_at),
  is_active: form.value.is_active,
})
const words = () => ({ message: form.value.message.trim(), replies: rules.value.part ? form.value.replies : form.value.replies.map(toReplyData) })
async function save() {
  const { kind, row } = editing.value
  const done = await run(
    async () => {
      if (kind === 'line') await saveContent('assistant/templates', row, words())
      else if (kind === 'situation') await saveContent('assistant/situations', row, settings())
      else if (form.value.set === NEW) await saveContent('assistant/situations', null, { ...settings(), ...words() })
      else await saveContent('assistant/templates', null, { set: form.value.set, ...words() })
      await reload()
    },
    kind === 'situation' ? 'Đã lưu tình huống.' : 'Đã lưu câu chữ. Passi dùng câu mới từ lời mời kế tiếp.',
  )
  if (!done) return
  close()
  // The browser's own list of situations (page, wait, who) changes with them.
  if (kind === 'situation' || form.value?.set === NEW) refreshSiteContent()
}
// Server rows are already in the shape the server takes back. A switch the server refused goes back where it was.
async function turn(row, on, event) {
  const done = await run(
    async () => {
      await saveContent('assistant/templates', row, { message: row.message, replies: row.replies, is_enabled: on })
      await reload()
    },
    on ? 'Đã bật câu này.' : 'Đã tắt câu này.',
  )
  if (!done) event.target.checked = !on
}
async function remove(section, row, message) {
  const done = await run(async () => {
    await removeContent(section, row)
    await reload()
  }, message)
  if (done && section === 'assistant/situations') refreshSiteContent()
}
async function toggle(type, enabled, event) {
  const done = await run(async () => {
    await switchNudge(type, enabled)
    await reload()
  }, enabled ? `Đã bật “${nudgeLabels[type]}”.` : `Đã tắt “${nudgeLabels[type]}”.`)
  if (!done) event.target.checked = !enabled
}
const insert = (placeholder) => (form.value.message += placeholder)
</script>
<template>
  <div>
    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
      <button type="button" class="btn btn-primary" :disabled="!data" data-new-line @click="add()">Thêm câu mới</button>
    </div>
    <DomainFeedback :busy="busy && !data" :error="editing ? '' : error" :success="success" />
    <form v-if="editing && editing.kind !== 'line'" class="content-form mb-3" data-passi-form @submit.prevent="save">
      <strong>{{ editing.kind === 'situation' ? 'Sửa tình huống' : 'Câu mới' }}</strong>
      <div v-if="editing.kind === 'add'">
        <label class="form-label" for="passi-set">Tình huống</label>
        <select id="passi-set" v-model="form.set" class="form-select" required data-passi-set>
          <option value="" disabled>Chọn tình huống…</option>
          <option :value="NEW">Tình huống mới…</option>
          <option v-for="row in sets" :key="row.id" :value="row.set">{{ setName(row) }}</option>
        </select>
      </div>
      <template v-if="editing.kind === 'situation' || form.set === NEW">
        <div>
          <label class="form-label" for="situation-name">Tên tình huống (chỉ quản trị viên thấy)</label>
          <input id="situation-name" v-model="form.name" class="form-control" maxlength="120" required placeholder="Ví dụ: Chào Tết" />
        </div>
        <div class="content-form-grid">
          <div>
            <label class="form-label" for="situation-page">Nói ở trang</label>
            <select id="situation-page" v-model="form.page" class="form-select">
              <option v-for="(label, value) in PAGES" :key="value" :value="value">{{ label }}</option>
            </select>
          </div>
          <div>
            <label class="form-label" for="situation-delay">Sau khi ở trang (giây)</label>
            <input id="situation-delay" v-model.number="form.delay_seconds" type="number" min="3" max="120" class="form-control" required />
          </div>
          <div>
            <label class="form-label" for="situation-audience">Ai thấy</label>
            <select id="situation-audience" v-model="form.audience" class="form-select">
              <option v-for="(label, value) in AUDIENCES" :key="value" :value="value">{{ label }}</option>
            </select>
          </div>
        </div>
        <ScheduleFields v-model:starts="form.starts_at" v-model:ends="form.ends_at" v-model:active="form.is_active" prefix="situation" />
      </template>
      <template v-if="editing.kind === 'add'">
        <div>
          <label class="form-label" for="passi-message">Lời Passi nói</label>
          <textarea id="passi-message" v-model="form.message" class="form-control" rows="2" maxlength="300" required></textarea>
          <div v-if="rules.placeholders.length" class="passi-vars" role="group" aria-label="Chèn biến vào lời nói">
            <button v-for="name in rules.placeholders" :key="name" type="button" class="btn btn-sm btn-outline-secondary" @click="insert(name)">{{ name }}</button>
          </div>
        </div>
        <PassiRepliesEditor v-model="form.replies" prefix="passi-new" :tokens="rules.tokens" :placeholders="rules.placeholders" :can-remind="rules.canRemind" />
      </template>
      <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
      <FormErrors :errors="errors" />
      <div class="content-form-actions">
        <button class="btn btn-primary" :disabled="busy">{{ editing.kind === 'situation' ? 'Lưu tình huống' : 'Lưu câu' }}</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Hủy</button>
      </div>
    </form>
    <section v-for="group in groups" :key="group.group" class="passi-group" :data-group="group.group">
      <header class="passi-group-head">
        <div>
          <h3 class="h6 m-0">{{ group.label }}</h3>
          <span v-if="group.situation" class="content-row-meta">{{ settingsOf(group.situation) }}</span>
        </div>
        <div class="passi-group-actions">
          <div v-if="group.switchable" class="form-check form-switch m-0">
            <input
              :id="`switch-${group.group}`"
              class="form-check-input"
              type="checkbox"
              role="switch"
              :checked="switches[group.group]"
              :disabled="busy"
              :data-switch="group.group"
              @change="toggle(group.group, $event.target.checked, $event)"
            />
            <label class="form-check-label" :for="`switch-${group.group}`">{{ switches[group.group] ? 'Đang bật' : 'Đang tắt' }}</label>
          </div>
          <template v-if="group.situation">
            <StatusBadge :status="scheduleState(group.situation).tone === 'success' ? 'ACTIVE' : 'HIDDEN'" :label="scheduleState(group.situation).label" />
            <button type="button" class="btn btn-sm btn-outline-primary" :data-edit-situation="group.situation.id" @click="editSituation(group.situation)">Sửa cài đặt</button>
            <ConfirmDelete :disabled="busy" subject="tình huống này và mọi câu của nó" @confirm="remove('assistant/situations', group.situation, 'Đã xóa tình huống.')" />
          </template>
          <button v-if="group.addable" type="button" class="btn btn-sm btn-outline-primary" :data-add-line="group.group" @click="add(group.addable)">Thêm câu</button>
        </div>
      </header>
      <ul class="content-list">
        <li v-for="row in group.rows" :key="row.id" class="content-row" :data-template="row.code" :class="{ 'is-off': !row.part && !row.is_enabled }">
          <form v-if="editing?.kind === 'line' && editing.row.id === row.id" class="content-form m-0" style="grid-column: 1 / -1" @submit.prevent="save">
            <strong>{{ lineLabel(row) }}</strong>
            <div>
              <label class="form-label" :for="`message-${row.id}`">Lời Passi nói</label>
              <textarea :id="`message-${row.id}`" v-model="form.message" class="form-control" rows="2" maxlength="300" required></textarea>
              <div v-if="row.placeholders.length" class="passi-vars" role="group" aria-label="Chèn biến vào lời nói">
                <button v-for="name in row.placeholders" :key="name" type="button" class="btn btn-sm btn-outline-secondary" @click="insert(name)">{{ name }}</button>
              </div>
            </div>
            <template v-if="row.part">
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
            </template>
            <PassiRepliesEditor
              v-else
              v-model="form.replies"
              :prefix="`line-${row.id}`"
              :tokens="row.path_tokens || []"
              :placeholders="row.placeholders"
              :can-remind="!!row.can_remind"
            />
            <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
            <FormErrors :errors="errors" />
            <div class="content-form-actions">
              <button class="btn btn-primary" :disabled="busy">Lưu câu chữ</button>
              <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Hủy</button>
            </div>
          </form>
          <template v-else>
            <div class="content-row-main">
              <span class="content-row-meta">{{ lineLabel(row) }}</span>
              <span>{{ row.message }}</span>
              <span v-if="row.replies.length" class="content-row-meta">Nút: {{ row.replies.map((reply) => reply.label).join(' · ') }}</span>
            </div>
            <div class="content-row-actions">
              <div v-if="!row.part" class="form-check form-switch m-0">
                <input
                  :id="`line-${row.id}`"
                  class="form-check-input"
                  type="checkbox"
                  role="switch"
                  :checked="row.is_enabled"
                  :disabled="busy"
                  :data-line-switch="row.code"
                  @change="turn(row, $event.target.checked, $event)"
                />
                <label class="form-check-label" :for="`line-${row.id}`">{{ row.is_enabled ? 'Đang dùng' : 'Không dùng' }}</label>
              </div>
              <button type="button" class="btn btn-sm btn-outline-primary" @click="edit(row)">Sửa</button>
              <ConfirmDelete v-if="row.added" :disabled="busy" subject="câu này" @confirm="remove('assistant/templates', row, 'Đã xóa câu.')" />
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
.passi-group-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--space-2);
}
.passi-vars {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1);
  margin-top: var(--space-2);
}
.content-row.is-off .content-row-main {
  opacity: 0.6;
}
</style>
