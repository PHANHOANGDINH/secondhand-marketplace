<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AdvisorUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Domain\AdvisorChatRequest;
use App\Services\AdvisorService;
use Illuminate\Http\JsonResponse;

/** The advisor chatbot: answers from completed orders. Nothing about the conversation is stored. */
class AdvisorController extends Controller
{
    public function chat(AdvisorChatRequest $request, AdvisorService $advisor): JsonResponse
    {
        $history = array_map(fn (array $turn): array => ['role' => $turn['role'], 'text' => trim($turn['text'])], $request->validated('history') ?? []);
        try {
            return response()->json(['data' => $advisor->ask(trim($request->validated('message')), $history)]);
        } catch (AdvisorUnavailable $unavailable) {
            // Answered here, not thrown: the API hides the text of 5xx errors, and this one is meant for the user.
            return response()->json(['message' => $unavailable->getMessage(), 'code' => $unavailable->reason], 503);
        }
    }
}
