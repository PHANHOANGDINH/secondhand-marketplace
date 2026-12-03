<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AdvisorUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\AdvisorChatRequest;
use App\Services\AdvisorService;
use Illuminate\Http\JsonResponse;

/**
 * API chatbot tư vấn giá.
 *
 * The advisor chatbot: answers from marketplace data. Nothing about the conversation is stored, the photo included.
 */
class AdvisorController extends Controller
{
    /** Nhận câu hỏi và trả về câu trả lời kèm nguồn. */
    public function chat(AdvisorChatRequest $request, AdvisorService $advisor): JsonResponse
    {
        $history = array_map(fn (array $turn): array => ['role' => $turn['role'], 'text' => trim($turn['text'])], $request->validated('history') ?? []);
        $file = $request->file('image');
        // Read once for Gemini and dropped with the request: the photo is never written to storage.
        $image = $file ? ['mime' => $file->getMimeType(), 'data' => base64_encode((string) file_get_contents($file->getRealPath()))] : null;
        try {
            return response()->json(['data' => $advisor->ask(trim((string) $request->validated('message')), $history, $image)]);
        } catch (AdvisorUnavailable $unavailable) {
            // Answered here, not thrown: the API hides the text of 5xx errors, and this one is meant for the user.
            return response()->json(['message' => $unavailable->getMessage(), 'code' => $unavailable->reason], 503);
        }
    }
}
