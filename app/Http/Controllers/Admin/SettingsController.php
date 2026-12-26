<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ImageFile;
use App\Support\FaviconProcessor;
use App\Support\ImageMime;
use App\Support\IpWhitelist;
use App\Support\Locales;
use App\Support\ObjectStorage;
use App\Support\UserAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function edit()
    {
        $locales = Locales::supported();

        $titleRows = [];
        $subtitleRows = [];
        $footerTextRows = [];
        $footerHtmlRows = [];
        $aboutRows = [];
        foreach ($locales as $code => $info) {
            $titleRows[$code] = Setting::get("site_title_{$code}", '');
            $subtitleRows[$code] = Setting::get("site_subtitle_{$code}", '');
            $footerTextRows[$code] = Setting::get("footer_text_{$code}", '');
            $footerHtmlRows[$code] = Setting::get("footer_html_{$code}", '');
            $aboutRows[$code] = Setting::get("about_page_{$code}", '');
        }

        $users = User::query()->orderBy('email')->get();
        $currentUser = User::query()->find(session('admin_user_id'));

        return view('admin.settings', [
            'logoUrl'          => Setting::publicUrl(Setting::get('site_logo_key')),
            'faviconUrl'       => Setting::publicUrl(Setting::get('site_favicon_key')),
            'faviconSvgUrl'    => Setting::publicUrl(Setting::get('site_favicon_svg_key')),
            'favicon32Url'     => Setting::publicUrl(Setting::get('site_favicon_32_key')),
            'favicon180Url'    => Setting::publicUrl(Setting::get('site_favicon_180_key')),
            'favicon192Url'    => Setting::publicUrl(Setting::get('site_favicon_192_key')),
            'favicon512Url'    => Setting::publicUrl(Setting::get('site_favicon_512_key')),
            'twitterSite'      => Setting::get('twitter_site', ''),
            'themeColorLight'  => Setting::get('theme_color_light', '#f9fafb'),
            'themeColorDark'   => Setting::get('theme_color_dark', '#111827'),
            'defaultLocale'    => Locales::default(),
            'domainMappings'   => Locales::domainMappings(),
            'defaultTheme'     => Setting::get('default_theme', 'dark'),
            'postsPerPage'     => Setting::get('posts_per_page', '12'),
            'feedPostsCount'   => Setting::get('feed_posts_count', '10'),
            'postPathPrefix'   => Setting::get('post_path_prefix', 'p'),
            'shortIdLength'    => Setting::get('short_id_length', '6'),
            'shortIdUppercase' => (bool) Setting::get('short_id_uppercase'),
            'shortIdNumbers'   => (bool) Setting::get('short_id_numbers'),
            'hideTitleSection' => (bool) Setting::get('hide_title_section'),
            'hideFilterLabel'  => (bool) Setting::get('hide_filter_label'),
            'titleRows'          => $titleRows,
            'subtitleRows'       => $subtitleRows,
            'footerTextRows'     => $footerTextRows,
            'footerHtmlRows'     => $footerHtmlRows,
            'aboutRows'          => $aboutRows,
            'locales'            => $locales,
            'users'              => $users,
            'currentUser'        => $currentUser,
            'showPostAuthor'     => (bool) Setting::get('show_post_author'),
            'showPostPublished'  => (bool) Setting::get('show_post_published'),
            'showPostUpdated'    => (bool) Setting::get('show_post_updated'),
            'showPostAuthorInList'        => (bool) Setting::get('show_post_author_in_list'),
            'showPostPublishedInList'     => (bool) Setting::get('show_post_published_in_list'),
            'showPostUpdatedInList'       => (bool) Setting::get('show_post_updated_in_list'),
            'showPostDescriptionInList'   => (bool) Setting::get('show_post_description_in_list'),
            'postDescriptionInListMode'   => Setting::get('post_description_in_list_mode', 'excerpt'),
            'postDescriptionInListLength' => (int) Setting::get('post_description_in_list_length', '300'),
            'showPostDescriptionInFeed'   => (bool) Setting::get('show_post_description_in_feed', true),
            'postDescriptionInFeedMode'   => Setting::get('post_description_in_feed_mode', 'full'),
            'postDescriptionInFeedLength' => (int) Setting::get('post_description_in_feed_length', '300'),
            'siteTimezone'      => Setting::get('site_timezone', config('app.timezone')),
            'timezones'         => timezone_identifiers_list(),
            'apiAllowedIps'      => Setting::get('api_allowed_ips', ''),
            'aiGeneratePrompt'   => Setting::get('ai_generate_prompt', ''),
            'robotsEnabled'      => (bool) Setting::get('robots_enabled', true),
            'robotsContent'      => Setting::get('robots_content', "User-agent: *\nDisallow: /admin\nDisallow: /auth"),
            'adsEnabled'         => (bool) Setting::get('ads_enabled'),
            'adsContent'         => Setting::get('ads_content', ''),
            'llmsEnabled'        => (bool) Setting::get('llms_enabled'),
            'llmsFullEnabled'    => (bool) Setting::get('llms_full_enabled'),
            'sitemapEnabled'     => (bool) Setting::get('sitemap_enabled'),
            'customHead'         => Setting::get('custom_head', ''),
            'customCss'          => Setting::get('custom_css', ''),
            'customJs'           => Setting::get('custom_js', ''),
        ]);
    }

    public function update(Request $request)
    {
        $supportedLocales = array_keys(Locales::supported());

        $validated = $request->validate([
            'logo'                  => ['nullable', 'file', new ImageFile(['jpeg', 'png', 'webp', 'gif', 'svg', 'avif']), 'max:2048'],
            'remove_logo'           => ['nullable', 'boolean'],
            'favicon'               => ['nullable', 'file', new ImageFile(['png', 'ico', 'svg', 'webp']), 'max:512'],
            'remove_favicon'        => ['nullable', 'boolean'],
            'twitter_site'          => ['nullable', 'string', 'max:64'],
            'theme_color_light'     => ['nullable', 'string', 'max:7', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'theme_color_dark'      => ['nullable', 'string', 'max:7', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'default_locale'        => ['required', 'string', 'in:'.implode(',', $supportedLocales)],
            'domains'               => ['nullable', 'array'],
            'domains.*.domain'      => ['nullable', 'string', 'max:255'],
            'domains.*.locale'      => ['nullable', 'string', 'in:'.implode(',', $supportedLocales)],
            'posts_per_page'        => ['required', 'integer', 'min:1', 'max:100'],
            'feed_posts_count'      => ['required', 'integer', 'min:1', 'max:100'],
            'post_path_prefix'      => ['nullable', 'string', 'max:16', 'regex:/^[a-z0-9_-]+$/'],
            'short_id_length'       => ['required', 'integer', 'min:3', 'max:32'],
            'short_id_uppercase'    => ['nullable', 'boolean'],
            'short_id_numbers'      => ['nullable', 'boolean'],
            'hide_title_section'    => ['nullable', 'boolean'],
            'hide_filter_label'     => ['nullable', 'boolean'],
            'default_theme'         => ['required', 'string', 'in:dark,light'],
            'ai_generate_prompt'    => ['nullable', 'string', 'max:20000'],
            'robots_enabled'        => ['nullable', 'boolean'],
            'robots_content'        => ['nullable', 'string', 'max:5000'],
            'ads_enabled'           => ['nullable', 'boolean'],
            'ads_content'           => ['nullable', 'string', 'max:5000'],
            'llms_enabled'          => ['nullable', 'boolean'],
            'llms_full_enabled'     => ['nullable', 'boolean'],
            'sitemap_enabled'       => ['nullable', 'boolean'],
            'custom_head'           => ['nullable', 'string', 'max:50000'],
            'custom_css'            => ['nullable', 'string', 'max:50000'],
            'custom_js'             => ['nullable', 'string', 'max:50000'],
            'show_post_author'      => ['nullable', 'boolean'],
            'show_post_published'   => ['nullable', 'boolean'],
            'show_post_updated'     => ['nullable', 'boolean'],
            'show_post_author_in_list'       => ['nullable', 'boolean'],
            'show_post_published_in_list'    => ['nullable', 'boolean'],
            'show_post_updated_in_list'      => ['nullable', 'boolean'],
            'show_post_description_in_list'  => ['nullable', 'boolean'],
            'post_description_in_list_mode'  => ['nullable', 'string', 'in:excerpt,full'],
            'post_description_in_list_length'=> ['nullable', 'integer', 'min:1', 'max:2000'],
            'show_post_description_in_feed'  => ['nullable', 'boolean'],
            'post_description_in_feed_mode'  => ['nullable', 'string', 'in:excerpt,full'],
            'post_description_in_feed_length'=> ['nullable', 'integer', 'min:1', 'max:2000'],
            'site_timezone'          => ['nullable', 'string', 'max:64'],
            'api_token_action'       => ['nullable', 'string', 'in:generate,regenerate,revoke'],
            'api_allowed_ips'       => ['nullable', 'string', 'max:10000'],
            'users'                 => ['nullable', 'array'],
            'users.*.email'         => ['nullable', 'string', 'max:255'],
            'users.*.display_name'  => ['nullable', 'string', 'max:255'],
            'users.*.url'           => ['nullable', 'url:http,https', 'max:2048'],
            'users.*.twitter'       => ['nullable', 'string', 'max:64'],
            'users.*.remove'        => ['nullable', 'boolean'],
            'new_user_email'        => ['nullable', 'string', 'max:255'],
            'new_user_display_name' => ['nullable', 'string', 'max:255'],
            'new_user_url'          => ['nullable', 'url:http,https', 'max:2048'],
            'new_user_twitter'      => ['nullable', 'string', 'max:64'],
        ]);

        // Per-locale fields
        foreach ($supportedLocales as $locale) {
            $request->validate([
                "site_title_{$locale}"    => ['nullable', 'string', 'max:120'],
                "site_subtitle_{$locale}" => ['nullable', 'string', 'max:200'],
                "footer_text_{$locale}"   => ['nullable', 'string', 'max:10000'],
                "footer_html_{$locale}"   => ['nullable', 'string', 'max:10000'],
                "about_page_{$locale}"    => ['nullable', 'string', 'max:20000'],
            ]);
        }

        // API IP allowlist — validate each entry before any settings are persisted
        $allowedIps = trim((string) ($validated['api_allowed_ips'] ?? ''));

        foreach (IpWhitelist::normalize($allowedIps) as $entry) {
            if (! IpWhitelist::isValidEntry($entry)) {
                throw ValidationException::withMessages([
                    'api_allowed_ips' => [__('messages.settings_api_allowed_ips_invalid', ['ip' => $entry])],
                ]);
            }
        }

        // Website timezone — validate against the PHP timezone list before persisting
        $timezone = trim((string) ($validated['site_timezone'] ?? ''));
        if ($timezone !== '' && ! in_array($timezone, timezone_identifiers_list(), true)) {
            throw ValidationException::withMessages([
                'site_timezone' => [__('messages.settings_site_timezone_invalid')],
            ]);
        }

        if ($request->boolean('remove_logo')) {
            $this->deleteCurrent('site_logo_key');
        }
        if ($request->hasFile('logo')) {
            $this->deleteCurrent('site_logo_key');
            $key = $this->storeAsset($request->file('logo'), 'branding/logo');
            Setting::put('site_logo_key', $key);
        }

        if ($request->boolean('remove_favicon')) {
            $this->deleteFaviconSet();
        } elseif ($request->hasFile('favicon')) {
            $this->deleteFaviconSet();
            $this->storeFavicon($request->file('favicon'));
        }

        // X/Twitter site handle
        $twitterSite = trim((string) ($validated['twitter_site'] ?? ''));
        if ($twitterSite !== '') {
            Setting::put('twitter_site', $twitterSite);
        } else {
            Setting::forget('twitter_site');
        }

        // Theme colors (empty resets to the default)
        foreach (['theme_color_light', 'theme_color_dark'] as $colorKey) {
            $colorValue = trim((string) ($validated[$colorKey] ?? ''));
            if ($colorValue !== '') {
                Setting::put($colorKey, $colorValue);
            } else {
                Setting::forget($colorKey);
            }
        }

        Setting::put('default_locale', $validated['default_locale']);

        // Domain => default language mappings
        $domainMappings = [];
        foreach ((array) $request->input('domains', []) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }
            $rawDomain = trim((string) ($row['domain'] ?? ''));
            $rawLocale = trim((string) ($row['locale'] ?? ''));
            if ($rawDomain === '' && $rawLocale === '') {
                continue;
            }
            if ($rawDomain === '' || ! Locales::isValidDomain($rawDomain)) {
                throw ValidationException::withMessages([
                    "domains.{$index}.domain" => [__('messages.settings_domain_invalid', ['domain' => $rawDomain])],
                ]);
            }
            $locale = Locales::normalize($rawLocale);
            if ($locale === null) {
                throw ValidationException::withMessages([
                    "domains.{$index}.locale" => [__('messages.settings_domain_locale_invalid')],
                ]);
            }
            $domain = Locales::normalizeDomain($rawDomain);
            $domainMappings[$domain] = $locale;
        }
        if ($domainMappings !== []) {
            $rows = [];
            foreach ($domainMappings as $domain => $locale) {
                $rows[] = ['domain' => $domain, 'locale' => $locale];
            }
            Setting::put('domain_locales', json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            Setting::forget('domain_locales');
        }

        Setting::put('default_theme', $validated['default_theme']);
        Setting::put('posts_per_page', (string) $validated['posts_per_page']);
        Setting::put('feed_posts_count', (string) $validated['feed_posts_count']);
        Setting::put('short_id_length', (string) $validated['short_id_length']);

        if ($request->has('short_id_uppercase') && $request->input('short_id_uppercase') === '1') {
            Setting::put('short_id_uppercase', '1');
        } else {
            Setting::forget('short_id_uppercase');
        }

        if ($request->has('short_id_numbers') && $request->input('short_id_numbers') === '1') {
            Setting::put('short_id_numbers', '1');
        } else {
            Setting::forget('short_id_numbers');
        }

        // Post path prefix
        $prefix = trim((string) ($validated['post_path_prefix'] ?? ''));
        if ($prefix !== '' && $prefix !== 'p') {
            Setting::put('post_path_prefix', $prefix);
        } else {
            Setting::forget('post_path_prefix');
        }

        // Hide title section
        if ($request->has('hide_title_section') && $request->input('hide_title_section') === '1') {
            Setting::put('hide_title_section', '1');
        } else {
            Setting::forget('hide_title_section');
        }

        // Hide filter label
        if ($request->has('hide_filter_label') && $request->input('hide_filter_label') === '1') {
            Setting::put('hide_filter_label', '1');
        } else {
            Setting::forget('hide_filter_label');
        }

        // Per-locale title, subtitle & footer HTML
        foreach ($supportedLocales as $locale) {
            $titleVal = trim((string) ($request->input("site_title_{$locale}", '')));
            $subVal   = trim((string) ($request->input("site_subtitle_{$locale}", '')));
            if ($titleVal !== '') {
                Setting::put("site_title_{$locale}", $titleVal);
            } else {
                Setting::forget("site_title_{$locale}");
            }
            if ($subVal !== '') {
                Setting::put("site_subtitle_{$locale}", $subVal);
            } else {
                Setting::forget("site_subtitle_{$locale}");
            }
            $footerTextVal = trim((string) ($request->input("footer_text_{$locale}", '')));
            if ($footerTextVal !== '') {
                Setting::put("footer_text_{$locale}", $footerTextVal);
            } else {
                Setting::forget("footer_text_{$locale}");
            }
            $footerVal = trim((string) ($request->input("footer_html_{$locale}", '')));
            if ($footerVal !== '') {
                Setting::put("footer_html_{$locale}", $footerVal);
            } else {
                Setting::forget("footer_html_{$locale}");
            }
            $aboutVal = trim((string) ($request->input("about_page_{$locale}", '')));
            if ($aboutVal !== '') {
                Setting::put("about_page_{$locale}", $aboutVal);
            } else {
                Setting::forget("about_page_{$locale}");
            }
        }

        // API IP allowlist
        if ($allowedIps !== '') {
            Setting::put('api_allowed_ips', $allowedIps);
        } else {
            Setting::forget('api_allowed_ips');
        }

        // AI Generate Prompt
        $aiPrompt = trim((string) ($request->input('ai_generate_prompt', '')));
        if ($aiPrompt !== '') {
            Setting::put('ai_generate_prompt', $aiPrompt);
        } else {
            Setting::forget('ai_generate_prompt');
        }

        // Custom HTML — head injection, inline CSS, inline JavaScript
        $customHead = trim((string) ($request->input('custom_head', '')));
        if ($customHead !== '') {
            Setting::put('custom_head', $customHead);
        } else {
            Setting::forget('custom_head');
        }
        $customCss = trim((string) ($request->input('custom_css', '')));
        if ($customCss !== '') {
            Setting::put('custom_css', $customCss);
        } else {
            Setting::forget('custom_css');
        }
        $customJs = trim((string) ($request->input('custom_js', '')));
        if ($customJs !== '') {
            Setting::put('custom_js', $customJs);
        } else {
            Setting::forget('custom_js');
        }

        // Web Standards — robots.txt
        if ($request->has('robots_enabled') && $request->input('robots_enabled') === '1') {
            Setting::put('robots_enabled', '1');
        } else {
            Setting::forget('robots_enabled');
        }
        $robotsContent = trim((string) ($request->input('robots_content', '')));
        if ($robotsContent !== '') {
            Setting::put('robots_content', $robotsContent);
        } else {
            Setting::forget('robots_content');
        }

        // Web Standards — ads.txt
        if ($request->has('ads_enabled') && $request->input('ads_enabled') === '1') {
            Setting::put('ads_enabled', '1');
        } else {
            Setting::forget('ads_enabled');
        }
        $adsContent = trim((string) ($request->input('ads_content', '')));
        if ($adsContent !== '') {
            Setting::put('ads_content', $adsContent);
        } else {
            Setting::forget('ads_content');
        }

        // Web Standards — llms.txt
        if ($request->has('llms_enabled') && $request->input('llms_enabled') === '1') {
            Setting::put('llms_enabled', '1');
        } else {
            Setting::forget('llms_enabled');
        }

        // Web Standards — llms-full.txt
        if ($request->has('llms_full_enabled') && $request->input('llms_full_enabled') === '1') {
            Setting::put('llms_full_enabled', '1');
        } else {
            Setting::forget('llms_full_enabled');
        }

        // Web Standards — sitemap.xml
        if ($request->has('sitemap_enabled') && $request->input('sitemap_enabled') === '1') {
            Setting::put('sitemap_enabled', '1');
        } else {
            Setting::forget('sitemap_enabled');
        }

        // Post author & date/time display
        if ($request->has('show_post_author') && $request->input('show_post_author') === '1') {
            Setting::put('show_post_author', '1');
        } else {
            Setting::forget('show_post_author');
        }

        if ($request->has('show_post_published') && $request->input('show_post_published') === '1') {
            Setting::put('show_post_published', '1');
        } else {
            Setting::forget('show_post_published');
        }

        if ($request->has('show_post_updated') && $request->input('show_post_updated') === '1') {
            Setting::put('show_post_updated', '1');
        } else {
            Setting::forget('show_post_updated');
        }

        // List-page (front page & search) post author & date/time display
        if ($request->has('show_post_author_in_list') && $request->input('show_post_author_in_list') === '1') {
            Setting::put('show_post_author_in_list', '1');
        } else {
            Setting::forget('show_post_author_in_list');
        }

        if ($request->has('show_post_published_in_list') && $request->input('show_post_published_in_list') === '1') {
            Setting::put('show_post_published_in_list', '1');
        } else {
            Setting::forget('show_post_published_in_list');
        }

        if ($request->has('show_post_updated_in_list') && $request->input('show_post_updated_in_list') === '1') {
            Setting::put('show_post_updated_in_list', '1');
        } else {
            Setting::forget('show_post_updated_in_list');
        }

        // Post description on list pages (front page & search)
        if ($request->has('show_post_description_in_list') && $request->input('show_post_description_in_list') === '1') {
            Setting::put('show_post_description_in_list', '1');
        } else {
            Setting::forget('show_post_description_in_list');
        }
        Setting::put('post_description_in_list_mode', (string) ($validated['post_description_in_list_mode'] ?? 'excerpt'));
        Setting::put('post_description_in_list_length', (string) ($validated['post_description_in_list_length'] ?? 300));

        // Post description on feeds (Atom/RSS/JSON) — defaults to enabled, so store an explicit 0 when off
        Setting::put(
            'show_post_description_in_feed',
            ($request->has('show_post_description_in_feed') && $request->input('show_post_description_in_feed') === '1') ? '1' : '0'
        );
        Setting::put('post_description_in_feed_mode', (string) ($validated['post_description_in_feed_mode'] ?? 'full'));
        Setting::put('post_description_in_feed_length', (string) ($validated['post_description_in_feed_length'] ?? 300));

        // Website timezone
        if ($timezone !== '' && $timezone !== 'UTC') {
            Setting::put('site_timezone', $timezone);
        } else {
            Setting::forget('site_timezone');
        }

        // Users (authors) management
        $this->syncUsers($request);

        // Current user's own API token (RestAPI tab)
        $this->applyCurrentUserApiTokenAction($request);

        // Invalidate web-standards caches so they regenerate on next request
        \Illuminate\Support\Facades\Cache::forget('web_standards.llms_txt');
        \Illuminate\Support\Facades\Cache::forget('web_standards.llms_full_txt');
        \Illuminate\Support\Facades\Cache::forget('web_standards.sitemap_xml');

        // Clear caches so settings take effect immediately.
        // Application cache (settings themselves):
        Setting::flushCache();
        // Route cache: post_path_prefix is read at route-registration time in routes/web.php
        try {
            Artisan::call('route:clear');
        } catch (\Throwable) {
            // Non-critical — routes will pick up the prefix on next container restart
        }

        return redirect()->route('admin.settings.edit')
            ->with('status', __('messages.settings_saved'));
    }

    private function deleteCurrent(string $settingKey): void
    {
        $existing = Setting::get($settingKey);
        if ($existing) {
            ObjectStorage::disk()->delete($existing);
            Setting::forget($settingKey);
        }
    }

    /**
     * Delete every favicon variant (original + generated sizes).
     */
    private function deleteFaviconSet(): void
    {
        foreach ([
            'site_favicon_key',
            'site_favicon_svg_key',
            'site_favicon_32_key',
            'site_favicon_180_key',
            'site_favicon_192_key',
            'site_favicon_512_key',
        ] as $settingKey) {
            $this->deleteCurrent($settingKey);
        }
    }

    /**
     * Store the uploaded favicon and all generated variants.
     */
    private function storeFavicon(\Illuminate\Http\UploadedFile $file): void
    {
        $variants = FaviconProcessor::process($file);

        $map = [
            'original' => 'site_favicon_key',
            'svg'      => 'site_favicon_svg_key',
            '32'       => 'site_favicon_32_key',
            '180'      => 'site_favicon_180_key',
            '192'      => 'site_favicon_192_key',
            '512'      => 'site_favicon_512_key',
        ];

        foreach ($map as $variant => $settingKey) {
            if (! empty($variants[$variant])) {
                Setting::put($settingKey, $variants[$variant]);
            }
        }
    }

    /**
     * Normalize a X/Twitter handle for storage (no leading "@").
     */
    private static function normalizeTwitterHandle(?string $handle): ?string
    {
        $handle = trim((string) $handle);
        if ($handle === '') {
            return null;
        }

        $handle = ltrim($handle, '@');
        return $handle !== '' ? $handle : null;
    }

    private function syncUsers(Request $request): void
    {
        foreach ((array) $request->input('users', []) as $id => $row) {
            if (! is_numeric($id)) {
                continue;
            }

            $user = User::query()->find((int) $id);
            if (! $user) {
                continue;
            }

            if (! empty($row['remove'])) {
                $user->delete();
                continue;
            }

            $email = UserAuthorizer::normalizeEmail(trim((string) ($row['email'] ?? '')));
            if ($email === '') {
                throw ValidationException::withMessages([
                    'users.'.$id.'.email' => [__('messages.settings_users_email_required')],
                ]);
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'users.'.$id.'.email' => [__('messages.settings_users_email_invalid')],
                ]);
            }

            $duplicate = User::query()
                ->where('email', $email)
                ->whereKeyNot($user->id)
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'users.'.$id.'.email' => [__('messages.settings_users_email_taken')],
                ]);
            }

            $updates = [
                'email' => $email,
                'display_name' => trim((string) ($row['display_name'] ?? '')) ?: null,
                'url' => trim((string) ($row['url'] ?? '')) ?: null,
                'twitter_username' => self::normalizeTwitterHandle($row['twitter'] ?? ''),
            ];

            $user->update($updates);
        }

        $newEmail = UserAuthorizer::normalizeEmail(trim((string) $request->input('new_user_email', '')));
        if ($newEmail !== '') {
            if (! filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'new_user_email' => [__('messages.settings_users_email_invalid')],
                ]);
            }
            if (User::query()->where('email', $newEmail)->exists()) {
                throw ValidationException::withMessages([
                    'new_user_email' => [__('messages.settings_users_email_taken')],
                ]);
            }

            User::query()->create([
                'email' => $newEmail,
                'display_name' => trim((string) $request->input('new_user_display_name', '')) ?: null,
                'url' => trim((string) $request->input('new_user_url', '')) ?: null,
                'twitter_username' => self::normalizeTwitterHandle($request->input('new_user_twitter', '')),
            ]);
        }
    }

    /**
     * Apply a generate/regenerate/revoke action to the current admin user's
     * own API token (managed from the RestAPI settings tab).
     */
    private function applyCurrentUserApiTokenAction(Request $request): void
    {
        $action = trim((string) $request->input('api_token_action', ''));

        if (! in_array($action, ['generate', 'regenerate', 'revoke'], true)) {
            return;
        }

        $user = User::query()->find($request->session()->get('admin_user_id'));
        if (! $user) {
            return;
        }

        if ($action === 'revoke') {
            $user->revokeApiToken();
        } else {
            $user->generateApiToken();
        }
    }

    private function storeAsset(\Illuminate\Http\UploadedFile $file, string $prefix): string
    {
        $mime = ImageMime::ofUploadedFile($file) ?? $file->getMimeType();
        $ext = ImageMime::extension($mime);
        $key = $prefix.'/'.Str::uuid().'.'.$ext;
        ObjectStorage::disk()->putFileAs('', $file, $key, [
            'visibility'  => 'public',
            'ContentType' => $mime,
        ]);
        return $key;
    }
}
