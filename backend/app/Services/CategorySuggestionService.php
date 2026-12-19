<?php

namespace App\Services;

use App\Events\NotificationCreated;
use App\Http\Resources\NotificationResource;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Danh mục "Khác": người bán ghi tên danh mục mong muốn, quản trị viên gom các tên giống nhau và xếp sản phẩm vào
 * danh mục có sẵn hoặc danh mục mới tạo từ tên đó.
 *
 * Products in the "Khác" root category carry the seller's suggested category name; elsewhere it is always null.
 */
class CategorySuggestionService
{
    public function __construct(private CategoryService $categories, private ProductLocks $locks, private AuditService $audit) {}

    /** Id của danh mục "Khác" (null nếu chưa có). */
    public static function otherId(): ?int
    {
        $id = Category::where('slug', config('marketplace.other_category_slug'))->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Tên đề xuất đã gọn khoảng trắng, tối đa 80 ký tự. */
    public static function clean(?string $text): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) $text)), 80, '');
    }

    /** Khóa gom nhóm: không phân biệt hoa thường. */
    public static function key(?string $text): string
    {
        return mb_strtolower(self::clean($text));
    }

    /**
     * Dữ liệu tin đăng sau khi áp quy tắc: món trong "Khác" phải có tên đề xuất, món ở danh mục khác thì không có.
     *
     * @param  array<string, mixed>  $data  validated product fields
     * @return array<string, mixed>
     */
    public static function apply(array $data, ?Product $current = null): array
    {
        $touched = array_key_exists('category_id', $data) || array_key_exists('category_suggestion', $data);
        $other = self::otherId();
        $categoryId = $data['category_id'] ?? $current?->category_id;
        if ($other === null || (int) $categoryId !== $other) {
            if ($touched) {
                $data['category_suggestion'] = null;
            }

            return $data;
        }
        $text = self::clean(array_key_exists('category_suggestion', $data) ? $data['category_suggestion'] : $current?->category_suggestion);
        if ($text === '') {
            throw ValidationException::withMessages(['category_suggestion' => ['Hãy ghi tên danh mục bạn muốn cho món này.']]);
        }
        $data['category_suggestion'] = $text;

        return $data;
    }

    /**
     * Các tên người bán đề xuất, gom theo tên (nhiều sản phẩm nhất trước), kèm số món "Khác" chưa ghi tên.
     *
     * @return array{other_category: ?array{id: string, name: string}, groups: list<array<string, mixed>>, unnamed: int}
     */
    public function pending(): array
    {
        $other = self::otherId();
        if ($other === null) {
            return ['other_category' => null, 'groups' => [], 'unnamed' => 0];
        }
        $rows = Product::where('category_id', $other)->orderBy('id')->get(['id', 'shop_id', 'name', 'slug', 'category_suggestion']);
        $groups = $rows->filter(fn (Product $p): bool => self::key($p->category_suggestion) !== '')
            ->groupBy(fn (Product $p): string => self::key($p->category_suggestion))
            ->map(fn (Collection $items, string $key): array => ['key' => $key,
                // The spelling most sellers used.
                'suggestion' => (string) $items->countBy(fn (Product $p): string => self::clean($p->category_suggestion))->sortDesc()->keys()->first(),
                'count' => $items->count(),
                'products' => $items->take(5)->map(fn (Product $p): array => ['id' => (string) $p->id, 'name' => $p->name, 'slug' => $p->slug])->values()->all()])
            ->sortByDesc('count')->values()->all();

        return ['other_category' => ['id' => (string) $other, 'name' => (string) Category::whereKey($other)->value('name')], 'groups' => $groups,
            'unnamed' => $rows->filter(fn (Product $p): bool => self::key($p->category_suggestion) === '')->count()];
    }

    /**
     * Xếp mọi sản phẩm "Khác" mang tên đề xuất này vào một danh mục có sẵn hoặc một danh mục mới tạo từ tên.
     *
     * Locks user, then categories (CategoryService::save locks the tree), then the products, as elsewhere.
     *
     * @param  array{category_id?: int|string|null, name?: ?string, parent_id?: int|string|null, reason: string}  $data
     * @return array{category: Category, moved: int}
     */
    public function place(User $user, string $key, array $data): array
    {
        $notices = [];
        $result = DB::transaction(function () use ($user, $key, $data, &$notices): array {
            $actor = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('create', Category::class);
            $other = self::otherId();
            abort_if($other === null, 404);
            if (filled($data['name'] ?? null)) {
                $target = $this->categories->save($actor, null, ['name' => self::clean($data['name']), 'parent_id' => $data['parent_id'] ?? null, 'reason' => $data['reason']]);
            } else {
                $target = Category::whereKey($data['category_id'] ?? 0)->lockForUpdate()->firstOrFail();
                $this->locks->validateCategory($target->id);
            }
            if ((int) $target->id === $other) {
                throw ValidationException::withMessages(['category_id' => ['Chọn một danh mục khác "Khác".']]);
            }
            $products = Product::where('category_id', $other)->whereNotNull('category_suggestion')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (Product $p): bool => self::key($p->category_suggestion) === self::key($key))->values();
            abort_if($products->isEmpty(), 409, 'Các sản phẩm mang tên đề xuất này đã được xếp. Vui lòng tải lại.');
            foreach ($products as $product) {
                $from = $product->status->value;
                $product->forceFill(['category_id' => $target->id, 'category_suggestion' => null])->save();
                $this->audit->record($actor, 'products', $product->id, 'product.category_placed', $from, $product->status->value,
                    "Xếp vào danh mục \"{$target->name}\" (đề xuất \"{$key}\"). ".$data['reason']);
                $notices[] = [$product, $target];
            }

            return ['category' => $target, 'moved' => $products->count()];
        }, 3);
        // Sellers hear where their item went, once the move is saved.
        foreach ($notices as [$product, $target]) {
            $this->notifyOwner($product, $target);
        }

        return $result;
    }

    private function notifyOwner(Product $product, Category $target): void
    {
        $owner = User::find($product->shop?->owner_id);
        if (! $owner) {
            return;
        }
        $type = 'PRODUCT_CATEGORY_PLACED';
        $message = "Sản phẩm \"{$product->name}\" đã được xếp vào danh mục \"{$target->name}\".";
        $row = $owner->notifications()->firstOrCreate(['dedup_key' => hash('sha256', 'category-placed|'.$product->id.'|'.$target->id)],
            ['id' => (string) Str::uuid(), 'type' => $type, 'data' => ['type' => $type, 'message' => $message, 'target_route' => "/seller/products/{$product->id}/edit"]]);
        if ($row->wasRecentlyCreated) {
            event(new NotificationCreated($owner->id, (new NotificationResource($row))->resolve()));
        }
    }
}
