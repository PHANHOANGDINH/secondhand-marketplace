<?php

// The advisor chatbot (RAG over completed orders) uses the Google Gemini API.
// The key stays in .env; without it the chatbot answers "not configured" and indexing is skipped.
return [
    'api_key' => env('GEMINI_API_KEY'),
    'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
    'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-3.5-flash-lite'),
    'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-2'),
    'dimensions' => (int) env('GEMINI_EMBEDDING_DIMENSIONS', 768),
    'timeout' => (int) env('GEMINI_TIMEOUT', 30),
    // Retrieval: how many sold items go into one answer, and the lowest cosine similarity kept.
    'top_k' => (int) env('ADVISOR_TOP_K', 8),
    'min_score' => (float) env('ADVISOR_MIN_SCORE', 0.3),
    // Listings and auctions considered per answer, and how many upcoming/live auctions are introduced as well.
    'catalog_top_k' => (int) env('ADVISOR_CATALOG_TOP_K', 6),
    'promote_auctions' => (int) env('ADVISOR_PROMOTE_AUCTIONS', 2),
    // Paid listings (Tin ưu tiên, Tin nổi bật, Cửa hàng Pro) of the same kind introduced as well.
    'promote_listings' => (int) env('ADVISOR_PROMOTE_LISTINGS', 1),
    // A photo of the item may come with the question (JPG, PNG or WebP); it is read once and never stored.
    'image_max_kilobytes' => (int) env('ADVISOR_IMAGE_MAX_KB', 5120),
    // Questions per user (each one calls Gemini twice, three times with a photo: description, embedding, answer).
    'per_hour' => (int) env('ADVISOR_PER_HOUR', 30),
    'per_minute' => (int) env('ADVISOR_PER_MINUTE', 5),
    // Order item ids kept out of the advisor (e.g. test orders with improper names), comma-separated.
    'excluded_order_items' => array_values(array_filter(array_map('intval', explode(',', (string) env('ADVISOR_EXCLUDED_ORDER_ITEMS', ''))))),
];
