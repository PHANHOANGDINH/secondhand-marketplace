<?php

namespace App\Enums;

/** Trạng thái báo cáo: chờ xử lý, đang xem xét, đã xử lý, không vi phạm. */
enum ReportStatus: string
{
    case Pending = 'PENDING';
    case InReview = 'IN_REVIEW';
    case Resolved = 'RESOLVED';
    case Dismissed = 'DISMISSED';

    /** Tên tiếng Việt của trạng thái. */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chờ xử lý',
            self::InReview => 'Đang xem xét',
            self::Resolved => 'Đã xử lý',
            self::Dismissed => 'Không vi phạm',
        };
    }
}
