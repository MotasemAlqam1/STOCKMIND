# Bilingual parts and product images

**Historical verification.** This report records the catalog and image feature checkpoint. The later jury rehearsal is summarized in the [v1.1.0 release notes](../CHANGELOG.md).

## Schema and clients

One additive migration adds nullable `parts.name_ar VARCHAR(255)`. It has no backfill or unique constraint. Existing `name`, SKU, OEM number, manufacturer, category, IDs, and the image column retain their stored values. New showcase parts should use English as the primary name and may supply an Arabic name. Historical primary names are read as stored.

Part JSON create and PATCH accept optional `name_ar`. PATCH omission keeps the stored value. An explicit null clears it. Catalog and supplier part searches match both names regardless of locale. Responses keep the primary name and append `name_ar`. Inventory and movement references, purchase-order lines, shipment worksheet labels, supplier relationships, Intelligence displays, and shared pickers use the Arabic name with primary fallback. Shipments retain their ID-only references where there was no name. AI grounding, stored conversations, and calculation inputs retain their existing contracts. Part images appear in the catalog and part details.

## Image API and storage

| Method | Path | Permission and behavior |
| --- | --- | --- |
| GET or HEAD | `/api/company/parts/{part}/image` | Existing `company.parts.view` permission and normal part visibility. Delivers authenticated image bytes with private no-store caching and nosniff. Missing, foreign, and unmanaged references are unavailable. |
| POST | `/api/company/parts/{part}/image` | Company Admin and `company.parts.manage`. Multipart form field `image` replaces the current image and returns the part resource. |
| DELETE | `/api/company/parts/{part}/image` | Company Admin and `company.parts.manage`. Clears the current image and returns the part resource. An already-empty part remains empty. |

The three routes isolate authenticated byte delivery and multipart or removal writes from existing JSON contracts. The audit counted 156 relevant routes, up from 153, and the same 46 permissions. The part resource exposes a relative `image_url` when it has an app-managed image reference. It keeps the physical path private. URL versions refresh browser rendering after a replacement. Access is checked on every request.

Uploads require matching extension, Fileinfo MIME, image-header type, and successful GD decoding. Accepted formats are JPEG, PNG, and WebP, with a maximum size of 2 MiB and maximum dimensions of 2048 × 2048. The application rewrites image pixels before storage and drops metadata and trailing bytes. Output is also limited to 2 MiB. It uses UUID filenames under server-controlled company and part directories on the private `part-images` Laravel disk. The default root is `storage/app/private/part-images`. Keep any `PART_IMAGES_ROOT` override private and outside the web root.

Image writes recheck the existing company, actor, entitlement, and permission rules under the company-first protocol. A reference changes only after storage succeeds. A failed database write cleans up its unused candidate. Replaced files are retired after commit, after checking that no other part references them. Unmanaged legacy references are ignored for delivery and skipped during file deletion. File and database storage are separate, so a process crash or inaccessible disk can still leave an unused file. Cleanup failures are logged and require reconciliation before removing any suspected orphan.

The PHP 8.2 runtime needs the bundled GD extension with JPEG, PNG, and WebP support and Fileinfo. Verification loaded GD in the disposable process only. No package was added. Configure PHP upload and request body limits to admit a 2 MiB file plus multipart framing. Missing GD blocks image upload while normal catalog JSON operations remain available.

The editor previews a locally selected file. Saving a new or edited part and saving its image are separate explicit actions. A failed image upload leaves the saved part and previous image intact. Retry from the image control after checking the result. There is no automatic mutation replay. The editor and catalog show a placeholder when image delivery fails.

## Verification

- Full Laravel regression on in-memory SQLite with GD passed with 164 tests and 3,185 assertions. The four new tests passed with 104 assertions covering legacy JSON clients, bilingual search and updates, the three codecs, invalid and oversized uploads, dimensions, role and tenant access, replacement and removal, shared references, and injected storage and database failures.
- An isolated MariaDB copy of a verified demo backup started with the old schema. After the single forward migration, all existing fields on all six original parts matched their pre-migration values, and all Arabic names were null. The original development and graduation databases were outside the run.
- Frontend lint, production build, and five frontend tests passed. The production build retained the guarded local preview's bundle size by loading Platform Payments on demand, using the established route loading pattern.
- Chrome 158 and Edge 158 passed real HTTP checks against the MariaDB copy. Both created a bilingual part, rendered its private image, searched in Arabic, verified locale fallback, handled a rejected replacement, replaced with WebP, and removed the image. Each covered eight part detail layouts at 390 and 1440 px across both languages and themes, and checked the mobile catalog and Platform Payments. Neither recorded an application console error or part-page overflow. The final copy had zero managed image files and zero image references, with the original 226 movements and 51 stock units. The owned local processes were stopped and the private test copy retained.
- PHP syntax checks for all 15 PHP paths and `git diff --check` passed.
- Browser evidence covered the create preview, part detail and mobile Arabic catalog. Raw captures remain in the private verification record.

## Dataset preparation

Use the guarded isolated seeding approach in the [baseline showcase audit](showcase-data-readiness.md). Supply `name` and a valid category for every part, optionally `name_ar`, and retain SKU mapping plus OEM, barcode, and manufacturer as separate values. Omit media keys from JSON. If images are included in a future import, validate their content and submit them through the authorized image workflow only after part IDs exist. Back up the database and private disk together when images are present. No real dataset or import tool was added.

## Historical checkpoint scope

`feat: add bilingual parts and private product images`

- `DESIGN.md`
- `backend/app/Http/Controllers/Api/Company/PartImageController.php`
- `backend/app/Http/Requests/Company/WarehouseCatalogMutation.php`
- `backend/app/Http/Resources/Company/InventoryResource.php`
- `backend/app/Http/Resources/Company/PartResource.php`
- `backend/app/Http/Resources/Company/SupplierPartResource.php`
- `backend/app/Models/Part.php`
- `backend/app/Services/Company/Intelligence/DemandAnalyticsService.php`
- `backend/app/Services/Company/Operations/PartImageService.php`
- `backend/app/Services/Company/Operations/PartService.php`
- `backend/app/Services/Company/Operations/SupplierPartService.php`
- `backend/config/filesystems.php`
- `backend/database/migrations/2026_12_12_000001_add_name_ar_to_parts_table.php`
- `backend/routes/stockmind-operations-api.php`
- `backend/tests/Feature/Company/BilingualPartImageTest.php`
- `backend/tests/Feature/Company/InventoryApiTestCase.php`
- `docs/bilingual-parts-images-verification.md`
- `frontend/src/App.jsx`
- `frontend/src/locales/ar.js`
- `frontend/src/pages/company/intelligence/IntelligenceAnalytics.jsx`
- `frontend/src/pages/company/intelligence/IntelligenceWorkspace.jsx`
- `frontend/src/pages/company/inventory/InventoryWorkspace.jsx`
- `frontend/src/pages/company/inventory/StockForm.jsx`
- `frontend/src/pages/company/operations/PartImage.jsx`
- `frontend/src/pages/company/operations/PartPages.jsx`
- `frontend/src/pages/company/operations/RecordPicker.jsx`
- `frontend/src/pages/company/operations/SupplierTerms.jsx`
- `frontend/src/pages/company/operations/fields.js`
- `frontend/src/pages/company/operations/part-image.css`
- `frontend/src/pages/company/procurement/PurchasingOrders.jsx`
- `frontend/src/pages/company/procurement/ShipmentWorksheets.jsx`
- `frontend/src/services/catalog.js`
- `frontend/src/utils/partPresentation.mjs`
- `frontend/tests/partPresentation.test.mjs`

This scope is relative to the opening worktree. DESIGN.md, the app routes and Arabic locale, IntelligenceAnalytics, InventoryWorkspace, and PurchasingOrders overlap earlier unstaged work. A standalone checkpoint requires that base or scoped partial staging.
