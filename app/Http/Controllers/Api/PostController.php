<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Image;
use App\Models\Source;
use App\Models\Tag;
use App\Rules\ImageFile;
use App\Support\ImageMime;
use App\Support\ImageUrlDownloader;
use App\Support\Locales;
use App\Support\ObjectStorage;
use App\Support\OgImageProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostController extends Controller
{
    use ImageUrlDownloader;

    /**
     * Create a new post with image upload or image URL.
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate(array_merge([
                'image'     => ['required_without:image_url', 'file', new ImageFile(['jpeg', 'png', 'webp', 'gif', 'avif']), 'max:32768'],
                'image_url' => ['nullable', 'required_without:image', 'string', 'url:http,https', 'max:2048'],
                'categories' => ['nullable', 'string'],
                'tags' => ['nullable', 'string', 'max:500'],
                'sources' => ['nullable', 'json'],
            ], $this->localizedRules()));
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed.',
                'messages' => $e->errors(),
            ], 422);
        }

        // Process image: prefer file upload, fall back to URL download
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $mime = ImageMime::ofUploadedFile($file) ?? $file->getMimeType();
            $ext = ImageMime::extension($mime);
            $uuid = (string) Str::uuid();
            $r2Key = 'images/' . $uuid . '.' . $ext;

            ObjectStorage::disk()->putFileAs('', $file, $r2Key, [
                'visibility' => 'public',
                'ContentType' => $mime,
            ]);

            [$width, $height] = @getimagesize($file->getRealPath()) ?: [null, null];

            $imageMeta = [
                'uuid'              => $uuid,
                'r2_key'            => $r2Key,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type'         => $mime,
                'width'             => $width,
                'height'            => $height,
            ];
        } else {
            $imageMeta = $this->downloadImageFromUrl($validated['image_url']);
        }

        $image = DB::transaction(function () use ($imageMeta, $validated, $request) {
            $image = Image::create(array_merge([
                'uuid'              => $imageMeta['uuid'],
                'author_id'         => $request->user()?->id,
                'r2_key'            => $imageMeta['r2_key'],
                'original_filename' => $imageMeta['original_filename'],
                'mime_type'         => $imageMeta['mime_type'],
                'width'             => $imageMeta['width'],
                'height'            => $imageMeta['height'],
            ], $this->localizedValues($validated)));

            // Sync categories — accept comma-separated handles or IDs
            $categoryInput = trim((string) ($validated['categories'] ?? ''));
            if ($categoryInput !== '') {
                $categoryIds = $this->resolveCategories($categoryInput);
                if ($categoryIds) {
                    $image->categories()->sync($categoryIds);
                }
            }

            // Sync tags
            $tagInput = trim((string) ($validated['tags'] ?? ''));
            if ($tagInput !== '') {
                $tagIds = [];
                foreach (explode(',', $tagInput) as $rawTag) {
                    $name = Tag::normalize($rawTag);
                    if ($name === '') {
                        continue;
                    }
                    $tag = Tag::firstOrCreate(['name' => $name]);
                    $tagIds[$tag->id] = true;
                }
                if ($tagIds) {
                    $image->tags()->sync(array_keys($tagIds));
                }
            }

            // Sources (JSON array of {url, label?})
            $sourcesInput = trim((string) ($validated['sources'] ?? ''));
            if ($sourcesInput !== '') {
                $sources = json_decode($sourcesInput, true);
                if (is_array($sources)) {
                    $position = 0;
                    foreach ($sources as $row) {
                        $url = trim((string) ($row['url'] ?? ''));
                        if ($url === '') {
                            continue;
                        }
                        Source::create([
                            'image_id' => $image->id,
                            'url' => $url,
                            'label' => trim((string) ($row['label'] ?? '')) ?: null,
                            'position' => $position++,
                        ]);
                    }
                }
            }

            return $image;
        });

        $this->generateOgThumbnail($image);

        $image->load(['categories', 'tags', 'sources', 'author']);

        return response()->json($this->formatPost($image), 201);
    }

    /**
     * List posts with filtering and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', 50)));
        $limit = (int) $request->query('limit');

        $query = Image::query()->with(['categories', 'tags', 'sources', 'author']);

        // Filter by category handle
        $categoryHandle = trim((string) $request->query('category', ''));
        if ($categoryHandle !== '') {
            $query->whereHas('categories', function ($q) use ($categoryHandle) {
                $q->where('handle', $categoryHandle);
            });
        }

        // Filter by tag slug
        $tagFilter = trim((string) $request->query('tag', ''));
        if ($tagFilter !== '') {
            $normalized = Tag::normalize($tagFilter);
            $query->whereHas('tags', function ($q) use ($normalized) {
                $q->where('name', $normalized);
            });
        }

        // Word search across headlines and descriptions
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($w) use ($search) {
                $locales = Locales::codes();
                $first = array_shift($locales);
                if ($first !== null) {
                    $w->where(Locales::headlineColumn($first), 'like', '%' . $search . '%')
                      ->orWhere(Locales::descriptionColumn($first), 'like', '%' . $search . '%');
                }
                foreach ($locales as $locale) {
                    $w->orWhere(Locales::headlineColumn($locale), 'like', '%' . $search . '%')
                      ->orWhere(Locales::descriptionColumn($locale), 'like', '%' . $search . '%');
                }
                $w->orWhereHas('tags', function ($t) use ($search) {
                    $t->where('name', Tag::normalize($search));
                });
            });
        }

        // Sort order
        $sort = $request->query('sort', 'latest');
        if ($sort === 'oldest') {
            $query->oldest();
        } else {
            $query->latest();
        }

        // If limit is provided, use simple limit without pagination metadata
        if ($limit > 0) {
            $limit = min($limit, 1000);
            $images = $query->limit($limit)->get();

            return response()->json([
                'data' => $images->map(fn (Image $img) => $this->formatPost($img)),
                'count' => $images->count(),
                'limit' => $limit,
            ]);
        }

        // Paginated response
        $paginator = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'data' => $paginator->map(fn (Image $img) => $this->formatPost($img)),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    /**
     * Show a single post by UUID.
     */
    public function show(string $uuid): JsonResponse
    {
        $image = Image::with(['categories', 'tags', 'sources', 'author'])->where('uuid', $uuid)->first();

        if (! $image) {
            return response()->json(['error' => 'Post not found.'], 404);
        }

        return response()->json($this->formatPost($image));
    }

    /**
     * Delete a post by UUID.
     */
    public function destroy(string $uuid): JsonResponse
    {
        $image = Image::where('uuid', $uuid)->first();

        if (! $image) {
            return response()->json(['error' => 'Post not found.'], 404);
        }

        ObjectStorage::disk()->delete($image->r2_key);
        if ($image->og_image_key) {
            ObjectStorage::disk()->delete($image->og_image_key);
        }
        $image->delete();

        return response()->json(null, 204);
    }

    /**
     * Update a post by UUID — metadata and optionally the image (file or URL).
     */
    public function update(Request $request, string $uuid): JsonResponse
    {
        $image = Image::where('uuid', $uuid)->first();

        if (! $image) {
            return response()->json(['error' => 'Post not found.'], 404);
        }

        try {
            $validated = $request->validate(array_merge([
                'image'     => ['nullable', 'file', new ImageFile(['jpeg', 'png', 'webp', 'gif', 'avif']), 'max:32768'],
                'image_url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
                'categories' => ['nullable', 'string'],
                'tags' => ['nullable', 'string', 'max:500'],
                'sources' => ['nullable', 'json'],
            ], $this->localizedRules()));
        } catch (ValidationException $e) {
            return response()->json([
                'error' => 'Validation failed.',
                'messages' => $e->errors(),
            ], 422);
        }

        $replaced = false;
        $oldOgKey = $image->og_image_key;

        DB::transaction(function () use ($image, $validated, $request, &$replaced) {
            // ── Image replacement ──
            if ($request->hasFile('image')) {
                $replaced = true;
                $oldR2Key = $image->r2_key;

                $file = $request->file('image');
                $mime = ImageMime::ofUploadedFile($file) ?? $file->getMimeType();
                $ext = ImageMime::extension($mime);
                $newUuid = (string) Str::uuid();
                $r2Key = 'images/' . $newUuid . '.' . $ext;

                ObjectStorage::disk()->putFileAs('', $file, $r2Key, [
                    'visibility'  => 'public',
                    'ContentType' => $mime,
                ]);

                [$width, $height] = @getimagesize($file->getRealPath()) ?: [null, null];

                $image->update([
                    'uuid'              => $newUuid,
                    'r2_key'            => $r2Key,
                    'og_image_key'      => null,
                    'original_filename' => $file->getClientOriginalName(),
                    'mime_type'         => $mime,
                    'width'             => $width,
                    'height'            => $height,
                ]);

                ObjectStorage::disk()->delete($oldR2Key);
            } elseif (! empty($validated['image_url'])) {
                $replaced = true;
                $oldR2Key = $image->r2_key;

                $imageMeta = $this->downloadImageFromUrl($validated['image_url']);

                $image->update([
                    'uuid'              => $imageMeta['uuid'],
                    'r2_key'            => $imageMeta['r2_key'],
                    'og_image_key'      => null,
                    'original_filename' => $imageMeta['original_filename'],
                    'mime_type'         => $imageMeta['mime_type'],
                    'width'             => $imageMeta['width'],
                    'height'            => $imageMeta['height'],
                ]);

                ObjectStorage::disk()->delete($oldR2Key);
            }

            // ── Metadata update ──
            $localized = [];
            foreach (Locales::codes() as $locale) {
                foreach ([Locales::headlineColumn($locale), Locales::descriptionColumn($locale)] as $col) {
                    if (array_key_exists($col, $validated) && $validated[$col] !== null) {
                        $localized[$col] = $validated[$col];
                    }
                }
            }
            if ($localized) {
                $image->update($localized);
            }

            // Sync categories
            $categoryInput = trim((string) ($validated['categories'] ?? ''));
            if ($categoryInput !== '') {
                $categoryIds = $this->resolveCategories($categoryInput);
                if ($categoryIds) {
                    $image->categories()->sync($categoryIds);
                }
            }

            // Sync tags
            $tagInput = trim((string) ($validated['tags'] ?? ''));
            if ($tagInput !== '') {
                $tagIds = [];
                foreach (explode(',', $tagInput) as $rawTag) {
                    $name = Tag::normalize($rawTag);
                    if ($name === '') {
                        continue;
                    }
                    $tag = Tag::firstOrCreate(['name' => $name]);
                    $tagIds[$tag->id] = true;
                }
                if ($tagIds) {
                    $image->tags()->sync(array_keys($tagIds));
                }
            }

            // Sources (JSON array)
            $sourcesInput = trim((string) ($validated['sources'] ?? ''));
            if ($sourcesInput !== '') {
                $image->sources()->delete();
                $sources = json_decode($sourcesInput, true);
                if (is_array($sources)) {
                    $position = 0;
                    foreach ($sources as $row) {
                        $url = trim((string) ($row['url'] ?? ''));
                        if ($url === '') {
                            continue;
                        }
                        Source::create([
                            'image_id' => $image->id,
                            'url'      => $url,
                            'label'    => trim((string) ($row['label'] ?? '')) ?: null,
                            'position' => $position++,
                        ]);
                    }
                }
            }
        });

        if ($replaced) {
            if ($oldOgKey) {
                ObjectStorage::disk()->delete($oldOgKey);
            }
            $this->generateOgThumbnail($image);
        }

        $image->load(['categories', 'tags', 'sources', 'author']);

        return response()->json($this->formatPost($image));
    }

    /**
     * Format a post for JSON response.
     */
    private function formatPost(Image $image): array
    {
        $data = [
            'uuid' => $image->uuid,
            'public_url' => $image->public_url,
            'og_image_url' => $image->og_image_url,
            'original_filename' => $image->original_filename,
            'author' => $image->author ? [
                'email' => $image->author->email,
                'display_name' => $image->author->displayName(),
            ] : null,
            'mime_type' => $image->mime_type,
            'width' => $image->width,
            'height' => $image->height,
        ];

        foreach (Locales::codes() as $locale) {
            $headlineCol = Locales::headlineColumn($locale);
            $descriptionCol = Locales::descriptionColumn($locale);
            $data[$headlineCol] = $image->getAttribute($headlineCol);
            $data[$descriptionCol] = $image->getAttribute($descriptionCol);
        }

        $data['categories'] = $image->categories->map(function (Category $c) {
            $row = [
                'id' => $c->id,
                'handle' => $c->handle,
            ];
            foreach (Locales::codes() as $locale) {
                $col = Locales::categoryNameColumn($locale);
                $row[$col] = $c->getAttribute($col);
            }
            return $row;
        })->values();

        $data['tags'] = $image->tags->map(fn (Tag $t) => [
            'id' => $t->id,
            'name' => $t->name,
        ])->values();

        $data['sources'] = $image->sources->map(fn (Source $s) => [
            'id' => $s->id,
            'label' => $s->label,
            'url' => $s->url,
            'position' => $s->position,
        ])->values();

        $data['created_at'] = $image->created_at->toIso8601String();
        $data['updated_at'] = $image->updated_at->toIso8601String();
        $data['published_at'] = $image->created_at->toIso8601String();

        return $data;
    }

    private function generateOgThumbnail(Image $image): void
    {
        $key = OgImageProcessor::generate($image);
        if ($key !== null) {
            $image->update(['og_image_key' => $key]);
        }
    }

    private function localizedRules(): array
    {
        $rules = [];
        foreach (Locales::codes() as $locale) {
            $rules[Locales::headlineColumn($locale)] = ['nullable', 'string', 'max:300'];
            $rules[Locales::descriptionColumn($locale)] = ['nullable', 'string', 'max:20000'];
        }
        return $rules;
    }

    private function localizedValues(array $validated): array
    {
        $values = [];
        foreach (Locales::codes() as $locale) {
            $headlineCol = Locales::headlineColumn($locale);
            $descriptionCol = Locales::descriptionColumn($locale);
            $values[$headlineCol] = $validated[$headlineCol] ?? null;
            $values[$descriptionCol] = $validated[$descriptionCol] ?? null;
        }
        return $values;
    }

    /**
     * Resolve comma-separated category values which can be IDs (integers) or handles (strings).
     */
    private function resolveCategories(string $input): array
    {
        $parts = array_map('trim', explode(',', $input));
        $ids = [];
        $handles = [];

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            if (is_numeric($part)) {
                $ids[] = (int) $part;
            } else {
                $handles[] = $part;
            }
        }

        $resolved = [];

        if ($ids) {
            $existingIds = Category::whereIn('id', $ids)->pluck('id')->toArray();
            $resolved = array_merge($resolved, $existingIds);
        }

        if ($handles) {
            $handleIds = Category::whereIn('handle', $handles)->pluck('id')->toArray();
            $resolved = array_merge($resolved, $handleIds);
        }

        return array_unique($resolved);
    }
}
