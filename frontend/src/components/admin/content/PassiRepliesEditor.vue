<!-- Các nút trả lời nhanh của một câu Passi: thêm, bớt, đổi việc mỗi nút làm (tối đa 3). -->
<script setup>
// Each reply does one thing: open a page of the site (a path beginning with "/"), ask Passi a question, or "Nhắc tôi"
// where the situation is about an auction. The server checks the same rules.
const props = defineProps({
  prefix: { type: String, required: true },
  tokens: { type: Array, default: () => [] },
  placeholders: { type: Array, default: () => [] },
  canRemind: Boolean,
})
const replies = defineModel({ type: Array, required: true })
const add = () =>
  replies.value.length < MAX_REPLIES &&
  replies.value.push({ label: '', action: 'to', target: '', users: false })
const drop = (index) => replies.value.splice(index, 1)
const insert = (index, placeholder) => (replies.value[index].target += placeholder)
const hint = () =>
  props.tokens.length ? `Ví dụ /products?sort=newest. Dùng được: ${props.tokens.join(', ')}.` : 'Ví dụ /products?sort=newest hoặc /auctions.'
</script>
<script>
export const MAX_REPLIES = 3
/** Nút từ máy chủ sang ô nhập, và ngược lại. */
export const toReplyForm = (reply) => ({
  label: reply.label,
  action: reply.remind ? 'remind' : 'ask' in reply ? 'ask' : 'to',
  target: reply.to ?? reply.ask ?? '',
  users: !!reply.users,
})
export const toReplyData = (reply) => ({
  label: reply.label.trim(),
  ...(reply.action === 'remind' ? { remind: true } : { [reply.action]: reply.target.trim() }),
  users: reply.users,
})
</script>
<template>
  <fieldset class="passi-replies">
    <legend class="form-label">Nút trả lời ({{ replies.length }}/{{ MAX_REPLIES }})</legend>
    <p v-if="!replies.length" class="content-hint">Chưa có nút nào, người xem chỉ có "Để sau".</p>
    <div v-for="(reply, index) in replies" :key="index" class="passi-reply" :data-reply="index">
      <div class="content-form-grid">
        <div>
          <label class="form-label" :for="`${prefix}-label-${index}`">Chữ trên nút {{ index + 1 }}</label>
          <input :id="`${prefix}-label-${index}`" v-model="reply.label" class="form-control" maxlength="60" required />
        </div>
        <div>
          <label class="form-label" :for="`${prefix}-action-${index}`">Khi bấm</label>
          <select :id="`${prefix}-action-${index}`" v-model="reply.action" class="form-select" data-reply-action>
            <option value="to">Mở một trang trên sàn</option>
            <option value="ask">Hỏi Passi một câu</option>
            <option v-if="canRemind || reply.action === 'remind'" value="remind">Nhắc tôi trước giờ mở phiên</option>
          </select>
        </div>
      </div>
      <div v-if="reply.action !== 'remind'">
        <label class="form-label" :for="`${prefix}-target-${index}`">{{ reply.action === 'to' ? 'Đường dẫn' : 'Câu hỏi gửi Passi' }}</label>
        <input
          :id="`${prefix}-target-${index}`"
          v-model="reply.target"
          class="form-control"
          :maxlength="reply.action === 'to' ? 200 : 300"
          :placeholder="reply.action === 'to' ? '/products?sort=newest' : ''"
          required
        />
        <p v-if="reply.action === 'to'" class="content-hint mt-1">{{ hint() }}</p>
        <div v-else-if="placeholders.length" class="passi-reply-vars" role="group" aria-label="Chèn biến vào câu hỏi">
          <button v-for="name in placeholders" :key="name" type="button" class="btn btn-sm btn-outline-secondary" @click="insert(index, name)">{{ name }}</button>
        </div>
      </div>
      <div class="passi-reply-foot">
        <div class="form-check m-0">
          <input :id="`${prefix}-users-${index}`" v-model="reply.users" class="form-check-input" type="checkbox" :disabled="reply.action === 'remind'" />
          <label class="form-check-label" :for="`${prefix}-users-${index}`">Chỉ hiện cho người đã đăng nhập</label>
        </div>
        <button type="button" class="btn btn-sm btn-outline-danger" data-drop-reply @click="drop(index)">Bỏ nút này</button>
      </div>
    </div>
    <button v-if="replies.length < MAX_REPLIES" type="button" class="btn btn-sm btn-outline-primary" data-add-reply @click="add">Thêm nút</button>
  </fieldset>
</template>
<style scoped>
.passi-replies {
  display: grid;
  gap: var(--space-2);
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}
.passi-replies > .btn {
  justify-self: start;
}
.passi-reply {
  display: grid;
  gap: var(--space-2);
  padding: var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}
.passi-reply-foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-2);
}
.passi-reply-vars {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1);
  margin-top: var(--space-2);
}
</style>
