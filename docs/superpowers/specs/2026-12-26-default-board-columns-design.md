# Default board columns by board type - design

## Intent
Every new board starts empty, and the same 5 columns are re-entered by hand each
time. Choosing a board type at creation should create the right columns.

## Goals
- The admin "new board" form has a required "Type" field, "Development" preselected.
- Saving the new board also creates the columns of the chosen type, with
  positions spaced by 1000 (1000, 2000, ...).

| Type | Columns |
|------|---------|
| Development | Backlog, To Do, In Progress, Review, Done |
| Sales | À contacter, Contacté, À relancer, En discussion, Terminé |
| Support | Nouvelle demande, En cours, En attente, Résolu |
| Technical | À planifier, Planifié, En cours, À vérifier, Terminé |
| Empty | (none) |

## Non-goals
- No change to existing boards, even empty ones.
- The type is not stored, shown or editable after creation.
- No admin screen to manage types, no automatic board when a project is created.

## Anti-goal
- The type never constrains the board: columns stay freely editable afterwards.

## Constraints
- No schema change, no migration.
- Column names are stored as plain text, so they do not follow the user's locale.
  Type labels in the form are translated (fr/en).

## Approaches
- **A - types defined in code (chosen by the user)**: no migration; changing a
  type requires a code change.
- **B - same, with the type stored on the board**: needs a migration and a value
  for existing boards, for data nothing uses today.
- **C - types managed in the admin**: most flexible, but two tables and extra
  screens.

## How
- `BoardTemplate` string enum in `src/Domain/Entity/Enum/`, giving the ordered
  column names of each type.
- A method on `Board` adds the columns of a template; persisting a board also
  persists its new columns (ORM cascade, no schema impact).
- `BoardCrudController` shows the field on the "new" page only, not mapped to the
  entity.
- fr/en translations for the field and the type labels.

## Tests
- Unit: columns and positions for each type; "Empty" creates none.
- Functional: creating a board in the admin creates its columns; the edit page
  has no type field and editing leaves the columns unchanged.

## Left to the builder
- How the unmapped field value is read in EasyAdmin, and the exact translation keys.
