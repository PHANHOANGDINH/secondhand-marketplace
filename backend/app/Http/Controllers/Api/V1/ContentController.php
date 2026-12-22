<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\SiteContent;

/** API công khai: trang thông tin, câu hỏi thường gặp, dòng thông báo và banner (đọc từ cache). */
class ContentController extends Controller
{
    public function __construct(private SiteContent $content) {}

    /** Một trang thông tin; 404 khi không có hoặc đang ẩn. */
    public function page(string $slug): array
    {
        $page = $this->content->page($slug);
        abort_if($page === null, 404);

        return ['data' => $page];
    }

    /** Câu hỏi thường gặp theo nhóm. */
    public function faqs(): array
    {
        return ['data' => $this->content->faqs()];
    }

    /** Dòng thông báo và banner đang hiển thị. */
    public function site(): array
    {
        return ['data' => $this->content->site()];
    }
}
