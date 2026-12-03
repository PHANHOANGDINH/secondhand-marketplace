<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/** Khoảng ngày của báo cáo, tính theo giờ Việt Nam. */
final readonly class SellerReportRange
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to) {}

    /** Tạo khoảng ngày từ bộ lọc; mặc định 30 ngày gần nhất. */
    public static function fromFilters(array $filters): self
    {
        $today = CarbonImmutable::instance(now())->setTimezone(self::TIMEZONE)->startOfDay();
        $to = isset($filters['to']) ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['to'], self::TIMEZONE) : $today;
        $from = isset($filters['from']) ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['from'], self::TIMEZONE) : $to->subDays(29);

        return new self($from, $to);
    }

    /** Thời điểm bắt đầu theo giờ UTC. */
    public function startUtc(): string
    {
        return $this->from->setTimezone('UTC')->format('Y-m-d H:i:s');
    }

    /** Thời điểm kết thúc theo giờ UTC (không bao gồm). */
    public function endUtc(): string
    {
        return $this->to->addDay()->setTimezone('UTC')->format('Y-m-d H:i:s');
    }

    /** Dữ liệu khoảng ngày trả về API. */
    public function toArray(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString(), 'timezone' => self::TIMEZONE];
    }
}
