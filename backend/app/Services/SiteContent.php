<?php

namespace App\Services;

use App\Models\AssistantSituation;
use App\Models\ContentPage;
use App\Models\FaqItem;
use App\Models\HomeSlide;
use App\Models\SiteAnnouncement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Nội dung trang web do quản trị viên sửa: trang thông tin, banner, dòng thông báo, câu hỏi thường gặp.
 *
 * Visitors read it from the cache; every save clears it after the commit, so an edit shows at once. Whether a banner or
 * an announcement is within its dates is decided when it is read, never cached. Page HTML is cleaned when it is saved
 * (ContentHtml). A save names the version it was made from (expected_updated_at, 409 when someone else saved first) and
 * writes what changed to the audit log.
 */
class SiteContent
{
    public function __construct(private ContentHtml $html, private AuditService $audit) {}

    /** Trang thông tin đang hiển thị; null khi không có hoặc đang ẩn. */
    public function page(string $slug): ?array
    {
        $pages = Cache::rememberForever('content.pages', fn (): array => ContentPage::where('is_published', true)->get()
            ->mapWithKeys(fn (ContentPage $page): array => [$page->slug => ['slug' => $page->slug, 'title' => $page->title, 'body' => $page->body, 'updated_at' => $page->updated_at->toISOString()]])->all());

        return $pages[$slug] ?? null;
    }

    /** Câu hỏi thường gặp theo nhóm, nhóm theo thứ tự của câu đầu tiên. */
    public function faqs(): array
    {
        return Cache::rememberForever('content.faqs', fn (): array => FaqItem::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->groupBy('group_name')
            ->map(fn ($rows, $group): array => ['group' => (string) $group, 'items' => $rows->map(fn (FaqItem $row): array => ['id' => (string) $row->id, 'question' => $row->question, 'answer' => $row->answer])->values()->all()])->values()->all());
    }

    /** Dòng thông báo (một dòng: mức ưu tiên cao nhất, cùng mức thì mới nhất), slide trang chủ và tình huống Passi đang trong thời gian hiển thị. */
    public function site(): array
    {
        $rows = Cache::rememberForever('content.site', fn (): array => [
            'announcements' => SiteAnnouncement::where('is_active', true)->orderByDesc('priority')->latest('id')->get()->map(fn (SiteAnnouncement $row): array => ['id' => (string) $row->id, 'message' => $row->message, 'link' => $row->link, ...self::dates($row)])->all(),
            'slides' => HomeSlide::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->map(fn (HomeSlide $row): array => ['id' => (string) $row->id, 'eyebrow' => $row->eyebrow, 'title' => $row->title,
                'text' => $row->text, 'icon' => $row->icon, 'tone' => $row->tone, 'points' => $row->points, 'cta' => $row->cta, 'link' => $row->link, ...self::dates($row)])->all(),
            'situations' => AssistantSituation::where('is_active', true)->orderBy('id')->get()->map(fn (AssistantSituation $row): array => ['id' => (string) $row->id, 'page' => $row->page, 'delay_seconds' => $row->delay_seconds, 'audience' => $row->audience, ...self::dates($row)])->all(),
        ]);
        $now = now()->toISOString();
        $running = fn (array $row): bool => ($row['starts_at'] === null || $row['starts_at'] <= $now) && ($row['ends_at'] === null || $row['ends_at'] > $now);
        $public = fn (array $row): array => array_diff_key($row, ['starts_at' => 1, 'ends_at' => 1]);
        $announcement = collect($rows['announcements'])->first($running);

        // Passi's situations made by administrators: the browser waits on the page, the server checks again when asked.
        return ['announcement' => $announcement ? $public($announcement) : null, 'slides' => collect($rows['slides'] ?? [])->filter($running)->map($public)->values()->all(),
            'passi' => collect($rows['situations'] ?? [])->filter($running)->map($public)->values()->all()];
    }

    private static function dates(Model $row): array
    {
        return ['starts_at' => $row->starts_at?->toISOString(), 'ends_at' => $row->ends_at?->toISOString()];
    }

    /** Lưu trang thông tin; mỗi lần đổi tiêu đề hoặc nội dung giữ một phiên bản. */
    public function savePage(User $admin, ContentPage $page, array $data, ?string $note = null): ContentPage
    {
        $data['body'] = $this->html->clean($data['body']);

        return $this->save($admin, $page, $data, function (ContentPage $page) use ($admin): void {
            if ($page->wasChanged(['title', 'body'])) {
                $page->revisions()->create(['title' => $page->title, 'body' => $page->body, 'edited_by' => $admin->id, 'created_at' => now()]);
            }
        }, $note);
    }

    /** Khôi phục một phiên bản cũ: nội dung cũ được lưu thành phiên bản mới nhất, không xóa phiên bản nào. */
    public function restorePage(User $admin, ContentPage $page, int $revisionId, string $expected): ContentPage
    {
        $revision = $page->revisions()->findOrFail($revisionId);

        return $this->savePage($admin, $page, ['title' => $revision->title, 'body' => $revision->body, 'expected_updated_at' => $expected], 'restored revision '.$revision->id);
    }

    /**
     * Tạo hoặc sửa một dòng nội dung.
     *
     * `$data` may carry expected_updated_at (required by the requests for an existing row). `$after` runs in the same
     * transaction. The audit row names the fields that changed.
     */
    public function save(User $admin, Model $row, array $data, ?\Closure $after = null, ?string $note = null): Model
    {
        $expected = $data['expected_updated_at'] ?? null;
        unset($data['expected_updated_at']);

        return DB::transaction(function () use ($admin, $row, $data, $expected, $after, $note): Model {
            $new = ! $row->exists;
            $locked = $new ? $row : $row->newQuery()->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($new || $expected === $locked->updated_at?->toISOString(), 409, 'Nội dung này vừa được người khác sửa. Vui lòng tải lại.');
            $locked->fill($data);
            $changed = array_keys($locked->getDirty());
            if ($changed === []) {
                return $locked;
            }
            $before = $new ? [] : array_intersect_key($locked->getRawOriginal(), array_flip($changed));
            if ($locked->isFillable('updated_by')) {
                $locked->updated_by = $admin->id;
            }
            $locked->save();
            if ($after) {
                $after($locked);
            }
            $this->audit->record($admin, $locked->getTable(), $locked->getKey(), $new ? 'content.created' : 'content.updated', null, null, self::describe($locked, $changed, $before, $note));
            self::refresh();

            return $locked;
        }, 3);
    }

    /** Xóa một dòng nội dung (banner, thông báo, câu hỏi). */
    public function delete(User $admin, Model $row): void
    {
        DB::transaction(function () use ($admin, $row): void {
            $locked = $row->newQuery()->whereKey($row->getKey())->lockForUpdate()->firstOrFail();
            $locked->delete();
            $this->audit->record($admin, $locked->getTable(), $locked->getKey(), 'content.deleted', null, null, mb_substr((string) ($locked->title ?? $locked->message ?? $locked->question ?? $locked->name), 0, 200));
            self::refresh();
        }, 3);
    }

    /** Đổi gì, từ gì sang gì (giá trị dài được cắt ngắn; nội dung trang có bản đầy đủ trong các phiên bản). */
    private static function describe(Model $row, array $changed, array $before, ?string $note): string
    {
        $short = fn (mixed $value): string => mb_strimwidth(str_replace("\n", ' ', is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE)), 0, 60, '…');
        $parts = array_map(fn (string $field): string => $before === [] ? $field.': "'.$short($row->getAttributes()[$field] ?? null).'"' : $field.': "'.$short($before[$field] ?? null).'" → "'.$short($row->getAttributes()[$field] ?? null).'"', $changed);

        return mb_strimwidth(implode('; ', array_filter([$note, ...$parts])), 0, 900, '…');
    }

    /** Xóa cache nội dung sau khi giao dịch lưu xong. */
    public static function refresh(): void
    {
        DB::afterCommit(function (): void {
            foreach (['content.pages', 'content.faqs', 'content.site', AssistantMessages::CACHE] as $key) {
                Cache::forget($key);
            }
        });
    }
}
