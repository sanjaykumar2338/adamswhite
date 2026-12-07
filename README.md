# SHIFTRIX SaaS

Laravel 12, React 18, Inertia and Tailwind application for activating SHIFTRIX NFC/QR products, redirecting scans to Google Reviews and reporting privacy-safe usage statistics.

## Included modules

- Secure registration, email verification, login and password recovery
- Complete English/French interface, validation and transactional-email localization
- Atomic one-time activation for CARD, PLATE and STAND products
- app-hosted tutorial for unactivated scans and immediate Google Reviews redirect after activation
- Super Admin tutorial video management with independent English/French MP4 uploads, previews, progress and fallback
- Product-aware Shiftrix Track activation at `app.shiftrix.io`, with manual ID entry and supplied product imagery
- Customer product dashboard, 7/30-day metrics, link editing and CSV export
- Owner/manager team roles with expiring email invitations
- Admin customer controls, inventory search, product reset and limits
- Idempotent, checksum-protected 31,500-row inventory importer

## Local setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm run dev
php artisan serve
```

Validate the protected production workbook without changing the database:

```bash
php artisan shiftrix:inventory:import /secure/path/workbook.xlsx --dry-run
```

After reviewing the report, import once with the same command without `--dry-run`. The file checksum prevents accidental repeat imports.

## Quality checks

```bash
php artisan test
npm run build
./vendor/bin/pint --test
npm run test:frontend
```

## Tutorial video management

The Super Admin opens **Tutorial Videos** / **Vidéos tutoriels** in the admin sidebar. Choosing an MP4, M4V, WebM, or Ogg video starts its upload immediately (up to 512 MB per file). The selected file is previewed during upload, and the current video remains live until storage and the database update succeed. An upload is checked for size, video format and file header on the server. Browser playback of WebM and Ogg depends on the customer's browser; MP4 with H.264 video and AAC audio is the most compatible choice. The application language selects the corresponding video. A missing upload uses the existing `public/videos/tutorial-<locale>.mp4` or `SHIFTRIX_TUTORIAL_VIDEO_URL` fallback. Removing an uploaded video deletes its file and shows the localized placeholder for that language, even when legacy fallback media exists; uploading again restores playback.

Uploaded media lives in `storage/app/public/tutorials/{en,fr}` and its current path is kept in the `system_settings` database table. Keep **both the database and `storage/app/public` persistent across deployments**. On the host, share that storage directory between releases, keep it writable by PHP, and run `php artisan storage:link` so `/public/storage` serves the videos. Do not include uploaded videos in a Git checkout or replace the storage directory during deployment. Back up the database and uploads together. No new migration is needed.

Namecheap [documents common shared hosting PHP limits of 1024 MB for both `post_max_size` and `upload_max_filesize`](https://www.namecheap.com/support/knowledgebase/article.aspx/9697/2219/php-modules-limits-and-extensions-on-shared-hosting-servers/), but the actual cPanel account settings must be checked. Set both values above the 512 MB application limit (for example 768 MB and 1024 MB), and ensure `max_execution_time` and the web server request limit permit the upload. The admin page reports the current PHP request limit and free filesystem space; cPanel **Statistics / Disk Usage** shows the account quota and remaining allowance, which this repository cannot read. Namecheap currently lists [20 GB for Stellar, unmetered for Stellar Plus and 50 GB for Stellar Business](https://www.namecheap.com/support/knowledgebase/article/10112/22/shared-hosting-plans-comparison/) and [limits multimedia storage to 10 GB on shared hosting](https://www.namecheap.com/support/knowledgebase/article.aspx/9541/2199/how-to-optimize-hosting-account-space/). Confirm the specific account's free space before uploading large files.

The approved NFC inventory source and generated factory workbook are deliberately ignored by Git because identifiers and factory data must not be published. The current canonical URL is `https://app.shiftrix.io/?id=CODE_ID`; the older Shopify/Cloudflare plan is retired. See [docs/NFC-CANONICAL-URL-MIGRATION.md](docs/NFC-CANONICAL-URL-MIGRATION.md), [docs/VALIDATION-AND-ARCHITECTURE.md](docs/VALIDATION-AND-ARCHITECTURE.md) and [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).
