# Card files — design

## Intent
Let users attach files to a Kanban card from the card show modal.

## Goals
- Upload, list, download and delete files attached to a card.
- Files stored locally outside the web root, in `../picture` (relative to project root), like vgr-sf.
- Max 2 MB per file; classic Kanban file types only.

## Non-goals
- No S3/remote storage, no versioning, no image resizing, no drag-and-drop on the board.

## Constraints
- DDD layout (Domain / Application / Infrastructure / Presentation), PHPStan level 9, PSR-12.
- Card is Gedmo SoftDeleteable: soft-deleted cards keep their files (restorable). Physical file removal only when the attachment entity is really removed (manual delete, or hard delete via board cascade).
- A single migration for the feature.

## Approaches
1. **Flysystem (`league/flysystem-bundle`) with a `card_file.storage` local adapter on `%kernel.project_dir%/../picture`** — same as vgr-sf, testable (in-memory adapter in tests), swappable later. **Picked.**
2. Raw PHP filesystem (`UploadedFile::move`, `BinaryFileResponse`) — no dependency, but diverges from vgr-sf and is harder to test/swap.
3. VichUploaderBundle — heavy, magic mapping, not used in sibling projects.

## Design
- **Entity `App\Domain\Entity\CardAttachment`** (TimestampableTrait): `originalName`, `path`, `mimeType`, `size`, `author` (User, ManyToOne), `card` (Card, ManyToOne, inversedBy `attachments`, onDelete CASCADE). `Card::attachments` OneToMany ordered by createdAt DESC. `isImage()` helper.
- **Storage path**: `cards/{cardId}/{uuid}.{ext}` (extension derived from the detected MIME type, never from the client name).
- **Allowed types**: png, jpg, gif, webp, pdf, doc/docx, xls/xlsx, ppt/pptx, odt/ods/odp, txt, csv, md, zip. Max 2 MB. Validation via Symfony `File` constraint.
- **Application service `CardAttachmentManager`**: validate + upload (write to storage, persist entity), delete (remove entity + file), stream for download.
- **Doctrine listener**: on `postRemove` of `CardAttachment`, delete the physical file (covers board cascade hard delete). Soft delete of a card does not trigger it.
- **Controller `CardAttachmentController`** (`/attachments`):
  - `POST /cards/{id}/attachments` — upload (CardVoter::VIEW), re-renders the show modal (same as comments).
  - `GET /attachments/{id}/download` — streamed, `Content-Disposition: attachment` (inline for images, used for thumbnails), CardVoter::VIEW.
  - `POST /attachments/{id}/delete` — CSRF, author or ROLE_ADMIN.
- **UI**: a dedicated "Files" section in `_show_modal.html.twig` above comments: upload form (ajax, multipart), list with thumbnail for images, icon otherwise, name, size, author, date, delete button.
- **Timeline**: an "attachment added" activity item in `ActivityService`.
- **Translations** fr/en.
- **Tests**: unit (entity/validation), functional (upload, download access control, delete rights, size/type rejection) with an in-memory Flysystem adapter in test env.

## Left to the builder
Exact icons per file type, CSS details, the exact message wording.
