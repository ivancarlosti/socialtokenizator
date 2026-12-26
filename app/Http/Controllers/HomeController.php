<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Image;
use App\Models\Setting;
use App\Support\Locales;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index(Request $request)
    {
        $categoryHandle = trim((string) $request->query('category', ''));
        $tagFilter = trim((string) $request->query('tag', ''));
        $perPage = max(1, min(100, (int) Setting::get('posts_per_page', 12)));

        $query = Image::query()->with(['categories', 'tags', 'sources', 'author']);

        if ($categoryHandle !== '') {
            $query->whereHas('categories', function ($q) use ($categoryHandle) {
                $q->where('handle', $categoryHandle);
            });
        }

        if ($tagFilter !== '') {
            $query->whereHas('tags', function ($q) use ($tagFilter) {
                $q->where('name', $tagFilter);
            });
        }

        $images = $query->latest()->paginate($perPage)->withQueryString();
        $categories = Category::orderBy('handle')->get();

        $hideTitleSection = (bool) Setting::get('hide_title_section');
        $hideFilterLabel  = (bool) Setting::get('hide_filter_label');

        return view('home', compact(
            'images', 'categories', 'categoryHandle', 'tagFilter',
            'hideTitleSection', 'hideFilterLabel'
        ));
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $perPage = max(1, min(100, (int) Setting::get('posts_per_page', 12)));

        $query = Image::query()->with(['categories', 'tags', 'author']);

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $locales = Locales::codes();
                $first = array_shift($locales);
                if ($first !== null) {
                    $w->where(Locales::descriptionColumn($first), 'like', '%'.$q.'%')
                      ->orWhere(Locales::headlineColumn($first), 'like', '%'.$q.'%');
                }
                foreach ($locales as $locale) {
                    $w->orWhere(Locales::descriptionColumn($locale), 'like', '%'.$q.'%')
                      ->orWhere(Locales::headlineColumn($locale), 'like', '%'.$q.'%');
                }
                $w->orWhereHas('tags', function ($t) use ($q) {
                    $t->where('name', \App\Models\Tag::normalize($q));
                });
            });
        }

        $images = $query->latest()->paginate($perPage)->withQueryString();

        return view('search', compact('images', 'q'));
    }
}
