<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\News;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    public function index(): JsonResponse
    {
        $news = News::query()
            ->published()
            ->limit(20)
            ->get();

        return response()->json([
            'news' => $this->transformNews($news),
        ]);
    }

    public function adminIndex(): JsonResponse
    {
        $news = News::query()
            ->with('author')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'news' => $this->transformNews($news),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'excerpt' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'published_at' => ['nullable', 'date'],
            'is_pinned' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $news = News::create([
            'title' => $validated['title'],
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'],
            'published_at' => $validated['published_at'] ?? now(),
            'is_pinned' => $validated['is_pinned'] ?? false,
            'is_active' => $validated['is_active'] ?? true,
            'created_by' => $request->user()->id,
        ]);

        $news->load('author');

        return response()->json([
            'message' => 'Новость опубликована.',
            'news_item' => $this->transformNews(collect([$news]))->first(),
        ], 201);
    }

    private function transformNews($news)
    {
        return $news->map(fn (News $item): array => [
            'id' => $item->id,
            'title' => $item->title,
            'excerpt' => $item->excerpt,
            'body' => $item->body,
            'published_at' => $item->published_at?->toIso8601String(),
            'is_pinned' => (bool) $item->is_pinned,
            'is_active' => (bool) $item->is_active,
            'author' => $item->author?->name,
        ])->values();
    }
}
