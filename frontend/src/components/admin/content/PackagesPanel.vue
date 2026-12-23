<!-- Quản lý nội dung: gói dịch vụ (giá, số ngày, số lần đẩy, hạng và lượt đẩy miễn phí của gói Mall, lượt mở phiên đấu giá, quyền lợi, thứ tự, ẩn hiện). -->
<script setup>
import '../../../styles/content-admin.css'
import { useContentSection } from '../../../composables/useContentSection'
import { formatPrice } from '../../../composables/productPresentation'
import { benefitLines, mallTierLabels, packageLength, serviceLabel, serviceTypeLabels } from '../../../composables/servicePresentation'
import DomainFeedback from '../../DomainFeedback.vue'
import MoneyInput from '../../ui/MoneyInput.vue'
import StatusBadge from '../../ui/StatusBadge.vue'
import FormErrors from './FormErrors.vue'
// A price or benefit changed here applies to the next purchases: what was bought keeps the package as it was sold.
const section = useContentSection('packages', {
  blank: () => ({ name: '', type: 'BUMP', price: '', duration_days: '', bump_count: 1, free_bumps_per_month: 5, mall_tier: 'BRONZE', benefits: '', is_active: true, sort_order: 100 }),
  toForm: (row) => ({
    ...row,
    price: String(Math.round(Number(row.price))),
    duration_days: row.duration_days ?? '',
    free_bumps_per_month: row.free_bumps_per_month ?? 5,
    mall_tier: row.mall_tier || 'BRONZE',
    benefits: row.benefits || '',
  }),
  toData: (form) => ({
    name: form.name.trim(),
    ...(section.editing.value.row ? {} : { type: form.type }),
    price: String(form.price),
    duration_days: form.duration_days === '' ? null : Number(form.duration_days),
    ...(form.type === 'BUMP' ? { bump_count: Number(form.bump_count) } : {}),
    ...(form.type === 'PRO_SHOP' ? { free_bumps_per_month: Number(form.free_bumps_per_month), mall_tier: form.mall_tier } : {}),
    benefits: form.benefits.trim() || null,
    is_active: form.is_active,
    sort_order: Number(form.sort_order),
  }),
})
const { rows, editing, form, busy, error, errors, success, open, close, save } = section
</script>
<template>
  <div>
    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
      <button type="button" class="btn btn-primary" data-new-package @click="open()">Thêm gói</button>
    </div>
    <DomainFeedback :busy="busy && !rows" :error="editing ? '' : error" :success="success" />
    <form v-if="editing" class="content-form" data-package-form @submit.prevent="save">
      <strong>{{ editing.row ? `Sửa gói “${editing.row.name}”` : 'Gói mới' }}</strong>
      <div class="content-form-grid">
        <div>
          <label class="form-label" for="package-name">Tên gói</label>
          <input id="package-name" v-model="form.name" class="form-control" maxlength="120" required />
        </div>
        <div>
          <label class="form-label" for="package-type">Loại</label>
          <select id="package-type" v-model="form.type" class="form-select" :disabled="Boolean(editing.row)">
            <option v-for="(label, type) in serviceTypeLabels" :key="type" :value="type">{{ label }}</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="package-price">Giá (₫)</label>
          <MoneyInput id="package-price" v-model="form.price" class="form-control" required />
        </div>
        <div v-if="form.type === 'BUMP'">
          <label class="form-label" for="package-bumps">Số lần đẩy</label>
          <input id="package-bumps" v-model.number="form.bump_count" type="number" min="1" max="100" class="form-control" required />
        </div>
        <div v-if="form.type !== 'BUMP' || Number(form.bump_count) > 1">
          <label class="form-label" for="package-days">{{
            form.type === 'AUCTION' ? 'Lượt dùng trong (ngày)' : 'Số ngày'
          }}</label>
          <input id="package-days" v-model.number="form.duration_days" type="number" min="1" max="365" class="form-control" required />
        </div>
        <div v-if="form.type === 'PRO_SHOP'">
          <label class="form-label" for="package-tier">Hạng Mall</label>
          <select id="package-tier" v-model="form.mall_tier" class="form-select" required data-package-tier>
            <option v-for="(label, tier) in mallTierLabels" :key="tier" :value="tier">{{ label }}</option>
          </select>
        </div>
        <div v-if="form.type === 'PRO_SHOP'">
          <label class="form-label" for="package-free-bumps">Lượt đẩy tin miễn phí mỗi tháng</label>
          <input
            id="package-free-bumps"
            v-model.number="form.free_bumps_per_month"
            type="number"
            min="0"
            max="100"
            class="form-control"
            required
          />
        </div>
        <div>
          <label class="form-label" for="package-order">Thứ tự hiển thị</label>
          <input id="package-order" v-model.number="form.sort_order" type="number" min="0" class="form-control" required />
        </div>
      </div>
      <div>
        <label class="form-label" for="package-benefits">Quyền lợi (mỗi dòng một ý)</label>
        <textarea id="package-benefits" v-model="form.benefits" class="form-control" rows="3" maxlength="2000"></textarea>
      </div>
      <div class="form-check">
        <input id="package-active" v-model="form.is_active" class="form-check-input" type="checkbox" />
        <label class="form-check-label" for="package-active">Đang bán</label>
      </div>
      <p v-if="error" class="content-errors" role="alert">{{ error }}</p>
      <FormErrors :errors="errors" />
      <div class="content-form-actions">
        <button class="btn btn-primary" :disabled="busy">Lưu gói</button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="close">Hủy</button>
      </div>
    </form>
    <ul v-if="rows" class="content-list">
      <li v-for="row in rows" :key="row.id" class="content-row" :data-package="row.code">
        <div class="content-row-main">
          <strong>{{ row.name }}</strong>
          <span
            >{{ serviceLabel(row) }} · {{ formatPrice(row.price) }} · {{ packageLength(row)
            }}{{ row.type === 'PRO_SHOP' ? ` · ${row.free_bumps_per_month ?? 0} lượt đẩy miễn phí/tháng` : '' }}</span
          >
          <span class="content-row-meta">{{ benefitLines(row.benefits).join(' · ') || 'Chưa ghi quyền lợi' }}</span>
        </div>
        <div class="content-row-actions">
          <StatusBadge :status="row.is_active ? 'ACTIVE' : 'HIDDEN'" :label="row.is_active ? 'Đang bán' : 'Đã ẩn'" />
          <button type="button" class="btn btn-sm btn-outline-primary" @click="open(row)">Sửa</button>
        </div>
      </li>
    </ul>
  </div>
</template>
