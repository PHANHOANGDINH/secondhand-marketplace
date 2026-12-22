<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssistantNudgeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\AssistantSituationRequest;
use App\Http\Requests\Domain\AssistantSwitchRequest;
use App\Http\Requests\Domain\AssistantTemplateRequest;
use App\Http\Requests\Domain\ContentPageRequest;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\FaqItemRequest;
use App\Http\Requests\Domain\HomeSlideRequest;
use App\Http\Requests\Domain\RestoreContentPageRequest;
use App\Http\Requests\Domain\ServicePackageRequest;
use App\Http\Requests\Domain\SiteAnnouncementRequest;
use App\Models\AssistantSituation;
use App\Models\AssistantSwitch;
use App\Models\AssistantTemplate;
use App\Models\ContentPage;
use App\Models\ContentPageRevision;
use App\Models\FaqItem;
use App\Models\HomeSlide;
use App\Models\ServicePackage;
use App\Models\SiteAnnouncement;
use App\Services\AssistantMessages;
use App\Services\SiteContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** API quản trị nội dung (/admin/content): gói dịch vụ, trang thông tin, slide trang chủ, thông báo, câu hỏi, câu chữ Passi. */
class AdminContentController extends Controller
{
    public function __construct(private SiteContent $content) {}

    public function packages(DomainRequest $request): array
    {
        return ['data' => ServicePackage::orderBy('sort_order')->orderBy('id')->get()->map($this->package(...))->all()];
    }

    public function storePackage(ServicePackageRequest $request): JsonResponse
    {
        $data = $request->content();

        return $this->created($this->package($this->content->save($request->user(), new ServicePackage(['code' => $data['type'].'_'.Str::upper(Str::random(8))]), $data)));
    }

    /** Đổi giá hoặc quyền lợi chỉ áp dụng cho lượt mua sau: lượt đã mua giữ bản chụp lúc mua. */
    public function updatePackage(ServicePackageRequest $request, ServicePackage $package): array
    {
        return ['data' => $this->package($this->content->save($request->user(), $package, $request->content()))];
    }

    public function pages(DomainRequest $request): array
    {
        return ['data' => ContentPage::with('editor:id,name')->orderBy('id')->get()->map($this->page(...))->all()];
    }

    /** Các phiên bản đã lưu của một trang, mới nhất trước. */
    public function revisions(DomainRequest $request, ContentPage $page): array
    {
        return ['data' => $page->revisions()->with('editor:id,name')->latest('id')->limit(50)->get()->map(fn (ContentPageRevision $row): array => ['id' => (string) $row->id, 'title' => $row->title, 'body' => $row->body, 'edited_by' => $row->editor?->name, 'created_at' => $row->created_at->toISOString()])->all()];
    }

    public function updatePage(ContentPageRequest $request, ContentPage $page): array
    {
        return ['data' => $this->page($this->content->savePage($request->user(), $page, $request->content()))];
    }

    public function restorePage(RestoreContentPageRequest $request, ContentPage $page): array
    {
        return ['data' => $this->page($this->content->restorePage($request->user(), $page, (int) $request->validated('revision_id'), $request->validated('expected_updated_at')))];
    }

    public function slides(DomainRequest $request): array
    {
        return ['data' => HomeSlide::orderBy('sort_order')->orderBy('id')->get()->map($this->slide(...))->all()];
    }

    public function storeSlide(HomeSlideRequest $request): JsonResponse
    {
        return $this->created($this->slide($this->content->save($request->user(), new HomeSlide, $request->content())));
    }

    public function updateSlide(HomeSlideRequest $request, HomeSlide $slide): array
    {
        return ['data' => $this->slide($this->content->save($request->user(), $slide, $request->content()))];
    }

    public function destroySlide(DomainRequest $request, HomeSlide $slide): Response
    {
        $this->content->delete($request->user(), $slide);

        return response()->noContent();
    }

    public function announcements(DomainRequest $request): array
    {
        return ['data' => SiteAnnouncement::orderByDesc('priority')->latest('id')->limit(100)->get()->map($this->announcement(...))->all()];
    }

    public function storeAnnouncement(SiteAnnouncementRequest $request): JsonResponse
    {
        return $this->created($this->announcement($this->content->save($request->user(), new SiteAnnouncement, $request->content())));
    }

    public function updateAnnouncement(SiteAnnouncementRequest $request, SiteAnnouncement $announcement): array
    {
        return ['data' => $this->announcement($this->content->save($request->user(), $announcement, $request->content()))];
    }

    public function destroyAnnouncement(DomainRequest $request, SiteAnnouncement $announcement): Response
    {
        $this->content->delete($request->user(), $announcement);

        return response()->noContent();
    }

    public function faqs(DomainRequest $request): array
    {
        return ['data' => FaqItem::orderBy('sort_order')->orderBy('id')->get()->map($this->faq(...))->all()];
    }

    public function storeFaq(FaqItemRequest $request): JsonResponse
    {
        return $this->created($this->faq($this->content->save($request->user(), new FaqItem, $request->content())));
    }

    public function updateFaq(FaqItemRequest $request, FaqItem $faq): array
    {
        return ['data' => $this->faq($this->content->save($request->user(), $faq, $request->content()))];
    }

    public function destroyFaq(DomainRequest $request, FaqItem $faq): Response
    {
        $this->content->delete($request->user(), $faq);

        return response()->noContent();
    }

    /**
     * Câu chữ của Passi (mọi câu, theo thứ tự tình huống), công tắc từng loại lời mời và các tình huống quản trị viên tạo.
     *
     * Reminders people asked for ("Nhắc tôi") have no switch; situations an administrator created have their own.
     */
    public function assistant(DomainRequest $request): array
    {
        $order = array_flip(array_keys(AssistantMessages::defaults()));
        $rank = fn (AssistantTemplate $row): array => [$order[$row->set()] ?? PHP_INT_MAX, (int) $row->assistant_situation_id, $row->added() ? 1 : 0, (int) $row->id];

        return ['data' => [
            'templates' => AssistantTemplate::get()->filter(fn (AssistantTemplate $row): bool => isset($order[$row->set()]) || AssistantMessages::custom($row->code))
                ->sort(fn (AssistantTemplate $a, AssistantTemplate $b): int => $rank($a) <=> $rank($b))->map($this->template(...))->values()->all(),
            'switches' => collect(AssistantNudgeType::cases())->reject(fn (AssistantNudgeType $type): bool => $type->asked() || $type === AssistantNudgeType::CUSTOM)
                ->map(fn (AssistantNudgeType $type): array => ['type' => $type->value, 'is_enabled' => AssistantMessages::enabled($type)])->values()->all(),
            'situations' => AssistantSituation::orderBy('id')->get()->map($this->situation(...))->all(),
        ]];
    }

    /** Thêm một câu vào tình huống (mã "tình_huống#n"). */
    public function storeTemplate(AssistantTemplateRequest $request): JsonResponse
    {
        $set = $request->code();
        $row = DB::transaction(function () use ($request, $set): Model {
            $this->lockSet($set);
            $first = AssistantTemplate::where('code', $set)->firstOrFail();
            $last = AssistantTemplate::where('code', 'like', self::like($set).'#%')->pluck('code')->map(fn (string $code): int => (int) explode('#', $code, 2)[1])->max() ?? 1;

            return $this->content->save($request->user(), new AssistantTemplate(['code' => $set.'#'.($last + 1), 'assistant_situation_id' => $first->assistant_situation_id, 'is_enabled' => true]), $request->content());
        });

        return $this->created($this->template($row));
    }

    public function updateTemplate(AssistantTemplateRequest $request, AssistantTemplate $template): array
    {
        $row = DB::transaction(function () use ($request, $template): Model {
            $this->lockSet($template->set());

            return $this->content->save($request->user(), $template, $request->content(), fn () => $this->keepOneOn($template->set()));
        });

        return ['data' => $this->template($row)];
    }

    /** Xóa một câu quản trị viên đã thêm; câu đầu tiên của tình huống chỉ tắt được. */
    public function destroyTemplate(DomainRequest $request, AssistantTemplate $template): Response
    {
        abort_unless($template->added(), 409, 'Câu đầu tiên của tình huống không xóa được, bạn có thể tắt nó.');
        DB::transaction(function () use ($request, $template): void {
            $this->lockSet($template->set());
            $this->content->delete($request->user(), $template);
            $this->keepOneOn($template->set());
        });

        return response()->noContent();
    }

    public function updateSwitch(AssistantSwitchRequest $request, string $type): array
    {
        $nudge = AssistantNudgeType::tryFrom($type);
        abort_if($nudge === null || $nudge->asked() || $nudge === AssistantNudgeType::CUSTOM, 404);
        $saved = DB::transaction(function () use ($request, $nudge): Model {
            $row = AssistantSwitch::where('type', $nudge->value)->lockForUpdate()->first() ?? new AssistantSwitch(['type' => $nudge->value]);

            return $this->content->save($request->user(), $row, ['is_enabled' => $request->boolean('is_enabled'), ...($row->exists ? ['expected_updated_at' => $row->updated_at->toISOString()] : [])]);
        });

        return ['data' => ['type' => $nudge->value, 'is_enabled' => (bool) $saved->is_enabled]];
    }

    /** Tạo tình huống mới cùng câu đầu tiên của nó. */
    public function storeSituation(AssistantSituationRequest $request): JsonResponse
    {
        $situation = DB::transaction(function () use ($request): Model {
            $situation = $this->content->save($request->user(), new AssistantSituation, $request->content());
            $this->content->save($request->user(), new AssistantTemplate(['code' => $situation->code(), 'assistant_situation_id' => $situation->id]), $request->line());

            return $situation;
        });

        return $this->created($this->situation($situation));
    }

    public function updateSituation(AssistantSituationRequest $request, AssistantSituation $situation): array
    {
        return ['data' => $this->situation($this->content->save($request->user(), $situation, $request->content()))];
    }

    /** Xóa tình huống và các câu của nó. */
    public function destroySituation(DomainRequest $request, AssistantSituation $situation): Response
    {
        $this->content->delete($request->user(), $situation);

        return response()->noContent();
    }

    /**
     * Khóa câu đầu tiên của tình huống: mọi thay đổi câu trong cùng tình huống đi lần lượt.
     *
     * A situation an administrator made is locked before its first line, in the order deleting it takes (situation,
     * then its lines), so adding a line while it is deleted waits instead of deadlocking.
     */
    private function lockSet(string $set): void
    {
        if (AssistantMessages::custom($set)) {
            AssistantSituation::whereKey((int) substr($set, 7))->lockForUpdate()->first();
        }
        AssistantTemplate::where('code', $set)->lockForUpdate()->first();
    }

    /** Tình huống phải còn ít nhất một câu đang bật. */
    private function keepOneOn(string $set): void
    {
        $on = AssistantTemplate::where(fn ($q) => $q->where('code', $set)->orWhere('code', 'like', self::like($set).'#%'))->where('is_enabled', true)->exists();
        if (! $on) {
            throw ValidationException::withMessages(['is_enabled' => 'Tình huống cần ít nhất một câu đang bật.']);
        }
    }

    private static function like(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function created(array $data): JsonResponse
    {
        return response()->json(['data' => $data], 201);
    }

    private function package(ServicePackage $row): array
    {
        return ['id' => (string) $row->id, 'code' => $row->code, 'name' => $row->name, 'type' => $row->type->value, 'price' => bcadd((string) $row->price, '0', 2), 'duration_days' => $row->duration_days, 'bump_count' => $row->bump_count,
            'free_bumps_per_month' => $row->free_bumps_per_month, 'benefits' => $row->benefits, 'is_active' => $row->is_active, 'sort_order' => $row->sort_order, 'updated_at' => $row->updated_at?->toISOString()];
    }

    private function page(ContentPage $row): array
    {
        return ['id' => (string) $row->id, 'slug' => $row->slug, 'title' => $row->title, 'body' => $row->body, 'is_published' => $row->is_published, 'updated_by' => $row->editor?->name, 'updated_at' => $row->updated_at->toISOString()];
    }

    private function slide(HomeSlide $row): array
    {
        return ['id' => (string) $row->id, 'eyebrow' => $row->eyebrow, 'title' => $row->title, 'text' => $row->text, 'icon' => $row->icon, 'tone' => $row->tone,
            'points' => $row->points, 'cta' => $row->cta, 'link' => $row->link, 'sort_order' => $row->sort_order, ...$this->schedule($row)];
    }

    private function announcement(SiteAnnouncement $row): array
    {
        return ['id' => (string) $row->id, 'message' => $row->message, 'link' => $row->link, 'priority' => $row->priority, ...$this->schedule($row)];
    }

    private function schedule(Model $row): array
    {
        return ['starts_at' => $row->starts_at?->toISOString(), 'ends_at' => $row->ends_at?->toISOString(), 'is_active' => $row->is_active, 'updated_at' => $row->updated_at->toISOString()];
    }

    private function faq(FaqItem $row): array
    {
        return ['id' => (string) $row->id, 'group_name' => $row->group_name, 'question' => $row->question, 'answer' => $row->answer, 'sort_order' => $row->sort_order, 'is_active' => $row->is_active, 'updated_at' => $row->updated_at->toISOString()];
    }

    private function template(AssistantTemplate $row): array
    {
        $part = AssistantMessages::part($row->code);
        $replies = AssistantMessages::line($row->code)['replies'] ?? [];

        return ['id' => (string) $row->id, 'code' => $row->code, 'set' => $row->set(), 'situation_id' => $row->assistant_situation_id ? (string) $row->assistant_situation_id : null,
            'added' => $row->added(), 'part' => $part, 'is_enabled' => (bool) $row->is_enabled, 'message' => $row->message,
            'replies' => $part ? AssistantMessages::editable($replies) : array_map(fn (array $reply): array => array_intersect_key($reply, ['label' => 1, 'to' => 1, 'ask' => 1, 'remind' => 1, 'users' => 1]), $replies),
            'placeholders' => AssistantMessages::allowed($row->code), 'path_tokens' => AssistantMessages::pathTokens($row->code), 'can_remind' => AssistantMessages::canRemind($row->code),
            'updated_at' => $row->updated_at->toISOString()];
    }

    private function situation(AssistantSituation $row): array
    {
        return ['id' => (string) $row->id, 'code' => $row->code(), 'name' => $row->name, 'page' => $row->page, 'delay_seconds' => $row->delay_seconds, 'audience' => $row->audience, ...$this->schedule($row)];
    }
}
