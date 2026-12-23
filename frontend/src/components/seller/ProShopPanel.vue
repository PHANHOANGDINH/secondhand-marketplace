<!-- Người bán: gói Cửa hàng Pro (mua, ảnh bìa, giới thiệu, báo cáo theo tin, lượt đẩy tin miễn phí mỗi tháng). -->
<script setup>
import { computed, ref, watch } from 'vue'
import { freeBump, getListingReport, removeCover, saveIntroduction, uploadCover } from '../../api/service.api'
import { shrinkPicture } from '../../api/profile.api'
import { useFeedback } from '../../composables/useFeedback'
import { benefitLines, packageLength, payLabel } from '../../composables/servicePresentation'
import AppIcon from '../ui/AppIcon.vue'
import DomainFeedback from '../DomainFeedback.vue'
import ProShopBadge from '../ui/ProShopBadge.vue'

const props = defineProps({
  shop: { type: Object, required: true },
  packages: { type: Array, required: true },
  busy: Boolean,
  disabled: Boolean,
})
const emit = defineEmits(['buy', 'changed'])
const cover = ref(props.shop.cover_url),
  introduction = ref(props.shop.introduction || ''),
  days = ref(30),
  report = ref(null),
  input = ref(null)
const { busy: saving, error, errors, success, run } = useFeedback()
const rows = computed(() => report.value?.listings || [])
// Free bumps of this Vietnam month (null when the Pro shop is not running); unused ones do not carry over.
const free = ref(props.shop.free_bumps || null)
const bumping = ref('')
watch(
  () => props.shop.free_bumps,
  (value) => {
    free.value = value || null
  },
)
const bump = (row) =>
  run(async () => {
    bumping.value = row.id
    try {
      free.value = await freeBump(row.id)
      emit('changed')
    } finally {
      bumping.value = ''
    }
  }, `Đã đẩy tin “${row.name}” lên đầu.`)
watch(
  () => props.shop,
  (shop) => {
    cover.value = shop.cover_url
    introduction.value = shop.introduction || ''
  },
)
const loadReport = async () => {
  if (props.shop.is_pro) report.value = await getListingReport(days.value).catch(() => null)
}
watch([() => props.shop.is_pro, days], loadReport, { immediate: true })
const save = () =>
  run(async () => {
    introduction.value = (await saveIntroduction(introduction.value.trim() || null)).introduction || ''
  }, 'Đã lưu phần giới thiệu.')
async function picked(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  if (!file) return
  await run(async () => {
    cover.value = (await uploadCover(await shrinkPicture(file, 1500, 500))).cover_url
  }, 'Đã đổi ảnh bìa.')
}
const clearCover = () =>
  run(async () => {
    cover.value = (await removeCover()).cover_url
  }, 'Đã xóa ảnh bìa.')
</script>
<template>
  <section class="workspace-panel" aria-labelledby="pro-title" data-pro-panel>
    <div class="workspace-panel-heading">
      <h2 id="pro-title">Cửa hàng Pro</h2>
      <ProShopBadge v-if="shop.is_pro" />
    </div>
    <div class="pro-packages">
      <article v-for="item in packages" :key="item.id" class="pro-package" :data-package="item.code">
        <h3>{{ item.name }}</h3>
        <ul>
          <li v-if="item.free_bumps_per_month" data-package-free-bumps>
            <AppIcon name="check" :size="16" />Kèm {{ item.free_bumps_per_month }} lượt đẩy tin miễn phí mỗi tháng
          </li>
          <li v-for="line in benefitLines(item.benefits)" :key="line">
            <AppIcon name="check" :size="16" />{{ line }}
          </li>
        </ul>
        <button
          type="button"
          class="btn btn-outline-primary"
          :disabled="disabled || busy"
          data-pay-pro
          @click="$emit('buy', { item, listing: null })"
        >
          {{ shop.is_pro ? `Gia hạn ${packageLength(item)}:` : '' }} {{ payLabel(item) }} qua ZaloPay
        </button>
      </article>
    </div>
    <p v-if="!packages.length && !shop.is_pro" class="mb-0">Hiện chưa có gói Cửa hàng Pro đang bán.</p>
    <template v-if="shop.is_pro">
      <DomainFeedback :busy="saving" :error="errors.avatar?.[0] || error" :success="success" />
      <div class="pro-page">
        <div>
          <h3>Ảnh bìa</h3>
          <img v-if="cover" :src="cover" alt="Ảnh bìa hiện tại của gian hàng" class="pro-cover" />
          <p v-else class="text-secondary">Chưa có ảnh bìa. Ảnh được cắt ngang theo tỉ lệ 3:1.</p>
          <input
            ref="input"
            class="visually-hidden"
            type="file"
            accept="image/*"
            tabindex="-1"
            aria-hidden="true"
            data-cover-input
            @change="picked"
          />
          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary" :disabled="saving" @click="input.click()">
              {{ cover ? 'Đổi ảnh bìa' : 'Chọn ảnh bìa' }}
            </button>
            <button
              v-if="cover"
              type="button"
              class="btn btn-outline-secondary"
              :disabled="saving"
              data-cover-remove
              @click="clearCover"
            >
              Xóa ảnh bìa
            </button>
          </div>
        </div>
        <form @submit.prevent="save">
          <label for="pro-introduction" class="pro-label">Giới thiệu gian hàng</label>
          <textarea
            id="pro-introduction"
            v-model="introduction"
            class="form-control"
            rows="5"
            maxlength="5000"
            placeholder="Bạn bán gì, giao hàng thế nào, vì sao nên chọn gian hàng của bạn."
          ></textarea>
          <button class="btn btn-primary mt-3" :disabled="saving" data-save-introduction>
            Lưu giới thiệu
          </button>
        </form>
      </div>
      <p v-if="free" class="pro-free" data-free-bumps>
        <AppIcon name="bolt" :size="18" />
        <span
          >Lượt đẩy tin miễn phí tháng này: còn <strong>{{ free.left }}/{{ free.allowance }}</strong>. Lượt chưa dùng không
          cộng dồn sang tháng sau.</span
        >
      </p>
      <div class="pro-report-head">
        <h3 class="m-0">Lượt xem và lượt nhấp theo tin</h3>
        <label class="visually-hidden" for="pro-days">Khoảng thời gian</label>
        <select id="pro-days" v-model.number="days" class="form-select w-auto">
          <option :value="7">7 ngày</option>
          <option :value="30">30 ngày</option>
          <option :value="90">90 ngày</option>
        </select>
      </div>
      <div v-if="rows.length" class="table-responsive">
        <table class="table align-middle" data-report>
          <thead>
            <tr>
              <th scope="col">Tin đăng</th>
              <th scope="col" class="text-end">Lượt xem</th>
              <th scope="col" class="text-end">Lượt nhấp</th>
              <th v-if="free" scope="col"><span class="visually-hidden">Đẩy tin miễn phí</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in rows" :key="row.id">
              <td>{{ row.name }}</td>
              <td class="text-end">{{ row.views.toLocaleString('vi-VN') }}</td>
              <td class="text-end">{{ row.clicks.toLocaleString('vi-VN') }}</td>
              <td v-if="free" class="text-end">
                <button
                  v-if="row.status === 'ACTIVE'"
                  type="button"
                  class="btn btn-sm btn-outline-primary text-nowrap"
                  :disabled="saving || free.left < 1"
                  :data-free-bump="row.id"
                  @click="bump(row)"
                >
                  {{ bumping === row.id ? 'Đang đẩy…' : 'Đẩy miễn phí' }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else-if="report" class="text-secondary mb-0">Gian hàng chưa có tin đăng.</p>
    </template>
  </section>
</template>
<style scoped>
.pro-free {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
  margin: var(--space-4) 0 0;
  padding: var(--space-3);
  border-radius: var(--radius-md);
  background: var(--primary-soft);
  color: var(--primary-ink);
}
.pro-packages {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 20rem), 1fr));
  gap: var(--space-3);
}
.pro-package {
  display: grid;
  /* Title and benefits at the top, the pay button at the bottom: the buttons of cards side by side line up. */
  grid-template-rows: auto 1fr auto;
  gap: var(--space-3);
  justify-items: start;
  padding: var(--space-4);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
}
h3,
.pro-label {
  margin: 0 0 var(--space-2);
  font-size: 1rem;
  font-weight: 650;
}
.pro-package h3 {
  margin: 0;
}
.pro-package ul {
  display: grid;
  align-content: start;
  gap: var(--space-1);
  margin: 0;
  padding: 0;
  list-style: none;
}
.pro-package li {
  display: flex;
  align-items: flex-start;
  gap: var(--space-2);
}
.pro-package li :deep(svg) {
  flex: none;
  margin-top: 0.2rem;
}
.pro-page {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr));
  gap: var(--space-6);
  margin: var(--space-6) 0;
}
.pro-cover {
  display: block;
  width: 100%;
  aspect-ratio: 3 / 1;
  margin-bottom: var(--space-3);
  border-radius: var(--radius-md);
  object-fit: cover;
}
.pro-report-head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-3);
  margin-bottom: var(--space-3);
}
</style>
