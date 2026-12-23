<?php

namespace Tests\Feature;

use App\Enums\AssistantNudgeType;
use App\Enums\ShopStatus;
use App\Models\AssistantNudge;
use App\Models\AssistantTemplate;
use App\Models\AuditLog;
use App\Models\ContentPage;
use App\Models\ContentPageRevision;
use App\Models\FaqItem;
use App\Models\ServicePackage;
use App\Models\Shop;
use App\Models\SiteAnnouncement;
use App\Models\User;
use App\Services\AssistantMessages;
use App\Services\AssistantNudgeService;
use App\Services\ContentHtml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Content administrators edit: packages, pages with revisions, home slides, announcement, questions, Passi's words. */
class SiteContentTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/content/';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        $this->withoutMiddleware(ThrottleRequests::class);
        Cache::flush();
        $this->admin = User::factory()->create(['role' => 'ADMIN']);
        $this->login($this->admin);
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function row(string $section, string $field, string $value): array
    {
        return collect($this->getJson(self::API.$section)->assertOk()->json('data'))->firstWhere($field, $value);
    }

    private function line(string $code): array
    {
        return collect($this->getJson(self::API.'assistant')->assertOk()->json('data.templates'))->firstWhere('code', $code);
    }

    private function savePage(array $page, array $change): TestResponse
    {
        return $this->patchJson(self::API.'pages/'.$page['id'], [...['title' => $page['title'], 'body' => $page['body'], 'is_published' => $page['is_published'], 'expected_updated_at' => $page['updated_at']], ...$change]);
    }

    public function test_only_administrators_reach_the_content_api(): void
    {
        $page = ContentPage::where('slug', 'about')->firstOrFail();
        $calls = [['GET', 'packages'], ['POST', 'packages'], ['PATCH', 'packages/'.ServicePackage::value('id')], ['GET', 'pages'], ['PATCH', 'pages/'.$page->id], ['GET', "pages/{$page->id}/revisions"], ['POST', "pages/{$page->id}/restore"],
            ['GET', 'slides'], ['POST', 'slides'], ['GET', 'announcements'], ['POST', 'announcements'], ['GET', 'faqs'], ['POST', 'faqs'], ['DELETE', 'faqs/'.FaqItem::value('id')], ['GET', 'assistant'], ['PATCH', 'assistant/templates/'.AssistantTemplate::value('id')], ['PATCH', 'assistant/switches/product_dwell'],
            ['POST', 'assistant/templates'], ['DELETE', 'assistant/templates/'.AssistantTemplate::value('id')], ['POST', 'assistant/situations']];
        $this->login(User::factory()->create());
        foreach ($calls as [$method, $path]) {
            $this->json($method, self::API.$path)->assertForbidden();
        }
        Auth::forgetGuards();
        $this->app['session']->flush();
        foreach ($calls as [$method, $path]) {
            $this->json($method, self::API.$path)->assertUnauthorized();
        }
        $this->assertSame(0, AuditLog::where('action', 'like', 'content.%')->count());
    }

    public function test_the_six_pages_are_public_and_an_edit_shows_at_once(): void
    {
        foreach (['help', 'safety', 'contact', 'about', 'terms', 'privacy'] as $slug) {
            $this->assertNotSame('', $this->getJson("/api/v1/content/pages/$slug")->assertOk()->json('data.body'));
        }
        $this->getJson('/api/v1/content/pages/nope')->assertNotFound();
        $this->savePage($this->row('pages', 'slug', 'about'), ['title' => 'Về chúng tôi', 'body' => '<p>Nội dung mới.</p>'])->assertOk();
        $this->getJson('/api/v1/content/pages/about')->assertJsonPath('data.title', 'Về chúng tôi')->assertJsonPath('data.body', '<p>Nội dung mới.</p>');
        $log = AuditLog::where('action', 'content.updated')->sole();
        $this->assertSame([$this->admin->id, 'content_pages'], [(int) $log->actor_id, $log->entity_type]);
        $this->assertStringContainsString('title: "Giới thiệu" → "Về chúng tôi"', $log->reason);
        $this->savePage($this->row('pages', 'slug', 'about'), ['is_published' => false])->assertOk();
        $this->getJson('/api/v1/content/pages/about')->assertNotFound();
        // Hiding a page is not a new version of its text: the first text, the cash-on-delivery wording
        // (2026_12_29_100400) and this edit.
        $this->assertSame(3, ContentPageRevision::where('content_page_id', ContentPage::where('slug', 'about')->value('id'))->count());
    }

    public function test_saving_over_somebody_elses_edit_is_refused(): void
    {
        $page = $this->row('pages', 'slug', 'terms');
        $this->savePage($page, ['title' => 'Người thứ nhất'])->assertOk();
        $this->savePage($page, ['title' => 'Người thứ hai'])->assertConflict();
        $this->assertSame('Người thứ nhất', ContentPage::where('slug', 'terms')->value('title'));
        $this->patchJson(self::API.'pages/'.$page['id'], ['title' => 'Không nêu phiên bản', 'body' => '<p>x</p>', 'is_published' => true])->assertJsonValidationErrors('expected_updated_at');
    }

    public function test_harmful_html_is_removed_before_it_is_stored(): void
    {
        $dirty = '<p onclick="steal()">Chào <strong style="color:red">bạn</strong></p><script>alert(1)</script><img src="x" onerror="alert(1)"><iframe src="https://evil.example"></iframe>'
            .'<a href="javascript:alert(1)">Bấm</a><a href="JaVa&#115;cript:alert(1)">Bấm</a><a href="data:text/html,1">Dữ liệu</a><a href="/products" target="_blank">Sản phẩm</a><a href="https://example.com">Ngoài</a>'
            .'<svg><script>alert(1)</script></svg><form action="/x"><input name="password"></form><style>body{display:none}</style><div><h2>Mục</h2></div><ul><li>Một</li></ul>';
        $body = $this->savePage($this->row('pages', 'slug', 'help'), ['body' => $dirty])->assertOk()->json('data.body');
        $this->assertSame($body, ContentPage::where('slug', 'help')->value('body'));
        foreach (['script', 'onclick', 'onerror', 'style', 'iframe', '<img', 'svg', '<form', '<input', '<div', 'data:', 'target', 'display:none', 'alert'] as $bad) {
            $this->assertStringNotContainsStringIgnoringCase($bad, $body);
        }
        foreach (['<strong>bạn</strong>', '<h2>Mục</h2>', '<li>Một</li>', 'href="/products"', 'href="https://example.com"', 'Bấm'] as $good) {
            $this->assertStringContainsString($good, $body);
        }
    }

    public function test_the_first_pages_pass_the_cleaner_unchanged(): void
    {
        foreach (ContentPage::get() as $page) {
            $text = fn (string $html): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
            $clean = app(ContentHtml::class)->clean($page->body);
            $this->assertSame($text($page->body), $text($clean));
            $this->assertSame(substr_count($page->body, '<h2>'), substr_count($clean, '<h2>'));
            $this->assertSame(substr_count($page->body, '<a href='), substr_count($clean, '<a href='));
        }
    }

    public function test_an_older_version_of_a_page_can_be_seen_and_restored(): void
    {
        $page = $this->row('pages', 'slug', 'privacy');
        $first = $page['body'];
        $page = $this->savePage($page, ['title' => 'Bản hai', 'body' => '<p>Hai</p>'])->assertOk()->json('data');
        $list = $this->getJson(self::API."pages/{$page['id']}/revisions")->assertOk()->json('data');
        $this->assertSame(['Bản hai', 'Chính sách bảo mật'], array_column($list, 'title'));
        $this->assertSame([$this->admin->name, null], array_column($list, 'edited_by'));
        $restore = fn (string $revision, string $version): TestResponse => $this->postJson(self::API."pages/{$page['id']}/restore", ['revision_id' => $revision, 'expected_updated_at' => $version]);
        $restore($list[1]['id'], now()->subYear()->toISOString())->assertConflict();
        $restore((string) ContentPageRevision::whereNot('content_page_id', $page['id'])->value('id'), $page['updated_at'])->assertNotFound();
        $restore($list[1]['id'], $page['updated_at'])->assertOk()->assertJsonPath('data.title', 'Chính sách bảo mật');
        $text = fn (string $html): string => trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
        $this->assertSame($text($first), $text($this->getJson('/api/v1/content/pages/privacy')->json('data.body')));
        // Restoring adds a version, the ones before stay.
        $this->assertSame(3, ContentPageRevision::where('content_page_id', $page['id'])->count());
        $this->assertStringContainsString('restored revision '.$list[1]['id'], AuditLog::where('action', 'content.updated')->latest('id')->first()->reason);
    }

    private function package(array $change = []): array
    {
        return [...['name' => 'Tin Ưu Tiên 14 ngày', 'type' => 'PRIORITY', 'price' => '100000', 'duration_days' => 14, 'benefits' => 'Đứng đầu danh mục', 'is_active' => true, 'sort_order' => 70], ...$change];
    }

    public function test_packages_are_added_changed_and_hidden(): void
    {
        $row = $this->postJson(self::API.'packages', $this->package())->assertCreated()->assertJsonPath('data.price', '100000.00')->json('data');
        $this->assertStringStartsWith('PRIORITY_', $row['code']);
        $change = ['name' => $row['name'], 'price' => '90000', 'duration_days' => 14, 'benefits' => null, 'is_active' => false, 'sort_order' => 5];
        $this->patchJson(self::API.'packages/'.$row['id'], [...$change, 'expected_updated_at' => $row['updated_at']])->assertOk()->assertJsonPath('data.price', '90000.00')->assertJsonPath('data.is_active', false);
        $this->patchJson(self::API.'packages/'.$row['id'], [...$change, 'price' => '80000', 'expected_updated_at' => $row['updated_at']])->assertConflict();
        $this->patchJson(self::API.'packages/'.$row['id'], [...$change, 'type' => 'BUMP', 'expected_updated_at' => $row['updated_at']])->assertJsonValidationErrors('type');
        $this->assertStringContainsString('price: "100000.00" → "90000', AuditLog::where('action', 'content.updated')->sole()->reason);
        foreach ([[['price' => '0'], 'price'], [['price' => '1000.50'], 'price'], [['price' => '-5000'], 'price'], [['duration_days' => null], 'duration_days'], [['bump_count' => 3], 'bump_count'], [['type' => 'FREE'], 'type'],
            [['type' => 'BUMP'], 'bump_count'], [['type' => 'BUMP', 'bump_count' => 3, 'duration_days' => null], 'duration_days'],
            [['free_bumps_per_month' => 5], 'free_bumps_per_month'], [['type' => 'PRO_SHOP'], 'free_bumps_per_month'], [['type' => 'PRO_SHOP', 'free_bumps_per_month' => 101], 'free_bumps_per_month']] as [$bad, $field]) {
            $this->postJson(self::API.'packages', $this->package($bad))->assertJsonValidationErrors($field);
        }
        $this->postJson(self::API.'packages', $this->package(['type' => 'BUMP', 'bump_count' => 1, 'duration_days' => null]))->assertCreated();
        // A Pro shop package says how many free bumps a month it gives; the first one gives 5, administrators change it.
        $pro = ServicePackage::where('code', 'PRO_30')->firstOrFail();
        $this->assertSame(5, $pro->free_bumps_per_month);
        $this->patchJson(self::API.'packages/'.$pro->id, ['name' => $pro->name, 'price' => '199000', 'duration_days' => 30, 'free_bumps_per_month' => 8, 'benefits' => $pro->benefits, 'is_active' => true, 'sort_order' => 60,
            'expected_updated_at' => $pro->updated_at->toISOString()])->assertOk()->assertJsonPath('data.free_bumps_per_month', 8);
        // On sale to sellers at once, the hidden one is not.
        $seller = User::factory()->create();
        Shop::factory()->create(['owner_id' => $seller->id, 'status' => ShopStatus::ACTIVE]);
        $this->login($seller);
        $this->assertCount(10, $this->getJson('/api/v1/seller/services/packages')->assertOk()->json('data'));
    }

    public function test_home_slides_start_with_the_three_messages_and_show_within_their_dates_in_order(): void
    {
        $titles = fn (): array => array_column($this->getJson('/api/v1/content/site')->assertOk()->json('data.slides'), 'title');
        $first = ['Đăng là hiện ngay, không chờ duyệt', 'Phiên đấu giá đang chạy, trả giá trực tiếp', 'Đặt hàng qua giỏ, trả tiền khi nhận hàng'];
        $this->assertSame($first, $titles());
        $this->assertSame(['/?quick-listing=1', '/auctions', '/products?sort=newest'], array_column($this->getJson(self::API.'slides')->assertOk()->json('data'), 'link'));
        $send = fn (array $data): TestResponse => $this->postJson(self::API.'slides', [...['eyebrow' => 'Tuần lễ đồ cũ', 'title' => 'Khuyến mãi', 'text' => 'Giảm đến 50%.', 'icon' => 'gift', 'tone' => 'primary',
            'points' => [['icon' => 'tag', 'text' => 'Giá tốt']], 'cta' => 'Xem ngay', 'link' => '/products', 'is_active' => true, 'sort_order' => 15], ...$data]);
        $now = now();
        $second = $send(['title' => 'Thứ hai'])->assertCreated()->json('data');
        $send(['title' => 'Chưa tới', 'sort_order' => 5, 'starts_at' => $now->copy()->addDay()->toISOString()])->assertCreated();
        $send(['title' => 'Đang tắt', 'is_active' => false])->assertCreated();
        $this->assertSame([$first[0], 'Thứ hai', $first[1], $first[2]], $titles());
        // The dates decide when it is read, not when it was cached.
        $this->travel(25)->hours();
        $this->assertSame(['Chưa tới', $first[0], 'Thứ hai', $first[1], $first[2]], $titles());
        foreach (['javascript:alert(1)', '//evil.example', ''] as $link) {
            $send(['link' => $link])->assertJsonValidationErrors('link');
        }
        $send(['icon' => 'skull'])->assertJsonValidationErrors('icon');
        $send(['points' => [['icon' => 'skull', 'text' => 'x']]])->assertJsonValidationErrors('points.0.icon');
        $send(['points' => array_fill(0, 4, ['icon' => 'tag', 'text' => 'x'])])->assertJsonValidationErrors('points');
        $send(['tone' => 'pink'])->assertJsonValidationErrors('tone');
        $send(['starts_at' => '2026-01-02', 'ends_at' => '2026-01-01'])->assertJsonValidationErrors('ends_at');
        $this->patchJson(self::API.'slides/'.$second['id'], [...array_diff_key($second, ['id' => 1, 'updated_at' => 1]), 'title' => 'Đổi chữ', 'sort_order' => 1, 'points' => [], 'expected_updated_at' => $second['updated_at']])->assertOk();
        $this->assertSame('Đổi chữ', $titles()[0]);
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.slides.0.points', [])->assertJsonMissingPath('data.slides.0.ends_at');
        $this->deleteJson(self::API.'slides/'.$second['id'])->assertNoContent();
        $this->assertNotContains('Đổi chữ', $titles());
    }

    public function test_the_announcement_ends_by_itself(): void
    {
        $this->assertNull($this->getJson('/api/v1/content/site')->json('data.announcement'));
        $data = ['message' => 'Sàn bảo trì lúc 23:00 tối nay.', 'link' => '/help', 'is_active' => true, 'ends_at' => now()->addHours(2)->toISOString()];
        $this->postJson(self::API.'announcements', [...$data, 'ends_at' => null])->assertJsonValidationErrors('ends_at');
        $row = $this->postJson(self::API.'announcements', $data)->assertCreated()->json('data');
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.announcement.message', $data['message'])->assertJsonMissingPath('data.announcement.ends_at');
        $this->travel(3)->hours();
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.announcement', null);
        $this->patchJson(self::API.'announcements/'.$row['id'], [...$data, 'ends_at' => now()->addHour()->toISOString(), 'expected_updated_at' => $row['updated_at']])->assertOk();
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.announcement.message', $data['message']);
        $this->deleteJson(self::API.'announcements/'.$row['id'])->assertNoContent();
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.announcement', null);
        $this->assertSame([0, 1], [SiteAnnouncement::count(), AuditLog::where('action', 'content.deleted')->count()]);
    }

    public function test_one_announcement_shows_the_highest_priority_then_the_newest(): void
    {
        $base = ['link' => null, 'is_active' => true, 'ends_at' => now()->addDay()->toISOString()];
        $this->postJson(self::API.'announcements', [...$base, 'message' => 'Quan trọng', 'priority' => 5])->assertCreated()->assertJsonPath('data.priority', 5);
        $this->postJson(self::API.'announcements', [...$base, 'message' => 'Mới hơn nhưng thường'])->assertCreated()->assertJsonPath('data.priority', 0);
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.announcement.message', 'Quan trọng');
        $this->postJson(self::API.'announcements', [...$base, 'message' => 'Cùng mức, mới nhất', 'priority' => 5])->assertCreated();
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.announcement.message', 'Cùng mức, mới nhất');
        $this->postJson(self::API.'announcements', [...$base, 'message' => 'Quá mức', 'priority' => 11])->assertJsonValidationErrors('priority');
        // An urgent one that has not started yet does not hide the one running now.
        $this->postJson(self::API.'announcements', [...$base, 'message' => 'Khẩn, ngày mai', 'priority' => 10, 'starts_at' => now()->addHours(12)->toISOString()])->assertCreated();
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.announcement.message', 'Cùng mức, mới nhất');
        $this->assertSame(['Khẩn, ngày mai', 'Cùng mức, mới nhất', 'Quan trọng', 'Mới hơn nhưng thường'], array_column($this->getJson(self::API.'announcements')->json('data'), 'message'));
    }

    public function test_questions_are_grouped_and_edited(): void
    {
        $this->assertSame(['Bán hàng', 'Mua hàng'], array_column($this->getJson('/api/v1/content/faqs')->assertOk()->json('data'), 'group'));
        $data = ['group_name' => 'Tài khoản', 'question' => 'Đổi mật khẩu ở đâu?', 'answer' => 'Ở trang Tài khoản.', 'sort_order' => 1, 'is_active' => true];
        $row = $this->postJson(self::API.'faqs', $data)->assertCreated()->json('data');
        $this->getJson('/api/v1/content/faqs')->assertJsonPath('data.0.group', 'Tài khoản')->assertJsonPath('data.0.items.0.answer', 'Ở trang Tài khoản.');
        $this->patchJson(self::API.'faqs/'.$row['id'], [...$data, 'is_active' => false, 'expected_updated_at' => $row['updated_at']])->assertOk();
        $this->getJson('/api/v1/content/faqs')->assertJsonPath('data.0.group', 'Bán hàng');
        $this->deleteJson(self::API.'faqs/'.$row['id'])->assertNoContent();
        $this->assertSame(6, FaqItem::count());
    }

    public function test_passis_words_are_edited_and_unknown_placeholders_refused(): void
    {
        $all = $this->getJson(self::API.'assistant')->assertOk()->json('data');
        $this->assertCount(count(AssistantMessages::defaults()), $all['templates']);
        $row = collect($all['templates'])->firstWhere('code', 'product_dwell');
        $this->assertSame(['{tên}', '{giá}'], $row['placeholders']);
        $save = fn (array $change): TestResponse => $this->patchJson(self::API.'assistant/templates/'.$row['id'], [...['message' => $row['message'], 'replies' => $row['replies'], 'expected_updated_at' => $row['updated_at']], ...$change]);
        foreach (['Món {ten} hay đấy', 'Món {số mã} hay đấy', 'Món {tên hay đấy'] as $bad) {
            $save(['message' => $bad])->assertJsonValidationErrors('message');
        }
        $save(['replies' => array_fill(0, 4, $row['replies'][0])])->assertJsonValidationErrors('replies');
        $save(['replies' => [[...$row['replies'][0], 'to' => 'https://evil.example'], $row['replies'][1]]])->assertJsonValidationErrors('replies.0');
        $replies = $row['replies'];
        $replies[0]['label'] = 'So giá nhé';
        $save(['message' => 'Bạn thích {tên} chứ, giá {giá}?', 'replies' => $replies])->assertOk();
        $nudge = AssistantNudge::create(['user_id' => $this->admin->id, 'type' => 'product_dwell', 'payload' => ['name' => 'Xe đạp', 'price' => '1500000.00', 'slug' => 'xe']]);
        $shown = app(AssistantNudgeService::class)->present($nudge);
        $this->assertStringStartsWith('Bạn thích “Xe đạp” chứ, giá 1.500.000', $shown['message']);
        $this->assertSame('So giá nhé', $shown['replies'][0]['label']);
        $this->assertStringContainsString('“Xe đạp”', $shown['replies'][0]['question']);
        $save([])->assertConflict();
    }

    public function test_lines_are_added_to_a_situation_switched_and_removed_and_one_is_said_per_invitation(): void
    {
        $first = $this->line('greet_new');
        $this->assertSame(['/products?sort=newest', '/products?sort=price_asc', '/seller/shop'], array_column($first['replies'], 'to'));
        $add = fn (array $data): TestResponse => $this->postJson(self::API.'assistant/templates', ['set' => 'greet_new', 'message' => 'Xin chào, mình là Passi!', 'replies' => [], ...$data]);
        foreach (['hello.morning', 'greet_new#2', 'nope', 'custom_99', [], 5] as $set) {
            $add(['set' => $set])->assertJsonValidationErrors('set');
        }
        foreach ([['label' => 'Ra ngoài', 'to' => 'https://evil.example'], ['label' => 'Ra ngoài', 'to' => '//evil.example'], ['label' => 'Món', 'to' => '/products/:slug'],
            ['label' => 'Nhắc', 'remind' => true], ['label' => 'Hai việc', 'to' => '/products', 'ask' => 'Có gì mới?'], ['label' => 'Không làm gì']] as $bad) {
            $add(['replies' => [$bad]])->assertJsonValidationErrors('replies.0');
        }
        $add(['replies' => array_fill(0, 4, ['label' => 'Xem', 'to' => '/products'])])->assertJsonValidationErrors('replies');
        $add(['message' => 'Chào {tên}'])->assertJsonValidationErrors('message');
        $line = $add(['replies' => [['label' => 'Xem đấu giá', 'to' => '/auctions'], ['label' => 'Hỏi Passi', 'ask' => 'Có gì mới?', 'users' => true]]])
            ->assertCreated()->assertJsonPath('data.code', 'greet_new#2')->assertJsonPath('data.added', true)->json('data');
        $this->assertEquals([['label' => 'Xem đấu giá', 'to' => '/auctions'], ['ask' => 'Có gì mới?', 'label' => 'Hỏi Passi', 'users' => true]], AssistantTemplate::find($line['id'])->replies);
        $this->assertSame('greet_new#3', $add([])->assertCreated()->json('data.code'));

        $service = app(AssistantNudgeService::class);
        $say = fn (): array => $service->present(AssistantNudge::create(['guest_key' => 'g', 'type' => 'greet_new', 'payload' => ['first' => true]]));
        $switch = fn (array $row, bool $on): TestResponse => $this->patchJson(self::API.'assistant/templates/'.$row['id'], ['message' => $row['message'], 'replies' => $row['replies'], 'is_enabled' => $on, 'expected_updated_at' => $row['updated_at']]);
        $switch($first, false)->assertOk()->assertJsonPath('data.is_enabled', false);
        $third = $this->line('greet_new#3');
        $this->deleteJson(self::API.'assistant/templates/'.$third['id'])->assertNoContent();
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame('Xin chào, mình là Passi!', $say()['message']);
        }
        $this->assertSame([['label' => 'Xem đấu giá', 'to' => '/auctions']], $say()['replies'], 'a reply for signed-in people only is not shown to a guest');
        $switch($this->line('greet_new#2'), false)->assertJsonValidationErrors('is_enabled');
        $this->deleteJson(self::API.'assistant/templates/'.$line['id'])->assertJsonValidationErrors('is_enabled');
        $this->deleteJson(self::API.'assistant/templates/'.$first['id'])->assertConflict();
        $switch($this->line('greet_new'), true)->assertOk();
        $nudge = AssistantNudge::create(['guest_key' => 'g', 'type' => 'greet_new', 'payload' => ['first' => true]]);
        $this->assertSame($service->present($nudge), $service->present($nudge), 'an invitation keeps its line');
        $said = collect(range(1, 30))->map(fn (): string => $say()['message'])->unique()->sort()->values()->all();
        $this->assertSame([$first['message'], 'Xin chào, mình là Passi!'], $said);

        $one = $this->line('greet_new');
        $this->patchJson(self::API.'assistant/templates/'.$one['id'], ['message' => $one['message'], 'replies' => [['label' => 'Đấu giá', 'to' => '/auctions']], 'expected_updated_at' => $one['updated_at']])->assertOk();
        $this->assertEquals(['message' => $one['message'], 'replies' => [['label' => 'Đấu giá', 'to' => '/auctions']]], AssistantMessages::get('greet_new'));
        $this->assertSame(['content.created' => 2, 'content.deleted' => 1, 'content.updated' => 3], AuditLog::where('entity_type', 'assistant_templates')->get()->countBy('action')->sortKeys()->all());
    }

    public function test_an_administrator_creates_a_situation_that_passi_says_once_a_visit_to_the_people_chosen(): void
    {
        $this->travelTo(now()->setTimezone('Asia/Ho_Chi_Minh')->setTime(9, 0)->utc());
        $make = fn (array $data): TestResponse => $this->postJson(self::API.'assistant/situations', ['name' => 'Chào Tết', 'page' => 'HOME', 'delay_seconds' => 5, 'audience' => 'ALL', 'is_active' => true,
            'starts_at' => null, 'ends_at' => now()->addDay()->toISOString(), 'message' => '{lời chào} {khách}! Tết này sàn có nhiều quà.',
            'replies' => [['label' => 'Xem quà', 'to' => '/my-vouchers', 'users' => true], ['label' => 'Hỏi Passi', 'ask' => 'Tết có ưu đãi gì?']], ...$data]);
        $make(['message' => 'Món {tên} đây'])->assertJsonValidationErrors('message');
        $make(['delay_seconds' => 1])->assertJsonValidationErrors('delay_seconds');
        $make(['page' => 'CHECKOUT'])->assertJsonValidationErrors('page');
        $make(['replies' => [['label' => 'Món', 'to' => '/products/:slug']]])->assertJsonValidationErrors('replies.0');
        $situation = $make([])->assertCreated()->json('data');
        $code = 'custom_'.$situation['id'];
        $this->assertSame($code, $situation['code']);
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.passi', [['id' => $situation['id'], 'page' => 'HOME', 'delay_seconds' => 5, 'audience' => 'ALL']]);
        $all = $this->getJson(self::API.'assistant')->json('data');
        $this->assertSame(['{khách}', '{lời chào}'], collect($all['templates'])->firstWhere('code', $code)['placeholders']);
        $this->assertNotContains('custom', array_column($all['switches'], 'type'));
        $this->patchJson(self::API.'assistant/switches/custom', ['is_enabled' => false])->assertNotFound();

        $service = app(AssistantNudgeService::class);
        $ask = fn (?User $user, string $session): ?AssistantNudge => $service->fromClient($user, $user ? null : 'guest', $session, AssistantNudgeType::CUSTOM, ['situation' => (int) $situation['id']]);
        $guest = $service->present($ask(null, 'visit-1'));
        $this->assertSame('Chào buổi sáng bạn! Tết này sàn có nhiều quà.', $guest['message']);
        $this->assertSame([['label' => 'Hỏi Passi', 'question' => 'Tết có ưu đãi gì?']], $guest['replies']);
        $this->assertNull($ask(null, 'visit-1'), 'once a visit');
        $this->assertSame($situation['id'], $guest['situation']);
        $other = $make(['name' => 'Chào giỏ hàng', 'page' => 'CART', 'message' => 'Giỏ hàng của {khách} đây.', 'replies' => []])->assertCreated()->json('data');
        // Closing one situation rests it, not the others.
        AssistantNudge::where('guest_key', 'guest')->where('type', 'custom')->update(['dismissed_at' => now()]);
        $this->assertNull($ask(null, 'visit-2'));
        $this->assertNotNull($service->fromClient(null, 'guest', 'visit-2', AssistantNudgeType::CUSTOM, ['situation' => (int) $other['id']]));
        $this->postJson(self::API.'assistant/templates', ['set' => $code, 'message' => 'Năm mới vui nhé {khách}!', 'replies' => []])->assertCreated()->assertJsonPath('data.code', $code.'#2');

        $this->patchJson(self::API.'assistant/situations/'.$situation['id'], [...array_intersect_key($situation, array_flip(['name', 'page', 'delay_seconds', 'starts_at', 'ends_at', 'is_active'])),
            'audience' => 'USERS', 'expected_updated_at' => $situation['updated_at']])->assertOk()->assertJsonPath('data.audience', 'USERS');
        $this->assertNull($ask(null, 'visit-3'));
        $buyer = User::factory()->create(['name' => 'Lan']);
        $said = $service->present($ask($buyer, 'visit-3'));
        $this->assertContains($said['message'], ['Chào buổi sáng Lan! Tết này sàn có nhiều quà.', 'Năm mới vui nhé Lan!']);

        $this->travel(2)->days();
        $this->assertNull($ask($buyer, 'visit-4'));
        $this->getJson('/api/v1/content/site')->assertJsonPath('data.passi', []);
        $this->deleteJson(self::API.'assistant/situations/'.$situation['id'])->assertNoContent();
        $this->deleteJson(self::API.'assistant/situations/'.$other['id'])->assertNoContent();
        $this->assertSame(0, AssistantTemplate::where('code', 'like', 'custom%')->count());
        $this->assertSame([], $this->getJson(self::API.'assistant')->json('data.situations'));
    }

    public function test_every_set_of_words_fills_all_its_placeholders(): void
    {
        $this->assertSame([], array_diff(array_merge(...array_map(AssistantMessages::allowed(...), array_keys(AssistantMessages::defaults()))), AssistantMessages::PLACEHOLDERS));
        foreach (AssistantMessages::defaults() as $code => $set) {
            $this->assertEquals($set, AssistantMessages::get($code), $code);
            $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $set['message'], $code);
        }
    }

    public function test_an_invitation_type_can_be_turned_off_but_not_a_reminder(): void
    {
        $service = app(AssistantNudgeService::class);
        $user = User::factory()->create();
        $payload = ['slug' => 'x', 'name' => 'Xe', 'price' => '1.00', 'old_price' => '2.00'];
        $service->push($user->id, AssistantNudgeType::PRICE_DROP, $payload, 'one');
        $this->assertCount(1, $service->pending($user));
        $this->patchJson(self::API.'assistant/switches/price_drop', ['is_enabled' => false])->assertOk()->assertJsonPath('data.is_enabled', false);
        $this->assertCount(0, $service->pending($user));
        $this->assertNull($service->push($user->id, AssistantNudgeType::PRICE_DROP, $payload, 'two'));
        $this->assertFalse(collect($this->getJson(self::API.'assistant')->json('data.switches'))->firstWhere('type', 'price_drop')['is_enabled']);
        $this->patchJson(self::API.'assistant/switches/price_drop', ['is_enabled' => true])->assertOk();
        $this->assertNotNull($service->push($user->id, AssistantNudgeType::PRICE_DROP, $payload, 'three'));
        $this->patchJson(self::API.'assistant/switches/auction_reminder', ['is_enabled' => false])->assertNotFound();
        $this->patchJson(self::API.'assistant/switches/fee_due', ['is_enabled' => false])->assertNotFound();
        $this->assertSame(2, AuditLog::where('entity_type', 'assistant_switches')->count());
    }
}
