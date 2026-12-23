<?php

namespace App\Services;

use App\Enums\ServicePackageType;
use App\Enums\ShopStatus;
use App\Models\ListingBoost;
use App\Models\ServicePurchase;
use App\Models\Shop;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Doanh thu sàn: chỉ từ gói dịch vụ người bán mua qua ZaloPay (sàn không giữ hộ tiền đơn hàng).
 *
 * A purchase counts once it is PAID (a valid ZaloPay callback, or /v2/query answering paid), on the day ZaloPay confirmed
 * the money (Vietnam date); refunded purchases (REFUNDED) and sample data (payments marked
 * is_sample, the MAU_... purchases made without ZaloPay) are left out. DECIMAL sums from the database, BCMath here.
 */
class ServiceRevenue
{
    /** Báo cáo của một tháng (YYYY-MM): tổng, theo gói, theo ngày; kèm 12 tháng gần nhất. */
    public function report(string $month): array
    {
        $start = CarbonImmutable::parse($month.'-01', SellerReportRange::TIMEZONE)->startOfDay();
        $end = $start->addMonth();
        $rows = $this->paid($start, $end)->get();
        $sum = fn ($rows): string => $rows->reduce(fn (string $total, $row): string => bcadd($total, (string) $row->amount, 2), '0.00');
        $byDay = $rows->groupBy(fn ($row): string => $this->day($row->paid_at));
        $packages = $rows->groupBy(fn ($row): string => json_decode($row->snapshot, true)['code'])->map(function ($rows, $code) use ($sum): array {
            // The name as it was sold last; the money as it was paid each time.
            $snapshot = json_decode($rows->sortBy('id')->last()->snapshot, true);

            return ['code' => (string) $code, 'name' => $snapshot['name'], 'type' => $snapshot['type'], 'count' => $rows->count(), 'revenue' => $sum($rows)];
        })->sort(fn (array $a, array $b): int => bccomp($b['revenue'], $a['revenue'], 2) ?: strcmp($a['code'], $b['code']))->values()->all();
        // Every kind of package, even one not bought this month: bump, priority, highlight, Pro shop, auction credit.
        $byType = $rows->groupBy(fn ($row): string => json_decode($row->snapshot, true)['type']);
        $types = array_map(fn (ServicePackageType $type): array => ['type' => $type->value, 'count' => ($byType[$type->value] ?? collect())->count(), 'revenue' => $sum($byType[$type->value] ?? collect())], ServicePackageType::cases());
        $sellers = Shop::where('status', ShopStatus::ACTIVE)->count();
        $buyers = $rows->pluck('shop_id')->unique()->count();
        $bumped = ListingBoost::where('type', ServicePackageType::BUMP)
            ->whereHas('purchase', fn ($query) => $query->where('status', ServicePurchase::PAID)->whereDoesntHave('payment', fn ($payment) => $payment->where('is_sample', true)))
            ->where('created_at', '>=', $this->bound($start))->where('created_at', '<', $this->bound($end))->distinct()->count('product_id');

        return ['month' => $month, 'revenue' => $sum($rows), 'purchases' => $rows->count(), 'packages' => $packages, 'types' => $types,
            'days' => array_map(function (int $day) use ($start, $byDay, $sum): array {
                $date = $start->addDays($day)->toDateString();
                $rows = $byDay[$date] ?? collect();

                return ['period' => $date, 'revenue' => $sum($rows), 'count' => $rows->count()];
            }, range(0, (int) $start->daysInMonth - 1)),
            'months' => $this->months($start), 'bumped_listings' => $bumped, 'buyers' => $buyers, 'sellers' => $sellers,
            'buyer_share' => $sellers > 0 ? bcdiv(bcmul((string) min($buyers, $sellers), '100', 2), (string) $sellers, 1) : '0.0'];
    }

    /** Doanh thu 12 tháng, kết thúc ở tháng đang xem. */
    public function months(CarbonImmutable $last): array
    {
        $first = $last->startOfMonth()->subMonths(11);
        $rows = $this->paid($first, $last->startOfMonth()->addMonth())->get()->groupBy(fn ($row): string => substr($this->day($row->paid_at), 0, 7));

        return array_map(function (int $index) use ($first, $rows): array {
            $month = $first->addMonths($index)->format('Y-m');
            $paid = $rows[$month] ?? collect();

            return ['period' => $month, 'revenue' => $paid->reduce(fn (string $total, $row): string => bcadd($total, (string) $row->amount, 2), '0.00'), 'count' => $paid->count()];
        }, range(0, 11));
    }

    /** Số liệu cho trang tổng quan: tháng này và 12 tháng. */
    public function summary(): array
    {
        $months = $this->months(CarbonImmutable::now(SellerReportRange::TIMEZONE)->startOfDay());

        return ['service_revenue_month' => $months[11]['revenue'], 'service_purchases_month' => $months[11]['count'], 'service_revenue_series' => $months];
    }

    private function paid(CarbonImmutable $from, CarbonImmutable $to)
    {
        return DB::table('service_purchases')->join('service_payments', 'service_payments.id', '=', 'service_purchases.payment_id')->where('service_purchases.status', ServicePurchase::PAID)
            ->where('service_payments.is_sample', false)
            ->where('service_payments.paid_at', '>=', $this->bound($from))->where('service_payments.paid_at', '<', $this->bound($to))
            ->select('service_purchases.id', 'service_purchases.shop_id', 'service_purchases.amount', 'service_purchases.snapshot', 'service_payments.paid_at');
    }

    /** Mốc thời gian theo giờ lưu trong CSDL. */
    private function bound(CarbonImmutable $at): string
    {
        return $at->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s.u');
    }

    private function day(string $paidAt): string
    {
        return CarbonImmutable::parse($paidAt, config('app.timezone'))->setTimezone(SellerReportRange::TIMEZONE)->toDateString();
    }
}
