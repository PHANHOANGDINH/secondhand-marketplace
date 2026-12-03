<?php

namespace App\Enums;

/** Trạng thái phiên đấu giá: sắp diễn ra, đang diễn ra, đã kết thúc, đã hủy. */
enum AuctionStatus: string
{
    case SCHEDULED = 'SCHEDULED';
    case LIVE = 'LIVE';
    case ENDED = 'ENDED';
    case CANCELLED = 'CANCELLED';
}
