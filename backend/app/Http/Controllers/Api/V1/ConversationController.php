<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Domain;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\MessageAttachment;
use App\Services\MessagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** API tin nhắn. */
class ConversationController extends Controller
{
    public function __construct(private MessagingService $service) {}

    /** Danh sách hội thoại. */
    public function index(Domain\ConversationListRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('create', Conversation::class);
        $conversations = $this->service->forUser($request->user())->orderByRaw('COALESCE(last_message_at, created_at) DESC')->orderByDesc('id')
            ->paginate($request->integer('per_page', 20))->withQueryString();
        $this->service->productContexts($conversations->getCollection());

        return ConversationResource::collection($conversations)->additional(['unread_total' => $this->service->unreadTotal($request->user())]);
    }

    /** Mở hội thoại mới. */
    public function store(Domain\StartConversationRequest $request): JsonResponse
    {
        $conversation = $this->service->start($request->user(), $request->validated());
        $resource = $this->service->forUser($request->user())->whereKey($conversation->id)->firstOrFail();
        $this->service->productContexts(collect([$resource]));

        return (new ConversationResource($resource))->response()->setStatusCode($conversation->wasRecentlyCreated ? 201 : 200);
    }

    /** Các tin nhắn của hội thoại. */
    public function messages(Domain\MessageListRequest $request, Conversation $conversation): AnonymousResourceCollection
    {
        Gate::authorize('view', $conversation);
        $query = $conversation->messages();
        if ($request->has('before_id')) {
            $query->where('id', '<', $request->integer('before_id'));
        }
        if ($request->has('after_id')) {
            $query->where('id', '>', $request->integer('after_id'))->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        return MessageResource::collection($query->with('attachments')->paginate($request->integer('per_page', 30))->withQueryString());
    }

    /** Gửi tin nhắn. */
    public function send(Domain\SendMessageRequest $request, Conversation $conversation): JsonResponse
    {
        return (new MessageResource($this->service->send($request->user(), $conversation, (string) $request->validated('body', ''), $request->file('attachments', []))))->response()->setStatusCode(201);
    }

    /**
     * Xem ảnh hoặc video trong tin nhắn.
     *
     * A photo or video of a message, only for the two people in the conversation (stored privately).
     */
    public function attachment(Domain\DomainRequest $request, Conversation $conversation, MessageAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $conversation);
        abort_unless($attachment->message()->where('conversation_id', $conversation->id)->exists(), 404);
        abort_unless(Storage::disk(MessagingService::DISK)->exists($attachment->path), 404);

        return Storage::disk(MessagingService::DISK)->response($attachment->path, null, ['Content-Type' => $attachment->mime_type, 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Đánh dấu đã đọc. */
    public function read(Domain\ReadConversationRequest $request, Conversation $conversation): JsonResponse
    {
        $checkpoint = $this->service->markRead($request->user(), $conversation, $request->integer('last_message_id'));

        return response()->json(['data' => ['last_read_message_id' => (string) $checkpoint, 'unread_count' => $this->service->forUser($request->user())->whereKey($conversation->id)->firstOrFail()->unread_count]]);
    }
}
