# Product inbox (photos → researched draft products)

The owner drops photos into `product-inbox/<folder>/` and runs `/add-products` in Claude Code
(VS Code). Claude looks at the photos, researches similar products, writes the title, copy,
specs, SEO fields and starting price/MOQ, and uploads the result to the live site as a
**draft**. A person reviews and publishes it in Admin → Products.

How to use it: `product-inbox/README.md`. Standing rules (voice, SKUs, categories, pricing,
image style): `product-inbox/defaults.md`. Claude's steps: `.claude/skills/add-products/SKILL.md`.

## Flow

```
product-inbox/brown-belt/  photos + product.md (owner)
      │  /add-products (Claude Code, on the owner's PC)
      ▼
draft.json + research.md + final/01-front.jpg …
      │  php artisan products:push-drafts  (HTTPS, bearer token)
      ▼
POST /api/product-drafts on the live site → new product, status "draft"
      │  owner reviews in Admin → Products, approves images, clicks Publish
      ▼
live product
```

## Safety

- The endpoint is **off** (404) unless `PRODUCT_IMPORT_TOKEN` (≥ 32 characters) is set on the
  site. A wrong or missing token gets 401. It is rate-limited to 20 requests per minute.
- **Create-only.** It creates one new product per call, always `status = draft`, never published.
  If the SKU already exists (product or variant) it answers 409 and changes nothing. It never
  updates or deletes anything.
- The whole product is created in one transaction. If any image fails, nothing is kept.
- Images go through the normal pipeline (docs/IMAGES.md): private original, WebP display copy.
  Images marked `edited` (background removed, retouched) arrive as **pending review** and need
  approval. Unedited photos are approved.
- The reviewer note and the "draft imported" event are in Admin → Audit log (`product.draft_imported`).
- `products:push-drafts` only talks HTTPS (except `localhost` / `*.test`), never prints the token,
  only sends image files inside the product folder, and never reads or writes the local database.
- `keywords` and research notes stay in the folder. The site has no keywords field, and search
  engines ignore meta keywords; the keywords are used in the title, description and alt text instead.

## Setup (once)

1. Generate a token on your PC: `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` (64 characters).
2. **Live site** (Hostinger `.env`): `PRODUCT_IMPORT_TOKEN=<token>`, then `php artisan config:cache`
   if config is cached (docs/HOSTINGER.md).
3. **Your PC** (project `.env`): the same `PRODUCT_IMPORT_TOKEN=<token>` and
   `PRODUCT_IMPORT_URL=https://<live domain>`.
4. Deploy the code (commit, push, `git pull` on Hostinger). No migration is needed.
5. Test with one product: `php artisan products:push-drafts --dry-run`, then without `--dry-run`.

To switch the endpoint off, remove `PRODUCT_IMPORT_TOKEN` from the live `.env`. To rotate the
token, change it in both `.env` files.

## Commands

| Command | Does |
| --- | --- |
| `/add-products` (Claude Code) | Writes drafts for new folders, then pushes them. |
| `php artisan products:push-drafts --dry-run` | Checks every ready folder and shows what would be sent. |
| `php artisan products:push-drafts [--only=folder]` | Uploads ready folders. Success → `pushed.json`, folder moves to `_done/`. |

## Images

The site already resizes, converts to WebP and watermarks every image (docs/IMAGES.md). The house
style (white background, framing, per-type shot list) is in `product-inbox/defaults.md`. Getting
there needs two steps:

1. **Cut-out**: remove the background. Options:

   | Tool | Where it runs | Quality on leather goods | Cost / setup |
   | --- | --- | --- | --- |
   | remove.bg API | Cloud | Very good; handles belt holes and bag handles | Paid per image; API key. The site already has a provider for it (`IMAGE_PROVIDER=removebg`), so the admin's "Remove background" button works too. |
   | Photoroom API | Cloud | Very good; can also add a white background, padding and a soft shadow in one call | Paid per image; API key; a new provider class |
   | rembg (open source) | Your PC | Good; occasional rough edges on thin straps or shadows | Free; install Python + `pip install rembg` (about 200 MB of models) |
   | Canva (Pro) | Browser | Very good | One image at a time by hand: not automatic |

2. **House-style layout** (any cut-out tool): place the cut-out on a 2000 × 2000 white canvas,
   centred, filling about 85% of the longest side, with a soft shadow. This step runs locally with
   Intervention Image, which is already installed. It is planned, not yet built.

Generative "AI enhancement" (new lighting, invented lifestyle scenes) is not used for product
images. It can change the leather colour, grain, stitching or hardware (docs/IMAGES.md accuracy
policy). Edited images always arrive as drafts for approval.

The biggest quality gain is the photo itself. A light tent or two softboxes, a tripod at the same
height and distance, the same white sweep for every product, and no mixed daylight and room light.
With consistent photos, the cut-out and layout make every category look alike.
