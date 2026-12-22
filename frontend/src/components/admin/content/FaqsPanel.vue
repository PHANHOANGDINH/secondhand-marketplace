<!-- Quản lý nội dung: câu hỏi thường gặp (nhóm, câu hỏi, trả lời, thứ tự), hiện ở trang Trợ giúp. -->
<script setup>
import '../../../styles/content-admin.css'
import { computed } from 'vue'
import { useContentSection } from '../../../composables/useContentSection'
import ConfirmDelete from '../../ui/ConfirmDelete.vue'
import DomainFeedback from '../../DomainFeedback.vue'
import StatusBadge from '../../ui/StatusBadge.vue'
import FormErrors from './FormErrors.vue'
const { rows, editing, form, busy, error, errors, success, open, close, save, remove } = useContentSection('faqs', {
  blank: () => ({ group_name: '', question: '', answer: '', sort_order: 100, is_active: true }),
  toData: (form) => ({ group_name: form.group_name.trim(), question: form.question.trim(), answer: form.answer.trim(), sort_order: Number(form.sort_order), is_active: form.is_active }),
})
const groups = computed(() => [...new Set((rows.value || []).map((row) => row.group_name))])
</script>
<template>
  <div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <p class="content-hint">Hiện ở trang Trợ giúp, theo nhóm. Câu trả lời là chữ thuần.</p>
      <button type="button" class="btn btn-primary" data-new-faq @click="open()">Thêm câu hỏi</button>
    </div>
    <DomainFeedback :busy="busy && !rows" :error="editing ? '' : error" :success="success" />
    <form v-if="editing" class="content-form" data-faq-form @submit.prevent="save">
      <strong>{{ editing.row ? 'Sửa câu hỏi' : 'Câu hỏi mới' }}</strong>
      <div class="content-form-grid">
        <div>
          <label class="form-label" for="faq-group">Nhóm</label>
          <input id="faq-group" v-model="form.group_name" class="form-control" maxlength="80" list="faq-groups" required />
          <datalist id="faq-groups"><option v-for="group in groups" :key="group" :value="group" /></datalist>
        </div>
        <div>
          <label class="form-label" for="faq-order">Thứ tự</label>
          <input id="faq-order" v-model.number="form.sort_order" type="number" min="0" class="form-control" required />
        </div>
      </div>
      <div>
        <label class="form-label" for="faq-question">Câu hỏi</label>
        <input id="faq-question" v-model="form.question" class="form-control" maxlength="300" required />
      </div>
      <div>
        <label class="form-label" for="faq-answer">Trả lời</label>
        <textarea id="faq-answer" v-model="form.answer" class="form-control" rows="4" maxlength="5000" required></textarea>
      </div>
      <div class="form-check">
        <input id="faq-active" v-model="form.is_active" class="form-check-input" type="checkbox" />
        <label class="form-check-label" for="faq-active">Đang hiển thị</label>
      </div>
      <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
      <FormErrors :errors="errors" />
      <div class="content-form-actions">
        <button class="btn btn-primary" :disabled="busy">Lưu câu hỏi</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Hủy</button>
      </div>
    </form>
    <ul v-if="rows" class="content-list">
      <li v-for="row in rows" :key="row.id" class="content-row" :data-faq="row.id">
        <div class="content-row-main">
          <span class="content-row-meta">{{ row.group_name }}</span>
          <strong>{{ row.question }}</strong>
          <span>{{ row.answer }}</span>
        </div>
        <div class="content-row-actions">
          <StatusBadge :status="row.is_active ? 'ACTIVE' : 'HIDDEN'" :label="row.is_active ? 'Đang hiển thị' : 'Đang ẩn'" />
          <button type="button" class="btn btn-sm btn-outline-primary" @click="open(row)">Sửa</button>
          <ConfirmDelete :disabled="busy" subject="câu hỏi này" @confirm="remove(row)" />
        </div>
      </li>
    </ul>
  </div>
</template>
