<!-- Banner trang chủ do quản trị viên đặt trong trang Quản lý nội dung; không có banner thì không chiếm chỗ. -->
<script setup>
import { linkProps, useSiteContent } from '../../composables/useSiteContent'
const site = useSiteContent()
const tag = (link) => (!link ? 'span' : linkProps(link).to ? 'RouterLink' : 'a')
</script>
<template>
  <section v-if="site.banners.length" class="admin-banners" aria-label="Chương trình của sàn" data-admin-banners>
    <component
      :is="tag(banner.link)"
      v-for="(banner, index) in site.banners"
      :key="banner.id"
      v-bind="banner.link ? linkProps(banner.link) : {}"
      class="admin-banner"
      ><img :src="banner.image_url" :alt="banner.title" width="1500" height="500" :loading="index ? 'lazy' : 'eager'"
    /></component>
  </section>
</template>
<style scoped>
.admin-banners {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr));
  gap: var(--space-3);
  margin-bottom: var(--space-6);
}
.admin-banner {
  display: block;
  overflow: hidden;
  border-radius: var(--radius-lg);
}
.admin-banner img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 3 / 1;
  object-fit: cover;
}
a.admin-banner:focus-visible {
  outline: var(--focus-ring);
  outline-offset: 3px;
}
</style>
