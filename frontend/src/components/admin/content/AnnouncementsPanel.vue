<!-- Quản lý nội dung: dòng thông báo trên đầu mọi trang (luôn có hạn, có mức ưu tiên). -->
<script setup>
import '../../../styles/content-admin.css'
import { fromLocalInput, scheduleState, toLocalInput, useContentSection } from '../../../composables/useContentSection'
import { moment } from '../../../composables/servicePresentation'
import ConfirmDelete from '../../ui/ConfirmDelete.vue'
import DomainFeedback from '../../DomainFeedback.vue'
import StatusBadge from '../../ui/StatusBadge.vue'
import FormErrors from './FormErrors.vue'
import ScheduleFields from './ScheduleFields.vue'
const { rows, editing, form, busy, error, errors, success, open, close, save, remove } = useContentSection('announcements', {
  blank: () => ({ message: '', link: '', priority: 0, starts_at: '', ends_at: '', is_active: true }),
  toForm: (row) => ({ ...row, link: row.link || '', starts_at: toLocalInput(row.starts_at), ends_at: toLocalInput(row.ends_at) }),
  toData: (form) => ({ message: form.message.trim(), link: form.link.trim() || null, priority: Number(form.priority) || 0, starts_at: fromLocalInput(form.starts_at), ends_at: fromLocalInput(form.ends_at), is_active: form.is_active }),
})
</script>
<template>
  <div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <p class="content-hint">Một dòng ở đầu mọi trang. Khi nhiều thông báo cùng hiệu lực, thông báo có mức ưu tiên cao hơn được hiện; cùng mức thì thông báo mới nhất.</p>
      <button type="button" class="btn btn-primary" data-new-announcement @click="open()">Thêm thông báo</button>
    </div>
    <DomainFeedback :busy="busy && !rows" :error="editing ? '' : error" :success="success" />
    <form v-if="editing" class="content-form" data-announcement-form @submit.prevent="save">
      <strong>{{ editing.row ? 'Sửa thông báo' : 'Thông báo mới' }}</strong>
      <div>
        <label class="form-label" for="announcement-message">Nội dung</label>
        <input id="announcement-message" v-model="form.message" class="form-control" maxlength="300" required />
      </div>
      <div>
        <label class="form-label" for="announcement-link">Liên kết "Xem chi tiết"</label>
        <input id="announcement-link" v-model="form.link" class="form-control" maxlength="500" placeholder="/help hoặc https://…" />
      </div>
      <div>
        <label class="form-label" for="announcement-priority">Mức ưu tiên (0–10)</label>
        <input id="announcement-priority" v-model.number="form.priority" type="number" min="0" max="10" class="form-control w-auto" required />
        <p class="content-hint mt-1">Số lớn hơn hiện trước.</p>
      </div>
      <ScheduleFields
        v-model:starts="form.starts_at"
        v-model:ends="form.ends_at"
        v-model:active="form.is_active"
        prefix="announcement"
        end-required
      />
      <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
      <FormErrors :errors="errors" />
      <div class="content-form-actions">
        <button class="btn btn-primary" :disabled="busy">Lưu thông báo</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Hủy</button>
      </div>
    </form>
    <p v-if="rows && !rows.length" class="content-hint">Chưa có thông báo nào.</p>
    <ul v-if="rows" class="content-list">
      <li v-for="row in rows" :key="row.id" class="content-row" :data-announcement="row.id">
        <div class="content-row-main">
          <strong>{{ row.message }}</strong>
          <span class="content-row-meta"
            >Ưu tiên {{ row.priority ?? 0 }} · Hết hạn {{ moment(row.ends_at) }}{{ row.link ? ` · ${row.link}` : '' }}</span
          >
        </div>
        <div class="content-row-actions">
          <StatusBadge :status="scheduleState(row).tone === 'success' ? 'ACTIVE' : 'HIDDEN'" :label="scheduleState(row).label" />
          <button type="button" class="btn btn-sm btn-outline-primary" @click="open(row)">Sửa</button>
          <ConfirmDelete :disabled="busy" subject="thông báo này" @confirm="remove(row)" />
        </div>
      </li>
    </ul>
  </div>
</template>
