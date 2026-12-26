# Default Board Columns Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Creating a board in the admin creates the columns of the chosen board type.

**Architecture:** A `BoardTemplate` enum owns the column names, `Board::applyTemplate()` builds the columns, and the EasyAdmin "new board" form exposes an unmapped field applied on submit.

**Tech Stack:** PHP 8.4+, Symfony 8.2, Doctrine ORM, EasyAdmin 5, PHPUnit 13

**Spec:** docs/superpowers/specs/2026-12-26-default-board-columns-design.md

## Global Constraints
- No migration; existing boards untouched; the type is not stored.
- `declare(strict_types=1)`, PSR-12, PHPStan level 9, comments in English.
- Column names and their order are copied verbatim from the spec table.

## Review Focus
- Unknown type submitted: form rejected, no board created.
- Type missing from the request: form rejected, not silently an empty board.
- Editing a board: no type field, columns unchanged.

### Task 1: Templates in the domain
**Files:** create `src/Domain/Entity/Enum/BoardTemplate.php`, `tests/Unit/Domain/Entity/Enum/BoardTemplateTest.php`; modify `src/Domain/Entity/Board.php`, `tests/Unit/Domain/Entity/BoardTest.php`

**Produces:** `BoardTemplate` (`DEVELOPMENT`, `SALES`, `SUPPORT`, `TECHNICAL`, `EMPTY`; lowercase values), `BoardTemplate::columnNames(): list<string>`, `Board::applyTemplate(BoardTemplate $template): static`

- [ ] Failing tests: exact names for each case; positions 1000..5000 and owning board after `applyTemplate(DEVELOPMENT)`; no column for `EMPTY`
- [ ] Implement; add `persist` to the cascade of `Board::$columns`
- [ ] Tests pass; commit

### Task 2: Admin form
**Files:** modify `src/Presentation/Controller/Admin/BoardCrudController.php`, `translations/messages.{fr,en}.yaml`; create `tests/Functional/Presentation/Controller/Admin/BoardCrudControllerTest.php`

**Consumes:** Task 1. **Produces:** unmapped `template` form field, keys `board.template.label` and `board.template.<value>`

- [ ] Failing functional tests: Development preselected with translated labels; submitting creates the columns; `EMPTY` creates none; the Review Focus cases
- [ ] Implement with a `ChoiceField` on `Crud::PAGE_NEW` only (`NotNull` constraint) and a `POST_SUBMIT` listener in `createNewFormBuilder()`
- [ ] Tests pass; `make qa` and `make test` clean; commit
