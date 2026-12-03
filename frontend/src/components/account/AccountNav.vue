<!-- Menu trang tài khoản. -->
<template>
  <nav class="account-nav" aria-label="Điều hướng tài khoản">
    <RouterLink to="/account" exact-active-class="active">Tài khoản</RouterLink
    ><RouterLink to="/account/profile" exact-active-class="active">Hồ sơ cá nhân</RouterLink
    ><RouterLink to="/account/addresses" exact-active-class="active">Địa chỉ</RouterLink
    ><RouterLink to="/account/password" exact-active-class="active">Đổi mật khẩu</RouterLink
    ><RouterLink to="/seller/shop">Gian hàng của tôi ↗</RouterLink>
  </nav>
</template>
