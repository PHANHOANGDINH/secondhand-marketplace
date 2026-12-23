<!-- Quản trị: doanh thu sàn (gói dịch vụ tin đăng) và các lượt mua gói. -->
<script setup>
import { onMounted, ref, watch } from 'vue'
import { adminFinance } from '../api/finance.api'
import { useFeedback } from '../composables/useFeedback'
import DomainFeedback from '../components/DomainFeedback.vue'
import PageHeader from '../components/ui/PageHeader.vue'
import ServiceRevenue from '../components/admin/ServiceRevenue.vue'
import ServicePurchases from '../components/admin/ServicePurchases.vue'

// Selling is free and orders are paid on delivery: the platform holds no order money, it earns only from the listing
// services sellers buy through ZaloPay.
const data = ref(null)
// This month in local time (toISOString is UTC: early on the 1st it would still give last month).
const today = new Date()
const month = ref(`${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}`)
const { busy, error, success, run } = useFeedback()
// A cleared month picker sends nothing: the server uses this month.
const query = () => (month.value ? { month: month.value } : {})
async function load() {
  await run(async () => (data.value = await adminFinance(query())))
}
watch(month, load)
onMounted(load)
</script>
<template>
  <section>
    <PageHeader
      title="Doanh thu sàn"
      eyebrow="Quản trị"
      description="Doanh thu từ gói dịch vụ tin đăng người bán mua: đẩy tin, ưu tiên, nổi bật, gian hàng Mall và lượt đấu giá."
    />
    <div class="d-flex gap-2 align-items-center mb-3">
      <label for="finance-month" class="form-label m-0">Tháng</label>
      <input id="finance-month" v-model="month" type="month" class="form-control w-auto" />
    </div>
    <DomainFeedback :busy="busy" :error="error" :success="success" />
    <template v-if="data">
      <ServiceRevenue v-if="data.services" :report="data.services" />
      <ServicePurchases :month="month" @refunded="load" />
    </template>
  </section>
</template>
