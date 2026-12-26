<?php

use App\Auth\AuthMethodResolver;
use App\Http\Controllers\AboutController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\Admin\BatchTranslateController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\GenerateController;
use App\Http\Controllers\Admin\TranslateController;
use App\Http\Controllers\Admin\UploadController;
use App\Http\Controllers\Auth\AccountAuthController;
use App\Http\Controllers\Auth\KeycloakAuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\WebStandardsController;
use App\Models\Image;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;

// Web Standards — dynamic files served at root level
Route::get('/robots.txt', [WebStandardsController::class, 'robots']);
Route::get('/ads.txt', [WebStandardsController::class, 'ads']);
Route::get('/llms.txt', [WebStandardsController::class, 'llms']);
Route::get('/llms-full.txt', [WebStandardsController::class, 'llmsFull']);
Route::get('/sitemap.xml', [WebStandardsController::class, 'sitemap']);
Route::get('/site.webmanifest', [WebStandardsController::class, 'manifest']);

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/search', [HomeController::class, 'search'])->name('search');
Route::get('/about', [AboutController::class, 'show'])->name('about');
Route::get('/feed', [FeedController::class, 'atom'])->name('feed.atom');
Route::get('/rss', [FeedController::class, 'rss'])->name('feed.rss');
Route::get('/json', [FeedController::class, 'json'])->name('feed.json');

// Canonical post URL: /p/{uuid} (prefix configurable in settings)
$postPrefix = 'p';
try {
    $configured = Setting::get('post_path_prefix');
    if ($configured && preg_match('/^[a-z0-9_-]+$/', $configured)) {
        $postPrefix = $configured;
    }
} catch (\Throwable) {
    // Settings table may not exist yet
}

Route::get('/'.$postPrefix.'/{slug}', [ImageController::class, 'show'])->name('image.show');

// Backwards-compatible redirect from old /image/ URLs
Route::get('/image/{uuid}', function (string $uuid) {
    $image = Image::where('uuid', $uuid)->first();
    if (! $image) {
        abort(404);
    }

    return redirect()->route('image.show', ['slug' => $image->short_id], 301);
});

Route::get('/lang/{locale}', [LocaleController::class, 'switch'])->name('locale.switch');
Route::post('/lang/reset', [LocaleController::class, 'reset'])->name('locale.reset');

// Auth routes — registered conditionally based on AUTH_METHOD
$method = AuthMethodResolver::current();

if ($method === AuthMethodResolver::ACCOUNT) {
    Route::get('/auth/login', [AccountAuthController::class, 'showLogin'])->name('auth.login.show');
    Route::post('/auth/login', [AccountAuthController::class, 'login'])->name('auth.login');
    Route::post('/auth/logout', [AccountAuthController::class, 'logout'])->name('auth.logout');
}

if ($method === AuthMethodResolver::KEYCLOAK) {
    Route::get('/auth/keycloak/redirect', [KeycloakAuthController::class, 'redirect'])->name('auth.keycloak.redirect');
    Route::get('/auth/keycloak/callback', [KeycloakAuthController::class, 'callback'])->name('auth.keycloak.callback');
    Route::post('/auth/logout', [KeycloakAuthController::class, 'logout'])->name('auth.logout');
}

Route::middleware('admin')->prefix('admin')->group(function () {
    Route::get('/', [UploadController::class, 'create'])->name('admin.upload.create');
    Route::post('/upload', [UploadController::class, 'store'])->name('admin.upload.store');
    Route::get('/images/{uuid}/edit', [UploadController::class, 'edit'])->name('admin.images.edit');
    Route::put('/images/{uuid}', [UploadController::class, 'update'])->name('admin.images.update');
    Route::delete('/images/{uuid}', [UploadController::class, 'destroy'])->name('admin.images.destroy');
    Route::get('/categories', [CategoryController::class, 'index'])->name('admin.categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])->name('admin.categories.store');
    Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('admin.categories.update');
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('admin.categories.destroy');
    Route::get('/settings', [SettingsController::class, 'edit'])->name('admin.settings.edit');
    Route::post('/settings', [SettingsController::class, 'update'])->name('admin.settings.update');
    Route::post('/translate', [TranslateController::class, 'translate'])->name('admin.translate');
    Route::get('/translate/batch', [BatchTranslateController::class, 'index'])->name('admin.translate.batch.index');
    Route::post('/translate/batch', [BatchTranslateController::class, 'store'])->name('admin.translate.batch.store');
    Route::get('/translate/batch/{batch}', [BatchTranslateController::class, 'show'])->name('admin.translate.batch.show');
    Route::post('/translate/batch/{batch}/process', [BatchTranslateController::class, 'process'])->name('admin.translate.batch.process');
    Route::post('/translate/batch/{batch}/pause', [BatchTranslateController::class, 'pause'])->name('admin.translate.batch.pause');
    Route::post('/translate/batch/{batch}/resume', [BatchTranslateController::class, 'resume'])->name('admin.translate.batch.resume');
    Route::post('/translate/batch/{batch}/retry', [BatchTranslateController::class, 'retry'])->name('admin.translate.batch.retry');
    Route::post('/translate/batch/{batch}/apply', [BatchTranslateController::class, 'apply'])->name('admin.translate.batch.apply');
    Route::post('/translate/batch/{batch}/items/{item}', [BatchTranslateController::class, 'updateItem'])->name('admin.translate.batch.items.update');
    Route::delete('/translate/batch/{batch}', [BatchTranslateController::class, 'destroy'])->name('admin.translate.batch.destroy');
    Route::post('/generate', [GenerateController::class, 'generate'])->name('admin.generate');
});
