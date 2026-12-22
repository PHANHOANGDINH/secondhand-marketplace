<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssistantNudgeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\AssistantSwitchRequest;
use App\Http\Requests\Domain\AssistantTemplateRequest;
use App\Http\Requests\Domain\ContentPageRequest;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\FaqItemRequest;
use App\Http\Requests\Domain\HomeBannerRequest;
use App\Http\Requests\Domain\RestoreContentPageRequest;
use App\Http\Requests\Domain\ServicePackageRequest;
use App\Http\Requests\Domain\SiteAnnouncementRequest;
use App\Models\AssistantSwitch;
use App\Models\AssistantTemplate;
use App\Models\ContentPage;
use App\Models\ContentPageRevision;
use App\Models\FaqItem;
use App\Models\HomeBanner;
use App\Models\ServicePackage;
use App\Models\SiteAnnouncement;
use App\Services\AssistantMessages;
use App\Services\SiteContent;
use App\Services\SquarePicture;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** API quản trị nội dung (/admin/content): gói dịch vụ, trang thông tin, banner, thông báo, câu hỏi, câu chữ Passi. */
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

    public function banners(DomainRequest $request): array
    {
        return ['data' => HomeBanner::orderBy('sort_order')->orderBy('id')->get()->map($this->banner(...))->all()];
    }

    public function storeBanner(HomeBannerRequest $request, SquarePicture $pictures): JsonResponse
    {
        return $this->created($this->banner($this->saveBanner($request, new HomeBanner, $pictures)));
    }

    public function updateBanner(HomeBannerRequest $request, HomeBanner $banner, SquarePicture $pictures): array
    {
        return ['data' => $this->banner($this->saveBanner($request, $banner, $pictures))];
    }

    public function destroyBanner(DomainRequest $request, HomeBanner $banner, SquarePicture $pictures): Response
    {
        $this->content->delete($request->user(), $banner);
        $pictures->discard($banner->image_path);

        return response()->noContent();
    }

    /** Ảnh mới được lưu trước; lưu CSDL hỏng thì xóa ảnh mới, lưu xong thì xóa ảnh cũ. */
    private function saveBanner(HomeBannerRequest $request, HomeBanner $banner, SquarePicture $pictures): HomeBanner
    {
        $data = $request->content();
        unset($data['image']);
        $old = $banner->image_path;
        $new = $request->file('image') ? $pictures->storeWide($request->file('image'), 'home-banners') : null;
        try {
            $saved = $this->content->save($request->user(), $banner, [...$data, ...($new ? ['image_path' => $new] : [])]);
        } catch (Throwable $exception) {
            $pictures->discard($new);
            throw $exception;
        }
        if ($new) {
            $pictures->discard($old);
        }

        return $saved;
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

    /** Câu chữ của Passi và công tắc từng loại lời mời (lời nhắc người dùng tự bấm không tắt được). */
    public function assistant(DomainRequest $request): array
    {
        $order = array_flip(array_keys(AssistantMessages::defaults()));

        return ['data' => [
            'templates' => AssistantTemplate::get()->filter(fn (AssistantTemplate $row): bool => isset($order[$row->code]))->sortBy(fn (AssistantTemplate $row): int => $order[$row->code])->map($this->template(...))->values()->all(),
            'switches' => collect(AssistantNudgeType::cases())->reject(fn (AssistantNudgeType $type): bool => $type->asked())->map(fn (AssistantNudgeType $type): array => ['type' => $type->value, 'is_enabled' => AssistantMessages::enabled($type)])->values()->all(),
        ]];
    }

    public function updateTemplate(AssistantTemplateRequest $request, AssistantTemplate $template): array
    {
        return ['data' => $this->template($this->content->save($request->user(), $template, $request->content()))];
    }

    public function updateSwitch(AssistantSwitchRequest $request, string $type): array
    {
        $nudge = AssistantNudgeType::tryFrom($type);
        abort_if($nudge === null || $nudge->asked(), 404);
        $saved = DB::transaction(function () use ($request, $nudge): Model {
            $row = AssistantSwitch::where('type', $nudge->value)->lockForUpdate()->first() ?? new AssistantSwitch(['type' => $nudge->value]);

            return $this->content->save($request->user(), $row, ['is_enabled' => $request->boolean('is_enabled'), ...($row->exists ? ['expected_updated_at' => $row->updated_at->toISOString()] : [])]);
        });

        return ['data' => ['type' => $nudge->value, 'is_enabled' => (bool) $saved->is_enabled]];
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

    private function banner(HomeBanner $row): array
    {
        return ['id' => (string) $row->id, 'title' => $row->title, 'image_url' => $row->imageUrl(), 'link' => $row->link, 'sort_order' => $row->sort_order, ...$this->schedule($row)];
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
        return ['id' => (string) $row->id, 'code' => $row->code, 'message' => $row->message, 'replies' => $row->replies, 'placeholders' => AssistantMessages::allowed($row->code), 'updated_at' => $row->updated_at->toISOString()];
    }
}
