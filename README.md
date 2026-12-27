# Social Tokenizator

A self-hosted, single-container image-sharing web app.

<!-- buttons -->
[![Stars](https://img.shields.io/github/stars/ivancarlosti/socialtokenizator?label=⭐%20Stars&color=gold&style=flat)](https://github.com/ivancarlosti/socialtokenizator/stargazers)
[![Watchers](https://img.shields.io/github/watchers/ivancarlosti/socialtokenizator?label=Watchers&style=flat&color=red)](https://github.com/sponsors/ivancarlosti)
[![Forks](https://img.shields.io/github/forks/ivancarlosti/socialtokenizator?label=Forks&style=flat&color=ff69b4)](https://github.com/sponsors/ivancarlosti)
[![Downloads](https://img.shields.io/github/downloads/ivancarlosti/socialtokenizator/total?label=Downloads&color=success)](https://github.com/ivancarlosti/socialtokenizator/releases)
[![GitHub commit activity](https://img.shields.io/github/commit-activity/m/ivancarlosti/socialtokenizator?label=Activity)](https://github.com/ivancarlosti/socialtokenizator/pulse)
[![GitHub Issues](https://img.shields.io/github/issues/ivancarlosti/socialtokenizator?label=Issues&color=orange)](https://github.com/ivancarlosti/socialtokenizator/issues)  
[![License](https://img.shields.io/github/license/ivancarlosti/socialtokenizator?label=License)](LICENSE)
[![GitHub last commit](https://img.shields.io/github/last-commit/ivancarlosti/socialtokenizator?label=Last%20Commit)](https://github.com/ivancarlosti/socialtokenizator/commits)
[![Security](https://img.shields.io/badge/Security-View%20Here-purple)](https://github.com/ivancarlosti/socialtokenizator/security)
[![Code of Conduct](https://img.shields.io/badge/Code%20of%20Conduct-2.1-4baaaa)](https://github.com/ivancarlosti/socialtokenizator?tab=coc-ov-file)
<!-- endbuttons -->

## Table of contents

0. [Overview](#overview)
1. [Architecture](#architecture)
2. [Quick start](#quick-start)
   - [Bundled MariaDB (all-in-one)](#bundled-mariadb-all-in-one)
3. [Configuration reference (`.env`)](#configuration-reference-env)
4. [Object storage setup](#object-storage-setup)
   - [Cloudflare R2](#cloudflare-r2-setup)
   - [AWS S3](#aws-s3-setup)
5. [Authentication modes](#authentication-modes)
   - [`account` + reCAPTCHA](#auth_methodaccount)
   - [`keycloak` (OIDC SSO)](#auth_methodkeycloak)
6. [Users & authors](#users--authors)
7. [AI Translation](#ai-translation)
8. [AI Generation](#ai-generation)
9. [Post URL prefix](#post-url-prefix)
10. [Categories](#categories)
11. [Admin settings](#admin-settings)
12. [REST API](#rest-api)
13. [Dark / light mode](#dark--light-mode)
14. [Reverse-proxy examples](#reverse-proxy-examples)
15. [Operating the app](#operating-the-app)
16. [Troubleshooting](#troubleshooting)
17. [Repository layout](#repository-layout)

---

## Overview

- Public, anonymous browsing — every image gets a stable, shareable UUID URL.
- Private uploads behind a pluggable auth layer (`account` / `keycloak`).
- Uploads accept **JPG, PNG, WebP, GIF, and AVIF** images (max 32 MB).
- Object storage on **Cloudflare R2** or **AWS S3** (S3-compatible).
- MariaDB / MySQL for metadata, tags, categories, and source links.
- Server-rendered Open Graph + Twitter Card tags so links unfurl perfectly on X and Facebook.
- Seven-language UI matching [ivancarlosti/sync](https://github.com/ivancarlosti/sync) (`en_US`, `pt_BR`, `es_MX`, `fr_FR`, `h_CN`, `hi_IN`, `ar_SA`), including RTL Arabic, with AI-powered translation and batch translation of existing posts.
- Per-domain default language routing configured in admin settings (e.g. `domain.com` → one language, `domain2.net` → another).
- Dark and light theme with auto-detection and manual toggle.
- Designed to live behind a reverse proxy (Nginx, Traefik, Caddy…).

The Docker image is published from this repo's GitHub Actions to:

```
ghcr.io/ivancarlosti/socialtokenizator:latest
```

`docker compose` **pulls** that image — it does not build it.

---

## Architecture

```
                        ┌────────────────────────┐
   browser  ─── HTTPS ──┤   reverse proxy (you)  │── HTTP ──┐
                        └────────────────────────┘          │
                                                            ▼
                                            ┌──────────────────────────────┐
                                            │  app container (this image)  │
                                            │  nginx + php-fpm + Laravel   │
                                            └──────────────┬───────────────┘
                                                           │ MySQL protocol (TCP)
                                                           ▼
                                            ┌──────────────────────────────┐
                                            │  MariaDB / MySQL             │
                                            │  bundled or external         │
                                            │  (docker-compose-bundle.yml) │
                                            └──────────────────────────────┘

                               Cloudflare R2 / AWS S3 (object storage, public read URL)
                               ▲                                          ▲
                               └── PUTs from app on upload                └── GETs from browsers
```

- The app container exposes only port **80** internally; the host port (default `8080`) is set by `PORT`.
- Image bytes never live in the container or in MariaDB — only the object-storage key + metadata.
- `docker/docker-compose.yml` does **not** include a database service — you point the app at an existing one via `DB_HOST`.
- `docker/docker-compose-bundle.yml` is the all-in-one alternative: it adds a local **MariaDB** container with a persistent volume.

---

## Quick start

Prerequisites:

- Linux host with **Docker** + **Docker Compose v2.24+** (needed for the optional `.env` entry in `env_file`).
- A Cloudflare account (free tier is enough) with R2 enabled, **or** an AWS account with an S3 bucket.
- A reverse proxy in front of the app for HTTPS (recommended).

Steps:

```bash
# 1. Get just the deploy folder
git clone https://github.com/ivancarlosti/socialtokenizator.git
cd socialtokenizator/docker

# 2. Configure (optional — .env.example already provides the defaults;
#    copy it to .env to override credentials, storage keys, AUTH_METHOD, etc.)
cp .env.example .env
$EDITOR .env

# 3. Generate APP_KEY (one-off)
echo "base64:$(openssl rand -base64 32)"
# Paste the output into APP_KEY= in your .env (include the "base64:" prefix!)

# 4. Pull and run
docker compose pull
docker compose up -d
```

Visit `http://<host>:8080` (or your proxied domain). On first boot the app waits for the database to be reachable, runs migrations, then starts serving.

`docker-compose.yml` reads `.env.example` first and your `.env` second, so the stack boots with the documented defaults even if you never create a `.env` — a `.env` is only needed to override values (credentials, storage keys, auth).

### Bundled MariaDB (all-in-one)

No external database? Use `docker-compose-bundle.yml` instead of `docker-compose.yml` (both bind `PORT`, so run only one of them):

```bash
cd socialtokenizator/docker
cp .env.example .env          # set DB_PASSWORD, DB_ROOT_PASSWORD, storage keys, AUTH_METHOD…
docker compose -f docker-compose-bundle.yml pull
docker compose -f docker-compose-bundle.yml up -d
```

What it adds:

- a `mariadb` service (`mariadb:12.3.4` LTS, `utf8mb4`) with a healthcheck; the app only starts once it is ready;
- a named volume `mariadb-data` so data survives `docker compose down` / image upgrades (add `-v` to `down` to wipe it);
- `DB_HOST=mariadb` pinned for the app, while `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` and `DB_ROOT_PASSWORD` are shared with MariaDB from your `.env` (defaults: `socialtokenizator` / `stk` / `change-me` / `change-me-root` — change them).

The database is not published on the host; only the app can reach it.

---

## Configuration reference (`.env`)

All variables live in `/docker/.env`. The documented template is `/docker/.env.example` — it is always loaded first, and `.env` (when present) overrides it.

| Variable | Purpose |
|---|---|
| `APP_NAME` | Display name shown in the header and `<title>` |
| `APP_ENV` | `production` recommended |
| `APP_DEBUG` | `false` in production (otherwise stack traces leak) |
| `APP_KEY` | Laravel encryption key. Generate as shown in *Quick start* |
| `APP_URL` | Public URL; drives generated links and OG tags |
| `PORT` | Host port mapped to the app container's port 80 (default `8080`) |
| `DOMAIN` | Used by reverse-proxy snippets (Traefik labels, etc.) |
| `LOG_CHANNEL` / `LOG_LEVEL` | Logs go to container stderr by default |
| `SESSION_SECURE_COOKIE` | `true` when serving over HTTPS |
| `TRUSTED_PROXY_HOPS` | Number of reverse proxies in front of the app (default `0`; `1` for a single nginx/Caddy/Traefik, `2` behind a CDN) |
| `TRUSTED_PROXIES` | Optional comma-separated proxy IPs/CIDRs; takes precedence over `TRUSTED_PROXY_HOPS` |
| `DB_HOST` … `DB_PASSWORD` | Database connection — point these at your external MariaDB/MySQL server (with `docker-compose-bundle.yml`, `DB_HOST` is pinned to `mariadb` and the rest also bootstrap the bundled database) |
| `DB_ROOT_PASSWORD` | Root password of the bundled MariaDB (`docker-compose-bundle.yml` only) |
| `FILESYSTEM_DISK` | Object-storage backend: `r2` (Cloudflare R2, default) or `s3` (AWS S3) |
| `R2_ACCESS_KEY_ID` / `R2_SECRET_ACCESS_KEY` | R2 API token credentials (when `FILESYSTEM_DISK=r2`) |
| `R2_BUCKET` | R2 bucket name |
| `R2_ENDPOINT` | `https://<account-id>.r2.cloudflarestorage.com` |
| `R2_PUBLIC_URL` | Public read URL for the R2 bucket (custom domain or `r2.dev`) |
| `R2_REGION` | Always `auto` for R2 |
| `AWS_ACCESS_KEY_ID` / `AWS_SECRET_ACCESS_KEY` | AWS IAM credentials (when `FILESYSTEM_DISK=s3`) |
| `AWS_SESSION_TOKEN` | Optional session token for temporary STS credentials |
| `AWS_BUCKET` | S3 bucket name |
| `AWS_DEFAULT_REGION` | S3 bucket region (e.g. `us-east-1`) |
| `AWS_ENDPOINT` | Optional custom S3 endpoint (LocalStack, MinIO, VPC endpoint); leave empty for AWS |
| `AWS_URL` | Optional public read URL (CloudFront/CDN/custom domain); falls back to the S3 object URL |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `true` for path-style URLs (LocalStack/MinIO), `false` for standard AWS virtual-hosted style |
| `AWS_ACL` | Leave empty for buckets with ACLs disabled (AWS default); set `public-read` for legacy ACL-based public buckets |
| `AUTH_METHOD` | `account` or `keycloak` (defaults to `account`) — see [Authentication modes](#authentication-modes) |
| `ACCOUNT_LOGIN` / `ACCOUNT_PASSWORD` | Comma-separated, index-aligned email/password lists for multiple users (only when `AUTH_METHOD=account`) |
| `RECAPTCHA_CLIENTID` / `RECAPTCHA_CLIENTSECRET` | Google reCAPTCHA v2 keys (only when `AUTH_METHOD=account`) |
| `KEYCLOAK_*` | OIDC config (only when `AUTH_METHOD=keycloak`). `KEYCLOAK_EMAIL_ACCOUNT` is a comma-separated allowlist of full emails and/or bare domains |
| `AI_API_KEY` | API key for AI translation (OpenAI-compatible; e.g. DeepSeek) |
| `AI_API_URL` | Base URL for AI chat completions API (e.g. `https://api.deepseek.com/v1`) |
| `AI_MODEL` | Model name for translation requests (e.g. `deepseek-v4-flash`) |

After changing `.env`, restart: `docker compose up -d` (Compose recreates the container if env changed).

---

## Object storage setup

Choose the backend with `FILESYSTEM_DISK` in `docker/.env`:

- `FILESYSTEM_DISK=r2` — Cloudflare R2 (default, existing deployments).
- `FILESYSTEM_DISK=s3` — AWS S3.

### Cloudflare R2 setup

1. **Create an R2 bucket**
   - Cloudflare dashboard → **R2** → **Create bucket** → name it (e.g. `socialtokenizator`).
   - Copy the bucket name into `R2_BUCKET`.

2. **Find your account-level S3 endpoint**
   - In the R2 overview page, copy the *S3 API* URL — it looks like
     `https://<account-id>.r2.cloudflarestorage.com`.
   - Put that into `R2_ENDPOINT`.

3. **Create an API token**
   - **R2** → **Manage R2 API Tokens** → **Create API token**.
   - Permissions: **Object Read & Write**.
   - Scope: limit to the bucket you just created.
   - Save the token. Cloudflare shows the **Access Key ID** and **Secret Access Key** once — copy both into `R2_ACCESS_KEY_ID` and `R2_SECRET_ACCESS_KEY`.

4. **Make the bucket readable on the public web**

   Choose one of:

   - **Custom domain (recommended)**
     - Bucket → **Settings** → **Public access** → **Connect Domain** → enter a subdomain you control on Cloudflare (e.g. `images.socialtokenizator.example.com`). Cloudflare provisions DNS + TLS.
     - Set `R2_PUBLIC_URL=https://images.socialtokenizator.example.com`.
   - **`r2.dev` subdomain (quick, not for production use)**
     - Bucket → **Settings** → **Public access** → enable **Allow Access** for the `pub-…r2.dev` URL.
     - Set `R2_PUBLIC_URL=https://pub-xxxxxxxx.r2.dev`.

5. **CORS (only if you ever fetch images via JS / cross-origin)**

   Bucket → **Settings** → **CORS Policy** → add your app domain to `AllowedOrigins`. Default install does not require CORS because images are referenced as `<img src>`.

6. **Verify**
   - After restart, upload an image (admin mode) and visit the image's detail page. The `<img src>` should resolve to `R2_PUBLIC_URL/images/<uuid>.<ext>` and load successfully.

### AWS S3 setup

1. **Create an S3 bucket**
   - In the AWS console, create a bucket in your preferred region and set `AWS_BUCKET` and `AWS_DEFAULT_REGION`.

2. **Create IAM credentials**
   - Create an IAM user/role with access to the bucket using `s3:PutObject`, `s3:GetObject`, and `s3:DeleteObject` (and `s3:ListBucket` if needed), then set `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY`. Add `AWS_SESSION_TOKEN` only for temporary credentials.

3. **Allow public reads**
   - **Recommended (ACLs disabled, the AWS default):** keep `AWS_ACL=` empty and grant public read through a bucket policy or serve the bucket through CloudFront (`AWS_URL=https://<distribution-domain>`).
   - **Legacy bucket ACLs:** if your bucket has ACLs enabled and you want objects to be public via `public-read`, set `AWS_ACL=public-read` and configure a public-read bucket policy / unblock public access as needed.

4. **Select S3 and restart**
   ```env
   FILESYSTEM_DISK=s3
   AWS_ACCESS_KEY_ID=...
   AWS_SECRET_ACCESS_KEY=...
   AWS_BUCKET=socialtokenizator
   AWS_DEFAULT_REGION=us-east-1
   # Optional: CloudFront/custom domain public URL. Leave empty to use
   # https://<bucket>.s3.<region>.amazonaws.com
   AWS_URL=
   ```
   Then run `docker compose up -d`.

   For S3-compatible services (LocalStack, MinIO), also set `AWS_ENDPOINT` and `AWS_USE_PATH_STYLE_ENDPOINT=true`.

5. **Verify**
   - Upload an image in admin mode and confirm the displayed URL resolves to `<AWS_URL or S3 endpoint>/images/<uuid>.<ext>` and loads in the browser.

---

## Authentication modes

Set with `AUTH_METHOD` in `.env`. Allowed values: `account` and `keycloak`. When unset or invalid, `account` is used. Restart the app after changing it.

Both modes share a user allowlist managed in **Admin → Settings → Users** — see [Users & authors](#users--authors).

### `AUTH_METHOD=account`

Email/password login backed by env vars. `ACCOUNT_LOGIN` and `ACCOUNT_PASSWORD` are comma-separated, index-aligned lists, so you can define several accounts:

```
AUTH_METHOD=account
ACCOUNT_LOGIN=admin@example.com,editor@example.com
ACCOUNT_PASSWORD=a-strong-password,another-strong-password
```

- `ACCOUNT_LOGIN[i]` is paired with `ACCOUNT_PASSWORD[i]`.
- The login form asks for an **email** and a **password**.
- Each password accepts plaintext (simplest) or a bcrypt hash. To generate a bcrypt hash locally:

```bash
docker run --rm ghcr.io/ivancarlosti/socialtokenizator:latest \
    php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT)."\n";' 'a-strong-password'
```

Optionally protect the form with **Google reCAPTCHA v2** ("I'm not a robot"):

1. Go to <https://www.google.com/recaptcha/admin/create>.
2. **reCAPTCHA type** → *Challenge (v2)* → *"I'm not a robot" checkbox*.
3. **Domains** → add the public domain you serve from.
4. Copy the **Site Key** into `RECAPTCHA_CLIENTID` and the **Secret Key** into `RECAPTCHA_CLIENTSECRET`.
5. Restart the app. The login form now renders the widget and the server validates the response.

Login URL: `https://<your-domain>/auth/login`.

### `AUTH_METHOD=keycloak`

OIDC code flow against a Keycloak realm. `KEYCLOAK_EMAIL_ACCOUNT` is a comma-separated allowlist. Each entry is either a full email address or a bare domain (any address under that domain is allowed):

```
KEYCLOAK_EMAIL_ACCOUNT=youremail@example.com,domain2.com,othermail@otherprovider.com
```

1. In Keycloak, open your realm (or create one) → **Clients** → **Create client**.
   - Client type: **OpenID Connect**
   - Client ID: `socialtokenizator` (or any value — must match `KEYCLOAK_CLIENT_ID`)
   - Client authentication: **On** (we use the confidential client flow)
   - Valid redirect URIs: `https://socialtokenizator.example.com/auth/keycloak/callback`
     (must exactly match `KEYCLOAK_REDIRECT_URI`)
   - Web origins: `https://socialtokenizator.example.com`
2. **Credentials** tab → copy the client secret → `KEYCLOAK_CLIENT_SECRET`.
3. Fill in `.env`:
   ```
   AUTH_METHOD=keycloak
   KEYCLOAK_BASE_URL=https://sso.example.com
   KEYCLOAK_REALM=YOURSSORealm
   KEYCLOAK_CLIENT_ID=socialtokenizator
   KEYCLOAK_CLIENT_SECRET=...
   KEYCLOAK_REDIRECT_URI=https://socialtokenizator.example.com/auth/keycloak/callback
   KEYCLOAK_EMAIL_ACCOUNT=youremail@example.com,domain2.com
   ```
4. Restart. Visiting `/admin` (or clicking *Login*) bounces to Keycloak and back. Users whose email matches the allowlist proceed to the Users allowlist check; everyone else gets `403`.
5. Logout uses RP-initiated logout (`/realms/<realm>/protocol/openid-connect/logout`).

---

## Users & authors

Every post can have an author. Authors are managed in **Admin → Settings → Users**, where you can add a user (email + optional display name), edit an existing user's email/display name, or remove a user. Each user can also have their own **API token** — generated, regenerated, or revoked from the same Users tab. Posts created through the REST API are attributed to the user whose token is used.

- The **display name** is what appears on posts. When it's empty, the **email address** is shown instead.
- On the **first ever login** (when the Users list is empty), the authenticated email is added automatically and all existing posts without an author are assigned to that first user (backward compatibility).
- After that, in both `account` and `keycloak` modes, a login is only accepted if the email is already present in the Users list. Otherwise the app refuses with "the administrator must add this user first".

You can independently control what appears on posts from **Admin → Settings → Appearance**:

| Option | Effect |
|---|---|
| **Show author on posts** | Show the author (display name or email) on post pages and in the feed. |
| **Show published date/time on posts** | Show the post's published date/time. |
| **Show updated date/time on posts** | Show the "updated at" date/time on modified posts. |

These details are also emitted as Open Graph/Twitter metadata (`article:author`, `article:published_time`, `article:modified_time`) and included in the X share text.

---

## AI Translation

The app supports one-click AI translation for headlines and descriptions in the admin panel. Every supported language field has **"Translate with AI"** links. When clicked, it sends the content from another already-filled field to an AI provider and fills the target field with the translation.

There is also **Admin → Batch translation** (`/admin/translate/batch`) to translate existing posts into languages they were not previously translated into. You choose a source language and one or more target languages; progress is persisted in the database after every item, so you can stop, reload, review/edit the results, and resume or retry failed items later. Batches can apply translations automatically or wait for review before applying.

### Setup

The translation feature uses the **OpenAI-compatible chat completions API**. Any provider that implements this standard works — OpenAI, DeepSeek, Groq, etc.

Add these variables to your `.env`:

```bash
# AI Translation (OpenAI-compatible API)
AI_API_KEY=sk-your-api-key-here
AI_API_URL=https://api.deepseek.com/v1
AI_MODEL=deepseek-v4-flash
```

### Example: DeepSeek

1. Sign up at <https://platform.deepseek.com>.
2. Generate an API key from the dashboard.
3. Use these values in your `.env`:

```
AI_API_KEY=sk-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
AI_API_URL=https://api.deepseek.com/v1
AI_MODEL=deepseek-v4-flash
```

4. Restart the app: `docker compose up -d`

The cheapest and fastest model for translation is `deepseek-v4-flash`. You can also use `deepseek-chat` for higher quality.

### How it works

1. In the upload or edit form, fill in one description field (e.g. English).
2. Next to an empty description field (e.g. Spanish), click **"Translate with AI"**.
3. The app calls `POST /admin/translate` which proxies the request to the AI API.
4. The AI returns only the translated text, which is placed into the target textarea.

The system prompt instructs the AI to preserve formatting, line breaks, and HTML tags during translation.

### Supported languages

The same seven locales shipped by [ivancarlosti/sync](https://github.com/ivancarlosti/sync) are supported. Hyphenated forms (`en-US`, `pt-BR`, …) are accepted as aliases.

| Locale code | Language | Direction |
|---|---|---|
| `en_US` | English (US) | LTR |
| `pt_BR` | Português (Brasil) | LTR |
| `es_MX` | Español (México) | LTR |
| `fr_FR` | Français (France) | LTR |
| `h_CN` | 中文（简体） | LTR |
| `hi_IN` | हिन्दी (भारत) | LTR |
| `ar_SA` | العربية (السعودية) | RTL |

---

## AI Generation

The app supports one-click AI post generation in the admin panel. On the **Upload** and **Edit** screens, a textarea lets you paste a press release or news article. Clicking **"Generate with AI"** sends the text to an AI provider, which returns headlines, descriptions (in all supported languages), and tags — all populated into the form fields for review before publishing.

It uses the same **OpenAI-compatible chat completions API** as translation (same `AI_API_KEY`, `AI_API_URL`, and `AI_MODEL` env vars). No additional configuration is required.

### How it works

1. Paste a press release or news article into the **"Generate with AI"** textarea on the Upload or Edit screen.
2. Click **"Generate with AI"**.
3. The app calls `POST /admin/generate` which sends the text + your custom prompt to the AI API.
4. The AI returns a structured JSON response with headlines, descriptions (per language), and tags.
5. All form fields are populated — you can review, edit, and manually submit when ready.

### Customizing the prompt

The AI generation prompt is fully configurable in **Admin → Settings → AI Generate Prompt**. Leave it empty to use the built-in default (shown below). The placeholder `{{INPUT_TEXT}}` is replaced with the user's pasted text at runtime.

The default prompt is:

```
**Role and Objective**
You are an expert Social Media Manager and PR Copywriter. Your task is to analyze a provided Press Release or News article and transform it into a short, highly engaging post suitable for a broad audience.

**Tone and Style**
Your writing should be **enthusiastic and slightly sensationalist**. Use a captivating, hype-driven tone to grab the reader's attention immediately. Make the news sound exciting, groundbreaking, and highly relevant, while still keeping the core message of the original text.

**Content Requirements**
For the Press Release or News article provided, you must generate:
1. **Title / Headline:** A catchy, click-worthy headline.
2. **Post Body:** 1 to 3 short paragraphs summarizing the news and highlighting the most exciting elements.
3. **Tags:** 3 to 8 relevant tags (lowercase, short phrases) for categorizing the post.

**Language Requirements**
You must provide the complete output in all supported languages:
- "pt_BR" — Brazilian Portuguese
- "en_US" — English (US)
- "es_MX" — Spanish (Mexico)
- "fr_FR" — French (France)
- "h_CN" — Chinese (Simplified)
- "hi_IN" — Hindi (India)
- "ar_SA" — Arabic (Saudi Arabia)

**Strict Privacy Constraints**
- **NO CONTACT DATA:** You must strictly filter out and completely omit any personal data, email addresses, phone numbers, or contact information related to the PR contact, the author, or the PR company that shared the news.
- Keep the focus solely on the product, event, or announcement itself.

**CRITICAL OUTPUT FORMAT**
You MUST respond with ONLY a valid JSON object. No markdown, no code fences, no explanations. The JSON structure must be exactly:

{
    "headlines": {
        "en_US": "English headline here",
        "pt_BR": "Portuguese headline here",
        "es_MX": "Spanish headline here"
    },
    "descriptions": {
        "en_US": "English description paragraphs here",
        "pt_BR": "Portuguese description paragraphs here",
        "es_MX": "Spanish description paragraphs here"
    },
    "tags": "tag1, tag2, tag3, tag4"
}

---
**Input Data:**
Here is the Press Release/News to process:
{{INPUT_TEXT}}
```

> **Tip:** To customize, copy the prompt above, paste it into **Admin → Settings → AI Generate Prompt**, modify as needed, and save. Keep `{{INPUT_TEXT}}` as the placeholder — it will be replaced with the user's pasted text.

---

## Post URL prefix

The default URL pattern for post detail pages is `/p/{uuid}`. You can change the `p` prefix in **Admin → Settings → Post URL prefix**. For example, setting it to `post` changes URLs to `/post/{uuid}`.

The old `/image/{uuid}` URLs automatically redirect (301) to the new pattern.

> **Note:** Changing the prefix requires clearing the route cache. Restart the container after saving: `docker compose restart`.

---

## Categories

Categories are managed in **Admin → Categories**. Each category has:

- **Handle** — a unique, lowercase identifier shared across all languages (e.g. `gaming-market`). Used in URLs for filtering.
- **Localized names** — one display name per supported language.

Categories appear as filter chips at the top of the homepage. Clicking a category filters the feed to show only images in that category. The "All" chip resets the filter.

### Adding a category

In **Admin → Categories**, fill in the handle and at least one localized name, then click **Add category**. The handle must be unique and contain only lowercase letters, numbers, hyphens, and underscores.

### Editing and deleting

Each existing category shows an inline edit form. You can change the handle or localized names and click **Save**. Deleting a category removes it from all associated images.

The image count next to each category shows how many images belong to it.

---

## Admin settings

All configurable options are in **Admin → Settings**. Changes take effect immediately after saving (except the post URL prefix — see [Post URL prefix](#post-url-prefix)).

| Setting | Description |
|---|---|
| **Site logo** | Replaces the header text. Accepts PNG, SVG, WEBP, JPG, GIF — max 2 MB. |
| **Favicon** | Browser tab icon. PNG, ICO, SVG, WEBP — max 512 KB. |
| **Default language** | Sets the global fallback locale for visitors. Supports all seven locales (`en_US`, `pt_BR`, `es_MX`, `fr_FR`, `h_CN`, `hi_IN`, `ar_SA`). |
| **Per-domain default language** | Maps request hostnames to a default language (exact matches or `*.example.com` wildcards). Hosts not listed use the global default; visitors can still switch manually. |
| **Posts per page** | Number of images shown per page in the feed (1–100). |
| **Post URL prefix** | URL segment for post detail pages (default: `p`). Changing to `post` makes URLs `/post/{uuid}`. Requires container restart. |
| **Hide title section** | When checked, the site title and subtitle are hidden at the top of the homepage. |
| **Hide "Filter by category" label** | When checked, the "Filter by category" text above the category chips is hidden; the category chips remain visible and functional. |
| **Site title & subtitle (per language)** | Customizable heading and tagline for each supported language. Falls back to `APP_NAME` if empty. |
| **Footer HTML** | Custom HTML or text displayed on the right side of the footer. Accepts HTML tags (max 10 000 characters). |
| **Footer links** | Up to 3 labeled links displayed in the footer. Leave both label and URL empty to remove a link. |
| **AI Generate Prompt** | Customizable system prompt for AI post generation. Uses `{{INPUT_TEXT}}` as placeholder. Leave empty to use the built-in default. See [AI Generation](#ai-generation) for the default prompt text. |
| **Show author on posts** | Toggles the author (display name or email) shown on post pages and in the feed. |
| **Show published date/time on posts** | Toggles the published date/time shown on posts. |
| **Show updated date/time on posts** | Toggles the "updated at" date/time shown on modified posts. |
| **Users** | Manages the login allowlist, author display names, and per-user API tokens. See [Users & authors](#users--authors) and [REST API](#rest-api). |

---

## REST API

SocialTokenizator provides a REST API for programmatic post creation, listing, and deletion. It uses Bearer token authentication — each user's token is generated in **Admin → Settings → Users**.

Full documentation: [**API.md**](API.md) — includes endpoint specs, request/response examples, and n8n workflow configurations.

Quick overview:

| Endpoint | Method | Description |
|---|---|---|
| `/api/categories` | `GET` | List all categories |
| `/api/posts` | `POST` | Create a post (file upload or image URL — server downloads and hosts it) |
| `/api/posts` | `GET` | List posts with filters, search, and pagination |
| `/api/posts/{uuid}` | `GET` | Get a single post by UUID |
| `/api/posts/{uuid}` | `DELETE` | Delete a post and its image |

Authentication: `Authorization: Bearer <token>` header.

Posts created through the API are automatically attributed to the user who owns the token. Each post response includes `author` (email + `display_name`) and `published_at` / `updated_at` timestamps. The legacy `created_at` / `updated_at` fields remain for backward compatibility.

### Image by URL

Both the REST API and the admin **Upload** page support posting an image by URL. Instead of uploading a file, you can paste a public image URL — the server downloads it, validates it, and stores it in the configured R2/S3 bucket (same as a file upload). This avoids hotlinking and keeps all images self-hosted.

---

## Dark / light mode

The app ships with a dark/light theme toggle in the navigation bar (sun/moon icon). By default it follows the browser's `prefers-color-scheme` setting. The user's choice is persisted in `localStorage` and survives page reloads.

The theme is implemented via CSS custom properties that switch between two color palettes — one for light mode (`:root`) and one for dark mode (`.dark` class). All UI components reference these variables, so both themes work consistently across every page.

---

## Reverse-proxy examples

The app honours `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Forwarded-Host`, `X-Forwarded-Port`, and `X-Real-IP`, but only from the proxies you explicitly trust:

- **`TRUSTED_PROXY_HOPS`** (default `0`) — number of proxies directly in front of the app. `0` ignores forwarded headers and uses the TCP peer. Set `1` for a single nginx/Caddy/Traefik, `2` when a CDN or load balancer sits in front of that proxy, and so on.
- **`TRUSTED_PROXIES`** (optional) — comma-separated proxy IPs/CIDRs. When set, it takes precedence over `TRUSTED_PROXY_HOPS` and forwarded headers are honoured only when the TCP peer matches. Use this when you know the proxy addresses and the hop count may vary. `*` trusts the directly connected peer only.
- Only trust forwarded headers (a non-zero hop count, or `TRUSTED_PROXIES`) when the app port cannot be reached directly — publish it on loopback or a private network. Otherwise a client can send its own `X-Forwarded-For` and choose the address the app records.
- When TLS terminates at the proxy, also set `APP_URL` to the public `https://…` URL and `SESSION_SECURE_COOKIE=true` so generated links and cookies stay on HTTPS.

Three starter snippets (all assume `TRUSTED_PROXY_HOPS=1`):

### Nginx (host system)

```nginx
server {
    listen 443 ssl http2;
    server_name socialtokenizator.example.com;

    # ssl_certificate     /etc/letsencrypt/live/.../fullchain.pem;
    # ssl_certificate_key /etc/letsencrypt/live/.../privkey.pem;

    client_max_body_size 32m;

    location / {
        proxy_pass         http://127.0.0.1:8080;
        proxy_http_version 1.1;
        proxy_set_header   Host              $host;
        proxy_set_header   X-Real-IP         $remote_addr;
        proxy_set_header   X-Forwarded-For   $proxy_add_x_forwarded_for;
        proxy_set_header   X-Forwarded-Proto $scheme;
        proxy_set_header   X-Forwarded-Host  $host;
        proxy_set_header   X-Forwarded-Port  $server_port;
    }
}
```

### Caddy

Caddy sets `X-Forwarded-For`, `X-Forwarded-Proto`, and `X-Forwarded-Host` automatically:

```caddyfile
socialtokenizator.example.com {
    reverse_proxy 127.0.0.1:8080
}
```

### Traefik (Docker labels)

Join the app container to your existing `proxy` network and add these labels to the `socialtokenizator` service:

```yaml
labels:
  - "traefik.enable=true"
  - "traefik.http.routers.socialtokenizator.rule=Host(`${DOMAIN}`)"
  - "traefik.http.routers.socialtokenizator.entrypoints=websecure"
  - "traefik.http.routers.socialtokenizator.tls.certresolver=le"
  - "traefik.http.services.socialtokenizator.loadbalancer.server.port=80"
```

---

## Operating the app

### Updating

```bash
cd /path/to/socialtokenizator/docker
docker compose pull
docker compose up -d
```

Migrations run automatically on container start.

Using `docker-compose-bundle.yml`? Keep `-f docker-compose-bundle.yml` on every command. The `mariadb` service is upgraded in place on top of the same volume (`MARIADB_AUTO_UPGRADE=1`); take a backup first.

### Logs

```bash
docker compose logs -f socialtokenizator
```

PHP-FPM, nginx, and the entrypoint script all stream to the container's stdout/stderr.

### Backups

- **Database** — external MariaDB/MySQL: use `mysqldump` or your preferred backup tool. Bundled MariaDB:
  ```bash
  docker compose -f docker-compose-bundle.yml exec mariadb \
      sh -c 'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" "$MARIADB_DATABASE"' > backup.sql
  ```
- **Images** — they live in Cloudflare R2 or AWS S3; use your provider's lifecycle / replication tools, or `rclone` against the S3-compatible endpoint, depending on your retention plan.

### Verifying social-share previews

After publishing an image:

- **Facebook**: <https://developers.facebook.com/tools/debug/> → enter the image page URL → *Scrape Again*.
- **X (Twitter)**: <https://cards-dev.twitter.com/validator>.

Both tools should show the image and description from your image detail page.

---

## Troubleshooting

| Symptom | Likely cause / fix |
|---|---|
| `502 Bad Gateway` on first boot | The app is still waiting for the database. `docker compose logs socialtokenizator` should show `Waiting for MySQL…`. Wait ~20 s. |
| `SQLSTATE[HY000] [2002]` | Database never became reachable. Check `DB_HOST`, `DB_PORT`, `DB_USERNAME`, and `DB_PASSWORD` in your `.env` (with the bundle, check `docker compose -f docker-compose-bundle.yml logs mariadb`). |
| `port is already allocated` on start | The other compose variant is already running. Stop it, or set a different `PORT`. |
| Bundled database empty after `docker compose down -v` | `-v` removes the `mariadb-data` volume. Drop `-v` to keep data across restarts. |
| Images return `403` from R2/S3 | Bucket public access not configured. For R2 enable the `r2.dev` URL or attach a custom domain and re-check `R2_PUBLIC_URL`; for S3 add a public-read bucket policy or CloudFront and re-check `AWS_URL`/`AWS_ACL`. |
| Images upload but display broken | Public URL mismatch (`R2_PUBLIC_URL` or `AWS_URL`). Open the image in a new tab — the URL should load directly. Also verify the IAM policy allows `s3:GetObject`/public reads. |
| OG/Twitter previews stale | Social platforms cache aggressively. Use the *Sharing Debugger* / *Card Validator* and click "scrape again". |
| Login at `/auth/login` returns 404 | `AUTH_METHOD` is not set to `account`, or the container hasn't been restarted after editing `.env`. |
| Login refused with "must add this user first" | The email is not yet in **Admin → Settings → Users**. Add it there (or sign in with the first account before adding more). |
| Keycloak callback returns `Invalid redirect_uri` | The URI configured in the Keycloak client must **exactly** match `KEYCLOAK_REDIRECT_URI` (scheme + host + path). |
| Every visitor appears as the proxy's IP | Set `TRUSTED_PROXY_HOPS=1` (or `2` behind a CDN/load balancer) or `TRUSTED_PROXIES`, and keep the app port reachable only through the proxy. |
| `419 Page Expired` on form posts | Likely a cookie / proxy issue. Make sure `APP_URL` matches the public scheme/host, `SESSION_SECURE_COOKIE` is `true` only over HTTPS, and the proxy forwards `X-Forwarded-Proto`. |
| `Unsupported cipher or incorrect key length` | The `APP_KEY` in your `.env` is missing the `base64:` prefix. It must be exactly `APP_KEY=base64:<key>`, not `APP_KEY=<key>`. Run `echo "base64:$(openssl rand -base64 32)"` to generate a valid one. After fixing, run `docker compose up -d` (not restart) to recreate the container. |

---

## Repository layout

```
/Dockerfile              ← image build (used by GitHub Actions; you don't run this locally)
/build/                  ← files baked into the image (nginx, php-fpm, supervisord, entrypoint)
/docker/                 ← what you actually deploy
    docker-compose.yml         ← app only, external database
    docker-compose-bundle.yml  ← app + local MariaDB (all-in-one)
    .env.example               ← configuration template (loaded by both)
/app /bootstrap /config /database /public /resources /routes /storage   ← Laravel application
/.github/workflows/      ← CI (do not edit)
```

Image releases are produced by `.github/workflows/release_build.yml` on every push to `main`. The workflow excludes `docker/`, `Dockerfile`, and `README.md` from the source-code release ZIP — that's expected.

<!-- footer -->
---

## 🧑‍💻 Consulting and technical support
* For personal support and queries, please submit a new issue to have it addressed.
* For commercial related questions, please [**contact me**][ivancarlos] for consulting costs.

[cc]: https://docs.github.com/en/communities/setting-up-your-project-for-healthy-contributions/adding-a-code-of-conduct-to-your-project
[contributing]: https://docs.github.com/en/articles/setting-guidelines-for-repository-contributors
[security]: https://docs.github.com/en/code-security/getting-started/adding-a-security-policy-to-your-repository
[support]: https://docs.github.com/en/articles/adding-support-resources-to-your-project
[it]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/configuring-issue-templates-for-your-repository#configuring-the-template-chooser
[prt]: https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/creating-a-pull-request-template-for-your-repository
[funding]: https://docs.github.com/en/articles/displaying-a-sponsor-button-in-your-repository
[ivancarlos]: https://ivancarlos.me
