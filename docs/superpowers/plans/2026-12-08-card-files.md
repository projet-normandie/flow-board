# Card Files Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Attach files to a card (upload, list, download, delete) from the card show modal, stored locally outside the web root.

**Architecture:** A `CardAttachment` Doctrine entity holds metadata; bytes live in a Flysystem local storage rooted at `%kernel.project_dir%/../picture` (same setup as vgr-sf). An application service validates/writes/deletes; a controller serves uploads and streamed downloads behind `CardVoter::VIEW`; the show modal gets a "Files" section and the timeline an "attachment added" item.

**Tech Stack:** Symfony 8.2, Doctrine ORM (attributes), `league/flysystem-bundle`, `league/flysystem-memory` (dev/test), Symfony Validator, Twig, PHPUnit 13, Zenstruck Foundry.

**Spec:** `docs/superpowers/specs/2026-12-08-card-files-design.md`

## Global Constraints

- `declare(strict_types=1);` in every PHP file; PSR-12; PHPStan level 9 must pass (`make qa`).
- Storage root: `%kernel.project_dir%/../picture`; file path inside storage: `cards/{cardId}/{uuid}.{ext}`.
- Max size: `2M` per file (Symfony `File` constraint `maxSize: '2M'`).
- Allowed MIME → extensions (single source of truth: `CardAttachment::ALLOWED_TYPES`):
  `image/png`→png, `image/jpeg`→jpg/jpeg, `image/gif`→gif, `image/webp`→webp, `application/pdf`→pdf,
  `application/msword`→doc, `application/vnd.openxmlformats-officedocument.wordprocessingml.document`→docx,
  `application/vnd.ms-excel`→xls, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`→xlsx,
  `application/vnd.ms-powerpoint`→ppt, `application/vnd.openxmlformats-officedocument.presentationml.presentation`→pptx,
  `application/vnd.oasis.opendocument.text`→odt, `application/vnd.oasis.opendocument.spreadsheet`→ods,
  `application/vnd.oasis.opendocument.presentation`→odp, `text/plain`→txt/csv/md, `text/csv`→csv, `text/markdown`→md, `application/zip`→zip.
- Stored extension: client extension (lowercased) if it is in the list for the **detected** MIME type, else the first extension of that list. Never trust the client MIME.
- Only ONE migration for the feature; it is generated but **not executed** by the implementer (the user runs it). Run `php bin/console doctrine:migrations:status` before any schema action. Record its version in `.claude/feature-status/card-files.md`.
- Update `.claude/feature-status/card-files.md` (Fichiers modifiés + État) at each task.
- Translations in both `translations/messages.fr.yaml` and `messages.en.yaml`, keys prefixed `attachment.`.

## Review Focus

1. Upload above PHP `upload_max_filesize` (currently `2M`, so a 2.1 MB file arrives as an invalid `UploadedFile`) → modal re-rendered with the "too large" error, never a 500. Test in Task 3.
2. Original filename with accents/quotes/spaces (`Devis été "final".pdf`) → download works, `Content-Disposition` built with `HeaderUtils::makeDisposition` and an ASCII fallback. Test in Task 3.
3. Physical file missing on disk → download returns 404, not 500. Test in Task 3.
4. User not member of the card's project → 403 on upload, download and delete. Test in Task 3.
5. Deleting the DB row when the file is already gone, or a storage error on delete → row still removed, error logged, no 500. Test in Task 2.

---

### Task 1: CardAttachment entity, repository, factory, migration

**Files:**
- Create: `src/Domain/Entity/CardAttachment.php`
- Create: `src/Infrastructure/Doctrine/Repository/CardAttachmentRepository.php`
- Modify: `src/Domain/Entity/Card.php` (add `attachments` relation next to `comments`, ~line 62)
- Create: `tests/Factory/CardAttachmentFactory.php`
- Create: `tests/Unit/Domain/Entity/CardAttachmentTest.php`
- Create: `migrations/VersionYYYYMMDDHHMMSS.php` (generated)

**Interfaces:**
- Produces:
  - `CardAttachment` (`#[ORM\HasLifecycleCallbacks]`, `use TimestampableTrait`): `getId(): ?int`, `getOriginalName(): string`/`setOriginalName(string): static`, `getPath(): string`/`setPath(string): static`, `getMimeType(): string`/`setMimeType(string): static`, `getSize(): int`/`setSize(int): static`, `getAuthor(): User`/`setAuthor(User): static`, `getCard(): Card`/`setCard(Card): static`, `isImage(): bool` (true for the 4 `image/*` types above), `public const array ALLOWED_TYPES` (`array<string, list<string>>`, MIME → extensions, values from Global Constraints), `public const string MAX_SIZE = '2M'`.
  - Columns: `original_name` varchar(255), `path` varchar(255) unique, `mime_type` varchar(127), `size` int; `card_id` FK `onDelete: 'CASCADE'`, `author_id` FK not null.
  - `Card::getAttachments(): Collection<int, CardAttachment>` (OneToMany, `mappedBy: 'card'`, `orphanRemoval: true`, `#[ORM\OrderBy(['createdAt' => 'DESC'])]`), `addAttachment(CardAttachment): static`, `removeAttachment(CardAttachment): static`.
  - `CardAttachmentRepository::findByCard(Card $card): array` (`CardAttachment[]`, createdAt DESC — same shape as `CommentRepository::findByCard`).
  - `CardAttachmentFactory` defaults: `originalName` faker word + `.pdf`, `path` `cards/1/{uuid}.pdf`, `mimeType` `application/pdf`, `size` 1024, `author` `UserFactory::new()`, `card` `CardFactory::new()`.

- [ ] **Step 1: Write failing unit tests** in `CardAttachmentTest`: `testIsImageTrueForImageMimeTypes` (data provider: png, jpeg, gif, webp → true), `testIsImageFalseForOtherTypes` (pdf, text/plain, application/zip → false), `testCardAddAttachmentSetsOwningSide` (`$card->addAttachment($a)` → `$a->getCard() === $card` and `$card->getAttachments()->contains($a)`).
- [ ] **Step 2: Run** `php bin/phpunit tests/Unit/Domain/Entity/CardAttachmentTest.php` — expected FAIL (class not found).
- [ ] **Step 3: Implement** entity, repository, Card relation, factory.
- [ ] **Step 4: Run** the test file — expected PASS; then `make phpstan`.
- [ ] **Step 5: Migration.** `php bin/console doctrine:migrations:status` (must show no new migration), then `php bin/console doctrine:migrations:diff`. Check the generated SQL only creates `card_attachment` + its FKs/indexes. Do **not** execute it. Write its version in the feature status file.
- [ ] **Step 6: Commit** `feat: add CardAttachment entity and migration`.

### Task 2: Flysystem storage + CardAttachmentManager + file cleanup listener

**Files:**
- Modify: `composer.json` — `composer require league/flysystem-bundle` and `composer require --dev league/flysystem-memory`
- Create: `config/packages/flysystem.yaml`
- Create: `src/Application/Service/CardAttachmentManager.php`
- Create: `src/Application/Exception/InvalidAttachmentException.php`
- Create: `src/Infrastructure/Doctrine/EventListener/CardAttachmentFileRemovalListener.php`
- Create: `tests/Integration/Application/Service/CardAttachmentManagerTest.php`

**Interfaces:**
- Consumes: Task 1 entity/factory.
- Produces:
  - Storage service `card_file.storage`, autowired as `League\Flysystem\FilesystemOperator $cardFileStorage`. Config: `adapter: local`, `directory: '%kernel.project_dir%/../picture'`, permissions file 0o644 / dir 0o755 (as vgr-sf). `when@test`: `adapter: memory`.
  - `InvalidAttachmentException extends \RuntimeException` carrying a translation key: `getTranslationKey(): string` (`attachment.error.too_large`, `attachment.error.invalid_type`, `attachment.error.upload_failed`).
  - `CardAttachmentManager`:
    - `upload(Card $card, UploadedFile $file, User $author): CardAttachment` — throws `InvalidAttachmentException`; validates with `ValidatorInterface` + `new Assert\File(maxSize: CardAttachment::MAX_SIZE, mimeTypes: array_keys(CardAttachment::ALLOWED_TYPES))`; `!$file->isValid()` with `UPLOAD_ERR_INI_SIZE`/`UPLOAD_ERR_FORM_SIZE` → `too_large`, other errors → `upload_failed`; writes the stream with `writeStream`, persists + flushes the entity. `originalName` = `$file->getClientOriginalName()` truncated to 255.
    - `delete(CardAttachment $attachment): void` — removes + flushes (file removed by the listener).
    - `readStream(CardAttachment $attachment)` returning `resource`; throws `League\Flysystem\UnableToReadFile` if missing.
  - `CardAttachmentFileRemovalListener` (`#[AsEntityListener(event: Events::postRemove, entity: CardAttachment::class)]`): `$cardFileStorage->delete($path)`, catches `FilesystemException` and logs a warning via `LoggerInterface`. Covers manual delete and the Board cascade hard delete; Card soft delete doesn't remove rows so files stay.

- [ ] **Step 1: Write failing integration tests** (KernelTestCase, Foundry `Factories` + `ResetDatabase`, files built with `new UploadedFile($tmpPath, $name, null, null, true)` from temp files):
  - `testUploadStoresFileAndPersistsMetadata` — 10-byte PNG (`imagepng` of a 1×1 GD image) named `Photo.PNG` → `path` matches `#^cards/\d+/[0-9a-f-]{36}\.png$#`, storage `fileExists(path)`, `mimeType` `image/png`, `size` = file size, `originalName` `Photo.PNG`.
  - `testUploadKeepsCsvExtensionForTextPlain` — `a,b\n1,2\n` named `export.csv` → path ends `.csv`.
  - `testUploadRejectsTooLargeFile` — 2_100_000 bytes text → `InvalidAttachmentException` with key `attachment.error.too_large`, nothing written.
  - `testUploadRejectsDisallowedType` — `<?php echo 1;` named `x.php` → key `attachment.error.invalid_type`.
  - `testUploadRejectsIniSizeError` — `UploadedFile` with `UPLOAD_ERR_INI_SIZE` → key `attachment.error.too_large`.
  - `testDeleteRemovesRowAndFile`.
  - `testDeleteWhenFileAlreadyMissingStillRemovesRow` (Review Focus 5).
  - `testHardDeletingBoardRemovesAttachmentFiles` — board → column → card → attachment; remove board + flush → file gone.
- [ ] **Step 2: Run** `php bin/phpunit tests/Integration/Application/Service/CardAttachmentManagerTest.php` — expected FAIL. (The test DB needs the new table: `make db-test` builds it via schema:update, it doesn't run the migration.)
- [ ] **Step 3: Install packages, add config, implement service, exception, listener.** Generate UUIDs with `Symfony\Component\Uid\Uuid::v4()`.
- [ ] **Step 4: Run** the test file → PASS; `make qa` → clean.
- [ ] **Step 5: Commit** `feat: store card attachments with Flysystem`.

### Task 3: CardAttachmentController (upload, download, delete)

**Files:**
- Create: `src/Presentation/Controller/CardAttachmentController.php`
- Pattern reference (not modified): `CommentController::renderShowModal` (passes `card` + `timeline`); the new controller's version also passes `attachmentError` (`?string` translation key).
- Create: `tests/Functional/Presentation/Controller/CardAttachmentControllerTest.php`

**Interfaces:**
- Consumes: `CardAttachmentManager` (Task 2), `CardVoter::VIEW`, `ActivityService::getCardTimeline`.
- Produces routes (class-level `#[IsGranted('ROLE_USER')]`):
  - `app_attachment_upload` — `POST /cards/{id}/attachments`, form field `file`; `CardVoter::VIEW` on card; on `InvalidAttachmentException` re-render the modal with `attachmentError`; always re-render `@App/cards/_show_modal.html.twig` (HTTP 200).
  - `app_attachment_download` — `GET /attachments/{id}/download`; `CardVoter::VIEW` on `$attachment->getCard()`; `StreamedResponse` with `Content-Type` = stored MIME, `Content-Length`, `X-Content-Type-Options: nosniff`, `Content-Disposition` = `inline` if `isImage()` else `attachment`, via `HeaderUtils::makeDisposition($type, $originalName, $asciiFallback)` (fallback: `Symfony\Component\String\u($name)->ascii()` with remaining `/\%"` removed); `UnableToReadFile` → `createNotFoundException()`.
  - `app_attachment_delete` — `POST /attachments/{id}/delete`, CSRF token id `delete_attachment{id}`; `CardVoter::VIEW`; removes only if author or `ROLE_ADMIN`; re-renders the modal.

- [ ] **Step 1: Write failing functional tests** (WebTestCase + Foundry `Factories`/`ResetDatabase`, `$client->loginUser()`; card in a project whose users include the member):
  - `testMemberCanUploadAndSeeFileInModal` — 200, attachment row exists, response contains the original name.
  - `testUploadTooLargeShowsError` — `UploadedFile` with `UPLOAD_ERR_INI_SIZE` → 200 and contains the fr/en text of `attachment.error.too_large`, no row (Review Focus 1).
  - `testNonMemberGets403OnUploadDownloadDelete` (Review Focus 4).
  - `testDownloadStreamsFileWithHeaders` — pdf → `Content-Disposition` starts with `attachment;`, `Content-Type` `application/pdf`, `X-Content-Type-Options` `nosniff`; image → starts with `inline;`.
  - `testDownloadHandlesNonAsciiName` — `Devis été "final".pdf` → 200, header contains `filename*=utf-8''` (Review Focus 2).
  - `testDownloadMissingFileReturns404` (Review Focus 3).
  - `testAuthorCanDelete`, `testOtherMemberCannotDelete` (row still there), `testAdminCanDelete`, `testDeleteWithInvalidCsrfDoesNothing`.
- [ ] **Step 2: Run** `php bin/phpunit tests/Functional/Presentation/Controller/CardAttachmentControllerTest.php` → FAIL (routes missing).
- [ ] **Step 3: Implement the controller.**
- [ ] **Step 4: Run** → PASS (the upload test asserting the modal content may need Task 4's template; if so, assert only on the DB row here and add the content assertion in Task 4). `make qa`.
- [ ] **Step 5: Commit** `feat: add card attachment upload, download and delete endpoints`.

### Task 4: Modal "Files" section, timeline item, translations

**Files:**
- Modify: `src/Presentation/Resources/views/cards/_show_modal.html.twig` — new section in `card-show-left`, after the description block (~line 90–115)
- Create: `src/Presentation/Resources/views/cards/_attachments.html.twig`
- Modify: `src/Application/DTO/ActivityType.php` (add `case Attachment = 'attachment';`)
- Modify: `src/Application/DTO/ActivityItem.php` (add `?int $attachmentId = null`, `?string $attachmentName = null` at the end)
- Modify: `src/Application/Service/ActivityService.php` (inject `CardAttachmentRepository`, add one item per attachment in `getCardTimeline`)
- Modify: `tests/Unit/Application/Service/ActivityServiceTest.php` (new constructor arg + test)
- Modify: `assets/styles/` (the stylesheet holding `.card-show-*`), only if needed
- Modify: `translations/messages.fr.yaml`, `translations/messages.en.yaml`

**Interfaces:**
- Consumes: routes from Task 3, `Card::getAttachments()`, `CardAttachment::isImage()`.
- Produces: `ActivityType::Attachment`; template var `attachmentError` (`?string`, translation key).

- [ ] **Step 1: Write failing unit test** `testCardTimelineIncludesAttachments` in `ActivityServiceTest`: repository mock returns one attachment created after a comment → the first item has `activityType === ActivityType::Attachment`, `attachmentName === 'spec.pdf'`, `username` = author full name.
- [ ] **Step 2: Run** it → FAIL.
- [ ] **Step 3: Implement** the enum case, DTO fields, service change.
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Template.** `_attachments.html.twig`: header `<i class="bi bi-paperclip">` + `attachment.title` + count; upload form `data-ajax-form` `enctype="multipart/form-data"` posting to `app_attachment_upload`, `<input type="file" name="file" accept="...">` (extensions from `ALLOWED_TYPES`, passed via `constant()`), hint `attachment.hint` ("2 Mo max"), and `attachmentError|trans` in an `alert-danger` when set. List: image → `<img>` thumbnail (`max-height: 48px`, `loading="lazy"`, src = download route), else a `bi-file-earmark-*` icon by type; name linked to the download route (`target="_blank"` for images); size via a `|format_bytes`-like Twig filter or inline `(size / 1024)|round(1) ~ ' Ko'`; author + `createdAt|date`; delete form (`data-confirm` `attachment.confirm_delete`, CSRF `delete_attachment` ~ id) shown when author or `ROLE_ADMIN`. Empty state `attachment.empty`. Timeline: in `_show_modal.html.twig` render `item.activityType.value == 'attachment'` as one line `attachment.timeline_added` with `%name%`.
- [ ] **Step 6: Translations** (fr / en): `attachment.title` Fichiers / Files; `attachment.upload` Joindre / Attach; `attachment.hint` "Images, PDF, documents Office, texte, zip — 2 Mo max" / "Images, PDF, Office documents, text, zip — 2 MB max"; `attachment.empty` Aucun fichier. / No files.; `attachment.delete` Supprimer / Delete; `attachment.confirm_delete` "Supprimer ce fichier ?" / "Delete this file?"; `attachment.timeline_added` "a ajouté le fichier %name%" / "attached %name%"; `attachment.error.too_large` "Fichier trop volumineux (2 Mo max)." / "File too large (2 MB max)."; `attachment.error.invalid_type` "Type de fichier non autorisé." / "File type not allowed."; `attachment.error.upload_failed` "L'envoi du fichier a échoué." / "File upload failed.".
- [ ] **Step 7: Run** the Task 3 functional tests again (including the modal-content assertion), `make test`, `make qa`, `npm run dev`.
- [ ] **Step 8: Manual check** in the running app (`make serve`): upload a png, a pdf, a 3 MB file (error shown), download both, delete; check the file appears/disappears under `../picture/cards/{id}/`.
- [ ] **Step 9: Commit** `feat: show card attachments in card modal and timeline`.
