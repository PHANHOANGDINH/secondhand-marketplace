<!-- Quản lý nội dung: banner trang chủ (ảnh 3:1, tiêu đề, liên kết, thời gian, thứ tự, bật tắt). -->
<script setup>
import '../../../styles/content-admin.css'
import { ref } from 'vue'
import { shrinkPicture } from '../../../api/profile.api'
import { fromLocalInput, scheduleState, toLocalInput, useContentSection } from '../../../composables/useContentSection'
import { moment } from '../../../composables/servicePresentation'
import ConfirmDelete from '../../ui/ConfirmDelete.vue'
import DomainFeedback from '../../DomainFeedback.vue'
import StatusBadge from '../../ui/StatusBadge.vue'
import FormErrors from './FormErrors.vue'
import ScheduleFields from './ScheduleFields.vue'
const picked = ref(null),
  previewUrl = ref('')
const section = useContentSection('banners', {
  blank: () => ({ title: '', link: '', starts_at: '', ends_at: '', is_active: true, sort_order: 10 }),
  toForm: (row) => ({ ...row, link: row.link || '', starts_at: toLocalInput(row.starts_at), ends_at: toLocalInput(row.ends_at) }),
  // The picture is redrawn 1500×500 in the browser first: small enough to upload, the shape the home page shows.
  toData: async (form) => ({
    title: form.title.trim(),
    link: form.link.trim() || null,
    starts_at: fromLocalInput(form.starts_at),
    ends_at: fromLocalInput(form.ends_at),
    is_active: form.is_active,
    sort_order: Number(form.sort_order),
    ...(picked.value ? { image: await shrinkPicture(picked.value, 1500, 500) } : {}),
  }),
})
const { rows, editing, form, busy, error, errors, success, open, close, save, remove } = section
function start(row = null) {
  picked.value = null
  previewUrl.value = row?.image_url || ''
  open(row)
}
function choose(event) {
  picked.value = event.target.files?.[0] || null
  if (picked.value) previewUrl.value = URL.createObjectURL(picked.value)
}
const when = (row) =>
  [row.starts_at && `từ ${moment(row.starts_at)}`, row.ends_at && `đến ${moment(row.ends_at)}`].filter(Boolean).join(' ') || 'Không giới hạn'
</script>
<template>
  <div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <p class="content-hint">Banner hiện dưới phần đầu trang chủ, theo thứ tự nhỏ trước. Ảnh được cắt ngang tỉ lệ 3:1.</p>
      <button type="button" class="btn btn-primary" data-new-banner @click="start()">Thêm banner</button>
    </div>
    <DomainFeedback :busy="busy && !rows" :error="editing ? '' : error" :success="success" />
    <form v-if="editing" class="content-form" data-banner-form @submit.prevent="save">
      <strong>{{ editing.row ? 'Sửa banner' : 'Banner mới' }}</strong>
      <div class="content-form-grid">
        <div>
          <label class="form-label" for="banner-title">Tiêu đề (cũng là chữ thay ảnh)</label>
          <input id="banner-title" v-model="form.title" class="form-control" maxlength="160" required />
        </div>
        <div>
          <label class="form-label" for="banner-link">Liên kết</label>
          <input id="banner-link" v-model="form.link" class="form-control" maxlength="500" placeholder="/products hoặc https://…" />
        </div>
        <div>
          <label class="form-label" for="banner-order">Thứ tự</label>
          <input id="banner-order" v-model.number="form.sort_order" type="number" min="0" class="form-control" required />
        </div>
      </div>
      <div>
        <label class="form-label" for="banner-image">Ảnh{{ editing.row ? ' (để trống: giữ ảnh cũ)' : '' }}</label>
        <input id="banner-image" type="file" accept="image/jpeg,image/png,image/webp" class="form-control" :required="!editing.row" @change="choose" />
        <img v-if="previewUrl" :src="previewUrl" alt="Ảnh banner" class="banner-preview mt-2" />
      </div>
      <ScheduleFields
        v-model:starts="form.starts_at"
        v-model:ends="form.ends_at"
        v-model:active="form.is_active"
        prefix="banner"
      />
      <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
      <FormErrors :errors="errors" />
      <div class="content-form-actions">
        <button class="btn btn-primary" :disabled="busy">Lưu banner</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Hủy</button>
      </div>
    </form>
    <p v-if="rows && !rows.length" class="content-hint">Chưa có banner nào.</p>
    <ul v-if="rows" class="content-list">
      <li v-for="row in rows" :key="row.id" class="content-row" :data-banner="row.id">
        <div class="banner-row">
          <img :src="row.image_url" alt="" class="banner-thumb" />
          <div class="content-row-main">
            <strong>{{ row.title }}</strong>
            <span class="content-row-meta">{{ row.link || 'Không có liên kết' }} · {{ when(row) }}</span>
          </div>
        </div>
        <div class="content-row-actions">
          <StatusBadge :status="scheduleState(row).tone === 'success' ? 'ACTIVE' : 'HIDDEN'" :label="scheduleState(row).label" />
          <button type="button" class="btn btn-sm btn-outline-primary" @click="start(row)">Sửa</button>
          <ConfirmDelete :disabled="busy" subject="banner này" @confirm="remove(row)" />
        </div>
      </li>
    </ul>
  </div>
</template>
<style scoped>
.banner-row {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  min-width: 0;
}
.banner-thumb {
  flex: none;
  width: 7.5rem;
  aspect-ratio: 3 / 1;
  border-radius: var(--radius-sm);
  object-fit: cover;
}
.banner-preview {
  display: block;
  width: min(100%, 30rem);
  aspect-ratio: 3 / 1;
  border-radius: var(--radius-md);
  object-fit: cover;
}
</style>
