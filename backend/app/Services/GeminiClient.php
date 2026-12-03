<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Gọi API Gemini của Google: tạo vector và sinh câu trả lời.
 *
 * The Gemini REST API (generativelanguage.googleapis.com): embeddings for retrieval and text answers.
 * The key travels only in the x-goog-api-key header and is never logged. Any failure becomes a
 * RuntimeException with a safe message; callers turn it into "the advisor is unavailable".
 */
class GeminiClient
{
    private const BATCH = 50;

    /** Đã cấu hình khóa API hay chưa. */
    public function configured(): bool
    {
        return is_string(config('advisor.api_key')) && trim((string) config('advisor.api_key')) !== '';
    }

    /** Tên mô hình tạo vector. */
    public function embeddingModel(): string
    {
        return (string) config('advisor.embedding_model');
    }

    /**
     * Tạo vector cho nhiều tài liệu.
     *
     * @return list<list<float>> one vector per document, in order
     */
    public function embedDocuments(array $titledTexts): array
    {
        $legacy = $this->legacyEmbedding();
        $inputs = array_map(fn (array $row): array => $legacy
            ? ['text' => $row['text'], 'taskType' => 'RETRIEVAL_DOCUMENT', 'title' => $row['title']]
            // gemini-embedding-2 takes the task as a text prefix instead of taskType.
            : ['text' => 'title: '.($row['title'] ?: 'none').' | text: '.$row['text']], $titledTexts);
        $vectors = [];
        foreach (array_chunk($inputs, self::BATCH) as $chunk) {
            array_push($vectors, ...$this->batchEmbed($chunk));
        }

        return $vectors;
    }

    /**
     * Tạo vector cho câu hỏi.
     *
     * @return list<float>
     */
    public function embedQuery(string $question): array
    {
        $input = $this->legacyEmbedding() ? ['text' => $question, 'taskType' => 'RETRIEVAL_QUERY'] : ['text' => 'task: search result | query: '.$question];

        return $this->batchEmbed([$input])[0];
    }

    /**
     * Sinh câu trả lời từ hội thoại (có thể kèm ảnh).
     *
     * A turn may carry a photo (base64 data and its MIME type), sent inline after the text.
     *
     * @param  list<array{role: string, text: string, image?: array{mime: string, data: string}}>  $turns
     */
    public function generate(string $system, array $turns, int $maxTokens = 1024): string
    {
        $model = (string) config('advisor.chat_model');
        $json = $this->post("models/{$model}:generateContent", [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => array_map(fn (array $turn): array => ['role' => $turn['role'], 'parts' => [
                ['text' => $turn['text']],
                ...(isset($turn['image']) ? [['inlineData' => ['mimeType' => $turn['image']['mime'], 'data' => $turn['image']['data']]]] : []),
            ]], $turns),
            'generationConfig' => ['maxOutputTokens' => $maxTokens, 'temperature' => 0.3],
        ]);
        $text = '';
        foreach ($json['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (is_string($part['text'] ?? null) && ! ($part['thought'] ?? false)) {
                $text .= $part['text'];
            }
        }
        if (trim($text) === '') {
            throw new RuntimeException('Gemini returned no text ('.($json['candidates'][0]['finishReason'] ?? 'no candidate').').');
        }

        return trim($text);
    }

    /** Có phải mô hình vector đời cũ (khác cách truyền tham số) không. */
    private function legacyEmbedding(): bool
    {
        return str_starts_with($this->embeddingModel(), 'gemini-embedding-001') || str_starts_with($this->embeddingModel(), 'text-embedding');
    }

    /**
     * Gửi một lô văn bản để lấy vector.
     *
     * @return list<list<float>>
     */
    private function batchEmbed(array $inputs): array
    {
        $model = $this->embeddingModel();
        $requests = array_map(function (array $input) use ($model): array {
            $request = ['model' => 'models/'.$model, 'content' => ['parts' => [['text' => $input['text']]]], 'outputDimensionality' => (int) config('advisor.dimensions')];
            foreach (['taskType', 'title'] as $field) {
                if (isset($input[$field])) {
                    $request[$field] = $input[$field];
                }
            }

            return $request;
        }, $inputs);
        $json = $this->post("models/{$model}:batchEmbedContents", ['requests' => $requests]);
        $vectors = array_map(fn ($row) => $row['values'] ?? null, $json['embeddings'] ?? []);
        if (count($vectors) !== count($inputs) || in_array(null, $vectors, true)) {
            throw new RuntimeException('Gemini returned an unexpected embedding response.');
        }

        return array_map(fn (array $values): array => array_map('floatval', $values), $vectors);
    }

    /** Gửi yêu cầu HTTP tới Gemini và xử lý lỗi. */
    private function post(string $path, array $body): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Gemini API key is not configured.');
        }
        try {
            /** @var Response $response */
            $response = Http::withHeaders(['x-goog-api-key' => trim((string) config('advisor.api_key'))])->acceptJson()
                ->connectTimeout(5)->timeout((int) config('advisor.timeout'))->withoutRedirecting()
                ->post(rtrim((string) config('advisor.base_url'), '/').'/'.$path, $body);
        } catch (ConnectionException) {
            throw new RuntimeException('Gemini could not be reached.');
        }
        if (! $response->successful()) {
            // Status and Google's error status only: no key, no request body.
            Log::warning('gemini.error', ['path' => preg_replace('/:.*/', '', $path), 'status' => $response->status(), 'error' => $response->json('error.status')]);
            throw new RuntimeException('Gemini answered with HTTP '.$response->status().'.');
        }

        return (array) $response->json();
    }
}
