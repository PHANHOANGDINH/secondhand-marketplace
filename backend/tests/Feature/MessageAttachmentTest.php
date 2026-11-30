<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MessageAttachment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Photos and a video in chat, stored privately and shown only to the two people talking. */
class MessageAttachmentTest extends TestCase
{
    use RefreshDatabase;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Accept' => 'application/json']);
        Storage::fake('local');
        $this->conversation = Conversation::factory()->create();
    }

    private function login(User $user): void
    {
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($user, 'web');
    }

    private function send(array $data)
    {
        return $this->post('/api/v1/conversations/'.$this->conversation->id.'/messages', $data);
    }

    public function test_photos_go_with_or_without_text_and_stay_private(): void
    {
        $buyer = User::findOrFail($this->conversation->buyer_id);
        $this->login($buyer);
        $sent = $this->send(['body' => 'Hàng bị trầy chỗ này', 'attachments' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]])
            ->assertCreated()->assertJsonPath('data.body', 'Hàng bị trầy chỗ này')->assertJsonCount(2, 'data.attachments')
            ->assertJsonPath('data.attachments.0.kind', 'IMAGE');
        $this->send(['attachments' => [UploadedFile::fake()->image('c.webp')]])->assertCreated()->assertJsonPath('data.body', '')->assertJsonCount(1, 'data.attachments');
        $this->send([])->assertUnprocessable()->assertJsonValidationErrors(['body']);

        $file = MessageAttachment::findOrFail($sent->json('data.attachments.0.id'));
        Storage::disk('local')->assertExists($file->path);
        $url = '/api/v1/conversations/'.$this->conversation->id.'/attachments/'.$file->id;
        $this->get($url)->assertOk();
        $this->getJson('/api/v1/conversations/'.$this->conversation->id.'/messages')->assertOk()->assertJsonCount(2, 'data.1.attachments');

        $this->login(User::findOrFail($this->conversation->seller_id));
        $this->get($url)->assertOk();
        $this->login(User::factory()->create());
        $this->get($url)->assertForbidden();

        $other = Conversation::factory()->create();
        $this->login(User::findOrFail($other->buyer_id));
        $this->get('/api/v1/conversations/'.$other->id.'/attachments/'.$file->id)->assertNotFound();
    }

    public function test_one_video_alone_and_wrong_files_are_refused(): void
    {
        $this->login(User::findOrFail($this->conversation->buyer_id));
        $video = fn () => UploadedFile::fake()->create('clip.mp4', 2000, 'video/mp4');
        $this->send(['attachments' => [$video()]])->assertCreated()->assertJsonPath('data.attachments.0.kind', 'VIDEO');
        $this->send(['attachments' => [$video(), UploadedFile::fake()->image('a.jpg')]])->assertUnprocessable()->assertJsonValidationErrors(['attachments']);
        $this->send(['attachments' => [$video(), $video()]])->assertUnprocessable();
        $this->send(['attachments' => array_map(fn () => UploadedFile::fake()->image('x.jpg'), range(1, 6))])->assertUnprocessable()->assertJsonValidationErrors(['attachments']);
        $this->send(['attachments' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')]])->assertUnprocessable();
        $this->send(['attachments' => [UploadedFile::fake()->image('big.jpg')->size(6000)]])->assertUnprocessable()->assertJsonValidationErrors(['attachments.0']);
        $this->assertSame(1, MessageAttachment::count());
        $this->assertCount(1, Storage::disk('local')->allFiles('message-attachments'));
    }
}
