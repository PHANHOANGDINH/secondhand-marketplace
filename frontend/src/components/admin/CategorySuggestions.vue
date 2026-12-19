<!-- Danh mục người bán đề xuất: các món đăng trong "Khác" gom theo tên danh mục người bán ghi.
     Quản trị viên tạo danh mục mới từ tên đó (hoặc chọn danh mục có sẵn) và chuyển cả nhóm sang; người bán được báo. -->
<script setup>
import { onMounted, reactive, ref } from 'vue'
import * as categoriesApi from '../../api/category.api'
import { categoryOptions } from '../../api/catalogOptions'
import { useFeedback } from '../../composables/useFeedback'
import DomainFeedback from '../DomainFeedback.vue'
import CategoryPicker from '../seller/CategoryPicker.vue'

const emit = defineEmits(['changed'])
const data = ref(null)
const categories = ref([])
const open = ref(null)
const form = reactive({ mode: 'new', name: '', parent_id: '', category_id: '', reason: '' })
const { busy, error, success, errors, run } = useFeedback()

const load = () =>
  run(async () => {
    ;[data.value, categories.value] = await Promise.all([
      categoriesApi.listCategorySuggestions(),
      categoryOptions(),
    ])
  })
onMounted(load)

function start(group) {
  open.value = group.key
  Object.assign(form, {
    mode: 'new',
    name: group.suggestion,
    parent_id: '',
    category_id: '',
    reason: `Người bán đề xuất "${group.suggestion}" (${group.count} sản phẩm).`,
  })
}
const place = (group) =>
  run(async () => {
    const payload =
      form.mode === 'new'
        ? {
            key: group.key,
            name: form.name.trim(),
            parent_id: form.parent_id || null,
            reason: form.reason,
          }
        : { key: group.key, category_id: form.category_id, reason: form.reason }
    const result = await categoriesApi.placeCategorySuggestion(payload)
    open.value = null
    data.value = await categoriesApi.listCategorySuggestions()
    categories.value = await categoryOptions()
    emit('changed')
    return result
  }, 'Đã chuyển sản phẩm sang danh mục và báo cho người bán.')
// Only real categories are targets: not "Khác" itself.
const targets = () => categories.value.filter((row) => !row.other)
</script>

<template>
  <section class="workspace-panel mb-4" data-category-suggestions>
    <h2 class="h5">Danh mục người bán đề xuất</h2>
    <p class="text-secondary small">
      Món không thuộc danh mục nào được đăng trong “{{ data?.other_category?.name || 'Khác' }}” kèm
      tên danh mục người bán muốn. Tạo danh mục từ tên đó hoặc chọn danh mục có sẵn để chuyển cả
      nhóm sang.
    </p>
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <p v-if="data && !data.groups.length" class="mb-0" data-no-suggestions>
      Chưa có đề xuất nào.<template v-if="data.unnamed">
        {{ data.unnamed }} sản phẩm trong “Khác” chưa ghi tên danh mục.</template
      >
    </p>
    <ul v-else-if="data" class="list-unstyled mb-0 suggestion-list">
      <li v-for="group in data.groups" :key="group.key" :data-suggestion="group.key">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <strong>{{ group.suggestion }}</strong>
          <span class="badge text-bg-secondary">{{ group.count }} sản phẩm</span>
          <span class="small text-secondary">
            {{ group.products.map((product) => product.name).join(', ')
            }}{{ group.count > group.products.length ? '…' : '' }}
          </span>
          <button
            v-if="open !== group.key"
            type="button"
            class="btn btn-sm btn-outline-primary ms-auto"
            :disabled="busy"
            data-suggestion-open
            @click="start(group)"
          >
            Xếp vào danh mục
          </button>
        </div>
        <form
          v-if="open === group.key"
          class="suggestion-form mt-2"
          data-suggestion-form
          @submit.prevent="place(group)"
        >
          <fieldset class="mb-2">
            <legend class="visually-hidden">Cách xếp</legend>
            <div class="form-check form-check-inline">
              <input
                :id="`mode-new-${group.key}`"
                v-model="form.mode"
                class="form-check-input"
                type="radio"
                value="new"
              />
              <label class="form-check-label" :for="`mode-new-${group.key}`"
                >Tạo danh mục mới</label
              >
            </div>
            <div class="form-check form-check-inline">
              <input
                :id="`mode-existing-${group.key}`"
                v-model="form.mode"
                class="form-check-input"
                type="radio"
                value="existing"
                data-suggestion-existing
              />
              <label class="form-check-label" :for="`mode-existing-${group.key}`"
                >Chuyển vào danh mục có sẵn</label
              >
            </div>
          </fieldset>
          <template v-if="form.mode === 'new'">
            <label class="form-label" :for="`suggestion-name-${group.key}`">Tên danh mục mới</label>
            <input
              :id="`suggestion-name-${group.key}`"
              v-model="form.name"
              class="form-control mb-2"
              required
              minlength="2"
              maxlength="100"
              data-suggestion-name
            />
            <label class="form-label" :for="`suggestion-parent-${group.key}`">Nằm trong</label>
            <select
              :id="`suggestion-parent-${group.key}`"
              v-model="form.parent_id"
              class="form-select mb-2"
              data-suggestion-parent
            >
              <option value="">Danh mục gốc</option>
              <option v-for="row in targets()" :key="row.value" :value="row.value">
                {{ row.label }}
              </option>
            </select>
          </template>
          <CategoryPicker
            v-else
            v-model="form.category_id"
            :id-prefix="`suggestion-${group.key}-`"
            required
            :options="targets()"
            :errors="errors.category_id"
          />
          <label class="form-label" :for="`suggestion-reason-${group.key}`">Lý do</label>
          <input
            :id="`suggestion-reason-${group.key}`"
            v-model="form.reason"
            class="form-control mb-2"
            required
            maxlength="1000"
          />
          <div class="d-flex gap-2">
            <button
              type="submit"
              class="btn btn-primary btn-sm"
              :disabled="busy || (form.mode === 'existing' && !form.category_id)"
              data-suggestion-submit
            >
              Chuyển {{ group.count }} sản phẩm
            </button>
            <button
              type="button"
              class="btn btn-outline-secondary btn-sm"
              :disabled="busy"
              @click="open = null"
            >
              Hủy
            </button>
          </div>
        </form>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.suggestion-list > li {
  padding: var(--space-2, 0.5rem) 0;
  border-bottom: 1px solid var(--border, #dee2e6);
}
.suggestion-list > li:last-child {
  border-bottom: 0;
}
.suggestion-form {
  max-width: 36rem;
}
</style>
