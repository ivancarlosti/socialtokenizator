<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    /**
     * List all categories.
     */
    public function index(): JsonResponse
    {
        $categories = Category::orderBy('handle')->get();

        return response()->json([
            'data' => $categories->map(function (Category $c) {
                $row = [
                    'id'     => $c->id,
                    'handle' => $c->handle,
                ];
                foreach (Locales::codes() as $locale) {
                    $col = Locales::categoryNameColumn($locale);
                    $row[$col] = $c->getAttribute($col);
                }
                return $row;
            })->values(),
        ]);
    }
}
