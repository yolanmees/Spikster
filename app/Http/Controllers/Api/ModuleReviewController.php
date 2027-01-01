<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ModuleReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $moduleName = (string) $request->query('module_name', '');

        $reviews = ModuleReview::query()
            ->when($moduleName !== '', fn ($query) => $query->where('module_name', $moduleName))
            ->with('user:id,name')
            ->latest()
            ->get();

        $average = $reviews->avg('rating');

        return response()->json([
            'success' => true,
            'average' => $average ? round($average, 2) : null,
            'count' => $reviews->count(),
            'reviews' => $reviews,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module_name' => ['required', 'string', 'max:255'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'review' => ['nullable', 'string', 'max:2000'],
        ]);

        $validated['user_id'] = $request->user()->id;

        $review = ModuleReview::create($validated);

        return response()->json([
            'success' => true,
            'review' => $review,
        ], 201);
    }

    public function update(Request $request, ModuleReview $review): JsonResponse
    {
        if ($review->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'rating' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'review' => ['nullable', 'string', 'max:2000'],
        ]);

        $review->update($validated);

        return response()->json([
            'success' => true,
            'review' => $review,
        ]);
    }

    public function destroy(Request $request, ModuleReview $review): JsonResponse
    {
        if ($review->user_id !== $request->user()->id) {
            return response()->json(['success' => false, 'message' => 'Forbidden.'], 403);
        }

        $review->delete();

        return response()->json([
            'success' => true,
        ]);
    }
}
