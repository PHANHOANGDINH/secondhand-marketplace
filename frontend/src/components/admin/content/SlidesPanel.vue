<!-- Quản lý nội dung: các slide của dải chạy dưới ô tìm kiếm trang chủ (xen kẽ với tin mới lên sàn). -->
<script setup>
import '../../../styles/content-admin.css'
import { fromLocalInput, scheduleState, toLocalInput, useContentSection } from '../../../composables/useContentSection'
import AppIcon from '../../ui/AppIcon.vue'
import ConfirmDelete from '../../ui/ConfirmDelete.vue'
import DomainFeedback from '../../DomainFeedback.vue'
import StatusBadge from '../../ui/StatusBadge.vue'
import FormErrors from './FormErrors.vue'
import ScheduleFields from './ScheduleFields.vue'
// The icons the server takes (HomeSlide::ICONS), with a Vietnamese name for the list.
const ICONS = {
  upload: 'Tải lên',
  gavel: 'Búa đấu giá',
  shield: 'Khiên',
  image: 'Ảnh',
  tag: 'Nhãn giá',
  bolt: 'Tia chớp',
  clock: 'Đồng hồ',
  wallet: 'Ví',
  cart: 'Giỏ hàng',
  flag: 'Lá cờ',
  truck: 'Xe giao hàng',
  gift: 'Quà',
  ticket: 'Phiếu giảm giá',
  star: 'Ngôi sao',
  heart: 'Trái tim',
  store: 'Cửa hàng',
  message: 'Tin nhắn',
  bell: 'Chuông',
  chart: 'Biểu đồ',
  search: 'Kính lúp',
  check: 'Dấu tích',
  send: 'Gửi',
  user: 'Người',
  users: 'Nhiều người',
  box: 'Hộp',
  home: 'Nhà',
  pin: 'Ghim vị trí',
  receipt: 'Hóa đơn',
}
const TONES = { band: 'Hồng nhạt', auction: 'Đỏ đậm', primary: 'Màu chính' }
const MAX_POINTS = 3
const { rows, editing, form, busy, error, errors, success, open, close, save, remove } = useContentSection('slides', {
  blank: () => ({ eyebrow: '', title: '', text: '', icon: 'gift', tone: 'band', points: [], cta: 'Xem ngay', link: '/products', sort_order: 100, starts_at: '', ends_at: '', is_active: true }),
  toForm: (row) => ({ ...row, points: row.points.map((point) => ({ ...point })), starts_at: toLocalInput(row.starts_at), ends_at: toLocalInput(row.ends_at) }),
  toData: (form) => ({
    eyebrow: form.eyebrow.trim(),
    title: form.title.trim(),
    text: form.text.trim(),
    icon: form.icon,
    tone: form.tone,
    points: form.points.map((point) => ({ icon: point.icon, text: point.text.trim() })),
    cta: form.cta.trim(),
    link: form.link.trim(),
    sort_order: Number(form.sort_order) || 0,
    starts_at: fromLocalInput(form.starts_at),
    ends_at: fromLocalInput(form.ends_at),
    is_active: form.is_active,
  }),
})
const addPoint = () => form.value.points.push({ icon: 'check', text: '' })
</script>
<template>
  <div>
    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
      <button type="button" class="btn btn-primary" data-new-slide @click="open()">Thêm slide</button>
    </div>
    <DomainFeedback :busy="busy && !rows" :error="editing ? '' : error" :success="success" />
    <form v-if="editing" class="content-form" data-slide-form @submit.prevent="save">
      <strong>{{ editing.row ? 'Sửa slide' : 'Slide mới' }}</strong>
      <div class="content-form-grid">
        <div>
          <label class="form-label" for="slide-eyebrow">Dòng nhỏ phía trên</label>
          <input id="slide-eyebrow" v-model="form.eyebrow" class="form-control" maxlength="60" required placeholder="Đăng tin miễn phí" />
        </div>
        <div>
          <label class="form-label" for="slide-title">Tiêu đề</label>
          <input id="slide-title" v-model="form.title" class="form-control" maxlength="120" required />
        </div>
      </div>
      <div>
        <label class="form-label" for="slide-text">Mô tả</label>
        <input id="slide-text" v-model="form.text" class="form-control" maxlength="200" required />
      </div>
      <div class="content-form-grid">
        <div>
          <label class="form-label" for="slide-icon">Biểu tượng</label>
          <select id="slide-icon" v-model="form.icon" class="form-select">
            <option v-for="(label, name) in ICONS" :key="name" :value="name">{{ label }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="slide-tone">Màu nền</label>
          <select id="slide-tone" v-model="form.tone" class="form-select">
            <option v-for="(label, name) in TONES" :key="name" :value="name">{{ label }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="slide-order">Thứ tự</label>
          <input id="slide-order" v-model.number="form.sort_order" type="number" min="0" class="form-control" required />
        </div>
      </div>
      <fieldset class="slide-points">
        <legend class="form-label">Ô nhỏ bên cạnh ({{ form.points.length }}/{{ MAX_POINTS }})</legend>
        <div v-for="(point, index) in form.points" :key="index" class="slide-point" :data-slide-point="index">
          <select :id="`slide-point-icon-${index}`" v-model="point.icon" class="form-select" :aria-label="`Biểu tượng ô ${index + 1}`">
            <option v-for="(label, name) in ICONS" :key="name" :value="name">{{ label }}</option>
          </select>
          <input :id="`slide-point-text-${index}`" v-model="point.text" class="form-control" maxlength="60" required :aria-label="`Chữ ô ${index + 1}`" />
          <button type="button" class="btn btn-sm btn-outline-danger" @click="form.points.splice(index, 1)">Bỏ</button>
        </div>
        <button v-if="form.points.length < MAX_POINTS" type="button" class="btn btn-sm btn-outline-primary" data-add-point @click="addPoint">Thêm ô</button>
      </fieldset>
      <div class="content-form-grid">
        <div>
          <label class="form-label" for="slide-cta">Chữ trên nút</label>
          <input id="slide-cta" v-model="form.cta" class="form-control" maxlength="40" required />
        </div>
        <div>
          <label class="form-label" for="slide-link">Nút dẫn tới</label>
          <input id="slide-link" v-model="form.link" class="form-control" maxlength="500" required placeholder="/products hoặc https://…" />
        </div>
      </div>
      <ScheduleFields v-model:starts="form.starts_at" v-model:ends="form.ends_at" v-model:active="form.is_active" prefix="slide" />
      <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
      <FormErrors :errors="errors" />
      <div class="content-form-actions">
        <button class="btn btn-primary" :disabled="busy">Lưu slide</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Hủy</button>
      </div>
    </form>
    <p v-if="rows && !rows.length" class="content-hint">Chưa có slide nào; dải chạy chỉ còn tin mới lên sàn.</p>
    <ul v-if="rows" class="content-list">
      <li v-for="row in rows" :key="row.id" class="content-row" :data-slide-row="row.id">
        <div class="content-row-main slide-row-main">
          <span class="slide-row-icon" aria-hidden="true"><AppIcon :name="row.icon" :size="20" /></span>
          <div>
            <span class="content-row-meta">{{ row.eyebrow }}</span>
            <strong class="d-block">{{ row.title }}</strong>
            <span class="content-row-meta">{{ row.cta }} → {{ row.link }} · thứ tự {{ row.sort_order }}</span>
          </div>
        </div>
        <div class="content-row-actions">
          <StatusBadge :status="scheduleState(row).tone === 'success' ? 'ACTIVE' : 'HIDDEN'" :label="scheduleState(row).label" />
          <button type="button" class="btn btn-sm btn-outline-primary" @click="open(row)">Sửa</button>
          <ConfirmDelete :disabled="busy" subject="slide này" @confirm="remove(row)" />
        </div>
      </li>
    </ul>
  </div>
</template>
<style scoped>
.slide-points {
  display: grid;
  gap: var(--space-2);
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}
.slide-points > .btn {
  justify-self: start;
}
.slide-point {
  display: grid;
  grid-template-columns: minmax(9rem, 12rem) minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--space-2);
}
.slide-row-main {
  display: flex;
  align-items: center;
  gap: var(--space-3);
}
.slide-row-icon {
  display: inline-grid;
  flex: none;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  border-radius: var(--radius-md);
  background: var(--surface-muted);
}
@media (max-width: 575.98px) {
  .slide-point {
    grid-template-columns: minmax(0, 1fr) auto;
  }
  .slide-point select {
    grid-column: 1 / -1;
  }
}
</style>
