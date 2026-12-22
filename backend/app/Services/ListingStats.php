<?php

namespace App\Services;

use App\Enums\ServicePackageType;
use App\Models\ListingBoost;
use App\Models\Product;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Lượt xem và lượt nhấp của tin đăng, cộng theo ngày.
 *
 * A view: the listing's page was opened. A click: its card was pressed in a list. Each counts once per visitor and
 * listing in 30 minutes, never for the seller. Only the totals of a day (Vietnam date) are kept, not who came: the
 * visitor is a hashed account or session id that lives in the cache for those 30 minutes.
 */
class ListingStats
{
    private const QUIET_MINUTES = 30;

    /** Ghi một lượt xem ('views') hoặc lượt nhấp ('clicks'). */
    public function record(Request $request, Product $product, string $kind): void
    {
        $user = $request->user('sanctum');
        if ($user && (int) Shop::withTrashed()->whereKey($product->shop_id)->value('owner_id') === $user->id) {
            return;
        }
        $visitor = $user ? 'user-'.$user->id : ($request->hasSession() ? $request->session()->getId() : null);
        if ($visitor === null || ! Cache::add('listing-stat:'.hash('sha256', $kind.'|'.$product->id.'|'.$visitor), 1, now()->addMinutes(self::QUIET_MINUTES))) {
            return;
        }
        DB::table('product_daily_stats')->upsert([['product_id' => $product->id, 'day' => self::today()->toDateString(), $kind => 1]], ['product_id', 'day'], [$kind => DB::raw($kind.' + 1')]);
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(SellerReportRange::TIMEZONE)->startOfDay();
    }

    /** Ngày đầu tiên có số liệu (trước đó không nói được gì). */
    public static function since(): ?CarbonImmutable
    {
        $day = DB::table('product_daily_stats')->min('day');

        return $day ? CarbonImmutable::parse($day, SellerReportRange::TIMEZONE) : null;
    }

    /**
     * Hiệu quả của từng dịch vụ: trung bình một ngày trong 7 ngày trước, và từ lúc chạy.
     *
     * A bump works for the days after it: 7 days are looked at. Null when no day of that period was counted.
     *
     * @param  Collection<int, ListingBoost>  $boosts
     * @return array<int, array{before: ?array, during: ?array}> by boost id
     */
    public function effects(Collection $boosts): array
    {
        $boosts = $boosts->filter(fn (ListingBoost $boost): bool => $boost->product_id !== null && $boost->starts_at->lte(now()));
        if ($boosts->isEmpty()) {
            return [];
        }
        $rows = DB::table('product_daily_stats')->whereIn('product_id', $boosts->pluck('product_id')->unique())->get()->groupBy('product_id');
        $since = self::since();

        return $boosts->mapWithKeys(function (ListingBoost $boost) use ($rows, $since): array {
            $start = $this->day($boost->starts_at);
            $end = $boost->type === ServicePackageType::BUMP ? $start->addDays(6) : $this->day($boost->ends_at);
            $days = $rows[$boost->product_id] ?? collect();

            return [$boost->id => ['before' => $this->average($days, $start->subDays(7), $start->subDay(), $since), 'during' => $this->average($days, $start, $end->min(self::today()), $since)]];
        })->all();
    }

    private function day(CarbonInterface $at): CarbonImmutable
    {
        return CarbonImmutable::instance($at)->setTimezone(SellerReportRange::TIMEZONE)->startOfDay();
    }

    /** @return array{views: float, clicks: float, days: int}|null */
    private function average(Collection $rows, CarbonImmutable $from, CarbonImmutable $to, ?CarbonImmutable $since): ?array
    {
        $from = $since ? $from->max($since) : $from;
        if ($since === null || $from->gt($to)) {
            return null;
        }
        $days = (int) $from->diffInDays($to) + 1;
        $rows = $rows->filter(fn ($row): bool => $row->day >= $from->toDateString() && $row->day <= $to->toDateString());

        return ['views' => round($rows->sum('views') / $days, 1), 'clicks' => round($rows->sum('clicks') / $days, 1), 'days' => $days];
    }

    /**
     * Báo cáo của Cửa hàng Pro: lượt xem, lượt nhấp từng tin trong N ngày, nhiều nhất trước.
     *
     * @return list<array{id: string, name: string, slug: string, status: string, views: int, clicks: int}>
     */
    public function report(Shop $shop, int $days): array
    {
        $from = self::today()->subDays($days - 1)->toDateString();

        return Product::where('shop_id', $shop->id)->leftJoin('product_daily_stats as stats', fn ($join) => $join->on('stats.product_id', '=', 'products.id')->where('stats.day', '>=', $from))
            ->groupBy('products.id', 'products.name', 'products.slug', 'products.status')
            ->selectRaw('products.id, products.name, products.slug, products.status, COALESCE(SUM(stats.views), 0) AS views, COALESCE(SUM(stats.clicks), 0) AS clicks')
            ->orderByDesc('views')->orderByDesc('clicks')->orderBy('products.id')->limit(200)->toBase()->get()
            ->map(fn ($row): array => ['id' => (string) $row->id, 'name' => $row->name, 'slug' => $row->slug, 'status' => $row->status, 'views' => (int) $row->views, 'clicks' => (int) $row->clicks])->all();
    }
}
