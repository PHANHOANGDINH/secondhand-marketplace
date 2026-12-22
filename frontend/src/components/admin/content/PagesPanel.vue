<!-- Quản lý nội dung: sáu trang thông tin, có lịch sử phiên bản để xem và khôi phục. -->
<script setup>
import '../../../styles/content-admin.css'
import { ref } from 'vue'
import { listRevisions, restoreRevision } from '../../../api/content.api'
import { useContentSection } from '../../../composables/useContentSection'
import { moment } from '../../../composables/servicePresentation'
import DomainFeedback from '../../DomainFeedback.vue'
import StatusBadge from '../../ui/StatusBadge.vue'
import FormErrors from './FormErrors.vue'
import RichTextEditor from './RichTextEditor.vue'
const section = useContentSection('pages', {
  toData: (form) => ({ title: form.title.trim(), body: form.body, is_published: form.is_published }),
})
const { rows, editing, form, busy, error, errors, success, open, close, save, run, load } = section
const revisions = ref(null),
  preview = ref(null)
async function edit(row) {
  open(row)
  revisions.value = null
  preview.value = null
  revisions.value = await listRevisions(row).catch(() => [])
}
async function restore(revision) {
  const page = editing.value.row
  const done = await run(async () => {
    const saved = await restoreRevision(page, revision)
    await load()
    await edit(saved)
  }, `Đã khôi phục phiên bản lúc ${moment(revision.created_at)}.`)
  if (done) preview.value = null
}
</script>
<template>
  <div>
    <DomainFeedback :busy="busy && !rows" :error="editing ? '' : error" :success="success" />
    <form v-if="editing" class="content-form" data-page-form @submit.prevent="save">
      <strong>Sửa trang “{{ editing.row.title }}” (/{{ editing.row.slug }})</strong>
      <div>
        <label class="form-label" for="page-title">Tiêu đề</label>
        <input id="page-title" v-model="form.title" class="form-control" maxlength="160" required />
      </div>
      <div>
        <span class="form-label d-block">Nội dung</span>
        <RichTextEditor id="page-body" v-model="form.body" label="Nội dung trang" />
        <p class="content-hint mt-1">Mã HTML lạ (script, ảnh, khung nhúng, sự kiện) được máy chủ bỏ đi khi lưu.</p>
      </div>
      <div class="form-check">
        <input id="page-published" v-model="form.is_published" class="form-check-input" type="checkbox" />
        <label class="form-check-label" for="page-published">Đang hiển thị</label>
      </div>
      <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
      <FormErrors :errors="errors" />
      <div class="content-form-actions">
        <button class="btn btn-primary" :disabled="busy">Lưu trang</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Đóng</button>
      </div>
      <section aria-labelledby="revisions-title" data-revisions>
        <h3 id="revisions-title" class="h6 mt-2">Các phiên bản đã lưu</h3>
        <p v-if="!revisions" class="content-hint">Đang tải…</p>
        <ul v-else class="content-list">
          <li v-for="(revision, index) in revisions" :key="revision.id" class="content-row" :data-revision="revision.id">
            <div class="content-row-main">
              <strong>{{ revision.title }}</strong>
              <span class="content-row-meta"
                >{{ moment(revision.created_at) }} · {{ revision.edited_by || 'Nội dung ban đầu' }}{{ index === 0 ? ' · đang dùng' : '' }}</span
              >
            </div>
            <div class="content-row-actions">
              <button type="button" class="btn btn-sm btn-outline-secondary" @click="preview = preview?.id === revision.id ? null : revision">
                {{ preview?.id === revision.id ? 'Ẩn' : 'Xem' }}
              </button>
              <button v-if="index > 0" type="button" class="btn btn-sm btn-outline-primary" :disabled="busy" data-restore @click="restore(revision)">
                Khôi phục
              </button>
            </div>
          </li>
        </ul>
        <!-- The revision was cleaned by the server when it was saved. -->
        <!-- eslint-disable-next-line vue/no-v-html -->
        <div v-if="preview" class="content-preview static-html" data-revision-preview v-html="preview.body"></div>
      </section>
    </form>
    <ul v-if="rows" class="content-list">
      <li v-for="row in rows" :key="row.id" class="content-row" :data-page="row.slug">
        <div class="content-row-main">
          <strong>{{ row.title }}</strong>
          <span class="content-row-meta">/{{ row.slug }} · sửa lần cuối {{ moment(row.updated_at) }}{{ row.updated_by ? ` bởi ${row.updated_by}` : '' }}</span>
        </div>
        <div class="content-row-actions">
          <StatusBadge :status="row.is_published ? 'PUBLISHED' : 'HIDDEN'" :label="row.is_published ? 'Đang hiển thị' : 'Đang ẩn'" />
          <RouterLink :to="`/${row.slug}`" class="btn btn-sm btn-outline-secondary" target="_blank">Xem trang</RouterLink>
          <button type="button" class="btn btn-sm btn-outline-primary" @click="edit(row)">Sửa</button>
        </div>
      </li>
    </ul>
  </div>
</template>
<style scoped>
.content-preview {
  max-height: 24rem;
  overflow-y: auto;
  padding: var(--space-3) var(--space-4);
  border: 1px dashed var(--border);
  border-radius: var(--radius-md);
}
</style>
