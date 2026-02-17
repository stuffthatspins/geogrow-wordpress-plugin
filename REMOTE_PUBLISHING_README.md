# GEOGrow AI – Remote Publishing API

This plugin exposes an authenticated REST API that lets your remote app **create/update WordPress posts**, **upload images** (featured + inline), **set categories/tags**, and **schedule or cancel** publishing.

---

## Admin setup (WordPress)

Go to **WP Admin → GEOGrow AI → Setup**.

- **GEOGrow API Key**: set this (it’s used to authenticate remote publishing requests).
- **Remote Publishing Defaults** (optional):
  - **Default author**: used when the app does not send `author_id`.
  - **Default categories**: used when the app does not send `taxonomy.category`.

---

## Authentication (required)

All remote publishing endpoints require the GEOGrow API key and accept **either**:

- `X-API-Key: <GEOGrow API Key>` *(recommended)*
- `Authorization: Bearer <GEOGrow API Key>`

Use HTTPS.

---

## Endpoints (remote publishing)

Base: `/wp-json/geogrow-ai/v1`

### 1) Create / Update a post (idempotent upsert)

`POST /post/`

- **Idempotency**: `external_id` is required and is stored in post meta `_geogrow_ai_remote_external_id`.
  - Same `external_id` + same `post_type` → updates the existing post (no duplicates).

#### Request payload (fields)

**Required**
- `external_id` *(string)*: stable ID from your system.

**Common post fields**
- `post_type` *(string, default `post`)*: must be a public post type.
- `status` *(string, default `draft`)*: `draft | publish | pending | private | future`
- `title` *(string)*
- `slug` *(string)*
- `excerpt` *(string/html)*
- `content_html` *(string/html)*
- `author_id` *(int)*: WordPress user ID. If omitted/invalid, plugin uses the **default author** from Setup.

**Scheduling**
- `publish_at` *(string, optional)*: ISO-8601 datetime.
  - Examples: `2026-02-01T15:00:00Z`, `2026-02-01T10:00:00-05:00`
  - If no timezone is provided (e.g. `2026-02-01 10:00:00`), it is interpreted as the **site timezone**.
  - If `publish_at` is in the future and you send `status: "publish"`, the plugin automatically switches to `status: "future"` so WP schedules it.

**Taxonomies (categories/tags/etc)**
- `taxonomy` *(object)*: keys are taxonomy names, values are arrays of term IDs, slugs, or names.
  - `taxonomy.category`: categories
  - `taxonomy.post_tag`: tags
  - Any custom taxonomy name can be used if it exists.

If `taxonomy.category` is omitted/empty, the plugin applies **default categories** from Setup.

**Meta**
- `meta` *(object)*: custom fields to save via `update_post_meta()`.
  - For safety, only keys matching allowed prefixes are saved by default:
    - `_yoast_wpseo_`, `rank_math_`, `geogrow_`, `geogrow_ai_`

**Images (URL)**
- `images` *(array)*:
  - `remote_id` *(string, recommended)*: used for placeholder replacement + dedupe per post.
  - `url` *(string, required)*
  - `alt` *(string)*
  - `caption` *(string/html)*
  - `filename` *(string)*
  - `featured` *(bool)*: if true, sets featured image.

**Images (base64)**
- `images_base64` *(array)*:
  - `remote_id`, `alt`, `caption`, `filename`, `featured` (same meaning)
  - `mime` *(required)*: `image/jpeg | image/png | image/gif | image/webp`
  - `data` *(required)*: base64 string, raw base64 or a `data:` URI.

**Inline images (recommended)**

In `content_html`, include placeholders like:

```html
<img data-remote-id="hero" />
```

Then include a matching image entry:

```json
{ "remote_id": "hero", "url": "https://cdn.example.com/hero.jpg" }
```

The plugin sideloads the image and replaces the placeholder with a real `<img src="...">`.

#### Limits (defaults)
- Max images per request: 20
- Max image bytes: 10MB
- Allowed image types: jpg/png/gif/webp

---

### 2) List terms for dropdowns (categories/tags)

`GET /terms?taxonomy=category&hide_empty=0`

Query params:
- `taxonomy` *(string)*: `category` or `post_tag` (filterable allowlist)
- `hide_empty` *(0/1)*: default 0

Response:
- `terms[]`: `{ id, name, slug, parent, count }`
- `defaults`: default category IDs when taxonomy is `category` (so the app can preselect)

---

### 3) List authors for dropdowns

`GET /authors`

Returns users who can `edit_posts`:
- `authors[]`: `{ id, display_name, user_login }`
- `default_author_id`: the default author selected in Setup (or `null`)

---

### 4) Activity logs (publish auditing/debugging)

`GET /remote-publish/logs?limit=50`

Optional query params:
- `limit` *(1–200, default 50)*
- `external_id` *(string)*: filter by your external ID
- `post_id` *(int)*: filter by WordPress post ID
- `success` *(0/1)*: filter by success

Response:
- `logs[]` entries include: `id, action, external_id, post_id, post_type, status, success, message, request_ip, created_at`

Notes:
- The plugin logs every `POST /post/` call as:
  - `action: "post_upsert"` on success
  - `action: "post_error"` on validation/insert/update errors
- For safety, base64 image blobs (`images_base64[].data`) are stored as `"[redacted]"` in logs.

---

## Examples

### A) Create a draft with categories + featured image + inline image

```json
{
  "external_id": "abc-123",
  "post_type": "post",
  "status": "draft",
  "title": "My Remote Post",
  "slug": "my-remote-post",
  "excerpt": "Short summary",
  "content_html": "<p>Hello</p><p><img data-remote-id=\"hero\" /></p>",
  "taxonomy": {
    "category": [12, 34],
    "post_tag": ["AI", "GEO"]
  },
  "images": [
    {
      "remote_id": "hero",
      "url": "https://cdn.example.com/images/hero.jpg",
      "alt": "Hero image",
      "featured": true
    }
  ]
}
```

### B) Publish immediately

```json
{
  "external_id": "abc-123",
  "post_type": "post",
  "status": "publish"
}
```

### C) Schedule publishing

```json
{
  "external_id": "abc-123",
  "post_type": "post",
  "status": "publish",
  "publish_at": "2026-02-01T15:00:00Z"
}
```

### D) Cancel a scheduled post (unschedule)

```json
{
  "external_id": "abc-123",
  "post_type": "post",
  "status": "draft"
}
```

---

## Response format (POST /post/)

```json
{
  "success": true,
  "external_id": "abc-123",
  "post_id": 123,
  "post_url": "https://example.com/my-remote-post/",
  "updated": true,
  "post_type": "post",
  "status": "future",
  "scheduled": true,
  "publish_at": "2026-02-01T15:00:00+00:00",
  "media": [
    {
      "remote_id": "hero",
      "attachment_id": 456,
      "url": "https://example.com/wp-content/uploads/....jpg",
      "featured": true
    }
  ],
  "warnings": []
}
```

Errors return standard WP REST error JSON with an HTTP status code (e.g. 400/401/404/500).

---

## Notes for the remote app

- **To change status** (draft → publish, publish → draft/private, etc.): call `POST /post/` again with the same `external_id` and a new `status`.
- **To update categories/tags**: send `taxonomy` again; it overwrites terms for each taxonomy provided.
- **To update content/images**: send `content_html` and `images` again. Images are deduped per post by `remote_id` (stored on the attachment as `_geogrow_ai_remote_id`).

