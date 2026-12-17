<!-- Quản trị: kháng nghị gian hàng. -->
<script setup>
import { onMounted, reactive, ref, watch } from 'vue'
import { decideShopAppeal, listShopAppeals } from '../api/shopAppeal.api'
import { useFeedback } from '../composables/useFeedback'
import DomainFeedback from '../components/DomainFeedback.vue'
import CollectionPager from '../components/CollectionPager.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import StatusBadge from '../components/ui/StatusBadge.vue'
import AppIcon from '../components/ui/AppIcon.vue'

// Suspended shops asking to be reopened. Approving reopens the shop (same checks as the shops page).
const result = ref(null)
const status = ref('PENDING')
const reasons = reactive({})
const { busy, error, errors, success, run } = useFeedback()
const labels = { PENDING: 'Chờ xem xét', APPROVED: 'Đã mở lại', REJECTED: 'Đã từ chối' }
const tone = { PENDING: 'PENDING', APPROVED: 'ACTIVE', REJECTED: 'REJECTED' }
const date = (value) =>
  value ? new Date(value).toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' }) : ''
async function load(page = 1) {
  await run(async () => {
    result.value = await listShopAppeals({ page, per_page: 20, status: status.value })
  })
}
async function decide(appeal, decision) {
  const ok = await run(
    () => decideShopAppeal(appeal.id, { decision, reason: reasons[appeal.id] || '' }),
    decision === 'APPROVED'
      ? `Đã mở lại gian hàng ${appeal.shop.name}.`
      : 'Đã từ chối yêu cầu mở lại.',
  )
  if (ok) {
    const message = success.value
    await load()
    success.value = message
  }
}
watch(status, () => load())
onMounted(() => load())
// An appeal may be about one sanction (approving lifts it) or, as before, about reopening a suspended shop.
const sanctionLabels = {
  DEMOTE: 'Giảm đề xuất',
  REMOVE_BADGE: 'Gỡ huy hiệu uy tín',
  HIDE: 'Tạm ẩn gian hàng',
  LOCK: 'Khóa gian hàng',
}
</script>
<template>
  <section>
    <PageHeader
      title="Kháng nghị gian hàng"
      eyebrow="Quản trị"
      description="Gian hàng bị khóa gửi yêu cầu mở lại sau khi khắc phục vi phạm."
    />
    <div class="d-flex gap-2 mb-3">
      <label class="visually-hidden" for="appeal-status">Trạng thái</label>
      <select id="appeal-status" v-model="status" class="form-select w-auto">
        <option v-for="(label, value) in labels" :key="value" :value="value">{{ label }}</option>
      </select>
    </div>
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <EmptyState
      v-if="result && !result.data.length"
      icon="unlock"
      title="Không có yêu cầu nào"
      description="Yêu cầu mở lại gian hàng sẽ hiện ở đây."
    />
    <div v-else-if="result" class="appeal-list">
      <article
        v-for="appeal in result.data"
        :key="appeal.id"
        class="workspace-panel"
        :data-appeal="appeal.id"
      >
        <div class="workspace-panel-heading">
          <h2 class="h5 m-0">{{ appeal.shop.name }}</h2>
          <StatusBadge :status="tone[appeal.status]" :label="labels[appeal.status]" />
          <RouterLink class="ms-auto small" :to="`/admin/shops?inspect=${appeal.shop.id}`"
            >Xem gian hàng →</RouterLink
          >
        </div>
        <p class="small text-secondary mb-2">
          Chủ gian hàng: {{ appeal.owner.name }} ({{ appeal.owner.email }}) · Gửi lúc
          {{ date(appeal.created_at) }}
        </p>
        <p v-if="appeal.sanction" class="mb-2" data-appeal-sanction>
          <strong>Kháng nghị chế tài:</strong> {{ sanctionLabels[appeal.sanction.type] }} ·
          {{ appeal.sanction.reason }}
        </p>
        <p v-else-if="appeal.shop.moderation_reason" class="mb-2">
          <strong>Lý do đang khóa:</strong> {{ appeal.shop.moderation_reason }}
        </p>
        <p class="appeal-message"><AppIcon name="message" :size="15" /> {{ appeal.message }}</p>
        <p v-if="appeal.admin_note" class="small mb-0">Quyết định: {{ appeal.admin_note }}</p>
        <form v-if="appeal.status === 'PENDING'" class="mt-2" @submit.prevent>
          <label class="form-label" :for="`appeal-reason-${appeal.id}`"
            >Lý do / ghi chú gửi chủ gian hàng</label
          >
          <textarea
            :id="`appeal-reason-${appeal.id}`"
            v-model="reasons[appeal.id]"
            class="form-control"
            rows="2"
            maxlength="1000"
            required
          />
          <p v-for="(messages, field) in errors" :key="field" class="text-danger small mb-1">
            {{ messages.join(' ') }}
          </p>
          <div class="d-flex flex-wrap gap-2 mt-2">
            <button
              type="button"
              class="btn btn-primary btn-icon"
              :disabled="busy || !reasons[appeal.id]"
              data-approve
              @click="decide(appeal, 'APPROVED')"
            >
              <AppIcon name="unlock" :size="16" />Mở lại gian hàng
            </button>
            <button
              type="button"
              class="btn btn-outline-danger"
              :disabled="busy || !reasons[appeal.id]"
              data-reject
              @click="decide(appeal, 'REJECTED')"
            >
              Từ chối
            </button>
          </div>
        </form>
      </article>
    </div>
    <CollectionPager :meta="result?.meta" :busy="busy" @page="load" />
  </section>
</template>
<style scoped>
.appeal-list {
  display: grid;
  gap: var(--space-3);
}
.appeal-message {
  margin: 0;
  padding: var(--space-2) var(--space-3);
  border-radius: var(--radius-sm);
  background: var(--surface-2);
  white-space: pre-line;
  overflow-wrap: anywhere;
}
</style>
