<?php

namespace App\Services;

use App\Events\ConversationRead;
use App\Events\MessageSent;
use App\Http\Resources\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Tin nhắn giữa người mua và người bán. */
class MessagingService
{
    public const DISK = 'local';

    public function __construct(private ProductQuery $products, private ShopService $shops) {}

    /** Mở hội thoại với người bán (dùng lại nếu đã có). */
    public function start(User $user, array $data): Conversation
    {
        return DB::transaction(function () use ($user, $data): Conversation {
            $buyer = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($buyer)->authorize('create', Conversation::class);
            $product = isset($data['product_id']) ? $this->products->publicVisible()->whereKey($data['product_id'])->firstOrFail() : null;
            $shop = $this->shops->publicQuery()->when($product, fn (Builder $query) => $query->whereKey($product->shop_id))
                ->when(! $product, fn (Builder $query) => $query->where('owner_id', $data['seller_id']))->firstOrFail();
            if ($buyer->id === $shop->owner_id) {
                throw ValidationException::withMessages(['product_id' => 'Bạn không thể nhắn tin cho chính mình.']);
            }
            $key = $buyer->id.':'.$shop->owner_id.':'.($product?->id ?? 0);
            $conversation = Conversation::where('context_key', $key)->first();
            if (! $conversation) {
                $conversation = new Conversation;
                $conversation->forceFill(['buyer_id' => $buyer->id, 'seller_id' => $shop->owner_id, 'product_id' => $product?->id, 'context_key' => $key])->save();
                foreach ([$buyer->id, $shop->owner_id] as $id) {
                    $participant = $conversation->participants()->make();
                    $participant->forceFill(['user_id' => $id, 'last_read_message_id' => 0])->save();
                }
            }

            return $conversation;
        }, 3);
    }

    /** Các hội thoại của một người dùng. */
    public function forUser(User $user): Builder
    {
        return Conversation::whereHas('participants', fn (Builder $query) => $query->where('user_id', $user->id))
            ->with(['participants.user:id,name', 'latestMessage'])
            ->withCount(['messages as unread_count' => fn (Builder $query) => $this->unread($query, $user)]);
    }

    /** Điều kiện lọc tin nhắn chưa đọc. */
    private function unread(Builder $query, User $user): Builder
    {
        return $query->where('sender_id', '!=', $user->id)
            ->where('messages.id', '>', DB::table('conversation_participants')->select('last_read_message_id')
                ->whereColumn('conversation_participants.conversation_id', 'messages.conversation_id')->where('user_id', $user->id));
    }

    /** Tổng số tin chưa đọc. */
    public function unreadTotal(User $user): int
    {
        return $this->unread(Message::query(), $user)->whereHas('conversation.participants', fn (Builder $query) => $query->where('user_id', $user->id))->count();
    }

    /** Gắn thông tin sản phẩm còn công khai vào từng hội thoại. */
    public function productContexts(Collection $conversations): void
    {
        $products = $this->products->publicVisible()->whereIn('id', $conversations->pluck('product_id')->filter())->get(['id', 'name', 'slug', 'price'])->keyBy('id');
        foreach ($conversations as $conversation) {
            $conversation->setRelation('visibleProduct', $products->get($conversation->product_id));
        }
    }

    /**
     * Gửi tin nhắn chữ, ảnh hoặc video.
     *
     * Sends text and/or attachments. Files are checked and stored privately first, then linked inside the
     * conversation lock; a failed send removes them again.
     *
     * @param  UploadedFile[]  $files
     */
    public function send(User $user, Conversation $conversation, string $body, array $files = []): Message
    {
        $stored = $this->storeAttachments($conversation, $files);
        try {
            return DB::transaction(function () use ($user, $conversation, $body, $stored): Message {
                $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($user)->authorize('send', $locked);
                $message = $locked->messages()->make();
                $message->forceFill(['sender_id' => $user->id, 'body' => $body])->save();
                foreach ($stored as $file) {
                    $message->attachments()->create($file);
                }
                $message->load('attachments');
                $locked->forceFill(['last_message_at' => $message->created_at])->save();
                event(new MessageSent($locked->participants()->pluck('user_id')->all(), ['conversation_id' => (string) $locked->id, 'message' => (new MessageResource($message))->resolve()]));

                return $message;
            }, 3);
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete(array_column($stored, 'path'));
            throw $e;
        }
    }

    /**
     * Kiểm tra và lưu tệp đính kèm (tối đa 5 ảnh hoặc 1 video).
     *
     * @param  UploadedFile[]  $files
     */
    private function storeAttachments(Conversation $conversation, array $files): array
    {
        $kinds = ['image/jpeg' => ['IMAGE', 'jpg'], 'image/png' => ['IMAGE', 'png'], 'image/webp' => ['IMAGE', 'webp'], 'video/mp4' => ['VIDEO', 'mp4'], 'video/webm' => ['VIDEO', 'webm']];
        $stored = [];
        try {
            foreach ($files as $file) {
                $mime = $file->getMimeType();
                if (! isset($kinds[$mime])) {
                    throw ValidationException::withMessages(['attachments' => ['Chỉ gửi được ảnh JPG, PNG, WebP hoặc video MP4, WebM.']]);
                }
                [$kind, $extension] = $kinds[$mime];
                $path = Storage::disk(self::DISK)->putFileAs('message-attachments/'.$conversation->id, $file, Str::uuid().'.'.$extension);
                $stored[] = ['kind' => $kind, 'path' => $path, 'mime_type' => $mime, 'size' => $file->getSize()];
            }
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete(array_column($stored, 'path'));
            throw $e;
        }
        $videos = count(array_filter($stored, fn (array $file): bool => $file['kind'] === 'VIDEO'));
        if ($videos > 1 || ($videos === 1 && count($stored) > 1)) {
            Storage::disk(self::DISK)->delete(array_column($stored, 'path'));
            throw ValidationException::withMessages(['attachments' => ['Mỗi tin nhắn gửi tối đa 5 ảnh hoặc 1 video.']]);
        }

        return $stored;
    }

    /** Đánh dấu đã đọc đến một tin nhắn. */
    public function markRead(User $user, Conversation $conversation, int $lastMessageId): int
    {
        return DB::transaction(function () use ($user, $conversation, $lastMessageId): int {
            $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($user)->authorize('view', $locked);
            if ($lastMessageId !== 0 && ! $locked->messages()->whereKey($lastMessageId)->exists()) {
                throw ValidationException::withMessages(['last_message_id' => 'Tin nhắn không thuộc hội thoại này.']);
            }
            $participant = $locked->participants()->where('user_id', $user->id)->firstOrFail();
            $previous = $participant->last_read_message_id;
            $participant->forceFill(['last_read_message_id' => max($previous, $lastMessageId)])->save();
            if ($participant->last_read_message_id > $previous) {
                event(new ConversationRead([$user->id], ['conversation_id' => (string) $locked->id, 'last_read_message_id' => (string) $participant->last_read_message_id]));
            }

            return $participant->last_read_message_id;
        }, 3);
    }
}
