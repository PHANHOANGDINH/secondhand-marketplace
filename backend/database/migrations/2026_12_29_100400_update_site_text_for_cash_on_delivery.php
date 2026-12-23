<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sàn không giữ hộ tiền đơn hàng: sửa các câu mặc định của trang thông tin, câu hỏi thường gặp và slide trang chủ còn
 * nhắc ZaloPay cho đơn hàng hay việc sàn giữ hộ, chuyển tiền.
 *
 * Only a sentence still word for word as first written is changed, so an administrator's own wording is never
 * overwritten; each changed page gets a revision, as an edit in /admin/content does. down() puts the old sentences back
 * where the new ones are still unchanged.
 */
return new class extends Migration
{
    private const PAGES = [
        'help' => [
            ['chọn địa chỉ và phương thức thanh toán. Đơn mua nằm ở mục "Đơn mua".',
                'chọn địa chỉ rồi đặt hàng; bạn trả tiền khi nhận hàng (COD). Đơn mua nằm ở mục "Đơn mua".'],
        ],
        'safety' => [
            ['<blockquote>Không chuyển khoản riêng cho người bán, kể cả khi họ yêu cầu. Chỉ thanh toán qua giỏ hàng và bước đặt hàng.</blockquote>',
                '<blockquote>Đặt hàng qua giỏ hàng trên sàn và trả tiền khi nhận hàng. Không chuyển khoản trước cho người bán, kể cả khi họ yêu cầu.</blockquote>'],
            ['<h2>Thanh toán trên sàn</h2>',
                '<h2>Thanh toán khi nhận hàng</h2>'],
            ['<p>Chỉ thanh toán qua giỏ hàng và bước đặt hàng. Không chuyển khoản riêng cho người bán theo yêu cầu ngoài hệ thống.</p>',
                '<p>Đơn hàng trên sàn thanh toán khi nhận hàng (COD): bạn trả tiền khi đã nhận và kiểm tra món đồ. Sàn không thu hộ hay giữ hộ tiền đơn hàng. Không chuyển khoản trước theo yêu cầu ngoài hệ thống.</p>'],
        ],
        'about' => [
            ['<blockquote>Mọi thanh toán đi qua giỏ hàng (ZaloPay hoặc COD) để người mua và người bán đều được bảo vệ.</blockquote>',
                '<blockquote>Đơn hàng đặt qua giỏ hàng trên sàn và trả tiền khi nhận hàng (COD); sàn không thu hộ tiền đơn hàng.</blockquote>'],
            ['<p>Thêm vào giỏ hoặc mua ngay, thanh toán ngay trên sàn.</p>',
                '<p>Thêm vào giỏ hoặc mua ngay, trả tiền khi nhận hàng.</p>'],
            ['<p>Ra giá trực tiếp, thắng phiên là thanh toán.</p>',
                '<p>Ra giá trực tiếp, thắng phiên thì đặt hàng và trả tiền khi nhận.</p>'],
        ],
        'terms' => [
            ['tồn kho được hoàn lại khi hủy.</p>',
                'tồn kho được hoàn lại khi hủy. Đơn hàng thanh toán khi nhận hàng (COD); sàn không thu hộ hay giữ hộ tiền đơn hàng.</p>'],
            ['tin trả phí luôn có nhãn. Gian hàng',
                'tin trả phí luôn có nhãn. Phí dịch vụ thanh toán qua ZaloPay. Gian hàng'],
        ],
    ];

    /** [old question, old answer, new question, new answer] */
    private const FAQS = [
        ['Bao giờ tôi nhận được tiền đơn ZaloPay?', 'Sàn giữ hộ tiền tới khi hết hạn trả hàng, sau đó chuyển đủ tiền hàng cho bạn. Xem số tiền chờ chuyển ở mục "Thu nhập".',
            'Tôi nhận tiền bán hàng thế nào?', 'Người mua trả tiền cho bạn khi nhận hàng (COD); sàn không thu hộ hay giữ hộ tiền đơn hàng. Doanh thu được ghi khi đơn hoàn tất, xem ở mục "Thu nhập".'],
        ['Tôi thanh toán bằng cách nào?', 'Qua ZaloPay hoặc trả tiền khi nhận hàng (COD). Không chuyển khoản riêng cho người bán.',
            'Tôi thanh toán bằng cách nào?', 'Trả tiền khi nhận hàng (COD). Không chuyển khoản trước cho người bán. ZaloPay chỉ dùng khi người bán mua gói dịch vụ tin đăng.'],
    ];

    /**
     * Home slides: [old title, old text, old points JSON, new title, new text, new points]. A slide is changed only while
     * its title, text and points are all still the first ones.
     */
    private const SLIDES = [
        ['Phiên đấu giá đang chạy, trả giá trực tiếp', 'Giá cập nhật theo thời gian thực; thắng phiên là thanh toán ngay.',
            [['clock', 'Giá cập nhật theo thời gian thực'], ['gavel', 'Trả giá trực tiếp trong phiên'], ['wallet', 'Thắng phiên là thanh toán ngay']],
            'Phiên đấu giá đang chạy, trả giá trực tiếp', 'Giá cập nhật theo thời gian thực; thắng phiên thì đặt hàng, trả tiền khi nhận.',
            [['clock', 'Giá cập nhật theo thời gian thực'], ['gavel', 'Trả giá trực tiếp trong phiên'], ['wallet', 'Thắng phiên, trả tiền khi nhận hàng']]],
        ['Thanh toán qua giỏ hàng: ZaloPay hoặc COD', 'Không chuyển khoản riêng cho người bán; thấy tin đáng ngờ, báo cáo một chạm.',
            [['cart', 'Thanh toán qua giỏ hàng'], ['wallet', 'ZaloPay hoặc COD'], ['flag', 'Báo cáo tin đáng ngờ một chạm']],
            'Đặt hàng qua giỏ, trả tiền khi nhận hàng', 'Không chuyển khoản trước cho người bán; thấy tin đáng ngờ, báo cáo một chạm.',
            [['cart', 'Đặt hàng qua giỏ hàng'], ['wallet', 'Trả tiền khi nhận hàng (COD)'], ['flag', 'Báo cáo tin đáng ngờ một chạm']]],
    ];

    public function up(): void
    {
        $this->apply(false);
    }

    public function down(): void
    {
        $this->apply(true);
    }

    private function apply(bool $back): void
    {
        $now = now()->format('Y-m-d H:i:s.u');
        DB::transaction(function () use ($back, $now): void {
            foreach (self::PAGES as $slug => $pairs) {
                $page = DB::table('content_pages')->where('slug', $slug)->lockForUpdate()->first(['id', 'title', 'body']);
                if (! $page) {
                    continue;
                }
                $body = $page->body;
                foreach ($pairs as [$old, $new]) {
                    [$from, $to] = $back ? [$new, $old] : [$old, $new];
                    if (substr_count($body, $from) === 1) {
                        $body = str_replace($from, $to, $body);
                    }
                }
                if ($body === $page->body) {
                    continue;
                }
                DB::table('content_pages')->where('id', $page->id)->update(['body' => $body, 'updated_at' => $now]);
                if ($back) {
                    // The revision this migration wrote goes with it.
                    DB::table('content_page_revisions')->where('content_page_id', $page->id)->where('body', $page->body)->orderByDesc('id')->limit(1)->delete();
                } else {
                    DB::table('content_page_revisions')->insert(['content_page_id' => $page->id, 'title' => $page->title, 'body' => $body, 'created_at' => $now]);
                }
            }
            foreach (self::FAQS as [$oldQuestion, $oldAnswer, $newQuestion, $newAnswer]) {
                [$fromQ, $fromA, $toQ, $toA] = $back ? [$newQuestion, $newAnswer, $oldQuestion, $oldAnswer] : [$oldQuestion, $oldAnswer, $newQuestion, $newAnswer];
                DB::table('faq_items')->where('question', $fromQ)->where('answer', $fromA)->update(['question' => $toQ, 'answer' => $toA, 'updated_at' => $now]);
            }
            foreach (self::SLIDES as [$oldTitle, $oldText, $oldPoints, $newTitle, $newText, $newPoints]) {
                [$fromTitle, $fromText, $fromPoints, $toTitle, $toText, $toPoints] = $back
                    ? [$newTitle, $newText, $newPoints, $oldTitle, $oldText, $oldPoints]
                    : [$oldTitle, $oldText, $oldPoints, $newTitle, $newText, $newPoints];
                $points = fn (array $rows): array => array_map(fn (array $row): array => ['icon' => $row[0], 'text' => $row[1]], $rows);
                foreach (DB::table('home_slides')->where('title', $fromTitle)->where('text', $fromText)->lockForUpdate()->get(['id', 'points']) as $slide) {
                    if (json_decode($slide->points, true) === $points($fromPoints)) {
                        DB::table('home_slides')->where('id', $slide->id)->update(['title' => $toTitle, 'text' => $toText,
                            'points' => json_encode($points($toPoints), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'updated_at' => $now]);
                    }
                }
            }
        });
        Cache::forget('content.site');
        Cache::forget('content.pages');
        Cache::forget('content.faqs');
    }
};
