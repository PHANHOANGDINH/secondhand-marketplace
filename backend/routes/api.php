<?php

use App\Http\Controllers\Api\V1\ActivitySuggestionController;
use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\AdminActionCenterController;
use App\Http\Controllers\Api\V1\AdminAuctionController;
use App\Http\Controllers\Api\V1\AdminCategoryController;
use App\Http\Controllers\Api\V1\AdminContentController;
use App\Http\Controllers\Api\V1\AdminDashboardController;
use App\Http\Controllers\Api\V1\AdminOrderController;
use App\Http\Controllers\Api\V1\AdminPaymentController;
use App\Http\Controllers\Api\V1\AdminProductController;
use App\Http\Controllers\Api\V1\AdminReviewController;
use App\Http\Controllers\Api\V1\AdminServicePurchaseController;
use App\Http\Controllers\Api\V1\AdminShopController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AdvisorController;
use App\Http\Controllers\Api\V1\AssistantNudgeController;
use App\Http\Controllers\Api\V1\AuctionCheckoutController;
use App\Http\Controllers\Api\V1\AuctionController;
use App\Http\Controllers\Api\V1\AuctionReminderController;
use App\Http\Controllers\Api\V1\AuctionWatchController;
use App\Http\Controllers\Api\V1\Auth\AccountPasswordController;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\GoogleAuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\ContentController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PriceOfferController;
use App\Http\Controllers\Api\V1\PriceSuggestionController;
use App\Http\Controllers\Api\V1\ProductImageController;
use App\Http\Controllers\Api\V1\ProductVideoController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PublicCategoryController;
use App\Http\Controllers\Api\V1\PublicProductController;
use App\Http\Controllers\Api\V1\PublicShopController;
use App\Http\Controllers\Api\V1\RecommendationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReturnController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\SellerDashboardController;
use App\Http\Controllers\Api\V1\SellerInventoryController;
use App\Http\Controllers\Api\V1\SellerOrderController;
use App\Http\Controllers\Api\V1\SellerProductController;
use App\Http\Controllers\Api\V1\SellerServiceController;
use App\Http\Controllers\Api\V1\SellerShopController;
use App\Http\Controllers\Api\V1\ShopAppealController;
use App\Http\Controllers\Api\V1\ShopClosureController;
use App\Http\Controllers\Api\V1\ShopReviewController;
use App\Http\Controllers\Api\V1\VideoCommentController;
use App\Http\Controllers\Api\V1\VoucherController;
use App\Http\Controllers\Api\V1\VoucherMissionController;
use App\Http\Controllers\Api\V1\VoucherWalletController;
use App\Http\Controllers\Api\V1\WishlistController;
use App\Http\Controllers\Api\V1\ZaloPayController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureSpaSession;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'message' => 'Secondhand Marketplace API is running',
    ]);
});

Route::prefix('auth')->name('auth.')->group(function (): void {
    Route::middleware(EnsureSpaSession::class)->group(function (): void {
        Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:forgot-password')->name('forgot-password');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:reset-password')->name('reset-password');
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register')->name('register');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
        Route::post('/google', [GoogleAuthController::class, 'login'])->middleware('throttle:login')->name('google');
        Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->whereNumber('id')->middleware('throttle:email-verify')->name('email-verification.verify');
        Route::post('/email/verify-code', [EmailVerificationController::class, 'verifyCode'])->middleware('throttle:email-code')->name('email-verification.verify-code');
        Route::post('/email/resend', [EmailVerificationController::class, 'resend'])->middleware('throttle:email-verification')->name('email-verification.resend');
    });
    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me'])->middleware(EnsureActiveAccount::class)->name('me');
        Route::patch('/password', [AccountPasswordController::class, 'update'])->middleware([EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:login'])->name('password');
        Route::post('/logout', [AuthController::class, 'logout'])->middleware(EnsureSpaSession::class)->name('logout');
    });
});

Route::middleware('throttle:public-read')->group(function (): void {
    Route::get('/shops', [PublicShopController::class, 'index']);
    Route::get('/shops/{slug}', [PublicShopController::class, 'show']);
    Route::get('/shops/{slug}/vouchers', [VoucherWalletController::class, 'shopVouchers']);
    Route::get('/categories', [PublicCategoryController::class, 'index']);
    Route::get('/provinces', fn () => response()->json(['data' => array_map(fn (string $code, string $name): array => ['code' => $code, 'name' => $name, 'featured' => in_array($code, config('provinces.featured'), true)], array_map('strval', array_keys(config('provinces.list'))), array_values(config('provinces.list')))]));
    Route::get('/categories/{slug}', [PublicCategoryController::class, 'show']);
});
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::get('/assistant/nudges/pending', [AssistantNudgeController::class, 'pending']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar'])->middleware('throttle:upload');
    Route::delete('/profile/avatar', [ProfileController::class, 'removeAvatar'])->middleware('throttle:upload');
    Route::apiResource('/addresses', AddressController::class);
    Route::patch('/addresses/{address}/default', [AddressController::class, 'setDefault']);
    Route::post('/shops', [SellerShopController::class, 'store']);
    Route::get('/seller/shop', [SellerShopController::class, 'show']);
    Route::patch('/seller/shop', [SellerShopController::class, 'update']);
    Route::post('/seller/shop/logo', [SellerShopController::class, 'uploadLogo'])->middleware('throttle:upload');
    Route::delete('/seller/shop/logo', [SellerShopController::class, 'removeLogo'])->middleware('throttle:upload');
    Route::post('/seller/shop/submit', [SellerShopController::class, 'submit']);
    Route::prefix('admin')->middleware(EnsureAdmin::class)->group(function (): void {
        Route::get('/shops', [AdminShopController::class, 'index']);
        Route::get('/shops/{shop}', [AdminShopController::class, 'show'])->withTrashed();
        Route::patch('/shops/{shop}/status', [AdminShopController::class, 'updateStatus']);
        Route::get('/categories', [AdminCategoryController::class, 'index']);
        Route::get('/categories/suggestions', [AdminCategoryController::class, 'suggestions']);
        Route::post('/categories/suggestions/place', [AdminCategoryController::class, 'placeSuggestion']);
        Route::post('/categories', [AdminCategoryController::class, 'store']);
        Route::patch('/categories/{category}', [AdminCategoryController::class, 'update']);
        Route::delete('/categories/{category}', [AdminCategoryController::class, 'destroy']);
    });
});

Route::middleware('throttle:public-read')->group(function (): void {
    Route::get('/products', [PublicProductController::class, 'index']);
    Route::get('/products/suggestions', [PublicProductController::class, 'suggestions']);
    Route::get('/products/{slug}', [PublicProductController::class, 'show']);
    Route::get('/products/{slug}/similar', [RecommendationController::class, 'similar']);
    // A card was pressed in a list: counted for the seller's figures (ListingStats).
    Route::post('/products/{product}/click', [PublicProductController::class, 'click'])->whereNumber('product');
    Route::get('/recommendations', [RecommendationController::class, 'index']);
    Route::get('/suggestions/for-you', [ActivitySuggestionController::class, 'index']);
    // Passi greets and invites guests too (X-Guest-Key); a signed-in visitor is read from the session.
    Route::get('/assistant/greeting', [AssistantNudgeController::class, 'greeting']);
    Route::post('/assistant/nudges', [AssistantNudgeController::class, 'store']);
    Route::patch('/assistant/nudges/{nudge}', [AssistantNudgeController::class, 'mark'])->whereNumber('nudge');
});
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::prefix('seller')->group(function (): void {
        Route::get('/products/counts', [SellerProductController::class, 'counts']);
        Route::apiResource('products', SellerProductController::class);
        foreach (['submit', 'hide', 'reopen'] as $action) {
            Route::post('/products/{product}/'.$action, [SellerProductController::class, $action]);
        }
        Route::post('/products/{product}/images', [ProductImageController::class, 'store'])->middleware('throttle:upload');
        Route::patch('/products/{product}/images/reorder', [ProductImageController::class, 'reorder']);
        Route::patch('/products/{product}/images/{image}', [ProductImageController::class, 'update']);
        Route::delete('/products/{product}/images/{image}', [ProductImageController::class, 'destroy']);
    });
    Route::prefix('admin')->middleware(EnsureAdmin::class)->group(function (): void {
        Route::get('/products', [AdminProductController::class, 'index']);
        Route::get('/products/{product}', [AdminProductController::class, 'show'])->withTrashed();
        Route::patch('/products/{product}/status', [AdminProductController::class, 'updateStatus']);
    });
});

Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/cart', [CartController::class, 'show']);
    Route::post('/cart/items', [CartController::class, 'store']);
    Route::patch('/cart/items/{item}', [CartController::class, 'update']);
    Route::delete('/cart/items/{item}', [CartController::class, 'destroy']);
    Route::delete('/cart', [CartController::class, 'clear']);
});

Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::post('/orders/{order}/payments/zalopay', [ZaloPayController::class, 'retry'])->middleware('throttle:payment');
    Route::post('/orders/{order}/payments/zalopay/query', [ZaloPayController::class, 'sync'])->middleware('throttle:payment');
    Route::post('/checkout', CheckoutController::class)->middleware('throttle:payment');
    Route::post('/checkout/preview', [VoucherController::class, 'preview'])->middleware('throttle:checkout-preview');
    Route::get('/seller/vouchers', [VoucherController::class, 'sellerIndex']);
    Route::post('/seller/vouchers', [VoucherController::class, 'sellerStore']);
    Route::patch('/seller/vouchers/{voucher}', [VoucherController::class, 'sellerUpdate'])->whereNumber('voucher');
    Route::delete('/seller/vouchers/{voucher}', [VoucherController::class, 'sellerDestroy'])->whereNumber('voucher');
    Route::prefix('admin')->middleware(EnsureAdmin::class)->group(function (): void {
        Route::get('/vouchers', [VoucherController::class, 'adminIndex']);
        Route::post('/vouchers', [VoucherController::class, 'adminStore']);
        Route::patch('/vouchers/{voucher}', [VoucherController::class, 'adminUpdate'])->whereNumber('voucher');
        Route::delete('/vouchers/{voucher}', [VoucherController::class, 'adminDestroy'])->whereNumber('voucher');
    });
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::get('/orders/{order}/payments', [OrderController::class, 'payments']);
    Route::post('/orders/{order}/shop-orders/{shopOrder}/cancel', [OrderController::class, 'cancel']);
    Route::get('/seller/orders', [SellerOrderController::class, 'index']);
    Route::get('/seller/orders/{shopOrder}', [SellerOrderController::class, 'show']);
    Route::patch('/seller/orders/{shopOrder}/status', [SellerOrderController::class, 'updateStatus']);
});

// Returns after delivery (buyer asks, seller answers, administrators settle disputes and online refunds).
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::post('/order-items/{orderItem}/returns', [ReturnController::class, 'store'])->middleware('throttle:upload');
    Route::post('/returns/{returnRequest}/actions', [ReturnController::class, 'buyerAction']);
    Route::get('/returns/{returnRequest}/evidence/{index}', [ReturnController::class, 'evidence'])->whereNumber('index');
    Route::get('/seller/returns', [ReturnController::class, 'sellerIndex']);
    Route::post('/seller/returns/{returnRequest}/actions', [ReturnController::class, 'sellerAction']);
    Route::prefix('admin')->middleware(EnsureAdmin::class)->group(function (): void {
        Route::get('/returns', [ReturnController::class, 'adminIndex']);
    });
});

// Reopening a suspended shop, and price suggestions for listings.
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/seller/shop/appeal', [ShopAppealController::class, 'sellerShow']);
    Route::post('/seller/shop/appeals', [ShopAppealController::class, 'sellerStore']);
    Route::get('/seller/price-suggestion', PriceSuggestionController::class);
    // Voucher wallet, picking vouchers at checkout, and missions that reward completed orders.
    Route::get('/me/vouchers', [VoucherWalletController::class, 'index']);
    Route::post('/vouchers/{voucher}/save', [VoucherWalletController::class, 'save'])->whereNumber('voucher');
    Route::post('/checkout/vouchers', [VoucherWalletController::class, 'options'])->middleware('throttle:checkout-preview');
    Route::get('/seller/voucher-missions', [VoucherMissionController::class, 'sellerIndex']);
    Route::post('/seller/voucher-missions', [VoucherMissionController::class, 'sellerStore']);
    Route::patch('/seller/voucher-missions/{voucherMission}/status', [VoucherMissionController::class, 'sellerStatus']);
    // The money the platform holds for the shop and will transfer, and closing or reopening the shop.
    Route::get('/seller/finance', [FinanceController::class, 'seller']);
    Route::post('/seller/shop/close', [ShopClosureController::class, 'close']);
    Route::post('/seller/shop/reopen', [ShopClosureController::class, 'reopen']);
    Route::prefix('admin')->middleware(EnsureAdmin::class)->group(function (): void {
        Route::get('/shop-appeals', [ShopAppealController::class, 'adminIndex']);
        Route::post('/shop-appeals/{shopAppeal}/decide', [ShopAppealController::class, 'adminDecide']);
        Route::get('/voucher-missions', [VoucherMissionController::class, 'adminIndex']);
        Route::post('/voucher-missions', [VoucherMissionController::class, 'adminStore']);
        Route::patch('/voucher-missions/{voucherMission}/status', [VoucherMissionController::class, 'adminStatus']);
        Route::get('/finance', [FinanceController::class, 'admin']);
        Route::get('/finance/shops/{shop}', [FinanceController::class, 'adminShop'])->withTrashed();
        Route::post('/finance/shops/{shop}/payments', [FinanceController::class, 'adminPayment'])->withTrashed();
        Route::get('/service-purchases', [AdminServicePurchaseController::class, 'index']);
        Route::post('/service-purchases/{purchase}/refund', [AdminServicePurchaseController::class, 'refund'])->whereNumber('purchase')->middleware('throttle:payment');
        Route::get('/assistant/nudges/stats', [AssistantNudgeController::class, 'stats']);
    });
});

// Paid listing services ("Dịch vụ của tôi"): packages on sale, purchases through ZaloPay, the Pro shop page.
Route::prefix('seller/services')->middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/', [SellerServiceController::class, 'index']);
    Route::get('/packages', [SellerServiceController::class, 'packages']);
    Route::get('/report', [SellerServiceController::class, 'report']);
    Route::post('/free-bump', [SellerServiceController::class, 'freeBump']);
    Route::post('/purchases', [SellerServiceController::class, 'store'])->middleware('throttle:payment');
    Route::post('/purchases/{purchase}/query', [SellerServiceController::class, 'sync'])->whereNumber('purchase')->middleware('throttle:payment');
    Route::patch('/introduction', [SellerServiceController::class, 'introduce']);
    Route::post('/cover', [SellerServiceController::class, 'uploadCover'])->middleware('throttle:upload');
    Route::delete('/cover', [SellerServiceController::class, 'removeCover']);
});

Route::get('/products/{slug}/reviews', [ReviewController::class, 'index'])->middleware('throttle:public-read');
Route::get('/shops/{slug}/reviews', [ShopReviewController::class, 'index'])->middleware('throttle:public-read');
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/shops/{slug}/reviews/mine', [ShopReviewController::class, 'mine']);
    Route::post('/shops/{slug}/reviews', [ShopReviewController::class, 'store']);
    Route::patch('/shop-reviews/{shopReview}', [ShopReviewController::class, 'update']);
    Route::get('/products/{slug}/review-eligibility', [ReviewController::class, 'eligibility']);
    Route::post('/order-items/{orderItem}/review', [ReviewController::class, 'store']);
    Route::patch('/reviews/{review}', [ReviewController::class, 'update']);
    Route::post('/reviews/{review}/video', [ReviewController::class, 'attachVideo'])->middleware('throttle:upload');
    Route::delete('/reviews/{review}/video', [ReviewController::class, 'removeVideo']);
});

Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/seller/inventory', [SellerInventoryController::class, 'index']);
    Route::get('/seller/action-center', [SellerInventoryController::class, 'summary']);
    Route::get('/seller/dashboard', [SellerDashboardController::class, 'show']);
    Route::get('/seller/dashboard/revenue', [SellerDashboardController::class, 'revenue']);
});

Route::prefix('admin')->middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, EnsureAdmin::class, 'throttle:domain'])->group(function (): void {
    Route::get('/dashboard', AdminDashboardController::class);
    Route::get('/users', [AdminUserController::class, 'index']);
    Route::get('/users/{user}', [AdminUserController::class, 'show'])->withTrashed();
    Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])->withTrashed();
    Route::get('/reviews', [AdminReviewController::class, 'index']);
    Route::get('/reviews/{review}', [AdminReviewController::class, 'show']);
    Route::patch('/reviews/{review}/status', [AdminReviewController::class, 'updateStatus']);
    Route::get('/orders', [AdminOrderController::class, 'index']);
    Route::get('/orders/{order}', [AdminOrderController::class, 'show']);
});

// Content administrators edit (/admin/content), read by everybody from the cache.
Route::prefix('content')->middleware('throttle:public-read')->group(function (): void {
    Route::get('/pages/{slug}', [ContentController::class, 'page']);
    Route::get('/faqs', [ContentController::class, 'faqs']);
    Route::get('/site', [ContentController::class, 'site']);
});
Route::prefix('admin/content')->middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, EnsureAdmin::class, 'throttle:domain'])->group(function (): void {
    Route::get('/packages', [AdminContentController::class, 'packages']);
    Route::post('/packages', [AdminContentController::class, 'storePackage']);
    Route::patch('/packages/{package}', [AdminContentController::class, 'updatePackage'])->whereNumber('package');
    Route::get('/pages', [AdminContentController::class, 'pages']);
    Route::patch('/pages/{page}', [AdminContentController::class, 'updatePage'])->whereNumber('page');
    Route::get('/pages/{page}/revisions', [AdminContentController::class, 'revisions'])->whereNumber('page');
    Route::post('/pages/{page}/restore', [AdminContentController::class, 'restorePage'])->whereNumber('page');
    Route::get('/slides', [AdminContentController::class, 'slides']);
    Route::post('/slides', [AdminContentController::class, 'storeSlide']);
    Route::patch('/slides/{slide}', [AdminContentController::class, 'updateSlide'])->whereNumber('slide');
    Route::delete('/slides/{slide}', [AdminContentController::class, 'destroySlide'])->whereNumber('slide');
    Route::get('/announcements', [AdminContentController::class, 'announcements']);
    Route::post('/announcements', [AdminContentController::class, 'storeAnnouncement']);
    Route::patch('/announcements/{announcement}', [AdminContentController::class, 'updateAnnouncement'])->whereNumber('announcement');
    Route::delete('/announcements/{announcement}', [AdminContentController::class, 'destroyAnnouncement'])->whereNumber('announcement');
    Route::get('/faqs', [AdminContentController::class, 'faqs']);
    Route::post('/faqs', [AdminContentController::class, 'storeFaq']);
    Route::patch('/faqs/{faq}', [AdminContentController::class, 'updateFaq'])->whereNumber('faq');
    Route::delete('/faqs/{faq}', [AdminContentController::class, 'destroyFaq'])->whereNumber('faq');
    Route::get('/assistant', [AdminContentController::class, 'assistant']);
    Route::post('/assistant/templates', [AdminContentController::class, 'storeTemplate']);
    Route::patch('/assistant/templates/{template}', [AdminContentController::class, 'updateTemplate'])->whereNumber('template');
    Route::delete('/assistant/templates/{template}', [AdminContentController::class, 'destroyTemplate'])->whereNumber('template');
    Route::post('/assistant/situations', [AdminContentController::class, 'storeSituation']);
    Route::patch('/assistant/situations/{situation}', [AdminContentController::class, 'updateSituation'])->whereNumber('situation');
    Route::delete('/assistant/situations/{situation}', [AdminContentController::class, 'destroySituation'])->whereNumber('situation');
    Route::patch('/assistant/switches/{type}', [AdminContentController::class, 'updateSwitch']);
});

Route::post('/payments/zalopay/callback', [ZaloPayController::class, 'callback'])->middleware('throttle:public-read');

Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/conversations', [ConversationController::class, 'index']);
    Route::post('/conversations', [ConversationController::class, 'store'])->middleware('throttle:messaging');
    Route::get('/conversations/{conversation}/messages', [ConversationController::class, 'messages']);
    Route::post('/conversations/{conversation}/messages', [ConversationController::class, 'send'])->middleware('throttle:messaging');
    Route::get('/conversations/{conversation}/attachments/{attachment}', [ConversationController::class, 'attachment'])->whereNumber('attachment');
    Route::post('/conversations/{conversation}/read', [ConversationController::class, 'read']);
});

Route::middleware('throttle:public-read')->group(function (): void {
    Route::get('/auctions', [AuctionController::class, 'index']);
    Route::get('/auctions/{auction}', [AuctionController::class, 'show']);
    Route::get('/auctions/{auction}/bids', [AuctionController::class, 'bids']);
    Route::get('/auctions/{auction}/watch', [AuctionWatchController::class, 'show'])->whereNumber('auction');
    Route::get('/auctions/{auction}/reminder', [AuctionReminderController::class, 'show'])->whereNumber('auction');
});
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::post('/auctions/{auction}/watch', [AuctionWatchController::class, 'store'])->whereNumber('auction');
    Route::delete('/auctions/{auction}/watch', [AuctionWatchController::class, 'destroy']);
    Route::post('/auctions/{auction}/reminder', [AuctionReminderController::class, 'store'])->whereNumber('auction');
    Route::delete('/auctions/{auction}/reminder', [AuctionReminderController::class, 'destroy'])->whereNumber('auction');
    Route::get('/seller/auctions', [AuctionController::class, 'sellerIndex']);
    Route::post('/seller/auctions', [AuctionController::class, 'store']);
    Route::get('/seller/auctions/{auction}', [AuctionController::class, 'sellerShow']);
    Route::post('/seller/auctions/{auction}/cancel', [AuctionController::class, 'cancel']);
    Route::post('/seller/auctions/{auction}/accept-bid', [AuctionController::class, 'acceptBid']);
    Route::get('/auctions/{auction}/checkout', [AuctionCheckoutController::class, 'show']);
    Route::post('/auctions/{auction}/checkout', [AuctionCheckoutController::class, 'store'])->middleware('throttle:payment');
    Route::post('/auctions/{auction}/bids', [AuctionController::class, 'placeBid'])->middleware('throttle:auction-bid');
});

Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'count']);
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification');
});

Route::get('/products/{slug}/videos', [ProductVideoController::class, 'publicIndex'])->middleware('throttle:public-read');
Route::get('/videos/{video}/comments', [VideoCommentController::class, 'index'])->middleware('throttle:public-read');
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::post('/videos/{video}/comments', [VideoCommentController::class, 'store'])->middleware('throttle:video-comment');
    Route::patch('/video-comments/{comment}', [VideoCommentController::class, 'update']);
});
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/seller/products/{product}/videos', [ProductVideoController::class, 'index']);
    Route::post('/seller/products/{product}/videos', [ProductVideoController::class, 'store'])->middleware('throttle:upload');
    Route::patch('/seller/products/{product}/videos/{video}', [ProductVideoController::class, 'update']);
    Route::delete('/seller/products/{product}/videos/{video}', [ProductVideoController::class, 'destroy']);
});

Route::middleware('throttle:public-read')->group(function (): void {
    Route::get('/videos', [ProductVideoController::class, 'discovery']);
    Route::get('/videos/{video}', [ProductVideoController::class, 'discoveryShow'])->whereNumber('video');
});

Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::get('/wishlist', [WishlistController::class, 'index']);
    Route::post('/products/{product}/wishlist', [WishlistController::class, 'store'])->whereNumber('product');
    Route::delete('/products/{product}/wishlist', [WishlistController::class, 'destroy'])->whereNumber('product');
});

Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::post('/reports', [ReportController::class, 'store'])->middleware('throttle:reports');
    Route::get('/my-reports', [ReportController::class, 'index']);
    Route::get('/my-reports/{report}', [ReportController::class, 'show'])->whereNumber('report');
    Route::get('/reports/{report}/evidence/{index}', [ReportController::class, 'evidence'])->whereNumber(['report', 'index']);
    Route::prefix('admin')->middleware(EnsureAdmin::class)->group(function (): void {
        Route::get('/reports', [ReportController::class, 'index']);
        Route::get('/reports/{report}', [ReportController::class, 'show'])->whereNumber('report');
        Route::patch('/reports/{report}/status', [ReportController::class, 'updateStatus'])->whereNumber('report');
        Route::get('/reports/{report}/context', [ReportController::class, 'context'])->whereNumber('report');
        Route::post('/reports/{report}/decide', [ReportController::class, 'decide'])->whereNumber('report');
    });
});

Route::prefix('admin')->middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, EnsureAdmin::class, 'throttle:domain'])->group(function (): void {
    Route::get('/action-center', AdminActionCenterController::class);
    Route::get('/payments', [AdminPaymentController::class, 'index']);
    Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])->whereNumber('payment');
    Route::post('/payments/{payment}/reconciliation', [AdminPaymentController::class, 'resolve'])->whereNumber('payment');
    Route::get('/auctions', [AdminAuctionController::class, 'index']);
    Route::post('/auctions/{auction}/cancel', [AdminAuctionController::class, 'cancel'])->whereNumber('auction');
});

// Price negotiation: the buyer offers, the seller answers; units are held for the buyer once the seller answers.
Route::middleware('throttle:public-read')->group(function (): void {
    Route::get('/products/{product}/offer', [PriceOfferController::class, 'show'])->whereNumber('product');
});
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:domain'])->group(function (): void {
    Route::post('/products/{product}/offers', [PriceOfferController::class, 'store'])->whereNumber('product');
    Route::get('/offers', [PriceOfferController::class, 'index']);
    Route::post('/offers/{priceOffer}/actions', [PriceOfferController::class, 'buyerAction'])->whereNumber('priceOffer');
    Route::get('/seller/offers', [PriceOfferController::class, 'sellerIndex']);
    Route::post('/seller/offers/{priceOffer}/actions', [PriceOfferController::class, 'sellerAction'])->whereNumber('priceOffer');
});

// Advisor chatbot (Gemini, RAG over completed orders): signed-in accounts only, with its own quota.
Route::middleware(['auth:sanctum', EnsureActiveAccount::class, EnsureSpaSession::class, 'throttle:advisor'])->group(function (): void {
    Route::post('/advisor/chat', [AdvisorController::class, 'chat']);
});
