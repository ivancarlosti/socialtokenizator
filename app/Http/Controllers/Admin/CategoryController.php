<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::withCount('images')->orderBy('handle')->get();
        return view('admin.categories', compact('categories'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules());

        $handle = Str::lower($validated['handle']);

        if (Category::where('handle', $handle)->exists()) {
            return redirect()->back()
                ->withErrors(['handle' => __('messages.category_handle_taken')])
                ->withInput();
        }

        if (! $this->hasAnyName($validated)) {
            return redirect()->back()
                ->withErrors(['name_'.Locales::columnSuffix(Locales::default()) => __('messages.category_at_least_one_name')])
                ->withInput();
        }

        $data = ['handle' => $handle];
        foreach (Locales::codes() as $locale) {
            $col = Locales::categoryNameColumn($locale);
            $data[$col] = $validated[$col] ?? null;
        }

        Category::create($data);

        return redirect()->route('admin.categories.index')
            ->with('status', __('messages.category_created'));
    }

    public function update(Request $request, Category $category)
    {
        $validated = $request->validate($this->rules());

        $handle = Str::lower($validated['handle']);

        if ($handle !== $category->handle && Category::where('handle', $handle)->exists()) {
            return redirect()->back()
                ->withErrors(['handle' => __('messages.category_handle_taken')])
                ->withInput();
        }

        if (! $this->hasAnyName($validated)) {
            return redirect()->back()
                ->withErrors(['name_'.Locales::columnSuffix(Locales::default()) => __('messages.category_at_least_one_name')])
                ->withInput();
        }

        $data = ['handle' => $handle];
        foreach (Locales::codes() as $locale) {
            $col = Locales::categoryNameColumn($locale);
            $data[$col] = $validated[$col] ?? null;
        }

        $category->update($data);

        return redirect()->route('admin.categories.index')
            ->with('status', __('messages.category_updated'));
    }

    public function destroy(Category $category)
    {
        $category->delete();

        return redirect()->route('admin.categories.index')
            ->with('status', __('messages.category_deleted'));
    }

    private function rules(): array
    {
        $rules = [
            'handle' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/i'],
        ];
        foreach (Locales::codes() as $locale) {
            $rules[Locales::categoryNameColumn($locale)] = ['nullable', 'string', 'max:128'];
        }
        return $rules;
    }

    private function hasAnyName(array $validated): bool
    {
        foreach (Locales::codes() as $locale) {
            if (trim((string) ($validated[Locales::categoryNameColumn($locale)] ?? '')) !== '') {
                return true;
            }
        }
        return false;
    }
}
