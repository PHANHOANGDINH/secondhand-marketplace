<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssistantNudgeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\AssistantNudgeStatsRequest;
use App\Http\Requests\Domain\AssistantVisitorRequest;
use App\Http\Requests\Domain\DomainRequest;
use App\Http\Requests\Domain\MarkAssistantNudgeRequest;
use App\Http\Requests\Domain\StoreAssistantNudgeRequest;
use App\Models\AssistantNudge;
use App\Services\AssistantNudgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** API lời chào và gợi ý chủ động của Passi (người dùng và khách). */
class AssistantNudgeController extends Controller
{
    public function __construct(private AssistantNudgeService $nudges) {}

    /** Lời chào khi vào sàn; 204 khi đã chào phiên này hoặc không có gì để nói. */
    public function greeting(AssistantVisitorRequest $request): JsonResponse|Response
    {
        $user = $request->user('sanctum');
        $session = $request->sessionKey();
        $nudge = $session ? $this->nudges->greeting($user, $user ? null : $request->guestKey(), $session) : null;

        return $nudge ? response()->json(['data' => $this->nudges->present($nudge)], 201) : response()->noContent();
    }

    /** Các gợi ý phía máy chủ chưa hiển thị. */
    public function pending(DomainRequest $request): array
    {
        return ['data' => $this->nudges->pending($request->user())->map(fn (AssistantNudge $nudge): array => $this->nudges->present($nudge))->values()->all()];
    }

    /** Trình duyệt xin một gợi ý theo luật đơn giản; 204 khi không nên hiện. */
    public function store(StoreAssistantNudgeRequest $request): JsonResponse|Response
    {
        $user = $request->user('sanctum');
        $nudge = $this->nudges->fromClient($user, $user ? null : $request->guestKey(), $request->sessionKey(), AssistantNudgeType::from($request->validated('type')), $request->validated());

        return $nudge ? response()->json(['data' => $this->nudges->present($nudge)], 201) : response()->noContent();
    }

    /** Ghi đã thấy, đã bấm hoặc đã đóng (chỉ của chính mình: tài khoản hoặc khóa khách). */
    public function mark(MarkAssistantNudgeRequest $request, AssistantNudge $nudge): array
    {
        $user = $request->user('sanctum');
        $mine = $nudge->user_id !== null
            ? $user !== null && (int) $nudge->user_id === (int) $user->id
            : $request->guestKey() !== null && hash_equals((string) $nudge->guest_key, $request->guestKey());
        abort_unless($mine, 404);
        $nudge = $this->nudges->mark($nudge, $request->validated('event'));

        return ['data' => ['id' => (string) $nudge->id, 'shown_at' => $nudge->shown_at?->toISOString(), 'clicked_at' => $nudge->clicked_at?->toISOString(), 'dismissed_at' => $nudge->dismissed_at?->toISOString()]];
    }

    /** Quản trị: tỉ lệ bấm từng loại lời mời trong N ngày (mặc định 30). */
    public function stats(AssistantNudgeStatsRequest $request): array
    {
        $days = max(1, min(365, $request->integer('days', 30)));

        return ['data' => ['days' => $days, 'types' => AssistantNudgeService::stats($days)]];
    }
}
