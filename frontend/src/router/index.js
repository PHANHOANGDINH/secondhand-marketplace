// Khai báo đường dẫn và màn hình tương ứng.
import { pageNames, pageTitle } from '../config/brand'
import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { createAuthGuard } from './authGuard'
import { installViewTransitions } from './viewTransition'
const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  // Sang trang khác thì lên đầu trang; Quay lại thì về đúng chỗ cũ; chỉ đổi bộ lọc (query) thì giữ nguyên.
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) return savedPosition
    if (to.path !== from.path && !to.hash) return { left: 0, top: 0 }
    return false
  },
  routes: [
    {
      path: '/help',
      name: 'static-help',
      component: () => import('../views/StaticPageView.vue'),
      props: { page: 'help' },
    },
    {
      path: '/safety',
      name: 'static-safety',
      component: () => import('../views/StaticPageView.vue'),
      props: { page: 'safety' },
    },
    {
      path: '/contact',
      name: 'static-contact',
      component: () => import('../views/StaticPageView.vue'),
      props: { page: 'contact' },
    },
    {
      path: '/about',
      name: 'static-about',
      component: () => import('../views/StaticPageView.vue'),
      props: { page: 'about' },
    },
    {
      path: '/terms',
      name: 'static-terms',
      component: () => import('../views/StaticPageView.vue'),
      props: { page: 'terms' },
    },
    {
      path: '/privacy',
      name: 'static-privacy',
      component: () => import('../views/StaticPageView.vue'),
      props: { page: 'privacy' },
    },
    {
      path: '/my-ads',
      name: 'my-ads',
      component: () => import('../views/MyAdsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/vouchers',
      name: 'seller-vouchers',
      component: () => import('../views/VouchersView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/admin/vouchers',
      name: 'admin-vouchers',
      component: () => import('../views/VouchersView.vue'),
      props: { admin: true },
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/seller/inventory',
      name: 'seller-inventory',
      component: () => import('../views/SellerInventoryView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/reports',
      name: 'reports',
      component: () => import('../views/ReportsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/admin/reports',
      name: 'admin-reports',
      component: () => import('../views/ReportsView.vue'),
      props: { admin: true },
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/my-offers',
      name: 'my-offers',
      component: () => import('../views/OffersView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/my-vouchers',
      name: 'my-vouchers',
      component: () => import('../views/MyVouchersView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/wishlist',
      name: 'wishlist',
      component: () => import('../views/WishlistView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/notifications',
      name: 'notifications',
      component: () => import('../views/NotificationsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/auctions/:id/checkout',
      name: 'auction-checkout',
      component: () => import('../views/AuctionCheckoutView.vue'),
      meta: { requiresAuth: true },
    },
    { path: '/auctions', name: 'auctions', component: () => import('../views/AuctionsView.vue') },
    // Passi, the price advisor, on a page of its own (the floating robot opens the same conversation).
    {
      path: '/passi',
      name: 'passi',
      component: () => import('../views/PassiView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/auctions/:id',
      name: 'auction',
      component: () => import('../views/AuctionArenaView.vue'),
    },
    {
      path: '/seller/auctions',
      name: 'seller-auctions',
      component: () => import('../views/SellerAuctionsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/auctions/:id',
      name: 'seller-auction',
      component: () => import('../views/AuctionArenaView.vue'),
      props: { seller: true },
      meta: { requiresAuth: true },
    },
    {
      path: '/403',
      name: 'forbidden',
      component: () => import('../views/ForbiddenView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/payment/result',
      name: 'payment-result',
      component: () => import('../views/PaymentResultView.vue'),
      meta: { requiresAuth: true },
    },
    // New admin work arrives as notifications; the admin area opens on the overview.
    { path: '/admin', redirect: '/admin/dashboard' },
    // Đối soát thanh toán nằm trong Đơn hàng; link và thông báo cũ chuyển sang đó.
    {
      path: '/admin/payments',
      name: 'admin-payments',
      redirect: () => ({ path: '/admin/orders', query: { reconciliation: 'open' } }),
    },
    {
      path: '/admin/auctions',
      name: 'admin-auctions',
      component: () => import('../views/AdminAuctionsView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/dashboard',
      name: 'admin-dashboard',
      component: () => import('../views/AdminDashboardView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/users',
      name: 'admin-users',
      component: () => import('../views/AdminUsersView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/reviews',
      name: 'admin-reviews',
      component: () => import('../views/AdminReviewsView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/orders',
      name: 'admin-orders',
      component: () => import('../views/AdminOrdersView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/seller/dashboard',
      name: 'seller-dashboard',
      component: () => import('../views/SellerDashboardView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/checkout',
      name: 'checkout',
      component: () => import('../views/CheckoutView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/orders',
      name: 'orders',
      component: () => import('../views/OrdersView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/orders/:id',
      name: 'order',
      component: () => import('../views/OrderView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/orders',
      name: 'seller-orders',
      component: () => import('../views/OrdersView.vue'),
      props: { seller: true },
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/services',
      name: 'seller-services',
      component: () => import('../views/SellerServicesView.vue'),
      meta: { requiresAuth: true },
    },
    // The tabs of "Dịch vụ của tôi": the same page, which shows the part named by the address.
    {
      path: '/seller/services/pro',
      name: 'seller-services-pro',
      component: () => import('../views/SellerServicesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/services/report',
      name: 'seller-services-report',
      component: () => import('../views/SellerServicesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/services/history',
      name: 'seller-services-history',
      component: () => import('../views/SellerServicesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/finance',
      name: 'seller-finance',
      component: () => import('../views/SellerFinanceView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/admin/finance',
      name: 'admin-finance',
      component: () => import('../views/AdminFinanceView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/content',
      name: 'admin-content',
      component: () => import('../views/AdminContentView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/assistant',
      name: 'admin-assistant',
      component: () => import('../views/AdminAssistantView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/seller/offers',
      name: 'seller-offers',
      component: () => import('../views/OffersView.vue'),
      props: { seller: true },
      meta: { requiresAuth: true },
    },
    {
      path: '/seller/returns',
      name: 'seller-returns',
      component: () => import('../views/ReturnsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/admin/shop-appeals',
      name: 'admin-shop-appeals',
      component: () => import('../views/AdminShopAppealsView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/returns',
      name: 'admin-returns',
      component: () => import('../views/ReturnsView.vue'),
      props: { admin: true },
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/seller/orders/:id',
      name: 'seller-order',
      component: () => import('../views/OrderView.vue'),
      props: { seller: true },
      meta: { requiresAuth: true },
    },
    {
      path: '/cart',
      name: 'cart',
      component: () => import('../views/CartView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: () => import('../views/ForgotPasswordView.vue'),
    },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('../views/ResetPasswordView.vue'),
    },
    { path: '/', name: 'home', component: () => import('../views/HomeView.vue') },
    {
      path: '/login',
      name: 'login',
      component: () => import('../views/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/verify-email',
      name: 'verify-email',
      component: () => import('../views/VerifyEmailView.vue'),
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('../views/RegisterView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/account',
      name: 'account',
      component: () => import('../views/AccountView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/account/profile',
      name: 'profile',
      component: () => import('../views/ProfileView.vue'),
      meta: { requiresAuth: true, requiresAdmin: false },
    },
    {
      path: '/account/password',
      name: 'account-password',
      component: () => import('../views/ChangePasswordView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/account/addresses',
      name: 'addresses',
      component: () => import('../views/AddressesView.vue'),
      meta: { requiresAuth: true, requiresAdmin: false },
    },
    {
      path: '/seller/shop',
      name: 'seller-shop',
      component: () => import('../views/SellerShopView.vue'),
      meta: { requiresAuth: true, requiresAdmin: false },
    },
    {
      path: '/shops',
      name: 'shops',
      component: () => import('../views/ShopsView.vue'),
      meta: { requiresAuth: false, requiresAdmin: false },
    },
    {
      path: '/shops/:slug',
      name: 'shop',
      component: () => import('../views/ShopView.vue'),
      meta: { requiresAuth: false, requiresAdmin: false },
    },
    {
      path: '/admin/categories',
      name: 'admin-categories',
      component: () => import('../views/AdminCategoriesView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/admin/shops',
      name: 'admin-shops',
      component: () => import('../views/AdminShopsView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/products',
      name: 'products',
      component: () => import('../views/ProductsView.vue'),
      meta: { requiresAuth: false, requiresAdmin: false },
    },
    {
      path: '/products/:slug',
      name: 'product',
      component: () => import('../views/ProductView.vue'),
      meta: { requiresAuth: false, requiresAdmin: false },
    },
    {
      path: '/seller/products',
      name: 'seller-products',
      redirect: (to) => ({ path: '/my-ads', query: to.query }),
      meta: { requiresAuth: true, requiresAdmin: false },
    },
    {
      path: '/seller/products/create',
      name: 'seller-product-create',
      component: () => import('../views/SellerProductEditView.vue'),
      meta: { requiresAuth: true, requiresAdmin: false },
    },
    {
      path: '/seller/products/:id/edit',
      name: 'seller-product-edit',
      component: () => import('../views/SellerProductEditView.vue'),
      meta: { requiresAuth: true, requiresAdmin: false },
    },
    {
      path: '/admin/products',
      name: 'admin-products',
      component: () => import('../views/AdminProductsView.vue'),
      meta: { requiresAuth: true, requiresAdmin: true },
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: () => import('../views/NotFoundView.vue'),
    },
  ],
})
router.beforeEach((to) => createAuthGuard(useAuthStore())(to))
router.afterEach((to) => {
  document.title = pageTitle(pageNames[to.name])
})
installViewTransitions(router)
export default router
