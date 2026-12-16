<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssistantNudgeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\MarkAssistantNudgeRequest;
use App\Http\Requests\Domain\StoreAssistantNudgeRequest;
use App\Models\AssistantNudge;
use App\Services\AssistantNudgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** API gợi ý chủ động của Passi. */
class AssistantNudgeController extends Controller
{
    public function __construct(private AssistantNudgeService $nudges) {}

    /** Các gợi ý phía máy chủ chưa hiển thị. */
    public function pending(DomainRequest $request): array
    {
        return ['data' => $this->nudges->pending($request->user())->map(fn (AssistantNudge $nudge): array => $this->nudges->present($nudge))->values()->all()];
    }

    /** Trình duyệt xin một gợi ý theo luật đơn giản; 204 khi không nên hiện. */
    public function store(StoreAssistantNudgeRequest $request): JsonResponse|Response
    {
        $nudge = $this->nudges->fromClient($request->user(), AssistantNudgeType::from($request->validated('type')), $request->validated());

        return $nudge ? response()->json(['data' => $this->nudges->present($nudge)], 201) : response()->noContent();
    }

    /** Ghi đã thấy, đã bấm hoặc đã đóng. */
    public function mark(MarkAssistantNudgeRequest $request, AssistantNudge $nudge): array
    {
        abort_unless((int) $nudge->user_id === (int) $request->user()->id, 404);
        $nudge = $this->nudges->mark($nudge, $request->validated('event'));

        return ['data' => ['id' => (string) $nudge->id, 'shown_at' => $nudge->shown_at?->toISOString(), 'clicked_at' => $nudge->clicked_at?->toISOString(), 'dismissed_at' => $nudge->dismissed_at?->toISOString()]];
    }
}
